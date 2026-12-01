<?php
/** Domestic cashier handoff. WooCommerce has already validated the order key. */
defined('ABSPATH') || exit;
?>
<section class="sscn-payment-card" aria-labelledby="sscn-payment-heading">
<p class="sscn-payment-brand">索克派 SockSpecs</p>
<h1 id="sscn-payment-heading">订单付款</h1>
<p>应付金额 <strong class="sscn-payment-amount"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></strong></p>
<p><?php echo esc_html('订单 #' . $order->get_order_number() . ' · ' . $order->get_item_count() . ' 双 · ' . $order->get_payment_method_title()); ?></p>
<?php do_action('woocommerce_receipt_' . $order->get_payment_method(), $order->get_id()); ?>
<div class="sscn-payment-result" data-payment-result>
<h2>查看付款结果</h2>
<p role="status" aria-live="polite" data-payment-result-message>已完成付款？点击下方按钮查看结果。</p>
<button type="button" class="button" data-payment-query hidden>查询支付结果</button>
<noscript><p><a href="<?php echo esc_url($order->get_checkout_payment_url(true)); ?>">刷新付款状态</a></p></noscript>
</div>
<p class="sscn-payment-help"><a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">返回我的订单</a><?php if (function_exists('sscn_support_page_url') && sscn_support_page_url()) : ?> · <a href="<?php echo esc_url(sscn_support_page_url()); ?>">联系客服</a><?php endif; ?></p>
</section>
