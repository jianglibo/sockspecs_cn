<?php
namespace SockSpecsCN\Official;
use SockSpecsCN\Supply as S;
defined('ABSPATH') || exit;

function templates(): array {
    $d = api('template/get_all_private_template');
    if (!empty($d['errcode']) || !isset($d['template_list'])) throw new \RuntimeException('无法读取模板库。');
    return $d['template_list'];
}
/** Ignore provider-added empty children; keep every meaningful field for comparison. */
function menu_buttons(array $buttons): array {
    return array_map(static function (array $button): array {
        if (empty($button['sub_button'])) unset($button['sub_button']);
        else $button['sub_button'] = menu_buttons($button['sub_button']);
        ksort($button);
        return $button;
    }, $buttons);
}
function menu_preview(array $buttons): void {
    echo '<ul>';
    foreach ($buttons as $button) {
        echo '<li>' . esc_html($button['name']);
        if (!empty($button['sub_button'])) menu_preview($button['sub_button']);
        elseif (isset($button['url'])) echo ' → <a href="' . esc_url($button['url']) . '">' . esc_html($button['url']) . '</a>';
        echo '</li>';
    }
    echo '</ul>';
}
function publish_menu(): void {
    if (!ready()) throw new \RuntimeException('请先完成服务号配置。');
    $old = api('menu/get');
    if (!empty($old['errcode']) && (int)$old['errcode'] !== 46003) throw new \RuntimeException('无法备份当前菜单。');
    if (menu_buttons($old['menu']['button'] ?? []) === menu_buttons(menu()['button'])) return;
    update_option('sscn_official_menu_backup', ['at' => time(), 'menu' => $old], false);
    $d = api('menu/create', menu());
    if (!array_key_exists('errcode', $d) || (int)$d['errcode'] !== 0) throw new \RuntimeException('菜单发布未确认（微信错误码 ' . (int)($d['errcode'] ?? -1) . '），请刷新查看微信端菜单。');
    update_option('sscn_official_menu_published', time(), false);
}
add_action('admin_menu', static function (): void { add_submenu_page('woocommerce', '微信服务号', '微信服务号', 'manage_options', 'sscn-official', __NAMESPACE__ . '\\admin_page'); });
function admin_page(): void {
    if (!current_user_can('manage_options')) return;
    echo '<div class="wrap"><h1>微信服务号</h1>';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        check_admin_referer('sscn-official-admin');
        try {
            $action = sanitize_key($_POST['official_action'] ?? '');
            if ($action === 'publish') { publish_menu(); echo '<div class="notice notice-success"><p>菜单已发布，微信客户端可能缓存旧菜单。</p></div>'; }
            if ($action === 'save') {
                $id = sanitize_text_field(wp_unslash($_POST['template_id'] ?? ''));
                $map = json_decode(wp_unslash($_POST['mapping'] ?? '{}'), true);
                $enabled = !empty($_POST['enabled']);
                if ($enabled || $id) { if (!is_array($map)) throw new \RuntimeException('字段映射须为 JSON 对象。'); validate_template(templates(), $id, $map); }
                $old = notification_settings();
                update_option('sscn_official_notification', ['enabled' => $enabled, 'template_id' => $id, 'mapping' => is_array($map) ? $map : [], 'since' => !empty($old['enabled']) ? $old['since'] : time()], false);
                echo '<div class="notice notice-success"><p>通知设置已保存。只通知启用后的新供货单。</p></div>';
            }
        } catch (\Throwable $e) { echo '<div class="notice notice-error"><p>' . esc_html($e->getMessage()) . '</p></div>'; }
    }
    echo '<p>消息接收：' . esc_html(ready() ? '已配置，等待或使用微信平台回调' : '待配置') . '</p><p>服务器 URL：<code>' . esc_html(callback_url()) . '</code></p><p>微信平台使用安全模式、XML；Token 与 EncodingAESKey 保存在服务器私有配置中。</p>';
    echo '<h2>菜单</h2>'; menu_preview(menu()['button']);
    echo '<form method="post">'; wp_nonce_field('sscn-official-admin'); echo '<button class="button" name="official_action" value="publish">发布以上菜单（替换原菜单）</button></form>';
    $s = notification_settings();
    echo '<h2>供应商微信通知</h2><p>' . esc_html(notification_ready() ? '已启用' : '待配置订单通知模板') . '。供应商须在工作台开启微信提醒并关注服务号。现有短信通知保留。</p>';
    echo '<form method="post">'; wp_nonce_field('sscn-official-admin');
    echo '<input type="hidden" name="official_action" value="save"><p><label><input type="checkbox" name="enabled" value="1" ' . checked(!empty($s['enabled']), true, false) . '> 开启新供货单微信通知</label></p>';
    echo '<p><label>订单通知模板 ID<br><input class="large-text" name="template_id" value="' . esc_attr($s['template_id'] ?? '') . '"></label></p><p><label>模板字段映射<br><textarea name="mapping" rows="5" cols="70">' . esc_textarea(wp_json_encode((object)($s['mapping'] ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</textarea></label></p><p>字段名使用审核模板中的名称；值使用 order（供货单编号）、time（付款时间）、summary（新供货订单，请查看并处理）。不发送收货人姓名、电话或地址。</p><button class="button button-primary">保存通知设置</button></form>';
    echo '<h2>读取模板库</h2><form method="post">'; wp_nonce_field('sscn-official-admin'); echo '<button class="button" name="official_action" value="templates">查看已审核模板</button></form>';
    if (($_POST['official_action'] ?? '') === 'templates') {
        try { foreach (templates() as $t) echo '<h3>' . esc_html($t['title'] ?? '') . '</h3><p><code>' . esc_html($t['template_id'] ?? '') . '</code></p><pre>' . esc_html($t['content'] ?? '') . '</pre>'; }
        catch (\Throwable $e) { echo '<p>' . esc_html($e->getMessage()) . '</p>'; }
    }
    echo '</div>';
}
function set_preference(int $supplier, int $user, bool $enable): void {
    if (!S\authorized($supplier) || !in_array($user, array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_users', true)), true) || $user !== get_current_user_id()) throw new \RuntimeException('此账户未关联该供应商。');
    if ($enable && (!ready() || !openid($user) || !follower(openid($user), true))) throw new \RuntimeException('请使用服务号内的微信登录，并关注“' . account_name() . '”后再开启。');
    S\with_lock('oa-pref' . $supplier, static function () use ($supplier, $user, $enable): void {
        $users = array_diff(array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_wechat_users', true)), [$user]);
        if ($enable) $users[] = $user; update_post_meta($supplier, '_sscn_supply_wechat_users', array_values(array_unique($users)));
    });
}
add_action('template_redirect', static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['sscn_official_preference'])) return;
    if (!is_user_logged_in() || !wp_verify_nonce($_POST['_wpnonce'] ?? '', 'sscn-official-preference')) wp_die('请重新登录后操作。', '', ['response' => 403]);
    try { set_preference(absint($_POST['supplier'] ?? 0), get_current_user_id(), $_POST['sscn_official_preference'] === 'on'); $msg = '微信提醒设置已保存。'; }
    catch (\Throwable $e) { $msg = $e->getMessage(); }
    set_transient('sscn_supply_notice_' . get_current_user_id(), $msg, 60); wp_safe_redirect(add_query_arg('view', 'notifications', S\url())); exit;
}, -11);
add_action('sscn_supplier_notification_preferences', static function (array $ids): void {
    $shown = false;
    foreach ($ids as $id) {
        if (!in_array(get_current_user_id(), array_map('intval', (array)get_post_meta($id, '_sscn_supply_users', true)), true)) continue;
        if (!$shown) { follow_status_html((int)$id, get_current_user_id()); follow_card('supplier'); $shown = true; }
        $on = in_array(get_current_user_id(), array_map('intval', (array)get_post_meta($id, '_sscn_supply_wechat_users', true)), true);
        echo '<form method="post" action="' . esc_url(S\url()) . '"><p>' . esc_html(get_the_title($id)) . ' · 微信接单提醒：' . ($on ? '已开启' : '未开启') . '</p>'; wp_nonce_field('sscn-official-preference');
        echo '<input type="hidden" name="supplier" value="' . (int)$id . '"><button name="sscn_official_preference" value="' . ($on ? 'off' : 'on') . '">' . ($on ? '关闭微信提醒' : '开启微信提醒') . '</button>';
        if (!notification_ready()) echo '<p>店主正在配置供货通知模板，配置完成后才会发送微信通知。</p>';
        echo '</form>';
    }
});
add_action('sscn_supplier_notification_status', static function ($order, int $supplier): void {
    $labels = ['sending' => '发送结果待核对', 'unknown' => '发送结果不确定', 'accepted' => '微信已接受，等待送达回执', 'delivered' => '已送达', 'delivery_failed' => '未送达', 'failed' => '接口拒绝', 'not_following' => '未关注服务号'];
    $found = false; foreach (ledger($order) as $r) if ($r['supplier'] === $supplier) { $found = true; echo '<p>微信提醒（用户 ' . (int)$r['user'] . '）：' . esc_html($labels[$r['status']] ?? $r['status']) . '</p>'; }
    if (!$found) echo '<p>微信提醒：' . esc_html(notification_ready() ? '尚无发送记录' : '待配置订单通知模板') . '</p>';
}, 10, 2);

add_action('sscn_supplier_notification_hint', static function (array $ids): void {
    $user = get_current_user_id();
    foreach ($ids as $id) {
        if (!in_array($user, array_map('intval', (array)get_post_meta($id, '_sscn_supply_users', true)), true)) continue;
        $on = in_array($user, array_map('intval', (array)get_post_meta($id, '_sscn_supply_wechat_users', true)), true);
        // An expired short-lived cache is not evidence that completed setup was undone.
        if (!$on || in_array(follow_status($user)['code'], ['unlinked', 'not_following'], true)) {
            echo '<p class="notice">微信接单提醒尚未就绪。<a href="' . esc_url(add_query_arg('view', 'notifications', S\url())) . '">设置微信通知</a></p>';
            break;
        }
    }
});
