<?php
/**
 * Kịch bản dự phòng: khi nhà cung cấp AI lỗi, hết gói hoặc hết hạn mức, ô chat vẫn trả lời khách
 * bằng các luật "từ khoá -> câu trả lời" soạn sẵn (không gọi AI). Câu không khớp luật nào thì tự
 * chuyển phiên cho nhân viên và báo Telegram. Cảnh báo "AI đang lỗi" gửi tối đa 1 lần mỗi 6 giờ.
 */
if (!defined('ABSPATH')) exit;

function hpb_ai_fallback_enabled() {
    return !empty(hpb_ai_get_settings()['fallback_enabled']);
}

/** Bỏ dấu, viết thường, chỉ giữ chữ và số; có khoảng trắng 2 đầu để so khớp nguyên từ. */
function hpb_ai_fallback_normalize($text) {
    $text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
    $text = remove_accents($text);
    return ' ' . trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text)) . ' ';
}

/** Chuẩn hoá nhưng giữ dấu tiếng Việt: chữ thường, bỏ ký tự không phải chữ/số. */
function hpb_ai_fallback_keep_accents($text) {
    $text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
    if (class_exists('Normalizer')) { $n = Normalizer::normalize($text, Normalizer::FORM_C); if (is_string($n)) $text = $n; }
    return ' ' . trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text)) . ' ';
}

/** Làm sạch danh sách luật (dùng khi lưu cài đặt và khi đọc ra). Tối đa 40 luật. */
function hpb_ai_fallback_sanitize_rules($rules) {
    $out = array();
    if (!is_array($rules)) return $out;
    foreach ($rules as $rule) {
        if (!is_array($rule)) continue;
        $keywords = isset($rule['keywords']) && is_string($rule['keywords']) ? $rule['keywords'] : '';
        $reply = isset($rule['reply']) && is_string($rule['reply']) ? $rule['reply'] : '';
        $keywords = mb_substr(sanitize_text_field($keywords), 0, 500);
        $reply = mb_substr(sanitize_textarea_field($reply), 0, 2000);
        if (trim($keywords) === '' || trim($reply) === '') continue;
        $out[] = array('keywords' => $keywords, 'reply' => $reply, 'handoff' => empty($rule['handoff']) ? 0 : 1);
        if (count($out) >= 40) break;
    }
    return $out;
}

/** Luật đang dùng: bản đã lưu trong cài đặt; chưa lưu lần nào thì lấy mẫu ngành "Dịch vụ khác". */
function hpb_ai_fallback_rules() {
    $saved = hpb_ai_get_settings()['fallback_rules'];
    if (is_array($saved)) return hpb_ai_fallback_sanitize_rules($saved);
    $template = hpb_ai_industry_template('khac');
    return $template ? $template['fallback_rules'] : array();
}

/** Câu trả lời khi không khớp luật nào (lúc này phiên được chuyển cho nhân viên). */
function hpb_ai_fallback_default_reply() {
    $custom = trim((string) hpb_ai_get_settings()['fallback_default_reply']);
    if ($custom !== '') return $custom;
    return "Dạ, em đã chuyển câu hỏi của anh/chị cho nhân viên của {thuong_hieu}, anh/chị sẽ được trả lời ngay tại khung chat này. Anh/chị cứ nhắn thêm chi tiết ở đây ạ.\n\n{lien_he}";
}

function hpb_ai_fallback_last_user_text($messages) {
    if (!is_array($messages)) return '';
    for ($i = count($messages) - 1; $i >= 0; $i--) {
        if (($messages[$i]['role'] ?? '') === 'user') return (string) ($messages[$i]['content'] ?? '');
    }
    return '';
}

/**
 * Tìm câu trả lời soạn sẵn cho câu khách vừa hỏi. Không ghi dữ liệu, không gửi thông báo.
 * Trả về array('text' => câu trả lời, 'matched' => có khớp luật không, 'handoff' => có chuyển nhân viên không).
 */
