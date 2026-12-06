<?php
/** Guest account presentation; authentication remains in the existing handlers. */
namespace SockSpecsCN\Auth;
defined('ABSPATH') || exit;
function login_view_name(string $name): string {
    return in_array($name, ['phone','wechat','email','password','register'], true) ? $name : 'phone';
}
function login_view(): string {
    if (isset($_POST['login'])) return 'password';
    if (isset($_POST['register'])) return 'register';
    if (($_GET['registration'] ?? '') === 'pending') return 'pending';
    if (isset($_GET['auth_view']) && is_string($_GET['auth_view'])) return login_view_name($_GET['auth_view']);
    if (pending_phone()) return 'phone';
    $s = state(); $r = !empty($s['challenge']) ? get_transient(challenge_key($s['challenge'])) : false;
    return $r && ($r['purpose'] ?? '') === 'email_login' ? 'email' : 'phone';
}
function login_view_url(string $view): string { return add_query_arg('auth_view', login_view_name($view), url()); }
function login_view_link(string $view, string $label): void {
    echo '<a href="' . esc_url(login_view_url($view)) . '" data-auth-show="' . esc_attr($view) . '">' . esc_html($label) . '</a>';
}
add_filter('woocommerce_locate_template', static function ($path, $name) {
    if ($name === 'myaccount/form-login.php' && !is_user_logged_in()) return dirname(__DIR__) . '/templates/myaccount/form-login.php';
    return $path;
}, 35, 2);
add_filter('the_title', static function ($title, $id) {
    if (!is_admin() && !is_user_logged_in() && is_account_page() && !is_wc_endpoint_url() && in_the_loop() && is_main_query() && (int)$id === (int)get_queried_object_id()) {
        return login_view() === 'register' ? '注册索克派' : (login_view() === 'pending' ? '完成邮箱注册' : '登录索克派');
    }
    return $title;
}, 30, 2);
