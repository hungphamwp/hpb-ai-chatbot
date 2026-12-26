<?php
if(!defined('WP_UNINSTALL_PLUGIN'))exit;
$s=get_option('hpb_ai_settings',array());
wp_clear_scheduled_hook('hpb_ai_jobs');wp_clear_scheduled_hook('hpb_ai_cleanup');
// Gỡ webhook Telegram để Telegram không tiếp tục gọi vào site sau khi xoá plugin.
if(is_array($s)&&!empty($s['telegram_token'])&&is_string($s['telegram_token']))wp_remote_post('https://api.telegram.org/bot'.$s['telegram_token'].'/deleteWebhook',array('timeout'=>8));
$zb=get_option('hpb_ai_zalo_bot');if(is_array($zb)&&!empty($zb['token']))wp_remote_post('https://bot-api.zaloplatforms.com/bot'.$zb['token'].'/deleteWebhook',array('timeout'=>8));
$fb=get_option('hpb_ai_so_fb');if(is_array($fb)&&!empty($fb['token'])&&!empty($fb['page_id']))wp_remote_request('https://graph.facebook.com/v27.0/'.$fb['page_id'].'/subscribed_apps',array('method'=>'DELETE','timeout'=>8,'headers'=>array('Authorization'=>'Bearer '.$fb['token'])));
$admin=get_role('administrator');if($admin)$admin->remove_cap('hpb_ai_agent');remove_role('hpb_ai_agent');
// Data is retained unless an administrator explicitly enabled deletion before uninstall.
if(empty($s['delete_on_uninstall']))return;
global $wpdb;foreach(array('sessions','messages','knowledge','kb_terms','sources','requests','limits','jobs','attachments','audit','inbound') as $name)$wpdb->query('DROP TABLE IF EXISTS `'.$wpdb->prefix.'ai_'.$name.'`');
foreach(array('hpb_ai_settings','hpb_ai_v3_schema','hpb_ai_db_version','hpb_ai_health','hpb_ai_kb_last_build','hpb_ai_tg_last','hpb_ai_tg_recent','hpb_ai_tg_connected','hpb_ai_tg_bot','hpb_ai_tg_paused','hpb_ai_missed_done','hpb_ai_zalo_bot','hpb_zb_recent','hpb_zb_error','hpb_ai_so_fb','hpb_ai_so_oa','hpb_ai_so_err_fb','hpb_ai_so_err_oa','hpb_ai_social_schema','hpb_ai_inbox_schema','hpb_ai_tt_schema','hpb_ai_tt_tg') as $key)delete_option($key);
