<?php
/**
 * Plugin Name: HPB AI Chatbot
 * Description: Ô chat AI cho website WordPress: trả lời theo kiến thức đã duyệt, mẫu theo ngành, kịch bản dự phòng khi AI lỗi, hộp thư đội ngũ, Messenger, Zalo OA, Telegram và Zalo cá nhân 2 chiều, đẩy khách vào CRM và Google Sheet.
 * Version: 3.9.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: HPB Media
 * Author URI: https://hmarketing.vn
 * Text Domain: hpb-ai-chatbot
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: https://hmarketing.vn/plugin-wordpress/
 */
if (!defined('ABSPATH')) exit;
define('HPB_AI_CHATBOT_VERSION', '3.9.0');
define('HPB_AI_CHATBOT_FILE', __FILE__);
define('HPB_AI_CHATBOT_PATH', plugin_dir_path(__FILE__));
define('HPB_AI_CHATBOT_URL', plugin_dir_url(__FILE__));
foreach (array('settings','db','kb','commercial','guard','industries','telegram','fallback','providers','knowledge','crm','notify','rest','update') as $part) require_once HPB_AI_CHATBOT_PATH.'includes/'.$part.'.php';
require_once HPB_AI_CHATBOT_PATH.'includes/inbox.php';
require_once HPB_AI_CHATBOT_PATH.'includes/tuong-tac.php';
require_once HPB_AI_CHATBOT_PATH.'includes/admin.php';
if (!function_exists('hpb_zb_cfg')) require_once HPB_AI_CHATBOT_PATH.'includes/zalo-bot.php';
if (!function_exists('hpb_so_cfg')) require_once HPB_AI_CHATBOT_PATH.'includes/social.php';
if (!function_exists('hpb_kn_page')) require_once HPB_AI_CHATBOT_PATH.'includes/channels.php';
register_activation_hook(__FILE__, 'hpb_ai_v3_install');
add_action('plugins_loaded', function () { if (get_option('hpb_ai_v3_schema') !== '3.0.0') hpb_ai_v3_install(); });
add_action('init', function () { load_plugin_textdomain('hpb-ai-chatbot', false, dirname(plugin_basename(__FILE__)).'/languages'); });
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook('hpb_ai_jobs'); wp_clear_scheduled_hook('hpb_ai_cleanup'); });
add_action('wp_enqueue_scripts', function () {
    $s=hpb_ai_get_settings(); if (!$s['enabled'] || is_feed()) return;
    $skin=$s['skin']==='classic'?'classic':'messenger';
    wp_enqueue_style('hpb-ai-chat-css', HPB_AI_CHATBOT_URL.'assets/chat.css', array(), HPB_AI_CHATBOT_VERSION);
    // Giao diện kiểu Zalo/Messenger là 1 file CSS riêng nạp sau chat.css; chọn "Cổ điển" trong cài đặt thì không nạp.
    if ($skin==='messenger') wp_enqueue_style('hpb-ai-chat-skin', HPB_AI_CHATBOT_URL.'assets/skin-messenger.css', array('hpb-ai-chat-css'), HPB_AI_CHATBOT_VERSION);
    wp_enqueue_script('hpb-ai-chat-js', HPB_AI_CHATBOT_URL.'assets/chat.js', array(), HPB_AI_CHATBOT_VERSION, true);
    wp_localize_script('hpb-ai-chat-js','hpbAiChatConfig',array('api'=>rest_url('hpb/v1/'),'name'=>$s['bot_name'],'brand'=>$s['brand_name'],'greeting'=>$s['greeting'],'color'=>$s['brand_color'],'phone'=>$s['phone'],'zalo'=>$s['zalo'],'privacy'=>$s['privacy_url'],'language'=>$s['language'],'version'=>HPB_AI_CHATBOT_VERSION,'skin'=>$skin,'prompts'=>hpb_ai_quick_prompts(),'agent'=>hpb_ai_agent_label(),'presence'=>(string)$s['presence_text']));
});
add_action('wp_footer', function () { if (hpb_ai_get_settings()['enabled'] && !is_feed()) include HPB_AI_CHATBOT_PATH.'templates/widget.php'; }, 5);
