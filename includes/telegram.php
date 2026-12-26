<?php
/**
 * Telegram 2 chiều: khách nhắn ở ô chat web -> báo về Telegram; trả lời trên Telegram -> hiện ngay trong khung chat của khách.
 * Cấu hình (bot token, chat ID) nhập trong Trợ lý AI > Telegram; mã bí mật webhook tự sinh khi bấm "Kết nối Telegram".
 */
if (!defined('ABSPATH')) exit;

function hpb_ai_tg_cfg() {
    $s = hpb_ai_get_settings();
    return array(
        'token'   => trim((string) $s['telegram_token']),
        'chat_id' => trim((string) $s['telegram_chat_id']),
        'secret'  => trim((string) $s['telegram_secret']),
    );
}

/** Đang tạm tắt: giữ mã bot nhưng không báo tin, không nhận trả lời từ Telegram. */
function hpb_ai_tg_paused() { return (bool) get_option('hpb_ai_tg_paused', 0); }

/** Đủ token + chat ID và không bị tạm tắt thì mới gửi thông báo. */
function hpb_ai_tg_ready() {
    $cfg = hpb_ai_tg_cfg();
    return !hpb_ai_tg_paused() && $cfg['token'] !== '' && $cfg['chat_id'] !== '';
}

function hpb_ai_tg_webhook_url() {
    return rest_url('hpb/v1/telegram');
}

/** Gọi Telegram Bot API. Trả về mảng kết quả, hoặc null khi chưa có token hay lỗi mạng. */
function hpb_ai_tg_api($method, $body) {
    $token = hpb_ai_tg_cfg()['token'];
    if ($token === '') return null;
    $args = array('timeout' => 15, 'body' => $body);
    if (is_array($body['photo'] ?? null)) {
        $mark = 'hpb' . wp_generate_password(24, false);
        $raw = '';
        foreach ($body as $key => $value) $raw .= "--$mark\r\nContent-Disposition: form-data; name=\"$key\"" . (is_array($value) ? "; filename=\"anh.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n" . $value['bytes'] : "\r\n\r\n" . $value) . "\r\n";
        $args = array('timeout' => 30, 'headers' => array('Content-Type' => 'multipart/form-data; boundary=' . $mark), 'body' => $raw . "--$mark--\r\n");
    }
    $response = wp_remote_post('https://api.telegram.org/bot' . $token . '/' . $method, $args);
    if (is_wp_error($response)) return null;
    $data = json_decode(wp_remote_retrieve_body($response), true);
    return is_array($data) ? $data : null;
}

/* ── Mỗi khách 1 khung chat riêng ─────────────────────────────────────────────
 * Bot tự bật "chủ đề" (topic) trong khung chat riêng với chủ site: mỗi khách thành 1 mục trong danh sách, giống danh sách hội thoại Zalo.
 * Chat ID là nhóm: dùng được nếu nhóm bật Chủ đề và bot là quản trị viên có quyền quản lý chủ đề. Không bật được thì chạy kiểu 1 khung chung. */
function hpb_ai_tg_topics_on() {
    $cached = get_transient('hpb_ai_tg_topics');
    if ($cached !== false) return $cached === '1';
    $chat = hpb_ai_tg_cfg()['chat_id'];
    if (strpos($chat, '-') === 0) {
        $info = hpb_ai_tg_api('getChat', array('chat_id' => $chat));
        $on = !empty($info['result']['is_forum']);
    } else {
        $info = hpb_ai_tg_api('getMe', array());
        $on = !empty($info['result']['has_topics_enabled']);
        if (!$on && !empty($info['ok'])) {
            $set = hpb_ai_tg_api('setMySettings', array('has_topics_enabled' => 'true', 'has_topic_sidebar' => 'true', 'allows_users_to_create_topics' => 'false'));
            $on = !empty($set['ok']) && !empty(hpb_ai_tg_api('getMe', array())['result']['has_topics_enabled']);
        }
    }
    set_transient('hpb_ai_tg_topics', $on ? '1' : '0', $on ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS);
    return $on;
}

/** Tên mục hiện trong danh sách: tên khách, số điện thoại, hoặc câu hỏi đầu tiên. */
function hpb_ai_tg_topic_name($session) {
    $name = trim((string) ($session['customer_name'] ?? ''));
    $extra = $name !== '' ? (string) ($session['customer_phone'] ?? '') : trim(wp_strip_all_tags((string) ($session['first_query'] ?? '')));
    return mb_substr(($name !== '' ? $name : 'Khách #' . (int) $session['id']) . ($extra !== '' ? ' · ' . $extra : ''), 0, 100);
}

