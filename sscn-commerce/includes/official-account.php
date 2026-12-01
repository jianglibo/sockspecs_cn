<?php
namespace SockSpecsCN\Official;
use SockSpecsCN\Commerce as C;
use SockSpecsCN\Supply as S;
defined('ABSPATH') || exit;
require_once __DIR__ . '/official-crypto.php';

function config(): array {
    $c = C\config()['official_account'] ?? [];
    return array_merge(is_array($c) ? $c : [], ['app_id' => C\login_app('official')['app_id'] ?? '', 'secret' => C\login_app('official')['secret'] ?? '']);
}
function ready(): bool {
    $c = config();
    return C\domestic_site() && (wp_get_environment_type() === 'local' || C\live_ready()) && !empty($c['enabled']) && !empty($c['app_id']) && !empty($c['secret']) && !empty($c['token']) && strlen($c['encoding_aes_key'] ?? '') === 43 && !empty($c['original_id']);
}
function callback_url(): string { return home_url('/wc-api/sscn_official/'); }
function encode_payload(array $body): string { return (string)wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
/** Only fixed first-party endpoints are callable; never log token-bearing URLs. */
function request(string $path, ?array $body = null): array {
    if (wp_get_environment_type() === 'local') {
        $mock = apply_filters('sscn_official_local_response', null, $path, $body);
        if (is_array($mock)) return $mock;
        throw new \RuntimeException('Local provider calls disabled');
    }
    $r = wp_remote_request('https://api.weixin.qq.com/cgi-bin/' . $path, ['method' => $body === null ? 'GET' : 'POST', 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 262144, 'headers' => ['Content-Type' => 'application/json'], 'body' => $body === null ? null : encode_payload($body)]);
    if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) throw new \RuntimeException('微信接口结果不确定，请先核对发送记录。');
    $d = json_decode(wp_remote_retrieve_body($r), true);
    if (!is_array($d)) throw new \RuntimeException('微信接口响应无效。');
    return $d;
}
function access_token(): string {
    $c = config(); $key = 'sscn_oa_token_' . hash('sha256', $c['app_id']);
    return S\with_lock('oa-token', static function () use ($c, $key): string {
        $token = get_transient($key); if (is_string($token) && $token) return $token;
        $d = request('stable_token', ['grant_type' => 'client_credential', 'appid' => $c['app_id'], 'secret' => $c['secret'], 'force_refresh' => false]);
        if (empty($d['access_token'])) throw new \RuntimeException('微信凭证获取失败：' . (int)($d['errcode'] ?? -1));
        set_transient($key, $d['access_token'], max(60, (int)($d['expires_in'] ?? 7200) - 300));
        return $d['access_token'];
    });
}
function api(string $path, ?array $body = null): array {
    $call = static fn() => request($path . (str_contains($path, '?') ? '&' : '?') . 'access_token=' . rawurlencode(access_token()), $body);
    $d = $call();
    // Only an explicit token rejection may be retried. Never retry an ambiguous send.
    if (in_array((int)($d['errcode'] ?? 0), [40001, 40014, 42001], true)) {
        delete_transient('sscn_oa_token_' . hash('sha256', config()['app_id']));
        $d = $call();
    }
    return $d;
}
function openid(int $user): string { return (string)get_user_meta($user, C\identity_key(config()['app_id']), true); }
function follower_key(string $id): string { return 'sscn_oa_follow_' . hash('sha256', config()['app_id'] . $id); }
function follower(string $id, bool $fresh = false): bool {
    if (!$id) return false;
    $known = get_transient(follower_key($id));
    if (!$fresh && is_array($known)) return !empty($known['subscribed']);
    $d = api('user/info?openid=' . rawurlencode($id) . '&lang=zh_CN');
    if (isset($d['errcode']) && $d['errcode']) throw new \RuntimeException('无法确认公众号关注状态。');
    if (!isset($d['subscribe'])) throw new \RuntimeException('关注状态响应不完整。');
    $yes = (int)$d['subscribe'] === 1; set_transient(follower_key($id), ['subscribed' => $yes, 'checked_at' => time()], 300); return $yes;
}
function menu(): array {
    return ['button' => [
        ['type' => 'view', 'name' => '选购袜子', 'url' => home_url('/?sscn_menu=shop')],
        ['type' => 'view', 'name' => '食物计算', 'url' => home_url('/?sscn_menu=food')],
        ['name' => '我的服务', 'sub_button' => [
            ['type' => 'view', 'name' => '我的订单', 'url' => home_url('/?sscn_menu=orders')],
            ['type' => 'view', 'name' => '供货工作台', 'url' => home_url('/?sscn_menu=supplier')],
        ]],
    ]];
}
function destination(string $name): string {
    return match ($name) { 'shop' => wc_get_page_permalink('shop'), 'orders' => wc_get_account_endpoint_url('orders'), 'supplier' => S\url(), 'food' => \SockSpecsCN\FoodTool\url(), default => '' };
}
add_action('template_redirect', static function (): void {
    $name = $_GET['sscn_menu'] ?? ''; if (!is_string($name) || !$next = destination($name)) return;
    nocache_headers(); header('Referrer-Policy: no-referrer');
    if ($name !== 'shop' && !is_user_logged_in() && C\in_wechat() && C\login_ready('official')) {
        // Existing OAuth handles CSRF state, browser binding and safe account resolution.
        wp_safe_redirect(C\login_url($next, 'login')); exit;
    }
    wp_safe_redirect($next); exit;
}, -10);

