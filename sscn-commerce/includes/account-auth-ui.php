<?php
namespace SockSpecsCN\Auth;
defined('ABSPATH') || exit;
function url(): string { return wc_get_page_permalink('myaccount'); }
function binding_url(): string { return add_query_arg('sscn-bindings', '1', url()); }
function catalog_url(): string {
    $page = get_page_by_path('catalog');
    return $page && $page->post_status === 'publish' ? get_permalink($page) : wc_get_page_permalink('shop');
}
/** Explicit supplier/checkout destinations survive; ordinary sign-in starts shopping. */
function login_destination(string $requested = ''): string {
    if ($supplier = \SockSpecsCN\Supply\login_return(true)) return $supplier;
    if (function_exists('SockSpecsCN\\FoodTool\\login_return') && ($tool = \SockSpecsCN\FoodTool\login_return(true))) return $tool;
    $safe = \SockSpecsCN\Commerce\safe_next($requested);
    if ($safe === wc_get_checkout_url()) return $safe;
    return catalog_url();
}
add_filter('woocommerce_login_redirect', static fn($next, $user) => privileged((int)$user->ID) ? $next : login_destination((string)$next), 30, 2);
add_action('woocommerce_customer_reset_password', static function ($user): void {
    if (is_user_logged_in() && !privileged((int)$user->ID)) $GLOBALS['sscn_login_destination'] = login_destination();
}, 100);
add_filter('wp_redirect', static function ($location) {
    if (!empty($GLOBALS['sscn_login_destination']) && str_contains($location, 'password-reset=true')) return $GLOBALS['sscn_login_destination'];
    return $location;
});
add_filter('woocommerce_get_query_vars', static function ($vars) { $vars['sscn-bindings'] = 'sscn-bindings'; return $vars; });
add_action('woocommerce_account_sscn-bindings_endpoint', __NAMESPACE__ . '\\bindings');
function text_input(string $name): string { return isset($_POST[$name]) && is_string($_POST[$name]) ? wp_unslash($_POST[$name]) : ''; }
function mask(string $value): string {
    if (str_starts_with($value, '+86')) return substr($value, 3, 3) . '****' . substr($value, -4);
    $p = explode('@', $value, 2); return $p[0] ? mb_substr($p[0], 0, 2) . '***' . (isset($p[1]) ? '@' . $p[1] : '') : '未绑定';
}
function flash(string $message, bool $error = false): void { $s = state(); $s['notice'] = [$message, $error]; save_state($s); }
function notice(): void {
    $s = state(); if (empty($s['notice'])) return;
    [$message, $error] = $s['notice']; unset($s['notice']); save_state($s);
    echo '<div class="' . ($error ? 'woocommerce-error' : 'woocommerce-message') . '" role="status">' . esc_html($message) . '</div>';
}
function form_start(string $op): void {
    echo '<form method="post" action="' . esc_url(url()) . '" class="sscn-auth-form"><input type="hidden" name="sscn_account_action" value="' . esc_attr($op) . '"><input type="hidden" name="auth_csrf" value="' . esc_attr(csrf()) . '">';
}
function field(string $name, string $label, string $type = 'text', string $autocomplete = ''): void {
    echo '<label>' . esc_html($label) . '<input name="' . esc_attr($name) . '" type="' . esc_attr($type) . '" autocomplete="' . esc_attr($autocomplete) . '"' . ($type === 'tel' ? ' inputmode="tel"' : '') . ' required maxlength="254"></label>';
}
function request_form(string $purpose, string $label, string $button): void {
    form_start('request'); echo '<input type="hidden" name="purpose" value="' . esc_attr($purpose) . '">';
    if (!str_ends_with($purpose, '_reauth')) field('target', $label, str_starts_with($purpose, 'phone') ? 'tel' : 'email', str_starts_with($purpose, 'phone') ? 'tel-national' : 'email');
    echo '<button type="submit" class="button">' . esc_html($button) . '</button></form>';
}
function challenge_form(array $purposes = []): bool {
    $s = state(); $id = $s['challenge'] ?? ''; $r = $id ? get_transient(challenge_key($id)) : false;
    if (!$r || $r['expires'] < time() || !hash_equals($r['context'], context()) || $r['status'] !== 'ready') return false;
    if ($purposes && !in_array($r['purpose'], $purposes, true)) return false;
    echo '<div class="sscn-auth-challenge"><p>请填写发送至 ' . esc_html(mask($r['target'])) . ' 的验证码，5分钟内有效。</p>';
    if (str_starts_with($r['purpose'], 'email')) echo '<p>收件箱里没有？请检查垃圾邮件（Spam／Junk）文件夹。</p>';
    form_start('verify'); echo '<input type="hidden" name="challenge" value="' . esc_attr($id) . '"><label>验证码<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus></label><button type="submit" class="button">验证并继续</button></form>';
    form_start('request'); echo '<input type="hidden" name="purpose" value="' . esc_attr($r['purpose']) . '"><input type="hidden" name="target" value="' . esc_attr($r['target']) . '"><button type="submit" class="button" data-auth-resend="' . esc_attr((string)max(0, 60 - (time() - ($r['expires'] - 300)))) . '">重新发送验证码</button></form>';
    form_start('cancel'); echo '<button type="submit" class="button" data-binding-cancel>取消</button></form></div>'; return true;
}
function guest_panel(): void {
    if (is_user_logged_in()) return;
    echo '<section class="sscn-phone-login" aria-labelledby="sscn-phone-title"><h2 id="sscn-phone-title">手机号登录</h2>';
    notice();
    if (challenge_form()) { echo '</section>'; return; }
    if ($p = pending_phone()) {
        echo '<p>' . esc_html(mask($p)) . ' 已验证。</p>';
        form_start('create'); echo '<button type="submit" class="button">创建新账户</button></form>';
        echo '<details><summary>绑定已有账户</summary><p>验证原账户的邮箱，或使用已绑定的微信登录。原账户的订单和余额会保留。</p>';
        request_form('email_login', '原账户邮箱', '发送邮箱验证码');
        $kind = \SockSpecsCN\Commerce\login_kind();
        if (\SockSpecsCN\Commerce\login_ready($kind)) echo '<div class="sscn-wechat-login">' . \SockSpecsCN\Commerce\login_link(url(), '使用原账户微信绑定', 'link_phone') . '</div>';
        echo '</details>'; form_start('cancel'); echo '<button type="submit" class="button">换个手机号</button></form>';
    } elseif (sms_ready() || wp_get_environment_type() === 'local') {
        request_form('phone_login', '中国大陆手机号', '获取短信验证码');
        echo '<p class="sscn-login-help">验证后登录，未注册的手机号可创建账户或绑定已有账户。</p>';
    } else echo '<p>短信登录暂未开放，请使用微信或邮箱登录。</p>';
    echo '</section>';
}
add_action('woocommerce_before_customer_login_form', __NAMESPACE__ . '\\guest_panel', 1);
// Keep the existing native password/registration forms, but make phone login the first choice.
remove_action('woocommerce_before_customer_login_form', '\\SockSpecsCN\\Registration\\panel', 5);
remove_action('woocommerce_before_customer_login_form', 'SockSpecsCN\\Registration\\panel', 5);
add_action('woocommerce_before_customer_login_form', static function (): void {
    if (is_user_logged_in()) return;
    echo '<details class="sscn-email-login"' . (isset($_GET['registration']) || isset($_GET['lost-password']) ? ' open' : '') . '><summary>邮箱登录 / 注册</summary>';
    request_form('email_login', '已注册的邮箱', '获取邮箱登录验证码');
    \SockSpecsCN\Registration\panel();
}, 20);
add_action('woocommerce_after_customer_login_form', static function (): void { if (!is_user_logged_in()) echo '</details>'; });
/** Operations are display choices only; identity writes still enforce recent auth and ownership. */
function binding_actions(int $id): array {
    $u = customer($id); $p = identity($id, 'phone'); $wx = wx_bindings($id);
    $actions = ['email' => $u->user_email ? '更换邮箱' : '添加邮箱'];
    if (sms_ready() || wp_get_environment_type() === 'local') $actions['phone'] = $p ? '更换手机号' : '添加手机号';
    $kind = \SockSpecsCN\Commerce\login_kind(); $app = \SockSpecsCN\Commerce\login_app($kind);
    if (!empty($app['app_id']) && !isset($wx[wx_provider($app['app_id'])]) && \SockSpecsCN\Commerce\login_ready($kind)) $actions['wechat'] = '绑定微信';
    if (methods($id) > 1) {
        if ($u->user_email) $actions['unlink:email'] = '解绑邮箱';
        if ($p) $actions['unlink:phone'] = '解绑手机号';
        foreach ($wx as $provider => $binding) $actions['unlink:' . $provider] = '解绑微信';
    }
    return $actions;
}
function clear_binding_flow(): void {
    $s = state(); if (!empty($s['challenge'])) delete_transient(challenge_key($s['challenge']));
    unset($s['challenge'], $s['binding_flow']); save_state($s);
}
function begin_binding(string $action): void {
    $id = get_current_user_id();
    if (!isset(binding_actions($id)[$action])) throw new \RuntimeException('该操作暂不可用，请刷新页面。');
    clear_binding_flow(); $s = state();
    $s['binding_flow'] = ['action' => $action, 'context' => context(), 'expires' => time() + 1800]; save_state($s);
}
function binding_flow(): array {
    $f = state()['binding_flow'] ?? [];
    if (!$f || ($f['expires'] ?? 0) < time() || !hash_equals($f['context'] ?? '', context())) return [];
    return isset(binding_actions(get_current_user_id())[$f['action']]) ? $f : [];
}
function binding_action_button(string $action, string $label): void {
    form_start('begin_binding'); echo '<input type="hidden" name="binding_action" value="' . esc_attr($action) . '"><button type="submit" class="button">' . esc_html($label) . '</button></form>';
}
function binding_cancel(string $label = '取消'): void {
    form_start('cancel'); echo '<button type="submit" class="button" data-binding-cancel>' . esc_html($label) . '</button></form>';
}
function binding_reauth(int $id, string $label): void {
    $u = customer($id); $p = identity($id, 'phone'); $wx = wx_bindings($id);
    // open provides a usable inline fallback; JS promotes this to a modal dialog.
    echo '<dialog open class="sscn-reauth-dialog" aria-labelledby="sscn-reauth-title" aria-describedby="sscn-reauth-description"><h3 id="sscn-reauth-title">验证当前账户</h3><p id="sscn-reauth-description">' . esc_html($label) . '前，请先确认是您本人操作。验证成功后会继续。</p>';
    notice();
    if (!challenge_form(['phone_reauth', 'email_reauth'])) {
        if ($p && (sms_ready() || wp_get_environment_type() === 'local')) request_form('phone_reauth', '', '发送验证码至手机 ' . mask($p['subject_value']));
        if ($u->user_email) request_form('email_reauth', '', '发送验证码至邮箱 ' . mask($u->user_email));
        $kind = \SockSpecsCN\Commerce\login_kind(); $app = \SockSpecsCN\Commerce\login_app($kind);
        if (!empty($app['app_id']) && isset($wx[wx_provider($app['app_id'])]) && \SockSpecsCN\Commerce\login_ready($kind)) echo '<div class="sscn-wechat-login">' . \SockSpecsCN\Commerce\login_link(binding_url(), '用已绑定微信验证', 'reauth') . '</div>';
        echo '<details><summary>使用账户密码验证</summary>'; form_start('password'); field('password', '当前密码', 'password', 'current-password'); echo '<button type="submit" class="button">验证并继续</button></form></details>';
        binding_cancel();
    }
    echo '</dialog>';
}
function bindings(): void {
    $id = get_current_user_id(); if (!$id || privileged($id)) return;
    $u = customer($id); $p = identity($id, 'phone'); $wx = wx_bindings($id); $e = identity($id, 'email');
    $actions = binding_actions($id); $flow = binding_flow();
    echo '<section id="sscn-bindings" class="sscn-bindings"><h2>登录与绑定</h2><p>管理同一账户的登录方式。</p><div class="sscn-binding-list">';
    $rows = ['phone' => ['手机号', $p ? mask($p['subject_value']) . ' · 已验证' : '未绑定'], 'email' => ['邮箱', $u->user_email ? mask($u->user_email) . ($e && $e['subject_value'] === strtolower($u->user_email) ? ' · 已验证' : '') : '未绑定'], 'wechat' => ['微信', $wx ? '已绑定' : '未绑定']];
    foreach ($rows as $key => [$name, $status]) {
        echo '<div class="sscn-binding-row" id="sscn-' . esc_attr($key) . '"><div><h3>' . esc_html($name) . '</h3><p>' . esc_html($status) . '</p></div><div class="sscn-binding-actions">';
        if (isset($actions[$key])) binding_action_button($key, $actions[$key]);
        foreach ($actions as $action => $label) if ($action === 'unlink:' . $key || ($key === 'wechat' && str_starts_with($action, 'unlink:wx:'))) binding_action_button($action, $label);
        echo '</div></div>';
    }
    password_settings_row($u);
    echo '</div>';
    if (!$flow) { notice(); echo '</section>'; return; }
    $action = $flow['action']; $label = $actions[$action];
    if (!recent($id)) { binding_reauth($id, $label); echo '</section>'; return; }
    echo '<section class="sscn-binding-editor" tabindex="-1" aria-labelledby="sscn-binding-editor-title"><h3 id="sscn-binding-editor-title">' . esc_html($label) . '</h3>'; notice();
    if ($action === 'email' || $action === 'phone') {
        if (!challenge_form([$action . '_bind'])) {
            echo '<p>' . ($action === 'email' ? '填写邮箱，验证邮件中的验证码后保存。若未收到，请检查垃圾邮件文件夹。' : '填写新手机号，验证短信中的验证码后保存。') . '</p>';
            request_form($action . '_bind', $action === 'email' ? '邮箱地址' : '新手机号', $action === 'email' ? '发送邮箱验证码' : '发送短信验证码'); binding_cancel();
        }
    } elseif ($action === 'wechat') {
        echo '<p>请用需要绑定的微信扫码确认。</p>' . \SockSpecsCN\Commerce\login_link(binding_url(), '微信扫码绑定', 'bind'); binding_cancel();
    } elseif (str_starts_with($action, 'unlink:')) {
        form_start('unlink'); echo '<input type="hidden" name="provider" value="' . esc_attr(substr($action, 7)) . '"><label><input type="checkbox" name="confirm" value="yes" required> 确认' . esc_html($label) . '，以后使用其他已绑定方式登录</label><button type="submit" class="button">确认解绑</button></form>'; binding_cancel();
    }
    echo '</section></section>';
}

