<?php
/**
 * Hộp thư kiểu Zalo: danh sách khách kèm tin cuối, chỉ lấy tin mới, gửi ảnh cho khách.
 */
if (!defined('ABSPATH')) exit;

/** Cột bổ sung: tin đang trích dẫn, mã tin Telegram tương ứng, khung riêng của khách trên Telegram. */
function hpb_ai_inbox_columns() {
    global $wpdb;
    if (get_option('hpb_ai_inbox_schema') === '1') return;
    $ok = true;
    foreach (array(hpb_ai_table_messages() => array('reply_to', 'tg_id'), hpb_ai_table_sessions() => array('tg_thread')) as $table => $cols) {
        $have = $wpdb->get_col("SHOW COLUMNS FROM `$table`");
        if (!$have) return;                                     // bảng chưa tạo, lần tải sau làm tiếp
        foreach ($cols as $col) if (!in_array($col, $have, true)) $ok = $wpdb->query("ALTER TABLE `$table` ADD COLUMN `$col` bigint unsigned NOT NULL DEFAULT 0" . ($col === 'reply_to' ? '' : ", ADD KEY `$col` (`$col`)")) !== false && $ok;
    }
    if ($ok) update_option('hpb_ai_inbox_schema', '1', true);
}
add_action('plugins_loaded', 'hpb_ai_inbox_columns', 20);

/** Tin được trích dẫn phải thuộc đúng cuộc trò chuyện này. */
function hpb_ai_reply_target($sid, $id) {
    global $wpdb;
    return $id ? (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . hpb_ai_table_messages() . " WHERE id=%d AND session_id=%d AND role<>'system'", (int) $id, (int) $sid)) : 0;
}

/** Gắn nội dung tin được trích dẫn vào danh sách tin. */
function hpb_ai_with_quotes($rows) {
    global $wpdb;
    $ids = array_unique(array_filter(array_map(function ($r) { return (int) ($r['reply_to'] ?? 0); }, $rows)));
    $quotes = array();
    if ($ids) foreach ($wpdb->get_results('SELECT id,role,LEFT(content,140) AS content,attachment_id FROM ' . hpb_ai_table_messages() . ' WHERE id IN (' . implode(',', $ids) . ')', ARRAY_A) as $q)
        $quotes[(int) $q['id']] = array('id' => (int) $q['id'], 'role' => $q['role'], 'text' => trim(wp_strip_all_tags($q['content'])), 'image' => (int) $q['attachment_id'] > 0);
    foreach ($rows as &$r) { $r['quote'] = $quotes[(int) ($r['reply_to'] ?? 0)] ?? null; unset($r['reply_to']); }
    unset($r);
    return function_exists('hpb_ai_tt_rows') ? hpb_ai_tt_rows($rows) : $rows;
}

/** Thu hồi 1 tin của nhân viên: khách thấy dòng "đã được thu hồi", ảnh bị xoá hẳn. */
function hpb_ai_recall($sid, $message_id) {
    global $wpdb;
    $m = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . hpb_ai_table_messages() . " WHERE id=%d AND session_id=%d AND role='agent'", (int) $message_id, (int) $sid), ARRAY_A);
    if (!$m || $m['state'] === 'recalled') return false;
    if ((int) $m['attachment_id']) $wpdb->delete(hpb_ai_table('attachments'), array('id' => (int) $m['attachment_id'], 'session_id' => (int) $sid));
    $wpdb->update(hpb_ai_table_messages(), array('content' => 'Tin nhắn đã được thu hồi', 'attachment_id' => 0, 'state' => 'recalled'), array('id' => $m['id']));
    do_action('hpb_ai_agent_recalled', (int) $sid, (int) $m['tg_id']);
    return true;
}

/** Khách còn mở trang hay không: khung chat của khách tự hỏi tin mới vài giây 1 lần. */
add_filter('rest_post_dispatch', function ($res, $server, $req) {
    if ($req->get_route() === '/hpb/v1/history' && $res instanceof WP_REST_Response && $res->get_status() === 200) {
        $key = 'hpb_ai_on_' . (int) $req['session_id'];
        if (time() - (int) get_transient($key) > 20) set_transient($key, time(), 5 * MINUTE_IN_SECONDS);
    }
    return $res;
}, 10, 3);

/** Chuẩn hoá ảnh về JPEG tối đa 1600px. Trả '' nếu không đọc được. */
function hpb_ai_image_to_jpeg($bytes) {
    if (!is_string($bytes) || $bytes === '' || !function_exists('imagecreatefromstring')) return '';
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'], array('image/jpeg', 'image/png', 'image/webp'), true) || $info[0] * $info[1] > 16000000) return '';
    $img = @imagecreatefromstring($bytes);
    if (!$img) return '';
    $w = imagesx($img); $h = imagesy($img); $max = max($w, $h);
    $nw = $max > 1600 ? max(1, (int) ($w * 1600 / $max)) : $w;
    $nh = $max > 1600 ? max(1, (int) ($h * 1600 / $max)) : $h;
    $out = imagecreatetruecolor($nw, $nh);                       // nền trắng cho ảnh PNG trong suốt
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start(); imagejpeg($out, null, 84);
    return (string) ob_get_clean();
}

/** Lưu ảnh của nhân viên rồi trả về mã ảnh (0 nếu lỗi). */
function hpb_ai_agent_image($sid, $bytes) {
    global $wpdb;
    $clean = hpb_ai_image_to_jpeg($bytes);
    if ($clean === '') return 0;
    $wpdb->insert(hpb_ai_table('attachments'), array('session_id' => (int) $sid, 'mime' => 'image/jpeg', 'data' => $clean, 'name' => 'agent.jpg', 'created_at' => hpb_ai_now()));
    return (int) $wpdb->insert_id;
}

