<?php
/** Domestic privacy notice and opt-in analytics. */
namespace SockSpecsCN\Privacy;
defined('ABSPATH') || exit;

function consent_head(): void {
    // Must precede Matomo's default priority-10 tracker, even if our JS fails to load.
    echo '<script>window._paq=window._paq||[];window._paq.push(["requireConsent"]);</script>' . "\n";
    echo '<script src="' . esc_url(plugins_url('../assets/privacy.js', __FILE__) . '?ver=1.0.0') . '"></script>' . "\n";
}
add_action('wp_head', __NAMESPACE__ . '\\consent_head', 0);

function choices(): string {
    return '<div class="sscn-privacy-choices" data-sscn-privacy><p role="status" aria-live="polite" data-privacy-status>可选访问统计已关闭。</p><button type="button" data-privacy-choice="on" disabled>开启访问统计</button><button type="button" data-privacy-choice="off" disabled>关闭访问统计</button><noscript><p>当前未启用JavaScript，可选访问统计保持关闭。</p></noscript></div>';
}
add_shortcode('sscn_privacy_choices', __NAMESPACE__ . '\\choices');

function login_notice(): void {
    $url = get_privacy_policy_url();
    if ($url === '') { return; }
    echo '<p class="sscn-privacy-notice">了解账户、订单与联系方式的使用方式，请阅读<a href="' . esc_url($url) . '">隐私政策</a>。</p>';
}
add_action('woocommerce_before_customer_login_form', __NAMESPACE__ . '\\login_notice', 0);
