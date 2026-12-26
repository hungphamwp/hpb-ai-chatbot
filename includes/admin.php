<?php
if(!defined('ABSPATH'))exit;
/** Logo plugin cho menu quản trị (SVG 1 màu, WordPress tự đổi màu theo giao diện). */
function hpb_ai_menu_icon() {
    $svg = @file_get_contents(HPB_AI_CHATBOT_PATH . 'assets/menu-icon.svg');
    return $svg ? 'data:image/svg+xml;base64,' . base64_encode($svg) : 'dashicons-format-chat';
}
add_action('admin_menu',function(){add_menu_page(__('Trợ lý AI','hpb-ai-chatbot'),__('Trợ lý AI','hpb-ai-chatbot'),'hpb_ai_agent','hpb-ai-dashboard','hpb_ai_admin_page',hpb_ai_menu_icon(),25);});
add_filter('plugin_action_links_'.plugin_basename(HPB_AI_CHATBOT_FILE),function($links){if(!current_user_can('manage_options'))return $links;$u=admin_url('admin.php?page=hpb-ai-dashboard');return array_merge(array('<a href="'.esc_url($u.'#settings').'">'.esc_html__('Cài đặt','hpb-ai-chatbot').'</a>','<a href="'.esc_url($u.'#telegram').'">'.esc_html__('Nối Telegram','hpb-ai-chatbot').'</a>'),$links);});
add_action('admin_enqueue_scripts',function($hook){if(strpos($hook,'hpb-ai')===false)return;wp_enqueue_style('hpb-ai-admin',HPB_AI_CHATBOT_URL.'assets/admin.css',array(),HPB_AI_CHATBOT_VERSION.'.'.filemtime(plugin_dir_path(__DIR__).'assets/admin.css'));wp_enqueue_script('hpb-ai-admin',HPB_AI_CHATBOT_URL.'assets/admin.js',array(),HPB_AI_CHATBOT_VERSION.'.'.filemtime(plugin_dir_path(__DIR__).'assets/admin.js'),true);wp_localize_script('hpb-ai-admin','hpbAiAdmin',array('api'=>rest_url('hpb/v1/admin/'),'nonce'=>wp_create_nonce('wp_rest'),'canManage'=>current_user_can('manage_options'),'name'=>hpb_ai_get_settings()['brand_name'],'version'=>HPB_AI_CHATBOT_VERSION,'industries'=>hpb_ai_industry_labels(),'placeholders'=>array_keys(hpb_ai_placeholders())));});
function hpb_ai_admin_page(){ ?>
<div id="hpb-admin" class="ha"><header class="ha-header"><div><span class="ha-eyebrow"><img src="<?php echo esc_url(HPB_AI_CHATBOT_URL.'assets/logo.svg'); ?>" width="30" height="30" alt="" style="vertical-align:middle;margin-right:10px">HPB AI CHATBOT</span><h1><?php echo esc_html(hpb_ai_get_settings()['brand_name']); ?></h1><p><?php esc_html_e('Chăm sóc khách hàng, từ câu hỏi đầu tiên đến khi được giải quyết.','hpb-ai-chatbot'); ?></p></div><span class="ha-version">v<?php echo esc_html(HPB_AI_CHATBOT_VERSION); ?></span></header>
<nav class="ha-nav" aria-label="Điều hướng trợ lý"><button data-view="overview">Tổng quan</button><button data-view="inbox">Hộp thư</button><?php if(current_user_can('manage_options')): ?><button data-view="knowledge">Kiến thức</button><button data-view="missed">Câu hỏi hụt</button><button data-view="testing">Kiểm thử AI</button><a href="<?php echo esc_url(admin_url('admin.php?page=hpb-kenh')); ?>">Kênh nhắn tin</a><button data-view="delivery">Thông báo</button><button data-view="telegram">Telegram</button><button data-view="settings">Cài đặt</button><?php endif; ?></nav>
<div id="ha-status" role="status" aria-live="polite"></div><main id="ha-main" tabindex="-1"></main><dialog id="ha-dialog"><button id="ha-dialog-close" class="ha-dialog-close" aria-label="Đóng">×</button><div id="ha-dialog-content"></div></dialog><p class="ha-credit">HPB AI Chatbot · HPB Media</p></div>
<?php }
/** Mọi route quản trị: phải đăng nhập đủ quyền VÀ gửi kèm nonce REST (header X-WP-Nonce) do trang quản trị cấp. */
function hpb_ai_admin_nonce_ok($r){$nonce=(string)$r->get_header('x-wp-nonce');return $nonce!==''&&(bool)wp_verify_nonce($nonce,'wp_rest');}
function hpb_ai_agent_permission($r){if(!current_user_can('hpb_ai_agent'))return hpb_ai_error('forbidden','Bạn không có quyền truy cập.',403);return hpb_ai_admin_nonce_ok($r)?true:hpb_ai_error('nonce','Phiên làm việc đã hết hạn. Vui lòng tải lại trang.',403);}
function hpb_ai_manager_permission($r){if(!current_user_can('manage_options'))return hpb_ai_error('forbidden','Cần quyền quản trị để thay đổi cấu hình.',403);return hpb_ai_admin_nonce_ok($r)?true:hpb_ai_error('nonce','Phiên làm việc đã hết hạn. Vui lòng tải lại trang.',403);}
function hpb_ai_admin_stats(){
    global $wpdb;$t=hpb_ai_table_sessions();$m=hpb_ai_table_messages();$r=hpb_ai_table('requests');$since=gmdate('Y-m-d H:i:s',time()-30*DAY_IN_SECONDS);
    $stats=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS conversations,SUM(mode='waiting') AS waiting,SUM(mode='human') AS human,SUM(mode='closed') AS closed,SUM(customer_phone<>'' OR customer_email<>'') AS leads FROM $t WHERE created_at>=%s",$since),ARRAY_A);
    $stats['requests']=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total,SUM(state='failed') AS errors,SUM(input_tokens) AS input_tokens,SUM(output_tokens) AS output_tokens,SUM(cost) AS cost FROM $r WHERE created_at>=%s",$since),ARRAY_A);
    $stats['feedback']=$wpdb->get_row($wpdb->prepare("SELECT SUM(rating=1) AS positive,SUM(rating=-1) AS negative FROM $m WHERE created_at>=%s",$since),ARRAY_A);
    $lat=$wpdb->get_col($wpdb->prepare("SELECT latency_ms FROM $r WHERE created_at>=%s AND latency_ms>0 ORDER BY id DESC LIMIT 1000",$since));sort($lat,SORT_NUMERIC);$stats['latency']=array('sample'=>count($lat),'p50'=>$lat?$lat[(int)floor((count($lat)-1)*.5)]:0,'p95'=>$lat?$lat[(int)floor((count($lat)-1)*.95)]:0);
    $stats['errors']=$wpdb->get_results($wpdb->prepare("SELECT error_code,COUNT(*) AS total FROM $r WHERE created_at>=%s AND error_code<>'' GROUP BY error_code ORDER BY total DESC",$since),ARRAY_A);
    $stats['unanswered']=$wpdb->get_results($wpdb->prepare("SELECT s.id,s.first_query,r.error_code,r.created_at FROM $r r JOIN $t s ON r.session_id=s.id WHERE r.created_at>=%s AND r.state='failed' ORDER BY r.id DESC LIMIT 10",$since),ARRAY_A);
    $stats['health']=get_option('hpb_ai_health',array('state'=>'unknown'));$s=hpb_ai_get_settings();$stats['setup']=array('provider'=>(bool)hpb_ai_chat_api_key(),'knowledge'=>(bool)hpb_ai_kb_stats()['chunks'],'privacy'=>(bool)$s['privacy_url'],'telegram'=>hpb_ai_tg_ready(),'notifications'=>(bool)(hpb_ai_lead_webhook_url()||hpb_ai_crm_ready()||($s['zalo_oa_token']&&$s['zalo_user_id'])||hpb_ai_tg_ready()),'rates'=>(float)$s['input_price']>0&&(float)$s['output_price']>0);$stats['online']=hpb_ai_online();$stats['retention_days']=$s['retention_days'];return hpb_ai_response($stats);
}
function hpb_ai_admin_sessions($r){global $wpdb;$t=hpb_ai_table_sessions();$page=max(1,(int)$r['page']);$where='1=1';$args=array();$mode=sanitize_key($r['mode']??'');if(in_array($mode,array('ai','human','waiting','closed'),true)){$where.=' AND mode=%s';$args[]=$mode;}$q=sanitize_text_field($r['q']??'');if($q){$where.=' AND (customer_name LIKE %s OR customer_phone LIKE %s OR customer_email LIKE %s OR first_query LIKE %s)';for($i=0;$i<4;$i++)$args[]='%'.$wpdb->esc_like($q).'%';}$sql="SELECT id,first_query,customer_name,customer_phone,customer_email,mode,status,assigned_to,message_count,created_at,updated_at,channel FROM $t WHERE $where ORDER BY updated_at DESC LIMIT 25 OFFSET ".(($page-1)*25);$rows=$wpdb->get_results($args?$wpdb->prepare($sql,$args):$sql,ARRAY_A);$count="SELECT COUNT(*) FROM $t WHERE $where";$total=(int)$wpdb->get_var($args?$wpdb->prepare($count,$args):$count);return hpb_ai_response(array('rows'=>$rows,'total'=>$total,'page'=>$page));}
function hpb_ai_admin_thread($r){global $wpdb;$s=hpb_ai_session($r['id'],true);if(!$s)return hpb_ai_error('not_found','Không tìm thấy phiên.',404);unset($s['session_key'],$s['owner_hash'],$s['ext_id'],$s['user_agent'],$s['ip_address']);return hpb_ai_response(array('session'=>$s,'messages'=>hpb_ai_transcript($s['id']),'agents'=>array_map(function($u){return array('id'=>$u->ID,'name'=>$u->display_name);},get_users(array('capability'=>'hpb_ai_agent','fields'=>array('ID','display_name'))))));}
function hpb_ai_admin_act($r){
    global $wpdb;$s=hpb_ai_session($r['id'],true);if(!$s)return hpb_ai_error('not_found','Không tìm thấy phiên.',404);if(!hpb_ai_lock($s['id']))return hpb_ai_error('busy','AI đang trả lời. Vui lòng đợi vài giây.',409);
    try{
        $action=$r['action'];$data=array('updated_at'=>hpb_ai_now());
        if($action==='reply'){$text=$r['text'];if(!is_string($text)||!trim($text)||mb_strlen($text)>5000)return hpb_ai_error('text','Nhập phản hồi tối đa 5.000 ký tự.');$data['mode']='human';$data['assigned_to']=get_current_user_id();$mid=hpb_ai_message($s['id'],'agent',sanitize_textarea_field($text),array('reply_to'=>hpb_ai_reply_target($s['id'],$r['reply_to'])));do_action('hpb_ai_agent_replied',(int)$s['id'],$mid);}
        elseif($action==='claim'){$data['closed_at']=null;$data['assigned_to']=get_current_user_id();$data['mode']='human';hpb_ai_message($s['id'],'system','Chuyên viên '.wp_get_current_user()->display_name.' đã tiếp nhận cuộc trò chuyện.');}
        elseif($action==='assign'){$uid=(int)$r['agent_id'];if(!user_can($uid,'hpb_ai_agent'))return hpb_ai_error('agent','Chuyên viên không hợp lệ.');$data['assigned_to']=$uid;}
        elseif($action==='close'){$data['mode']='closed';$data['status']='resolved';$data['closed_at']=hpb_ai_now();hpb_ai_message($s['id'],'system','Cuộc trò chuyện đã được kết thúc. Cảm ơn bạn!');}
        elseif($action==='ai'){$data['mode']='ai';$data['status']='new';hpb_ai_message($s['id'],'system','Đã chuyển về trợ lý AI.');}
        elseif($action==='spam'){$data['status']='spam';$data['mode']='closed';}
        elseif($action==='delete'){if(!current_user_can('manage_options'))return hpb_ai_error('forbidden','Cần quyền quản trị để xóa.',403);hpb_ai_delete_session($s['id']);hpb_ai_audit('delete_session',$s['id']);return hpb_ai_response(array('ok'=>true));}
        else return hpb_ai_error('action','Thao tác không hợp lệ.');
        $wpdb->update(hpb_ai_table_sessions(),$data,array('id'=>$s['id']));hpb_ai_audit('agent_'.$action,$s['id']);return hpb_ai_admin_thread($r);
    }finally{hpb_ai_unlock($s['id']);}
}
function hpb_ai_admin_settings($r){
    $s=hpb_ai_get_settings();$secrets=array('api_key','fallback_key','zalo_oa_token','webhook_secret','telegram_token','crm_key');
    if($r->get_method()==='POST'){
        $look=hpb_ai_launcher_look($s);
        $input=$r->get_json_params();if(!is_array($input))return hpb_ai_error('settings','Cấu hình không hợp lệ.');
        foreach(array('brand_name','bot_name','greeting','phone','email','address','agent_name','presence_text','fallback_default_reply','zalo_user_id','model','fallback_model','business_hours','business_days','custom_prompt','guard_block_words','trusted_proxies') as $k)if(isset($input[$k])&&is_string($input[$k]))$s[$k]=mb_substr(sanitize_textarea_field($input[$k]),0,$k==='custom_prompt'?10000:2000);
        foreach(array('base_url','fallback_base_url','zalo','avatar_url','privacy_url','zalo_webhook_url','lead_webhook_url') as $k)if(isset($input[$k])){$raw=is_string($input[$k])?trim($input[$k]):'';if($k==='zalo'&&preg_match('/^\+?[0-9][0-9 .]{7,15}$/D',$raw))$raw='https://zalo.me/'.preg_replace('/[^0-9]/','',$raw);$v=esc_url_raw($raw,array('http','https'));if($v&&($k==='base_url'||$k==='fallback_base_url'||$k==='zalo_webhook_url'||$k==='lead_webhook_url')&&(!wp_http_validate_url($v)||wp_parse_url($v,PHP_URL_SCHEME)!=='https'))return hpb_ai_error('url','API và webhook phải là địa chỉ HTTPS công khai.');$s[$k]=$v;}
        // Ô "URL webhook nhận khách" thay cho khoá cũ zalo_webhook_url; sinh mã bí mật ký webhook khi có URL.
        if(isset($input['lead_webhook_url']))$s['zalo_webhook_url']='';
        if($s['lead_webhook_url']!==''&&$s['lead_webhook_secret']===''&&$s['webhook_secret']==='')$s['lead_webhook_secret']=wp_generate_password(40,false,false);
        $old_token=hpb_ai_get_settings()['telegram_token'];
        $crm_loi=hpb_ai_crm_apply_input($s,$input);if($crm_loi!=='')return hpb_ai_error('crm',$crm_loi);
        foreach(array_diff($secrets,array('crm_key')) as $k){if(!empty($input['clear_'.$k]))$s[$k]='';elseif(!empty($input[$k])&&is_string($input[$k]))$s[$k]=sanitize_text_field($input[$k]);}
        if($s['telegram_token']!==$old_token){if($s['telegram_token']!==''&&!hpb_ai_tg_valid_token($s['telegram_token']))return hpb_ai_error('telegram_token','Bot token không đúng dạng. Lấy token từ @BotFather (dạng 123456789:AA...).');delete_option('hpb_ai_tg_connected');}
        if(isset($input['telegram_chat_id'])&&is_string($input['telegram_chat_id'])){$chat=trim(sanitize_text_field($input['telegram_chat_id']));if($chat!==''&&!hpb_ai_tg_valid_chat($chat))return hpb_ai_error('telegram_chat','Chat ID không hợp lệ. Nhắn /id cho bot sau khi kết nối để lấy đúng số.');$s['telegram_chat_id']=$chat;}
        foreach(array('enabled','guard_enabled','delete_on_uninstall','fallback_enabled') as $k)if(isset($input[$k]))$s[$k]=(int)(bool)$input[$k];
        if(isset($input['skin'])&&in_array($input['skin'],array('messenger','classic'),true))$s['skin']=$input['skin'];
        foreach(array('pos_side','pos_side_m') as $k)if(isset($input[$k])&&in_array($input[$k],array('left','right'),true))$s[$k]=$input[$k];
        if(isset($input['launcher_style'])&&in_array($input['launcher_style'],array('full','icon','icon_mobile'),true))$s['launcher_style']=$input['launcher_style'];
        foreach(array('pos_x'=>400,'pos_y'=>400,'pos_x_m'=>120,'pos_y_m'=>300) as $k=>$max)if(isset($input[$k])&&is_numeric($input[$k]))$s[$k]=max(0,min($max,(int)$input[$k]));
        if(isset($input['industry'])&&is_string($input['industry'])&&($input['industry']===''||hpb_ai_industry_template($input['industry'])))$s['industry']=$input['industry'];
        if(isset($input['quick_prompts'])&&is_array($input['quick_prompts'])){$qp=array();foreach(array_slice($input['quick_prompts'],0,4) as $q){$q=is_string($q)?mb_substr(sanitize_text_field($q),0,120):'';if($q!=='')$qp[]=$q;}$s['quick_prompts']=$qp;}
        if(isset($input['fallback_rules'])&&is_array($input['fallback_rules']))$s['fallback_rules']=hpb_ai_fallback_sanitize_rules($input['fallback_rules']);
        foreach(array('retention_days'=>array(7,365),'session_days'=>array(1,90),'hourly_limit'=>array(5,300),'daily_site_limit'=>array(10,100000),'monthly_site_limit'=>array(10,1000000),'max_tokens'=>array(200,4000),'response_minutes'=>array(5,1440)) as $k=>$bounds)if(isset($input[$k]))$s[$k]=max($bounds[0],min($bounds[1],(int)$input[$k]));
        foreach(array('input_price','output_price','monthly_budget') as $k)if(isset($input[$k]))$s[$k]=max(0,(float)$input[$k]);
        foreach(array('provider','fallback_provider') as $k)if(isset($input[$k])&&in_array($input[$k],array('gemini','claude','openai',''),true))$s[$k]=$input[$k];
        if(isset($input['language'])&&in_array($input['language'],array('auto','vi','en'),true))$s['language']=$input['language'];
        if(isset($input['brand_color'])&&sanitize_hex_color($input['brand_color']))$s['brand_color']=sanitize_hex_color($input['brand_color']);
        if(!preg_match('/^\d{2}:\d{2}-\d{2}:\d{2}$/D',$s['business_hours'])||!preg_match('/^[1-7](,[1-7])*$/D',$s['business_days']))return hpb_ai_error('hours','Giờ làm việc: HH:MM-HH:MM; ngày làm việc: 1,2,3,4,5.');
        if($s['monthly_budget']>0&&(!$s['input_price']||!$s['output_price']))return hpb_ai_error('rates','Nhập đơn giá token trước khi bật giới hạn ngân sách.');
        update_option('hpb_ai_settings',$s,false);hpb_ai_audit('save_settings');if($look!==hpb_ai_launcher_look($s))hpb_ai_purge_page_cache();
    }
    $s['telegram_token_masked']=hpb_ai_mask_secret($s['telegram_token']);$s['telegram_connected']=(bool)get_option('hpb_ai_tg_connected',0);$s['telegram_webhook_url']=hpb_ai_tg_webhook_url();
    $s['lead_webhook_url']=hpb_ai_lead_webhook_url();$s['fallback_rules']=hpb_ai_fallback_rules();$s['quick_prompts']=hpb_ai_quick_prompts();$s['fallback_default_reply_default']=hpb_ai_fallback_default_reply();
    foreach($secrets as $k){$s[$k.'_configured']=(bool)$s[$k];unset($s[$k]);}unset($s['telegram_secret'],$s['lead_webhook_secret']);return hpb_ai_response($s);
}
function hpb_ai_admin_knowledge($r){
    global $wpdb;$t=hpb_ai_table('sources');
    if($r->get_method()==='POST'){
        $action=$r['action'];
        if($action==='scan'){$ids=hpb_ai_kb_candidate_ids();$offset=max(0,(int)$r['offset']);foreach(array_slice($ids,$offset,5) as $id)hpb_ai_kb_index_post($id);return hpb_ai_response(array('total'=>count($ids),'next'=>$offset+5,'done'=>$offset+5>=count($ids)));}
        if($action==='approve'){if(!hpb_ai_approve_source((int)$r['id']))return hpb_ai_error('source','Không thể duyệt nguồn.');}
        elseif($action==='withdraw'){$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",(int)$r['id']),ARRAY_A);if($row){$key=explode(':',$row['source_key']);hpb_ai_kb_delete_source($key[0]==='post'?'post':'document',$key[0]==='post'?(int)$key[1]:(int)$row['id']);$wpdb->update($t,array('state'=>'withdrawn'),array('id'=>$row['id']));hpb_ai_audit('withdraw_source',$row['id']);}}
        elseif($action==='save'){$title=sanitize_text_field($r['title']);$text=sanitize_textarea_field($r['content']);if(!$title||mb_strlen($text)<20||mb_strlen($text)>200000)return hpb_ai_error('source','Nguồn cần có tiêu đề và nội dung từ 20 đến 200.000 ký tự.');$id=(int)$r['id'];$key='document:'.wp_generate_uuid4();if($id){$old=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",$id),ARRAY_A);if($old)$key=$old['source_key'];}hpb_ai_source_draft($key,$title,esc_url_raw($r['url']),$text);}
        elseif($action==='url'){$url=esc_url_raw($r['url']);if(!$url)return hpb_ai_error('url','Nhập URL nguồn.');$res=wp_safe_remote_get($url,array('timeout'=>10,'redirection'=>2,'limit_response_size'=>1000000));if(is_wp_error($res)||wp_remote_retrieve_response_code($res)!==200)return hpb_ai_error('fetch','Không đọc được nguồn.');$type=wp_remote_retrieve_header($res,'content-type');if(stripos($type,'text/html')===false&&stripos($type,'text/plain')===false)return hpb_ai_error('format','URL cần trả HTML hoặc văn bản.');hpb_ai_source_draft('url:'.md5($url),sanitize_text_field($r['title'])?:wp_parse_url($url,PHP_URL_HOST),$url,hpb_ai_kb_clean_html(wp_remote_retrieve_body($res)));}
    }
    if((int)$r['id']&&$r->get_method()==='GET')return hpb_ai_response($wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",(int)$r['id']),ARRAY_A));
    return hpb_ai_response(array('sources'=>$wpdb->get_results("SELECT id,title,url,state,revision,approved_at,updated_at FROM $t ORDER BY updated_at DESC LIMIT 500",ARRAY_A),'stats'=>hpb_ai_kb_stats()));
}
function hpb_ai_admin_test($r){
    global $wpdb;$q=$r['question'];if(!is_string($q)||!trim($q)||mb_strlen($q)>3000)return hpb_ai_error('question','Nhập câu hỏi.');if(!hpb_ai_rate('test'))return hpb_ai_error('rate_limit','Đã đạt giới hạn kiểm thử.',429);
    $hits=hpb_ai_retrieve($q);if($r['retrieval_only'])return hpb_ai_response(array('sources'=>$hits,'guard'=>hpb_ai_guard_check($q,array('status'=>'new'))));
    $s=hpb_ai_get_settings();if(!hpb_ai_quota('site_day',(int)$s['daily_site_limit'],DAY_IN_SECONDS))return hpb_ai_error('quota','Đã đạt hạn mức ngày.',429);
    $start=microtime(true);$result=hpb_ai_chat_generate(hpb_ai_chat_system_prompt($q,$r['language']==='en'?'en':'vi',$hits),array(array('role'=>'user','content'=>$q)),null,0,false);
    $wpdb->insert(hpb_ai_table('requests'),array('session_id'=>0,'request_key'=>bin2hex(random_bytes(24)),'state'=>$result['error']?'failed':'complete','provider'=>$result['provider'],'model'=>$result['model'],'latency_ms'=>(int)((microtime(true)-$start)*1000),'input_tokens'=>$result['input_tokens'],'output_tokens'=>$result['output_tokens'],'cost'=>($result['input_tokens']*(float)$s['input_price']+$result['output_tokens']*(float)$s['output_price'])/1000000,'error_code'=>$result['error'],'created_at'=>hpb_ai_now()));
    $preview=$result['error']&&hpb_ai_fallback_enabled()?hpb_ai_fallback_reply(array(array('role'=>'user','content'=>$q))):null;
    return hpb_ai_response(array('reply'=>$result['text'],'error'=>$result['error'],'fallback'=>$preview?$preview['text']:'','fallback_handoff'=>$preview?(bool)$preview['handoff']:false,'sources'=>$hits,'seconds'=>round(microtime(true)-$start,2)));
}
function hpb_ai_admin_delivery($r){global $wpdb;$t=hpb_ai_table('jobs');if($r->get_method()==='POST'){$wpdb->update($t,array('state'=>'pending','attempts'=>0,'available_at'=>hpb_ai_now()),array('id'=>(int)$r['id'],'state'=>'failed'));hpb_ai_audit('retry_delivery',(int)$r['id']);}return hpb_ai_response(array('jobs'=>$wpdb->get_results("SELECT id,session_id,channel,state,attempts,last_error,created_at FROM $t ORDER BY id DESC LIMIT 100",ARRAY_A),'cron'=>wp_next_scheduled('hpb_ai_jobs'),'configured'=>(bool)(hpb_ai_lead_webhook_url()||hpb_ai_crm_ready()||hpb_ai_get_settings()['zalo_oa_token'])));}
add_action('rest_api_init',function(){foreach(array('stats'=>array('GET','hpb_ai_admin_stats',false),'sessions'=>array('GET','hpb_ai_admin_sessions',false),'thread'=>array('GET','hpb_ai_admin_thread',false),'action'=>array('POST','hpb_ai_admin_act',false),'attachment'=>array('GET','hpb_ai_attachment',false),'settings'=>array('GET,POST','hpb_ai_admin_settings',true),'knowledge'=>array('GET,POST','hpb_ai_admin_knowledge',true),'test'=>array('POST','hpb_ai_admin_test',true),'delivery'=>array('GET,POST','hpb_ai_admin_delivery',true),'industry'=>array('GET','hpb_ai_admin_industry',true),'missed'=>array('GET,POST','hpb_ai_admin_missed',true),'lead-webhook'=>array('GET,POST','hpb_ai_admin_lead_webhook',true),'crm'=>array('POST','hpb_ai_admin_crm',true)) as $route=>$v)register_rest_route('hpb/v1','/admin/'.$route,array('methods'=>$v[0],'callback'=>$v[1],'permission_callback'=>$v[2]?'hpb_ai_manager_permission':'hpb_ai_agent_permission'));});
add_action('rest_api_init',function(){register_rest_route('hpb/v1','/admin/document',array('methods'=>'POST','permission_callback'=>'hpb_ai_manager_permission','callback'=>function($r){$f=$r->get_file_params()['document']??null;if(!$f||$f['error']||$f['size']>2000000)return hpb_ai_error('file','PDF tối đa 2 MB.');if(substr(file_get_contents($f['tmp_name'],false,null,0,5),0,5)!=='%PDF-')return hpb_ai_error('file','Đây không phải PDF hợp lệ.');try{require_once HPB_AI_CHATBOT_PATH.'vendor/autoload.php';$parser=new Smalot\PdfParser\Parser();$doc=$parser->parseFile($f['tmp_name']);$text=mb_substr($doc->getText(),0,200000);if(mb_strlen(trim($text))<20)return hpb_ai_error('pdf_text','PDF không có đủ văn bản. Hãy dùng bản PDF có thể chọn chữ hoặc nhập nội dung thủ công.');return hpb_ai_response(array('text'=>$text));}catch(Throwable $e){return hpb_ai_error('pdf','Không đọc được PDF. Thử TXT/Markdown hoặc PDF không mã hóa.');}}));});

/** Mẫu theo ngành: trả nội dung mẫu để trang cài đặt điền sẵn vào các ô. Chỉ lưu khi người dùng bấm "Lưu tất cả cài đặt". */
function hpb_ai_admin_industry($r){
    $id=is_string($r['id'])?sanitize_key($r['id']):'';$tpl=hpb_ai_industry_template($id);
    if(!$tpl)return hpb_ai_error('industry','Ngành không hợp lệ.');
    return hpb_ai_response(array('id'=>$id,'label'=>$tpl['label'],'custom_prompt'=>$tpl['custom_prompt'],'greeting'=>$tpl['greeting'],'quick_prompts'=>$tpl['quick_prompts'],'fallback_rules'=>$tpl['fallback_rules']));
}

/** Các câu đã xử lý (đã thêm vào kho kiến thức hoặc bỏ qua) ở tab "Câu hỏi hụt". Lưu mã tin nhắn của khách. */
function hpb_ai_missed_done(){$done=get_option('hpb_ai_missed_done',array());return is_array($done)?array_map('intval',$done):array();}
function hpb_ai_missed_mark($message_id){$done=hpb_ai_missed_done();$done[]=(int)$message_id;$done=array_slice(array_values(array_unique($done)),-3000);update_option('hpb_ai_missed_done',$done,false);}

/** Gom các câu AI trả lời chưa đạt trong 30 ngày: khách bấm "Chưa đúng", rơi vào kịch bản dự phòng, AI lỗi, hoặc phải chuyển chuyên viên. */
function hpb_ai_missed_items(){
    global $wpdb;$m=hpb_ai_table_messages();$rq=hpb_ai_table('requests');$au=hpb_ai_table('audit');
    $since=gmdate('Y-m-d H:i:s',time()-30*DAY_IN_SECONDS);$found=array();
    $add=function($qid,$sid,$reason,$at)use(&$found){$qid=(int)$qid;if($qid>0&&!isset($found[$qid]))$found[$qid]=array('message_id'=>$qid,'session_id'=>(int)$sid,'reason'=>$reason,'created_at'=>(string)$at);};
    $rows=$wpdb->get_results($wpdb->prepare("SELECT a.session_id,a.created_at,(SELECT MAX(u.id) FROM $m u WHERE u.session_id=a.session_id AND u.role='user' AND u.id<a.id) AS qid FROM $m a WHERE a.role='assistant' AND a.rating=-1 AND a.created_at>=%s ORDER BY a.id DESC LIMIT 100",$since),ARRAY_A);
    foreach((array)$rows as $row)$add($row['qid'],$row['session_id'],'rating',$row['created_at']);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT r.session_id,r.provider,r.created_at,u.id AS qid FROM $rq r JOIN $m u ON u.session_id=r.session_id AND u.request_id=r.request_key AND u.role='user' WHERE r.created_at>=%s AND r.session_id>0 AND (r.provider='tu-dong' OR r.state='failed') ORDER BY r.id DESC LIMIT 100",$since),ARRAY_A);
    foreach((array)$rows as $row)$add($row['qid'],$row['session_id'],$row['provider']==='tu-dong'?'fallback':'error',$row['created_at']);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT object_id AS session_id,created_at FROM $au WHERE action='handoff' AND object_id>0 AND created_at>=%s ORDER BY id DESC LIMIT 100",$since),ARRAY_A);
    foreach((array)$rows as $row){$qid=(int)$wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM $m WHERE session_id=%d AND role='user' AND created_at<=%s",(int)$row['session_id'],$row['created_at']));$add($qid,$row['session_id'],'handoff',$row['created_at']);}
    foreach(hpb_ai_missed_done() as $id)unset($found[$id]);
    usort($found,function($a,$b){return strcmp($b['created_at'],$a['created_at']);});
    $out=array();
    foreach(array_slice($found,0,60) as $item){
        $question=(string)$wpdb->get_var($wpdb->prepare("SELECT content FROM $m WHERE id=%d AND role='user'",$item['message_id']));if(trim($question)==='')continue;
        $item['question']=$question;
        $item['answer']=(string)$wpdb->get_var($wpdb->prepare("SELECT content FROM $m WHERE session_id=%d AND id>%d AND role='assistant' ORDER BY id LIMIT 1",$item['session_id'],$item['message_id']));
        $out[]=$item;
    }
    return $out;
}
function hpb_ai_admin_missed($r){
    global $wpdb;
    if($r->get_method()==='POST'){
        $input=$r->get_json_params();if(!is_array($input))return hpb_ai_error('missed','Dữ liệu không hợp lệ.');
        $action=isset($input['action'])&&is_string($input['action'])?$input['action']:'';$id=isset($input['message_id'])?(int)$input['message_id']:0;
        $question=$id?(string)$wpdb->get_var($wpdb->prepare('SELECT content FROM '.hpb_ai_table_messages()." WHERE id=%d AND role='user'",$id)):'';
        if(trim($question)==='')return hpb_ai_error('not_found','Không tìm thấy câu hỏi này.',404);
        if($action==='learn'){
            $answer=isset($input['answer'])&&is_string($input['answer'])?trim(sanitize_textarea_field($input['answer'])):'';
            if(mb_strlen($answer)<10||mb_strlen($answer)>5000)return hpb_ai_error('answer','Nhập câu trả lời đúng, từ 10 đến 5.000 ký tự.');
            $question=trim(sanitize_textarea_field($question));
            $title='Hỏi đáp: '.mb_substr(preg_replace('/\s+/u',' ',$question),0,110);
            $source=hpb_ai_source_draft('document:'.wp_generate_uuid4(),$title,'',"Câu hỏi của khách: ".$question."\n\nCâu trả lời: ".$answer);
            if(!$source)return hpb_ai_error('source','Chưa tạo được mục kiến thức.',500);
            hpb_ai_missed_mark($id);hpb_ai_audit('missed_learn',$source);
            return hpb_ai_response(array('ok'=>true,'source_id'=>(int)$source,'message'=>'Đã thêm vào kho kiến thức ở trạng thái chờ duyệt. Vào tab Kiến thức để duyệt.','items'=>hpb_ai_missed_items()));
        }
        if($action==='skip'){hpb_ai_missed_mark($id);hpb_ai_audit('missed_skip',$id);return hpb_ai_response(array('ok'=>true,'items'=>hpb_ai_missed_items()));}
        return hpb_ai_error('action','Thao tác không hợp lệ.');
    }
    return hpb_ai_response(array('items'=>hpb_ai_missed_items()));
}

/** Webhook nhận khách (đẩy lead ra Google Sheet, CRM...): xem trạng thái, gửi thử, lấy đoạn mã Apps Script có sẵn mã bí mật, đổi mã bí mật. */
function hpb_ai_admin_lead_webhook($r){
    if($r->get_method()==='POST'){
        $input=$r->get_json_params();if(!is_array($input))$input=array();
        $action=isset($input['action'])&&is_string($input['action'])?$input['action']:'';
        if(isset($input['lead_webhook_url'])&&is_string($input['lead_webhook_url'])&&trim($input['lead_webhook_url'])!==''){
            $url=esc_url_raw(trim($input['lead_webhook_url']),array('https'));
            if($url===''||!wp_http_validate_url($url)||wp_parse_url($url,PHP_URL_SCHEME)!=='https')return hpb_ai_error('url','URL webhook phải là địa chỉ HTTPS công khai.');
            $s=hpb_ai_get_settings();if($url!==$s['lead_webhook_url']){$s['lead_webhook_url']=$url;$s['zalo_webhook_url']='';update_option('hpb_ai_settings',$s,false);hpb_ai_audit('save_settings');}
        }
        if($action==='script')return hpb_ai_response(array('script'=>hpb_ai_lead_apps_script(hpb_ai_lead_webhook_secret())));
        if($action==='rotate'){$s=hpb_ai_get_settings();$s['lead_webhook_secret']=wp_generate_password(40,false,false);$s['webhook_secret']='';update_option('hpb_ai_settings',$s,false);hpb_ai_audit('lead_webhook_rotate');return hpb_ai_response(array('ok'=>true,'message'=>'Đã đổi mã bí mật. Nhớ cập nhật mã mới ở nơi nhận.','script'=>hpb_ai_lead_apps_script($s['lead_webhook_secret'])));}
        if($action==='test'){
            if(hpb_ai_lead_webhook_url()==='')return hpb_ai_error('url','Nhập URL webhook (HTTPS) trước khi gửi thử.');
            $sent=hpb_ai_lead_webhook_send(hpb_ai_lead_payload(array('id'=>0,'customer_name'=>'Khách thử','customer_phone'=>'0900000000','customer_email'=>'khach-thu@example.com','first_query'=>'Tin thử từ trang cài đặt Trợ lý AI','page_url'=>home_url('/')),'test:'.time()));
            if(!$sent['ok'])return hpb_ai_error('delivery','Gửi thử chưa thành công'.($sent['code']?' (mã HTTP '.(int)$sent['code'].')':' (không kết nối được)').'. Kiểm tra lại URL và quyền truy cập của nơi nhận.',502);
            return hpb_ai_response(array('ok'=>true,'message'=>'Đã gửi thử (mã HTTP '.(int)$sent['code'].'). Kiểm tra nơi nhận xem đã có dòng "Khách thử" chưa.'));
        }
        return hpb_ai_error('action','Thao tác không hợp lệ.');
    }
    return hpb_ai_response(array('url'=>hpb_ai_lead_webhook_url(),'configured'=>hpb_ai_lead_webhook_url()!=='','script'=>hpb_ai_lead_apps_script()));
}