/** Mã chủ đề của khách, chưa có thì tạo. 0 = không dùng chủ đề. */
function hpb_ai_tg_thread($sid, $create = true) {
    global $wpdb;
    if (!hpb_ai_tg_topics_on()) return 0;
    $sid = (int) $sid;
    $key = 'hpbtg_' . substr(md5($wpdb->prefix), 0, 12) . '_' . $sid;
    if ($create && (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,15)', $key)) !== 1) return 0;
    $session = hpb_ai_tg_session($sid);
    $thread = (int) ($session['tg_thread'] ?? 0);
    if (!$create) return $thread;
    if (!$thread && $session) {
        $made = hpb_ai_tg_api('createForumTopic', array('chat_id' => hpb_ai_tg_cfg()['chat_id'], 'name' => hpb_ai_tg_topic_name($session)));
        $thread = (int) ($made['result']['message_thread_id'] ?? 0);
        if ($thread) $wpdb->update(hpb_ai_table_sessions(), array('tg_thread' => $thread), array('id' => $sid));
        else delete_transient('hpb_ai_tg_topics');
    }
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
    return $thread;
}

/** Gửi vào khung của khách. Chủ đề đã bị xoá thì tạo lại 1 lần. Trả về mã tin Telegram. */
function hpb_ai_tg_post($method, $body, $sid = 0, $create = true) {
    global $wpdb;
    $body['chat_id'] = hpb_ai_tg_cfg()['chat_id'];
    $thread = $sid ? hpb_ai_tg_thread($sid, $create) : 0;
    if ($sid && !$create && !$thread) return 0;
    if ($thread) $body['message_thread_id'] = $thread;
    $res = hpb_ai_tg_api($method, $body);
    if ($thread && empty($res['ok']) && stripos((string) ($res['description'] ?? ''), 'thread') !== false) {
        $wpdb->update(hpb_ai_table_sessions(), array('tg_thread' => 0), array('id' => (int) $sid));
        unset($body['message_thread_id']);
        $thread = $create ? hpb_ai_tg_thread($sid) : 0;
        if (!$thread && !$create) return 0;
        if ($thread) $body['message_thread_id'] = $thread;
        $res = hpb_ai_tg_api($method, $body);
    }
    return (int) ($res['result']['message_id'] ?? 0);
}

/** Ghi lại tin web ứng với tin Telegram nào, để trích dẫn, sửa và thu hồi đúng tin. */
function hpb_ai_tg_link($message_id, $tg_id) {
    global $wpdb;
    if ($message_id && $tg_id) $wpdb->update(hpb_ai_table_messages(), array('tg_id' => (int) $tg_id), array('id' => (int) $message_id));
}
function hpb_ai_tg_find($tg_id, $sid = 0) {
    global $wpdb;
    if (!$tg_id) return array();
    $sql = 'SELECT id,session_id,role,content,reply_to,attachment_id,state,tg_id FROM ' . hpb_ai_table_messages() . ' WHERE tg_id=%d' . ($sid ? ' AND session_id=%d' : '') . ' ORDER BY id DESC LIMIT 1';
    return $wpdb->get_row($sid ? $wpdb->prepare($sql, $tg_id, $sid) : $wpdb->prepare($sql, $tg_id), ARRAY_A) ?: array();
}
/** Tham số trích dẫn khi tin web đang trả lời 1 tin cũ. */
function hpb_ai_tg_quote($reply_to) {
    global $wpdb;
    $tg = $reply_to ? (int) $wpdb->get_var($wpdb->prepare('SELECT tg_id FROM ' . hpb_ai_table_messages() . ' WHERE id=%d', (int) $reply_to)) : 0;
    return $tg ? array('reply_parameters' => wp_json_encode(array('message_id' => $tg, 'allow_sending_without_reply' => true))) : array();
}

/** Gửi 1 ảnh đã lưu lên Telegram. */
function hpb_ai_tg_photo($sid, $attachment_id, $caption = '', $extra = array(), $create = true) {
    global $wpdb;
    $bytes = $wpdb->get_var($wpdb->prepare('SELECT data FROM ' . hpb_ai_table('attachments') . ' WHERE id=%d AND session_id=%d', (int) $attachment_id, (int) $sid));
    if (!$bytes) return 0;
    return hpb_ai_tg_post('sendPhoto', array_merge($extra, array('photo' => array('bytes' => $bytes), 'caption' => mb_substr($caption, 0, 1000))), $sid, $create);
}

function hpb_ai_tg_hint() {
    return hpb_ai_tg_topics_on() ? '✍️ Gõ ngay trong khung này là gửi cho đúng khách này.' : '✍️ Gõ thẳng ở dưới là trả lời khách này.';
}

function hpb_ai_tg_send($text, $sid = 0, $human = false, $extra = array(), $keyboard = true) {
    if (!hpb_ai_tg_ready()) return 0;
    $sid = (int) $sid;
    if ($sid) {
        // Các khách vừa nhắn: chỉ dùng khi gõ ngoài khung riêng, để biết có cần hỏi lại "gửi cho ai" không.
        $recent = get_option('hpb_ai_tg_recent', array());
        if (!is_array($recent)) $recent = array();
        $recent[$sid] = time();
        update_option('hpb_ai_tg_recent', array_filter($recent, function ($t) { return time() - (int) $t < 6 * HOUR_IN_SECONDS; }), false);
    }
    $body = array_merge(array('text' => mb_substr((string) $text, 0, 3800), 'link_preview_options' => wp_json_encode(array('is_disabled' => true))), $extra);
    if ($sid && $keyboard) $body['reply_markup'] = wp_json_encode(hpb_ai_tg_keyboard($sid, $human));
    return hpb_ai_tg_post('sendMessage', $body, $sid);
}

/** Câu trả lời nhanh: bấm 1 nút là gửi luôn cho khách. */
function hpb_ai_tg_templates() {
    return array(
        'chao' => array('👋 Chào khách', hpb_ai_fill('Dạ, em chào anh/chị, em là nhân viên của {thuong_hieu}. Em đã nhận được tin, anh/chị cần hỗ trợ gì cứ nhắn em nhé!')),
        'sdt'  => array('📞 Xin SĐT', 'Anh/chị cho em xin số điện thoại hoặc Zalo, em gọi tư vấn kỹ hơn cho mình nhé.'),
        'cho'  => array('⏳ Chờ chút', 'Anh/chị chờ em 1 chút, em kiểm tra rồi trả lời ngay ạ.'),
    );
}

function hpb_ai_tg_keyboard($sid, $human) {
    $row = array();
    foreach (hpb_ai_tg_templates() as $key => $value) $row[] = array('text' => $value[0], 'callback_data' => "t:$sid:$key");
    return array('inline_keyboard' => array($row, array(
        array('text' => '📜 Xem lại', 'callback_data' => "xem:$sid"),
        array('text' => $human ? '🤖 Trả về AI' : '🤖 Để AI lo', 'callback_data' => "ai:$sid"),
        array('text' => '✅ Kết thúc', 'callback_data' => "dong:$sid"),
    )));
}

function hpb_ai_tg_session($sid) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . hpb_ai_table_sessions() . ' WHERE id=%d', (int) $sid), ARRAY_A);
    return is_array($row) ? $row : array();
}

/** Gửi 1 câu của nhân viên vào khung chat khách (dùng chung cho gõ tay, ảnh và nút mẫu). Trả về mã tin web. */
function hpb_ai_tg_to_visitor($sid, $text, $extra = array()) {
    global $wpdb;
    $sid = (int) $sid;
    $session = hpb_ai_tg_session($sid);
    if (($session['mode'] ?? '') !== 'human') hpb_ai_message($sid, 'system', hpb_ai_agent_label() . ' đã tham gia cuộc trò chuyện.');
    $wpdb->update(hpb_ai_table_sessions(), array('mode' => 'human', 'closed_at' => null, 'updated_at' => hpb_ai_now()), array('id' => $sid));
    return hpb_ai_message($sid, 'agent', sanitize_textarea_field($text), $extra);
}

function hpb_ai_tg_name($session) {
    $name = trim((string) ($session['customer_name'] ?? ''));
    return ($name !== '' ? $name : 'Khách #' . (int) ($session['id'] ?? 0)) . (function_exists('hpb_so_label') && hpb_so_label($session['channel'] ?? '') !== '' ? ' (' . hpb_so_label($session['channel']) . ')' : '');
}

