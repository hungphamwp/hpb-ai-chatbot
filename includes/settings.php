<?php
if (!defined('ABSPATH')) exit;
function hpb_ai_get_settings() {
    $brand=trim((string)get_bloginfo('name'));
    $defaults=array(
        'enabled'=>1,'provider'=>defined('HPB_AI_PROVIDER')?HPB_AI_PROVIDER:'gemini','api_key'=>defined('HPB_AI_API_KEY')?HPB_AI_API_KEY:'',
        'model'=>defined('HPB_AI_MODEL')?HPB_AI_MODEL:'gemini-2.5-flash','base_url'=>defined('HPB_AI_BASE_URL')?HPB_AI_BASE_URL:'',
        'fallback_provider'=>'','fallback_model'=>'','fallback_key'=>'','fallback_base_url'=>'',
        'brand_name'=>$brand,'bot_name'=>trim(sprintf(__('Trợ lý AI %s','hpb-ai-chatbot'),$brand)),'brand_color'=>'#62519e','avatar_url'=>'',
        'greeting'=>__('Xin chào! Tôi có thể giúp bạn tìm hiểu dịch vụ, giải đáp câu hỏi hoặc kết nối với đội ngũ tư vấn.','hpb-ai-chatbot'),
        'phone'=>'','zalo'=>'','email'=>'','address'=>'','privacy_url'=>get_privacy_policy_url(),'language'=>'auto',
        'custom_prompt'=>'','business_hours'=>'09:00-18:00','business_days'=>'1,2,3,4,5,6','response_minutes'=>60,
        'zalo_webhook_url'=>'','webhook_secret'=>'','zalo_oa_token'=>'','zalo_user_id'=>'',
        'retention_days'=>90,'session_days'=>30,'hourly_limit'=>35,'daily_site_limit'=>500,'monthly_site_limit'=>10000,
        'input_price'=>0,'output_price'=>0,'monthly_budget'=>0,'trusted_proxies'=>'','max_tokens'=>1000,
        'kb_post_types'=>array('page','post'),'kb_exclude_ids'=>'','kb_manual'=>'','kb_top_k'=>5,'guard_enabled'=>1,'guard_strikes'=>3,'guard_block_words'=>'',
        'delete_on_uninstall'=>0,'prompts'=>array(),
        // 3.2.0: giao diện, mẫu theo ngành, kịch bản dự phòng, Telegram.
        'skin'=>'messenger','agent_name'=>'','presence_text'=>'','industry'=>'','quick_prompts'=>array(),
        // 3.4.0: vị trí nút chat, tính bằng px.
        'pos_side'=>'right','pos_x'=>24,'pos_y'=>24,'pos_side_m'=>'right','pos_x_m'=>16,'pos_y_m'=>16,'launcher_style'=>'full',
        'fallback_enabled'=>1,'fallback_rules'=>null,'fallback_default_reply'=>'',
        'telegram_token'=>'','telegram_chat_id'=>'','telegram_secret'=>'',
        'lead_webhook_url'=>'','lead_webhook_secret'=>'',
        // 3.6.0: đẩy khách vào CRM. crm_key là khoá API, riêng Bitrix24 là URL webhook đến.
        'crm_type'=>'','crm_domain'=>'','crm_key'=>'',
    );
    $saved=get_option('hpb_ai_settings',array());return wp_parse_args(is_array($saved)?$saved:array(),$defaults);
}
/** Lớp CSS và biến vị trí của nút chat theo cài đặt; mặc định giữ nguyên góc dưới bên phải như các bản trước. */
function hpb_ai_launcher_look($s) {
    $class = ($s['pos_side'] === 'left' ? ' hc-trai' : '') . ($s['pos_side_m'] === 'left' ? ' hc-m-trai' : '');
    if ($s['launcher_style'] === 'icon') $class .= ' hc-gon hc-m-gon';
    elseif ($s['launcher_style'] === 'icon_mobile') $class .= ' hc-m-gon';
    return array($class, sprintf('--hc-x:%dpx;--hc-y:%dpx;--hc-xm:%dpx;--hc-ym:%dpx', $s['pos_x'], $s['pos_y'], $s['pos_x_m'], $s['pos_y_m']));
}
/** Vị trí nút nằm trong HTML của trang, nên đổi xong phải xoá bộ đệm trang thì khách mới thấy. */
function hpb_ai_purge_page_cache() {
    do_action('litespeed_purge_all');
    foreach (array('rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache') as $fn) if (function_exists($fn)) $fn();
    if (class_exists('autoptimizeCache') && method_exists('autoptimizeCache', 'clearall')) autoptimizeCache::clearall();
}
function hpb_ai_chat_hotline() { $s=hpb_ai_get_settings();return array_intersect_key($s,array_flip(array('phone','zalo','email'))); }
function hpb_ai_chat_provider(){return hpb_ai_get_settings()['provider'];}
function hpb_ai_chat_api_key(){ $s=hpb_ai_get_settings();return $s['api_key'] ?: (getenv('HPB_AI_API_KEY') ?: ''); }
function hpb_ai_chat_model(){return hpb_ai_get_settings()['model'];}
function hpb_ai_t($vi,$en,$lang='vi'){return $lang==='en'?$en:$vi;}
function hpb_ai_now(){return gmdate('Y-m-d H:i:s');}
function hpb_ai_table($name){global $wpdb;return $wpdb->prefix.'ai_'.$name;}

