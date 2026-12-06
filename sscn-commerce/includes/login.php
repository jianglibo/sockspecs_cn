<?php
namespace SockSpecsCN\Commerce;

defined('ABSPATH') || exit;

function identity_key(string $app): string { return '_sscn_wechat_' . hash('sha256', $app); }
function customer_openid(): string {
    $app = login_app('official');
    return get_current_user_id() && !empty($app['app_id']) ? (string) get_user_meta(get_current_user_id(), identity_key($app['app_id']), true) : '';
}
function safe_next(string $next): string {
    $next = wp_validate_redirect($next, wc_get_page_permalink('myaccount'));
    return wp_parse_url($next, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST) ? $next : wc_get_page_permalink('myaccount');
}
function login_scope(string $kind): string { return $kind === 'official' ? 'snsapi_userinfo' : 'snsapi_login'; }
function login_kind(): string { return in_wechat() && login_ready('official') ? 'official' : 'website'; }
function login_url(string $next = '', string $purpose = ''): string {
    return add_query_arg(['sscn_auth' => 'start', 'auth_purpose' => $purpose ?: (is_user_logged_in() ? 'bind' : 'login'), 'next' => rawurlencode(safe_next($next)), '_wpnonce' => wp_create_nonce('sscn-wechat-start')], home_url('/'));
}
/** Binding/reauthentication always returns to its editor, including older in-flight states. */
function oauth_destination(array $state): string {
    if (empty($state['bind']) && \SockSpecsCN\FoodChat\destination((string)($state['next']??''))) return $state['next'];
    if (empty($state['bind']) && in_array((string)($state['next'] ?? ''), [wc_get_account_endpoint_url('orders'), \SockSpecsCN\Supply\url(), \SockSpecsCN\FoodTool\url()], true)) return $state['next'];
    return !empty($state['bind']) ? \SockSpecsCN\Auth\binding_url() : \SockSpecsCN\Auth\login_destination((string)($state['next'] ?? ''));
}
/** Official WeChat mark, served locally without loading a third-party widget. */
function login_mark(): string {
    return '<img class="sscn-wechat-mark" src="' . esc_url(plugins_url('../assets/wechat-mark.svg', __FILE__)) . '" width="32" height="26" alt="" aria-hidden="true">';
}
function login_link(string $next, string $label = '', string $purpose = ''): string {
    $label = $label ?: (login_kind() === 'official' ? '微信登录' : '微信扫码登录');
    return '<a class="button sscn-wechat-button" href="' . esc_url(login_url($next, $purpose)) . '">' . login_mark() . '<span>' . esc_html($label) . '</span></a>';
}
/** Mobile browsers guide users into WeChat; this is presentation only. */
function mobile_wechat_guide(): void {
    wp_enqueue_script('sscn-wechat-guide', plugins_url('../assets/wechat-guide.js', __FILE__), [], '1.0.0', true);
    $name = \SockSpecsCN\Official\account_name();
    $handle = trim((string)get_option('sscn_official_account_handle', 'coderealm-atlas')) ?: 'coderealm-atlas';
    echo '<section class="sscn-mobile-wechat"><h2>在微信中使用索克派</h2>';
    foreach (['服务号名称' => $name, '微信号' => $handle] as $label => $value) {
        echo '<div class="sscn-wechat-copy-row"><label>' . esc_html($label) . '<input type="text" readonly value="' . esc_attr($value) . '"></label><button type="button" data-wechat-copy aria-label="复制' . esc_attr($label) . '">复制</button></div>';
    }
    echo '<p class="sscn-wechat-copy-status" role="status" aria-live="polite"></p>';
    echo '<ol><li>打开微信，搜索上方名称或微信号。</li><li>关注服务号，从底部菜单进入索克派。</li></ol>';
    echo '<p class="sscn-login-help">进入后将在微信内登录。经常使用可将服务号设为星标，方便下次找到。</p>';
    echo '<p><a href="' . esc_url(\SockSpecsCN\Auth\login_view_url('phone')) . '" data-auth-show="phone">使用手机验证码登录</a></p>';
    if (login_ready('website')) {
        echo '<details class="sscn-wechat-other-device"><summary>用另一台手机扫码</summary><div class="sscn-wechat-login">' . login_link(is_checkout() ? wc_get_checkout_url() : \SockSpecsCN\Auth\catalog_url()) . '</div></details>';
    }
    echo '</section>';
}
add_action('wp_enqueue_scripts', static function (): void {
    if (!is_user_logged_in() && (is_account_page() || is_checkout()) && wp_is_mobile() && !in_wechat()) {
        wp_enqueue_style('sscn-wechat-guide', plugins_url('../assets/wechat-guide.css', __FILE__), [], '1.0.0');
    }
});
function login_button(): void {
    if (is_user_logged_in()) return;
    if (wp_is_mobile() && !in_wechat() && login_ready('official')) { mobile_wechat_guide(); return; }
    $kind = login_kind();
    if (!login_ready($kind)) {
        if (!is_user_logged_in()) {
            echo '<div class="sscn-wechat-login"><button class="button sscn-wechat-button" type="button" disabled>' . login_mark() . '<span>微信登录（暂未开放）</span></button><p class="sscn-login-help">微信登录即将开放，请先使用邮箱注册或登录。</p></div>';
        }
        return;
    }
    if (is_user_logged_in()) return; // Binding is managed with reauthentication in 登录与绑定.
    echo '<div class="sscn-wechat-login">' . login_link(is_checkout() ? wc_get_checkout_url() : \SockSpecsCN\Auth\catalog_url(), is_user_logged_in() ? '绑定微信账户' : '');
    if (wp_is_mobile() && !in_wechat()) {
        echo '<p class="sscn-login-help">此入口使用微信扫码，也可选择手机号或邮箱登录。</p>';
    }
    echo '</div>';
}
add_action('woocommerce_before_customer_login_form', __NAMESPACE__ . '\\login_button');
add_action('woocommerce_before_checkout_form', __NAMESPACE__ . '\\login_button');
add_action('woocommerce_account_dashboard', __NAMESPACE__ . '\\login_button');
add_filter('render_block_woocommerce/checkout', static function ($content) {
    if (payment_receipt_order()) { return $content; }
    ob_start(); login_button(); return ob_get_clean() . $content;
});

