<?php
namespace SockSpecsCN\Official;
use SockSpecsCN\Supply as S;
defined('ABSPATH') || exit;

function follow_status(int $user): array {
    if (!openid($user)) return ['code' => 'unlinked', 'label' => '尚未关联服务号微信身份'];
    if (!ready()) return ['code' => 'unconfigured', 'label' => '服务号接口待配置'];
    $cached = get_transient(follower_key(openid($user)));
    if (!is_array($cached)) return ['code' => 'unknown', 'label' => '尚未查询或查询结果已过期'];
    $state = ['code' => !empty($cached['subscribed']) ? 'following' : 'not_following', 'label' => !empty($cached['subscribed']) ? '已关注' : '未关注'];
    if (!empty($cached['checked_at'])) $state['checked'] = '查询时间：' . wp_date('Y-m-d H:i:s', (int)$cached['checked_at']);
    return $state;
}
function follow_status_allowed(int $supplier, int $user): bool {
    if (!S\valid_supplier($supplier) || !in_array($user, array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_users', true)), true)) return false;
    if (current_user_can('manage_woocommerce') && current_user_can('edit_post', $supplier)) return true;
    return $user === get_current_user_id() && S\authorized($supplier);
}
function refresh_follow_status(int $supplier, int $user): array {
    if (!follow_status_allowed($supplier, $user)) throw new \RuntimeException('无权查询此账户的关注状态。');
    $state = follow_status($user);
    if (in_array($state['code'], ['unlinked', 'unconfigured'], true)) return $state;
    $key = follower_key(openid($user));
    $cached = get_transient($key);
    // Repeated clicks reuse a result from the last ten seconds.
    if (is_array($cached) && (int)($cached['checked_at'] ?? 0) > time() - 10) return $state;
    try { follower(openid($user), true); }
    catch (\Throwable $e) {
        delete_transient($key);
        return ['code' => 'error', 'label' => '查询失败，暂时无法确认，请稍后重试'];
    }
    return follow_status($user);
}
add_action('wp_ajax_sscn_official_follow_status', static function (): void {
    $supplier = absint($_POST['supplier'] ?? 0); $user = absint($_POST['user'] ?? 0);
    if (!follow_status_allowed($supplier, $user)) wp_send_json_error(['message' => '无权查询此账户的关注状态。'], 403);
    check_ajax_referer('sscn-follow-status-' . $supplier . '-' . $user, 'nonce');
    wp_send_json_success(refresh_follow_status($supplier, $user));
});
function follow_status_html(int $supplier, int $user): void {
    if (!follow_status_allowed($supplier, $user)) return;
    $state = follow_status($user);
    wp_enqueue_script('sscn-follow-status', plugins_url('../assets/official-follow-status.js', __FILE__), [], '1.0.0', true);
    echo '<div class="sscn-follow-status" data-endpoint="' . esc_url(admin_url('admin-ajax.php')) . '" data-supplier="' . $supplier . '" data-user="' . $user . '" data-nonce="' . esc_attr(wp_create_nonce('sscn-follow-status-' . $supplier . '-' . $user)) . '">';
    echo '<p role="status" aria-live="polite">服务号关注状态：<strong class="sscn-follow-status-label">' . esc_html($state['label']) . '</strong><br><small class="sscn-follow-status-time">' . esc_html($state['checked'] ?? '') . '</small></p>';
    if ($state['code'] === 'unlinked') echo '<p>请在微信内使用微信登录本站，再查询关注状态。</p>';
    if (!in_array($state['code'], ['unlinked', 'unconfigured'], true)) echo '<button type="button" class="button sscn-follow-status-refresh" hidden>刷新关注状态</button><noscript><p>请启用浏览器脚本以刷新关注状态。</p></noscript>';
    echo '</div>';
}
add_action('sscn_supplier_admin_follow_status', static function (int $supplier, array $users): void {
    if (!current_user_can('manage_woocommerce') || !current_user_can('edit_post', $supplier) || !$users) return;
    echo '<h3>关联人员的微信通知状态</h3>';
    foreach ($users as $user) {
        $u = get_userdata($user); if (!$u) continue;
        echo '<div><p><strong>' . esc_html($u->display_name . ' (@' . $u->user_login . ')') . '</strong></p>';
        follow_status_html($supplier, (int)$user);
        $on = in_array((int)$user, array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_wechat_users', true)), true);
        echo '<p>微信接单提醒：' . ($on ? '已开启' : '未开启') . '（由本人在供货工作台设置）</p></div>';
    }
}, 10, 2);