function handle_event(array $m): void {
    $c = config();
    if (($m['ToUserName'] ?? '') !== $c['original_id'] || empty($m['FromUserName'])) throw new \RuntimeException('Message receiver mismatch');
    $event = strtolower($m['Event'] ?? '');
    if (($m['MsgType'] ?? '') === 'event' && in_array($event, ['subscribe', 'unsubscribe'], true)) {
        // The authenticated event invalidates the cache; the next use asks WeChat for current status.
        delete_transient(follower_key($m['FromUserName']));
    }
    if (($m['MsgType'] ?? '') === 'event' && $event === 'templatesendjobfinish' && !empty($m['MsgID'])) {
        receipt($m['MsgID'], $m['FromUserName'], $m['Status'] ?? 'unknown');
    }
    \SockSpecsCN\FoodChat\enqueue($m);
}
function callback(): void {
    nocache_headers(); header('Content-Type: text/plain; charset=utf-8');
    if (!ready()) { status_header(503); echo 'unconfigured'; exit; }
    try {
        $c = config(); $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if ($method === 'GET') {
            if (!is_string($_GET['echostr'] ?? null)) throw new \RuntimeException('Missing echo');
            $echo = verify_echo($_GET, $c);
            update_option('sscn_official_callback_verified_at', time(), false);
            echo $echo; exit;
        }
        if ($method !== 'POST') { status_header(405); exit; }
        $body = file_get_contents('php://input', false, null, 0, 65537); $outer = parse_xml((string)$body);
        $plain = verify_envelope($_GET, $outer['Encrypt'] ?? '', $c); $m = parse_xml($plain);
        $key = 'sscn_oa_event_' . hash('sha256', $plain);
        if (($m['ToUserName'] ?? '') !== $c['original_id'] || empty($m['FromUserName'])) throw new \RuntimeException('Message receiver mismatch');
        $validated = true;
        S\with_lock($key, static function () use ($key, $m): void {
            if (get_transient($key)) return; handle_event($m); set_transient($key, 1, DAY_IN_SECONDS);
        });
        update_option('sscn_official_callback_event_at', time(), false);
        echo 'success';
    } catch (\Throwable $e) { status_header(!empty($validated) ? 503 : 403); echo !empty($validated) ? 'retry later' : 'invalid request'; }
    exit;
}
add_action('woocommerce_api_sscn_official', __NAMESPACE__ . '\\callback');
// Plain WordPress permalinks do not populate wc-api for path URLs. Keep routing
// local to this exact endpoint, without changing shared reverse-proxy rules.
add_action('parse_request', static function (): void {
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (is_string($path) && rtrim($path, '/') === '/wc-api/sscn_official') callback();
}, -20);

require_once __DIR__ . '/official-notifications.php';
require_once __DIR__ . '/official-follow.php';
require_once __DIR__ . '/official-follow-status.php';
require_once __DIR__ . '/official-ui.php';
