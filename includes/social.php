<?php
/**
 * Messenger (fanpage) và Zalo OA 2 chiều.
 * Khách nhắn fanpage/OA -> lưu vào bảng ai_inbound -> chạy qua đúng đường /hpb/v1/chat như ô chat web
 * (nên AI, giới hạn lượt, báo Telegram, báo Zalo cá nhân, gom số đều dùng lại) -> gửi trả lời ngược về kênh đó.
 * Nhân viên trả lời ở hộp thư web, Telegram, Zalo cá nhân hay ngay trong fanpage/OA đều được.
 * Tài liệu: developers.facebook.com/documentation/business-messaging/messenger-platform, developers.zalo.me/docs/official-account
 */
if (!defined('ABSPATH')) exit;

const HPB_SO_GRAPH = 'https://graph.facebook.com/v27.0';

function hpb_so_label($ch) { return array('fb' => 'Messenger', 'oa' => 'Zalo OA')[$ch] ?? ''; }
function hpb_so_cfg($ch) {
    $c = get_option('hpb_ai_so_' . $ch, array());
    $base = $ch === 'fb' ? array('token' => '', 'app_secret' => '', 'app_id' => '', 'verify' => '', 'page_id' => '')
        : array('app_id' => '', 'app_secret' => '', 'oa_secret' => '', 'access' => '', 'refresh' => '', 'exp' => 0, 'oa_id' => '', 'site' => '');
    return array_merge($base, array('name' => '', 'connected' => 0, 'paused' => 0, 'ai' => 1, 'resume' => 12), is_array($c) ? $c : array());
}
function hpb_so_save($ch, $change) { wp_cache_delete('hpb_ai_so_' . $ch, 'options'); update_option('hpb_ai_so_' . $ch, array_merge(hpb_so_cfg($ch), $change), false); }
/** Đã nối và không tạm tắt. */
function hpb_so_on($ch) { $c = hpb_so_cfg($ch); return $c['connected'] && !$c['paused']; }
function hpb_so_url($ch) { return rest_url('hpb/v1/social/' . $ch); }
function hpb_so_fail($ch, $text) { update_option('hpb_ai_so_err_' . $ch, array('at' => time(), 'text' => mb_substr(sanitize_text_field($text), 0, 300)), false); return $text; }

add_action('plugins_loaded', function () {
    global $wpdb;
    if (get_option('hpb_ai_social_schema') === '1' || !function_exists('hpb_ai_table_sessions')) return;
    $t = hpb_ai_table_sessions();
    $have = $wpdb->get_col("SHOW COLUMNS FROM `$t`");
    if (!$have) return;
    $ok = true;
    if (!in_array('channel', $have, true)) $ok = $wpdb->query("ALTER TABLE `$t` ADD COLUMN `channel` varchar(8) NOT NULL DEFAULT ''") !== false;
    if (!in_array('ext_id', $have, true)) $ok = $wpdb->query("ALTER TABLE `$t` ADD COLUMN `ext_id` varchar(64) NOT NULL DEFAULT '', ADD KEY `ext_id` (`ext_id`)") !== false && $ok;
    $ok = $wpdb->query('CREATE TABLE IF NOT EXISTS ' . hpb_ai_table('inbound') . " (id bigint unsigned NOT NULL AUTO_INCREMENT, channel varchar(8) NOT NULL, ext_id varchar(64) NOT NULL, mid varchar(64) NOT NULL, dir varchar(4) NOT NULL DEFAULT 'in', sent_at bigint unsigned NOT NULL DEFAULT 0, payload longtext NULL, state varchar(8) NOT NULL DEFAULT 'new', tries tinyint unsigned NOT NULL DEFAULT 0, created_at datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY mid (mid), KEY state (state), KEY ext_id (ext_id)) " . $wpdb->get_charset_collate()) !== false && $ok;
    if ($ok) update_option('hpb_ai_social_schema', '1', true);
}, 21);

