<?php
/** Create the domestic pricing explanation, without changing product prices or costs. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') ||
    (wp_get_environment_type() !== 'local' && home_url() !== 'https://sockspecs.cn')) throw new RuntimeException('Domestic staff CLI only');
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) throw new RuntimeException('Use apply or verify');
$body = file_get_contents(__DIR__ . '/content/pricing.html');
$page = get_page_by_path('pricing');
if ($mode === 'apply' && !$page) {
    $id = wp_insert_post(wp_slash(['post_type'=>'page', 'post_status'=>'publish', 'post_name'=>'pricing', 'post_title'=>'我们的定价', 'post_content'=>$body]), true);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    $page = get_post($id);
}
if (!$page || $page->post_status !== 'publish' || $page->post_content !== $body) throw new RuntimeException('Pricing page missing or existing content differs; inspect before overwriting');
WP_CLI::success('Pricing explanation: ' . get_permalink($page));
