<?php
/** Customer-only discovery of orders that WooCommerce still allows to be paid. */
namespace SockSpecsCN\Orders;
defined('ABSPATH') || exit;

function pending(): array {
    $id = get_current_user_id();
    if (!$id) return [];
    $orders = wc_get_orders(['customer_id' => $id, 'type' => 'shop_order', 'status' => ['pending', 'failed'], 'limit' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    $orders = array_values(array_filter($orders, static fn($order) => (int)$order->get_customer_id() === $id && $order->needs_payment()));
    usort($orders, static fn($a, $b) => ($b->get_date_created()->getTimestamp() <=> $a->get_date_created()->getTimestamp()) ?: ($b->get_id() <=> $a->get_id()));
    return $orders;
}
function pending_filter(): bool { return isset($_GET['sscn_pending']) && $_GET['sscn_pending'] === '1'; }
function orders_url(bool $pending = false): string {
    $url = remove_query_arg('sscn_pending', wc_get_account_endpoint_url('orders'));
    return $pending ? add_query_arg('sscn_pending', '1', $url) : $url;
}
function can_view($order): bool {
    if (!$order) return false;
    if ($order->get_customer_id()) return get_current_user_id() > 0 && (int)$order->get_customer_id() === get_current_user_id();
    $key = isset($_GET['key']) && is_string($_GET['key']) ? wp_unslash($_GET['key']) : '';
    return $key !== '' && hash_equals($order->get_order_key(), $key);
}
function card($order, string $heading, bool $more = false): string {
    if (!can_view($order) || !$order->needs_payment()) return '';
    $view = $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
    $html = '<section class="sscn-pending-order" aria-label="待付款订单"><h2>' . esc_html($heading) . '</h2><p>订单 #' . esc_html($order->get_order_number()) . ' · ' . wp_kses_post($order->get_formatted_order_total()) . '</p><div class="sscn-pending-actions"><a class="button" href="' . esc_url($order->get_checkout_payment_url()) . '">继续付款</a><a href="' . esc_url($view) . '">查看订单</a>';
    if ($more) $html .= '<a href="' . esc_url(orders_url(true)) . '">查看全部待付款订单</a>';
    return $html . '</div></section>';
}
function summary(): string {
    $orders = pending();
    return $orders ? card($orders[0], count($orders) > 1 ? '您有 ' . count($orders) . ' 笔待付款订单' : '您有一笔待付款订单', count($orders) > 1) : '';
}
add_action('woocommerce_account_dashboard', static function (): void { echo summary(); }, 5);
function cart_notice(): void {
    static $rendered = false;
    if ($rendered) return;
    $rendered = true; echo summary();
}
add_action('woocommerce_before_cart', __NAMESPACE__ . '\\cart_notice', 5);
add_action('woocommerce_cart_is_empty', __NAMESPACE__ . '\\cart_notice', 5);
add_filter('render_block_woocommerce/cart', static function ($html) { ob_start(); cart_notice(); return ob_get_clean() . $html; });
add_action('woocommerce_before_thankyou', static function ($id): void {
    $order = wc_get_order($id);
    // Failed orders already have WooCommerce's native retry actions.
    if ($order && $order->has_status('pending')) echo card($order, '订单尚未支付');
}, 5);
add_filter('woocommerce_thankyou_order_received_text', static function ($text, $order) { return $order && can_view($order) && $order->needs_payment() ? '' : $text; }, 20, 2);
add_filter('woocommerce_thankyou_order_received_title', static function ($text, $order) { return $order && can_view($order) && $order->has_status('pending') && $order->needs_payment() ? '' : $text; }, 20, 2);
add_filter('woocommerce_thankyou_order_failed_text', static function ($text, $order) { return can_view($order) && $order->needs_payment() ? '订单尚未支付，请继续付款或查看订单详情。' : $text; }, 20, 2);
// Keep native order tables, pagination and payment authorization.
add_filter('woocommerce_my_account_my_orders_query', static function ($query) {
    if (!pending_filter() || !is_user_logged_in()) return $query;
    $query['customer'] = get_current_user_id();
    $query['post__in'] = array_map(static fn($order) => $order->get_id(), pending()) ?: [0];
    $query['status'] = ['pending', 'failed'];
    return $query;
});
add_filter('woocommerce_get_endpoint_url', static function ($url, $endpoint) {
    return $endpoint === 'orders' && pending_filter() ? add_query_arg('sscn_pending', '1', $url) : $url;
}, 20, 2);
add_action('woocommerce_before_account_orders', static function (): void {
    echo '<nav class="sscn-order-filters" aria-label="订单筛选"><a href="' . esc_url(orders_url()) . '"' . (!pending_filter() ? ' aria-current="page"' : '') . '>全部订单</a><a href="' . esc_url(orders_url(true)) . '"' . (pending_filter() ? ' aria-current="page"' : '') . '>待付款订单</a></nav>';
});
