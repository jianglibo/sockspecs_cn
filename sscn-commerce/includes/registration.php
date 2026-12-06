<?php
namespace SockSpecsCN\Registration;

defined('ABSPATH') || exit;
const PENDING = '_sscn_registration_pending_email';
const VERIFIED = '_sscn_registration_verified_at';
const HINT = '如果收件箱里没有，请检查垃圾邮件（Spam／Junk）文件夹。';
function pending(int $id): bool { return $id > 0 && (string) get_user_meta($id, PENDING, true) !== ''; }
function resend_url(): string { return add_query_arg('registration', 'pending', wc_get_page_permalink('myaccount')); }
function mark_pending(int $id): void {
    $user = get_userdata($id);
    if (!$user || user_can($id, 'manage_woocommerce') || user_can($id, 'manage_options')) return;
    update_user_meta($id, PENDING, hash('sha256', strtolower($user->user_email)));
    $GLOBALS['sscn_new_pending_registration'] = $id;
}
// Runs before WooCommerce's account email notification. Existing accounts are untouched.
add_action('woocommerce_created_customer', __NAMESPACE__ . '\\mark_pending', 1);
add_filter('woocommerce_registration_auth_new_customer', static fn($allow, $id) => pending((int) $id) ? false : $allow, 100, 2);
// Classic and Store API checkout bypass the preceding filter; do not issue a persistent login.
add_filter('send_auth_cookies', static function ($allow, $expire, $expiration, $id) {
    if (!pending((int) $id)) return $allow;
    // Checkout sets current_user before this call. Keep the checkout session a guest session.
    if (get_current_user_id() === (int) $id) wp_set_current_user(0);
    return false;
}, 100, 4);

/** Until email verification, orders retain normal guest payment/receipt protections. */
function guest_checkout_order($order): void {
    if (!$order instanceof \WC_Order || !in_array($order->get_created_via(), ['checkout', 'store-api'], true)) return;
    $id = (int) ($order->get_customer_id() ?: ($GLOBALS['sscn_new_pending_registration'] ?? 0));
    $user = $id ? get_userdata($id) : false;
    if (!$user || !pending($id) || strcasecmp($user->user_email, $order->get_billing_email()) !== 0) return;
    $order->update_meta_data('_sscn_pending_registration_customer', $id);
    $order->set_customer_id(0);
}
add_action('woocommerce_before_order_object_save', __NAMESPACE__ . '\\guest_checkout_order');
function attach_checkout_orders($user): void {
    $orders = wc_get_orders(['limit' => -1, 'customer_id' => 0,
        'meta_query' => [['key' => '_sscn_pending_registration_customer', 'value' => $user->ID]]]);
    foreach ($orders as $order) {
        if (strcasecmp($order->get_billing_email(), $user->user_email) !== 0) continue;
        $order->set_customer_id($user->ID);
        $order->delete_meta_data('_sscn_pending_registration_customer');
        $order->save();
    }
}
add_filter('wp_authenticate_user', static function ($user) {
    if ($user instanceof \WP_User && pending($user->ID)) return new \WP_Error('sscn_registration_pending', '请先通过邮件设置密码，完成注册。' . HINT . ' <a href="' . esc_url(resend_url()) . '">重新发送注册邮件</a>');
    return $user;
}, 100);
// Reject any previously issued authentication cookie for a newly pending account.
add_filter('determine_current_user', static fn($id) => $id && pending((int) $id) ? false : $id, 100);

function complete($user): void {
    if (!pending($user->ID)) return;
    $expected = get_user_meta($user->ID, PENDING, true);
    $fresh = get_userdata($user->ID);
    if (!$fresh || !hash_equals($expected, hash('sha256', strtolower($fresh->user_email)))) return;
    delete_user_meta($user->ID, PENDING);
    update_user_meta($user->ID, VERIFIED, time());
    attach_checkout_orders($fresh);
    $GLOBALS['sscn_registration_completed'] = $user->ID;
}
// WordPress calls this only after reset_password() successfully sets the password.
add_action('after_password_reset', __NAMESPACE__ . '\\complete', 10);
add_action('woocommerce_customer_reset_password', static function ($user): void {
    if (($GLOBALS['sscn_registration_completed'] ?? 0) === $user->ID && !pending($user->ID)) {
        wc_set_customer_auth_cookie($user->ID);
        wc_add_notice('注册已完成，您已登录。');
    }
}, 20);
add_filter('woocommerce_add_message', static function ($message) {
    return !empty($GLOBALS['sscn_new_pending_registration']) ? '' : $message;
});
add_action('template_redirect', static function (): void {
    if (!empty($GLOBALS['sscn_new_pending_registration']) && is_account_page() && isset($_POST['register'])) {
        wp_safe_redirect(resend_url()); exit;
    }
});