// ── Gọi API ──────────────────────────────────────────────────────────────────
/** Thân multipart cho 1 file ảnh JPEG. */
function hpb_so_multipart($fields, $file_key, $bytes) {
    $mark = 'hpb' . wp_generate_password(24, false);
    $raw = '';
    foreach ($fields as $k => $v) $raw .= "--$mark\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    $raw .= "--$mark\r\nContent-Disposition: form-data; name=\"$file_key\"; filename=\"anh.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n$bytes\r\n--$mark--\r\n";
    return array('multipart/form-data; boundary=' . $mark, $raw);
}
function hpb_so_http($method, $url, $headers = array(), $body = null) {
    $res = wp_remote_request($url, array('method' => $method, 'timeout' => 20, 'redirection' => 0, 'headers' => $headers, 'body' => $body));
    $data = is_wp_error($res) ? null : json_decode(wp_remote_retrieve_body($res), true);
    return is_array($data) ? $data : array('error' => array('code' => 0, 'message' => 'Máy chủ không kết nối được'), 'net' => 1);
}
/** Graph API. $token rỗng thì dùng token trang đã lưu. */
function hpb_so_graph($method, $path, $body = array(), $photo = '', $token = '') {
    $c = hpb_so_cfg('fb');
    $own = $token === '';
    if ($own) $token = $c['token'];
    $url = HPB_SO_GRAPH . '/' . ltrim($path, '/');
    if ($own && $c['app_secret'] !== '') $url = add_query_arg('appsecret_proof', hash_hmac('sha256', $token, $c['app_secret']), $url);
    $head = array('Authorization' => 'Bearer ' . $token);
    if ($method === 'GET') return hpb_so_http('GET', $url, $head);
    if ($photo !== '') {
        list($head['Content-Type'], $raw) = hpb_so_multipart(array_map(function ($v) { return is_string($v) ? $v : wp_json_encode($v); }, $body), 'filedata', $photo);
        return hpb_so_http($method, $url, $head, $raw);
    }
    $head['Content-Type'] = 'application/json';
    return hpb_so_http($method, $url, $head, wp_json_encode((object) $body));
}
function hpb_so_graph_error($d) {
    $e = $d['error'] ?? null;
    if (!$e) return '';
    $code = (int) ($e['code'] ?? 0); $sub = (int) ($e['error_subcode'] ?? 0);
    if ($code === 10 && $sub === 2018278) return 'Đã quá 24 giờ kể từ tin cuối của khách, Facebook không cho gửi. Khách nhắn lại thì gửi được.';
    if ($code === 190) return 'Mã truy cập trang đã hết hạn hoặc bị thu hồi. Lấy mã mới rồi kết nối lại.';
    if ($code === 551) return 'Khách không nhận tin lúc này.';
    if ($code === 200 || $code === 10 || $code === 230) return 'Ứng dụng Facebook chưa đủ quyền: ' . sanitize_text_field((string) ($e['message'] ?? '')) . " (mã $code)";
    return sanitize_text_field((string) ($e['message'] ?? 'Không rõ lỗi')) . ($code ? " (mã $code)" : '');
}

