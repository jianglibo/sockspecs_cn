<?php
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;

function user_picker_allowed(int $supplier): bool {
    return current_user_can('manage_woocommerce') && get_post_type($supplier) === 'pc_supplier' && current_user_can('edit_post', $supplier);
}
function supplier_user_label(\WP_User $user): string {
    $parts = [$user->display_name, '@' . $user->user_login];
    if ($user->user_email) $parts[] = $user->user_email;
    $phone = \SockSpecsCN\Auth\identity($user->ID, 'phone');
    if ($phone) $parts[] = \SockSpecsCN\Auth\mask($phone['subject_value']);
    $parts[] = '#' . $user->ID;
    return implode(' · ', $parts);
}
/** Search is read-only; selecting never grants access until the supplier is saved. */
function search_supplier_users(int $supplier, string $term): array {
    if (!user_picker_allowed($supplier)) throw new \RuntimeException('无权搜索关联账户。');
    $term = trim($term);
    if (strlen($term) < 2 || strlen($term) > 100) return [];
    $ids = [];
    try {
        $phone = \SockSpecsCN\Auth\phone($term);
        $id = \SockSpecsCN\Auth\owner('phone', $phone);
        if ($id) $ids[] = $id;
    } catch (\RuntimeException $e) { /* Non-phone input uses the ordinary account fields. */ }
    $matches = get_users(['search' => '*' . $term . '*', 'search_columns' => ['user_login', 'user_email', 'display_name'], 'fields' => 'ID', 'number' => 21, 'orderby' => 'display_name', 'order' => 'ASC']);
    foreach (array_unique(array_merge($ids, $matches)) as $id) {
        $u = get_userdata((int)$id);
        if (!$u || get_user_meta($u->ID, '_sscn_merged_into', true)) continue;
        $out[] = ['id' => $u->ID, 'label' => supplier_user_label($u)];
        if (count($out) === 20) break;
    }
    return $out ?? [];
}
add_action('wp_ajax_sscn_supplier_user_search', static function (): void {
    $supplier = absint($_POST['supplier'] ?? 0);
    if (!user_picker_allowed($supplier)) wp_send_json_error(['message' => '无权搜索关联账户。'], 403);
    check_ajax_referer('sscn-supplier-user-search-' . $supplier, 'nonce');
    $term = isset($_POST['term']) && is_string($_POST['term']) ? sanitize_text_field(wp_unslash($_POST['term'])) : '';
    wp_send_json_success(search_supplier_users($supplier, $term));
});
add_action('admin_enqueue_scripts', static function (): void {
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'post' || $screen->post_type !== 'pc_supplier' || !current_user_can('manage_woocommerce')) return;
    wp_enqueue_script('sscn-supplier-user-picker', plugins_url('../assets/supplier-user-picker.js', __FILE__), [], '1.0.0', true);
});
function supplier_user_picker(int $supplier, array $users): void {
    echo '<div class="sscn-supplier-user-picker" data-supplier="' . $supplier . '" data-nonce="' . esc_attr(wp_create_nonce('sscn-supplier-user-search-' . $supplier)) . '" data-endpoint="' . esc_url(admin_url('admin-ajax.php')) . '">';
    echo '<p><strong>关联人员</strong></p><div class="sscn-supplier-user-selected">';
    foreach ($users as $id) {
        $user = get_userdata($id);
        echo '<p><label><input type="checkbox" name="sscn_supplier_users_selected[]" value="' . (int)$id . '" checked> ' . esc_html($user ? supplier_user_label($user) : '已删除的账户 #' . $id) . '</label></p>';
    }
    echo '</div><input type="hidden" name="sscn_supplier_users_picker" value="1">';
    echo '<div class="sscn-supplier-user-search" hidden><label for="sscn-supplier-user-term">搜索用户</label><p><input id="sscn-supplier-user-term" type="search" class="regular-text" maxlength="100" placeholder="昵称、用户名、邮箱或完整手机号" autocomplete="off"> <button type="button" class="button sscn-supplier-user-search-button">搜索</button></p><p class="sscn-supplier-user-status" role="status" aria-live="polite"></p><ul class="sscn-supplier-user-results"></ul></div>';
    echo '<p class="description">选中人员后保存供应商，关联才会生效。取消勾选并保存可撤销该人员的访问权限。</p><noscript><p>请启用浏览器脚本以搜索并添加人员；已有人员仍可取消勾选后保存。</p></noscript></div>';
}