add_filter('woocommerce_account_menu_items', static function ($items) {
    if (privileged(get_current_user_id())) return $items;
    $logout = $items['customer-logout'] ?? null; unset($items['customer-logout']);
    $items['sscn-bindings'] = '登录与绑定'; if ($logout !== null) $items['customer-logout'] = $logout; return $items;
});
add_filter('woocommerce_get_endpoint_url', static fn($url, $endpoint) => $endpoint === 'sscn-bindings' ? binding_url() : $url, 10, 2);
add_action('template_redirect', static function (): void {
    if (is_account_page() || is_checkout() || isset($_GET['sscn_auth']) || isset($_POST['sscn_account_action'])) { nocache_headers(); ensure_browser(); }
}, -10);
add_action('template_redirect', static function (): void {
    if (!isset($_POST['sscn_account_action'])) return;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
    nocache_headers();
    $signed_in = false;
    try {
        if (!browser() || !hash_equals(csrf(), text_input('auth_csrf'))) throw new \RuntimeException('页面已过期，请刷新后重试。');
        $op = text_input('sscn_account_action');
        if ($op === 'begin_binding') { begin_binding(text_input('binding_action')); }
        elseif ($op === 'request') {
            $result = request_code(text_input('purpose'), text_input('target')); $s = state(); $s['challenge'] = $result['id']; save_state($s);
            flash('验证码已申请发送，请稍候查收。');
        } elseif ($op === 'verify') {
            $row = get_transient(challenge_key(text_input('challenge')));
            $result = verify_code(text_input('challenge'), text_input('code'));
            if (in_array($row['purpose'] ?? '', ['email_bind', 'phone_bind'], true)) clear_binding_flow();
            $s = state(); unset($s['challenge']); save_state($s);
            if (!empty($result['login'])) { save_state([]); login_user($result['login']); $signed_in = true; }
            elseif (!empty($result['message'])) flash($result['message']);
        } elseif ($op === 'create') { $id = create_phone_user(); login_user($id); $signed_in = true; save_state([]); }
        elseif ($op === 'password_reset') { request_account_password_reset(); clear_binding_flow(); flash('密码设置邮件已发送，请查收并点击邮件中的链接。收不到时请检查垃圾邮件（Spam／Junk）文件夹。'); }
        elseif ($op === 'password') { password_reauth(text_input('password')); flash('验证成功，可以管理登录方式。'); }
        elseif ($op === 'unlink') { if (text_input('confirm') !== 'yes') throw new \RuntimeException('请确认解绑操作。'); unlink(text_input('provider')); clear_binding_flow(); flash('已解除绑定。'); }
        elseif ($op === 'cancel') { $s = state(); if (!empty($s['challenge'])) delete_transient(challenge_key($s['challenge'])); save_state([]); }
        else throw new \RuntimeException('无效操作。');
    } catch (\Throwable $e) { flash($e instanceof \RuntimeException ? $e->getMessage() : '操作未完成，请稍后再试。', true); }
    wp_safe_redirect($signed_in ? login_destination() : (is_user_logged_in() ? binding_url() : url())); exit;
}, 1);
add_action('wp_enqueue_scripts', static function (): void {
    if (!is_account_page()) return;
    wp_enqueue_script('sscn-account-auth', plugins_url('../assets/account-auth.js', __FILE__), [], '1.1.0', true);
    wp_enqueue_style('sscn-account-auth', plugins_url('../assets/account-auth.css', __FILE__), [], '1.1.0');
});

