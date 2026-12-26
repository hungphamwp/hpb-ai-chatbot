<?php
/**
 * Zalo cá nhân 2 chiều, qua Zalo Bot Platform chính thức (https://bot.zapps.me/docs/).
 * Khách nhắn ở ô chat web -> bot báo về Zalo của chủ site; chủ site trả lời bot -> hiện trong khung chat của khách.
 * Zalo không gửi kèm "đang trả lời tin nào", nên khi có nhiều khách thì hỏi lại gửi cho ai, không đoán.
 * Cấu hình ở option riêng hpb_ai_zalo_bot; token không bao giờ hiện lại đầy đủ.
 */
if (!defined('ABSPATH')) exit;

function hpb_zb_cfg() {
    $c = get_option('hpb_ai_zalo_bot', array());
    return array_merge(array('token' => '', 'secret' => '', 'bot' => '', 'connected' => 0, 'paused' => 0, 'chats' => array()), is_array($c) ? $c : array());
}
function hpb_zb_save($change) { update_option('hpb_ai_zalo_bot', array_merge(hpb_zb_cfg(), $change), false); }
function hpb_zb_ready() { $c = hpb_zb_cfg(); return $c['token'] !== '' && $c['connected'] && !$c['paused'] && $c['chats']; }
function hpb_zb_webhook_url() { return rest_url('hpb/v1/zalo-bot'); }

/** Gọi Zalo Bot API. $photo = nội dung ảnh thì gửi dạng multipart. */
function hpb_zb_api($method, $body = array(), $photo = '') {
    $token = hpb_zb_cfg()['token'];
    if ($token === '') return array('ok' => false, 'description' => 'Chưa có token');
    $args = array('timeout' => 15, 'headers' => array('Content-Type' => 'application/json'), 'body' => wp_json_encode((object) $body));
    if ($photo !== '') {
        $mark = 'hpb' . wp_generate_password(24, false);
        $raw = '';
        foreach ($body as $k => $v) $raw .= "--$mark\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
        $raw .= "--$mark\r\nContent-Disposition: form-data; name=\"photo\"; filename=\"anh.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n$photo\r\n--$mark--\r\n";
        $args = array('timeout' => 30, 'headers' => array('Content-Type' => 'multipart/form-data; boundary=' . $mark), 'body' => $raw);
    }
    $res = wp_remote_post('https://bot-api.zaloplatforms.com/bot' . $token . '/' . $method, $args);
    $data = is_wp_error($res) ? null : json_decode(wp_remote_retrieve_body($res), true);
    if (!is_array($data)) $data = array('ok' => false, 'description' => 'Máy chủ không kết nối được tới Zalo');
    if (empty($data['ok']) && strpos($method, 'send') === 0) {
        $code = (int) ($data['error_code'] ?? 0);
        update_option('hpb_zb_error', array('at' => time(), 'text' => $code === 429 ? 'Bot đã hết lượt gửi tin trong tháng của gói Zalo Bot.' : sanitize_text_field((string) ($data['description'] ?? 'Không rõ lỗi')) . ($code ? " (mã $code)" : '')), false);
    }
    return $data;
}
function hpb_zb_say($chat, $text) { return !empty(hpb_zb_api('sendMessage', array('chat_id' => (string) $chat, 'text' => mb_substr($text, 0, 1950)))['ok']); }

/** Báo cho mọi Zalo đã ghép. */
function hpb_zb_notify($sid, $text, $attachment = 0) {
    global $wpdb;
    $recent = array_filter((array) get_option('hpb_zb_recent', array()), function ($t) { return microtime(true) - (float) $t < 6 * HOUR_IN_SECONDS; });
    $recent[(int) $sid] = microtime(true);
    update_option('hpb_zb_recent', $recent, false);
    $photo = $attachment ? (string) $wpdb->get_var($wpdb->prepare('SELECT data FROM ' . hpb_ai_table('attachments') . ' WHERE id=%d AND session_id=%d', (int) $attachment, (int) $sid)) : '';
    foreach (array_keys(hpb_zb_cfg()['chats']) as $chat) {
        hpb_zb_say($chat, $text);
        if ($photo !== '') hpb_zb_api('sendPhoto', array('chat_id' => (string) $chat, 'caption' => 'Ảnh của khách #' . (int) $sid), $photo);
    }
}

