<?php
/** Local-only search and access-binding regression tests. No messages or real bindings. */
use SockSpecsCN\Supply as S;
use SockSpecsCN\Auth as A;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local domestic only');
function picker_ok($v, $m) { if (!$v) throw new RuntimeException($m); echo "PASS $m\n"; }
$staff = get_current_user_id(); $post = $_POST; $users = []; $supplier = 0;
add_filter('pre_wp_mail', '__return_true', 99);
$guard = static function () { throw new RuntimeException('No external HTTP'); }; add_filter('pre_http_request', $guard, 99);
try {
    picker_ok(current_user_can('manage_woocommerce'), 'staff capability');
    $tag = bin2hex(random_bytes(5));
    foreach (['a','b'] as $suffix) {
        $id = wp_insert_user(['user_login' => 'picker_' . $tag . $suffix, 'display_name' => '选择测试' . $tag . $suffix, 'user_email' => 'picker_' . $tag . $suffix . '@example.invalid', 'user_pass' => wp_generate_password(), 'role' => 'customer']);
        if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
        $users[] = $id;
    }
    [$a, $b] = $users;
    $supplier = wp_insert_post(['post_type'=>'pc_supplier', 'post_status'=>'private', 'post_title'=>'FIXTURE user picker']);
    A\claim($a, 'phone', '+8613800000000');
    foreach (['picker_' . $tag . 'a', '选择测试' . $tag . 'a', 'picker_' . $tag . 'a@example.invalid', '13800000000', '+86 13800000000'] as $term) {
        picker_ok(in_array($a, array_column(S\search_supplier_users($supplier, $term), 'id')), 'search by account field or verified phone');
    }
    picker_ok(S\search_supplier_users($supplier, '') === [], 'empty search does not list all accounts');
    update_user_meta($b, '_sscn_merged_into', $a);
    picker_ok(!in_array($b, array_column(S\search_supplier_users($supplier, $tag), 'id')), 'merged account excluded');
    delete_user_meta($b, '_sscn_merged_into');
    wp_set_current_user($a);
    try { S\search_supplier_users($supplier, $tag); throw new LogicException('ordinary user search allowed'); }
    catch (RuntimeException $e) { echo "PASS ordinary user search denied\n"; }
    wp_set_current_user($staff);
    $_POST = ['sscn_supplier_nonce'=>wp_create_nonce('sscn-supplier-settings'), 'sscn_supplier_users_picker'=>'1', 'sscn_supplier_users_selected'=>[(string)$a,(string)$b,(string)$a], 'sscn_supplier_enabled'=>'1'];
    wp_update_post(['ID'=>$supplier,'post_title'=>'FIXTURE selection saved']);
    picker_ok(get_post_meta($supplier, '_sscn_supply_users', true) === [$a,$b], 'selected users persisted once');
    wp_set_current_user($a); ob_start(); sscn_supplier_entry(); $entry=ob_get_clean();
    picker_ok(str_contains($entry,'进入供货工作台'), 'linked supplier gets prominent shortcut');
    update_post_meta($supplier,'_sscn_supply_enabled','no'); ob_start(); sscn_supplier_entry(); $entry=ob_get_clean();
    picker_ok($entry==='', 'disabled supplier has no shortcut');
    update_post_meta($supplier,'_sscn_supply_enabled','yes'); wp_set_current_user(0); ob_start(); sscn_supplier_entry(); $entry=ob_get_clean();
    picker_ok($entry==='', 'anonymous visitor has no shortcut'); wp_set_current_user($staff);

    ob_start(); S\supplier_user_picker($supplier, [$a,$b]); $html=ob_get_clean();
    picker_ok(str_contains($html, 'value="'.$a.'" checked') && str_contains($html, 'value="'.$b.'" checked'), 'existing associations displayed as selected');
    ob_start(); S\supplier_box(get_post($supplier)); $box=ob_get_clean();
    picker_ok(str_contains($box, '关联人员的微信通知状态') && str_contains($box, '尚未关联服务号微信身份') && str_contains($box, '打开供应商工作台'), 'complete supplier meta box renders through registered follow-status hook');
    unset($_POST['sscn_supplier_users_selected']);
    wp_update_post(['ID'=>$supplier,'post_title'=>'FIXTURE selection cleared']);
    picker_ok(get_post_meta($supplier, '_sscn_supply_users', true) === [], 'unchecking all revokes associations');
    wp_set_current_user($a); ob_start(); sscn_supplier_entry(); $entry=ob_get_clean();
    picker_ok($entry==='', 'unlinked customer has no shortcut'); wp_set_current_user($staff);

    ob_start(); S\supplier_box(get_post($supplier)); $box=ob_get_clean();
    picker_ok(str_contains($box, '打开供应商工作台') && !str_contains($box, '关联人员的微信通知状态'), 'supplier with no linked users renders completely');
    $_POST['sscn_supplier_users_selected']=[(string)$a]; $_POST['sscn_supplier_nonce']='invalid';
    wp_update_post(['ID'=>$supplier,'post_title'=>'FIXTURE invalid nonce']);
    picker_ok(get_post_meta($supplier, '_sscn_supply_users', true) === [], 'invalid nonce cannot grant access');
    $_POST['sscn_supplier_nonce']=wp_create_nonce('sscn-supplier-settings'); wp_set_current_user($b);
    do_action('save_post_pc_supplier', $supplier);
    picker_ok(get_post_meta($supplier, '_sscn_supply_users', true) === [], 'ordinary user cannot grant access');
} finally {
    wp_set_current_user($staff); $_POST=$post;
    if ($supplier) wp_delete_post($supplier, true);
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($users as $id) wp_delete_user($id);
    remove_filter('pre_http_request', $guard, 99); remove_filter('pre_wp_mail', '__return_true', 99);
}