add_action('woocommerce_edit_account_form_fields', static function (): void {
    if (privileged(get_current_user_id())) return;
    echo '<p id="sscn-account-email-help"><a href="' . esc_url(binding_url() . '#sscn-email') . '">管理邮箱</a></p>';
});

/** Password setup is optional and uses the same native reset email/key as forgotten passwords. */
function password_settings_row(\WP_User $user): void {
    echo '<div class="sscn-binding-row" id="sscn-password"><div><h3>登录密码</h3><p>' . ($user->user_email ? '可选，通过已绑定邮箱设置或重置。' : '请先添加并验证邮箱。') . '</p></div><div class="sscn-binding-actions">';
    if ($user->user_email) {
        form_start('password_reset'); echo '<button type="submit" class="button">发送密码设置邮件</button></form>';
    } else binding_action_button('email', '添加邮箱');
    echo '</div></div>';
}
function request_account_password_reset(): void {
    $user = customer(get_current_user_id());
    if (!is_email($user->user_email) || \SockSpecsCN\Registration\pending($user->ID)) throw new \RuntimeException('请先添加并验证邮箱。');
    // Sending a reset link does not change the password; the email link proves ownership.
    locked(static function () use ($user): void { quota('password-reset:' . strtolower($user->user_email), 'send', '请等待60秒后再发送密码设置邮件。'); });
    $emails = WC()->mailer()->get_emails(); $email = $emails['WC_Email_Customer_Reset_Password'] ?? null;
    if (!$email || !$email->is_enabled()) throw new \RuntimeException('密码设置邮件暂时无法发送，请稍后重试。');
    $key = get_password_reset_key($user);
    if (is_wp_error($key)) throw new \RuntimeException('无法生成密码设置链接，请稍后重试。');
    $sent = false;
    $capture = static function ($ok, $id, $mail) use (&$sent, $user): void {
        if ($id === 'customer_reset_password' && (int)$mail->user_id === (int)$user->ID) $sent = (bool)$ok;
    };
    add_action('woocommerce_email_sent', $capture, 10, 3);
    try { $email->trigger($user->user_login, $key); }
    finally { remove_action('woocommerce_email_sent', $capture, 10); }
    if (!$sent) throw new \RuntimeException('邮件未发送成功，请稍后重试。');
}
add_filter('woocommerce_locate_template', static function ($path, $name) {
    if ($name === 'myaccount/form-edit-account.php' && is_user_logged_in() && !privileged(get_current_user_id())) return dirname(__DIR__) . '/templates/' . $name;
    return $path;
}, 30, 2);
add_action('woocommerce_save_account_details_errors', static function ($errors, $user): void {
    if (privileged((int)$user->ID)) return;
    if (text_input('password_current') !== '' || text_input('password_1') !== '' || text_input('password_2') !== '') $errors->add('sscn_password_reset', '请在“登录与绑定”中通过邮件设置或重置密码。');
}, 20, 2);