function hpb_ai_tg_who($session) {
    $bits = array_filter(array($session['customer_name'] ?? '', $session['customer_phone'] ?? '', $session['customer_email'] ?? ''));
    return $bits ? implode(' · ', $bits) : 'chưa để lại liên hệ';
}

/** Vài tin gần nhất, để đọc lại ngay trên Telegram. */
function hpb_ai_tg_history($sid, $limit = 15) {
    $out = array();
    foreach (array_slice(hpb_ai_transcript($sid), -$limit) as $m) {
        if ($m['role'] === 'system') continue;
        $who = $m['role'] === 'user' ? '👤' : ($m['role'] === 'agent' ? '✍️ Bạn' : '🤖 AI');
        $out[] = $who . ': ' . ($m['attachment_id'] ? '[ảnh] ' : '') . mb_substr(trim(wp_strip_all_tags($m['content'])), 0, 260);
    }
    return $out ? implode("\n\n", $out) : 'Chưa có tin nhắn.';
}

// ── web -> Telegram ──────────────────────────────────────────────────────────
// Báo sau khi yêu cầu xử lý xong (shutdown) để không làm chậm câu trả lời cho khách.
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    $route = $request->get_route();
    if (strpos($route, '/hpb/v1/') !== 0 || $request->get_method() !== 'POST' || !hpb_ai_tg_ready()) return $result;
    $params = $request->get_params();
    $sid = (int) ($params['session_id'] ?? 0);
    if ($sid <= 0) return $result;

    if ($route === '/hpb/v1/chat') {
        $text = is_string($params['message'] ?? null) ? trim(wp_strip_all_tags($params['message'])) : '';
        $rid = is_string($params['request_id'] ?? null) ? $params['request_id'] : '';
        if ($text === '') return $result;
        $before = time();
        register_shutdown_function(function () use ($sid, $text, $rid, $before) {
            global $wpdb;
            // Chỉ báo khi tin đã thật sự được lưu (không bị lọc spam / hết hạn phiên).
            $row = $wpdb->get_row($wpdb->prepare('SELECT id,attachment_id,reply_to,tg_id,created_at FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND role='user' AND content=%s ORDER BY id DESC LIMIT 1", $sid, $text), ARRAY_A);
            if (!$row || (int) $row['tg_id'] || strtotime($row['created_at'] . ' UTC') < $before - 120) return;
            if ($rid !== '' && get_transient('hpb_ai_tg_r_' . md5($sid . $rid))) return;   // gửi lại cùng 1 yêu cầu
            if ($rid !== '') set_transient('hpb_ai_tg_r_' . md5($sid . $rid), 1, HOUR_IN_SECONDS);
            $session = hpb_ai_tg_session($sid);
            $human = ($session['mode'] ?? '') === 'human';
            $first = !get_transient('hpb_ai_tg_s_' . $sid);
            set_transient('hpb_ai_tg_s_' . $sid, 1, 6 * HOUR_IN_SECONDS);
            $own = hpb_ai_tg_thread($sid) > 0;
            $ai = '';
            if (!$human) {   // kèm câu AI vừa trả lời, để biết có cần nhảy vào không
                $ai = (string) $wpdb->get_var($wpdb->prepare('SELECT content FROM ' . hpb_ai_table_messages() . " WHERE session_id=%d AND role='assistant' AND id>%d ORDER BY id DESC LIMIT 1", $sid, $row['id']));
                $ai = trim(wp_strip_all_tags($ai));
            }
            if ($first) $note = '🔔 KHÁCH MỚI ' . hpb_ai_tg_name($session) . " · phiên #$sid\n👤 " . hpb_ai_tg_who($session) . "\n\n🗨 ";
            else $note = $own ? '' : '💬 ' . hpb_ai_tg_name($session) . " · phiên #$sid\n\n🗨 ";
            $note .= mb_substr($text, 0, 2600)
                . ($ai !== '' ? "\n\n🤖 AI: " . mb_substr($ai, 0, 400) . (mb_strlen($ai) > 400 ? '…' : '') : '')
                . ($first ? "\n\n" . hpb_ai_tg_hint() : '');
            // Đang chat trực tiếp trong khung riêng thì chỉ hiện tin, không kèm hàng nút.
            $tg = hpb_ai_tg_send($note, $sid, $human, hpb_ai_tg_quote($row['reply_to']), $first || !$own || !$human);
            hpb_ai_tg_link($row['id'], $tg);
            if ((int) $row['attachment_id']) hpb_ai_tg_photo($sid, $row['attachment_id'], $own ? '' : '📎 Ảnh của ' . hpb_ai_tg_name($session) . " · phiên #$sid");
        });
    } elseif ($route === '/hpb/v1/session' && ($params['action'] ?? '') === 'handoff') {
        register_shutdown_function(function () use ($sid) {
            if (get_transient('hpb_ai_tg_h_' . $sid)) return;
            $session = hpb_ai_tg_session($sid);
            if (!$session || !in_array($session['mode'] ?? '', array('waiting', 'human'), true)) return;   // yêu cầu bị từ chối thì không báo
            set_transient('hpb_ai_tg_h_' . $sid, 1, HOUR_IN_SECONDS);
            hpb_ai_tg_send("🙋 Khách bấm GẶP CHUYÊN VIÊN · phiên #$sid\nKhách: " . hpb_ai_tg_who($session)
                . "\nCâu đầu: " . ($session['first_query'] ?? '') . "\n\n" . hpb_ai_tg_hint(), $sid);
        });
    } elseif ($route === '/hpb/v1/lead') {
        register_shutdown_function(function () use ($sid) {
            $session = hpb_ai_tg_session($sid);
            if (!$session || ($session['status'] ?? '') !== 'lead' || get_transient('hpb_ai_tg_l_' . $sid)) return;
            set_transient('hpb_ai_tg_l_' . $sid, 1, HOUR_IN_SECONDS);
            hpb_ai_tg_send("📞 Khách ĐỂ LẠI LIÊN HỆ · phiên #$sid\n" . hpb_ai_tg_who($session)
                . "\nCâu đầu: " . ($session['first_query'] ?? '') . "\n\n" . hpb_ai_tg_hint(), $sid);
            $thread = hpb_ai_tg_thread($sid, false);
            if ($thread) hpb_ai_tg_api('editForumTopic', array('chat_id' => hpb_ai_tg_cfg()['chat_id'], 'message_thread_id' => $thread, 'name' => hpb_ai_tg_topic_name($session)));
        });
    }
    return $result;
}, 10, 3);

