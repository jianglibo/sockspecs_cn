<?php
/** Short-lived, browser-session-bound synchronization of a just-started payment. */
namespace SockSpecsCN\PaymentSync;
defined('ABSPATH') || exit;
const COOKIE = 'sscn_payment_sync';
const TTL = 900;
add_filter('woocommerce_set_cookie_options', static function (array $options, string $name): array {
    if ($name === COOKIE) { $options['path'] = '/'; $options['domain'] = ''; $options['samesite'] = 'Lax'; }
    return $options;
}, 10, 2);
function actor(): string {
    $id = get_current_user_id();
    $session = $id ? wp_get_session_token() : (string) (WC()->session?->get_customer_id() ?? '');
    return $session === '' ? '' : hash_hmac('sha256', $id . ':' . $session, wp_salt('auth'));
}
function token_key(string $token): string { return 'sscn_ps_' . hash('sha256', $token); }
function remember(\WC_Order $order): void {
    $actor = actor();
    if (!$actor || ((int)$order->get_customer_id() !== get_current_user_id())) return;
    $old = (string) ($_COOKIE[COOKIE] ?? '');
    if (preg_match('/^[a-f0-9]{48}$/D', $old)) {
        $row = get_transient(token_key($old));
        if (is_array($row) && hash_equals($row['actor'], $actor)) delete_transient(token_key($old));
    }
    $token = bin2hex(random_bytes(24));
    set_transient(token_key($token), ['actor'=>$actor,'user'=>get_current_user_id(),'order'=>$order->get_id(),'expires'=>time()+TTL], TTL);
    // Readable hint only: the server also requires the same authenticated/WooCommerce session.
    wc_setcookie(COOKIE, $token, time()+TTL, is_ssl(), false);
    $_COOKIE[COOKIE] = $token;
}
function context(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/D', $token)) return null;
    $row = get_transient(token_key($token));
    if (!is_array($row) || $row['expires'] <= time() || !actor() || !hash_equals($row['actor'], actor()) || $row['user'] !== get_current_user_id()) return null;
    $order = wc_get_order($row['order']);
    if (!$order || (int)$order->get_customer_id() !== get_current_user_id() || !in_array($order->get_payment_method(), ['sscn_alipay','sscn_wechat'], true)) return null;
    return [$row,$order];
}
function result(string $token, bool $ack = false): array {
    $ctx = context($token);
    if (!$ctx) return ['state'=>'stop'];
    [$row,$order] = $ctx;
    if ($order->is_paid()) {
        if ($ack) delete_transient(token_key($token));
        return ['state'=>'paid','order'=>$order->get_id(),'number'=>(string)$order->get_order_number(),'expires'=>$row['expires']];
    }
    if (!$order->needs_payment()) { delete_transient(token_key($token)); return ['state'=>'stop']; }
    if ($ack) return ['state'=>'pending','expires'=>$row['expires']];
    try { \SockSpecsCN\Commerce\reconcile($order->get_id()); }
    catch (\Throwable $e) { return ['state'=>'unknown','expires'=>$row['expires']]; }
    $order = wc_get_order($order->get_id());
    return ['state'=>$order->is_paid() ? 'paid' : ($order->needs_payment() ? 'pending' : 'stop'),'order'=>$order->get_id(),'number'=>(string)$order->get_order_number(),'expires'=>$row['expires']];
}
foreach (['wp_ajax_sscn_payment_sync','wp_ajax_nopriv_sscn_payment_sync'] as $hook) {
    add_action($hook, static function (): void {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !check_ajax_referer('sscn-payment-sync','nonce',false)) wp_send_json_error([],403);
        if (!WC()->session) WC()->initialize_session();
        $token = isset($_POST['token']) && is_string($_POST['token']) ? wp_unslash($_POST['token']) : '';
        wp_send_json_success(result($token, ($_POST['ack'] ?? '') === '1'));
    });
}
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || !function_exists('WC')) return;
    $actor = actor();
    // Guests without a WooCommerce session cannot have started a payment.
    if (!$actor) return;
    $displayed = 0;
    foreach (['order-received','view-order'] as $endpoint) {
        $id = absint(get_query_var($endpoint));
        $order = $id ? wc_get_order($id) : null;
        if ($order && $order->is_paid() && \SockSpecsCN\Orders\can_view($order)) $displayed = $id;
    }
    wp_enqueue_script('sscn-payment-sync',plugins_url('../assets/payment-sync.js',__FILE__),[], '1.0.0',true);
    wp_enqueue_style('sscn-payment-sync',plugins_url('../assets/payment-sync.css',__FILE__),[], '1.0.0');
    wp_localize_script('sscn-payment-sync','sscnSync',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('sscn-payment-sync'),'actor'=>$actor,'displayed'=>$displayed]);
});
