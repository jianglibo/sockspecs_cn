<?php
/** Native WooCommerce setting only; no identity or customer data changes. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') ||
    (wp_get_environment_type() !== 'local' && home_url() !== 'https://sockspecs.cn')) {
    throw new RuntimeException('Domestic staff CLI only');
}
$mode = $args[0] ?? 'verify';
if (!in_array($mode, ['apply', 'verify'], true)) throw new RuntimeException('Use apply or verify');
if ($mode === 'apply') {
    add_option('sscn_checkout_phone_before_20261030', ['value' => get_option('woocommerce_checkout_phone_field', false)], '', false);
    update_option('woocommerce_checkout_phone_field', 'required');
}
if (get_option('woocommerce_checkout_phone_field') !== 'required') throw new RuntimeException('Checkout phone is not required');
foreach (['billing', 'shipping'] as $type) {
    $fields = WC()->countries->get_address_fields('CN', $type . '_');
    if (empty($fields[$type . '_phone']['required'])) throw new RuntimeException('Phone requirement missing: ' . $type);
}
WP_CLI::success('Checkout contact phone required. No account binding or customer data changed.');
