<?php
if (!defined('ABSPATH')) exit;
function hpb_ai_v3_install() {
    global $wpdb;
    hpb_ai_install_tables();
    foreach (array('sessions'=>array('owner_hash'=>"varchar(64) NOT NULL DEFAULT ''",'expires_at'=>"datetime DEFAULT NULL",'mode'=>"varchar(20) NOT NULL DEFAULT 'ai'",'assigned_to'=>"bigint unsigned NOT NULL DEFAULT 0",'consent_at'=>"datetime DEFAULT NULL",'language'=>"varchar(5) NOT NULL DEFAULT 'vi'",'closed_at'=>"datetime DEFAULT NULL"), 'messages'=>array('sources'=>"longtext DEFAULT NULL",'request_id'=>"varchar(64) NOT NULL DEFAULT ''",'state'=>"varchar(20) NOT NULL DEFAULT 'complete'",'attachment_id'=>"bigint unsigned DEFAULT 0")) as $name=>$cols) {
        $table=hpb_ai_table($name);$existing=$wpdb->get_col("SHOW COLUMNS FROM `$table`");
        foreach($cols as $key=>$ddl) if(!in_array($key,$existing,true)) $wpdb->query("ALTER TABLE `$table` ADD COLUMN `$key` $ddl");
    }
    $c=$wpdb->get_charset_collate();
    $schemas=array(
        'requests'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, session_id bigint unsigned NOT NULL, request_key varchar(64) NOT NULL, state varchar(20) NOT NULL, result longtext NULL, provider varchar(40) DEFAULT '', model varchar(100) DEFAULT '', latency_ms int DEFAULT 0, input_tokens int DEFAULT 0, output_tokens int DEFAULT 0, cost decimal(12,6) DEFAULT 0, error_code varchar(60) DEFAULT '', created_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY request_key (request_key), KEY created_at (created_at)",
        'limits'=>"bucket varchar(100) NOT NULL, hits int NOT NULL DEFAULT 0, expires_at datetime NOT NULL, PRIMARY KEY (bucket), KEY expires_at (expires_at)",
        'jobs'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, session_id bigint unsigned NOT NULL, event_key varchar(100) NOT NULL, channel varchar(20) NOT NULL, state varchar(20) NOT NULL DEFAULT 'pending', attempts int NOT NULL DEFAULT 0, available_at datetime NOT NULL, last_error varchar(120) DEFAULT '', created_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY event_key (event_key), KEY state_due (state,available_at)",
        'sources'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, source_key varchar(100) NOT NULL, title varchar(255) NOT NULL, url varchar(500) DEFAULT '', content longtext NOT NULL, approved_content longtext NULL, state varchar(20) NOT NULL DEFAULT 'draft', revision int NOT NULL DEFAULT 1, approved_at datetime NULL, updated_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY source_key (source_key)",
        'attachments'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, session_id bigint unsigned NOT NULL, mime varchar(50) NOT NULL, data longblob NOT NULL, name varchar(100) NOT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), KEY session_id (session_id)",
        'audit'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, actor bigint unsigned NOT NULL DEFAULT 0, action varchar(80) NOT NULL, object_id bigint unsigned NOT NULL DEFAULT 0, created_at datetime NOT NULL, PRIMARY KEY (id), KEY created_at (created_at)"
    );
    foreach($schemas as $name=>$schema) $wpdb->query('CREATE TABLE IF NOT EXISTS '.hpb_ai_table($name)." ($schema) $c ENGINE=InnoDB");
    $admin=get_role('administrator');if($admin)$admin->add_cap('hpb_ai_agent');
    add_role('hpb_ai_agent',__('Chuyên viên tư vấn','hpb-ai-chatbot'),array('read'=>true,'hpb_ai_agent'=>true));
    if(!wp_next_scheduled('hpb_ai_jobs'))wp_schedule_event(time()+60,'hpb_minute','hpb_ai_jobs');
    if(!wp_next_scheduled('hpb_ai_cleanup'))wp_schedule_event(time()+3600,'daily','hpb_ai_cleanup');
    // Keep existing approved knowledge during upgrade; import sources without changing their index.
    if(!(int)$wpdb->get_var('SELECT COUNT(*) FROM '.hpb_ai_table('sources'))){
        $rows=$wpdb->get_results('SELECT source_type,source_id,title,url,content FROM '.hpb_ai_table_kb().' ORDER BY source_type,source_id,chunk_index',ARRAY_A);
        $sources=array();foreach($rows as $r){$key=$r['source_type'].':'.$r['source_id'];if(!isset($sources[$key]))$sources[$key]=array('source_key'=>$key,'title'=>$r['title'],'url'=>$r['url'],'content'=>'');$sources[$key]['content'].=$r['content']."\n";}
        foreach($sources as $r)$wpdb->insert(hpb_ai_table('sources'),array_merge($r,array('approved_content'=>$r['content'],'state'=>'approved','approved_at'=>hpb_ai_now(),'updated_at'=>hpb_ai_now())));
    }
    update_option('hpb_ai_v3_schema','3.0.0',false);
}
add_filter('cron_schedules',function($s){$s['hpb_minute']=array('interval'=>60,'display'=>'Every minute');return $s;});
function hpb_ai_audit($action,$id=0){global $wpdb;$wpdb->insert(hpb_ai_table('audit'),array('actor'=>get_current_user_id(),'action'=>sanitize_key($action),'object_id'=>(int)$id,'created_at'=>hpb_ai_now()));}
function hpb_ai_owner(){ $cookie=$_COOKIE['hpb_ai_visitor']??'';if(!preg_match('/^[a-f0-9]{64}$/D',$cookie))return '';return hash_hmac('sha256',$cookie,wp_salt('auth')); }
function hpb_ai_csrf(){return hash_hmac('sha256',hpb_ai_owner(),wp_salt('nonce'));}
function hpb_ai_cookie(){
    if(!hpb_ai_owner()) { $value=bin2hex(random_bytes(32));setcookie('hpb_ai_visitor',$value,array('expires'=>time()+30*DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));$_COOKIE['hpb_ai_visitor']=$value; }
}
function hpb_ai_session($id,$agent=false){global $wpdb;$s=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.hpb_ai_table_sessions().' WHERE id=%d',(int)$id),ARRAY_A);if(!$s)return null;if($agent&&current_user_can('hpb_ai_agent'))return $s;if(!hpb_ai_owner()||!hash_equals($s['owner_hash'],hpb_ai_owner())||!$s['expires_at']||strtotime($s['expires_at'].' UTC')<time())return null;return $s;}
function hpb_ai_new_session($language='vi'){
    global $wpdb;$settings=hpb_ai_get_settings();$wpdb->insert(hpb_ai_table_sessions(),array('session_key'=>bin2hex(random_bytes(32)),'owner_hash'=>hpb_ai_owner(),'expires_at'=>gmdate('Y-m-d H:i:s',time()+(int)$settings['session_days']*DAY_IN_SECONDS),'created_at'=>hpb_ai_now(),'updated_at'=>hpb_ai_now(),'language'=>$language,'ip_address'=>'','device_type'=>wp_is_mobile()?'mobile':'desktop'));
    return hpb_ai_session($wpdb->insert_id);
}
function hpb_ai_public_session($s){return array('id'=>(int)$s['id'],'title'=>$s['first_query']?:__('Cuộc trò chuyện mới','hpb-ai-chatbot'),'mode'=>$s['mode'],'status'=>$s['status'],'language'=>$s['language'],'has_lead'=>(bool)($s['customer_phone']||$s['customer_email']),'updated_at'=>$s['updated_at'],'expires_at'=>$s['expires_at']);}
function hpb_ai_message($sid,$role,$text,$extra=array()){
    global $wpdb;$wpdb->insert(hpb_ai_table_messages(),array_merge(array('session_id'=>(int)$sid,'role'=>$role,'content'=>$text,'created_at'=>hpb_ai_now()),$extra));$id=(int)$wpdb->insert_id;
    $wpdb->query($wpdb->prepare('UPDATE '.hpb_ai_table_sessions().' SET message_count=message_count+1, updated_at=%s WHERE id=%d',hpb_ai_now(),$sid));
    if($role==='user')$wpdb->query($wpdb->prepare('UPDATE '.hpb_ai_table_sessions()." SET first_query=%s WHERE id=%d AND (first_query IS NULL OR first_query='')",mb_substr($text,0,120),$sid));
    do_action('hpb_ai_message_saved',$id,(int)$sid,$role,$text,$extra);
    return $id;
}
function hpb_ai_transcript($sid,$after=0){global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT id,role,content,rating,flag,created_at,sources,state,attachment_id,reply_to FROM '.hpb_ai_table_messages().' WHERE session_id=%d AND id>%d ORDER BY id DESC LIMIT 100',(int)$sid,(int)$after),ARRAY_A);foreach($rows as &$r){$r['sources']=json_decode($r['sources']?:'[]',true)?:array();$r['id']=(int)$r['id'];$r['attachment_id']=(int)$r['attachment_id'];}unset($r);return hpb_ai_with_quotes(array_reverse($rows));}
function hpb_ai_lock($id){global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)','hpbai_'.substr(md5($wpdb->prefix),0,12).'_'.$id))===1;}
function hpb_ai_unlock($id){global $wpdb;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)','hpbai_'.substr(md5($wpdb->prefix),0,12).'_'.$id));}
function hpb_ai_client_ip(){
    $ip=$_SERVER['REMOTE_ADDR']??'0.0.0.0';$s=hpb_ai_get_settings();$trusted=preg_split('/[\s,]+/',trim($s['trusted_proxies']));
    if(in_array($ip,$trusted,true)) { $chain=array_filter(array_map('trim',explode(',',$_SERVER['HTTP_X_FORWARDED_FOR']??'')));$chain[]=$ip;foreach(array_reverse($chain) as $candidate){if(!filter_var($candidate,FILTER_VALIDATE_IP))return $ip;if(!in_array($candidate,$trusted,true))return $candidate;} }
    return filter_var($ip,FILTER_VALIDATE_IP)?$ip:'0.0.0.0';
}
function hpb_ai_quota($scope,$limit,$seconds){global $wpdb;$key=$scope.':'.(int)floor(time()/$seconds);$t=hpb_ai_table('limits');$wpdb->query($wpdb->prepare("INSERT INTO $t (bucket,hits,expires_at) VALUES (%s,1,%s) ON DUPLICATE KEY UPDATE hits=hits+1",$key,gmdate('Y-m-d H:i:s',time()+$seconds*2)));return (int)$wpdb->get_var($wpdb->prepare("SELECT hits FROM $t WHERE bucket=%s",$key))<=(int)$limit;}
function hpb_ai_rate($scope='chat'){$s=hpb_ai_get_settings();$ip=substr(hash_hmac('sha256',hpb_ai_client_ip(),wp_salt('auth')),0,32);return hpb_ai_quota($scope.':ip:'.$ip,$scope==='chat'?(int)$s['hourly_limit']:($scope==='bootstrap'?3000:120),3600);}
function hpb_ai_online(){
    $s=hpb_ai_get_settings();$now=current_datetime();$parts=explode('-',$s['business_hours']);$clock=$now->format('H:i');return in_array($now->format('N'),explode(',',$s['business_days']),true)&&count($parts)===2&&$clock>=$parts[0]&&$clock<$parts[1];
}
function hpb_ai_delete_session($id){global $wpdb;foreach(array('messages','requests','jobs','attachments') as $t)$wpdb->delete(hpb_ai_table($t),array('session_id'=>(int)$id));$wpdb->delete(hpb_ai_table_sessions(),array('id'=>(int)$id));}
add_action('hpb_ai_cleanup',function(){global $wpdb;$days=(int)hpb_ai_get_settings()['retention_days'];$cut=gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS);$ids=$wpdb->get_col($wpdb->prepare('SELECT id FROM '.hpb_ai_table_sessions().' WHERE updated_at<%s LIMIT 500',$cut));foreach($ids as $id)hpb_ai_delete_session($id);$wpdb->query($wpdb->prepare('DELETE FROM '.hpb_ai_table('limits').' WHERE expires_at<%s',hpb_ai_now()));$wpdb->query($wpdb->prepare('DELETE FROM '.hpb_ai_table('audit').' WHERE created_at<%s',$cut));});
function hpb_ai_source_draft($key,$title,$url,$content){global $wpdb;$t=hpb_ai_table('sources');$old=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE source_key=%s",$key),ARRAY_A);$data=array('title'=>mb_substr($title,0,255),'url'=>esc_url_raw($url),'content'=>mb_substr($content,0,200000),'state'=>'draft','updated_at'=>hpb_ai_now());if($old){if($old['content']===$data['content'])return (int)$old['id'];$data['revision']=(int)$old['revision']+1;$wpdb->update($t,$data,array('id'=>$old['id']));return (int)$old['id'];}$wpdb->insert($t,array_merge($data,array('source_key'=>$key)));return (int)$wpdb->insert_id;}
function hpb_ai_kb_index_post($id){$p=get_post($id);$cfg=hpb_ai_kb_settings();if(!$p||$p->post_status!=='publish'||$p->post_password||in_array((int)$id,$cfg['exclude_ids'],true)){hpb_ai_kb_delete_source('post',$id);return 0;}return hpb_ai_source_draft('post:'.$id,get_the_title($p),get_permalink($p),hpb_ai_kb_post_text($p));}
function hpb_ai_approve_source($id){global $wpdb;$r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.hpb_ai_table('sources').' WHERE id=%d',$id),ARRAY_A);if(!$r)return false;$key=explode(':',$r['source_key']);$type=$key[0]==='post'?'post':'document';$source_id=$type==='post'?(int)$key[1]:(int)$id;
    if($type==='post'){ $post=get_post($source_id);if(!$post||$post->post_status!=='publish'||$post->post_password)return false; }
    $wpdb->query('START TRANSACTION');hpb_ai_kb_store_chunks($type,$source_id,$r['title'],$r['url'],hpb_ai_kb_chunk($r['content']));$wpdb->update(hpb_ai_table('sources'),array('approved_content'=>$r['content'],'state'=>'approved','approved_at'=>hpb_ai_now()),array('id'=>$id));$wpdb->query('COMMIT');hpb_ai_audit('approve_source',$id);return true;
}
add_action('save_post',function($id,$p){if(wp_is_post_revision($id)||wp_is_post_autosave($id)||!in_array($p->post_type,hpb_ai_kb_settings()['post_types'],true))return;hpb_ai_kb_index_post($id);},20,2);
add_action('transition_post_status',function($new,$old,$p){if($new!=='publish'&&$old==='publish'){hpb_ai_kb_delete_source('post',$p->ID);global $wpdb;$wpdb->update(hpb_ai_table('sources'),array('state'=>'withdrawn','approved_content'=>null),array('source_key'=>'post:'.$p->ID));}},10,3);
add_action('deleted_post',function($id){hpb_ai_kb_delete_source('post',$id);global $wpdb;$wpdb->delete(hpb_ai_table('sources'),array('source_key'=>'post:'.$id));});
add_filter('wp_privacy_personal_data_exporters',function($items){$items['hpb-ai']=array('exporter_friendly_name'=>'HPB AI','callback'=>function($email,$page=1){global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT id FROM '.hpb_ai_table_sessions().' WHERE customer_email=%s ORDER BY id LIMIT 50 OFFSET %d',$email,($page-1)*50),ARRAY_A);$data=array();foreach($rows as $r)$data[]=array('group_id'=>'hpb-ai','group_label'=>'AI conversations','item_id'=>'hpb-ai-'.$r['id'],'data'=>array(array('name'=>'Conversation','value'=>wp_json_encode(hpb_ai_transcript($r['id']),JSON_UNESCAPED_UNICODE))));return array('data'=>$data,'done'=>count($rows)<50);});return $items;});
add_filter('wp_privacy_personal_data_erasers',function($items){$items['hpb-ai']=array('eraser_friendly_name'=>'HPB AI','callback'=>function($email,$page=1){global $wpdb;$ids=$wpdb->get_col($wpdb->prepare('SELECT id FROM '.hpb_ai_table_sessions().' WHERE customer_email=%s LIMIT 50',$email));foreach($ids as $id)hpb_ai_delete_session($id);return array('items_removed'=>(bool)$ids,'items_retained'=>false,'messages'=>array(),'done'=>count($ids)<50);});return $items;});