function hpb_ai_inbox_list($r) {
    global $wpdb;
    $res = hpb_ai_admin_sessions($r);
    if (is_wp_error($res)) return $res;
    $data = $res->get_data();
    $ids = array_map(function ($x) { return (int) $x['id']; }, $data['rows']);
    $last = array();
    if ($ids) {
        $m = hpb_ai_table_messages(); $in = implode(',', $ids);
        foreach ($wpdb->get_results("SELECT id,session_id,role,LEFT(content,160) AS content,attachment_id,created_at FROM $m WHERE id IN (SELECT MAX(id) FROM $m WHERE session_id IN ($in) AND role<>'system' GROUP BY session_id)", ARRAY_A) as $x) $last[(int) $x['session_id']] = $x;
    }
    foreach ($data['rows'] as &$row) {
        $x = $last[(int) $row['id']] ?? null;
        $row['last'] = $x ? array('id' => (int) $x['id'], 'role' => $x['role'], 'text' => trim(wp_strip_all_tags($x['content'])), 'image' => (int) $x['attachment_id'] > 0, 'at' => $x['created_at']) : null;
    }
    unset($row);
    $data['waiting'] = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . hpb_ai_table_sessions() . " WHERE mode='waiting'");
    return hpb_ai_response($data);
}

/** Tin mới hơn mã $after, để màn hình chỉ thêm tin chứ không vẽ lại. */
function hpb_ai_inbox_new($r) {
    $s = hpb_ai_session($r['id'], true);
    if (!$s) return hpb_ai_error('not_found', 'Không tìm thấy phiên.', 404);
    $all = hpb_ai_transcript($s['id']); $after = max(0, (int) $r['after']);
    return hpb_ai_response(array(
        'mode' => $s['mode'], 'online' => time() - (int) get_transient('hpb_ai_on_' . (int) $s['id']) < 45,
        'messages' => array_values(array_filter($all, function ($m) use ($after) { return $m['id'] > $after; })),
        // Tin cũ đã sửa hoặc thu hồi ở nơi khác (Telegram, tab khác).
        'changed' => array_values(array_filter($all, function ($m) use ($after) { return $m['id'] <= $after && in_array($m['state'], array('edited', 'recalled'), true); })),
    ));
}

function hpb_ai_inbox_image($r) {
    global $wpdb;
    $s = hpb_ai_session($r['id'], true);
    if (!$s) return hpb_ai_error('not_found', 'Không tìm thấy phiên.', 404);
    $f = $r->get_file_params()['image'] ?? null;
    if (!$f || $f['error'] || $f['size'] > 6 * MB_IN_BYTES || !is_uploaded_file($f['tmp_name'])) return hpb_ai_error('image', 'Ảnh JPG, PNG hoặc WebP tối đa 6 MB.');
    $text = sanitize_textarea_field((string) $r['text']);
    if (mb_strlen($text) > 5000) return hpb_ai_error('text', 'Nhập phản hồi tối đa 5.000 ký tự.');
    $aid = hpb_ai_agent_image($s['id'], file_get_contents($f['tmp_name']));
    if (!$aid) return hpb_ai_error('image', 'Không đọc được ảnh. Hãy dùng JPG, PNG hoặc WebP.');
    $mid = hpb_ai_message($s['id'], 'agent', $text !== '' ? $text : 'Đã gửi 1 ảnh', array('attachment_id' => $aid, 'reply_to' => hpb_ai_reply_target($s['id'], $r['reply_to'])));
    $wpdb->update(hpb_ai_table_sessions(), array('mode' => 'human', 'assigned_to' => get_current_user_id(), 'updated_at' => hpb_ai_now()), array('id' => $s['id']));
    hpb_ai_audit('agent_image', $s['id']);
    do_action('hpb_ai_agent_replied', (int) $s['id'], $mid);
    return hpb_ai_response(array('ok' => true));
}

function hpb_ai_inbox_recall($r) {
    $s = hpb_ai_session($r['id'], true);
    if (!$s) return hpb_ai_error('not_found', 'Không tìm thấy phiên.', 404);
    if (!hpb_ai_recall($s['id'], (int) $r['message_id'])) return hpb_ai_error('recall', 'Không thu hồi được tin này.');
    hpb_ai_audit('agent_recall', $s['id']);
    return hpb_ai_response(array('ok' => true));
}

add_action('rest_api_init', function () {
    foreach (array('inbox' => array('GET', 'hpb_ai_inbox_list'), 'inbox-new' => array('GET', 'hpb_ai_inbox_new'), 'inbox-image' => array('POST', 'hpb_ai_inbox_image'), 'inbox-recall' => array('POST', 'hpb_ai_inbox_recall')) as $route => $v)
        register_rest_route('hpb/v1', '/admin/' . $route, array('methods' => $v[0], 'callback' => $v[1], 'permission_callback' => 'hpb_ai_agent_permission'));
});

add_action('admin_enqueue_scripts', function ($hook) {
    if (strpos($hook, 'hpb-ai') === false) return;
    foreach (array('css', 'js') as $x) {
        $v = HPB_AI_CHATBOT_VERSION . '.' . filemtime(HPB_AI_CHATBOT_PATH . 'assets/inbox.' . $x);
        if ($x === 'css') wp_enqueue_style('hpb-ai-inbox', HPB_AI_CHATBOT_URL . 'assets/inbox.css', array('hpb-ai-admin'), $v);
        else wp_enqueue_script('hpb-ai-inbox', HPB_AI_CHATBOT_URL . 'assets/inbox.js', array(), $v, true);
    }
}, 20);
