<?php
/** Remove only the outdated launch notice, preserving all other homepage edits. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') || home_url() !== 'https://sockspecs.cn') { throw new RuntimeException('Domestic staff CLI only'); }
$id = (int)get_option('page_on_front');
$page = get_post($id);
if (!$page) { throw new RuntimeException('Homepage missing'); }
$old = '<p class="sscn-photo-preview">网站预览：可浏览商品和组合选购，支付与配送服务尚未开放。</p>';
if (str_contains($page->post_content, $old)) {
    add_option('sscn_home_before_notice_removal_20261028', $page->post_content, '', false);
    $result = wp_update_post(['ID' => $id, 'post_content' => wp_slash(str_replace($old, '', $page->post_content))], true);
    if (is_wp_error($result)) { throw new RuntimeException($result->get_error_message()); }
}
if (str_contains(get_post($id)->post_content, '支付与配送服务尚未开放')) { throw new RuntimeException('Unexpected notice markup; inspect without replacing page'); }
WP_CLI::success('Obsolete preview notice removed; other homepage content preserved.');
