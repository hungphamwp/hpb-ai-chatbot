<?php
/**
 * Database schema and operations for HPB AI Chatbot
 */
if (!defined('ABSPATH')) { exit; }

function hpb_ai_table_sessions() {
    global $wpdb;
    return $wpdb->prefix . 'ai_sessions';
}

function hpb_ai_table_messages() {
    global $wpdb;
    return $wpdb->prefix . 'ai_messages';
}

/**
 * Create or upgrade database tables
 */
function hpb_ai_install_tables() {
    global $wpdb;

    $charset_collate = $wpdb->get_charset_collate();
    $tbl_sessions    = hpb_ai_table_sessions();
    $tbl_messages    = hpb_ai_table_messages();

    $sql_sessions = "CREATE TABLE IF NOT EXISTS `{$tbl_sessions}` (
        `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        `session_key` varchar(64) NOT NULL,
        `ip_address` varchar(45) DEFAULT '',
        `device_type` varchar(20) DEFAULT 'desktop',
        `user_agent` text DEFAULT NULL,
        `page_url` text DEFAULT NULL,
        `customer_name` varchar(100) DEFAULT '',
        `customer_phone` varchar(50) DEFAULT '',
        `customer_email` varchar(100) DEFAULT '',
        `notes` text DEFAULT NULL,
        `status` varchar(20) DEFAULT 'new',
        `spam_count` smallint(5) unsigned DEFAULT 0,
        `lead_source` varchar(20) DEFAULT '',
        `first_query` text DEFAULT NULL,
        `message_count` int(11) DEFAULT 0,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `idx_session_key` (`session_key`),
        KEY `idx_created_at` (`created_at`),
        KEY `idx_phone` (`customer_phone`),
        KEY `idx_status` (`status`)
    ) {$charset_collate} ENGINE=InnoDB;";

    $sql_messages = "CREATE TABLE IF NOT EXISTS `{$tbl_messages}` (
        `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        `session_id` bigint(20) unsigned NOT NULL,
        `role` varchar(20) NOT NULL,
        `content` text NOT NULL,
        `rating` tinyint(1) DEFAULT 0,
        `flag` varchar(20) DEFAULT '',
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_session_id` (`session_id`),
        KEY `idx_created_at` (`created_at`)
    ) {$charset_collate} ENGINE=InnoDB;";

    $wpdb->query($sql_sessions);
    $wpdb->query($sql_messages);

    hpb_ai_upgrade_tables();
}

/**
 * Nâng cấp schema cho site đã cài bản cũ (thêm cột thiếu). Chạy 1 lần theo version.
 */
function hpb_ai_upgrade_tables() {
    global $wpdb;
    $tbl_messages = hpb_ai_table_messages();
    $tbl_sessions = hpb_ai_table_sessions();

    $cols = $wpdb->get_col("SHOW COLUMNS FROM `{$tbl_messages}`", 0);
    if (is_array($cols) && $cols && !in_array('rating', $cols, true)) {
        $wpdb->query("ALTER TABLE `{$tbl_messages}` ADD COLUMN `rating` tinyint(1) DEFAULT 0 AFTER `content`");
    }
    if (is_array($cols) && $cols && !in_array('flag', $cols, true)) {
        $wpdb->query("ALTER TABLE `{$tbl_messages}` ADD COLUMN `flag` varchar(20) DEFAULT '' AFTER `rating`");
    }
    $cols = $wpdb->get_col("SHOW COLUMNS FROM `{$tbl_sessions}`", 0);
    if (is_array($cols) && $cols && !in_array('lead_source', $cols, true)) {
        $wpdb->query("ALTER TABLE `{$tbl_sessions}` ADD COLUMN `lead_source` varchar(20) DEFAULT '' AFTER `status`");
    }
    if (is_array($cols) && $cols && !in_array('spam_count', $cols, true)) {
        $wpdb->query("ALTER TABLE `{$tbl_sessions}` ADD COLUMN `spam_count` smallint(5) unsigned DEFAULT 0 AFTER `status`");
    }
    if (function_exists('hpb_ai_kb_install')) { hpb_ai_kb_install(); }
    update_option('hpb_ai_db_version', HPB_AI_CHATBOT_VERSION, false);
}

/**
 * Lấy lịch sử tin nhắn của 1 phiên (mặc định 60 tin gần nhất, trả về theo thứ tự thời gian).
 */
function hpb_ai_get_messages($session_id, $limit = 60) {
    global $wpdb;
    $tbl  = hpb_ai_table_messages();
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, role, content, rating, flag, created_at FROM {$tbl} WHERE session_id = %d ORDER BY id DESC LIMIT %d",
        (int) $session_id, (int) $limit
    ), ARRAY_A);
    return $rows ? array_reverse($rows) : array();
}

/**
 * Tìm phiên theo session_key (không tạo mới).
 */
function hpb_ai_find_session($session_key) {
    global $wpdb;
    $session_key = sanitize_text_field($session_key);
    if ($session_key === '') { return null; }
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM " . hpb_ai_table_sessions() . " WHERE session_key = %s LIMIT 1",
        $session_key
    ), ARRAY_A);
}

/**
 * Đánh giá 1 tin nhắn của bot (1 = hữu ích, -1 = chưa tốt, 0 = bỏ đánh giá).
 */
function hpb_ai_rate_message($session_id, $message_id, $rating) {
    global $wpdb;
    $rating = max(-1, min(1, (int) $rating));
    return $wpdb->update(
        hpb_ai_table_messages(),
        array('rating' => $rating),
        array('id' => (int) $message_id, 'session_id' => (int) $session_id, 'role' => 'assistant')
    );
}

/**
 * Lưu thông tin khách để lại qua form (tên, SĐT, email) và bắn thông báo.
 */
function hpb_ai_set_lead($session_id, $name, $phone, $email, $note = '') {
    global $wpdb;
    $tbl_sessions = hpb_ai_table_sessions();
    $session = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tbl_sessions} WHERE id = %d LIMIT 1", (int) $session_id), ARRAY_A);
    if (!$session) { return false; }

    $updates = array('updated_at' => current_time('mysql'));
    if ($name !== '')  { $updates['customer_name']  = mb_substr($name, 0, 100); }
    if ($phone !== '') { $updates['customer_phone'] = $phone; }
    if ($email !== '') { $updates['customer_email'] = $email; }
    if ($note !== '') {
        $updates['notes'] = trim((string) $session['notes'] . "\n[Form] " . mb_substr($note, 0, 500));
    }
    $updates['status']      = 'lead';
    $updates['lead_source'] = 'form';

    $wpdb->update($tbl_sessions, $updates, array('id' => (int) $session_id));

    // Ghi vào transcript để admin đọc theo mạch hội thoại
    $line = 'Khách để lại thông tin: ' . ($name !== '' ? $name . ' – ' : '') . $phone . ($email !== '' ? ' – ' . $email : '') . ($note !== '' ? ' – ' . $note : '');
    $wpdb->insert(hpb_ai_table_messages(), array(
        'session_id' => (int) $session_id,
        'role'       => 'user',
        'content'    => $line,
        'created_at' => current_time('mysql'),
    ));

    if (function_exists('hpb_ai_notify_lead')) {
        hpb_ai_notify_lead(array_merge($session, $updates), array('phone' => $phone, 'email' => $email, 'name' => $name), $line);
    }
    return true;
}

/**
 * Parse lead contact info (VN phone, email) from text
 */
function hpb_ai_extract_lead_info($text) {
    $found = array(
        'phone' => '',
        'email' => '',
    );

    // Chuẩn hóa số điện thoại: 0901234567, 0901.234.567, 0901 234 567, +84901234567
    if (preg_match('/(?:(?:\+84|84|0)[3|5|7|8|9][0-9\s.-]{8,11})/', $text, $matches)) {
        $raw_phone = preg_replace('/[^\d+]/', '', $matches[0]);
        if (strpos($raw_phone, '+84') === 0) {
            $raw_phone = '0' . substr($raw_phone, 3);
        } elseif (strpos($raw_phone, '84') === 0 && strlen($raw_phone) === 11) {
            $raw_phone = '0' . substr($raw_phone, 2);
        }
        if (preg_match('/^0[3|5|7|8|9][0-9]{8}$/', $raw_phone)) {
            $found['phone'] = $raw_phone;
        }
    }

    // Email
    if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $text, $matches)) {
        $found['email'] = strtolower(trim($matches[0]));
    }

    return $found;
}

/**
 * Get or create session
 */
function hpb_ai_get_or_create_session($session_key, $meta = array()) {
    global $wpdb;
    $tbl_sessions = hpb_ai_table_sessions();

    $session_key = sanitize_text_field($session_key);
    if (empty($session_key)) {
        $session_key = wp_generate_uuid4();
    }

    $session = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tbl_sessions} WHERE session_key = %s LIMIT 1",
        $session_key
    ), ARRAY_A);

    if ($session) {
        return array('session' => $session, 'key' => $session_key);
    }

    // Detect device type
    $ua = isset($meta['user_agent']) ? $meta['user_agent'] : (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '');
    $device = 'desktop';
    if (preg_match('/(tablet|ipad|playbook)|(android(?!.*(mobi|opera mini)))/i', $ua)) {
        $device = 'tablet';
    } elseif (preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i', $ua)) {
        $device = 'mobile';
    }

    $ip       = isset($meta['ip']) ? $meta['ip'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
    $page_url = isset($meta['page_url']) ? esc_url_raw($meta['page_url']) : '';

    $wpdb->insert($tbl_sessions, array(
        'session_key'   => $session_key,
        'ip_address'    => sanitize_text_field($ip),
        'device_type'   => $device,
        'user_agent'    => sanitize_text_field($ua),
        'page_url'      => $page_url,
        'status'        => 'new',
        'message_count' => 0,
        'created_at'    => current_time('mysql'),
        'updated_at'    => current_time('mysql'),
    ));

    $session_id = $wpdb->insert_id;
    $session = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tbl_sessions} WHERE id = %d LIMIT 1",
        $session_id
    ), ARRAY_A);

    return array('session' => $session, 'key' => $session_key);
}

/**
 * Record message and update session stats & lead extraction
 */
function hpb_ai_record_message($session_id, $role, $content, $flag = '') {
    global $wpdb;
    $tbl_sessions = hpb_ai_table_sessions();
    $tbl_messages = hpb_ai_table_messages();

    $session_id = (int) $session_id;
    if ($session_id <= 0) { return 0; }

    $role    = ($role === 'assistant') ? 'assistant' : 'user';
    $content = trim($content);

    // Insert message
    $wpdb->insert($tbl_messages, array(
        'session_id' => $session_id,
        'role'       => $role,
        'content'    => $content,
        'flag'       => sanitize_key($flag),
        'created_at' => current_time('mysql'),
    ));
    $message_id = (int) $wpdb->insert_id;

    // Update session
    $session = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tbl_sessions} WHERE id = %d LIMIT 1",
        $session_id
    ), ARRAY_A);

    if (!$session) { return $message_id; }

    $updates = array(
        'message_count' => (int)$session['message_count'] + 1,
        'updated_at'    => current_time('mysql'),
    );

    if ($role === 'user' && empty($session['first_query'])) {
        $updates['first_query'] = mb_substr($content, 0, 255);
    }

    if ($flag !== '' && $role === 'user') {
        $updates['spam_count'] = (int) $session['spam_count'] + 1;
    }

    // Auto extract lead if user role (bỏ qua tin bị lọc)
    if ($role === 'user' && $flag === '') {
        $lead = hpb_ai_extract_lead_info($content);
        $is_new_lead = false;

        if (!empty($lead['phone']) && empty($session['customer_phone'])) {
            $updates['customer_phone'] = $lead['phone'];
            $is_new_lead = true;
        }
        if (!empty($lead['email']) && empty($session['customer_email'])) {
            $updates['customer_email'] = $lead['email'];
            $is_new_lead = true;
        }
        if ($is_new_lead) {
            $updates['status']      = 'lead';
            $updates['lead_source'] = 'chat';
            // Send Zalo Notification
            if (function_exists('hpb_ai_notify_lead')) {
                $session_for_notify = array_merge($session, $updates);
                hpb_ai_notify_lead($session_for_notify, $lead, $content);
            }
        }
    }

    $wpdb->update($tbl_sessions, $updates, array('id' => $session_id));
    return $message_id;
}
