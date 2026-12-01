<?php
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') || !in_array(home_url(), ['http://127.0.0.1:8089', 'https://sockspecs.cn'], true)) { throw new RuntimeException('Domestic staff CLI only'); }
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) { throw new RuntimeException('Use apply or verify'); }
$index = get_page_by_path('sock-guides');
$category = get_term_by('slug', 'sock-guides', 'category');
if (!$index || !$category || is_wp_error($category)) { throw new RuntimeException('Guide index or category missing'); }
$slug = 'fiber-percentage';
$post = get_page_by_path($slug, OBJECT, 'post');
$id = (int)get_option('sscn_fiber_guide_20261027', 0);
if ($post && $id !== (int)$post->ID) { throw new RuntimeException('Unmanaged slug collision'); }
$body = file_get_contents(__DIR__ . '/content/fiber-percentage.html');
if (!$body) { throw new RuntimeException('Missing source'); }
$body .= '<p class="sscn-guide-back"><a href="' . esc_url(get_permalink($index->ID)) . '">← 返回选袜指南</a></p>';
$title = '棉和羊毛含量越高，袜子就越好吗？';
if ($mode === 'apply') {
    if (!get_option('sscn_fiber_guide_before_20261027')) { add_option('sscn_fiber_guide_before_20261027', ['index' => get_post($index->ID, ARRAY_A)], '', false); }
    $data = ['post_type'=>'post','post_status'=>'publish','post_name'=>$slug,'post_title'=>$title,'post_content'=>$body,'post_excerpt'=>'了解棉、羊毛与合成纤维各自的特点，选择适合自己的袜子。','comment_status'=>'closed','ping_status'=>'closed'];
    if ($post) { $data['ID'] = $post->ID; }
    $id = wp_insert_post(wp_slash($data), true);
    if (is_wp_error($id)) { throw new RuntimeException($id->get_error_message()); }
    update_option('sscn_fiber_guide_20261027', $id, false);
    wp_set_post_categories($id, [(int)$category->term_id]);
    $link = '<article><h2><a href="' . esc_url(get_permalink($id)) . '">' . esc_html($title) . '</a></h2><p>了解棉、羊毛与合成纤维各自的特点，选择适合自己的袜子。</p></article>';
    if (strpos($index->post_content, $title) === false) {
        $end = '</div><p><a';
        if (substr_count($index->post_content, $end) !== 1) { throw new RuntimeException('Index structure changed; no index updated'); }
        $result = wp_update_post(wp_slash(['ID'=>$index->ID,'post_content'=>str_replace($end, $link . $end, $index->post_content)]), true);
        if (is_wp_error($result)) { throw new RuntimeException($result->get_error_message()); }
    }
}
$post = get_post($id); $index = get_post($index->ID);
if (!$post || $post->post_status !== 'publish' || $post->post_content !== $body || strpos($index->post_content, $title) === false || !has_category((int)$category->term_id, $post)) { throw new RuntimeException('Verification failed'); }
WP_CLI::success('Guide published: ' . get_permalink($id));
