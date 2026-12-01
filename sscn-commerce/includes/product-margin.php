<?php
/** Public product gross margin; supplier agreements and settlement entries remain private. */
namespace SockSpecsCN\Margin;
use SockSpecsCN\Supply;
defined('ABSPATH') || exit;

/** Current, tax-inclusive selling price against the agreed tax-inclusive purchase price. */
function percentage($product): ?float {
    if (!$product || !$product->is_type(['simple', 'variation']) || get_woocommerce_currency() !== 'CNY' || $product->get_price() === '') return null;
    $supplier = Supply\supplier_for($product);
    $cost = $supplier ? Supply\agreed_cost($product, $supplier) : null;
    $price = (float) wc_get_price_including_tax($product);
    if ($cost === null || $cost < 0 || !is_finite($price) || $price <= 0) return null;
    return ($price - $cost / 100) / $price * 100;
}
function label($product): string {
    if (!$product) return '';
    if (!$product->is_type('variable')) {
        $value = percentage($product);
        return $value === null ? '' : format($value);
    }
    $values = [];
    foreach ($product->get_visible_children() as $id) {
        $variation = wc_get_product($id);
        if (!$variation || !$variation->variation_is_visible()) continue;
        $value = percentage($variation);
        // Never present a partial set of known margins as the whole product's range.
        if ($value === null) return '';
        $values[] = $value;
    }
    if (!$values) return '';
    $low = format(min($values)); $high = format(max($values));
    return $low === $high ? $low : $low . '–' . $high;
}
function format(float $value): string {
    $rounded = round($value, 1);
    return rtrim(rtrim(number_format($rounded == 0 ? 0 : $rounded, 1, '.', ''), '0'), '.') . '%';
}
function html($product, bool $help = true): string {
    $label = label($product);
    if ($label === '') return '';
    $out = '<span class="sscn-product-margin">毛利率 ' . esc_html($label);
    $page = $help ? get_page_by_path('pricing') : null;
    if ($page && $page->post_status === 'publish') $out .= '<a class="sscn-margin-help" href="' . esc_url(get_permalink($page)) . '" aria-label="了解毛利率和我们的定价"><span aria-hidden="true">?</span></a>';
    return $out . '</span>';
}
add_filter('woocommerce_get_price_html', static function ($html, $product) {
    // Product detail only: catalog prices can be nested inside product links.
    if (is_admin() || !is_product() || !$product || (int) ($product->get_parent_id() ?: $product->get_id()) !== get_queried_object_id()) return $html;
    return $html . html($product);
}, 40, 2);
add_action('wp_enqueue_scripts', static function (): void {
    if (is_product()) wp_enqueue_style('sscn-product-margin', plugins_url('assets/product-margin.css', dirname(__DIR__) . '/sscn-commerce.php'), [], '20261103.1');
});