// ── web -> Zalo ──────────────────────────────────────────────────────────────
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    $route = $request->get_route();
    if ($request->get_method() !== 'POST' || !in_array($route, array('/hpb/v1/chat', '/hpb/v1/lead', '/hpb/v1/session'), true) || !hpb_zb_ready()) return $result;
    $sid = (int) $request->get_param('session_id');
    if ($sid <= 0) return $result;
    if ($route === '/hpb/v1/session' && $request->get_param('action') !== 'handoff') return $result;
    $text = is_string($request->get_param('message')) ? trim(wp_strip_all_tags($request->get_param('message'))) : '';
    $before = time();
    register_shutdown_function(function () use ($sid, $route, $text, $before) {
        global $wpdb;
        $s = hpb_ai_tg_session($sid);
        if (!$s) return;
        $name = hpb_ai_tg_name($s) . (trim((string) $s['customer_name']) !== '' ? " (#$sid)" : '');
        $waiting = ($s['mode'] ?? '') === 'waiting' && !get_transient('hpb_zb_h_' . $sid);
        if ($route !== '/hpb/v1/chat') {
            $key = $route === '/hpb/v1/lead' ? 'l' : 'h';
            if (get_transient("hpb_zb_{$key}_$sid") || ($key === 'l' ? ($s['status'] ?? '') !== 'lead' : !$waiting)) return;
            set_transient("hpb_zb_{$key}_$sid", 1, HOUR_IN_SECONDS);
            hpb_zb_notify($sid, ($key === 'l' ? '📞 KHÁCH ĐỂ LẠI LIÊN HỆ' : '🙋 KHÁCH MUỐN GẶP NHÂN VIÊN') . "\n$name\n" . hpb_ai_tg_who($s) . "\nCâu đầu: " . mb_substr((string) $s['first_query'], 0, 300));
            return;
        }
        $row = $text === '' ? null : $wpdb->get_row($wpdb->prepare('SELECT id,attachment_id,created_at FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND role='user' AND content=%s ORDER BY id DESC LIMIT 1", $sid, $text), ARRAY_A);
        if (!$row || strtotime($row['created_at'] . ' UTC') < $before - 120 || get_transient('hpb_zb_m_' . $row['id'])) return;   // tin bị chặn hoặc đã báo
        set_transient('hpb_zb_m_' . $row['id'], 1, HOUR_IN_SECONDS);
        $first = !get_transient('hpb_zb_s_' . $sid);
        set_transient('hpb_zb_s_' . $sid, 1, 6 * HOUR_IN_SECONDS);
        $ai = ($s['mode'] ?? '') === 'human' ? '' : trim(wp_strip_all_tags((string) $wpdb->get_var($wpdb->prepare('SELECT content FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND role='assistant' AND id>%d ORDER BY id DESC LIMIT 1", $sid, $row['id']))));
        $head = $waiting ? '🙋 CẦN NGƯỜI TRẢ LỜI · ' : ($first ? '🔔 KHÁCH MỚI · ' : '💬 ');
        if ($waiting) set_transient('hpb_zb_h_' . $sid, 1, HOUR_IN_SECONDS);
        hpb_zb_notify($sid, $head . $name . "\n" . mb_substr($text, 0, 1200) . ($ai !== '' ? "\n\n🤖 AI đã trả lời: " . mb_substr($ai, 0, 350) . (mb_strlen($ai) > 350 ? '…' : '') : '') . ($first ? "\n\nNhắn lại ở đây là gửi cho khách. Muốn chỉ định khách: #$sid nội dung" : ''), (int) $row['attachment_id']);
    });
    return $result;
}, 11, 3);

// ── Zalo -> web ──────────────────────────────────────────────────────────────
add_action('rest_api_init', function () {
    register_rest_route('hpb/v1', '/zalo-bot', array('methods' => 'POST', 'callback' => 'hpb_zb_webhook', 'permission_callback' => function ($r) {
        $secret = hpb_zb_cfg()['secret'];
        $given = (string) $r->get_header('x-bot-api-secret-token');
        return $secret !== '' && $given !== '' && hash_equals($secret, $given) ? true : new WP_Error('forbidden', 'Forbidden', array('status' => 403));
    }));
});

function hpb_zb_webhook($r) {
    $ok = new WP_REST_Response(array('ok' => true), 200);
    $u = $r->get_json_params();
    if (isset($u['result']) && is_array($u['result'])) $u = $u['result'];
    $m = is_array($u) ? ($u['message'] ?? null) : null;
    if (!is_array($m) || !empty($m['from']['is_bot']) || ($m['chat']['chat_type'] ?? 'PRIVATE') !== 'PRIVATE') return $ok;
    $chat = (string) ($m['chat']['id'] ?? '');
    $mid = (string) ($m['message_id'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]{4,64}$/D', $chat) || ($mid !== '' && get_transient('hpb_zb_u_' . md5($mid)))) return $ok;
    if ($mid !== '') set_transient('hpb_zb_u_' . md5($mid), 1, DAY_IN_SECONDS);
    $text = trim((string) ($m['text'] ?? '')) ?: trim((string) ($m['caption'] ?? ''));
    $cfg = hpb_zb_cfg();

    if (!isset($cfg['chats'][$chat])) {   // người lạ: chỉ nhận đúng mã ghép, còn lại im lặng
        $pair = get_transient('hpb_zb_pair');
        if (!is_array($pair) || !preg_match('/^\d{6}$/D', $text)) return $ok;
        if (!hash_equals($pair['code'], $text)) { $pair['wrong']++; if ($pair['wrong'] >= 10) delete_transient('hpb_zb_pair'); else set_transient('hpb_zb_pair', $pair, max(1, $pair['until'] - time())); return $ok; }
        if (count($cfg['chats']) >= 5) return $ok;
        $cfg['chats'][$chat] = mb_substr(sanitize_text_field((string) ($m['from']['display_name'] ?? 'Zalo')), 0, 60);
        hpb_zb_save(array('chats' => $cfg['chats']));
        delete_transient('hpb_zb_pair');
        hpb_zb_say($chat, '✅ Đã ghép Zalo này với ô chat của ' . wp_parse_url(home_url(), PHP_URL_HOST) . ".\n\nKhách nhắn trên web sẽ báo về đây, nhắn lại là gửi cho khách.\n/khach: danh sách khách\n#12 nội dung: gửi đúng khách số 12\n/xem 12: đọc lại\n/ai 12: để AI trả lời tiếp\n/dong 12: kết thúc");
        return $ok;
    }
    if ($cfg['paused']) { hpb_zb_say($chat, 'Zalo đang tạm tắt nên tin này chưa gửi cho khách. Bật lại ở WordPress > Trợ lý AI > Kênh nhắn tin.'); return $ok; }
    $photo = (string) ($m['photo_url'] ?? '');
    if ($text === '' && $photo === '') { hpb_zb_say($chat, '⚠️ Chưa gửi cho khách: ô chat web chỉ nhận chữ và ảnh.'); return $ok; }

    $cur_key = 'hpb_zb_c_' . md5($chat);
    $ask_key = 'hpb_zb_q_' . md5($chat);
    $cur = get_transient($cur_key);
    $recent = array_filter((array) get_option('hpb_zb_recent', array()), function ($t) { return microtime(true) - (float) $t < 6 * HOUR_IN_SECONDS; });
    arsort($recent);

    if (preg_match('/^\/(khach|start)\b/iu', $text)) { hpb_zb_say($chat, $recent ? "👥 Khách trong 6 giờ qua:\n" . hpb_zb_list(array_keys($recent)) . "\n\nGửi cho ai: #số nội dung" : 'Chưa có khách nào nhắn trong 6 giờ qua.'); return $ok; }
    if (preg_match('/^\/(xem|ai|dong|mo)(?:\s+#?(\d+))?$/iu', $text, $x)) {
        $sid = (int) ($x[2] ?? 0) ?: (count($recent) === 1 ? (int) key($recent) : 0);
        $s = $sid ? hpb_ai_tg_session($sid) : array();
        if (!$s) { hpb_zb_say($chat, 'Ghi kèm số khách, ví dụ: /' . strtolower($x[1]) . ' 12'); return $ok; }
        if (strtolower($x[1]) === 'xem') { hpb_zb_say($chat, '📜 ' . hpb_ai_tg_name($s) . "\n\n" . hpb_ai_tg_history($sid, 8)); return $ok; }
        hpb_ai_tg_set_mode($sid, strtolower($x[1]));
        if (strtolower($x[1]) === 'dong') { unset($recent[$sid]); update_option('hpb_zb_recent', $recent, false); delete_transient($cur_key); }
        hpb_zb_say($chat, array('ai' => '✓ AI trả lời tiếp ', 'dong' => '✓ Đã kết thúc chat với ', 'mo' => '✓ Đã mở lại chat với ')[strtolower($x[1])] . hpb_ai_tg_name($s));
        return $ok;
    }

    $sid = 0;
    $ask = get_transient($ask_key);
    if (is_array($ask) && preg_match('/^\d{1,2}$/D', $text) && isset($ask['ids'][(int) $text - 1])) { $sid = (int) $ask['ids'][(int) $text - 1]; $text = $ask['text']; $photo = $ask['photo']; }
    elseif (preg_match('/^#(\d+)(?:\s+(.+))?$/su', $text, $x)) { $sid = (int) $x[1]; $text = trim($x[2] ?? ''); }
    elseif (is_array($cur) && !array_filter($recent, function ($t, $id) use ($cur) { return (int) $id !== (int) $cur['sid'] && $t > $cur['at']; }, ARRAY_FILTER_USE_BOTH)) $sid = (int) $cur['sid'];
    elseif (count($recent) === 1) $sid = (int) key($recent);
    delete_transient($ask_key);
    if (!$sid) {
        if (!$recent) { hpb_zb_say($chat, "⚠️ Chưa gửi: 6 giờ qua chưa có khách nào nhắn.\nMuốn gửi cho khách cũ: #số nội dung"); return $ok; }
        $ids = array_slice(array_keys($recent), 0, 8);
        set_transient($ask_key, array('ids' => $ids, 'text' => $text, 'photo' => $photo), 15 * MINUTE_IN_SECONDS);
        $list = '';
        foreach ($ids as $i => $id) $list .= "\n" . ($i + 1) . '. ' . hpb_ai_tg_topic_name(hpb_ai_tg_session($id) ?: array('id' => $id));
        hpb_zb_say($chat, "Tin này gửi cho ai? Nhắn số thứ tự:$list");
        return $ok;
    }
    $s = hpb_ai_tg_session($sid);
    if (!$s) { hpb_zb_say($chat, "⚠️ Chưa gửi: không thấy khách #$sid."); return $ok; }
    $name = hpb_ai_tg_name($s);
    if (($s['mode'] ?? '') === 'closed') { hpb_zb_say($chat, "⚠️ Chưa gửi: cuộc chat với $name đã kết thúc. Nhắn /mo $sid để mở lại."); return $ok; }
    $switched = !is_array($cur) || (int) $cur['sid'] !== $sid;
    set_transient($cur_key, array('sid' => $sid, 'at' => microtime(true)), 30 * MINUTE_IN_SECONDS);
    if ($text === '' && $photo === '') { hpb_zb_say($chat, "✍️ Đang trả lời $name. Gõ tin tiếp theo là gửi cho khách này."); return $ok; }
    $extra = array();
    if ($photo !== '') {
        $res = wp_safe_remote_get($photo, array('timeout' => 20, 'limit_response_size' => 10 * MB_IN_BYTES));
        $aid = is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200 ? 0 : hpb_ai_agent_image($sid, wp_remote_retrieve_body($res));
        if (!$aid) { hpb_zb_say($chat, '⚠️ Chưa gửi được ảnh này cho khách. Thử lại bằng ảnh JPG hoặc PNG.'); return $ok; }
        $extra['attachment_id'] = $aid;
        if ($text === '') $text = 'Đã gửi 1 ảnh';
    }
    $id = hpb_ai_tg_to_visitor($sid, $text, $extra);
    if (!$id) { hpb_zb_say($chat, '⚠️ Chưa gửi được, nhắn lại giúp em.'); return $ok; }
    do_action('hpb_ai_agent_replied', $sid, $id);   // chép sang Telegram nếu có dùng
    // Mỗi tin bot gửi đều trừ vào hạn mức tháng, nên chỉ xác nhận khi đổi khách.
    if ($switched) hpb_zb_say($chat, "✓ Đã gửi cho $name. Các tin sau gõ tiếp là gửi cho khách này.");
    return $ok;
}
function hpb_zb_list($ids) {
    $out = array();
    foreach (array_slice($ids, 0, 15) as $id) if ($s = hpb_ai_tg_session($id)) $out[] = "#$id" . (trim((string) $s['customer_name']) !== '' ? ' ' . $s['customer_name'] : '') . ': ' . mb_substr(wp_strip_all_tags((string) $s['first_query']), 0, 60);
    return implode("\n", $out);
}

// ── Nút trên trang Trợ lý AI > Kênh nhắn tin (giao diện ở channels.php) ──────
add_action('admin_post_hpb_zb', function () {
    if (!current_user_can('manage_options')) wp_die('Không có quyền.', '', array('response' => 403));
    check_admin_referer('hpb_zb');
    $do = sanitize_key($_POST['do'] ?? '');
    $c = hpb_zb_cfg();
    $note = '';
    $bad = false;
    if ($do === 'connect') {
        $token = trim(sanitize_text_field(wp_unslash($_POST['token'] ?? '')));
        $new = $token !== '' && $token !== $c['token'];
        if ($token === '') $token = $c['token'];
        if (!preg_match('/^\d{4,25}:[A-Za-z0-9_-]{8,200}$/D', $token)) { $note = 'Token không đúng dạng. Chép nguyên dòng Bot Token trong tin Zalo gửi, ví dụ 123456789:abc...'; $bad = true; }
        elseif (wp_parse_url(hpb_zb_webhook_url(), PHP_URL_SCHEME) !== 'https') { $note = 'Zalo chỉ gửi tin tới website có HTTPS (chứng chỉ SSL).'; $bad = true; }
        else {
            $old = $c;
            hpb_zb_save(array('token' => $token, 'secret' => $c['secret'] ?: wp_generate_password(48, false, false), 'connected' => 0) + ($new ? array('chats' => array()) : array()));
            $me = hpb_zb_api('getMe');
            $set = empty($me['ok']) ? $me : hpb_zb_api('setWebhook', array('url' => hpb_zb_webhook_url(), 'secret_token' => hpb_zb_cfg()['secret']));
            if (empty($set['ok'])) { update_option('hpb_ai_zalo_bot', $old, false); $note = 'Zalo chưa nhận: ' . sanitize_text_field((string) ($set['description'] ?? 'không rõ lỗi')); $bad = true; }
            else {
                $r = $me['result'] ?? array();
                hpb_zb_save(array('connected' => time(), 'paused' => 0, 'bot' => sanitize_text_field((string) ($r['display_name'] ?? $r['account_name'] ?? $r['name'] ?? ''))));
                delete_option('hpb_zb_error');
                if (!hpb_zb_cfg()['chats']) $do = 'pair';
                $note = 'Đã kết nối bot.';
                if (isset($set['result']['verification']['ok']) && !$set['result']['verification']['ok']) { $note = 'Đã lưu, nhưng Zalo gọi thử vào website chưa được. Kiểm tra tường lửa hoặc plugin bảo mật có chặn đường dẫn /wp-json/hpb/v1/zalo-bot không.'; $bad = true; }
            }
        }
    } elseif ($do === 'test') { $good = 0; foreach (array_keys($c['chats']) as $chat) $good += hpb_zb_say($chat, '✅ Tin thử từ ô chat của ' . wp_parse_url(home_url(), PHP_URL_HOST)) ? 1 : 0; $bad = !$good; $note = $good ? "Đã gửi tin thử tới $good Zalo." : 'Chưa gửi được tin thử.'; }
    elseif ($do === 'remove') { unset($c['chats'][sanitize_text_field(wp_unslash($_POST['chat'] ?? ''))]); hpb_zb_save(array('chats' => $c['chats'])); $note = 'Đã bỏ Zalo này.'; }
    elseif ($do === 'off') { hpb_zb_api('deleteWebhook'); delete_option('hpb_ai_zalo_bot'); delete_transient('hpb_zb_pair'); $note = 'Đã gỡ Zalo và xoá token.'; }
    elseif ($do === 'pause' || $do === 'resume') { hpb_zb_save(array('paused' => $do === 'pause' ? 1 : 0)); $note = $do === 'pause' ? 'Đã tạm tắt Zalo. Tin khách vẫn vào Hộp thư.' : 'Đã bật lại Zalo.'; }
    if ($do === 'pair') set_transient('hpb_zb_pair', array('code' => (string) random_int(100000, 999999), 'wrong' => 0, 'until' => time() + 15 * MINUTE_IN_SECONDS), 15 * MINUTE_IN_SECONDS);
    set_transient('hpb_zb_note_' . get_current_user_id(), array($note, $bad), 60);
    wp_safe_redirect(admin_url('admin.php?page=hpb-kenh&k=zalo'));
    exit;
});