/** Mã truy cập OA. Mã làm mới chỉ dùng được 1 lần, nên khoá lại và lưu cặp mới ngay. */
function hpb_so_oa_token($force = false) {
    global $wpdb;
    $c = hpb_so_cfg('oa');
    if (!$force && $c['access'] !== '' && $c['exp'] > time() + 300) return $c['access'];
    if ($c['refresh'] === '' || get_transient('hpb_so_oa_wait')) return '';
    $old = $c['access'];
    $lock = 'hpbso_' . substr(md5($wpdb->prefix . 'oa'), 0, 20);
    $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,25)', $lock));
    try {
        wp_cache_delete('hpb_ai_so_oa', 'options');
        $c = hpb_so_cfg('oa');
        if ($c['access'] !== $old && $c['exp'] > time() + 300) return $c['access'];   // nơi khác vừa làm mới xong
        return hpb_so_oa_exchange(array('grant_type' => 'refresh_token', 'refresh_token' => $c['refresh']));
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
/** Đổi mã uỷ quyền hoặc mã làm mới lấy cặp mã mới. Trả '' nếu lỗi. */
function hpb_so_oa_exchange($fields) {
    $c = hpb_so_cfg('oa');
    $d = hpb_so_http('POST', 'https://oauth.zaloapp.com/v4/oa/access_token', array('secret_key' => $c['app_secret'], 'Content-Type' => 'application/x-www-form-urlencoded'), http_build_query($fields + array('app_id' => $c['app_id'])));
    if (empty($d['access_token']) || empty($d['refresh_token'])) {
        set_transient('hpb_so_oa_wait', 1, 5 * MINUTE_IN_SECONDS);
        hpb_so_fail('oa', 'Zalo không cấp mã mới: ' . (string) ($d['error_description'] ?? $d['error_name'] ?? $d['error']['message'] ?? 'không rõ lỗi') . '. Bấm "Cấp quyền cho OA" lần nữa.');
        return '';
    }
    delete_transient('hpb_so_oa_wait');
    hpb_so_save('oa', array('access' => (string) $d['access_token'], 'refresh' => (string) $d['refresh_token'], 'exp' => time() + max(600, (int) ($d['expires_in'] ?? 90000))));
    return (string) $d['access_token'];
}
function hpb_so_oa_api($method, $url, $body = null, $type = 'application/json') {
    $d = array('error' => -1, 'message' => 'Chưa cấp quyền cho OA');
    for ($i = 0; $i < 2; $i++) {
        $token = hpb_so_oa_token($i > 0);
        if ($token === '') break;
        $d = hpb_so_http($method, 'https://openapi.zalo.me' . $url, array('access_token' => $token) + ($body === null ? array() : array('Content-Type' => $type)), $body);
        if (is_array($d['error'] ?? 0) || !in_array((int) ($d['error'] ?? 0), array(-216, -220), true)) break;   // chỉ thử lại khi mã hết hạn
    }
    return $d;
}
function hpb_so_oa_error($d) {
    $code = is_array($d['error'] ?? 0) ? 0 : (int) ($d['error'] ?? 0);
    if (!$code && empty($d['net'])) return '';
    $msg = sanitize_text_field((string) ($d['message'] ?? $d['error']['message'] ?? 'Không rõ lỗi'));
    if ($code === -230) return 'Khách không tương tác với OA trong 7 ngày qua, Zalo không cho gửi. Khách nhắn lại thì gửi được.';
    if ($code === -224) return 'Gói Zalo OA hiện tại không cho gửi tin qua API. Cần nâng gói OA.';
    return $msg . ($code ? " (mã $code)" : '');
}

// ── Gửi tin ra kênh ──────────────────────────────────────────────────────────
/** Messenger và Zalo hiện chữ thường: bỏ markdown và số trích nguồn. */
function hpb_so_plain($t) {
    $t = preg_replace('/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/u', '$1: $2', (string) $t);
    $t = preg_replace('/\s?\[\d{1,2}\]/u', '', $t);
    $t = preg_replace('/^\s{0,3}#{1,6}\s+/mu', '', $t);
    $t = preg_replace('/\*\*(.+?)\*\*/su', '$1', $t);
    $t = preg_replace('/^(\s*)[*•]\s+/mu', '$1- ', $t);
    $t = str_replace('`', '', $t);
    return trim(preg_replace("/\n{3,}/", "\n\n", wp_strip_all_tags($t)));
}
function hpb_so_split($t, $max = 1900) {
    $out = array();
    while (mb_strlen($t) > $max) {
        $cut = mb_substr($t, 0, $max);
        $pos = max((int) mb_strrpos($cut, "\n"), 0) ?: (int) mb_strrpos($cut, ' ');
        if ($pos < $max / 3) $pos = $max;
        $out[] = trim(mb_substr($t, 0, $pos));
        $t = trim(mb_substr($t, $pos));
    }
    if ($t !== '') $out[] = $t;
    return $out;
}
/** Dấu vết tin vừa gửi, để khi Zalo báo lại "OA đã gửi" thì biết là tin của mình. */
function hpb_so_mark($ext, $text) { set_transient('hpb_so_e_' . md5($ext . '|' . $text), 1, 10 * MINUTE_IN_SECONDS); }

/** Trả '' nếu gửi được, ngược lại là câu báo lỗi. */
function hpb_so_send($ch, $ext, $text, $jpeg = '') {
    $err = '';
    $c = hpb_so_cfg($ch);
    if (!$c['connected']) return 'Kênh này đã gỡ khỏi website. Nối lại ở Trợ lý AI > Kênh nhắn tin.';
    if ($c['paused']) return 'Kênh này đang tạm tắt. Bật lại ở Trợ lý AI > Kênh nhắn tin.';
    if ($ch === 'fb') {
        $page = hpb_so_cfg('fb')['page_id'];
        $base = array('recipient' => array('id' => (string) $ext), 'messaging_type' => 'RESPONSE');
        if ($jpeg !== '') $err = hpb_so_graph_error(hpb_so_graph('POST', "$page/messages", $base + array('message' => array('attachment' => array('type' => 'image', 'payload' => array('is_reusable' => false)), 'metadata' => 'hpb')), $jpeg));
        foreach ($err === '' ? hpb_so_split($text) : array() as $part) if (($err = hpb_so_graph_error(hpb_so_graph('POST', "$page/messages", $base + array('message' => array('text' => $part, 'metadata' => 'hpb'))))) !== '') break;
    } else {
        $to = array('recipient' => array('user_id' => (string) $ext));
        if ($jpeg !== '') {
            if (strlen($jpeg) > 1000000 && ($im = @imagecreatefromstring($jpeg))) { $im = imagesx($im) > 1080 ? imagescale($im, 1080) : $im; ob_start(); imagejpeg($im, null, 68); $jpeg = (string) ob_get_clean(); }   // Zalo nhận ảnh tối đa 1 MB
            list($type, $raw) = hpb_so_multipart(array(), 'file', $jpeg);
            $up = hpb_so_oa_api('POST', '/v2.0/oa/upload/image', $raw, $type);
            $aid = (string) ($up['data']['attachment_id'] ?? '');
            $err = $aid === '' ? (hpb_so_oa_error($up) ?: 'Zalo không nhận ảnh') : '';
            if ($err === '') { hpb_so_mark($ext, '[anh]'); $err = hpb_so_oa_error(hpb_so_oa_api('POST', '/v3.0/oa/message/cs', wp_json_encode($to + array('message' => array('attachment' => array('type' => 'template', 'payload' => array('template_type' => 'media', 'elements' => array(array('media_type' => 'image', 'attachment_id' => $aid))))))))); }
        }
        foreach ($err === '' ? hpb_so_split($text) : array() as $part) { hpb_so_mark($ext, $part); if (($err = hpb_so_oa_error(hpb_so_oa_api('POST', '/v3.0/oa/message/cs', wp_json_encode($to + array('message' => array('text' => $part)), JSON_UNESCAPED_UNICODE)))) !== '') break; }
    }
    if ($err !== '') hpb_so_fail($ch, $err); else delete_option('hpb_ai_so_err_' . $ch);
    return $err;
}

/** Nhân viên trả lời từ bất kỳ đâu (hộp thư, Telegram, Zalo cá nhân): chuyển tiếp cho khách ở đúng kênh. */
add_action('hpb_ai_message_saved', function ($id, $sid, $role, $text, $extra) {
    if ($role !== 'agent' || !empty($GLOBALS['hpb_so_quiet'])) return;
    register_shutdown_function(function () use ($sid, $text, $extra) {
        global $wpdb;
        $s = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . hpb_ai_table_sessions() . ' WHERE id=%d', (int) $sid), ARRAY_A);
        if (!$s || empty($s['channel']) || empty($s['ext_id'])) return;
        $aid = (int) ($extra['attachment_id'] ?? 0);
        $jpeg = $aid ? (string) $wpdb->get_var($wpdb->prepare('SELECT data FROM ' . hpb_ai_table('attachments') . ' WHERE id=%d AND session_id=%d', $aid, (int) $sid)) : '';
        $err = hpb_so_send($s['channel'], $s['ext_id'], $aid && $text === 'Đã gửi 1 ảnh' ? '' : trim($text), $jpeg);
        if ($err === '') return;
        $note = 'Tin vừa rồi chưa tới khách trên ' . hpb_so_label($s['channel']) . ': ' . $err;
        hpb_ai_message($sid, 'system', $note);
        if (function_exists('hpb_ai_tg_ready') && hpb_ai_tg_ready()) hpb_ai_tg_send('⚠️ ' . $note, (int) $sid, true, array(), false);
        if (function_exists('hpb_zb_ready') && hpb_zb_ready()) foreach (array_keys(hpb_zb_cfg()['chats']) as $chat) hpb_zb_say($chat, '⚠️ ' . $note);
    });
}, 10, 5);
add_action('hpb_ai_agent_recalled', function ($sid) {
    global $wpdb;
    $ch = (string) $wpdb->get_var($wpdb->prepare('SELECT channel FROM ' . hpb_ai_table_sessions() . ' WHERE id=%d', (int) $sid));
    if ($ch !== '') hpb_ai_message($sid, 'system', 'Chỉ thu hồi được trong hộp thư này. Khách vẫn thấy tin trên ' . hpb_so_label($ch) . '.');
});