/** Tên gọi thương hiệu dùng trong câu trả lời; chưa đặt tên thì dùng "bên em". */
function hpb_ai_brand_label() {
    $brand = trim((string) hpb_ai_get_settings()['brand_name']);
    return $brand !== '' ? $brand : 'bên em';
}

/** Tên hiển thị khi người thật trả lời khách. */
function hpb_ai_agent_label() {
    $name = trim((string) hpb_ai_get_settings()['agent_name']);
    return $name !== '' ? $name : 'Chuyên viên';
}

/** Zalo trong cài đặt là đường dẫn (https://zalo.me/09...); khi viết vào câu trả lời thì hiện số cho dễ đọc. */
function hpb_ai_zalo_label() {
    $zalo = trim((string) hpb_ai_get_settings()['zalo']);
    if ($zalo === '') return '';
    if (preg_match('#^https?://(?:www\.)?zalo\.me/([0-9+]{8,15})/?$#i', $zalo, $m)) return $m[1];
    return $zalo;
}

/** "09:00-18:00 (Thứ 2 đến Thứ 7)" từ giờ và ngày làm việc trong cài đặt. */
function hpb_ai_hours_label() {
    $s = hpb_ai_get_settings();
    $names = array(1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 7 => 'Chủ nhật');
    $days = array();
    foreach (explode(',', (string) $s['business_days']) as $d) {
        $d = (int) $d;
        if (isset($names[$d])) $days[$d] = $d;
    }
    ksort($days);
    $days = array_values($days);
    $text = '';
    $count = count($days);
    if ($count === 7) {
        $text = 'tất cả các ngày trong tuần';
    } elseif ($count > 2 && $days[$count - 1] - $days[0] === $count - 1) {
        $text = $names[$days[0]] . ' đến ' . $names[$days[$count - 1]];
    } elseif ($count) {
        $labels = array();
        foreach ($days as $d) $labels[] = $names[$d];
        $text = implode(', ', $labels);
    }
    $hours = trim((string) $s['business_hours']);
    if ($hours === '') return $text;
    return $text !== '' ? $hours . ' (' . $text . ')' : $hours;
}

