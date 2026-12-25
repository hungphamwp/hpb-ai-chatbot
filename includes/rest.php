<?php
if(!defined('ABSPATH'))exit;
function hpb_ai_response($data,$status=200){$r=new WP_REST_Response($data,$status);$r->header('Cache-Control','private, no-store, max-age=0');$r->header('X-LiteSpeed-Cache-Control','no-cache');return $r;}
// Never let page caches (LiteSpeed caches REST GETs as public by default) store per-visitor chat data.
add_filter('rest_pre_dispatch',function($result,$server,$request){if(strpos($request->get_route(),'/hpb/v1/')===0){nocache_headers();header('X-LiteSpeed-Cache-Control: no-cache');if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);do_action('litespeed_control_set_nocache','hpb ai chat');}return $result;},10,3);
function hpb_ai_error($code,$message,$status=400){return new WP_Error($code,$message,array('status'=>$status));}
function hpb_ai_origin_ok($r){$origin=$r->get_header('origin');if(!$origin)return !in_array($r->get_header('sec-fetch-site'),array('cross-site'),true);$home=wp_parse_url(home_url());$got=wp_parse_url($origin);return is_array($got)&&($got['host']??'')===($home['host']??'')&&($got['scheme']??'')===($home['scheme']??'')&&($got['port']??null)===($home['port']??null);}
function hpb_ai_public_permission($r){
    if(!hpb_ai_get_settings()['enabled'])return hpb_ai_error('disabled','Trợ lý đang tạm dừng.',503);
    if(!hpb_ai_origin_ok($r))return hpb_ai_error('origin','Nguồn yêu cầu không hợp lệ.',403);
    if(strlen($r->get_body())>1500000)return hpb_ai_error('size','Nội dung quá lớn.',413);
    if($r->get_route()==='/hpb/v1/bootstrap')return true;
    if(!hpb_ai_owner())return hpb_ai_error('session_expired','Vui lòng mở lại khung chat.',401);
    if($r->get_method()!=='GET'&&!hash_equals(hpb_ai_csrf(),$r->get_header('x-hpb-csrf')))return hpb_ai_error('csrf','Phiên bảo mật đã thay đổi. Vui lòng tải lại.',403);
    return true;
}
function hpb_ai_bootstrap($r){
    global $wpdb;if(!hpb_ai_rate('bootstrap'))return hpb_ai_error('rate_limit','Vui lòng thử lại sau.',429);hpb_ai_cookie();
    // One-time migration: only a high-entropy legacy bearer key can claim its own unowned session.
    $legacy=$r->get_param('legacy_key');if(is_string($legacy)&&preg_match('/^[a-f0-9-]{36}$/D',$legacy))$wpdb->query($wpdb->prepare('UPDATE '.hpb_ai_table_sessions()." SET owner_hash=%s,expires_at=%s WHERE session_key=%s AND owner_hash=''",hpb_ai_owner(),gmdate('Y-m-d H:i:s',time()+30*DAY_IN_SECONDS),$legacy));
    $s=hpb_ai_get_settings();$rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.hpb_ai_table_sessions().' WHERE owner_hash=%s AND expires_at>%s ORDER BY updated_at DESC LIMIT 30',hpb_ai_owner(),hpb_ai_now()),ARRAY_A);
    return hpb_ai_response(array('csrf'=>hpb_ai_csrf(),'sessions'=>array_map('hpb_ai_public_session',$rows),'online'=>hpb_ai_online(),'health'=>get_option('hpb_ai_health',array('state'=>hpb_ai_chat_api_key()?'unknown':'degraded')),'hours'=>$s['business_hours'],'response_minutes'=>(int)$s['response_minutes'],'retention_days'=>(int)$s['retention_days'],'notifications_configured'=>(bool)(hpb_ai_lead_webhook_url()||($s['zalo_oa_token']&&$s['zalo_user_id'])||hpb_ai_tg_ready())));
}
function hpb_ai_history($r){$s=hpb_ai_session($r['session_id']);if(!$s)return hpb_ai_error('not_found','Không tìm thấy cuộc trò chuyện.',404);return hpb_ai_response(array('session'=>hpb_ai_public_session($s),'messages'=>hpb_ai_transcript($s['id'],max(0,(int)$r['after']))));}
function hpb_ai_stream_start(){
    while(ob_get_level())ob_end_clean();@ini_set('zlib.output_compression','0');header('Content-Type: text/event-stream; charset=utf-8');header('Cache-Control: private, no-store');header('X-Accel-Buffering: no');header('X-LiteSpeed-Cache-Control: no-cache');
}
function hpb_ai_emit($event,$data){echo 'event: '.$event."\n".'data: '.wp_json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n\n";flush();}
function hpb_ai_chat($r){
    global $wpdb;
    $text=$r->get_param('message');if(!is_string($text)||mb_strlen($text)>3000||trim($text)==='')return hpb_ai_error('message','Nhập câu hỏi tối đa 3.000 ký tự.');$text=trim(wp_strip_all_tags($text));
    $s=hpb_ai_session($r['session_id']);if(!$s)return hpb_ai_error('not_found','Cuộc trò chuyện đã hết hạn.',404);
    if($s['mode']==='closed')return hpb_ai_error('closed','Cuộc trò chuyện đã kết thúc. Hãy bắt đầu cuộc mới.',409);
    $key=$r->get_param('request_id');if(!is_string($key)||!preg_match('/^[a-zA-Z0-9-]{16,64}$/D',$key))return hpb_ai_error('request_id','Mã yêu cầu không hợp lệ.');
    $rid=hash('sha256',hpb_ai_owner().':'.$s['id'].':'.$key);$rt=hpb_ai_table('requests');
    if(!hpb_ai_lock($s['id']))return hpb_ai_error('busy','Một tin nhắn đang được xử lý. Vui lòng đợi rồi thử lại.',409);
    $stream=false;$reqid=0;$started=microtime(true);$hpbtd='';
    try{
        $old=$wpdb->get_row($wpdb->prepare("SELECT * FROM $rt WHERE request_key=%s",$rid),ARRAY_A);
        if($old&&$old['state']==='complete')return hpb_ai_response(json_decode($old['result'],true));
        if(!hpb_ai_rate())return hpb_ai_error('rate_limit','Bạn đã đạt giới hạn trong giờ này. Hãy chọn gặp chuyên viên.',429);
        $settings=hpb_ai_get_settings();$attachment=(int)$r['attachment_id'];$image='';
        if($attachment){$a=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.hpb_ai_table('attachments').' WHERE id=%d AND session_id=%d',$attachment,$s['id']),ARRAY_A);if(!$a)return hpb_ai_error('attachment','Ảnh không thuộc cuộc trò chuyện này.');$image=base64_encode($a['data']);}
        $history=hpb_ai_transcript($s['id']);$recent=array_column(array_filter($history,function($m){return $m['role']==='user';}),'content');
        $guard=hpb_ai_guard_check($text,$s,$recent);if($guard['flag'])return hpb_ai_error('guard',$guard['reply'],422);
        $uid=$old?(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.hpb_ai_table_messages()." WHERE session_id=%d AND request_id=%s AND role='user' LIMIT 1",$s['id'],$rid)):0;
        if(!$uid)$uid=hpb_ai_message($s['id'],'user',$text,array('request_id'=>$rid,'attachment_id'=>$attachment,'reply_to'=>hpb_ai_reply_target($s['id'],$r['reply_to'])));
        if(!$old){$wpdb->insert($rt,array('session_id'=>$s['id'],'request_key'=>$rid,'state'=>'processing','created_at'=>hpb_ai_now()));$reqid=(int)$wpdb->insert_id;}else{$reqid=(int)$old['id'];$wpdb->update($rt,array('state'=>'processing'),array('id'=>$reqid));}
        // Only stay silent when a real agent has taken over ('human'); while merely 'waiting' for staff the AI keeps answering so visitors never sit without a reply.
        if($s['mode']==='human'){
            $data=array('session'=>hpb_ai_public_session($s),'user_message_id'=>$uid,'state'=>'waiting','reply'=>'','request_id'=>$key);
            $wpdb->update($rt,array('state'=>'complete','result'=>wp_json_encode($data)),array('id'=>$reqid));return hpb_ai_response($data);
        }
        if(!hpb_ai_quota('site_day',(int)$settings['daily_site_limit'],DAY_IN_SECONDS)||!hpb_ai_quota('site_month',(int)$settings['monthly_site_limit'],30*DAY_IN_SECONDS)){if(hpb_ai_fallback_enabled())$hpbtd='site_quota';else{$wpdb->update($rt,array('state'=>'failed','error_code'=>'site_quota'),array('id'=>$reqid));return hpb_ai_error('site_quota','Trợ lý đã đạt hạn mức. Bạn có thể gửi yêu cầu cho chuyên viên.',429);}}
        $hits=hpb_ai_retrieve($text.' '.implode(' ',array_slice($recent,-1)));$system=hpb_ai_chat_system_prompt($text,$s['language'],$hits);$system=(string)apply_filters('hpb_ai_system_prompt',$system,$s);
        $messages=array();foreach(array_slice($history,-12) as $m){if($m['state']!=='complete'||!in_array($m['role'],array('user','assistant'),true)||$m['flag'])continue;$messages[]=array('role'=>$m['role'],'content'=>mb_substr($m['content'],0,3000));}
        // On retry the already-persisted user message must not be added to context twice.
        if($uid&&$old&&$messages&&end($messages)['role']==='user'&&end($messages)['content']===$text)array_pop($messages);
        $messages[]=array('role'=>'user','content'=>$text,'image'=>$image);
        if(!hpb_ai_lock('budget'))return hpb_ai_error('busy','Vui lòng thử lại sau vài giây.',409);
        try{
            $spent=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(cost),0) FROM $rt WHERE created_at>=%s",gmdate('Y-m-01 00:00:00')));
            $reserve=(strlen($system)+strlen(wp_json_encode($messages))+ (int)$settings['max_tokens'])*max((float)$settings['input_price'],(float)$settings['output_price'])/1000000;
            if((float)$settings['monthly_budget']>0&&$spent+$reserve>(float)$settings['monthly_budget']){if(hpb_ai_fallback_enabled()){if($hpbtd==='')$hpbtd='budget';$reserve=0;}else{$wpdb->update($rt,array('state'=>'failed','error_code'=>'budget'),array('id'=>$reqid));return hpb_ai_error('budget','Trợ lý đã đạt ngân sách. Hãy chọn gặp chuyên viên.',429);}}
            $wpdb->update($rt,array('cost'=>$reserve),array('id'=>$reqid));
        }finally{hpb_ai_unlock('budget');}
        $stream=(bool)$r->get_param('stream');if($stream){hpb_ai_stream_start();hpb_ai_emit('accepted',array('user_message_id'=>$uid,'request_id'=>$key));}
        $hpbemit=$stream?function($chunk){hpb_ai_emit('delta',array('text'=>$chunk));}:null;$result=$hpbtd!==''?hpb_ai_fallback_result(array('text'=>'','error'=>$hpbtd,'provider'=>'','model'=>'','input_tokens'=>0,'output_tokens'=>0,'status'=>429),$messages,$hpbemit,(int)$s['id']):hpb_ai_chat_generate($system,$messages,$hpbemit,(int)$s['id']);
        $sources=array();foreach($hits as $i=>$h){if(preg_match('/\['.($i+1).'\]/',$result['text']))$sources[]=array('number'=>$i+1,'title'=>$h['title'],'url'=>esc_url_raw($h['url']),'excerpt'=>mb_substr($h['content'],0,220));}
        $ok=$result['error']==='';$cost=((int)$result['input_tokens']*(float)$settings['input_price']+(int)$result['output_tokens']*(float)$settings['output_price'])/1000000;
        $bot=0;if($result['text']!=='')$bot=hpb_ai_message($s['id'],'assistant',$result['text'],array('sources'=>wp_json_encode($sources),'request_id'=>$rid,'state'=>$ok?'complete':'interrupted'));
        $data=array('session'=>hpb_ai_public_session($s),'user_message_id'=>$uid,'message_id'=>$bot,'request_id'=>$key,'reply'=>$result['text'],'sources'=>$sources,'state'=>$ok?'complete':'error','code'=>$result['error'],'message'=>$ok?'':hpb_ai_t('AI đang gián đoạn. Bạn có thể thử lại hoặc gửi yêu cầu cho chuyên viên.','AI is temporarily unavailable. Retry or contact our team.',$s['language']));
        $wpdb->update($rt,array('state'=>$ok?'complete':'failed','result'=>wp_json_encode($data),'provider'=>$result['provider'],'model'=>$result['model'],'latency_ms'=>(int)((microtime(true)-$started)*1000),'input_tokens'=>(int)$result['input_tokens'],'output_tokens'=>(int)$result['output_tokens'],'cost'=>$cost?:($ok?0:$reserve),'error_code'=>$result['error']),array('id'=>$reqid));
        if($stream){hpb_ai_emit($ok?'done':'error',$data);return hpb_ai_response(array('_streamed'=>true));}return hpb_ai_response($data,$ok?200:503);
    }catch(Throwable $e){if($reqid)$wpdb->update($rt,array('state'=>'failed','error_code'=>'internal'),array('id'=>$reqid));if($stream){hpb_ai_emit('error',array('code'=>'internal','message'=>'Có lỗi xử lý. Vui lòng thử lại.'));return hpb_ai_response(array('_streamed'=>true));}return hpb_ai_error('internal','Có lỗi xử lý. Vui lòng thử lại.',500);
    }finally{hpb_ai_unlock($s['id']);}
}
function hpb_ai_session_action($r){
    global $wpdb;$action=$r['action'];if($action==='new'){if(!hpb_ai_rate('new'))return hpb_ai_error('rate_limit','Vui lòng thử lại sau.',429);$new=hpb_ai_new_session($r['language']==='en'?'en':'vi');if($new)hpb_ai_save_page_url($new['id'],$r['page_url']);return hpb_ai_response(array('session'=>hpb_ai_public_session($new)));}
    $s=hpb_ai_session($r['session_id']);if(!$s)return hpb_ai_error('not_found','Không tìm thấy cuộc trò chuyện.',404);
    if(!hpb_ai_lock($s['id']))return hpb_ai_error('busy','Đang xử lý tin nhắn. Vui lòng thử lại sau.',409);
    try{
        if($action==='handoff'){$wpdb->update(hpb_ai_table_sessions(),array('mode'=>'waiting','status'=>'new'),array('id'=>$s['id']));if(!in_array($s['mode'],array('waiting','human'),true))hpb_ai_message($s['id'],'system',hpb_ai_t('Đã chuyển yêu cầu vào hộp thư của đội ngũ. Bạn có thể tiếp tục mô tả vấn đề tại đây.','Your request is in the team inbox. You can continue sharing details here.',$s['language']));hpb_ai_audit('handoff',$s['id']);}
        elseif($action==='ai'){$wpdb->update(hpb_ai_table_sessions(),array('mode'=>'ai'),array('id'=>$s['id']));hpb_ai_message($s['id'],'system',hpb_ai_t('Đã tiếp tục với trợ lý AI.','AI assistance resumed.',$s['language']));}
        elseif($action==='delete'){hpb_ai_delete_session($s['id']);return hpb_ai_response(array('ok'=>true));}
        elseif($action==='export')return hpb_ai_response(array('session'=>hpb_ai_public_session($s),'messages'=>hpb_ai_transcript($s['id'])));
        else return hpb_ai_error('action','Thao tác không hợp lệ.');
        return hpb_ai_response(array('session'=>hpb_ai_public_session(hpb_ai_session($s['id'])),'messages'=>hpb_ai_transcript($s['id'])));
    }finally{hpb_ai_unlock($s['id']);}
}
/** Lưu địa chỉ trang khách đang xem (chỉ nhận http/https, tối đa 500 ký tự). */
function hpb_ai_save_page_url($sid,$url){global $wpdb;if(!is_string($url)||$url==='')return;$url=esc_url_raw(mb_substr($url,0,500),array('http','https'));if($url==='')return;$wpdb->update(hpb_ai_table_sessions(),array('page_url'=>$url),array('id'=>(int)$sid));}
function hpb_ai_lead($r){
    global $wpdb;$s=hpb_ai_session($r['session_id']);if(!$s)return hpb_ai_error('not_found','Không tìm thấy cuộc trò chuyện.',404);if(!hpb_ai_rate('lead'))return hpb_ai_error('rate_limit','Vui lòng thử lại sau.',429);
    if($r['consent']!==true)return hpb_ai_error('consent','Vui lòng đồng ý để đội ngũ sử dụng thông tin này liên hệ tư vấn.');
    $name=sanitize_text_field(is_string($r['name'])?$r['name']:'');$phone=preg_replace('/[\s().-]/','',is_string($r['phone'])?$r['phone']:'');$email=sanitize_email(is_string($r['email'])?$r['email']:'');
    if(!$name||mb_strlen($name)>100||($phone&&!preg_match('/^\+?[0-9]{8,15}$/D',$phone))||(!$phone&&!is_email($email)))return hpb_ai_error('contact','Nhập tên và số điện thoại hoặc email hợp lệ.');
    $wpdb->update(hpb_ai_table_sessions(),array('customer_name'=>$name,'customer_phone'=>$phone,'customer_email'=>$email,'consent_at'=>hpb_ai_now(),'status'=>'lead','lead_source'=>'form','updated_at'=>hpb_ai_now()),array('id'=>$s['id']));hpb_ai_save_page_url($s['id'],$r['page_url']);hpb_ai_notify_lead(array_merge($s,array('customer_name'=>$name,'customer_phone'=>$phone,'customer_email'=>$email)));
    return hpb_ai_response(array('ok'=>true,'message'=>hpb_ai_t('Đã lưu yêu cầu. Đội ngũ sẽ xem và phản hồi trong giờ làm việc.','Request saved. Our team will review it during business hours.',$s['language'])));
}
function hpb_ai_upload($r){
    global $wpdb;$s=hpb_ai_session($r['session_id']);if(!$s)return hpb_ai_error('not_found','Không tìm thấy cuộc trò chuyện.',404);if(!hpb_ai_rate('upload'))return hpb_ai_error('rate_limit','Vui lòng thử lại sau.',429);
    $f=$r->get_file_params()['image']??null;if(!$f||$f['error']||$f['size']>1048576)return hpb_ai_error('image','Ảnh JPG/PNG/WebP tối đa 1 MB.');$info=@getimagesize($f['tmp_name']);if(!$info||!in_array($info['mime'],array('image/jpeg','image/png','image/webp'),true)||$info[0]*$info[1]>16000000)return hpb_ai_error('image','Ảnh không hợp lệ hoặc quá lớn.');
    if(!function_exists('imagecreatefromstring'))return hpb_ai_error('image_support','Máy chủ chưa bật xử lý ảnh.',503);
    $bytes=file_get_contents($f['tmp_name']);$img=@imagecreatefromstring($bytes);if(!$img)return hpb_ai_error('image','Không đọc được ảnh.');$max=max(imagesx($img),imagesy($img));if($max>1600)$img=imagescale($img,(int)(imagesx($img)*1600/$max),(int)(imagesy($img)*1600/$max));ob_start();imagejpeg($img,null,82);$clean=ob_get_clean();imagedestroy($img);
    if((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.hpb_ai_table('attachments').' WHERE session_id=%d',$s['id']))>=10)return hpb_ai_error('image_limit','Mỗi cuộc trò chuyện tối đa 10 ảnh.');
    $wpdb->insert(hpb_ai_table('attachments'),array('session_id'=>$s['id'],'mime'=>'image/jpeg','data'=>$clean,'name'=>'attachment.jpg','created_at'=>hpb_ai_now()));return hpb_ai_response(array('id'=>(int)$wpdb->insert_id));
}
function hpb_ai_attachment($r){global $wpdb;$a=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.hpb_ai_table('attachments').' WHERE id=%d',(int)$r['id']),ARRAY_A);if(!$a||!hpb_ai_session($a['session_id'],true))return hpb_ai_error('not_found','Không tìm thấy ảnh.',404);return hpb_ai_response(array('data'=>'data:image/jpeg;base64,'.base64_encode($a['data'])));}
add_action('rest_api_init',function(){foreach(array('bootstrap'=>array('POST','hpb_ai_bootstrap'),'chat'=>array('POST','hpb_ai_chat'),'history'=>array('GET','hpb_ai_history'),'session'=>array('POST','hpb_ai_session_action'),'lead'=>array('POST','hpb_ai_lead'),'upload'=>array('POST','hpb_ai_upload'),'attachment'=>array('GET','hpb_ai_attachment'),'feedback'=>array('POST',function($r){$s=hpb_ai_session($r['session_id']);if(!$s)return hpb_ai_error('not_found','Không tìm thấy phiên.',404);hpb_ai_rate_message($s['id'],(int)$r['message_id'],(int)$r['rating']);return hpb_ai_response(array('ok'=>true));})) as $route=>$v)register_rest_route('hpb/v1','/'.$route,array('methods'=>$v[0],'callback'=>$v[1],'permission_callback'=>'hpb_ai_public_permission'));});
add_filter('rest_pre_serve_request',function($served,$result,$r){if(strpos($r->get_route(),'/hpb/v1/')!==0)return $served;if(!headers_sent()){header('Cache-Control: private, no-store, max-age=0');header_remove('Access-Control-Allow-Origin');}$data=$result->get_data();return !empty($data['_streamed'])?true:$served;},20,3);
