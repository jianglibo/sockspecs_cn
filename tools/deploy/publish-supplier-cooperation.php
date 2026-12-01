<?php
/** Publish the approved domestic recruitment page; no supplier accounts are created. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') ||
    (wp_get_environment_type() !== 'local' && home_url() !== 'https://sockspecs.cn')) throw new RuntimeException('Domestic staff CLI only');
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) throw new RuntimeException('Use apply or verify');
$slug = 'supplier-cooperation';
$key = 'sscn_supplier_cooperation_page_20261031';
$page = get_page_by_path($slug);
$managed = (int)get_option($key, 0);
if ($page && (int)$page->ID !== $managed) throw new RuntimeException('Existing page needs review before replacing');
$support = function_exists('sscn_support_page_url') ? sscn_support_page_url() : '';
if (!$support) throw new RuntimeException('Customer support page missing');
$body = file_get_contents(__DIR__ . '/content/supplier-cooperation.html');
if (!$body || !str_contains($body, '{{SUPPORT_URL}}')) throw new RuntimeException('Source missing');
$body = str_replace('{{SUPPORT_URL}}', esc_url($support), $body);
$title = '寻找认真做袜子的合作伙伴';
if ($mode === 'apply' && !$page) {
    $id = wp_insert_post(wp_slash(['post_type'=>'page', 'post_status'=>'publish', 'post_name'=>$slug, 'post_title'=>$title,
        'post_content'=>$body, 'comment_status'=>'closed', 'ping_status'=>'closed']), true);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    update_option($key, $id, false);
    $page = get_post($id);
}
if (!$page || $page->post_status !== 'publish' || $page->post_title !== $title || $page->post_content !== $body) throw new RuntimeException('Page differs from approved source; review before updating');
WP_CLI::success('Supplier cooperation page: ' . get_permalink($page));