// ── Nhận tin từ kênh ─────────────────────────────────────────────────────────
add_action('rest_api_init', function () {
    $open = '__return_true';   // xác thực bằng chữ ký ngay trong hàm xử lý
    register_rest_route('hpb/v1', '/social/fb', array('methods' => 'GET,POST', 'callback' => 'hpb_so_hook_fb', 'permission_callback' => $open));
    register_rest_route('hpb/v1', '/social/oa', array('methods' => 'GET,POST', 'callback' => 'hpb_so_hook_oa', 'permission_callback' => $open));
    register_rest_route('hpb/v1', '/social/run', array('methods' => 'POST', 'callback' => function () { hpb_so_after(); return new WP_REST_Response(array('ok' => true)); }, 'permission_callback' => function ($r) { return hash_equals(hpb_so_run_key(), (string) $r->get_header('x-hpb-run')); }));
});
function hpb_so_run_key() { return hash_hmac('sha256', 'hpb-so-run', wp_salt('auth')); }

function hpb_so_push($ch, $ext, $mid, $dir, $at, $payload) {
    global $wpdb;
    if (!preg_match('/^[A-Za-z0-9_-]{3,64}$/D', $ext)) return 0;
    return (int) $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . hpb_ai_table('inbound') . ' (channel,ext_id,mid,dir,sent_at,payload,created_at) VALUES (%s,%s,%s,%s,%d,%s,%s)', $ch, $ext, hash('sha256', "$ch|$mid"), $dir, (int) $at, wp_json_encode($payload), hpb_ai_now()));
}

function hpb_so_hook_fb($r) {
    $c = hpb_so_cfg('fb');
    if ($r->get_method() === 'GET') {
        if ($r['hub_mode'] !== 'subscribe' || $c['verify'] === '' || !hash_equals($c['verify'], (string) $r['hub_verify_token'])) return new WP_REST_Response('Forbidden', 403);
        header('Content-Type: text/plain; charset=utf-8');
        echo preg_replace('/[^A-Za-z0-9_-]/', '', (string) $r['hub_challenge']);
        exit;
    }
    $raw = $r->get_body();
    if ($c['app_secret'] === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $c['app_secret']), (string) $r->get_header('x-hub-signature-256'))) return new WP_REST_Response('Forbidden', 403);
    if ($c['paused']) return new WP_REST_Response('EVENT_RECEIVED', 200);   // tạm tắt: tin vẫn nằm trong hộp thư của fanpage
    $u = json_decode($raw, true);
    $n = 0;
    if (($u['object'] ?? '') === 'page') foreach ((array) ($u['entry'] ?? array()) as $e) {
        if ((string) ($e['id'] ?? '') !== $c['page_id']) continue;
        foreach ((array) ($e['messaging'] ?? array()) as $m) {
            $msg = $m['message'] ?? array(); $post = $m['postback'] ?? array();
            if ((!$msg && !$post) || !empty($msg['is_deleted'])) continue;
            $echo = !empty($msg['is_echo']);
            if ($echo && ($msg['metadata'] ?? '') === 'hpb') continue;      // tin do chính plugin gửi
            $p = array('text' => (string) ($msg['text'] ?? $post['title'] ?? ''), 'images' => array(), 'other' => '');
            foreach ((array) ($msg['attachments'] ?? array()) as $a) {
                if (($a['type'] ?? '') === 'image' && empty($a['payload']['sticker_id'])) $p['images'][] = (string) ($a['payload']['url'] ?? '');
                elseif (($a['type'] ?? '') !== 'fallback') $p['other'] = !empty($a['payload']['sticker_id']) ? 'nhãn dán' : (array('audio' => 'ghi âm', 'video' => 'video', 'file' => 'tệp', 'location' => 'vị trí')[$a['type'] ?? ''] ?? 'nội dung khác');
            }
            $ext = (string) ($echo ? ($m['recipient']['id'] ?? '') : ($m['sender']['id'] ?? ''));
            $at = (int) ($m['timestamp'] ?? 0);
            $n += hpb_so_push('fb', $ext, (string) ($msg['mid'] ?? $post['mid'] ?? md5($ext . $at)), $echo ? 'out' : 'in', $at, $p);
        }
    }
    if ($n) hpb_so_after();
    return new WP_REST_Response('EVENT_RECEIVED', 200);
}

