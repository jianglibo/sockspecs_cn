<?php
/** Fixed supplier entry; identity and parcel permissions remain account-bound. */
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;

function portal_path(string $uri): bool {
    $path = wp_parse_url($uri, PHP_URL_PATH);
    return is_string($path) && untrailingslashit($path) === untrailingslashit(wp_parse_url(url(), PHP_URL_PATH));
}
function portal_request(): bool {
    return portal_path((string)($_SERVER['REQUEST_URI'] ?? '')) || ($_GET['sscn_supplier'] ?? '') === '1';
}
/** Only navigation selectors and an explicit invitation survive an old link. */
function request_url(): string {
    $args = [];
    foreach (['order', 'supplier', 'pagenum'] as $name) {
        if (isset($_GET[$name]) && is_string($_GET[$name]) && ctype_digit($_GET[$name])) $args[$name] = absint($_GET[$name]);
    }
    if (is_string($_GET['invite'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $_GET['invite'])) $args['invite'] = $_GET['invite'];
    if (in_array($_GET['view'] ?? '', ['notifications', 'settlements', 'availability', 'shortages'], true)) $args['view'] = $_GET['view'];
    return $args ? add_query_arg($args, url()) : url();
}
function return_key(): string { return 'sscn_supply_return_' . hash('sha256', \SockSpecsCN\Auth\browser()); }
function remember_login_return(): void {
    \SockSpecsCN\Auth\ensure_browser();
    set_transient(return_key(), request_url(), 30 * MINUTE_IN_SECONDS);
}
function login_return(bool $consume = false): string {
    if (!\SockSpecsCN\Auth\browser()) return '';
    $target = get_transient(return_key());
    if ($consume) delete_transient(return_key());
    if (!is_string($target) || !portal_path($target) ||
        wp_parse_url($target, PHP_URL_SCHEME) !== wp_parse_url(url(), PHP_URL_SCHEME) ||
        wp_parse_url($target, PHP_URL_HOST) !== wp_parse_url(url(), PHP_URL_HOST) ||
        wp_parse_url($target, PHP_URL_PORT) !== wp_parse_url(url(), PHP_URL_PORT)) return '';
    return $target;
}
add_action('template_redirect', static function (): void {
    if (portal_request()) {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers(); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !portal_path((string)($_SERVER['REQUEST_URI'] ?? ''))) {
            wp_safe_redirect(request_url(), 302); exit;
        }
        if (!is_user_logged_in()) {
            remember_login_return();
            wp_safe_redirect(wc_get_page_permalink('myaccount')); exit;
        }
        login_return(true);
    } elseif (is_account_page() && is_user_logged_in() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        // All account login methods return here, including SMS, email and WeChat.
        if ($target = login_return(true)) { wp_safe_redirect($target); exit; }
    }
}, -8);
add_action('woocommerce_before_customer_login_form', static function (): void {
    if (!is_user_logged_in() && login_return()) echo '<p class="woocommerce-info">登录后进入供货工作台。</p>';
}, -1);
