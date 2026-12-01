<?php
namespace SockSpecsCN\Official;
defined('ABSPATH') || exit;

/** Change this option when the account's name has actually changed on WeChat. */
function account_name(): string {
    $name = trim((string)get_option('sscn_official_account_name', '源界星图科技'));
    return $name ?: '源界星图科技';
}
/** Rendering must never call WeChat: only a recent confirmed follow can collapse the supplier QR. */
function cached_following(): bool {
    if (!get_current_user_id()) return false;
    $id = openid(get_current_user_id());
    if (!$id) return false;
    $cached = get_transient(follower_key($id));
    return is_array($cached) && !empty($cached['subscribed']);
}
function follow_card(string $context = 'footer'): void {
    if (!is_readable(__DIR__ . '/../assets/official-account-qr.jpg')) return;
    $supplier = $context === 'supplier';
    $name = account_name();
    $about = $context === 'about';
    if ($about) {
        echo '<section class="sscn-official-follow sscn-official-follow--about"><h2>微信公众号</h2>';
    } else {
        echo '<details class="sscn-official-follow sscn-official-follow--' . esc_attr($context) . '"' . ($supplier && !cached_following() ? ' open' : '') . '>';
        echo '<summary>' . ($supplier ? '关注服务号，接收供货提醒' : '微信公众号') . '</summary>';
    }
    echo '<div class="sscn-official-follow__body"><p class="sscn-official-follow__name"><strong>' . esc_html($name) . '</strong><br><span>索克派运营方服务号</span></p>';
    echo '<img class="sscn-official-follow__qr" src="' . esc_url(plugins_url('../assets/official-account-qr.jpg', __FILE__)) . '" width="344" height="344" loading="lazy" decoding="async" alt="' . esc_attr($name . '服务号关注二维码') . '">';
    echo '<p class="sscn-official-follow__hint"><span class="sscn-official-follow__desktop">使用微信扫码关注</span><span class="sscn-official-follow__mobile">在微信内可长按二维码识别关注</span></p>';
    echo '<p>' . ($supplier ? '关注后开启下方的微信提醒，有新供货单时即可收到通知。' : '从服务号选购袜子、查看订单。') . '</p></div>';
    echo $about ? '</section>' : '</details>';
}
add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style('sscn-official-follow', plugins_url('../assets/official-follow.css', __FILE__), [], '1.0.0');
});
add_action('sscn_official_follow_footer', static function (): void { follow_card('footer'); });
add_action('woocommerce_account_dashboard', static function (): void { follow_card('account'); }, 35);

add_filter('the_content', static function (string $content): string {
    if (is_admin() || is_feed() || !is_page('about') || !is_main_query() || !in_the_loop()) return $content;
    ob_start();
    follow_card('about');
    return $content . ob_get_clean();
});