function hpb_so_hook_oa($r) {
    // Luôn trả 200: trang quản trị Zalo gọi thử địa chỉ này trước khi có khoá. Chỉ xử lý khi chữ ký đúng.
    $ok = new WP_REST_Response(array('ok' => true), 200);
    $raw = $r->get_body();
    $u = json_decode($raw, true);
    $c = hpb_so_cfg('oa');
    if ($r->get_method() !== 'POST' || !is_array($u) || $c['oa_secret'] === '') return $ok;
    $mac = preg_replace('/^mac\s*=\s*/', '', trim((string) $r->get_header('x-zevent-signature')));
    if (!hash_equals(hash('sha256', ($u['app_id'] ?? '') . $raw . ($u['timestamp'] ?? '') . $c['oa_secret']), $mac)) {
        if ($mac !== '' && !get_transient('hpb_so_oa_sig')) { set_transient('hpb_so_oa_sig', 1, 10 * MINUTE_IN_SECONDS); hpb_so_fail('oa', 'Có tin từ Zalo nhưng sai chữ ký. Kiểm tra lại ô OA Secret Key.'); }
        return $ok;
    }
    if ($c['paused']) return $ok;   // tạm tắt: tin vẫn nằm trong trang quản trị OA
    $ev = (string) ($u['event_name'] ?? '');
    if ((string) ($u['app_id'] ?? '') !== $c['app_id'] || !preg_match('/^(user|oa)_send_(text|image|link|sticker|gif|audio|video|file|location)$/D', $ev, $x)) return $ok;
    $oa = (string) ($x[1] === 'user' ? ($u['recipient']['id'] ?? '') : ($u['sender']['id'] ?? ''));
    if ($c['oa_id'] !== '' && $oa !== $c['oa_id']) return $ok;
    $ext = (string) ($x[1] === 'user' ? ($u['sender']['id'] ?? '') : ($u['recipient']['id'] ?? ''));
    $p = array('text' => (string) ($u['message']['text'] ?? ''), 'images' => array(), 'other' => '');
    if ($x[2] === 'image') foreach ((array) ($u['message']['attachments'] ?? array()) as $a) $p['images'][] = (string) ($a['payload']['url'] ?? '');
    elseif ($x[2] !== 'text' && $x[2] !== 'link') $p['other'] = array('sticker' => 'nhãn dán', 'gif' => 'ảnh động', 'audio' => 'ghi âm', 'video' => 'video', 'file' => 'tệp', 'location' => 'vị trí')[$x[2]];
    $at = (int) ($u['timestamp'] ?? 0);
    if (hpb_so_push('oa', $ext, (string) ($u['message']['msg_id'] ?? md5($ext . $at)), $x[1] === 'user' ? 'in' : 'out', $at, $p)) hpb_so_after();
    return $ok;
}

/** Trả lời Facebook/Zalo trước, xử lý sau. Máy chủ không hỗ trợ thì tự gọi lại chính mình. */
function hpb_so_after() {
    static $done = false;
    if ($done) return;
    $done = true;
    register_shutdown_function(function () {
        $f = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
        if ($f !== '') $f();
        elseif (($_SERVER['HTTP_X_HPB_RUN'] ?? '') === '') { hpb_so_kick(); return; }
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) @set_time_limit(150);
        hpb_so_run();
    });
}
function hpb_so_kick() { wp_remote_post(rest_url('hpb/v1/social/run'), array('blocking' => false, 'timeout' => 1, 'headers' => array('X-HPB-Run' => hpb_so_run_key()))); }

