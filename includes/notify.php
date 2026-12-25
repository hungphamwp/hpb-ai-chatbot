<?php
if(!defined('ABSPATH'))exit;
/**
 * Thông báo khi có khách để lại liên hệ (lead):
 *  - Webhook "đẩy khách ra ngoài": POST JSON tới URL HTTPS do chủ site nhập (Google Apps Script, Make, n8n, CRM...).
 *  - CRM (Bitrix24, HubSpot, Getfly): xem crm.php.
 *  - Zalo OA (nếu đã cấu hình token + người nhận).
 * Việc gửi nằm trong hàng đợi (bảng ai_jobs): chạy ngay sau khi đã trả lời khách, lỗi thì WP-Cron tự thử lại tối đa 5 lần.
 * Không bao giờ ghi thông tin liên hệ của khách ra file trên web.
 */

/** URL webhook nhận lead. Khoá cũ zalo_webhook_url (bản 3.0) vẫn được dùng nếu chưa nhập khoá mới. */
function hpb_ai_lead_webhook_url() {
    $s = hpb_ai_get_settings();
    $url = trim((string) $s['lead_webhook_url']);
    if ($url === '') $url = trim((string) $s['zalo_webhook_url']);
    if ($url === '' || wp_parse_url($url, PHP_URL_SCHEME) !== 'https') return '';
    return $url;
}

/** Mã bí mật ký webhook; chưa có thì tự sinh và lưu lại. */
function hpb_ai_lead_webhook_secret() {
    $s = hpb_ai_get_settings();
    $secret = trim((string) $s['lead_webhook_secret']);
    if ($secret === '') $secret = trim((string) $s['webhook_secret']);
    if ($secret !== '') return $secret;
    $saved = get_option('hpb_ai_settings', array());
    if (!is_array($saved)) $saved = array();
    $secret = wp_generate_password(40, false, false);
    $saved['lead_webhook_secret'] = $secret;
    update_option('hpb_ai_settings', $saved, false);
    return $secret;
}

/** Chuỗi dùng để ký trong thân JSON (cho nơi nhận không đọc được header, ví dụ Google Apps Script). */
function hpb_ai_lead_sign_fields($payload, $secret) {
    $base = implode('|', array((string) $payload['event_id'], (string) $payload['time'], (string) $payload['session_id'], (string) $payload['name'], (string) $payload['phone'], (string) $payload['email']));
    return hash_hmac('sha256', $base, $secret);
}

