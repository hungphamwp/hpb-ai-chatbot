<?php
/**
 * Trợ lý AI > Kênh nhắn tin: 1 trang nối mọi kênh.
 * Khách nhắn từ ô chat web, Messenger, Zalo OA -> 1 hộp thư có AI -> báo về Telegram, Zalo cá nhân.
 */
if (!defined('ABSPATH')) exit;

function hpb_kn_url($k = '') { return admin_url('admin.php?page=hpb-kenh' . ($k !== '' ? '&k=' . $k : '')); }
function hpb_kn_oauth_url() { return home_url('/hpb-zalo-oa/'); }

/** Logo kênh: ô màu thương hiệu, hình trắng. */
function hpb_kn_logo($k, $size = 44) {
    static $n = 0; $n++;
    $zalo = '<g transform="translate(9 9.300) scale(1.250)"><path fill="#fff" d="M12.49 10.2722v-.4496h1.3467v6.3218h-.7704a.576.576 0 01-.5763-.5729l-.0006.0005a3.273 3.273 0 01-1.9372.6321c-1.8138 0-3.2844-1.4697-3.2844-3.2823 0-1.8125 1.4706-3.2822 3.2844-3.2822a3.273 3.273 0 011.9372.6321l.0006.0005zM6.9188 7.7896v.205c0 .3823-.051.6944-.2995 1.0605l-.03.0343c-.0542.0615-.1815.206-.2421.2843L2.024 14.8h4.8948v.7682a.5764.5764 0 01-.5767.5761H0v-.3622c0-.4436.1102-.6414.2495-.8476L4.8582 9.23H.1922V7.7896h6.7266zm8.5513 8.3548a.4805.4805 0 01-.4803-.4798v-7.875h1.4416v8.3548H15.47zM20.6934 9.6C22.52 9.6 24 11.0807 24 12.9044c0 1.8252-1.4801 3.306-3.3066 3.306-1.8264 0-3.3066-1.4808-3.3066-3.306 0-1.8237 1.4802-3.3044 3.3066-3.3044zm-10.1412 5.253c1.0675 0 1.9324-.8645 1.9324-1.9312 0-1.065-.865-1.9295-1.9324-1.9295s-1.9324.8644-1.9324 1.9295c0 1.0667.865 1.9312 1.9324 1.9312zm10.1412-.0033c1.0737 0 1.945-.8707 1.945-1.9453 0-1.073-.8713-1.9436-1.945-1.9436-1.0753 0-1.945.8706-1.945 1.9436 0 1.0746.8697 1.9453 1.945 1.9453z"/></g>';
    $in = array(
        'zalo' => '<rect width="48" height="48" rx="13" fill="#0068FF"/>' . $zalo,
        'oa' => '<rect width="48" height="48" rx="13" fill="#0068FF"/><g transform="translate(0 -5)">' . $zalo . '</g><rect x="13" y="31" width="22" height="12" rx="6" fill="#fff"/><text x="24" y="40.200" text-anchor="middle" font-family="Arial,sans-serif" font-size="9" font-weight="700" fill="#0068FF">OA</text>',
        'fb' => '<defs><linearGradient id="hpbkn' . $n . '" x1=".2" y1="1" x2=".8" y2="0"><stop stop-color="#0a7cff"/><stop offset=".55" stop-color="#7a4dff"/><stop offset="1" stop-color="#ff5c87"/></linearGradient></defs><rect width="48" height="48" rx="13" fill="url(#hpbkn' . $n . ')"/><g transform="translate(9.600 9.600) scale(1.200)"><path fill="#fff" d="M12 0C5.24 0 0 4.952 0 11.64c0 3.499 1.434 6.521 3.769 8.61a.96.96 0 0 1 .323.683l.065 2.135a.96.96 0 0 0 1.347.85l2.381-1.053a.96.96 0 0 1 .641-.046A13 13 0 0 0 12 23.28c6.76 0 12-4.952 12-11.64S18.76 0 12 0m6.806 7.44c.522-.03.971.567.63 1.094l-4.178 6.457a.707.707 0 0 1-.977.208l-3.87-2.504a.44.44 0 0 0-.49.007l-4.363 3.01c-.637.438-1.415-.317-.995-.966l4.179-6.457a.706.706 0 0 1 .977-.21l3.87 2.505c.15.097.344.094.491-.007l4.362-3.008a.7.7 0 0 1 .364-.13"/></g>',
        'tg' => '<rect width="48" height="48" rx="13" fill="#26A5E4"/><g transform="translate(1.500 1) scale(1.900)"><path fill="#fff" d="M16.906 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></g>',
        'web' => '<rect width="48" height="48" rx="13" fill="#0f1733"/><path fill="#fff" d="M15 12h18a5 5 0 0 1 5 5v11a5 5 0 0 1-5 5h-9l-7.500 5.500V33H15a5 5 0 0 1-5-5V17a5 5 0 0 1 5-5z"/><g fill="#0f1733"><circle cx="17.500" cy="22.500" r="2"/><circle cx="24" cy="22.500" r="2"/><circle cx="30.500" cy="22.500" r="2"/></g>',
    )[$k];
    return '<svg class="kn-logo" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 48 48" aria-hidden="true">' . $in . '</svg>';
}

function hpb_kn_list() {
    $fb = hpb_so_cfg('fb'); $oa = hpb_so_cfg('oa');
    $zb = function_exists('hpb_zb_cfg') ? hpb_zb_cfg() : array('connected' => 0, 'chats' => array(), 'bot' => '');
    $web = (bool) hpb_ai_get_settings()['enabled'];
    $noi = function ($on, $paused, $cho = 'Chưa kết nối') { return $on ? ($paused ? 'Đang tạm tắt' : 'Đang bật') : $cho; };
    $tg = hpb_ai_tg_ready(); $tgp = hpb_ai_tg_paused();
    return array(
        'web'  => array('Ô chat trên website', 'in', $web, $web ? 'Đang bật' : 'Đang tắt', wp_parse_url(home_url(), PHP_URL_HOST)),
        'fb'   => array('Messenger', 'in', hpb_so_on('fb'), $noi($fb['connected'], $fb['paused']), $fb['name'] ?: 'Khách nhắn fanpage'),
        'oa'   => array('Zalo OA', 'in', hpb_so_on('oa'), $noi($oa['connected'], $oa['paused']), $oa['name'] ?: 'Khách nhắn Official Account'),
        'tg'   => array('Telegram', 'out', $tg, $noi($tg || $tgp, $tgp), 'Mỗi khách 1 khung chat riêng'),
        'zalo' => array('Zalo cá nhân', 'out', hpb_zb_ready(), $noi($zb['connected'] && $zb['chats'], $zb['paused'], $zb['connected'] ? 'Chờ ghép Zalo' : 'Chưa kết nối'), $zb['bot'] ?: 'Tin khách về Zalo của bạn'),
    );
;
}

