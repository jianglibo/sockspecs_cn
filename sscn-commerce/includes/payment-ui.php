<?php
/** Focused receipt screen; signed payment requests remain owned by the gateways. */
namespace SockSpecsCN\Commerce;
defined('ABSPATH') || exit;

function payment_receipt_order(): ?\WC_Order {
    if (!function_exists('is_wc_endpoint_url') || !is_wc_endpoint_url('order-pay') || isset($_GET['pay_for_order'])) { return null; }
    $order = wc_get_order(absint(get_query_var('order-pay')));
    $key = isset($_GET['key']) && is_string($_GET['key']) ? wp_unslash($_GET['key']) : '';
    return $order && $key !== '' && hash_equals($order->get_order_key(), $key) && $order->needs_payment() &&
        in_array($order->get_payment_method(), ['sscn_alipay', 'sscn_wechat'], true) ? $order : null;
}

add_filter('body_class', static function (array $classes): array {
    if (payment_receipt_order()) { $classes[] = 'sscn-payment-page'; }
    return $classes;
});
add_action('wp_enqueue_scripts', static function (): void {
    if (!payment_receipt_order()) { return; }
    wp_enqueue_style('sscn-payment-ui', plugins_url('../assets/payment-ui.css', __FILE__), [], '1.0.1');
    wp_enqueue_script('sscn-payment-ui', plugins_url('../assets/payment-ui.js', __FILE__), [], '1.0.2', true);
});
add_filter('wc_get_template', static function ($template, $name, $args) {
    if ($name === 'checkout/order-receipt.php' && payment_receipt_order()) {
        return dirname(__DIR__) . '/templates/order-receipt.php';
    }
    return $template;
}, 10, 3);

/** Strip only the known SDK auto-submit, keeping every signed field unchanged. */
function alipay_handoff_form(string $html): string {
    $script = "<script>document.forms['alipaysubmit'].submit();</script>";
    $submit = "<input type='submit' value='ok' style='display:none;'>";
    if (substr_count($html, $script) !== 1 || substr_count($html, $submit) !== 1) {
        throw new \RuntimeException('Unexpected Alipay SDK form');
    }
    return str_replace([$script, $submit], ['', '<button type="submit" class="button" data-payment-continue>继续前往支付宝</button>'], $html);
}

function handoff_intro(string $provider): void {
    echo '<div class="sscn-payment-handoff" data-payment-handoff data-provider="' . esc_attr($provider) . '">'
        . '<span class="sscn-payment-spinner" aria-hidden="true"></span>'
        . '<h2 data-payment-title>正在前往' . esc_html($provider) . '</h2>'
        . '<p role="status" aria-live="polite" data-payment-message>请稍候，支付页面即将打开。</p>'
        . '<p>若未自动跳转，请点击下方按钮继续支付。</p>'
        . '<noscript><p>请点击下方按钮打开支付页面。</p></noscript>';
}