/** Dữ liệu gửi đi cho 1 lead. */
function hpb_ai_lead_payload($session, $event_id) {
    global $wpdb;
    $s = hpb_ai_get_settings();
    $sid = (int) ($session['id'] ?? 0);
    $last = '';
    if ($sid) $last = (string) $wpdb->get_var($wpdb->prepare('SELECT content FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND role='user' ORDER BY id DESC LIMIT 1", $sid));
    $payload = array(
        'event'        => 'lead.created',
        'event_id'     => (string) $event_id,
        'time'         => wp_date('Y-m-d H:i:s'),
        'time_utc'     => gmdate('c'),
        'brand'        => (string) $s['brand_name'],
        'site'         => home_url('/'),
        'session_id'   => $sid,
        'name'         => (string) ($session['customer_name'] ?? ''),
        'phone'        => (string) ($session['customer_phone'] ?? ''),
        'email'        => (string) ($session['customer_email'] ?? ''),
        'need'         => mb_substr(trim(wp_strip_all_tags((string) ($session['first_query'] ?? ''))), 0, 500),
        'last_message' => mb_substr(trim(wp_strip_all_tags($last)), 0, 1000),
        'page_url'     => esc_url_raw((string) ($session['page_url'] ?? '')),
        'inbox'        => admin_url('admin.php?page=hpb-ai-dashboard'),
    );
    $payload['signature'] = hpb_ai_lead_sign_fields($payload, hpb_ai_lead_webhook_secret());
    return $payload;
}

/**
 * Gửi 1 payload tới webhook. Header X-HPB-Signature = "sha256=" + HMAC-SHA256(thân JSON, mã bí mật).
 * Trả về array('ok' => bool, 'code' => mã HTTP, 'error' => mô tả ngắn).
 */
function hpb_ai_lead_webhook_send($payload) {
    $url = hpb_ai_lead_webhook_url();
    if ($url === '' || !wp_http_validate_url($url)) return array('ok' => false, 'code' => 0, 'error' => 'invalid_url');
    $json = wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headers = array(
        'Content-Type'    => 'application/json; charset=utf-8',
        'X-HPB-Signature' => 'sha256=' . hash_hmac('sha256', (string) $json, hpb_ai_lead_webhook_secret()),
        'X-HPB-Event-ID'  => (string) ($payload['event_id'] ?? ''),
    );
    // Google Apps Script trả 302 sang trang kết quả sau khi đã chạy doPost, nên cho phép đi theo tối đa 3 lần chuyển hướng.
    $response = wp_safe_remote_post($url, array('timeout' => 6, 'redirection' => 3, 'headers' => $headers, 'body' => $json, 'limit_response_size' => 20000));
    if (is_wp_error($response)) {
        error_log('[hpb-ai-chatbot] Webhook lead loi: ' . $response->get_error_message());
        return array('ok' => false, 'code' => 0, 'error' => 'network');
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    $ok = $code >= 200 && $code < 300;
    if (!$ok) error_log('[hpb-ai-chatbot] Webhook lead tra ma HTTP ' . $code);
    return array('ok' => $ok, 'code' => $code, 'error' => $ok ? '' : 'delivery_http_' . $code);
}

function hpb_ai_notify_lead($session,$lead=array(),$query='',$reply=''){
    global $wpdb;$s=hpb_ai_get_settings();$channels=array();if(hpb_ai_lead_webhook_url())$channels[]='webhook';if(hpb_ai_crm_ready())$channels[]='crm';if($s['zalo_oa_token']&&$s['zalo_user_id'])$channels[]='zalo';
    foreach($channels as $channel){$wpdb->query($wpdb->prepare('INSERT IGNORE INTO '.hpb_ai_table('jobs')." (session_id,event_key,channel,state,available_at,created_at) VALUES (%d,%s,%s,'pending',%s,%s)",(int)$session['id'],'lead:'.$session['id'].':'.$channel,$channel,hpb_ai_now(),hpb_ai_now()));}
    hpb_ai_audit('lead_received',(int)$session['id']);
    // Gửi ngay sau khi đã trả kết quả cho khách; không chờ WP-Cron. Lỗi thì hàng đợi tự thử lại.
    if($channels&&empty($GLOBALS['hpb_ai_jobs_on_shutdown'])){
        $GLOBALS['hpb_ai_jobs_on_shutdown']=true;
        register_shutdown_function(function(){
            if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
            try{hpb_ai_run_jobs();}catch(Throwable $e){error_log('[hpb-ai-chatbot] Loi gui thong bao lead: '.$e->getMessage());}
        });
    }
    return (bool)$channels;
}
add_action('hpb_ai_jobs','hpb_ai_run_jobs');
function hpb_ai_run_jobs(){
    global $wpdb;if(!hpb_ai_lock('jobs'))return;
    try{
        $t=hpb_ai_table('jobs');$wpdb->query($wpdb->prepare("UPDATE $t SET state='pending' WHERE state='sending' AND available_at<%s",gmdate('Y-m-d H:i:s',time()-300)));
        $jobs=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE state='pending' AND available_at<=%s ORDER BY id LIMIT 5",hpb_ai_now()),ARRAY_A);$s=hpb_ai_get_settings();
        foreach($jobs as $job){
            $session=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.hpb_ai_table_sessions().' WHERE id=%d',$job['session_id']),ARRAY_A);if(!$session){$wpdb->delete($t,array('id'=>$job['id']));continue;}
            $attempt=(int)$job['attempts']+1;$wpdb->update($t,array('state'=>'sending','attempts'=>$attempt,'available_at'=>hpb_ai_now()),array('id'=>$job['id']));
            if($job['channel']==='zalo'){
                $body=array('recipient'=>array('user_id'=>$s['zalo_user_id']),'message'=>array('text'=>$s['brand_name'].' — yêu cầu tư vấn #'.$session['id'].' từ '.$session['customer_name'].' '.$session['customer_phone'].' . Xem: '.admin_url('admin.php?page=hpb-ai-dashboard')));
                $response=wp_safe_remote_post('https://openapi.zalo.me/v3.0/oa/message/cs',array('timeout'=>8,'redirection'=>0,'headers'=>array('Content-Type'=>'application/json','access_token'=>$s['zalo_oa_token']),'body'=>wp_json_encode($body)));
                $code=is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response);$ok=$code>=200&&$code<300;
                if($ok){$data=json_decode(wp_remote_retrieve_body($response),true);$ok=is_array($data)&&isset($data['error'])&&(int)$data['error']===0;}
                $error=$ok?'':('delivery_http_'.$code);
            }elseif($job['channel']==='crm'){
                $sent=hpb_ai_crm_send(hpb_ai_lead_payload($session,$job['event_key']));$ok=$sent['ok'];$error=$sent['error'];
            }else{
                $sent=hpb_ai_lead_webhook_send(hpb_ai_lead_payload($session,$job['event_key']));$ok=$sent['ok'];$error=$sent['error'];
            }
            $wpdb->update($t,array('state'=>$ok?'sent':($attempt>=5?'failed':'pending'),'last_error'=>mb_substr((string)$error,0,120),'available_at'=>gmdate('Y-m-d H:i:s',time()+min(3600,60*(2**$attempt)))),array('id'=>$job['id']));
        }
    }finally{hpb_ai_unlock('jobs');}
}

