<?php
/** Publish the domestic policy and its privacy-preserving settings. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' ||
    !current_user_can('manage_options') || !in_array(home_url(), ['http://127.0.0.1:8089', 'https://sockspecs.cn'], true)) {
    throw new RuntimeException('Domestic staff CLI only');
}
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) { throw new RuntimeException('Use apply or verify'); }
$id = (int) get_option('wp_page_for_privacy_policy');
$post = get_post($id);
if (!$post || $post->post_type !== 'page') { throw new RuntimeException('Existing privacy page required'); }
$support = function_exists('sscn_support_page_url') ? sscn_support_page_url() : '';
if (!$support || !shortcode_exists('sscn_privacy_choices') || !class_exists('WpMatomo')) {
    throw new RuntimeException('Deploy privacy code and customer support first');
}
$source = file_get_contents(__DIR__ . '/content/privacy-policy.html');
if (!$source || !str_contains($source, '{{SUPPORT_URL}}')) { throw new RuntimeException('Missing policy source'); }
$body = str_replace('{{SUPPORT_URL}}', esc_url($support), $source);
$options = [
    'show_avatars' => '0',
    'woocommerce_registration_privacy_policy_text' => '我们使用您提供的联系方式完成账户注册和安全验证，详见[privacy_policy]。',
    'woocommerce_checkout_privacy_policy_text' => '我们使用收货信息处理订单、配送和售后，详见[privacy_policy]。',
];
$analytics = [
    'track_mode' => 'default', 'track_noscript' => false, 'track_feed' => false,
    'disable_cookies' => true, 'track_user_id' => 'disabled',
    'track_ecommerce' => false, 'track_search' => false, 'track_admin' => false,
];
if ($mode === 'apply') {
    if (!get_option('sscn_privacy_before_20261028')) {
        $before = [];
        foreach ($options as $name => $value) { $before[$name] = get_option($name); }
        add_option('sscn_privacy_before_20261028', [
            'post' => get_post($id, ARRAY_A), 'options' => $before,
            'matomo' => get_option(\WpMatomo\Settings::OPTION_GLOBAL),
        ], '', false);
    }
    $result = wp_update_post(wp_slash([
        'ID' => $id, 'post_title' => '隐私政策', 'post_content' => $body,
        'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed',
    ]), true);
    if (is_wp_error($result)) { throw new RuntimeException($result->get_error_message()); }
    foreach ($options as $name => $value) { update_option($name, $value); }
    \WpMatomo::$settings->apply_tracking_related_changes($analytics);
}
$post = get_post($id);
if ($post->post_status !== 'publish' || $post->post_content !== $body || !get_privacy_policy_url()) {
    throw new RuntimeException('Policy verification failed');
}
foreach ($options as $name => $value) {
    if (get_option($name) !== $value) { throw new RuntimeException('Unexpected setting: ' . $name); }
}
foreach ($analytics as $name => $value) {
    if (\WpMatomo::$settings->get_global_option($name) !== $value) { throw new RuntimeException('Unexpected analytics setting: ' . $name); }
}
if (!has_action('wp_head', 'SockSpecsCN\\Privacy\\consent_head') && has_action('wp_head', 'SockSpecsCN\\Privacy\\consent_head') !== 0) {
    throw new RuntimeException('Consent gate missing');
}
if (!str_contains(do_shortcode('[sscn_privacy_choices]'), 'data-privacy-choice')) { throw new RuntimeException('Choices missing'); }
echo wp_json_encode(['status' => 'verified', 'url' => get_privacy_policy_url(), 'avatars' => false,
    'analytics' => 'explicit opt-in', 'visibility_unchanged' => get_option('woocommerce_coming_soon')], JSON_UNESCAPED_UNICODE) . PHP_EOL;
