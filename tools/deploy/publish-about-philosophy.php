<?php
/** Publish the approved About copy without changing other pages or store settings. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') ||
    (wp_get_environment_type() !== 'local' && home_url() !== 'https://sockspecs.cn')) throw new RuntimeException('Domestic staff CLI only');
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) throw new RuntimeException('Use apply or verify');
$page = get_page_by_path('about');
if (!$page || $page->post_status !== 'publish') throw new RuntimeException('Published About page missing');
$body = file_get_contents(__DIR__ . '/content/about.html');
if (!$body || !str_contains($body, 'hello@sockspecs.cn') || !str_contains($body, '杭州源界星图科技有限公司')) throw new RuntimeException('Incomplete copy');
if ($mode === 'apply' && $page->post_content !== $body) {
    $expected = wp_get_environment_type() === 'local' ? '4152d1cffbdd335478bef700c3c851b23af325869e1c512691431eeb02aaa223' : '692adedb193262128e3abdb027b04ad9d9d275a473858ea5f080a63ecaf74551';
    if (hash('sha256', $page->post_content) !== $expected) throw new RuntimeException('About content changed since review; inspect before replacing');
    add_option('sscn_about_before_20261031', ['id'=>$page->ID, 'content'=>$page->post_content, 'title'=>$page->post_title], '', false);
    $result = wp_update_post(wp_slash(['ID'=>$page->ID, 'post_content'=>$body]), true);
    if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
}
$updated = get_post($page->ID);
if ($updated->post_content !== $body || $updated->post_status !== 'publish' || $updated->post_title !== $page->post_title) throw new RuntimeException('About verification failed');
WP_CLI::success('About page updated: ' . get_permalink($page));