/** Câu mời liên hệ, tự ghép theo những kênh đã nhập trong cài đặt. Không có kênh nào thì chỉ mời để lại liên hệ. */
function hpb_ai_contact_line() {
    $s = hpb_ai_get_settings();
    $parts = array();
    if (trim((string) $s['phone']) !== '') $parts[] = 'gọi ' . trim((string) $s['phone']);
    if (hpb_ai_zalo_label() !== '') $parts[] = 'nhắn Zalo ' . hpb_ai_zalo_label();
    if (trim((string) $s['email']) !== '') $parts[] = 'gửi email ' . trim((string) $s['email']);
    $leave = 'bấm "Để lại liên hệ" ngay bên dưới để ' . hpb_ai_brand_label() . ' gọi lại ạ.';
    if (!$parts) return 'Anh/chị ' . $leave;
    return 'Anh/chị có thể ' . implode(' hoặc ', $parts) . ', hoặc ' . $leave;
}

/** Câu địa chỉ + giờ làm việc; chưa nhập địa chỉ thì không bịa, mời khách để lại số. */
function hpb_ai_address_line() {
    $s = hpb_ai_get_settings();
    $address = trim((string) $s['address']);
    $hours = hpb_ai_hours_label();
    $out = array();
    if ($address !== '') $out[] = 'Địa chỉ: ' . $address . '.';
    if ($hours !== '') $out[] = 'Giờ làm việc: ' . $hours . '.';
    if ($address === '') $out[] = 'Anh/chị để lại số điện thoại, em gửi địa chỉ và đường đi cụ thể ngay ạ.';
    return implode("\n", $out);
}

/** Các biến dùng được trong kịch bản dự phòng và câu trả lời nhanh. */
function hpb_ai_placeholders() {
    $s = hpb_ai_get_settings();
    return array(
        '{thuong_hieu}'  => hpb_ai_brand_label(),
        '{dien_thoai}'   => trim((string) $s['phone']),
        '{zalo}'         => hpb_ai_zalo_label(),
        '{email}'        => trim((string) $s['email']),
        '{dia_chi}'      => trim((string) $s['address']),
        '{gio_lam_viec}' => hpb_ai_hours_label(),
        '{website}'      => untrailingslashit(home_url()),
        '{nhan_vien}'    => hpb_ai_agent_label(),
        '{lien_he}'      => hpb_ai_contact_line(),
        '{dia_chi_gio}'  => hpb_ai_address_line(),
    );
}

/** Thay biến {thuong_hieu}, {lien_he}... bằng thông tin trong cài đặt. */
function hpb_ai_fill($text) {
    $text = strtr((string) $text, hpb_ai_placeholders());
    // Biến trống có thể để lại khoảng trắng thừa trước dấu câu.
    $text = preg_replace('/[ \t]+([.,;:!?])/u', '$1', $text);
    $text = preg_replace('/[ \t]{2,}/u', ' ', $text);
    return trim($text);
}

/** 4 câu gợi ý nhanh ở màn hình chào; chưa nhập thì dùng bộ chung. */
function hpb_ai_quick_prompts() {
    $saved = hpb_ai_get_settings()['quick_prompts'];
    $out = array();
    if (is_array($saved)) {
        foreach ($saved as $q) {
            $q = trim((string) $q);
            if ($q !== '') $out[] = $q;
        }
    }
    if ($out) return array_slice($out, 0, 4);
    return array('Tôi muốn tìm hiểu sản phẩm, dịch vụ', 'Tư vấn và báo giá theo nhu cầu', 'Địa chỉ và giờ làm việc', 'Tôi muốn gặp nhân viên tư vấn');
}

/** Che khoá bí mật khi hiển thị: chỉ để lại 4 ký tự đầu và 4 ký tự cuối. */
function hpb_ai_mask_secret($value) {
    $value = (string) $value;
    $len = strlen($value);
    if ($len === 0) return '';
    if ($len <= 12) return str_repeat('•', $len);
    return substr($value, 0, 4) . str_repeat('•', 8) . substr($value, -4);
}
