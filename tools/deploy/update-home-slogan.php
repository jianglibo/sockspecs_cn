<?php
/** Replace only approved homepage copy; retain photography, links and other content. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') ||
    (wp_get_environment_type() !== 'local' && home_url() !== 'https://sockspecs.cn')) throw new RuntimeException('Domestic staff CLI only');
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) throw new RuntimeException('Use apply or verify');
$page = get_post((int)get_option('page_on_front'));
if (!$page || $page->post_name !== 'home' || $page->post_status !== 'publish') throw new RuntimeException('Published homepage missing');
$changes = [
    '<p class="eyebrow">索克派 / 看懂一双袜子</p>' => '<p class="eyebrow">索克派 / SOCKSPECS</p>',
    '<h1 id="sscn-home-title">袜子的差别，<br>就在这些细节里。</h1>' => '<h1 id="sscn-home-title">看见真正的<br>中国制造</h1>',
    '<p class="sscn-photo-lead">平整的织面，还是局部加厚的袜底？看清材料与结构，再按常穿的鞋和日常活动，选适合自己的一双。</p>' => '<p class="sscn-photo-lead">只要给予合理的价格，中国制造绝不会让你失望。</p>',
    '<h2 id="sscn-details-title">看织面，也看加厚的位置。</h2>' => '<h2 id="sscn-details-title">袜子的差别，就在这些细节里。</h2>',
];
$body = $page->post_content;
foreach ($changes as $old => $new) {
    if (substr_count($body, $new) === 1 && !str_contains($body, $old)) continue;
    if (substr_count($body, $old) !== 1 || str_contains($body, $new)) throw new RuntimeException('Homepage copy changed; inspect before updating');
    $body = str_replace($old, $new, $body);
}
if ($mode === 'apply' && $body !== $page->post_content) {
    add_option('sscn_home_before_slogan_20261031', ['id'=>$page->ID, 'content'=>$page->post_content], '', false);
    $result = wp_update_post(wp_slash(['ID'=>$page->ID, 'post_content'=>$body]), true);
    if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
}
if (get_post($page->ID)->post_content !== $body) throw new RuntimeException('Homepage slogan not applied');
WP_CLI::success('Homepage slogan verified: ' . home_url('/'));
