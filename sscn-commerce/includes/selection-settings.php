<?php
namespace SockSpecsCN\Commerce;
defined('ABSPATH') || exit;

add_filter('woocommerce_get_sections_products', static function (array $sections): array {
    $sections['sscn_selection'] = '选袜设置';
    return $sections;
});
add_filter('woocommerce_get_settings_products', static function (array $settings, string $section): array {
    if ($section !== 'sscn_selection') return $settings;
    return [
        ['title'=>'选袜设置', 'type'=>'title', 'id'=>'sscn_selection_settings'],
        ['title'=>'最低购买双数', 'id'=>'sscn_selection_minimum', 'type'=>'number', 'default'=>4,
            'custom_attributes'=>['min'=>1, 'max'=>9999, 'step'=>1],
            'desc'=>'同款或不同款合计的最低双数。按单双价格累加；修改后，尚未结账的选袜清单与购物车使用新门槛，已有订单不变。'],
        ['type'=>'sectionend', 'id'=>'sscn_selection_settings'],
    ];
}, 10, 2);
add_filter('woocommerce_admin_settings_sanitize_option_sscn_selection_minimum', static function ($value, $option, $raw) {
    if (!is_scalar($raw) || !preg_match('/^[1-9][0-9]{0,3}$/D', (string)$raw)) {
        \WC_Admin_Settings::add_error('最低购买双数必须是1至9999之间的整数，原设置未更改。');
        return SelectionCart::minimum();
    }
    return (int)$raw;
}, 10, 3);
