<?php
if (!defined('ABSPATH')) exit;
/**
 * Đẩy khách để lại liên hệ vào CRM: Bitrix24, HubSpot, Getfly.
 * CRM khác dùng webhook chung trong notify.php (nối qua Make, n8n hoặc URL nhận dữ liệu của CRM đó).
 * Việc gửi đi qua cùng hàng đợi ai_jobs với kênh "crm": lỗi thì tự thử lại, không ảnh hưởng tới khách.
 */

function hpb_ai_crm_types() {
    return array('bitrix24' => 'Bitrix24', 'hubspot' => 'HubSpot', 'getfly' => 'Getfly');
}

/** Bitrix24: khoá chính là URL webhook đến, dạng https://ten.bitrix24.vn/rest/1/ma/. Dán kèm tên hàm phía sau vẫn nhận. */
function hpb_ai_crm_bitrix_base($raw) {
    if (!preg_match('#^(https://[^/\s?\#@]+/rest/\d+/[A-Za-z0-9]+)(/[A-Za-z0-9._]*)?$#D', trim((string) $raw), $m)) return '';
    return wp_http_validate_url($m[1]) ? $m[1] . '/' : '';
}

/** Getfly: nhận "congty", "congty.getflycrm.com" hoặc URL đầy đủ, trả về https://congty.getflycrm.com. */
function hpb_ai_crm_getfly_base($raw) {
    $host = strtolower(trim((string) $raw));
    $host = preg_replace('#^https?://#', '', $host);
    $host = preg_replace('#[/?\#].*$#', '', $host);
    if (preg_match('/^[a-z0-9-]+$/D', $host)) $host .= '.getflycrm.com';
    return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/D', $host) && wp_http_validate_url('https://' . $host) ? 'https://' . $host : '';
}

/** Trả '' nếu cấu hình dùng được, ngược lại trả câu báo lỗi cho người cài. */
function hpb_ai_crm_problem($s) {
    switch ($s['crm_type']) {
        case 'bitrix24':
            return hpb_ai_crm_bitrix_base($s['crm_key']) !== '' ? '' : 'Dán URL webhook đến của Bitrix24, dạng https://tencongty.bitrix24.vn/rest/1/ma-bi-mat/.';
        case 'hubspot':
            return preg_match('/^[A-Za-z0-9_-]{20,}$/D', $s['crm_key']) ? '' : 'Dán Service key của HubSpot (thường bắt đầu bằng pat-).';
        case 'getfly':
            if (hpb_ai_crm_getfly_base($s['crm_domain']) === '') return 'Nhập tên miền Getfly, ví dụ tencongty.getflycrm.com.';
            return preg_match('/^[A-Za-z0-9_-]{16,}$/D', $s['crm_key']) ? '' : 'Dán Getfly API Key.';
    }
    return 'Chưa chọn CRM.';
}
function hpb_ai_crm_ready() { return hpb_ai_crm_problem(hpb_ai_get_settings()) === ''; }

/** Nhận các ô CRM từ trang cài đặt vào $s. Đổi sang CRM khác thì bỏ khoá cũ để không gửi nhầm khoá sang nơi mới. */
function hpb_ai_crm_apply_input(&$s, $input) {
    if (isset($input['crm_type']) && is_string($input['crm_type']) && ($input['crm_type'] === '' || isset(hpb_ai_crm_types()[$input['crm_type']])) && $input['crm_type'] !== $s['crm_type']) {
        $s['crm_type'] = $input['crm_type'];
        $s['crm_key'] = '';
    }
    if (isset($input['crm_domain']) && is_string($input['crm_domain'])) {
        $base = hpb_ai_crm_getfly_base($input['crm_domain']);
        $new = $base !== '' ? substr($base, 8) : '';
        if (trim($input['crm_domain']) !== '' && $new === '') return 'Tên miền Getfly không hợp lệ. Ví dụ: tencongty.getflycrm.com.';
        $s['crm_domain'] = $new;
    }
    if (!empty($input['clear_crm_key'])) $s['crm_key'] = '';
    elseif (!empty($input['crm_key']) && is_string($input['crm_key'])) $s['crm_key'] = trim(sanitize_text_field($input['crm_key']));
    if ($s['crm_type'] !== '' && $s['crm_key'] !== '') return hpb_ai_crm_problem($s);
    return '';
}

/** Nội dung ghi vào ô ghi chú của CRM. */
function hpb_ai_crm_note($p) {
    $lines = array();
    if ($p['need'] !== '') $lines[] = 'Nhu cầu: ' . $p['need'];
    if ($p['last_message'] !== '' && $p['last_message'] !== $p['need']) $lines[] = 'Tin nhắn gần nhất: ' . $p['last_message'];
    if ($p['page_url'] !== '') $lines[] = 'Trang đang xem: ' . $p['page_url'];
    $lines[] = 'Nguồn: ô chat trên ' . wp_parse_url($p['site'], PHP_URL_HOST) . ', phiên #' . $p['session_id'];
    return implode("\n", $lines);
}

function hpb_ai_crm_request($method, $url, $body, $headers = array()) {
    $res = wp_safe_remote_request($url, array(
        'method' => $method, 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 50000, 'user-agent' => 'HPB-AI-Chatbot',
        'headers' => array_merge(array('Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json'), $headers),
        'body' => wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ));
    if (is_wp_error($res)) return array(0, array());
    $json = json_decode(wp_remote_retrieve_body($res), true);
    return array((int) wp_remote_retrieve_response_code($res), is_array($json) ? $json : array());
}