// ── Menu ─────────────────────────────────────────────────────────────────────
add_action('admin_menu', function () {
    if (($_GET['page'] ?? '') === 'hpb-zalo-bot' && current_user_can('manage_options')) { wp_safe_redirect(hpb_kn_url('zalo')); exit; }   // đường dẫn cũ
    add_submenu_page('hpb-ai-dashboard', 'Kênh nhắn tin', 'Kênh nhắn tin', 'manage_options', 'hpb-kenh', 'hpb_kn_page');
}, 31);

// ── Xử lý nút bấm ────────────────────────────────────────────────────────────
function hpb_kn_back($k, $note, $bad = false) { set_transient('hpb_zb_note_' . get_current_user_id(), array($note, $bad), 120); wp_safe_redirect(hpb_kn_url($k)); exit; }

add_action('admin_post_hpb_kn', function () {
    if (!current_user_can('manage_options')) wp_die('Không có quyền.', '', array('response' => 403));
    check_admin_referer('hpb_kn');
    $k = sanitize_key($_POST['k'] ?? ''); $do = sanitize_key($_POST['do'] ?? '');
    $in = function ($f) { return trim(sanitize_text_field(wp_unslash(is_string($_POST[$f] ?? '') ? ($_POST[$f] ?? '') : ''))); };
    if ($do === 'opt' && in_array($k, array('fb', 'oa'), true)) { hpb_so_save($k, array('ai' => $in('ai') === '1' ? 1 : 0, 'resume' => max(0, min(72, (int) $in('resume'))))); hpb_kn_back($k, 'Đã lưu.'); }
    $bat = $do === 'resume';
    if (in_array($do, array('pause', 'resume'), true)) {
        $ten = hpb_kn_list()[$k][0] ?? '';
        if ($k === 'fb' || $k === 'oa') { hpb_so_save($k, array('paused' => $bat ? 0 : 1)); hpb_ai_audit($k . '_' . $do); hpb_kn_back($k, $bat ? "Đã bật lại $ten." : "Đã tạm tắt $ten. Các kênh khác vẫn chạy."); }
        if ($k === 'web') { $s = hpb_ai_get_settings(); $s['enabled'] = $bat ? 1 : 0; update_option('hpb_ai_settings', $s); do_action('litespeed_purge_all'); hpb_kn_back('web', $bat ? 'Đã bật ô chat trên website.' : 'Đã tắt ô chat trên website.'); }
    }
    if ($k === 'fb') hpb_kn_do_fb($do, $in);
    if ($k === 'oa') hpb_kn_do_oa($do, $in);
    if ($k === 'tg' && function_exists('hpb_ai_tg_admin') && in_array($do, array('pause', 'resume', 'disconnect'), true)) {
        $r = new WP_REST_Request('POST', '/hpb/v1/admin/telegram');
        $r->set_header('content-type', 'application/json');
        $r->set_body(wp_json_encode(array('action' => $do)));
        $x = hpb_ai_tg_admin($r);
        hpb_kn_back('tg', is_wp_error($x) ? $x->get_error_message() : $x->get_data()['message'], is_wp_error($x));
    }
    wp_safe_redirect(hpb_kn_url()); exit;
});

function hpb_kn_do_fb($do, $in) {
    $c = hpb_so_cfg('fb');
    if ($do === 'off') {
        if ($c['page_id'] !== '') hpb_so_graph('DELETE', $c['page_id'] . '/subscribed_apps');
        delete_option('hpb_ai_so_fb'); delete_option('hpb_ai_so_err_fb');
        hpb_kn_back('fb', 'Đã gỡ Messenger và xoá mã đã lưu.');
    }
    if ($do !== 'connect') return;
    $token = $in('token') ?: $c['token']; $secret = $in('secret') ?: $c['app_secret'];
    if (!preg_match('/^[A-Za-z0-9_|-]{40,700}$/D', $token)) hpb_kn_back('fb', 'Mã truy cập trang không đúng dạng. Chép nguyên dòng mã Facebook tạo cho fanpage.', true);
    if (!preg_match('/^[a-f0-9]{32}$/D', $secret)) hpb_kn_back('fb', 'App Secret gồm 32 ký tự, lấy ở Cài đặt ứng dụng > Thông tin cơ bản.', true);
    if (wp_parse_url(home_url(), PHP_URL_SCHEME) !== 'https') hpb_kn_back('fb', 'Facebook chỉ gửi tin tới website có HTTPS.', true);
    $app = hpb_so_graph('GET', 'app?fields=id,name', array(), '', $token);
    if (empty($app['id'])) hpb_kn_back('fb', 'Facebook không nhận mã này: ' . hpb_so_graph_error($app), true);
    $app_token = $app['id'] . '|' . $secret;
    $info = hpb_so_graph('GET', add_query_arg('input_token', rawurlencode($token), 'debug_token'), array(), '', $app_token);
    if (empty($info['data']['is_valid'])) hpb_kn_back('fb', 'App Secret không khớp với ứng dụng "' . sanitize_text_field((string) ($app['name'] ?? '')) . '".', true);
    if (($info['data']['type'] ?? '') !== 'PAGE') hpb_kn_back('fb', 'Đây là mã của tài khoản, chưa phải mã của fanpage. Chọn fanpage rồi tạo mã lại.', true);
    $thieu = array_diff(array('pages_messaging', 'pages_manage_metadata'), (array) ($info['data']['scopes'] ?? array()));
    if ($thieu) hpb_kn_back('fb', 'Mã này còn thiếu quyền: ' . implode(', ', $thieu) . '. Thêm quyền rồi tạo mã lại.', true);
    $me = hpb_so_graph('GET', 'me?fields=id,name', array(), '', $token);
    if (empty($me['id'])) hpb_kn_back('fb', 'Chưa đọc được fanpage: ' . hpb_so_graph_error($me), true);
    hpb_so_save('fb', array('token' => $token, 'app_secret' => $secret, 'app_id' => (string) $app['id'], 'page_id' => (string) $me['id'], 'name' => sanitize_text_field((string) ($me['name'] ?? '')), 'verify' => $c['verify'] ?: wp_generate_password(40, false, false), 'connected' => 0));
    $c = hpb_so_cfg('fb');
    // Facebook gọi thử vào website ngay trong lệnh này để kiểm mã xác minh.
    $hook = hpb_so_graph('POST', $app['id'] . '/subscriptions', array('object' => 'page', 'callback_url' => hpb_so_url('fb'), 'verify_token' => $c['verify'], 'fields' => 'messages,messaging_postbacks,message_echoes', 'include_values' => true), '', $app_token);
    if (empty($hook['success'])) hpb_kn_back('fb', 'Facebook chưa gọi được vào website: ' . hpb_so_graph_error($hook) . '. Kiểm tra tường lửa hoặc plugin bảo mật có chặn /wp-json/hpb/v1/social/fb không.', true);
    $sub = hpb_so_graph('POST', $me['id'] . '/subscribed_apps', array('subscribed_fields' => 'messages,messaging_postbacks,message_echoes'));
    if (empty($sub['success'])) hpb_kn_back('fb', 'Chưa gắn được ứng dụng vào fanpage: ' . hpb_so_graph_error($sub), true);
    hpb_so_save('fb', array('connected' => time(), 'paused' => 0)); delete_option('hpb_ai_so_err_fb'); hpb_ai_audit('messenger_connect');
    $het = (int) ($info['data']['expires_at'] ?? 0);
    hpb_kn_back('fb', 'Đã nối fanpage "' . $c['name'] . '". Nhắn thử vào trang để kiểm tra.' . ($het ? ' Mã này hết hạn ngày ' . wp_date('d/m/Y', $het) . ', nên tạo mã không hết hạn trong phần cài đặt Messenger của ứng dụng.' : ''));
}