/** Trả lời từ trang quản trị: chép sang khung của khách trên Telegram để 2 nơi giống nhau. */
add_action('hpb_ai_agent_replied', function ($sid, $message_id) {
    if (!hpb_ai_tg_ready()) return;
    register_shutdown_function(function () use ($sid, $message_id) {
        global $wpdb;
        $m = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . hpb_ai_table_messages() . ' WHERE id=%d AND session_id=%d', (int) $message_id, (int) $sid), ARRAY_A);
        if (!$m) return;
        $extra = array_merge(hpb_ai_tg_quote($m['reply_to']), array('disable_notification' => 'true'));
        $tg = (int) $m['attachment_id'] ? hpb_ai_tg_photo($sid, $m['attachment_id'], '💻 ' . $m['content'], $extra, false)
            : hpb_ai_tg_post('sendMessage', array_merge($extra, array('text' => '💻 ' . mb_substr($m['content'], 0, 3800))), $sid, false);
        hpb_ai_tg_link($message_id, $tg);
    });
}, 10, 2);
add_action('hpb_ai_agent_recalled', function ($sid, $tg_id) {
    if ($tg_id && hpb_ai_tg_ready()) hpb_ai_tg_api('deleteMessage', array('chat_id' => hpb_ai_tg_cfg()['chat_id'], 'message_id' => (int) $tg_id));
}, 10, 2);

// ── Telegram -> web (webhook) ────────────────────────────────────────────────
add_action('rest_api_init', function () {
    register_rest_route('hpb/v1', '/telegram', array(
        'methods'             => 'POST',
        'permission_callback' => 'hpb_ai_tg_webhook_permission',
        'callback'            => 'hpb_ai_tg_webhook',
    ));
});

/** Telegram gửi kèm mã bí mật đã đăng ký lúc setWebhook; sai hoặc chưa cấu hình thì từ chối. */
function hpb_ai_tg_webhook_permission($request) {
    $secret = hpb_ai_tg_cfg()['secret'];
    $given = (string) $request->get_header('x-telegram-bot-api-secret-token');
    if ($secret === '' || $given === '' || !hash_equals($secret, $given)) return new WP_Error('forbidden', 'Forbidden', array('status' => 403));
    return true;
}

function hpb_ai_tg_reply($chat, $text, $reply_id = 0, $thread = 0, $keyboard = null) {
    $body = array('chat_id' => $chat, 'text' => mb_substr($text, 0, 4000));
    if ($reply_id) $body['reply_parameters'] = wp_json_encode(array('message_id' => $reply_id, 'allow_sending_without_reply' => true));
    if ($thread) $body['message_thread_id'] = $thread;
    if ($keyboard) $body['reply_markup'] = wp_json_encode(array('inline_keyboard' => $keyboard));
    hpb_ai_tg_api('sendMessage', $body);
}

function hpb_ai_tg_react($chat, $message_id, $emoji = '👍') {
    $res = hpb_ai_tg_api('setMessageReaction', array('chat_id' => $chat, 'message_id' => $message_id, 'reaction' => wp_json_encode(array(array('type' => 'emoji', 'emoji' => $emoji)))));
    return !empty($res['ok']);
}

