<?php
/** Customer identity bindings and short-lived, browser-bound verification challenges. */
namespace SockSpecsCN\Auth;
defined('ABSPATH') || exit;

function table(): string { global $wpdb; return $wpdb->prefix . 'sscn_auth_identities'; }
function locked(callable $fn) {
    global $wpdb; $key = 'sscn_auth_' . md5(DB_NAME . $wpdb->prefix);
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $key)) !== 1) throw new \RuntimeException('操作正在处理中，请稍后重试。');
    try { return $fn(); } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key)); }
}
function install(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta('CREATE TABLE ' . table() . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint unsigned NOT NULL,
        provider varchar(80) NOT NULL,
        subject_hash char(64) NOT NULL,
        subject_value varchar(320) NOT NULL,
        verified_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY identity (provider,subject_hash),
        UNIQUE KEY user_provider (user_id,provider)
    ) " . $wpdb->get_charset_collate() . ';');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', table())) !== table()) throw new \RuntimeException('账户绑定数据表初始化失败。');
    update_option('sscn_auth_schema', '1', false);
}
add_action('init', static function (): void { if (get_option('sscn_auth_schema') !== '1') install(); });
function privileged(int $id): bool { return user_can($id, 'manage_options') || user_can($id, 'manage_woocommerce') || user_can($id, 'edit_posts'); }
function customer(int $id): \WP_User {
    $u = get_userdata($id);
    if (get_user_meta($id, '_sscn_merged_into', true)) throw new \RuntimeException('此账户已合并，请使用保留账户的登录方式。');
    if (!$u || privileged($id)) throw new \RuntimeException('此入口仅供顾客和供应商账户使用。');
    return $u;
}
function phone(string $value): string {
    $v = preg_replace('/[\s()-]/', '', $value);
    if (str_starts_with($v, '+86')) $v = substr($v, 3);
    if (!preg_match('/^1[3-9][0-9]{9}$/D', $v)) throw new \RuntimeException('请输入中国大陆手机号。');
    return '+86' . $v;
}
function email(string $value): string {
    $v = strtolower(trim($value));
    if (strlen($v) > 254 || !is_email($v)) throw new \RuntimeException('请输入有效的邮箱地址。');
    return $v;
}
function wx_provider(string $app): string { return 'wx:' . hash('sha256', $app); }
function identity(int $id, string $provider): ?array {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . table() . ' WHERE user_id=%d AND provider=%s', $id, $provider), ARRAY_A) ?: null;
}
function owner(string $provider, string $value): int {
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare('SELECT user_id FROM ' . table() . ' WHERE provider=%s AND subject_hash=%s', $provider, hash('sha256', $value)));
}
/** Caller holds the identity lock. Database constraints are the final collision guard. */
function claim(int $id, string $provider, string $value): void {
    global $wpdb; customer($id);
    $owner = owner($provider, $value);
    if ($owner && $owner !== $id) throw new \RuntimeException('此登录方式已绑定其他账户，请联系客服处理，不能直接覆盖。');
    $row = identity($id, $provider);
    $data = ['user_id' => $id, 'provider' => $provider, 'subject_hash' => hash('sha256', $value), 'subject_value' => $value, 'verified_at' => gmdate('Y-m-d H:i:s')];
    $result = $row ? $wpdb->update(table(), $data, ['id' => $row['id']]) : $wpdb->insert(table(), $data);
    if ($result === false) throw new \RuntimeException('绑定未保存，请重新尝试。');
}
function drop(int $id, string $provider): void { global $wpdb; $wpdb->delete(table(), ['user_id' => $id, 'provider' => $provider]); }
function wx_bindings(int $id): array {
    $out = [];
    foreach (get_user_meta($id) as $key => $values) {
        if (preg_match('/^_sscn_wechat_([a-f0-9]{64})$/D', $key, $m) && !empty($values[0])) $out['wx:' . $m[1]] = (string)$values[0];
    }
    return $out;
}
function available_methods(int $id): array {
    $u = customer($id); $out = [];
    if (identity($id, 'phone') && (sms_ready() || wp_get_environment_type() === 'local')) $out[] = 'phone';
    if ($u->user_email && !\SockSpecsCN\Registration\pending($id)) $out[] = 'email';
    $bindings = wx_bindings($id);
    foreach (['website', 'official'] as $kind) {
        $app = \SockSpecsCN\Commerce\login_app($kind);
        if (\SockSpecsCN\Commerce\login_ready($kind) && isset($bindings[wx_provider($app['app_id'])])) $out[] = wx_provider($app['app_id']);
    }
    return array_unique($out);
}
function methods(int $id): int { return count(available_methods($id)); }
/** Joining an existing account must not silently replace its current phone. */
function join_phone(int $id, string $phone): void {
    $old = identity($id, 'phone');
    if ($old && $old['subject_value'] !== $phone) throw new \RuntimeException('原账户已绑定另一手机号，请先登录该账户，再在“登录与绑定”中更换。');
    claim($id, 'phone', $phone); changed($id);
}
function browser(): string {
    $v = $_COOKIE['sscn_auth_browser'] ?? '';
    return is_string($v) && preg_match('/^[a-f0-9]{64}$/D', $v) ? $v : '';
}
function ensure_browser(): void {
    if (browser()) return;
    $v = bin2hex(random_bytes(32)); $_COOKIE['sscn_auth_browser'] = $v;
    setcookie('sscn_auth_browser', $v, ['expires' => time() + DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
}
function context(): string {
    if (!browser()) throw new \RuntimeException('请允许本站 Cookie 后刷新页面。');
    $id = get_current_user_id();
    return hash_hmac('sha256', browser() . '|' . $id . '|' . wp_get_session_token() . '|' . (int)get_user_meta($id, '_sscn_auth_version', true), wp_salt('auth'));
}
function csrf(): string { return hash_hmac('sha256', context(), wp_salt('nonce')); }
function state_key(): string { return 'sscn_auth_ui_' . hash('sha256', browser()); }
function state(): array { return browser() ? (get_transient(state_key()) ?: []) : []; }
function save_state(array $s): void { set_transient(state_key(), $s, 10 * MINUTE_IN_SECONDS); }
function recent_key(int $id, string $token): string { return 'sscn_auth_recent_' . hash('sha256', $id . '|' . $token); }
function mark_recent(int $id, string $token = ''): void {
    $token = $token ?: wp_get_session_token();
    if ($token) set_transient(recent_key($id, $token), ['version' => (int)get_user_meta($id, '_sscn_auth_version', true)], 10 * MINUTE_IN_SECONDS);
}
function recent(int $id): bool {
    $r = get_transient(recent_key($id, wp_get_session_token()));
    return is_array($r) && (int)$r['version'] === (int)get_user_meta($id, '_sscn_auth_version', true);
}
function require_recent(int $id): void { customer($id); if (!$id || $id !== get_current_user_id() || !recent($id)) throw new \RuntimeException('请先验证当前账户，再修改登录方式。'); }
function changed(int $id): void {
    update_user_meta($id, '_sscn_auth_version', 1 + (int)get_user_meta($id, '_sscn_auth_version', true));
    if ($id === get_current_user_id()) mark_recent($id);
}
function login_user(int $id): void {
    $u = customer($id);
    if (\SockSpecsCN\Registration\pending($id)) throw new \RuntimeException('请先验证账户邮箱。');
    $capture = static function ($cookie, $expire, $expiration, $uid, $scheme, $token) use ($id): void { if ((int)$uid === $id) mark_recent($id, $token); };
    add_action('set_logged_in_cookie', $capture, 10, 6);
    wp_set_current_user($id); wc_set_customer_auth_cookie($id);
    remove_action('set_logged_in_cookie', $capture, 10);
    do_action('wp_login', $u->user_login, $u);
}
function peer(): string {
    $v = \SockSpecsCN\Commerce\payer_client_ip();
    return $v ?: (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}
/** Shared, atomic quotas across PHP workers. No raw phone/email/IP in counter keys. */
function quota(string $target, string $kind = 'send', string $cooldown_message = '请等待60秒后再获取验证码。'): void {
    $now = time(); $hash = hash_hmac('sha256', $target, wp_salt('nonce')); $ip = hash_hmac('sha256', peer(), wp_salt('nonce'));
    $rules = $kind === 'send' ? [
        ['cool-' . $hash, 1, 60], ['target-hour-' . $hash, 5, HOUR_IN_SECONDS], ['target-day-' . $hash, 10, DAY_IN_SECONDS],
        ['ip-' . $ip, 20, HOUR_IN_SECONDS], ['global', 200, DAY_IN_SECONDS],
    ] : [['attempt-' . $ip . '-' . $hash, 10, 10 * MINUTE_IN_SECONDS]];
    foreach ($rules as [$name, $limit, $ttl]) {
        $key = 'sscn_auth_rate_' . hash('sha256', $name . ':' . (int)floor($now / $ttl));
        if ((int)get_transient($key) >= $limit) throw new \RuntimeException('操作过于频繁，请稍后再试。');
    }
    $cool = 'sscn_auth_cool_' . $hash;
    if ($kind === 'send' && get_transient($cool)) throw new \RuntimeException($cooldown_message);
    foreach ($rules as [$name, $limit, $ttl]) {
        $key = 'sscn_auth_rate_' . hash('sha256', $name . ':' . (int)floor($now / $ttl));
        set_transient($key, 1 + (int)get_transient($key), $ttl * 2);
    }
    if ($kind === 'send') set_transient($cool, 1, 60);
}
function sms_config(): array { return \SockSpecsCN\Commerce\config()['login_sms'] ?? []; }
function sms_ready(): bool {
    $c = sms_config();
    return \SockSpecsCN\Commerce\live_ready() && ($c['enabled'] ?? false) === true && ($c['provider'] ?? '') === 'aliyun' &&
        !empty($c['access_key_id']) && !empty($c['access_key_secret']) && !empty($c['sign_name']) && !empty($c['template_code']);
}
function deliver(string $channel, string $target, string $code): bool {
    if (wp_get_environment_type() === 'local') {
        if (!defined('WP_CLI') || !WP_CLI) return false;
        return (bool)apply_filters('sscn_auth_test_delivery', false, $channel, $target, $code);
    }
    if ($channel === 'email') return wp_mail($target, '索克派账户验证码', '您的验证码为：' . $code . '，5分钟内有效。如非本人操作，请忽略此邮件。');
    if (!sms_ready()) throw new \RuntimeException('短信登录暂未开放，请使用其他登录方式。');
    $c = sms_config(); $c['template_params'] = ['code' => $code];
    $r = wp_remote_post('https://dysmsapi.aliyuncs.com/', \SockSpecsCN\Supply\sms_request($c, substr($target, 3), 'auth-' . bin2hex(random_bytes(12))));
    if (is_wp_error($r)) { wc_get_logger()->warning('SMS delivery outcome unknown; no automatic retry.', ['source' => 'sscn-auth']); return false; }
    $body = json_decode(wp_remote_retrieve_body($r), true);
    $ok = wp_remote_retrieve_response_code($r) === 200 && is_array($body) && ($body['Code'] ?? '') === 'OK';
    if (!$ok) {
        $code = is_string($body['Code'] ?? null) && preg_match('/^[A-Za-z0-9_.-]{1,80}$/D', $body['Code']) ? $body['Code'] : 'unknown';
        wc_get_logger()->warning('SMS provider status: ' . $code, ['source' => 'sscn-auth']);
    }
    return $ok;
}
function challenge_key(string $id): string { return 'sscn_auth_otp_' . hash('sha256', $id); }
function code_hash(string $id, string $code): string { return hash_hmac('sha256', $id . '|' . $code, wp_salt('auth')); }
function request_code(string $purpose, string $raw): array {
    $uid = get_current_user_id();
    $phone = in_array($purpose, ['phone_login', 'phone_bind', 'phone_reauth'], true);
    if (!in_array($purpose, ['phone_login', 'email_login', 'phone_bind', 'email_bind', 'phone_reauth', 'email_reauth'], true)) throw new \RuntimeException('无效操作。');
    if (str_ends_with($purpose, '_login') && $uid) throw new \RuntimeException('您已登录，请在账户页管理绑定。');
    if (str_ends_with($purpose, '_bind')) require_recent($uid);
    if ($purpose === 'phone_reauth') { customer($uid); $raw = identity($uid, 'phone')['subject_value'] ?? ''; }
    if ($purpose === 'email_reauth') { $raw = customer($uid)->user_email; }
    $target = $phone ? phone($raw) : email($raw);
    $challenge = locked(static function () use ($purpose, $target, $phone): array {
        quota($target); $old = state()['challenge'] ?? '';
        if ($old) delete_transient(challenge_key($old));
        $id = bin2hex(random_bytes(32)); $code = sprintf('%06d', random_int(0, 999999));
        $row = ['purpose' => $purpose, 'target' => $target, 'context' => context(), 'hash' => code_hash($id, $code), 'expires' => time() + 300, 'attempts' => 0, 'status' => 'sending'];
        set_transient(challenge_key($id), $row, 300);
        return ['id' => $id, 'code' => $code, 'row' => $row, 'channel' => $phone ? 'sms' : 'email'];
    });
    // Do not reveal whether an email has an account. Only send existing-account login codes.
    $send = $purpose !== 'email_login' || (bool)get_user_by('email', $target);
    $ok = $send ? deliver($challenge['channel'], $target, $challenge['code']) : true;
    locked(static function () use ($challenge, $ok): void {
        $row = get_transient(challenge_key($challenge['id']));
        if (!$row) return;
        $row['status'] = $ok ? 'ready' : 'failed';
        set_transient(challenge_key($challenge['id']), $row, max(1, $row['expires'] - time()));
    });
    if (!$ok) throw new \RuntimeException('验证码发送未成功，请稍后重试或使用其他登录方式。');
    return ['id' => $challenge['id'], 'expires' => $challenge['row']['expires']];
}
/** Must run under locked(); wrong attempts persist, correct codes are consumed once. */
function consume_code(string $id, string $code): array {
    if (!preg_match('/^[a-f0-9]{64}$/D', $id)) throw new \RuntimeException('请重新获取验证码。');
    $key = challenge_key($id); $r = get_transient($key);
    if (!$r || $r['expires'] < time() || $r['status'] !== 'ready' || !hash_equals($r['context'], context())) throw new \RuntimeException('验证码已失效，请重新获取。');
    $r['attempts']++;
    if ($r['attempts'] > 5) { delete_transient($key); throw new \RuntimeException('尝试次数过多，请重新获取验证码。'); }
    set_transient($key, $r, max(1, $r['expires'] - time()));
    if (!preg_match('/^[0-9]{6}$/D', $code) || !hash_equals($r['hash'], code_hash($id, $code))) throw new \RuntimeException('验证码不正确。');
    delete_transient($key); return $r;
}
function pending_phone(): string {
    $p = state()['phone_proof'] ?? [];
    return $p && ($p['expires'] ?? 0) >= time() && hash_equals($p['context'], context()) ? $p['phone'] : '';
}
function verify_code(string $challenge, string $code): array {
    return locked(static function () use ($challenge, $code): array {
        $r = consume_code($challenge, $code); $uid = get_current_user_id(); $value = $r['target'];
        if ($r['purpose'] === 'phone_login') {
            $id = owner('phone', $value);
            if ($id) { customer($id); return ['login' => $id]; }
            $s = state(); unset($s['challenge']); $s['phone_proof'] = ['phone' => $value, 'context' => context(), 'expires' => time() + 600]; save_state($s);
            return ['resolve' => true];
        }
        if ($r['purpose'] === 'email_login') {
            $u = get_user_by('email', $value); if (!$u) throw new \RuntimeException('无法登录，请先注册或使用其他登录方式。');
            customer($u->ID); $pending = pending_phone();
            if ($pending) join_phone($u->ID, $pending);
            claim($u->ID, 'email', $value);
            if (\SockSpecsCN\Registration\pending($u->ID)) \SockSpecsCN\Registration\complete($u);
            return ['login' => $u->ID];
        }
        customer($uid);
        if (str_ends_with($r['purpose'], '_reauth')) {
            $expected = $r['purpose'] === 'phone_reauth' ? (identity($uid, 'phone')['subject_value'] ?? '') : strtolower(customer($uid)->user_email);
            if (!hash_equals($expected, $value)) throw new \RuntimeException('登录方式已变更，请重新验证。');
            if ($r['purpose'] === 'email_reauth') claim($uid, 'email', $value);
            mark_recent($uid); return ['message' => '验证成功，可以管理登录方式。'];
        }
        require_recent($uid);
        if ($r['purpose'] === 'phone_bind') claim($uid, 'phone', $value);
        if ($r['purpose'] === 'email_bind') {
            $other = email_exists($value);
            if ($other && (int)$other !== $uid) throw new \RuntimeException('此邮箱已属于其他账户，请联系客服处理。');
            if (owner('email', $value) && owner('email', $value) !== $uid) throw new \RuntimeException('此邮箱已绑定其他账户。');
            $result = wp_update_user(['ID' => $uid, 'user_email' => $value]);
            if (is_wp_error($result)) throw new \RuntimeException('邮箱未保存，请重新尝试。');
            claim($uid, 'email', $value);
        }
        changed($uid); return ['message' => '绑定已更新。'];
    });
}
function create_phone_user(): int {
    return locked(static function (): int {
        $p = pending_phone(); if (!$p || get_current_user_id()) throw new \RuntimeException('请重新验证手机号。');
        $id = owner('phone', $p);
        if (!$id) {
            $id = wp_insert_user(['user_login' => 'ph_' . bin2hex(random_bytes(16)), 'user_pass' => wp_generate_password(40, true, true), 'display_name' => '手机用户', 'role' => 'customer']);
            if (is_wp_error($id)) throw new \RuntimeException('账户创建未完成，请稍后再试。');
            try { claim($id, 'phone', $p); } catch (\Throwable $e) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($id); throw $e; }
        }
        customer($id); save_state([]); return $id;
    });
}
function password_reauth(string $password): void {
    locked(static function () use ($password): void {
        $u = customer(get_current_user_id()); quota('password:' . $u->ID, 'verify');
        if (!wp_check_password($password, $u->user_pass, $u->ID)) throw new \RuntimeException('密码不正确。');
        mark_recent($u->ID);
    });
}
function unlink(string $provider): void {
    locked(static function () use ($provider): void {
        $id = get_current_user_id(); require_recent($id);
        $u = customer($id); $wx = wx_bindings($id);
        if (!in_array($provider, ['phone', 'email'], true) && !isset($wx[$provider])) throw new \RuntimeException('无效的登录方式。');
        if (!array_diff(available_methods($id), [$provider])) throw new \RuntimeException('请至少保留一种可用的登录方式。');
        if ($provider === 'email') {
            $r = wp_update_user(['ID' => $id, 'user_email' => '']);
            if (is_wp_error($r)) throw new \RuntimeException('邮箱解绑失败。');
        }
        if (isset($wx[$provider])) delete_user_meta($id, '_sscn_wechat_' . substr($provider, 3));
        drop($id, $provider);
        if (isset($wx[$provider])) {
            delete_user_meta($id, '_sscn_wechat_union_observation_' . substr($provider, 3));
            if (!wx_bindings($id)) drop($id, 'wx_union');
        }
        changed($id);
    });
}
/** Resolve verified WeChat identities under one lock; conflicts never merge users. */
function wechat_customer(string $app, string $openid, int $bind = 0, string $purpose = 'login', string $union = '', bool $require_union = false): int {
    if (!preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $openid)) throw new \RuntimeException('Invalid identity');
    if ($union !== '' && !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $union)) throw new \RuntimeException('Invalid UnionID');
    return locked(static function () use ($app, $openid, $bind, $purpose, $union, $require_union): int {
        $provider = wx_provider($app); $key = \SockSpecsCN\Commerce\identity_key($app);
        $ids = array_map('intval', get_users(['meta_key' => $key, 'meta_value' => $openid, 'fields' => 'ID', 'number' => 2]));
        $table_owner = owner($provider, $openid); if ($table_owner) $ids[] = $table_owner; $ids = array_unique($ids);
        $union_owner = $union !== '' ? owner('wx_union', $union) : 0;
        if ($union_owner) $ids[] = $union_owner;
        $ids = array_unique($ids);
        if (count($ids) > 1 || ($bind && $ids && !in_array($bind, $ids, true))) throw new \RuntimeException('此微信已绑定其他账户。');
        $id = $bind ?: (int)($ids ? reset($ids) : 0);
        if ($id) {
            customer($id);
            $existing_union = identity($id, 'wx_union');
            if ($union !== '' && $existing_union && !hash_equals($existing_union['subject_value'], $union)) throw new \RuntimeException('微信统一身份不一致，请联系客服核对。');
            $existing_openid = get_user_meta($id, $key, true);
            if ($existing_openid && !hash_equals($existing_openid, $openid)) throw new \RuntimeException('微信应用身份不一致，请联系客服核对。');
        }
        if ($bind) {
            $previous = get_user_meta($bind, $key, true);
            if ($purpose === 'reauth') {
                if (!$previous || !hash_equals($previous, $openid)) throw new \RuntimeException('请使用当前账户已绑定的微信。');
            } else {
                require_recent($bind);
                if ($previous && $previous !== $openid) throw new \RuntimeException('请先解绑原微信，再绑定新微信。');
            }
        }
        $p = $purpose === 'link_phone' ? pending_phone() : '';
        if ($purpose === 'link_phone' && (!$p || !$id)) throw new \RuntimeException('此微信尚未关联已有账户，请用原邮箱登录，或返回创建新账户。');
        $created = !$id;
        if (!$id && $require_union && $union === '') throw new \RuntimeException('微信未返回统一身份，请重新授权或使用其他登录方式。');
        if (!$id) {
            $id = wp_insert_user(['user_login' => 'wx_' . bin2hex(random_bytes(16)), 'user_pass' => wp_generate_password(40, true, true), 'display_name' => '微信用户', 'role' => 'customer']);
            if (is_wp_error($id)) throw new \RuntimeException('无法创建账户。');
        }
        try {
            if ($union !== '') claim($id, 'wx_union', $union);
            claim($id, $provider, $openid); update_user_meta($id, $key, $openid);
        } catch (\Throwable $e) {
            if ($created) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($id); }
            throw $e;
        }
        if ($p) join_phone($id, $p);
        if ($bind && $purpose === 'reauth') mark_recent($bind);
        elseif ($bind) changed($bind);
        return $id;
    });
}
add_action('deleted_user', static function ($id): void { global $wpdb; $wpdb->delete(table(), ['user_id' => $id]); });
add_action('profile_update', static function ($id, $old): void {
    $u = get_userdata($id);
    if ($u && strcasecmp($u->user_email, $old->user_email)) { drop((int)$id, 'email'); changed((int)$id); }
}, 10, 2);
// Native edit-account must not silently turn an unverified email into a login/recovery method.
add_action('woocommerce_save_account_details_errors', static function ($errors, $user): void {
    $old = get_userdata($user->ID);
    if ($old && isset($user->user_email) && strcasecmp($old->user_email, (string)$user->user_email)) $errors->add('sscn_email_binding', '请在“登录与绑定”中验证新邮箱后更换。');
}, 10, 2);
add_filter('woocommerce_save_account_details_required_fields', static function ($fields) {
    if (is_user_logged_in() && !wp_get_current_user()->user_email) unset($fields['account_email']);
    return $fields;
});
// Apply the same verification boundary to native profile and REST self-service edits.
add_filter('rest_pre_insert_user', static function ($prepared, $request) {
    if (is_wp_error($prepared) || current_user_can('manage_options')) return $prepared;
    $id = (int)($request['id'] ?? get_current_user_id()); $old = $id ? get_userdata($id) : false;
    if ($old && isset($prepared->user_email) && strcasecmp($old->user_email, (string)$prepared->user_email)) return new \WP_Error('sscn_email_binding', '请在“登录与绑定”中验证新邮箱后更换。', ['status' => 400]);
    return $prepared;
}, 10, 2);
add_action('user_profile_update_errors', static function ($errors, $update, $user): void {
    if (!$update || current_user_can('manage_options')) return;
    $old = isset($user->ID) ? get_userdata($user->ID) : false;
    if ($old && isset($user->user_email) && strcasecmp($old->user_email, (string)$user->user_email)) $errors->add('sscn_email_binding', '请在“登录与绑定”中验证新邮箱后更换。');
}, 10, 3);
