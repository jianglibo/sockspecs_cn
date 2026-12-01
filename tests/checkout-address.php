<?php
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local only');
function ca_ok($value, string $message): void { if (!$value) throw new RuntimeException($message); echo "PASS $message\n"; }
class SSCN_Address_Validation_Probe extends \Automattic\WooCommerce\StoreApi\Utilities\OrderController {
    public function check($order, $type): WP_Error { $errors = new WP_Error(); $this->validate_address_fields($order, $type, $errors); return $errors; }
}
ca_ok(get_option('woocommerce_checkout_phone_field') === 'required', 'native checkout phone setting required');
$address = ['first_name'=>'测试', 'last_name'=>'用户', 'country'=>'CN', 'state'=>'CN12', 'city'=>'宁波市奉化区', 'address_1'=>'广济公寓5幢2单元', 'address_2'=>'404室', 'postcode'=>'315500', 'email'=>'test@example.invalid'];
$formatted = WC()->countries->get_formatted_address($address, '\n');
ca_ok(strpos($formatted, $address['address_1']) < strpos($formatted, '404室'), 'building precedes room in formatted address');
ca_ok(str_contains($formatted, '浙江宁波市奉化区广济公寓5幢2单元404室'), 'Chinese address ordered from province to room');
$formats = WC()->countries->get_address_formats();
ca_ok(strpos($formats['CN'], '{address_1}') < strpos($formats['CN'], '{address_2}'), 'Checkout Blocks country format has correct line order');
ca_ok(str_contains($formats['US'], '{address_1}'), 'other country formats remain available');
$probe = new SSCN_Address_Validation_Probe();
foreach (['billing', 'shipping'] as $type) {
    $fields = WC()->countries->get_address_fields('CN', $type . '_');
    ca_ok(!empty($fields[$type . '_phone']['required']), "$type phone is visibly required");
    ca_ok(empty($fields[$type . '_address_2']['required']), "$type supplemental room line remains optional");
    $order = new WC_Order(); // Unsaved object: no orders, mail or payment requests created.
    $order->set_address($address, $type);
    $errors = $probe->check($order, $type);
    ca_ok(in_array('phone', $errors->get_all_error_data($type), true), "$type missing phone rejected server-side");
    $order->{"set_{$type}_phone"}('13800000000');
    ca_ok(!$probe->check($order, $type)->has_errors(), "$type complete address accepted");
}