function hpb_ai_tg_webhook(WP_REST_Request $request) {
    global $wpdb;
    $ok = new WP_REST_Response(array('ok' => true), 200);
    $cfg = hpb_ai_tg_cfg();

    $update = $request->get_json_params();
    if (!is_array($update)) return $ok;
    $update_id = (int) ($update['update_id'] ?? 0);
    if ($update_id && get_transient('hpb_ai_tg_u_' . $update_id)) return $ok;                 // Telegram gửi lại
    if ($update_id) set_transient('hpb_ai_tg_u_' . $update_id, 1, DAY_IN_SECONDS);

    if (hpb_ai_tg_paused()) {   // nói rõ cho chủ site biết, không để tưởng đã gửi cho khách
        $chat = (string) ($update['message']['chat']['id'] ?? '');
        if ($chat !== '' && $chat === $cfg['chat_id']) hpb_ai_tg_reply($chat, 'Telegram đang tạm tắt nên tin này chưa gửi cho khách. Bật lại ở WordPress > Trợ lý AI > Telegram.');
        return $ok;
    }
    if (function_exists('hpb_ai_tt_tg_update') && hpb_ai_tt_tg_update($update, $cfg)) return $ok;
    if (!empty($update['callback_query']) && is_array($update['callback_query'])) return hpb_ai_tg_callback($update['callback_query'], $cfg, $ok);
    $edited = is_array($update['edited_message'] ?? null);
    $message = $edited ? $update['edited_message'] : ($update['message'] ?? null);
    if (!is_array($message)) return $ok;
    $from_chat = (string) ($message['chat']['id'] ?? '');
    $message_id = (int) ($message['message_id'] ?? 0);
    $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
    $thread = !empty($message['is_topic_message']) ? (int) ($message['message_thread_id'] ?? 0) : 0;

    // Chủ site bấm Start từ đường dẫn có mã dùng 1 lần (tạo trong trang quản trị, hết hạn sau 30 phút): tự ghi Chat ID.
    if (!$edited && $from_chat !== '' && preg_match('/^\/start(?:@\w+)?\s+([A-Za-z0-9]{20,40})\s*$/', $text, $x)) {
        $code = get_transient('hpb_ai_tg_link');
        if (is_string($code) && $code !== '' && hash_equals($code, $x[1]) && hpb_ai_tg_valid_chat($from_chat)) {
            delete_transient('hpb_ai_tg_link');
            delete_transient('hpb_ai_tg_topics');
            set_transient('hpb_ai_tg_linked', 1, 5 * MINUTE_IN_SECONDS);
            $s = hpb_ai_get_settings();
            $s['telegram_chat_id'] = $from_chat;
            update_option('hpb_ai_settings', $s, false);
            hpb_ai_audit('telegram_link');
            hpb_ai_tg_reply($from_chat, '✅ Đã nối với ' . wp_parse_url(home_url(), PHP_URL_HOST) . ".\nTừ giờ khách nhắn trên website là báo về đây, gõ trả lời ngay tại đây là khách nhận được.\n/khach: danh sách khách đang chat.", $message_id, $thread);
        } elseif ($from_chat !== $cfg['chat_id']) {
            hpb_ai_tg_reply($from_chat, 'Mã nối đã hết hạn. Vào WordPress > Trợ lý AI > Telegram, bấm "Lấy mã nối mới" rồi thử lại.', $message_id, $thread);
        }
        return $ok;
    }

    // /id: bot trả lại Chat ID của chính cuộc trò chuyện đó, để chủ site dán vào ô cài đặt. Không lộ thông tin nào khác.
    if (!$edited && $from_chat !== '' && preg_match('/^\/id(@\w+)?\s*$/i', $text)) {
        hpb_ai_tg_reply($from_chat, 'Chat ID: ' . $from_chat . "\nDán số này vào ô \"Chat ID\" trong Trợ lý AI > Telegram, mục Nhập Chat ID bằng tay.", $message_id, $thread);
        return $ok;
    }
    if ($cfg['chat_id'] === '' || $from_chat !== $cfg['chat_id']) return $ok;                 // chỉ nhận từ chat đã cấu hình
    $chat = $cfg['chat_id'];

    if ($edited) {   // sửa tin trên Telegram thì tin bên khách sửa theo
        $m = hpb_ai_tg_find($message_id);
        if ($m && $m['role'] === 'agent' && $m['state'] !== 'recalled' && $text !== '' && mb_strlen($text) <= 5000) {
            $wpdb->update(hpb_ai_table_messages(), array('content' => sanitize_textarea_field($text), 'state' => 'edited'), array('id' => $m['id']));
            hpb_ai_tg_react($chat, $message_id, '✍');
        }
        return $ok;
    }
    $file = '';
    if (!empty($message['photo']) && is_array($message['photo'])) $file = (string) (end($message['photo'])['file_id'] ?? '');
    elseif (!empty($message['document']) && in_array($message['document']['mime_type'] ?? '', array('image/jpeg', 'image/png', 'image/webp'), true)) $file = (string) $message['document']['file_id'];
    if ($file === '' && function_exists('hpb_ai_tt_tg_sticker')) $file = hpb_ai_tt_tg_sticker($message);
    if ($file === '' && $text === '') {
        if (array_intersect(array('document', 'voice', 'video', 'audio', 'sticker', 'animation', 'video_note', 'location', 'contact'), array_keys($message))) hpb_ai_tg_reply($chat, '⚠️ Chưa gửi cho khách: ô chat web chỉ nhận chữ và ảnh.', $message_id, $thread);
        return $ok;
    }

    if (preg_match('/^\/(khach|start)\b/iu', $text)) { hpb_ai_tg_list_visitors($chat, $thread); return $ok; }

    // Khách nào: (1) khung riêng của khách, (2) tin đang trích dẫn, (3) "#123 nội dung" hoặc "/ai 123".
    $sid = 0;
    $cmd = '';
    $quoted = array();
    if (preg_match('/^\/(ai|dong|xem|thuhoi)(?:@\w+)?(?:\s+#?(\d+))?\s*$/iu', $text, $x)) { $cmd = strtolower($x[1]); $sid = (int) ($x[2] ?? 0); }
    elseif (!$thread && preg_match('/^#(\d+)\s+(.+)$/su', $text, $x)) { $sid = (int) $x[1]; $text = trim($x[2]); }
    if ($thread) $sid = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . hpb_ai_table_sessions() . ' WHERE tg_thread=%d ORDER BY id DESC LIMIT 1', $thread));
    $source = $message['reply_to_message'] ?? array();
    if (!empty($source['message_id']) && empty($source['forum_topic_created'])) {
        $quoted = hpb_ai_tg_find((int) $source['message_id'], $sid);
        if (!$sid && $quoted) $sid = (int) $quoted['session_id'];
        if (!$sid && preg_match('/phiên #(\d+)/u', (string) ($source['text'] ?? $source['caption'] ?? ''), $x)) $sid = (int) $x[1];
    }

    if (!$sid && !$thread) {   // gõ ngoài khung riêng: đúng 1 khách thì gửi, nhiều khách thì hỏi lại, không đoán
        $recent = get_option('hpb_ai_tg_recent', array());
        $recent = is_array($recent) ? array_filter($recent, function ($t) { return time() - (int) $t < 6 * HOUR_IN_SECONDS; }) : array();
        arsort($recent);
        if (count($recent) === 1) $sid = (int) key($recent);
        elseif (count($recent) > 1 && $cmd === '' && $file === '') {
            set_transient('hpb_ai_tg_q_' . $message_id, $text, HOUR_IN_SECONDS);
            $rows = array();
            foreach (array_slice(array_keys($recent), 0, 8) as $id) { $s = hpb_ai_tg_session($id); if ($s) $rows[] = array(array('text' => hpb_ai_tg_topic_name($s), 'callback_data' => "gui:$id:$message_id")); }
            hpb_ai_tg_reply($chat, 'Đang có ' . count($recent) . ' khách. Gửi tin này cho ai?', $message_id, 0, $rows);
            return $ok;
        }
    }
    if (!$sid) {
        hpb_ai_tg_reply($chat, "⚠️ Chưa gửi: chưa biết khách nào.\nMở khung của khách rồi gõ, hoặc trả lời (reply) tin của khách.\n/khach: danh sách khách đang chat.", $message_id, $thread);
        return $ok;
    }
    $session = hpb_ai_tg_session($sid);
    if (!$session) { hpb_ai_tg_reply($chat, "⚠️ Không thấy phiên #$sid (có thể khách đã xoá hoặc hết hạn).", $message_id, $thread); return $ok; }

    if ($cmd === 'ai' || $cmd === 'dong') { hpb_ai_tg_set_mode($sid, $cmd); hpb_ai_tg_reply($chat, $cmd === 'ai' ? '✓ AI tiếp tục trả lời ' . hpb_ai_tg_name($session) . '.' : '✓ Đã kết thúc chat với ' . hpb_ai_tg_name($session) . '.', $message_id, $thread); return $ok; }
    if ($cmd === 'xem') { hpb_ai_tg_reply($chat, hpb_ai_tg_history($sid), 0, $thread); return $ok; }
    if ($cmd === 'thuhoi') {
        if (!$quoted || $quoted['role'] !== 'agent') { hpb_ai_tg_reply($chat, 'Trả lời (reply) đúng tin bạn đã gửi rồi gõ /thuhoi.', $message_id, $thread); return $ok; }
        hpb_ai_recall($sid, (int) $quoted['id']);
        hpb_ai_tg_api('deleteMessage', array('chat_id' => $chat, 'message_id' => $message_id));
        return $ok;
    }
    if (($session['mode'] ?? '') === 'closed') {
        hpb_ai_tg_reply($chat, '⚠️ Chưa gửi: cuộc chat này đã kết thúc. Bấm "Mở lại" rồi nhắn tiếp.', $message_id, $thread, array(array(array('text' => '🔓 Mở lại', 'callback_data' => "mo:$sid"))));
        return $ok;
    }
    if (mb_strlen($text) > 5000) { hpb_ai_tg_reply($chat, '⚠️ Chưa gửi: tin quá dài (tối đa 5.000 ký tự).', $message_id, $thread); return $ok; }

    $extra = array('tg_id' => $message_id, 'reply_to' => (int) ($quoted['id'] ?? 0));
    if ($file !== '') {
        $aid = hpb_ai_agent_image($sid, hpb_ai_tg_download($file));
        if (!$aid) { hpb_ai_tg_reply($chat, '⚠️ Chưa gửi được ảnh này cho khách. Thử gửi lại dạng ảnh JPG hoặc PNG.', $message_id, $thread); return $ok; }
        $extra['attachment_id'] = $aid;
        if ($text === '') $text = 'Đã gửi 1 ảnh';
    }
    $sent = hpb_ai_tg_to_visitor($sid, $text, $extra);
    if (!$sent) { hpb_ai_tg_reply($chat, '⚠️ Chưa gửi được, thử lại giúp em.', $message_id, $thread); return $ok; }
    $liked = hpb_ai_tg_react($chat, $message_id);
    if (!$thread || !$liked) hpb_ai_tg_reply($chat, '✓ Đã gửi cho ' . hpb_ai_tg_name($session), $message_id, $thread);
    return $ok;
}