function hpb_ai_fallback_reply($messages) {
    $question = hpb_ai_fallback_last_user_text($messages);
    $plain = hpb_ai_fallback_normalize($question);
    $accented = ($question !== remove_accents($question));
    $marked = hpb_ai_fallback_keep_accents($question);

    // Tiếng Anh: câu không có dấu tiếng Việt, có từ tiếng Anh thông dụng và không có từ tiếng Việt không dấu.
    if ($question === remove_accents($question)
        && preg_match('/\b(the|what|how|price|cost|you|your|please|hello|need|want|service|services|open|address|book|booking)\b/i', $question)
        && !preg_match('/\b(gia|bao nhieu|lam|khong|dich vu|tu van|toi|minh|anh|chi|em|dat lich|dia chi)\b/i', $question)) {
        $s = hpb_ai_get_settings();
        $brand = trim((string) $s['brand_name']);
        $contact = array();
        if (trim((string) $s['phone']) !== '') $contact[] = 'call ' . trim((string) $s['phone']);
        if (trim((string) $s['email']) !== '') $contact[] = 'email ' . trim((string) $s['email']);
        $text = 'Thanks for your message' . ($brand !== '' ? ' to ' . $brand : '') . '. Our team has received your question and will reply here in this chat.';
        $text .= "\n\n" . ($contact ? 'You can also ' . implode(' or ', $contact) . ', or tap "Contact details" below and we will get back to you.' : 'You can also tap "Contact details" below and we will get back to you.');
        return array('text' => $text, 'matched' => false, 'handoff' => true);
    }

    foreach (hpb_ai_fallback_rules() as $rule) {
        foreach (explode(',', (string) $rule['keywords']) as $keyword) {
            // Khách gõ có dấu thì so khớp có dấu, để "gia đình" không khớp nhầm từ khoá "giá".
            $needle = $accented ? trim(hpb_ai_fallback_keep_accents($keyword)) : trim(hpb_ai_fallback_normalize($keyword));
            if ($needle === '') continue;
            if (strpos($accented ? $marked : $plain, ' ' . $needle . ' ') !== false) {
                return array('text' => hpb_ai_fill($rule['reply']), 'matched' => true, 'handoff' => !empty($rule['handoff']));
            }
        }
    }

    if (preg_match('/ (chao|hello|hi|alo|xin chao) /', $plain) && strlen(trim($plain)) < 30) {
        return array('text' => hpb_ai_fill('Dạ, {thuong_hieu} xin chào anh/chị. Anh/chị cần em hỗ trợ thông tin gì ạ?'), 'matched' => true, 'handoff' => false);
    }

    // Không rõ khách hỏi gì: bước cuối cùng là chuyển cho nhân viên.
    return array('text' => hpb_ai_fill(hpb_ai_fallback_default_reply()), 'matched' => false, 'handoff' => true);
}

/** Tự chuyển phiên sang chờ nhân viên (giống khách bấm "Gặp chuyên viên") và báo Telegram tối đa 1 lần mỗi giờ cho mỗi phiên. */
function hpb_ai_fallback_handoff($sid, $question, $error) {
    global $wpdb;
    $sid = (int) $sid;
    if ($sid) {
        $mode = (string) $wpdb->get_var($wpdb->prepare('SELECT mode FROM ' . hpb_ai_table_sessions() . ' WHERE id=%d', $sid));
        if (!in_array($mode, array('waiting', 'human'), true)) {
            $wpdb->update(hpb_ai_table_sessions(), array('mode' => 'waiting', 'status' => 'new'), array('id' => $sid));
            hpb_ai_audit('handoff', $sid);
        }
    }
    if (!$sid || !get_transient('hpb_ai_fb_handoff_' . $sid)) {
        if ($sid) set_transient('hpb_ai_fb_handoff_' . $sid, 1, HOUR_IN_SECONDS);
        hpb_ai_tg_send("🙋 AI đang gián đoạn ($error), ô chat ĐÃ TỰ CHUYỂN NHÂN VIÊN" . ($sid ? " — phiên #$sid" : '') . "\n🗨 " . mb_substr((string) $question, 0, 800) . "\n\n" . hpb_ai_tg_hint(), $sid);
    }
}

/**
 * Gọi khi mọi nhà cung cấp AI đều lỗi (hoặc hết hạn mức, hết ngân sách). Trả về kết quả hợp lệ thay cho lỗi.
 *
 * @param array         $result   Kết quả lỗi từ nhà cung cấp.
 * @param array         $messages Lịch sử gửi cho AI.
 * @param callable|null $emit     Hàm đẩy chữ về trình duyệt khi đang truyền trực tiếp.
 * @param int           $sid      Mã phiên chat (0 nếu không có).
 */
function hpb_ai_fallback_result($result, $messages, $emit = null, $sid = 0) {
    if (!is_array($result) || empty($result['error']) || $result['error'] === 'cancelled' || trim((string) ($result['text'] ?? '')) !== '') return $result;
    if (!hpb_ai_fallback_enabled()) return $result;
    $error = (string) $result['error'];
    $reply = hpb_ai_fallback_reply($messages);
    if ($reply['handoff']) hpb_ai_fallback_handoff($sid, hpb_ai_fallback_last_user_text($messages), $error);
    if ($emit) $emit($reply['text']);
    if (!get_transient('hpb_ai_fb_alerted')) {
        set_transient('hpb_ai_fb_alerted', 1, 6 * HOUR_IN_SECONDS);
        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        hpb_ai_tg_send("⚠️ AI của ô chat $host đang lỗi (mã: $error; " . ($result['provider'] ?? '') . ' ' . ($result['model'] ?? '') . ").\nÔ chat đang tự trả lời khách bằng kịch bản dự phòng, câu nào không rõ sẽ tự chuyển nhân viên.\nKiểm tra khoá API / gói AI trong Quản trị > Trợ lý AI > Cài đặt.");
        error_log('[hpb-ai-chatbot] AI gian doan (' . $error . '), dang tra loi bang kich ban du phong.');
    }
    $result['text'] = $reply['text'];
    $result['error'] = '';
    $result['status'] = 200;
    $result['provider'] = 'tu-dong';
    $result['model'] = mb_substr('kich-ban:' . $error, 0, 100);
    $result['input_tokens'] = 0;
    $result['output_tokens'] = 0;
    return $result;
}