/** Xử lý tin chờ của 1 khách; còn khách khác thì mở lượt mới. */
function hpb_so_run() {
    global $wpdb;
    $t = hpb_ai_table('inbound');
    $x = $wpdb->get_row("SELECT channel,ext_id FROM $t WHERE state='new' ORDER BY id LIMIT 1", ARRAY_A);
    if (!$x) return;
    $lock = 'hpbso_' . md5($wpdb->prefix . $x['channel'] . $x['ext_id']);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock)) !== 1) {   // lượt khác đang lo khách này và sẽ quét lại
        $other = $wpdb->get_row($wpdb->prepare("SELECT channel,ext_id FROM $t WHERE state='new' AND NOT (channel=%s AND ext_id=%s) ORDER BY id LIMIT 1", $x['channel'], $x['ext_id']), ARRAY_A);
        if (!$other) return;
        $x = $other;
        $lock = 'hpbso_' . md5($wpdb->prefix . $x['channel'] . $x['ext_id']);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock)) !== 1) return;
    }
    try {
        for ($round = 0; $round < 6; $round++) {
            // Khách hay nhắn liền nhiều câu ngắn: chờ chút rồi gộp, để AI trả lời 1 lần.
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE state='new' AND dir='in' AND channel=%s AND ext_id=%s LIMIT 1", $x['channel'], $x['ext_id']))) usleep((int) apply_filters('hpb_ai_social_wait', 2500000));
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE state='new' AND channel=%s AND ext_id=%s ORDER BY sent_at,id LIMIT 30", $x['channel'], $x['ext_id']), ARRAY_A);
            if (!$rows) break;
            $ids = implode(',', array_map('intval', array_column($rows, 'id')));
            $wpdb->query("UPDATE $t SET state='run',tries=tries+1 WHERE id IN ($ids)");
            hpb_so_process($x['channel'], $x['ext_id'], $rows);
            $wpdb->query("UPDATE $t SET state='done',payload=NULL WHERE id IN ($ids)");
        }
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    if ($wpdb->get_var("SELECT id FROM $t WHERE state='new' LIMIT 1")) hpb_so_kick();
}
/** Mỗi phút: vớt tin bị bỏ dở, giữ mã Zalo OA luôn còn hạn, dọn dấu vết cũ. */
add_action('hpb_ai_jobs', function () {
    global $wpdb;
    if (get_option('hpb_ai_social_schema') !== '1') return;
    $oa = hpb_so_cfg('oa');
    if ($oa['connected'] && $oa['exp'] < time() + 2 * HOUR_IN_SECONDS) hpb_so_oa_token(true);
    if (!hpb_so_cfg('fb')['connected'] && !$oa['connected']) return;
    $t = hpb_ai_table('inbound'); $old = gmdate('Y-m-d H:i:s', time() - 240);
    $wpdb->query($wpdb->prepare("UPDATE $t SET state=IF(tries<2,'new','done') WHERE state='run' AND created_at<%s", $old));
    $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE state='done' AND created_at<%s", gmdate('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS)));
    if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE state='new' AND created_at<%s LIMIT 1", gmdate('Y-m-d H:i:s', time() - 30)))) hpb_so_run();
}, 20);

function hpb_so_process($ch, $ext, $rows) {
    $batch = array('text' => array(), 'images' => array(), 'other' => '');
    $flush = function () use (&$batch, $ch, $ext) { if ($batch['text'] || $batch['images'] || $batch['other'] !== '') hpb_so_customer($ch, $ext, $batch); $batch = array('text' => array(), 'images' => array(), 'other' => ''); };
    foreach ($rows as $row) {
        $p = json_decode((string) $row['payload'], true) ?: array();
        if ($row['dir'] === 'out') { $flush(); hpb_so_staff($ch, $ext, $p, (int) $row['sent_at']); continue; }
        if (trim((string) $p['text']) !== '') $batch['text'][] = trim($p['text']);
        $batch['images'] = array_merge($batch['images'], $p['images']);
        if ($p['other'] !== '') $batch['other'] = $p['other'];
    }
    $flush();
}

/** Mỗi khách trên 1 kênh có 1 cuộc trò chuyện, dùng mãi. */
function hpb_so_session($ch, $ext) {
    global $wpdb; $t = hpb_ai_table_sessions();
    $_COOKIE['hpb_ai_visitor'] = hash_hmac('sha256', "so|$ch|$ext", wp_salt('auth'));   // khách ảo ổn định cho kênh này
    $s = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE channel=%s AND ext_id=%s ORDER BY id DESC LIMIT 1", $ch, $ext), ARRAY_A);
    if (!$s) {
        $wpdb->insert($t, array('session_key' => bin2hex(random_bytes(32)), 'created_at' => hpb_ai_now(), 'updated_at' => hpb_ai_now(), 'language' => 'vi', 'ip_address' => '', 'device_type' => 'mobile', 'channel' => $ch, 'ext_id' => $ext));
        $s = array('id' => (int) $wpdb->insert_id, 'mode' => 'ai', 'status' => 'new', 'customer_name' => '', 'customer_phone' => '', 'channel' => $ch, 'ext_id' => $ext);
    }
    $set = array('owner_hash' => hpb_ai_owner(), 'expires_at' => gmdate('Y-m-d H:i:s', time() + YEAR_IN_SECONDS));
    if (trim((string) $s['customer_name']) === '' && !get_transient('hpb_so_n_' . $s['id'])) {
        set_transient('hpb_so_n_' . $s['id'], 1, DAY_IN_SECONDS);
        $d = $ch === 'fb' ? hpb_so_graph('GET', rawurlencode($ext) . '?fields=name') : hpb_so_oa_api('GET', '/v3.0/oa/user/detail?data=' . rawurlencode(wp_json_encode(array('user_id' => (string) $ext))));
        $name = sanitize_text_field((string) ($ch === 'fb' ? ($d['name'] ?? '') : ($d['data']['display_name'] ?? '')));
        if ($name !== '') $set['customer_name'] = mb_substr($name, 0, 100);
    }
    $wpdb->update($t, $set, array('id' => $s['id']));
    return $set + $s;
}

