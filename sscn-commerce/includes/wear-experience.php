<?php
/** Manually edited product wear experience, independent of private feedback records. */
namespace SockSpecsCN\WearExperience;

defined('ABSPATH') || exit;
const META = '_sscn_wear_experience';

function has_content(string $html): bool {
    $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (preg_match('/[^\s\x{00a0}\x{200b}\x{feff}]/u', $text)) { return true; }
    return (bool) preg_match('/<img\b[^>]*\bsrc\s*=\s*["\'][^"\']+["\']/i', $html);
}

add_action('add_meta_boxes_product', static function (): void {
    add_meta_box('sscn-wear-experience', '穿着体验', __NAMESPACE__ . '\\editor', 'product', 'normal', 'default');
});

function editor(\WP_Post $post): void {
    $product = wc_get_product($post->ID);
    wp_nonce_field('sscn_wear_experience_' . $post->ID, 'sscn_wear_experience_nonce');
    echo '<p>整理实际穿着感受与耐用变化，可加入使用时长、里程、洗涤次数及照片。留空则不显示商品页的“穿着体验”标签。</p>';
    wp_editor($product ? (string) $product->get_meta(META, true, 'edit') : '', 'sscn_wear_experience', [
        'textarea_name' => 'sscn_wear_experience',
        'textarea_rows' => 10,
        'media_buttons' => true,
        'tinymce' => true,
        'quicktags' => true,
    ]);
}

function save(\WC_Product $product): void {
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($product->get_id()) || $product->is_type('variation')) { return; }
    if (!current_user_can('edit_post', $product->get_id()) || !isset($_POST['sscn_wear_experience_nonce'], $_POST['sscn_wear_experience']) || !is_string($_POST['sscn_wear_experience_nonce']) || !is_string($_POST['sscn_wear_experience'])) { return; }
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sscn_wear_experience_nonce'])), 'sscn_wear_experience_' . $product->get_id())) { return; }
    $html = wp_kses_post(wp_unslash($_POST['sscn_wear_experience']));
    if (has_content($html)) { $product->update_meta_data(META, $html); }
    else { $product->delete_meta_data(META); }
}
add_action('woocommerce_admin_process_product_object', __NAMESPACE__ . '\\save');

function content(): string {
    global $product;
    if (!$product instanceof \WC_Product || $product->is_type('variation') || post_password_required($product->get_id())) { return ''; }
    return wp_kses_post((string) $product->get_meta(META));
}
function tabs(array $tabs): array {
    if (has_content(content())) {
        $tabs['sscn_wear_experience'] = ['title' => '穿着体验', 'priority' => 25, 'callback' => __NAMESPACE__ . '\\render'];
    }
    return $tabs;
}
add_filter('woocommerce_product_tabs', __NAMESPACE__ . '\\tabs');
function render(): void {
    $html = content();
    if (!has_content($html)) { return; }
    echo '<h2>穿着体验</h2><div class="sscn-wear-experience">' . wp_kses_post(wpautop($html)) . '</div>';
}