function hpb_kn_do_oa($do, $in) {
    $c = hpb_so_cfg('oa');
    if ($do === 'off') { delete_option('hpb_ai_so_oa'); delete_option('hpb_ai_so_err_oa'); hpb_kn_back('oa', 'Đã gỡ Zalo OA và xoá mã đã lưu. Nhớ gỡ Webhook URL trong trang ứng dụng Zalo.'); }
    if ($do !== 'save' && $do !== 'grant') return;
    $new = array('app_id' => $in('app_id') ?: $c['app_id'], 'app_secret' => $in('app_secret') ?: $c['app_secret'], 'oa_secret' => $in('oa_secret') ?: $c['oa_secret']);
    $site = isset($_POST['site']) ? wp_unslash((string) $_POST['site']) : '';
    if (preg_match('/content=["\']([^"\']+)["\']/', $site, $m)) $site = $m[1];
    $site = trim(sanitize_text_field($site));
    if ($site !== '' && preg_match('/^[A-Za-z0-9_=-]{8,120}$/D', $site)) { $new['site'] = $site; do_action('litespeed_purge_front'); }
    if ($new['app_id'] !== '' && !preg_match('/^\d{8,25}$/D', $new['app_id'])) hpb_kn_back('oa', 'App ID chỉ gồm chữ số.', true);
    if ($new['app_id'] !== $c['app_id']) $new += array('access' => '', 'refresh' => '', 'exp' => 0, 'oa_id' => '', 'connected' => 0);
    hpb_so_save('oa', $new); $c = hpb_so_cfg('oa');
    if ($do === 'save') hpb_kn_back('oa', 'Đã lưu.');
    if ($c['app_id'] === '' || $c['app_secret'] === '' || $c['oa_secret'] === '') hpb_kn_back('oa', 'Điền đủ App ID, khoá bí mật ứng dụng và OA Secret Key trước khi cấp quyền.', true);
    if ($in('refresh') !== '') {
        delete_transient('hpb_so_oa_wait');
        if (hpb_so_oa_exchange(array('grant_type' => 'refresh_token', 'refresh_token' => $in('refresh'))) === '') hpb_kn_back('oa', (string) (get_option('hpb_ai_so_err_oa')['text'] ?? 'Zalo không nhận mã này.'), true);
        hpb_kn_oa_done();
    }
    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $state = wp_generate_password(32, false, false);
    set_transient('hpb_so_oa_auth_' . get_current_user_id(), array('v' => $verifier, 's' => $state), 15 * MINUTE_IN_SECONDS);
    wp_redirect('https://oauth.zaloapp.com/v4/oa/permission?' . http_build_query(array('app_id' => $c['app_id'], 'redirect_uri' => hpb_kn_oauth_url(), 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'state' => $state)));
    exit;
}
/** Zalo trả về sau khi chủ OA bấm đồng ý. */
add_action('init', function () {
    if (rtrim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/') !== rtrim((string) wp_parse_url(hpb_kn_oauth_url(), PHP_URL_PATH), '/')) return;
    nocache_headers();
    if (!current_user_can('manage_options')) { wp_safe_redirect(home_url('/')); exit; }
    $a = get_transient('hpb_so_oa_auth_' . get_current_user_id());
    delete_transient('hpb_so_oa_auth_' . get_current_user_id());
    $code = sanitize_text_field(wp_unslash((string) ($_GET['code'] ?? '')));
    if (!is_array($a) || !hash_equals($a['s'], (string) wp_unslash($_GET['state'] ?? '')) || $code === '') hpb_kn_back('oa', 'Chưa cấp quyền xong hoặc đã quá 15 phút. Bấm "Cấp quyền cho OA" lại giúp em.', true);
    delete_transient('hpb_so_oa_wait');
    if (hpb_so_oa_exchange(array('grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $a['v'])) === '') hpb_kn_back('oa', (string) (get_option('hpb_ai_so_err_oa')['text'] ?? 'Zalo chưa cấp quyền.'), true);
    hpb_kn_oa_done();
}, 20);
function hpb_kn_oa_done() {
    $d = hpb_so_oa_api('GET', '/v2.0/oa/getoa'); $err = hpb_so_oa_error($d);
    if ($err !== '' || empty($d['data']['oa_id'])) hpb_kn_back('oa', 'Đã có mã nhưng chưa đọc được OA: ' . ($err ?: 'Zalo không trả thông tin OA'), true);
    hpb_so_save('oa', array('oa_id' => (string) $d['data']['oa_id'], 'name' => sanitize_text_field((string) ($d['data']['name'] ?? '')), 'connected' => time()));
    delete_option('hpb_ai_so_err_oa'); hpb_ai_audit('zalo_oa_connect');
    hpb_kn_back('oa', 'Đã nối OA "' . hpb_so_cfg('oa')['name'] . '". Nhắn thử vào OA để kiểm tra.');
}

// ── Giao diện ────────────────────────────────────────────────────────────────
function hpb_kn_open($k, $do, $action = 'hpb_kn', $class = '') {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . ($class ? ' class="' . esc_attr($class) . '"' : '') . '>';
    wp_nonce_field($action);
    echo '<input type="hidden" name="action" value="' . esc_attr($action) . '"><input type="hidden" name="k" value="' . esc_attr($k) . '">' . ($do ? '<input type="hidden" name="do" value="' . esc_attr($do) . '">' : '');
}
function hpb_kn_button($k, $do, $label, $action = 'hpb_kn', $class = 'kn-b', $extra = '') { hpb_kn_open($k, $do, $action); echo $extra . '<button class="' . esc_attr($class) . '">' . esc_html($label) . '</button></form>'; }
function hpb_kn_field($name, $label, $saved, $hint = '', $secret = true, $value = '') {
    echo '<label class="kn-f"><span>' . esc_html($label) . '</span><input type="' . ($secret ? 'password' : 'text') . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" autocomplete="off" spellcheck="false" placeholder="' . esc_attr($saved && $secret ? 'Đã lưu, để trống để giữ nguyên' : $hint) . '"></label>';
}
function hpb_kn_copy($label, $value) { echo '<div class="kn-c"><span>' . esc_html($label) . '</span><div><code>' . esc_html($value) . '</code><button type="button" class="kn-b" data-chep="' . esc_attr($value) . '">Chép</button></div></div>'; }
function hpb_kn_steps($list) { echo '<ol class="kn-s">'; foreach ($list as $x) echo '<li><div>' . wp_kses($x, array('b' => array(), 'code' => array(), 'a' => array('href' => array(), 'target' => array(), 'rel' => array()))) . '</div></li>'; echo '</ol>'; }

function hpb_kn_panel($k) {
    if ($k === 'web') { $on = (bool) hpb_ai_get_settings()['enabled']; ?>
<div class="kn-p1"><p><?php echo $on ? 'Ô chat đang hiện trên mọi trang của website. AI trả lời theo kiến thức đã duyệt, cần thì chuyển cho người thật.' : 'Ô chat đang tắt nên khách chưa thấy. Khi tắt, AI cũng ngừng trả lời ở Messenger và Zalo OA, tin vẫn về Hộp thư.'; ?></p></div>
<div class="kn-p2"><div class="kn-row"><a class="kn-b m" href="<?php echo esc_url(admin_url('admin.php?page=hpb-ai-dashboard')); ?>">Mở Trợ lý AI</a><a class="kn-b" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener">Xem trên web</a></div></div>
<?php return; }
    if ($k === 'fb' || $k === 'oa') { $c = hpb_so_cfg($k); $err = get_option('hpb_ai_so_err_' . $k);
        echo '<div class="kn-p1">';
        if (is_array($err) && time() - (int) $err['at'] < 2 * DAY_IN_SECONDS) echo '<p class="kn-w">' . esc_html(wp_date('H:i d/m', (int) $err['at']) . ': ' . $err['text']) . '</p>';
        if ($c['connected']) {
            hpb_kn_open($k, 'opt', 'hpb_kn', 'kn-o'); ?>
<label class="kn-t"><input type="checkbox" name="ai" value="1"<?php checked($c['ai'], 1); ?>><span><b>AI trả lời khách</b><small>Tắt thì tin vẫn về hộp thư và báo cho bạn, AI không trả lời.</small></span></label>
<label class="kn-n"><span><b>AI trả lời tiếp sau</b><small>Khi bạn đã vào trả lời, AI ngừng. Quá số giờ này chưa ai trả lời, AI làm tiếp. Để 0 thì AI chờ bạn bật lại.</small></span><span class="u"><input type="number" name="resume" min="0" max="72" value="<?php echo (int) $c['resume']; ?>"> giờ</span></label>
<button class="kn-b">Lưu</button></form>
<?php   } elseif ($k === 'fb') {
            hpb_kn_steps(array('Vào <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">Meta for Developers</a>, tạo ứng dụng, chọn mục đích <b>tương tác với khách hàng trên Messenger</b>.', 'Trong phần cài đặt Messenger, thêm fanpage rồi bấm tạo mã. Cần 2 quyền <code>pages_messaging</code> và <code>pages_manage_metadata</code>.', 'Mở Cài đặt ứng dụng, Thông tin cơ bản, chép <b>App Secret</b>.', 'Dán 2 mã vào đây rồi bấm Kết nối. Plugin tự đăng ký nhận tin với Facebook.'));
        } else {
            hpb_kn_steps(array('Vào <a href="https://developers.zalo.me/" target="_blank" rel="noopener">Zalo for Developers</a>, tạo ứng dụng, liên kết với OA. Chép <b>App ID</b> và <b>khoá bí mật</b>.', 'Zalo cần xác thực tên miền: chọn cách dùng thẻ meta, dán thẻ vào ô bên cạnh, bấm Lưu, rồi quay lại Zalo bấm xác thực.', 'Trong mục Official Account của ứng dụng, dán 2 địa chỉ bên dưới, bật sự kiện <b>người dùng gửi tin</b> và <b>OA gửi tin</b>. Chép <b>OA Secret Key</b>.', 'Điền đủ các ô rồi bấm Cấp quyền cho OA.'));
        }
        if ($k === 'oa') { hpb_kn_copy('Official Account Callback URL', hpb_kn_oauth_url()); hpb_kn_copy('Webhook URL', hpb_so_url('oa')); }
        echo '</div><div class="kn-p2">';
        if ($c['connected']) echo '<p class="kn-ok"><b>' . esc_html($c['name']) . '</b>Kết nối từ ' . esc_html(wp_date('d/m/Y', (int) $c['connected'])) . '</p>';
        if ($c['connected']) echo '<details class="kn-d"><summary>Thay mã kết nối</summary>';
        if ($k === 'fb') { hpb_kn_open('fb', 'connect', 'hpb_kn', 'kn-form'); hpb_kn_field('token', 'Mã truy cập trang', $c['token'] !== '', 'EAA...'); hpb_kn_field('secret', 'App Secret', $c['app_secret'] !== '', '32 ký tự'); echo '<div class="kn-row"><button class="kn-b m">' . ($c['connected'] ? 'Kết nối lại' : 'Kết nối Messenger') . '</button></div></form>'; }
        else { hpb_kn_open('oa', '', 'hpb_kn', 'kn-form'); hpb_kn_field('app_id', 'App ID', false, 'Dãy số của ứng dụng', false, $c['app_id']); hpb_kn_field('app_secret', 'Khoá bí mật của ứng dụng', $c['app_secret'] !== ''); hpb_kn_field('oa_secret', 'OA Secret Key', $c['oa_secret'] !== ''); hpb_kn_field('site', 'Thẻ xác thực tên miền', false, '<meta name="zalo-platform-site-verification" ...>', false, $c['site']);
            echo '<details class="kn-d"><summary>Có sẵn refresh token?</summary>'; hpb_kn_field('refresh', 'Refresh token lấy ở API Explorer', false, 'Dán vào đây rồi bấm Cấp quyền'); echo '</details><div class="kn-row"><button class="kn-b m" name="do" value="grant">Cấp quyền cho OA</button><button class="kn-b" name="do" value="save">Lưu</button></div></form>'; }
        if ($c['connected']) echo '</details>';
        echo '</div>';
        echo $k === 'fb' ? '<p class="kn-i">Facebook chỉ cho khách bất kỳ nhắn qua ứng dụng sau khi bạn xác minh doanh nghiệp và được duyệt quyền <code>pages_messaging</code>. Trước lúc đó, chỉ người có vai trò trong ứng dụng nhắn thử được. Tin trả lời phải gửi trong 24 giờ từ tin cuối của khách. <a href="https://developers.facebook.com/documentation/business-messaging/messenger-platform/app-review" target="_blank" rel="noopener">Cách xin duyệt</a></p>'
            : '<p class="kn-i">Zalo chỉ mở API cho OA dùng gói trả phí phù hợp, xem gói tại trang quản trị OA. Tin trả lời gửi được trong 7 ngày từ lần khách tương tác gần nhất, phí theo gói OA của bạn.</p>';
        return;
    }
    if ($k === 'tg') { $s = hpb_ai_tg_status(); $on = $s['connected'] && $s['chat_id'] !== ''; ?>
<div class="kn-p1"><?php hpb_kn_steps($on ? array('Khách nhắn là bot báo ngay, kèm nút trả lời.', 'Trả lời trong khung của khách nào là gửi đúng khách đó.', '<code>/khach</code> xem ai đang chat.') : array('Mở Telegram, tìm <b>@BotFather</b>, gửi <code>/newbot</code> để tạo bot.', 'Dán mã bot vào tab Telegram rồi bấm <b>Kết nối</b>.', 'Mở bot, bấm <b>Start</b> là xong.')); ?></div>
<div class="kn-p2"><?php if ($on) echo '<p class="kn-ok"><b>' . esc_html(!empty($s['bot']) ? '@' . $s['bot'] : 'Bot Telegram') . '</b>Bot đã kết nối</p>'; ?><div class="kn-row"><a class="kn-b m" href="<?php echo esc_url(admin_url('admin.php?page=hpb-ai-dashboard#telegram')); ?>"><?php echo $on ? 'Gửi thử, đổi bot' : 'Nhập mã bot Telegram'; ?></a></div></div>
<?php return; }
    $c = hpb_zb_cfg(); $pair = get_transient('hpb_zb_pair'); $err = get_option('hpb_zb_error'); ?>
<div class="kn-p1"><?php if (is_array($err) && time() - (int) $err['at'] < DAY_IN_SECONDS) echo '<p class="kn-w">' . esc_html(wp_date('H:i d/m', (int) $err['at']) . ': ' . $err['text']) . '</p>';
    if (!$c['connected']) hpb_kn_steps(array('Mở Zalo trên điện thoại, tìm <b>Zalo Bot Manager</b>, chọn <b>Tạo bot</b> trong menu.', 'Đặt tên bắt đầu bằng chữ "Bot", ví dụ "Bot Tin nhắn web".', 'Zalo gửi 1 tin có dòng <b>Bot Token</b>. Chép dòng đó dán vào đây.', 'Nhắn cho bot mã 6 số hiện ra là xong.'));
    else hpb_kn_steps(array('Có 1 khách: nhắn thẳng cho bot là gửi tới khách.', 'Nhiều khách cùng nhắn: bot hỏi gửi cho ai, nhắn số thứ tự. Hoặc ghi luôn <code>#12 nội dung</code>.', '<code>/khach</code> xem danh sách, <code>/xem 12</code> đọc lại, <code>/ai 12</code> để AI trả lời tiếp, <code>/dong 12</code> kết thúc.')); ?></div>
<div class="kn-p2"><?php if ($c['connected']) { echo '<p class="kn-ok"><b>' . esc_html($c['bot'] ?: 'Bot Zalo') . '</b>Bot đã kết nối</p>';
        if (is_array($pair)) echo '<div class="kn-ma"><span>Nhắn 6 số này cho bot trong 15 phút, rồi tải lại trang</span><b>' . esc_html($pair['code']) . '</b></div>';
        foreach ($c['chats'] as $id => $name) { echo '<div class="kn-li"><span>' . esc_html($name) . '</span>'; hpb_kn_button('zalo', 'remove', 'Bỏ', 'hpb_zb', 'kn-b', '<input type="hidden" name="chat" value="' . esc_attr($id) . '">'); echo '</div>'; }
        echo '<div class="kn-row">'; if (count($c['chats']) < 5) hpb_kn_button('zalo', 'pair', $c['chats'] ? 'Thêm Zalo khác' : 'Tạo mã mới', 'hpb_zb', $c['chats'] ? 'kn-b' : 'kn-b m'); if ($c['chats']) hpb_kn_button('zalo', 'test', 'Gửi tin thử', 'hpb_zb'); echo '</div>';
    } else { hpb_kn_open('zalo', 'connect', 'hpb_zb', 'kn-form'); hpb_kn_field('token', 'Bot Token', $c['token'] !== '', 'Dán dòng Bot Token trong tin Zalo gửi'); echo '<div class="kn-row"><button class="kn-b m">Kết nối Zalo</button></div></form>'; } ?></div>
<p class="kn-i">Gói Zalo Bot miễn phí cho bot gửi 3.000 tin mỗi tháng. Hết lượt thì trang này báo, tin của khách vẫn nằm đủ trong hộp thư.</p>
<?php }
/** Bật, tắt, gỡ: luôn nằm ở đầu khung, kênh nào cũng giống nhau. */
function hpb_kn_switch($k) {
    $zb = hpb_zb_cfg(); $tg = hpb_ai_tg_status();
    $x = array(
        'web' => array(true, !hpb_ai_get_settings()['enabled'], '', 'hpb_kn', ''),
        'fb' => array(hpb_so_cfg('fb')['token'] !== '', (bool) hpb_so_cfg('fb')['paused'], 'off', 'hpb_kn', 'Gỡ Messenger khỏi website này? Mã kết nối sẽ bị xoá, hội thoại cũ vẫn còn trong Hộp thư.'),
        'oa' => array(hpb_so_cfg('oa')['connected'] || hpb_so_cfg('oa')['app_id'] !== '', (bool) hpb_so_cfg('oa')['paused'], 'off', 'hpb_kn', 'Gỡ Zalo OA khỏi website này? Mã kết nối sẽ bị xoá, hội thoại cũ vẫn còn trong Hộp thư.'),
        'tg' => array(!empty($tg['token_configured']), hpb_ai_tg_paused(), 'disconnect', 'hpb_kn', 'Gỡ Telegram khỏi website này? Mã bot sẽ bị xoá. Tin khách vẫn vào Hộp thư.'),
        'zalo' => array($zb['token'] !== '', (bool) $zb['paused'], 'off', 'hpb_zb', 'Gỡ Zalo cá nhân khỏi website này? Mã bot và các Zalo đã ghép sẽ bị xoá. Tin khách vẫn vào Hộp thư.'),
    )[$k];
    if (!$x[0]) return;
    $noi = array('web' => true, 'fb' => hpb_so_cfg('fb')['connected'], 'oa' => hpb_so_cfg('oa')['connected'], 'tg' => !empty($tg['connected']) && $tg['chat_id'] !== '', 'zalo' => $zb['connected'] && $zb['chats'])[$k];
    echo '<div class="kn-row kn-bt">';
    if ($noi) hpb_kn_button($k, $x[1] ? 'resume' : 'pause', $x[1] ? 'Bật lại' : ($k === 'web' ? 'Tắt ô chat' : 'Tạm tắt'), $x[3], $x[1] ? 'kn-b m' : 'kn-b');
    if ($x[2]) { hpb_kn_open($k, $x[2], $x[3]); echo '<button class="kn-b x" data-hoi="' . esc_attr($x[4]) . '">Gỡ kết nối</button></form>'; }
    echo '</div>';
}
function hpb_kn_ok_line($name, $on) { echo '<p class="kn-ok' . ($on ? '' : ' off') . '"><b>' . esc_html($name) . '</b>' . ($on ? 'Đang nhận tin' : 'Chưa bật') . '</p>'; }

function hpb_kn_page() {
    $list = hpb_kn_list(); $k = sanitize_key($_GET['k'] ?? '');
    if (!isset($list[$k])) { $k = 'zalo'; foreach (array('zalo', 'fb', 'oa', 'tg') as $x) if (!$list[$x][2]) { $k = $x; break; } }
    $note = get_transient('hpb_zb_note_' . get_current_user_id()); delete_transient('hpb_zb_note_' . get_current_user_id());
    $card = function ($id) use ($list, $k) { $x = $list[$id];
        echo '<a class="kn-k' . ($id === $k ? ' chon' : '') . ($x[2] ? ' bat' : '') . '" href="' . esc_url(hpb_kn_url($id)) . '#cai"' . ($id === $k ? ' aria-current="true"' : '') . '>' . hpb_kn_logo($id, 46) . '<span><b>' . esc_html($x[0]) . '</b><small>' . esc_html($x[4]) . '</small><i>' . esc_html($x[3]) . '</i></span></a>'; };
    $line = function ($on, $d) { return '<path class="' . ($on ? 'on' : '') . '" d="' . $d . '"/>' . ($on ? '<path class="chay" d="' . $d . '"/>' : ''); }; ?>
<div class="wrap kn"><style>
.kn{--ink:#0f1733;--mo:#55607a;--line:#dfe5f1;--hpb:#2f55e6;max-width:1160px;color:var(--ink)}
.kn *{box-sizing:border-box}.kn h1{font-weight:700;font-size:26px;padding:6px 0 4px}.kn .lead{font-size:14.500px;color:var(--mo);margin:0 0 20px;max-width:70ch}
.kn-map{display:grid;grid-template-columns:minmax(0,1fr) 72px 210px 72px minmax(0,1fr);background:#fff;border:1px solid var(--line);border-radius:18px;padding:26px 26px 28px}
.kn-map h2{margin:0 0 14px;font-size:13px;font-weight:600;color:var(--mo)}
.kn-col{display:flex;flex-direction:column}.kn-col .kn-ds{flex:1;display:grid;gap:12px;grid-auto-rows:1fr}
.kn-k{display:flex;align-items:center;gap:14px;padding:14px 16px;border:1px solid var(--line);border-radius:14px;background:#fff;text-decoration:none;color:var(--ink);transition:border-color .18s,box-shadow .18s,transform .18s}
.kn-k:hover{border-color:#a9bbf3;color:var(--ink);transform:translateY(-1px)}.kn-k:focus-visible{outline:2px solid var(--hpb);outline-offset:2px;box-shadow:none}
.kn-k.chon{border-color:var(--hpb);box-shadow:0 0 0 1px var(--hpb)}
.kn-logo{flex:none;display:block}.kn-k span{min-width:0;flex:1}.kn-k b,.kn-k small{display:block;overflow:hidden;text-overflow:ellipsis}.kn-k b{font-size:15px;font-weight:650;line-height:1.35}.kn-k small{font-size:12.500px;color:var(--mo);white-space:nowrap}
.kn-k i{display:inline-flex;align-items:center;gap:6px;margin-top:5px;font-style:normal;font-size:12px;font-weight:600;color:#6a748c}.kn-k i:before{content:"";width:8px;height:8px;border-radius:50%;background:#c3cad9}.kn-k.bat i{color:#12704a}.kn-k.bat i:before{background:#1fa971}
.kn-day{padding-top:32px}.kn-day svg{display:block;width:100%;height:100%}.kn-day path{fill:none;stroke:#cdd5e6;stroke-width:2;stroke-dasharray:4 5;vector-effect:non-scaling-stroke}.kn-day path.on{stroke:#b9c7f7;stroke-dasharray:none}.kn-day path.chay{stroke:var(--hpb);stroke-dasharray:10 90;animation:knc 2.600s linear infinite}
@keyframes knc{from{stroke-dashoffset:100}to{stroke-dashoffset:0}}
.kn-hop{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;border-radius:16px;background:linear-gradient(155deg,#2f55e6,#5b48f0 62%,#8a3ffc);color:#fff;padding:22px 16px;text-decoration:none}.kn-hop:hover,.kn-hop:focus{color:#fff}.kn-hop svg{margin-bottom:12px}.kn-hop b{font-size:17px;line-height:1.35}.kn-hop span{font-size:13px;line-height:1.5;margin-top:4px;color:#e9edff}.kn-hop em{margin-top:14px;font-style:normal;font-size:13px;font-weight:600;background:#fff;color:#2442bd;border-radius:9px;padding:8px 14px}
.kn-cai{background:#fff;border:1px solid var(--line);border-radius:18px;margin-top:16px;scroll-margin-top:50px;overflow:hidden}
.kn-dau{display:flex;align-items:center;gap:16px;padding:22px 26px;border-bottom:1px solid var(--line)}.kn-dau h2{margin:0;font-size:20px;line-height:1.3}.kn-dau p{margin:3px 0 0;color:var(--mo);font-size:14px}
.kn-dau>div:nth-child(2){flex:1;min-width:0}.kn-bt{flex:none}.kn-nghi{margin:0;padding:12px 26px;background:#fff8e8;color:#7a4a00;border-bottom:1px solid #f0e0b8}.kn-hoi{border:0;border-radius:16px;padding:24px;max-width:420px;color:var(--ink);box-shadow:0 24px 70px -20px #0f173388}.kn-hoi::backdrop{background:#0f173366}.kn-hoi p{margin:0 0 18px;font-size:15px}.kn-hoi .kn-row{justify-content:flex-end}
.kn-than{display:grid;grid-template-columns:minmax(0,1.150fr) minmax(0,1fr);gap:0 40px;padding:24px 26px 26px}
.kn-p1>p:first-child{margin-top:0}.kn p{font-size:14px;line-height:1.6}.kn-p2{align-self:start;background:#f6f8fd;border-radius:14px;padding:20px}
.kn-s{list-style:none;margin:0 0 18px;padding:0;counter-reset:b}.kn-s li{position:relative;padding:3px 0 16px 42px;margin:0;font-size:14px;line-height:1.6;counter-increment:b}.kn-s li:before{content:counter(b);position:absolute;left:0;top:0;width:28px;height:28px;border-radius:50%;background:#e9eeff;color:#2442bd;font-weight:700;font-size:13px;display:grid;place-items:center}.kn-s li:not(:last-child):after{content:"";position:absolute;left:13px;top:32px;bottom:2px;width:2px;background:#e9eeff}.kn-s li:last-child{padding-bottom:0}
.kn code{background:#eef1f9;border-radius:5px;padding:2px 6px;font-size:12.500px;overflow-wrap:anywhere}.kn a:not([class]){color:#2442bd;font-weight:600}
.kn-f{display:block;margin-bottom:14px}.kn-f span,.kn-c>span{display:block;font-size:13px;font-weight:600;margin-bottom:6px}.kn input[type=text],.kn input[type=password],.kn input[type=number]{width:100%;min-height:44px;border:1px solid #c4cde0;border-radius:10px;padding:0 13px;font-size:14px;background:#fff;color:var(--ink);box-shadow:none}.kn input:focus{border-color:var(--hpb)!important;outline:2px solid #2f55e633!important}
.kn-row{display:flex;flex-wrap:wrap;gap:8px}.kn-b{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 18px;border:1px solid #c4cde0;border-radius:10px;background:#fff;color:#24336b;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer;white-space:nowrap}.kn-b:hover{border-color:var(--hpb);color:#2442bd}.kn-b.m{background:var(--hpb);border-color:var(--hpb);color:#fff}.kn-b.m:hover{background:#2442bd;color:#fff}.kn-b.x{color:#a8261c}.kn-b.x:hover{border-color:#a8261c}.kn-b:focus-visible{outline:2px solid var(--hpb);outline-offset:2px}
.kn-c{margin-bottom:12px}.kn-o{margin-bottom:24px}.kn-c div{display:flex;gap:8px;align-items:stretch}.kn-c code{flex:1;min-width:0;display:flex;align-items:center;padding:8px 12px;border-radius:10px}
.kn-d{margin:0 0 14px}.kn-d summary{cursor:pointer;font-weight:600;font-size:13.500px;color:#2442bd;padding:4px 0 12px}
.kn-ok{display:flex;flex-direction:column;margin:0 0 14px;color:#12704a}.kn-ok b{font-size:17px;color:var(--ink)}.kn-ok.off{color:var(--mo)}
.kn-t,.kn-n{display:flex;gap:12px;margin-bottom:18px}.kn-t input{margin:3px 0 0}.kn-t b,.kn-n b{display:block;font-size:14.500px}.kn-t small,.kn-n small{display:block;font-size:13px;color:var(--mo);line-height:1.5;margin-top:2px}.kn-n{justify-content:space-between;gap:20px}.kn-n .u{display:flex;align-items:center;gap:8px;white-space:nowrap}.kn-n input{width:76px!important}
.kn-i{grid-column:1/-1;margin:22px 0 0;padding-top:18px;border-top:1px solid var(--line);color:var(--mo);max-width:none}.kn-w{background:#fff4e2;color:#7a4a00;border-radius:10px;padding:11px 14px;margin:0 0 16px!important}
.kn-ma{text-align:center;background:#fff;border-radius:12px;padding:14px;margin-bottom:14px}.kn-ma span{font-size:13px;color:var(--mo);display:block}.kn-ma b{font-size:34px;line-height:1.35;letter-spacing:.14em;color:#0068ff}.kn-li{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#fff;border-radius:10px;padding:8px 8px 8px 14px;margin-bottom:8px;font-weight:600}
@media(max-width:1100px){.kn-map{grid-template-columns:minmax(0,1fr) 36px 170px 36px minmax(0,1fr);padding:20px}.kn-k{padding:12px;gap:11px}.kn-k small{display:none}}
@media(max-width:860px){.kn-map{grid-template-columns:1fr;gap:18px}.kn-day{display:none}.kn-hop{flex-direction:row;flex-wrap:wrap;justify-content:flex-start;text-align:left;gap:4px 14px;padding:18px}.kn-hop svg{margin:0}.kn-hop span{flex-basis:100%;margin:0}.kn-hop b{flex:1}.kn-hop em{margin:0}.kn-k small{display:block}.kn-than{grid-template-columns:minmax(0,1fr);gap:22px;padding:20px}.kn-dau{padding:18px 20px}.kn-i{margin:0}}
@media(max-width:700px){.kn-dau{flex-wrap:wrap}.kn-bt{width:100%}.kn-bt form{flex:1}.kn-bt .kn-b{width:100%}}
@media(max-width:480px){.kn-row .kn-b,.kn-row form{flex:1}.kn-row form .kn-b{width:100%}.kn-p2{padding:16px}.kn-c div{flex-direction:column}.kn-c code{min-height:44px}}
@media(prefers-reduced-motion:reduce){.kn-day path.chay{animation:none;opacity:0}.kn-k{transition:none}}
</style>
<h1>Kênh nhắn tin</h1><p class="lead">Khách nhắn ở đâu cũng về chung 1 hộp thư. Bạn trả lời trên web, Telegram hay Zalo, khách đều nhận được ở đúng nơi họ nhắn.</p>
<?php if (is_array($note) && $note[0] !== '') echo '<div class="notice notice-' . ($note[1] ? 'error' : 'success') . ' inline" style="margin:0 0 16px"><p>' . esc_html($note[0]) . '</p></div>'; ?>
<div class="kn-map"><div class="kn-col"><h2>Khách nhắn từ</h2><div class="kn-ds"><?php foreach (array('web', 'fb', 'oa') as $x) $card($x); ?></div></div>
<div class="kn-day" aria-hidden="true"><svg viewBox="0 0 100 300" preserveAspectRatio="none"><?php foreach (array('web' => 50, 'fb' => 150, 'oa' => 250) as $x => $y) echo $line($list[$x][2], "M0 {$y}C55 {$y} 45 150 100 150"); ?></svg></div>
<div class="kn-col"><h2>Về chung</h2><a class="kn-hop" href="<?php echo esc_url(admin_url('admin.php?page=hpb-ai-dashboard')); ?>"><svg width="46" height="46" viewBox="0 0 46 46" fill="none" stroke="#fff" stroke-width="2.600" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M6 25l6-15h22l6 15v11a3 3 0 0 1-3 3H9a3 3 0 0 1-3-3z"/><path d="M6 25h10l2.500 5h9l2.500-5h10"/></svg><b>Hộp thư</b><span>AI trả lời trước, bạn vào lúc nào cũng được</span><em>Mở hộp thư</em></a></div>
<div class="kn-day" aria-hidden="true"><svg viewBox="0 0 100 300" preserveAspectRatio="none"><?php foreach (array('tg' => 75, 'zalo' => 225) as $x => $y) echo $line($list[$x][2], "M0 150C55 150 45 {$y} 100 {$y}"); ?></svg></div>
<div class="kn-col"><h2>Báo cho bạn</h2><div class="kn-ds"><?php foreach (array('tg', 'zalo') as $x) $card($x); ?></div></div></div>
<section class="kn-cai" id="cai"><header class="kn-dau"><?php echo hpb_kn_logo($k, 52); ?><div><h2><?php echo esc_html($list[$k][0]); ?></h2><p><?php echo esc_html(array('web' => 'Khách nhắn ngay trên website.', 'fb' => 'Khách nhắn fanpage, AI trả lời ngay trong Messenger.', 'oa' => 'Khách nhắn Official Account, AI trả lời ngay trong Zalo.', 'tg' => 'Tin khách báo về Telegram, trả lời ngay tại đó.', 'zalo' => 'Tin khách báo về Zalo của bạn, nhắn lại cho bot là khách nhận được.')[$k]); ?></p></div><?php hpb_kn_switch($k); ?></header>
<?php if ($list[$k][3] === 'Đang tạm tắt') echo '<p class="kn-nghi">' . esc_html(array('fb' => 'Messenger đang tạm tắt. Khách nhắn fanpage thì tin chỉ nằm trong hộp thư của Facebook.', 'oa' => 'Zalo OA đang tạm tắt. Khách nhắn OA thì tin chỉ nằm trong trang quản trị OA.', 'tg' => 'Telegram đang tạm tắt. Tin khách vẫn vào Hộp thư.', 'zalo' => 'Zalo đang tạm tắt. Tin khách vẫn vào Hộp thư.')[$k] ?? '') . '</p>'; ?>
<div class="kn-than"><?php hpb_kn_panel($k); ?></div></section>
<dialog class="kn-hoi"><p></p><div class="kn-row"><button type="button" class="kn-b" data-thoi>Để sau</button><button type="button" class="kn-b x" data-go>Gỡ kết nối</button></div></dialog>
<script>(function(){var d=document.querySelector('.kn-hoi'),f=null;document.querySelector('.kn').addEventListener('submit',function(e){var b=e.target.querySelector('[data-hoi]');if(!b)return;e.preventDefault();f=e.target;d.querySelector('p').textContent=b.dataset.hoi;d.showModal()});d.querySelector('[data-thoi]').onclick=function(){d.close()};d.querySelector('[data-go]').onclick=function(){if(f)f.submit()}})();
document.querySelector('.kn').addEventListener('click',function(e){var b=e.target.closest('[data-chep]');if(!b)return;navigator.clipboard.writeText(b.dataset.chep).then(function(){b.textContent='Đã chép';setTimeout(function(){b.textContent='Chép'},1300)})});document.querySelectorAll('.kn-day path.chay').forEach(function(p){p.setAttribute('pathLength','100')});</script></div>
<?php }