function hpb_so_request($route, $params) {
    $r = new WP_REST_Request('POST', $route);
    $r->set_header('x-hpb-csrf', hpb_ai_csrf());
    $r->set_body_params($params);
    return $r;
}

function hpb_so_customer($ch, $ext, $b) {
    global $wpdb; $t = hpb_ai_table_sessions();
    $s = hpb_so_session($ch, $ext); $sid = (int) $s['id']; $c = hpb_so_cfg($ch);
    $text = mb_substr(trim(wp_strip_all_tags(implode("\n", $b['text']))), 0, 2900);
    $aid = 0;
    foreach (array_slice(array_filter($b['images']), 0, 5) as $url) {
        if (!wp_http_validate_url($url)) continue;
        $res = wp_safe_remote_get($url, array('timeout' => 15, 'limit_response_size' => 10 * MB_IN_BYTES));
        $new = is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200 ? 0 : hpb_ai_agent_image($sid, wp_remote_retrieve_body($res));
        if ($new && $aid) hpb_ai_message($sid, 'user', 'Khách gửi ảnh', array('attachment_id' => $aid));
        if ($new) $aid = $new;
    }
    $silent = !$c['ai'];
    if ($text === '') {
        if ($aid) $text = 'Khách gửi ảnh';
        elseif ($b['images']) { $text = '[Khách gửi ảnh, chưa tải về được. Xem trên ' . hpb_so_label($ch) . ']'; $silent = true; }
        else { $text = '[Khách gửi ' . $b['other'] . ', xem trên ' . hpb_so_label($ch) . ']'; $silent = true; }
    }
    $mode = (string) $s['mode'];
    if (($s['status'] ?? '') === 'spam') { hpb_ai_message($sid, 'user', $text, array('attachment_id' => $aid)); return; }
    if ($mode === 'closed') { $mode = 'ai'; $wpdb->update($t, array('mode' => 'ai', 'status' => 'new', 'closed_at' => null), array('id' => $sid)); }
    if ($mode === 'human' && $c['resume'] > 0) {
        $last = (string) $wpdb->get_var($wpdb->prepare('SELECT MAX(created_at) FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND role='agent'", $sid));
        if ($last !== '' && strtotime($last . ' UTC') < time() - $c['resume'] * HOUR_IN_SECONDS) { $mode = 'ai'; $wpdb->update($t, array('mode' => 'ai'), array('id' => $sid)); hpb_ai_message($sid, 'system', 'Quá ' . (int) $c['resume'] . ' giờ chưa có người trả lời, AI trả lời tiếp.'); }
    }
    // Giới hạn lượt hỏi tính theo từng khách, không theo địa chỉ máy chủ Facebook/Zalo.
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $_SERVER['REMOTE_ADDR'] = 'fd00:' . implode(':', str_split(substr(md5("$ch$ext"), 0, 28), 4));
    try {
        $req = hpb_so_request('/hpb/v1/chat', array('session_id' => $sid, 'message' => $text, 'request_id' => bin2hex(random_bytes(16)), 'attachment_id' => $aid));
        if ($silent) {
            hpb_ai_message($sid, 'user', $text, array('attachment_id' => $aid));
            if ($mode === 'ai') $wpdb->update($t, array('mode' => 'waiting'), array('id' => $sid));
            @apply_filters('rest_pre_dispatch', null, rest_get_server(), $req);   // chỉ để báo Telegram/Zalo, không gọi AI
        } else {
            if ($mode !== 'human' && $ch === 'fb') hpb_so_graph('POST', $c['page_id'] . '/messages', array('recipient' => array('id' => (string) $ext), 'sender_action' => 'typing_on'));
            $GLOBALS['hpb_so_channel'] = $ch;
            $before = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(MAX(id),0) FROM ' . hpb_ai_table_messages() . ' WHERE session_id=%d', $sid));
            for ($i = 0; $i < 12; $i++) {
                $res = @rest_do_request($req); $d = $res->get_data();
                if ($res->get_status() !== 409) break;
                sleep(2);
            }
            unset($GLOBALS['hpb_so_channel']);
            $reply = $res->get_status() === 200 ? hpb_so_plain($d['reply'] ?? '') : (($d['code'] ?? '') === 'guard' ? (string) $d['message'] : '');
            if ($reply !== '') { $err = hpb_so_send($ch, $ext, $reply); if ($err !== '') hpb_ai_message($sid, 'system', 'Câu trả lời của AI chưa tới khách trên ' . hpb_so_label($ch) . ': ' . $err); }
            elseif ($res->get_status() !== 200 && ($d['code'] ?? '') !== 'guard') {   // hết lượt, AI lỗi, ô chat đang tắt: không để khách chờ trong im lặng
                if (!$wpdb->get_var($wpdb->prepare('SELECT id FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND id>%d AND role='user' LIMIT 1", $sid, $before))) hpb_ai_message($sid, 'user', $text, array('attachment_id' => $aid));
                if ($mode === 'ai') $wpdb->update($t, array('mode' => 'waiting'), array('id' => $sid));
                if (!get_transient('hpb_so_w_' . $sid)) { set_transient('hpb_so_w_' . $sid, 1, HOUR_IN_SECONDS); hpb_so_say($s, 'Dạ em đã nhận được tin. Nhân viên sẽ trả lời mình sớm nhất ạ.'); }
            }
            if ($mode === 'ai' && $res->get_status() === 200 && preg_match('/(gặp|nói chuyện với|chat với|chuyển (cho|sang|qua)|cần)\s.{0,20}(nhân viên|tư vấn viên|chuyên viên|người thật|admin|quản lý)/iu', $text)) {
                @rest_do_request(hpb_so_request('/hpb/v1/session', array('session_id' => $sid, 'action' => 'handoff')));
                hpb_so_say($s, 'Dạ em đã báo nhân viên, mình chờ chút ạ.');
            }
        }
    } finally { $_SERVER['REMOTE_ADDR'] = $ip; }
    // Khách để số ngay trong tin nhắn (kênh này không có biểu mẫu).
    $lead = hpb_ai_extract_lead_info($text); $set = array();
    if ($lead['phone'] !== '' && trim((string) ($s['customer_phone'] ?? '')) === '') $set['customer_phone'] = $lead['phone'];
    if ($lead['email'] !== '' && trim((string) ($s['customer_email'] ?? '')) === '') $set['customer_email'] = $lead['email'];
    if ($set) {
        $wpdb->update($t, $set + array('status' => 'lead', 'lead_source' => 'chat'), array('id' => $sid));
        hpb_ai_notify_lead(array_merge($wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $sid), ARRAY_A), $set));
    }
}
/** Câu báo tự động: gửi khách và lưu vào cuộc trò chuyện. */
function hpb_so_say($s, $text) { hpb_ai_message($s['id'], 'assistant', $text); return hpb_so_send($s['channel'], $s['ext_id'], $text); }

/** Nhân viên trả lời ngay trong fanpage hoặc OA: chép vào hộp thư và cho AI ngừng. */
function hpb_so_staff($ch, $ext, $p, $at) {
    global $wpdb;
    $text = trim((string) $p['text']); $key = $p['images'] && $text === '' ? '[anh]' : $text;
    if (get_transient('hpb_so_e_' . md5($ext . '|' . $key))) return;      // chính là tin plugin vừa gửi
    $s = hpb_so_session($ch, $ext); $sid = (int) $s['id'];
    $aid = 0;
    if ($p['images'] && wp_http_validate_url($p['images'][0])) { $res = wp_safe_remote_get($p['images'][0], array('timeout' => 15, 'limit_response_size' => 10 * MB_IN_BYTES)); $aid = is_wp_error($res) ? 0 : hpb_ai_agent_image($sid, wp_remote_retrieve_body($res)); }
    if ($text === '') $text = $p['images'] ? 'Đã gửi 1 ảnh' : ($p['other'] !== '' ? '[Đã gửi ' . $p['other'] . ' trên ' . hpb_so_label($ch) . ']' : '');
    if ($text === '') return;
    $GLOBALS['hpb_so_quiet'] = 1;
    $id = hpb_ai_message($sid, 'agent', $text, array('attachment_id' => $aid));
    unset($GLOBALS['hpb_so_quiet']);
    // Lời chào tự động của trang tới trong vài giây sau tin khách, không phải người thật trả lời.
    $asked = (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(sent_at) FROM ' . hpb_ai_table('inbound') . " WHERE channel=%s AND ext_id=%s AND dir='in' AND sent_at<=%d", $ch, $ext, $at));
    if ($asked && $at - $asked < 8000) return;
    $wpdb->update(hpb_ai_table_sessions(), array('mode' => 'human', 'closed_at' => null, 'updated_at' => hpb_ai_now()), array('id' => $sid));
    do_action('hpb_ai_agent_replied', $sid, $id);
}

/** Dặn AI viết hợp với khung chat của kênh. */
add_filter('hpb_ai_system_prompt', function ($system) {
    $ch = $GLOBALS['hpb_so_channel'] ?? '';
    return $ch === '' ? $system : $system . "\n\nKHÁCH ĐANG NHẮN QUA " . mb_strtoupper(hpb_so_label($ch)) . ": viết chữ thường, ngắn, không dùng markdown, bảng hay ký hiệu [1]. Không nhắc tới nút bấm, biểu mẫu hay khung chat trên website. Cần liên hệ thì xin số điện thoại ngay trong cuộc trò chuyện này.";
});

/** Zalo xác thực tên miền bằng thẻ meta ở trang chủ. */
add_action('wp_head', function () { $m = hpb_so_cfg('oa')['site']; if ($m !== '') echo '<meta name="zalo-platform-site-verification" content="' . esc_attr($m) . '">' . "\n"; }, 1);