/** Gửi 1 khách. Trả array('ok','code','error','detail'); detail là câu báo của CRM, chỉ hiện cho quản trị khi gửi thử. */
function hpb_ai_crm_send($p) {
    $s = hpb_ai_get_settings();
    if (hpb_ai_crm_problem($s) !== '') return array('ok' => false, 'code' => 0, 'error' => 'crm_config', 'detail' => hpb_ai_crm_problem($s));
    $name = trim($p['name']) !== '' ? trim($p['name']) : 'Khách từ website' . ($p['phone'] !== '' ? ' ' . $p['phone'] : '');
    $note = hpb_ai_crm_note($p);
    $done = false;

    if ($s['crm_type'] === 'bitrix24') {
        // crm.lead.add chạy ở cả 2 chế độ CRM; chế độ đơn giản thì Bitrix24 tự đổi lead thành deal khi có tên.
        $fields = array('TITLE' => $name . ' - chat website', 'NAME' => $name, 'COMMENTS' => nl2br(esc_html($note), false), 'SOURCE_DESCRIPTION' => 'HPB AI Chatbot');
        if ($p['phone'] !== '') $fields['PHONE'] = array(array('VALUE' => $p['phone'], 'VALUE_TYPE' => 'WORK'));
        if ($p['email'] !== '') $fields['EMAIL'] = array(array('VALUE' => $p['email'], 'VALUE_TYPE' => 'WORK'));
        list($code, $json) = hpb_ai_crm_request('POST', hpb_ai_crm_bitrix_base($s['crm_key']) . 'crm.lead.add.json', array('fields' => $fields));
        $done = $code === 200 && !empty($json['result']) && empty($json['error']);
        $detail = (string) ($json['error_description'] ?? $json['error'] ?? '');
    } elseif ($s['crm_type'] === 'hubspot') {
        $api = 'https://api.hubapi.com/crm/objects/2026-09/contacts';
        $auth = array('Authorization' => 'Bearer ' . $s['crm_key']);
        $props = array_filter(array('firstname' => $name, 'phone' => $p['phone'], 'email' => $p['email'], 'message' => $note), 'strlen');
        list($code, $json) = hpb_ai_crm_request('POST', $api, array('properties' => $props), $auth);
        if ($code === 409 && $p['email'] !== '') {
            // Email đã có trong HubSpot: cập nhật số và ghi chú, giữ tên đang có.
            unset($props['firstname'], $props['email']);
            list($code, $json) = hpb_ai_crm_request('PATCH', $api . '/' . rawurlencode($p['email']) . '?idProperty=email', array('properties' => $props), $auth);
        }
        $done = ($code === 200 || $code === 201) && !empty($json['id']);
        $detail = (string) ($json['message'] ?? '');
    } else {
        // account_code cố định theo cuộc chat, nên hàng đợi có thử lại cũng không tạo 2 khách trùng nhau.
        $body = array('account_code' => 'WEB' . strtoupper(substr(hash('sha256', $p['site'] . '|' . $p['event_id']), 0, 12)), 'account_name' => $name, 'phone_office' => $p['phone'], 'email' => $p['email'], 'description' => $note);
        list($code, $json) = hpb_ai_crm_request('POST', hpb_ai_crm_getfly_base($s['crm_domain']) . '/api/v6.1/account', array_filter($body, 'strlen'), array('X-API-KEY' => $s['crm_key']));
        $done = ($code === 200 || $code === 201) && !empty($json['data']['account_id']);
        $detail = is_string($json['message'] ?? null) ? $json['message'] : '';
    }
    $detail = mb_substr(sanitize_text_field(str_replace($s['crm_key'], '***', $detail)), 0, 300);
    if (!$done) error_log('[hpb-ai-chatbot] CRM ' . $s['crm_type'] . ' tra ma HTTP ' . $code);
    return array('ok' => $done, 'code' => $code, 'error' => $done ? '' : 'crm_http_' . $code, 'detail' => $done ? '' : $detail);
}

/** Nút "Lưu và gửi thử" ở trang cài đặt. */
function hpb_ai_admin_crm($r) {
    $input = $r->get_json_params();
    if (!is_array($input)) $input = array();
    $s = hpb_ai_get_settings();
    $loi = hpb_ai_crm_apply_input($s, $input);
    if ($loi === '') $loi = hpb_ai_crm_problem($s);
    if ($loi !== '') return hpb_ai_error('crm', $loi);
    if (!hpb_ai_rate('test')) return hpb_ai_error('rate_limit', 'Đã đạt giới hạn kiểm thử.', 429);
    update_option('hpb_ai_settings', $s, false);
    hpb_ai_audit('save_settings');
    $ten = hpb_ai_crm_types()[$s['crm_type']];
    $sent = hpb_ai_crm_send(hpb_ai_lead_payload(array('id' => 0, 'customer_name' => 'Khách thử', 'customer_phone' => '0900000000', 'customer_email' => 'khach-thu@example.com', 'first_query' => 'Tin thử từ trang cài đặt Trợ lý AI', 'page_url' => home_url('/')), 'test:' . time()));
    if ($sent['ok']) return hpb_ai_response(array('ok' => true, 'message' => 'Đã đẩy "Khách thử" vào ' . $ten . '. Mở CRM kiểm tra rồi xoá khách này.'));
    $goi_y = $sent['code'] === 0 ? 'Không kết nối được, kiểm tra lại địa chỉ.' : (in_array($sent['code'], array(401, 403), true) ? 'Khoá sai hoặc thiếu quyền ghi khách hàng.' : 'Kiểm tra lại khoá và quyền trong CRM.');
    return hpb_ai_error('crm_delivery', $ten . ' chưa nhận (mã ' . (int) $sent['code'] . '). ' . $goi_y . ($sent['detail'] !== '' ? ' CRM báo: ' . $sent['detail'] : ''), 502);
}