/** Tải ảnh nhân viên gửi trên Telegram về (tối đa 10 MB). */
function hpb_ai_tg_download($file_id) {
    $info = hpb_ai_tg_api('getFile', array('file_id' => $file_id));
    $path = (string) ($info['result']['file_path'] ?? '');
    if ($path === '' || (int) ($info['result']['file_size'] ?? 0) > 10 * MB_IN_BYTES) return '';
    $res = wp_remote_get('https://api.telegram.org/file/bot' . hpb_ai_tg_cfg()['token'] . '/' . $path, array('timeout' => 20, 'limit_response_size' => 10 * MB_IN_BYTES));
    return is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200 ? '' : wp_remote_retrieve_body($res);
}

function hpb_ai_tg_set_mode($sid, $to) {
    global $wpdb;
    if ($to === 'ai') { $data = array('mode' => 'ai', 'status' => 'new'); $note = 'Đã chuyển về trợ lý AI.'; }
    elseif ($to === 'mo') { $data = array('mode' => 'human', 'status' => 'new', 'closed_at' => null); $note = hpb_ai_agent_label() . ' đã mở lại cuộc trò chuyện.'; }
    else {
        $data = array('mode' => 'closed', 'status' => 'resolved', 'closed_at' => hpb_ai_now()); $note = 'Cuộc trò chuyện đã được kết thúc. Cảm ơn bạn!';
        $recent = get_option('hpb_ai_tg_recent', array());
        if (is_array($recent)) { unset($recent[$sid]); update_option('hpb_ai_tg_recent', $recent, false); }
    }
    $wpdb->update(hpb_ai_table_sessions(), $data + array('updated_at' => hpb_ai_now()), array('id' => (int) $sid));
    hpb_ai_message($sid, 'system', $note);
}

/** Bấm nút dưới tin báo. */
function hpb_ai_tg_callback($query, $cfg, $ok) {
    $answer = function ($text) use ($query) { hpb_ai_tg_api('answerCallbackQuery', array('callback_query_id' => (string) ($query['id'] ?? ''), 'text' => mb_substr($text, 0, 190))); };
    $message = $query['message'] ?? array();
    if ($cfg['chat_id'] === '' || (string) ($message['chat']['id'] ?? '') !== $cfg['chat_id']) return $ok;
    if (!preg_match('/^(t|ai|dong|chon|xem|mo|gui):(\d+)(?::(\w+))?$/', (string) ($query['data'] ?? ''), $x)) { $answer(''); return $ok; }
    $chat = $cfg['chat_id'];
    $sid = (int) $x[2];
    $message_id = (int) ($message['message_id'] ?? 0);
    $thread = !empty($message['is_topic_message']) ? (int) ($message['message_thread_id'] ?? 0) : 0;
    $session = hpb_ai_tg_session($sid);
    if (!$session) { $answer("Không thấy phiên #$sid"); return $ok; }
    $name = hpb_ai_tg_name($session);
    $closed = ($session['mode'] ?? '') === 'closed';
    if ($x[1] === 't') {
        $text = hpb_ai_tg_templates()[$x[3] ?? ''][1] ?? '';
        if ($text === '') { $answer(''); return $ok; }
        if ($closed) { $answer('Cuộc chat này đã kết thúc.'); return $ok; }
        $id = hpb_ai_tg_to_visitor($sid, $text);
        $answer('✓ Đã gửi cho ' . $name);
        hpb_ai_tg_link($id, hpb_ai_tg_post('sendMessage', array('text' => '✍️ ' . $text, 'disable_notification' => 'true'), $sid));
    } elseif ($x[1] === 'gui') {
        $text = (string) get_transient('hpb_ai_tg_q_' . ($x[3] ?? ''));
        if ($text === '') { $answer('Tin này đã gửi hoặc quá 1 giờ, anh/chị gõ lại giúp em.'); return $ok; }
        if ($closed) { $answer('Cuộc chat này đã kết thúc.'); return $ok; }
        delete_transient('hpb_ai_tg_q_' . $x[3]);
        hpb_ai_tg_to_visitor($sid, $text, array('tg_id' => (int) $x[3]));
        $answer('✓ Đã gửi cho ' . $name);
        if ($message_id) hpb_ai_tg_api('editMessageText', array('chat_id' => $chat, 'message_id' => $message_id, 'text' => '✓ Đã gửi cho ' . $name));
    } elseif ($x[1] === 'chon') {
        $answer('Mở ' . $name);
        hpb_ai_tg_send('✍️ ' . $name . " · phiên #$sid\n\n" . hpb_ai_tg_history($sid, 6) . "\n\n" . hpb_ai_tg_hint(), $sid, ($session['mode'] ?? '') === 'human');
    } elseif ($x[1] === 'xem') {
        $answer('');
        hpb_ai_tg_reply($chat, "📜 $name · phiên #$sid\n\n" . hpb_ai_tg_history($sid), 0, $thread);
    } else {
        hpb_ai_tg_set_mode($sid, $x[1]);
        $answer($x[1] === 'ai' ? "✓ AI tiếp tục trả lời $name" : ($x[1] === 'mo' ? "✓ Đã mở lại chat với $name" : "✓ Đã kết thúc chat với $name"));
        if ($message_id) hpb_ai_tg_api('editMessageReplyMarkup', array('chat_id' => $chat, 'message_id' => $message_id, 'reply_markup' => wp_json_encode($x[1] === 'dong' ? array('inline_keyboard' => array(array(array('text' => '🔓 Đã kết thúc, bấm để mở lại', 'callback_data' => "mo:$sid")))) : hpb_ai_tg_keyboard($sid, $x[1] === 'mo'))));
    }
    return $ok;
}