/** Atomic quotas: same public response for unknown, active and pending accounts. */
function allowance(string $email, string $ip): bool {
    return \SockSpecsCN\Supply\with_lock('registration-rate', static function () use ($email, $ip): bool {
        $now = time(); $bucket = (int) floor($now / HOUR_IN_SECONDS);
        $mail = hash_hmac('sha256', strtolower($email), wp_salt('nonce'));
        $address = hash_hmac('sha256', $ip, wp_salt('nonce'));
        $cool = 'sscn_reg_cool_' . $mail;
        $mk = 'sscn_reg_mail_' . $bucket . '_' . $mail; $ik = 'sscn_reg_ip_' . $bucket . '_' . $address;
        if (get_transient($cool) || (int) get_transient($mk) >= 5 || (int) get_transient($ik) >= 20) return false;
        set_transient($cool, 1, 60); set_transient($mk, (int) get_transient($mk) + 1, HOUR_IN_SECONDS); set_transient($ik, (int) get_transient($ik) + 1, HOUR_IN_SECONDS);
        return true;
    });
}
function resend(string $email, string $ip): void {
    $email = sanitize_email($email);
    if (!is_email($email) || !allowance($email, $ip)) return;
    $user = get_user_by('email', $email);
    if (!$user || !pending($user->ID)) return;
    \SockSpecsCN\Supply\with_lock('registration-user-' . $user->ID, static function () use ($user): void {
        if (!pending($user->ID)) return;
        // New native key invalidates the previous link. No custom authentication tokens.
        update_user_meta($user->ID, PENDING, hash('sha256', strtolower($user->user_email)));
        $emails = WC()->mailer()->get_emails();
        if (isset($emails['WC_Email_Customer_New_Account'])) $emails['WC_Email_Customer_New_Account']->trigger($user->ID, '', true);
    });
}
add_action('wp_loaded', static function (): void {
    if (!isset($_POST['sscn_resend_registration'])) return;
    if (!wp_verify_nonce(is_string($_POST['sscn_registration_nonce'] ?? null) ? $_POST['sscn_registration_nonce'] : '', 'sscn-resend-registration')) wp_die('请求已过期，请刷新页面后重试。', '', ['response' => 403]);
    $email = is_string($_POST['registration_email'] ?? null) ? wp_unslash($_POST['registration_email']) : '';
    resend($email, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    wp_safe_redirect(add_query_arg('resent', '1', resend_url())); exit;
}, 15);
function panel(): void {
    if (is_user_logged_in() && !pending(get_current_user_id())) return;
    $notice = ($_GET['registration'] ?? '') === 'pending';
    echo '<section class="sscn-registration-panel" style="border:2px solid #28704d;background:#edf7ef;padding:20px;margin:20px 0;border-radius:8px" aria-labelledby="sscn-registration-title">';
    echo '<h2 id="sscn-registration-title">' . ($notice ? '请查收邮件，完成注册' : '尚未完成邮箱注册？') . '</h2>';
    if ($notice) {
        echo '<p>' . (isset($_GET['resent']) ? '如果该邮箱有待完成的注册，我们会发送新的注册邮件。请稍候查收，避免连续重复申请。' : '请打开注册邮件，点击链接设置登录密码。设置完成后即可登录账户。') . '</p>';
        echo '<p><strong>' . esc_html(HINT) . '</strong></p><p>链接有效期为24小时。过期后可在下方重新申请。</p>';
    }
    echo '<details' . ($notice ? ' open' : '') . '><summary>重新发送注册邮件</summary><form method="post" action="' . esc_url(wc_get_page_permalink('myaccount')) . '">';
    wp_nonce_field('sscn-resend-registration', 'sscn_registration_nonce');
    echo '<p><label>注册邮箱<br><input type="email" name="registration_email" autocomplete="email" required></label></p><button type="submit" name="sscn_resend_registration" value="1">重新发送注册邮件</button></form>';
    if (!$notice) echo '<p>' . esc_html(HINT) . '</p>';
    echo '</details></section>';
}
add_action('woocommerce_before_customer_login_form', __NAMESPACE__ . '\\panel', 5);
add_action('woocommerce_before_lost_password_form', static function (): void { if (($_GET['registration'] ?? '') === 'pending') panel(); });
add_action('woocommerce_before_reset_password_form', static function (): void {
    echo '<p>请设置登录密码。首次注册将在设置密码后完成。</p>';
});
add_action('woocommerce_thankyou', static function ($id): void {
    $order = wc_get_order($id);
    if ($order && pending((int) ($order->get_customer_id() ?: $order->get_meta('_sscn_pending_registration_customer')))) echo '<section style="background:#edf7ef;border:2px solid #28704d;padding:20px"><h2>请查收邮件，完成账户注册</h2><p>请点击注册邮件中的链接设置密码。订单不受影响。</p><p><strong>' . esc_html(HINT) . '</strong></p><p><a href="' . esc_url(resend_url()) . '">重新发送注册邮件</a></p></section>';
}, 30);
add_filter('woocommerce_email_subject_customer_new_account', static fn($subject, $user) => $user instanceof \WP_User && pending($user->ID) ? '请设置密码，完成索克派账户注册' : $subject, 20, 2);
add_filter('woocommerce_email_heading_customer_new_account', static fn($heading, $user) => $user instanceof \WP_User && pending($user->ID) ? '完成账户注册' : $heading, 20, 2);
add_filter('woocommerce_locate_template', static function ($path, $name) {
    if (in_array($name, ['emails/customer-new-account.php', 'emails/plain/customer-new-account.php'], true)) return dirname(__DIR__) . '/templates/' . $name;
    return $path;
}, 20, 2);