/** Đoạn mã Google Apps Script mẫu: nhận lead và ghi 1 dòng vào Google Sheet. */
function hpb_ai_lead_apps_script($secret = 'DAN_MA_BI_MAT_VAO_DAY') {
    $secret = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $secret);
    return "// Google Sheet > Tiện ích mở rộng > Apps Script: dán đoạn này, bấm Triển khai > Tùy chọn triển khai mới > Ứng dụng web.\n"
        . "// Thực thi dưới dạng: Tôi. Ai có quyền truy cập: Bất kỳ ai. Sao chép URL kết thúc bằng /exec dán vào ô \"URL webhook nhận khách\".\n"
        . "var MA_BI_MAT = '" . $secret . "';\n\n"
        . "function doPost(e) {\n"
        . "  var d = JSON.parse(e.postData.contents);\n"
        . "  var chuoi = [d.event_id, d.time, d.session_id, d.name, d.phone, d.email].join('|');\n"
        . "  var ky = Utilities.computeHmacSha256Signature(chuoi, MA_BI_MAT, Utilities.Charset.UTF_8)\n"
        . "    .map(function (b) { return ('0' + (b & 0xFF).toString(16)).slice(-2); }).join('');\n"
        . "  if (ky !== d.signature) {\n"
        . "    return ContentService.createTextOutput('sai chu ky');\n"
        . "  }\n"
        . "  var sheet = SpreadsheetApp.getActiveSpreadsheet().getSheets()[0];\n"
        . "  if (sheet.getLastRow() === 0) {\n"
        . "    sheet.appendRow(['Thời gian', 'Tên', 'Điện thoại', 'Email', 'Nhu cầu', 'Tin nhắn gần nhất', 'Trang đang xem', 'Mã phiên']);\n"
        . "  }\n"
        . "  // Dấu nháy đầu số điện thoại để Sheet không bỏ số 0.\n"
        . "  sheet.appendRow([d.time, sach(d.name), d.phone ? \"'\" + d.phone : '', sach(d.email), sach(d.need), sach(d.last_message), sach(d.page_url), d.session_id]);\n"
        . "  return ContentService.createTextOutput('ok');\n"
        . "}\n\n"
        . "// Chữ bắt đầu bằng = + - @ được thêm dấu nháy để Sheet không hiểu là công thức.\n"
        . "function sach(v) {\n"
        . "  v = String(v == null ? '' : v);\n"
        . "  return /^[=+@-]/.test(v) ? \"'\" + v : v;\n"
        . "}\n";
}
