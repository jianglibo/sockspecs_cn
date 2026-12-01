<?php
/** Local only; verify identity source and user-list permission boundaries. */
use SockSpecsCN\Auth as A;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local only');
function auc_ok($ok, $message) { if (!$ok) throw new RuntimeException($message); echo "PASS $message\n"; }
$staff = get_current_user_id(); $ids = [];
add_filter('pre_wp_mail', '__return_true', 99);
try {
    foreach (['administrator','customer'] as $role) {
        $id = wp_insert_user(['user_login'=>'phone_column_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(40),'role'=>$role]);
        if (is_wp_error($id)) throw new RuntimeException('Fixture failed');
        $ids[] = $id;
    }
    [$admin, $customer] = $ids;
    wp_set_current_user($admin);
    $columns = apply_filters('manage_users_columns', ['username'=>'用户名','email'=>'邮箱','role'=>'角色']);
    auc_ok(array_keys($columns) === ['username','email','sscn_bound_phone','role'], 'bound phone follows email');
    $cell = static fn($id) => apply_filters('manage_users_custom_column', '', 'sscn_bound_phone', $id);
    update_user_meta($customer, 'billing_phone', '13800000000');
    auc_ok(str_contains($cell($customer), '未绑定'), 'delivery phone is not a verified binding');
    $phone = '+86139'.sprintf('%08d', random_int(0,99999999));
    A\locked(static fn() => A\claim($customer, 'phone', $phone));
    auc_ok($cell($customer) === substr($phone, 3), 'staff sees actual bound phone in familiar format');
    auc_ok(apply_filters('manage_users_custom_column', 'unchanged', 'other', $customer) === 'unchanged', 'other columns preserved');
    wp_set_current_user($customer);
    auc_ok($cell($customer) === '—' && $cell($admin) === '—', 'customers cannot use formatter to disclose identities');
    auc_ok(!isset(apply_filters('manage_users_columns', [])['sscn_bound_phone']), 'nonstaff column absent');
    wp_set_current_user(0); auc_ok($cell($customer) === '—', 'anonymous denied');
    wp_set_current_user($admin); A\drop($customer, 'phone');
    auc_ok(str_contains($cell($customer), '未绑定'), 'unbound phone disappears immediately');
} finally {
    wp_set_current_user($staff); require_once ABSPATH.'wp-admin/includes/user.php';
    foreach ($ids as $id) { A\drop($id, 'phone'); wp_delete_user($id); }
}