/** /khach: danh sách khách đang chat trong 24 giờ, bấm tên để mở khung của khách. */
function hpb_ai_tg_list_visitors($chat, $thread = 0) {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . hpb_ai_table_sessions() . " WHERE mode<>'closed' AND message_count>0 AND updated_at>=%s ORDER BY updated_at DESC LIMIT 10", gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)), ARRAY_A);
    if (!$rows) { hpb_ai_tg_reply($chat, 'Chưa có khách nào nhắn trong 24 giờ qua.', 0, $thread); return; }
    $keyboard = array();
    foreach ($rows as $s) $keyboard[] = array(array('text' => (($s['mode'] ?? '') === 'waiting' ? '🔴 ' : '') . hpb_ai_tg_topic_name($s), 'callback_data' => 'chon:' . (int) $s['id']));
    hpb_ai_tg_reply($chat, '👥 Khách trong 24 giờ qua. Bấm tên để mở khung chat của khách:', 0, $thread, $keyboard);
}

// ── Quản trị: kết nối, gửi tin thử ───────────────────────────────────────────
/** Bot token có dạng 123456789:AA... ; Chat ID là số (nhóm có dấu trừ ở đầu) hoặc @tên_kênh. */
function hpb_ai_tg_valid_token($token) {
    return is_string($token) && (bool) preg_match('/^[0-9]{5,15}:[A-Za-z0-9_-]{30,60}$/D', $token);
}
function hpb_ai_tg_valid_chat($chat) {
    return is_string($chat) && (bool) preg_match('/^(-?[0-9]{4,20}|@[A-Za-z0-9_]{4,40})$/D', $chat);
}

/** Đường dẫn mở bot kèm mã dùng 1 lần: chủ site bấm Start là plugin tự biết Chat ID. */
function hpb_ai_tg_new_link() {
    $bot = (string) get_option('hpb_ai_tg_bot', '');
    if ($bot === '') return array();
    $code = wp_generate_password(28, false, false);
    delete_transient('hpb_ai_tg_linked');
    set_transient('hpb_ai_tg_link', $code, 30 * MINUTE_IN_SECONDS);
    return array('link' => 'https://t.me/' . $bot . '?start=' . $code, 'command' => '/start ' . $code);
}

/** Trạng thái hiển thị ở trang cài đặt. Không bao giờ trả token đầy đủ hay mã bí mật webhook. */
function hpb_ai_tg_status() {
    $cfg = hpb_ai_tg_cfg();
    return array(
        'token_configured' => $cfg['token'] !== '',
        'token_masked'     => hpb_ai_mask_secret($cfg['token']),
        'chat_id'          => $cfg['chat_id'],
        'webhook_url'      => hpb_ai_tg_webhook_url(),
        'bot'              => (string) get_option('hpb_ai_tg_bot', ''),
        'connected'        => (bool) get_option('hpb_ai_tg_connected', 0),
        'paused'           => hpb_ai_tg_paused(),
    );
}

