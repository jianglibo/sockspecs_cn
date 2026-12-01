<?php
/** Remove the redundant selection entry from the domestic primary menu only. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') || home_url() !== 'https://sockspecs.cn') { throw new RuntimeException('Domestic administrator CLI only.'); }
$page = get_page_by_path('choose-socks');
$menu = (get_theme_mod('nav_menu_locations') ?: [])['primary'] ?? 0;
if (!$page || !$menu) { throw new RuntimeException('Selection page or primary menu missing.'); }
$removed = 0;
foreach (wp_get_nav_menu_items($menu) ?: [] as $item) {
    if ($item->type !== 'post_type' || $item->object !== 'page' || (int)$item->object_id !== (int)$page->ID) { continue; }
    add_option('sscn_selection_menu_before_removal_' . $item->ID, (array)$item, '', false);
    if (!wp_delete_post($item->ID, true)) { throw new RuntimeException('Menu removal failed.'); }
    $removed++;
}
foreach (wp_get_nav_menu_items($menu) ?: [] as $item) {
    if ($item->object === 'page' && (int)$item->object_id === (int)$page->ID) { throw new RuntimeException('Selection menu item remains.'); }
}
WP_CLI::success('Removed ' . $removed . ' primary menu entry; selection page and shopping behavior preserved.');
