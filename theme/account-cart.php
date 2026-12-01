<?php
/** Visible customer state and cart navigation for both classic and Blocks carts. */
defined('ABSPATH') || exit;

function sscn_header_cart(): string {
    if (!function_exists('WC') || !function_exists('wc_get_cart_url')) { return ''; }
    $count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
    return '<a class="sscn-header-cart" href="' . esc_url(wc_get_cart_url()) . '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 3h2l3 12h11l2-9H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg><span>购物车</span><span class="sscn-cart-count">' . esc_html((string)$count) . ' 双</span></a>';
}
function sscn_header_account_cart(): void {
    if (!function_exists('wc_get_page_permalink')) { return; }
    echo '<nav class="sscn-header-tools" aria-label="账户与购物车">';
    $url = wc_get_page_permalink('myaccount');
    if (is_user_logged_in()) {
        $count = function_exists('SockSpecsCN\\Orders\\pending') ? count(\SockSpecsCN\Orders\pending()) : 0;
        echo '<details class="sscn-account-dropdown"><summary>我的账户' . ($count ? '<span class="sscn-pending-count" aria-label="' . esc_attr((string)$count) . '笔待付款订单">' . esc_html((string)$count) . '</span>' : '') . '<span aria-hidden="true">⌄</span></summary><ul class="sscn-account-links">';
        echo '<li><a href="' . esc_url(wc_get_account_endpoint_url('orders')) . '">我的订单</a>';
        if ($count) echo '<a class="sscn-menu-pending" href="' . esc_url(\SockSpecsCN\Orders\orders_url(true)) . '">待付款 ' . esc_html((string)$count) . '</a>';
        echo '</li>';
        $links = ['登录与绑定' => add_query_arg('sscn-bindings', '1', $url), '收货地址' => wc_get_account_endpoint_url('edit-address'), '账户详情' => wc_get_account_endpoint_url('edit-account')];
        foreach ($links as $label => $href) echo '<li><a href="' . esc_url($href) . '">' . esc_html($label) . '</a></li>';
        echo '<li class="sscn-menu-logout"><a href="' . esc_url(wc_logout_url(home_url('/'))) . '">退出登录</a></li></ul></details>';
    } else {
        echo '<a class="sscn-header-account" href="' . esc_url($url) . '">登录 / 注册</a>';
    }
    echo sscn_header_cart(); // Escaped by the renderer.
    echo '</nav>';
}
add_filter('wp_nav_menu_objects', static function ($items, $args) {
    if (($args->theme_location ?? '') !== 'primary' || !function_exists('wc_get_page_id')) { return $items; }
    $ids = [wc_get_page_id('myaccount'), wc_get_page_id('cart')];
    return array_filter($items, static fn($item) => !($item->type === 'post_type' && in_array((int)$item->object_id, $ids, true)));
}, 10, 2);
add_filter('woocommerce_add_to_cart_fragments', static function ($fragments) {
    $fragments['a.sscn-header-cart'] = sscn_header_cart();
    return $fragments;
});
add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('WC')) { return; }
    $deps = ['wc-cart-fragments', 'wp-data'];
    if ((is_cart() || is_checkout()) && wp_script_is('wc-blocks-data-store', 'registered')) { $deps[] = 'wc-blocks-data-store'; }
    wp_enqueue_script('sscn-header-cart', get_theme_file_uri('assets/header-cart.js'), $deps, '1.1.0', true);
});

/** Prominent shortcut for actual linked supplier members, not ordinary shoppers. */
function sscn_supplier_entry(): void {
    if (!is_user_logged_in() || !function_exists('SockSpecsCN\\Supply\\suppliers_for_user')) return;
    $user = get_current_user_id();
    foreach (\SockSpecsCN\Supply\suppliers_for_user() as $supplier) {
        if (get_post_meta($supplier, '_sscn_supply_enabled', true) !== 'yes' || !in_array($user, array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_users', true)), true)) continue;
        echo '<aside class="sscn-supplier-entry" aria-label="供货工作台入口"><div class="wrap sscn-supplier-entry-inner"><span>供应商入口</span><a class="sscn-button" href="' . esc_url(\SockSpecsCN\Supply\url()) . '">进入供货工作台 <span aria-hidden="true">→</span></a></div></aside>';
        break;
    }
}
