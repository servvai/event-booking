<?php
/**
 * Plugin Name: ServvAI Event Booking
 * Plugin URI: https://servv.ai/event-booking/
 * Description: Easily manage event bookings and schedules for both online and in-person experiences, powered by smart AI features.
 * Version: 1.0.0
 * Author: Servv Inc.
 * Author URI: https://servv.ai/
 * License: GPL2
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const SERVV_PLUGIN_SLUG = 'servvai-event-booking';
const SERVV_EVENT_POST_TYPE = 'servv_event';

require_once __DIR__ . '/vendor-prefixed/autoload.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/api.php';

add_action('servv_plugin_delayed_install', 'servv_plugin_make_delayed_install');
register_activation_hook(__FILE__, 'servv_plugin_activate');
register_deactivation_hook(__FILE__, 'servv_plugin_deactivate');

function servv_plugin_get_config($key) {
    $defaults = require __DIR__ . '/config.php';
    $dbSettings = get_option('servv_plugin_settings', []);
    $config = array_merge($defaults, $dbSettings);
    return $config[$key] ?? null;
}
define('SERVV_PLUGIN_VERSION', '1.0.0');

// ─────────────────────────────────────────────────────────────────────────────
// Block Editor Registration + Editor Script Localization
// ─────────────────────────────────────────────────────────────────────────────

function servv_plugin_block_init() {
    $block = register_block_type_from_metadata(__DIR__ . '/build');

    $script_handle = $block->editor_script_handles[0] ?? null;
    if ($script_handle) {
        wp_localize_script(
            $script_handle,
            'servvData',
            [
                'servv_plugin_mode' => servv_plugin_get_config('servv_plugin_mode'),
                'nonce'             => wp_create_nonce("wp_rest"),
                'ajaxUrl'           => admin_url('admin-ajax.php'),
                'restUrl'           => esc_url_raw(rest_url())
            ]
        );
    }
}
add_action('init', 'servv_plugin_block_init');

// ─────────────────────────────────────────────────────────────────────────────
// Frontend View Script Localization
// ─────────────────────────────────────────────────────────────────────────────

add_action('wp_enqueue_scripts', 'servv_localize_view_script');
function servv_localize_view_script() {
    $json = file_get_contents(plugin_dir_path(__FILE__) . 'build/block.json');
    $block_metadata = json_decode($json, true);

    $handle = $block_metadata['viewScriptHandle'] ?? 'create-block-servv-plugin-view-script';

    if (wp_script_is($handle, 'enqueued')) {
        wp_localize_script($handle, 'servvData', [
            'ajaxUrl'            => admin_url('admin-ajax.php'),
            'security'           => wp_create_nonce('payment_nonce'),
            'servv_plugin_mode'  => servv_plugin_get_config('servv_plugin_mode'),
        ]);
    }
}


// ─────────────────────────────────────────────────────────────────────────────
// Stripe Script
// ─────────────────────────────────────────────────────────────────────────────

function servv_enqueue_stripe_scripts() {
    wp_register_script('servv-plugin-frontend', '', [],   SERVV_PLUGIN_VERSION, true);
    wp_enqueue_script('servv-plugin-frontend');

    wp_localize_script('servv-plugin-frontend', 'servvData', [
        'ajaxUrl'  => admin_url('admin-ajax.php'),
        'security' => wp_create_nonce('payment_nonce'),
    ]);
}
add_action('wp_enqueue_scripts', 'servv_enqueue_stripe_scripts');

// ─────────────────────────────────────────────────────────────────────────────
// Frontend Shortcode Rendering
// ─────────────────────────────────────────────────────────────────────────────

add_filter('the_content', 'servv_add_event_purchase_form');
add_shortcode('servv_event_purchase_form', 'servv_render_event_purchase_form');

function servv_add_event_purchase_form($content) {
    $servvEventId = get_post_meta(get_the_ID(), 'servv_event_id', true);
    if (!empty($servvEventId)) {
        $content .= do_shortcode('[servv_event_purchase_form id="' . get_the_ID() . '"]');
    }
    return $content;
}

function servv_render_event_purchase_form($atts) {
    $atts = shortcode_atts(['id' => 0], $atts);
    ob_start();
    ?>
    <div id="checkout-element"></div>
    <input type="hidden" id="post-id" value="<?php echo esc_attr($atts['id']); ?>">
    <?php
    return ob_get_clean();
}

// ─────────────────────────────────────────────────────────────────────────────
// Admin App (React) + Localization
// ─────────────────────────────────────────────────────────────────────────────

add_action('admin_menu', 'servv_add_admin_page');
add_action('admin_enqueue_scripts', 'servv_admin_enqueue_scripts');

function servv_add_admin_page() {
    add_menu_page('ServvAI', 'ServvAI Event Booking', 'manage_options', SERVV_PLUGIN_SLUG, 'servv_render_admin_page');
    
    add_submenu_page(SERVV_PLUGIN_SLUG, 'Zoom Integration', '.', 'manage_options', 'servv-plugin-zoom-confirm-page', 'servv_plugin_zoom_confirm');
    add_submenu_page(SERVV_PLUGIN_SLUG, 'Calendar Integration', '.', 'manage_options', 'servv-plugin-calendar-confirm-page', 'servv_plugin_calendar_confirm');
    add_submenu_page(SERVV_PLUGIN_SLUG, 'Gmail Integration', '.', 'manage_options', 'servv-plugin-gmail-confirm-page', 'servv_plugin_gmail_confirm');
    add_submenu_page(SERVV_PLUGIN_SLUG, 'Stripe Integration', '.', 'manage_options', 'servv-plugin-stripe-confirm-page', 'servv_plugin_stripe_confirm');
    wp_enqueue_style(
    'servv-admin-style',
    plugins_url('admin.css', __FILE__), // directly in same folder as this PHP file
    [],
    SERVV_PLUGIN_VERSION
);
}

function servv_render_admin_page() {
    echo '<div id="servv-wrap"></div>';
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- no nonce check in servv_admin_enqueue_scripts
function servv_admin_enqueue_scripts() {
    if (!isset($_GET['page'])) return;

    $page = sanitize_text_field(wp_unslash($_GET['page']));
    if ($page !== SERVV_PLUGIN_SLUG && $page !== 'events') return;

    $asset_file = include plugin_dir_path(__FILE__) . 'build/admin.asset.php';

    wp_enqueue_script(
        SERVV_PLUGIN_SLUG,
        plugins_url('build/admin.js', __FILE__),
        $asset_file['dependencies'],
        SERVV_PLUGIN_VERSION,
        true
    );

    wp_enqueue_style(
        'servv-styles',
        plugins_url('build-assets/index.css', __FILE__),
        [],
        SERVV_PLUGIN_VERSION
    );

    wp_localize_script(SERVV_PLUGIN_SLUG, 'servvData', [
        'page'              => $page,
        'nonce'             => wp_create_nonce("wp_rest"),
        'stripePublicKey'   => get_option('servv_stripe_public_key'),
        'stripeAccountId'   => get_option('servv_stripe_account_id'),
        'shopify_app'       => servv_plugin_get_config('shopify_app_url'),
        'servv_plugin_mode' => servv_plugin_get_config('servv_plugin_mode'),
        'postUrl'           => admin_url('post.php'),
        'adminUrl'          => admin_url('admin.php')
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────
// Widget Vue.js Integration + Shortcode
// ─────────────────────────────────────────────────────────────────────────────

add_action('wp_enqueue_scripts', 'servv_load_vue_scripts');
add_shortcode('servvai', 'servv_widget_shortcode');

function servv_load_vue_scripts() {
    $plugin_base_url = plugin_dir_url(__FILE__) . 'widget/dist/';

    wp_enqueue_script('servv_widget', $plugin_base_url . 'js/servv-widget.js', [], SERVV_PLUGIN_VERSION, true);
    wp_enqueue_style('servv_widget', $plugin_base_url . 'css/servv-widget.css', [], SERVV_PLUGIN_VERSION);

    wp_localize_script('servv_widget', 'servvAjax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce("payment_nonce"),
        'assets_url' => $plugin_base_url
    ]);
}

function servv_widget_shortcode($atts) {
    $atts = shortcode_atts([
        'button-background'      => 'purple',
        'button-hover-background'=> '#f08e56',
        'widget-background'      => '#fff',
        'event-date-color'       => '#000',
        'event-title-color'      => '#000',
        'text-color'             => '#000',
        'border-color'           => '#d0d1d6',
        'icon-color'             => 'orange'
    ], $atts);

    $style = '--servv-button-background: ' . esc_attr($atts['button-background']) . ';'
           . '--servv-button-hover: ' . esc_attr($atts['button-hover-background']) . ';'
           . '--servv-widget-background: ' . esc_attr($atts['widget-background']) . ';'
           . '--servv-event-date: ' . esc_attr($atts['event-date-color']) . ';'
           . '--servv-event-title: ' . esc_attr($atts['event-title-color']) . ';'
           . '--servv-text: ' . esc_attr($atts['text-color']) . ';'
           . '--servv-border: ' . esc_attr($atts['border-color']) . ';'
           . '--servv-icon: ' . esc_attr($atts['icon-color']) . ';';

    return '<div id="widget-wrapper" style="' . $style . '"><div id="servv-widget"></div></div>';
}