/** A state is browser-bound, expires in five minutes and can be consumed only once. */
function consume_state(string $state, string $cookie): array {
    if (!preg_match('/^[a-f0-9]{64}$/D', $state) || !preg_match('/^[a-f0-9]{64}$/D', $cookie)) { throw new \RuntimeException('Invalid state'); }
    global $wpdb; $lock = 'sscn_oauth_' . substr(hash('sha256', $state), 0, 40);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) { throw new \RuntimeException('State busy'); }
    try {
        $key = 'sscn_oauth_' . hash('sha256', $state); $row = get_transient($key);
        if (!is_array($row) || $row['expires'] < time() || !hash_equals($row['browser'], hash('sha256', $cookie))) { throw new \RuntimeException('Expired or wrong browser'); }
        delete_transient($key); return $row;
    } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
}
/** No email/UnionID guessing: linking requires the same authenticated session that started it. */
function resolve_customer(string $app, string $openid, int $bind = 0): int {
    return \SockSpecsCN\Auth\wechat_customer($app, $openid, $bind);
}
function exchange_identity(string $code, array $app): array {
    $url = add_query_arg(['appid' => $app['app_id'], 'secret' => $app['secret'], 'code' => $code, 'grant_type' => 'authorization_code'], 'https://api.weixin.qq.com/sns/oauth2/access_token');
    $r = wp_remote_get($url, ['timeout' => 20, 'redirection' => 0, 'limit_response_size' => 16384]);
    if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) { throw new \RuntimeException('OAuth unavailable'); }
    $data = json_decode(wp_remote_retrieve_body($r), true);
    if (!is_array($data) || !empty($data['errcode']) || empty($data['access_token']) || empty($data['openid'])) { throw new \RuntimeException('OAuth rejected'); }
    $openid = $data['openid'];
    if (!is_string($openid) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $openid)) { throw new \RuntimeException('Invalid OAuth identity'); }
    $union = $data['unionid'] ?? null;
    $status = $union === null ? 'not_returned' : 'token_response';
    // Only request profile data when the issued OAuth token has that permission.
    $scopes = explode(',', is_string($data['scope'] ?? null) ? $data['scope'] : '');
    if ($union === null && array_intersect($scopes, ['snsapi_userinfo', 'snsapi_login'])) {
        $profile = wp_remote_get(add_query_arg(['access_token' => $data['access_token'], 'openid' => $openid, 'lang' => 'zh_CN'], 'https://api.weixin.qq.com/sns/userinfo'),
            ['timeout' => 10, 'redirection' => 0, 'limit_response_size' => 16384]);
        $info = is_wp_error($profile) ? null : json_decode(wp_remote_retrieve_body($profile), true);
        if (!is_wp_error($profile) && wp_remote_retrieve_response_code($profile) === 200 && is_array($info) && empty($info['errcode']) && ($info['openid'] ?? null) === $openid) {
            $union = $info['unionid'] ?? null;
            $status = $union === null ? 'not_returned' : 'userinfo_response';
        } else { $status = 'userinfo_unavailable'; }
    }
    if ($union !== null && (!is_string($union) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $union))) {
        $union = null; $status = 'invalid_unionid';
    }
    // No OAuth token, profile, nickname or avatar is retained.
    return ['openid' => $openid, 'unionid' => $union, 'status' => $status];
}
/** Private observations only: never select, merge or rebind an account by UnionID. */
function record_union_observation(int $id, string $app, array $identity): void {
    \SockSpecsCN\Auth\locked(static function () use ($id, $app, $identity): void {
        \SockSpecsCN\Auth\customer($id);
        $bound = (string) get_user_meta($id, identity_key($app), true);
        if (!$bound || !hash_equals($bound, $identity['openid'])) { throw new \RuntimeException('Union observation binding mismatch'); }
        update_user_meta($id, '_sscn_wechat_union_observation_' . hash('sha256', $app), [
            'unionid' => $identity['unionid'], 'status' => $identity['status'], 'observed_at' => gmdate('c'),
        ]);
    });
}
add_action('template_redirect', static function (): void {
    $action = isset($_GET['sscn_auth']) && is_string($_GET['sscn_auth']) ? wp_unslash($_GET['sscn_auth']) : '';
    if (!$action) { return; }
    nocache_headers(); header('Referrer-Policy: no-referrer');
    try {
        if ($action === 'start') {
            $kind = login_kind();
            if (!login_ready($kind) || !wp_verify_nonce($_GET['_wpnonce'] ?? '', 'sscn-wechat-start')) { throw new \RuntimeException('Disabled or invalid start'); }
            $purpose = is_string($_GET['auth_purpose'] ?? null) ? $_GET['auth_purpose'] : (is_user_logged_in() ? 'bind' : 'login');
            if (!in_array($purpose, ['login', 'bind', 'reauth', 'link_phone'], true)) throw new \RuntimeException('Invalid purpose');
            if (is_user_logged_in()) {
                \SockSpecsCN\Auth\customer(get_current_user_id());
                if ($purpose !== 'reauth') { if ($purpose !== 'bind') throw new \RuntimeException('Invalid purpose'); \SockSpecsCN\Auth\require_recent(get_current_user_id()); }
            } elseif (!in_array($purpose, ['login', 'link_phone'], true)) throw new \RuntimeException('Login required');
            if ($purpose === 'link_phone' && !\SockSpecsCN\Auth\pending_phone()) throw new \RuntimeException('Phone proof expired');
            $state = bin2hex(random_bytes(32)); $browser = bin2hex(random_bytes(32)); $app = login_app($kind);
            $next = isset($_GET['next']) && is_string($_GET['next']) ? wp_unslash($_GET['next']) : '';
            set_transient('sscn_oauth_' . hash('sha256', $state), ['purpose' => $purpose, 'auth_context' => \SockSpecsCN\Auth\context(), 'kind' => $kind, 'app_id' => $app['app_id'], 'browser' => hash('sha256', $browser),
                'bind' => get_current_user_id(), 'session' => hash('sha256', wp_get_session_token()), 'next' => safe_next($next), 'expires' => time() + 300], 300);
            setcookie('sscn_oauth', $browser, ['expires' => time() + 300, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
            $url = add_query_arg(['appid' => $app['app_id'], 'redirect_uri' => home_url('/?sscn_auth=callback'), 'response_type' => 'code',
                'scope' => login_scope($kind), 'state' => $state],
                'https://open.weixin.qq.com/connect/' . ($kind === 'official' ? 'oauth2/authorize' : 'qrconnect')) . '#wechat_redirect';
            wp_redirect($url); exit;
        }
        if ($action !== 'callback') { throw new \RuntimeException('Unknown action'); }
        $row = consume_state(is_string($_GET['state'] ?? null) ? $_GET['state'] : '', is_string($_COOKIE['sscn_oauth'] ?? null) ? $_COOKIE['sscn_oauth'] : '');
        setcookie('sscn_oauth', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        if (!login_ready($row['kind']) || login_app($row['kind'])['app_id'] !== $row['app_id'] ||
            get_current_user_id() !== $row['bind'] || !hash_equals($row['session'], hash('sha256', wp_get_session_token()))) { throw new \RuntimeException('Login session changed'); }
        if (!hash_equals($row['auth_context'] ?? '', \SockSpecsCN\Auth\context())) throw new \RuntimeException('Binding context changed');
        $code = $_GET['code'] ?? ''; if (!is_string($code) || !preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $code)) { throw new \RuntimeException('Authorization cancelled'); }
        $identity = exchange_identity($code, login_app($row['kind']));
        $openid = $identity['openid'];
        $id = \SockSpecsCN\Auth\wechat_customer($row['app_id'], $openid, $row['bind'], $row['purpose'], $identity['unionid'] ?? '', true);
        record_union_observation($id, $row['app_id'], $identity);
        if (!$row['bind']) { \SockSpecsCN\Auth\save_state([]); \SockSpecsCN\Auth\login_user($id); }
        if ($row['bind'] && $row['purpose'] === 'bind') \SockSpecsCN\Auth\clear_binding_flow();
        if ($row['bind']) \SockSpecsCN\Auth\flash('微信验证或绑定已完成。');
        wp_safe_redirect(oauth_destination($row)); exit;
    } catch (\Throwable $e) {
        \SockSpecsCN\Auth\flash('微信登录或绑定未完成，请重新尝试。如该微信已属于其他账户，请联系客服处理。', true);
        wp_safe_redirect(is_user_logged_in() ? \SockSpecsCN\Auth\binding_url() : wc_get_page_permalink('myaccount')); exit;
    }
}, 0);
