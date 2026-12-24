<?php
/**
 * Báo bản mới ngay trong trang Plugin của WordPress (bấm "Cập nhật ngay" hoặc bật tự động cập nhật).
 * Dùng cơ chế "Update URI" có sẵn của WordPress. Plugin chỉ tải 1 file JSON công khai từ hmarketing.vn,
 * không gửi kèm địa chỉ website, khoá API hay dữ liệu khách.
 */
if (!defined('ABSPATH')) exit;
define('HPB_AI_UPDATE_JSON', 'https://hmarketing.vn/wp-content/uploads/hpb-plugin/cap-nhat.json');

function hpb_ai_update_info() {
    static $info = null;
    if ($info !== null) return $info;
    $info = array();
    // user-agent mặc định của WordPress có kèm địa chỉ website nên thay bằng tên chung.
    $res = wp_remote_get(HPB_AI_UPDATE_JSON, array('timeout' => 8, 'user-agent' => 'HPB-AI-Chatbot-Updater', 'headers' => array('Accept' => 'application/json')));
    if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) return $info;
    $j = json_decode(wp_remote_retrieve_body($res), true);
    if (!is_array($j) || !preg_match('/^\d+\.\d+\.\d+$/D', (string) ($j['version'] ?? ''))) return $info;
    // Chỉ nhận gói cài đặt đặt trên chính hmarketing.vn qua HTTPS.
    if (!preg_match('#^https://hmarketing\.vn/wp-content/uploads/hpb-plugin/hpb-ai-chatbot-[0-9.]+\.zip$#D', (string) ($j['package'] ?? ''))) return $info;
    return $info = $j;
}

add_filter('update_plugins_hmarketing.vn', function ($update, $data, $file) {
    if ($file !== plugin_basename(HPB_AI_CHATBOT_FILE)) return $update;
    $j = hpb_ai_update_info();
    if (!$j) return $update;
    return array(
        'id' => 'https://hmarketing.vn/plugin-wordpress/', 'slug' => 'hpb-ai-chatbot', 'version' => $j['version'], 'url' => 'https://hmarketing.vn/plugin-wordpress/',
        'package' => $j['package'], 'tested' => (string) ($j['tested'] ?? ''), 'requires' => (string) ($j['requires'] ?? ''), 'requires_php' => (string) ($j['requires_php'] ?? ''),
        'icons' => array('svg' => HPB_AI_CHATBOT_URL . 'assets/logo.svg', 'default' => HPB_AI_CHATBOT_URL . 'assets/logo.svg'),
    );
}, 10, 3);

/** Cửa sổ "Xem chi tiết phiên bản". */
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'hpb-ai-chatbot') return $result;
    $j = hpb_ai_update_info();
    if (!$j) return $result;
    $list = '';
    foreach ((array) ($j['changes'] ?? array()) as $line) if (is_string($line)) $list .= '<li>' . esc_html($line) . '</li>';
    return (object) array(
        'name' => 'HPB AI Chatbot', 'slug' => 'hpb-ai-chatbot', 'version' => $j['version'], 'author' => '<a href="https://hmarketing.vn">HPB Media</a>',
        'homepage' => 'https://hmarketing.vn/plugin-wordpress/', 'requires' => (string) ($j['requires'] ?? ''), 'tested' => (string) ($j['tested'] ?? ''), 'requires_php' => (string) ($j['requires_php'] ?? ''),
        'last_updated' => (string) ($j['date'] ?? ''), 'download_link' => $j['package'],
        'sections' => array('changelog' => '<h4>' . esc_html($j['version']) . '</h4><ul>' . $list . '</ul>'),
    );
}, 10, 3);