function hpb_ai_tg_admin(WP_REST_Request $request) {
    if ($request->get_method() === 'GET') return hpb_ai_response(hpb_ai_tg_status());
    $input = $request->get_json_params();
    if (!is_array($input)) $input = array();
    $action = isset($input['action']) && is_string($input['action']) ? $input['action'] : '';
    $s = hpb_ai_get_settings();

    // Cho phép bấm nút ngay sau khi gõ token / chat ID mà chưa bấm "Lưu tất cả cài đặt".
    $changed = false;
    if (isset($input['telegram_token']) && is_string($input['telegram_token']) && trim($input['telegram_token']) !== '') {
        $token = trim(sanitize_text_field($input['telegram_token']));
        if (!hpb_ai_tg_valid_token($token)) return hpb_ai_error('telegram_token', 'Bot token không đúng dạng. Lấy token từ @BotFather (dạng 123456789:AA...).');
        if ($token !== $s['telegram_token']) { $s['telegram_token'] = $token; $changed = true; delete_option('hpb_ai_tg_connected'); delete_option('hpb_ai_tg_bot'); }
    }
    if (isset($input['telegram_chat_id']) && is_string($input['telegram_chat_id']) && trim($input['telegram_chat_id']) !== '') {
        $chat = trim(sanitize_text_field($input['telegram_chat_id']));
        if (!hpb_ai_tg_valid_chat($chat)) return hpb_ai_error('telegram_chat', 'Chat ID không hợp lệ. Nhắn /id cho bot sau khi kết nối để lấy đúng số.');
        if ($chat !== $s['telegram_chat_id']) { $s['telegram_chat_id'] = $chat; $changed = true; delete_transient('hpb_ai_tg_topics'); }
    }
    if ($changed) { update_option('hpb_ai_settings', $s, false); hpb_ai_audit('save_settings'); }

    if ($action === 'connect') {
        if ($s['telegram_token'] === '') return hpb_ai_error('telegram_token', 'Nhập bot token trước khi kết nối.');
        $url = hpb_ai_tg_webhook_url();
        if (wp_parse_url($url, PHP_URL_SCHEME) !== 'https') return hpb_ai_error('telegram_https', 'Telegram chỉ gửi webhook tới địa chỉ HTTPS. Website cần có chứng chỉ SSL.');
        if ($s['telegram_secret'] === '') {
            $s['telegram_secret'] = wp_generate_password(48, false, false);   // chỉ chữ và số, hợp lệ với secret_token của Telegram
            update_option('hpb_ai_settings', $s, false);
        }
        $me = hpb_ai_tg_api('getMe', array());
        if (!is_array($me) || empty($me['ok'])) return hpb_ai_error('telegram_auth', 'Telegram không nhận token này. Kiểm tra lại token từ @BotFather.' . (is_array($me) && !empty($me['description']) ? ' (' . sanitize_text_field((string) $me['description']) . ')' : ''));
        $set = hpb_ai_tg_api('setWebhook', array('url' => $url, 'secret_token' => $s['telegram_secret'], 'allowed_updates' => wp_json_encode(array('message', 'edited_message', 'callback_query', 'message_reaction')), 'drop_pending_updates' => 'true'));
        if (!is_array($set) || empty($set['ok'])) return hpb_ai_error('telegram_webhook', 'Chưa đăng ký được webhook.' . (is_array($set) && !empty($set['description']) ? ' (' . sanitize_text_field((string) $set['description']) . ')' : ' Máy chủ không kết nối được tới Telegram.'), 502);
        update_option('hpb_ai_tg_connected', time(), false);
        delete_option('hpb_ai_tg_paused');
        delete_transient('hpb_ai_tg_topics');
        hpb_ai_audit('telegram_connect');
        $bot = sanitize_text_field((string) ($me['result']['username'] ?? ''));
        update_option('hpb_ai_tg_bot', preg_replace('/\W/', '', $bot), false);
        $message = 'Đã kết nối bot' . ($bot !== '' ? ' @' . $bot : '') . '.';
        $message .= $s['telegram_chat_id'] === '' ? ' Còn 1 bước: mở bot trên Telegram và bấm Start.' : ' Bấm "Gửi tin thử" để kiểm tra.';
        return hpb_ai_response(array_merge(hpb_ai_tg_status(), $s['telegram_chat_id'] === '' ? hpb_ai_tg_new_link() : array(), array('message' => $message)));
    }
    if ($action === 'link') {
        if (!get_option('hpb_ai_tg_connected', 0)) return hpb_ai_error('telegram_setup', 'Dán mã bot và bấm "Kết nối" trước.');
        if (get_option('hpb_ai_tg_bot', '') === '') {   // website nối từ bản cũ chưa lưu tên bot
            $me = hpb_ai_tg_api('getMe', array());
            update_option('hpb_ai_tg_bot', preg_replace('/\W/', '', (string) ($me['result']['username'] ?? '')), false);
        }
        $link = hpb_ai_tg_new_link();
        if (!$link) return hpb_ai_error('telegram_auth', 'Chưa đọc được tên bot. Bấm "Kết nối" lại rồi thử tiếp.', 502);
        return hpb_ai_response(array_merge(hpb_ai_tg_status(), $link, array('message' => 'Đã tạo mã nối mới, dùng được trong 30 phút.')));
    }
    if ($action === 'pause' || $action === 'resume') {
        if ($action === 'pause') update_option('hpb_ai_tg_paused', 1, false); else delete_option('hpb_ai_tg_paused');
        hpb_ai_audit('telegram_' . $action);
        return hpb_ai_response(array_merge(hpb_ai_tg_status(), array('message' => $action === 'pause' ? 'Đã tạm tắt Telegram. Tin khách vẫn vào Hộp thư, mã bot vẫn được giữ.' : 'Đã bật lại Telegram.')));
    }
    if ($action === 'check') {   // trang quản trị hỏi: đã bấm Start chưa, website có chặn tin từ Telegram không
        $out = array('waiting' => get_transient('hpb_ai_tg_link') !== false, 'linked' => (bool) get_transient('hpb_ai_tg_linked'), 'problem' => '');
        if (!empty($input['deep'])) {
            $info = hpb_ai_tg_api('getWebhookInfo', array());
            if ((int) ($info['result']['last_error_date'] ?? 0) > time() - 10 * MINUTE_IN_SECONDS) $out['problem'] = sanitize_text_field((string) ($info['result']['last_error_message'] ?? ''));
        }
        return hpb_ai_response(array_merge(hpb_ai_tg_status(), $out));
    }
    if ($action === 'test') {
        if ($s['telegram_token'] === '' || $s['telegram_chat_id'] === '') return hpb_ai_error('telegram_setup', 'Cần đủ bot token và Chat ID để gửi tin thử.');
        $sent = hpb_ai_tg_api('sendMessage', array('chat_id' => $s['telegram_chat_id'], 'text' => '✅ ' . hpb_ai_fill('Tin thử từ ô chat của {thuong_hieu}') . ' (' . wp_parse_url(home_url(), PHP_URL_HOST) . "). Khi khách nhắn, tin sẽ báo về đây và anh/chị trả lời ngay tại Telegram.\nMỗi khách có 1 khung chat riêng. Lệnh: /khach (danh sách khách) · /xem (đọc lại) · /thuhoi (thu hồi tin)"));
        if (!is_array($sent) || empty($sent['ok'])) return hpb_ai_error('telegram_send', 'Chưa gửi được tin thử.' . (is_array($sent) && !empty($sent['description']) ? ' (' . sanitize_text_field((string) $sent['description']) . ')' : ' Máy chủ không kết nối được tới Telegram.') . ' Hãy chắc chắn đã bấm Start với bot và Chat ID đúng.', 502);
        return hpb_ai_response(array_merge(hpb_ai_tg_status(), array('message' => 'Đã gửi tin thử. Kiểm tra Telegram.')));
    }
    if ($action === 'disconnect') {
        if ($s['telegram_token'] !== '') hpb_ai_tg_api('deleteWebhook', array());
        delete_option('hpb_ai_tg_connected');
        delete_option('hpb_ai_tg_bot');
        delete_option('hpb_ai_tg_paused');
        delete_transient('hpb_ai_tg_link');
        delete_transient('hpb_ai_tg_topics');
        $s['telegram_token'] = '';
        $s['telegram_chat_id'] = '';
        update_option('hpb_ai_settings', $s, false);
        hpb_ai_audit('telegram_disconnect');
        return hpb_ai_response(array_merge(hpb_ai_tg_status(), array('message' => 'Đã gỡ Telegram khỏi website. Muốn dùng lại thì dán mã bot như lần đầu.')));
    }
    return hpb_ai_error('action', 'Thao tác không hợp lệ.');
}

add_action('rest_api_init', function () {
    register_rest_route('hpb/v1', '/admin/telegram', array(
        'methods'             => 'GET,POST',
        'permission_callback' => 'hpb_ai_manager_permission',   // quyền manage_options + nonce REST (includes/admin.php)
        'callback'            => 'hpb_ai_tg_admin',
    ));
});
