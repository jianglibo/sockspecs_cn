<?php
/** Staff-only, previewed customer merges. The source is retired, never deleted. */
namespace SockSpecsCN\AccountMerge;
use SockSpecsCN\Auth as A;
use SockSpecsCN\Commerce\SelectionDraft;
use ParameterCommerce\Referral_Store;
defined('ABSPATH') || exit;
const RETIRED = '_sscn_merged_into';
function check($result): void { if ($result === false || is_wp_error($result)) throw new \RuntimeException('合并未完成，数据已回滚。请重新预览后重试。'); }
function canonical(int $id): int {
    $seen = [];
    while ($next = (int)get_user_meta($id, RETIRED, true)) {
        if (isset($seen[$id]) || count($seen) > 100) return 0;
        $seen[$id] = true; $id = $next;
    }
    return get_userdata($id) ? $id : 0;
}
function blocked(int $id): bool { return $id > 0 && (bool)get_user_meta($id, RETIRED, true); }
add_filter('wp_authenticate_user', static fn($u) => $u instanceof \WP_User && blocked($u->ID) ? new \WP_Error('sscn_merged', '此账户已合并，请使用保留账户的登录方式。') : $u, 110);
add_filter('determine_current_user', static fn($id) => $id && blocked((int)$id) ? false : $id, 110);
add_filter('allow_password_reset', static fn($allow, $id) => blocked((int)$id) ? new \WP_Error('sscn_merged', '此账户已合并，请使用保留账户的登录方式。') : $allow, 110, 2);
add_filter('sscn_referrer_account', __NAMESPACE__ . '\\canonical');

/** Serialize authenticated customer requests with staff merges (not across customers). */
function account_lock(int $id): string { global $wpdb; return 'sscn_account_'.md5(DB_NAME.$wpdb->prefix.':'.$id); }
function lock_accounts(array $ids, callable $fn) {
    global $wpdb; sort($ids); $held=[];
    try {
        foreach (array_unique($ids) as $id) {
            $key=account_lock((int)$id);
            if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)',$key))!==1) throw new \RuntimeException('账户正在使用中，请稍后重试合并。');
            $held[]=$key; clean_user_cache((int)$id);
        }
        return $fn();
    } finally { foreach (array_reverse($held) as $key) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key)); }
}
add_action('init', static function (): void {
    if (defined('WP_CLI') && WP_CLI) return;
    $id=get_current_user_id(); if (!$id || A\privileged($id)) return;
    global $wpdb; $key=account_lock($id);
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)',$key))!==1) wp_die('账户正在处理中，请稍后重试。','', ['response'=>503]);
    add_action('shutdown', static function () use ($key): void { global $wpdb; $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key)); }, PHP_INT_MAX);
    clean_user_cache($id);
    if (blocked($id)) { wp_clear_auth_cookie(); wp_die('此账户已合并，请重新登录。','',['response'=>403]); }
}, -20);
add_filter('send_auth_cookies', static fn($allow,$expire,$expiration,$id) => blocked((int)$id) ? false : $allow, 110, 4);

function staff(): void {
    if (!current_user_can('manage_options') || !current_user_can('edit_users')) throw new \RuntimeException('只有管理员可以合并账户。');
}
function suppliers(int $id): array {
    $result = [];
    foreach (get_posts(['post_type'=>'pc_supplier','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $sid) {
        $users = array_map('intval', (array)get_post_meta($sid, '_sscn_supply_users', true));
        if (in_array($id, $users, true)) $result[$sid] = $users;
    }
    ksort($result); return $result;
}
/** No mutations during preview. This digest is checked again under locks. */
function preview(int $source, int $target): array {
    staff(); global $wpdb;
    if (!$source || !$target || $source === $target) throw new \RuntimeException('请选择两个不同的账户。');
    $out = ['source'=>$source,'target'=>$target,'users'=>[]];
    foreach ([$source,$target] as $id) {
        $u = A\customer($id);
        if(\SockSpecsCN\FoodTool\wallet_ready() && $wpdb->get_var($wpdb->prepare('SELECT id FROM '.\SockSpecsCN\FoodTool\wallet_table('ledger').' WHERE user_id=%d LIMIT 1',$id))) throw new \RuntimeException('账户含 AI 额度或充值账目，请先人工核对，暂不能直接合并。');
        if (array_diff($u->roles, ['customer','subscriber']) || \SockSpecsCN\Registration\pending($id)) throw new \RuntimeException('仅可合并已完成注册的普通顾客账户；员工账户不参与合并。');
        $identities = $wpdb->get_results($wpdb->prepare('SELECT * FROM '.A\table().' WHERE user_id=%d ORDER BY provider', $id), ARRAY_A);
        $orders = [];
        foreach (wc_get_orders(['customer_id'=>$id,'limit'=>-1,'orderby'=>'ID','order'=>'ASC']) as $order) {
            if (!in_array($order->get_status(), ['completed','cancelled','failed','refunded'], true)) throw new \RuntimeException('账户还有未完成订单，请先处理订单再合并。');
            $orders[$order->get_id()] = [$order->get_status(),$order->get_total(),$order->get_total_refunded(),$order->get_date_modified()?->getTimestamp()];
        }
        if (\WC_Payment_Tokens::get_customer_tokens($id)) throw new \RuntimeException('账户有已保存的支付授权，请先解除授权后再合并。');
        $downloads = \WC_Data_Store::load('customer-download')->get_downloads(['user_id'=>$id,'limit'=>1]);
        if ($downloads) throw new \RuntimeException('含数字下载权限的账户暂不支持合并。');
        $session = (new \WC_Session_Handler())->get_session((string)$id, []);
        $cart = maybe_unserialize($session['cart'] ?? []);
        $persistent = get_user_meta($id, '_woocommerce_persistent_cart_'.get_current_blog_id(), true);
        // Clear carts first: avoids silently combining coupons, quantities or stale prices.
        if ($cart || !empty($persistent['cart'])) throw new \RuntimeException('请先清空两个账户的购物车，再合并。选袜清单会尽量保留。');
        $draft = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.SelectionDraft::table().' WHERE owner_key=%s', hash('sha256','account:'.$id)), ARRAY_A);
        $refs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sscn_referral_orders WHERE user_id=%d OR referrer_id=%d ORDER BY order_id", $id,$id), ARRAY_A);
        foreach ($refs as $r) {
            if ($r['state'] === 'reserved') throw new \RuntimeException('账户有尚未结算的推荐奖励，请先处理对应订单。');
            if (in_array((int)$r['user_id'],[$source,$target],true) && in_array((int)$r['referrer_id'],[$source,$target],true)) throw new \RuntimeException('这两个账户之间存在推荐奖励，请先人工核对，不能直接合并。');
        }
        $claims = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sscn_referral_claims WHERE identity_key=%s", 'user:'.$id), ARRAY_A);
        $ledger = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}sscn_referral_ledger WHERE user_id=%d ORDER BY id",$id), ARRAY_A);
        $out['users'][$id] = ['name'=>$u->user_login,'email'=>$u->user_email,'identities'=>$identities,'wx'=>A\wx_bindings($id),'orders'=>$orders,'suppliers'=>suppliers($id),'draft'=>$draft,'refs'=>$refs,'claims'=>$claims,'ledger'=>$ledger,'balance'=>Referral_Store::balance($id),'version'=>(int)get_user_meta($id,'_sscn_auth_version',true)];
    }
    $s = $out['users'][$source]; $t = $out['users'][$target];
    foreach ($s['identities'] as $identity) {
        if ($identity['provider'] === 'email') continue; // Target email explicitly wins.
        foreach ($t['identities'] as $other) if ($identity['provider'] === $other['provider'] && $identity['subject_hash'] !== $other['subject_hash']) throw new \RuntimeException('两个账户绑定了不同手机号或同一应用下的不同微信，请先解除不保留的绑定。');
    }
    foreach ($s['wx'] as $provider=>$value) if (isset($t['wx'][$provider]) && $t['wx'][$provider] !== $value) throw new \RuntimeException('两个账户绑定了不同微信，请先解除不保留的绑定。');
    if ($s['claims'] && $t['claims'] && $s['claims'][0]['order_id'] !== $t['claims'][0]['order_id']) throw new \RuntimeException('两个账户均有首单奖励记录，请先人工核对，不能直接合并。');
    if ($s['suppliers'] && $t['suppliers'] && array_keys($s['suppliers']) !== array_keys($t['suppliers'])) throw new \RuntimeException('两个账户关联了不同供应商，请先核对供应商权限。');
    if (!empty(json_decode($s['draft']['items'] ?? '{}',true)) && !empty(json_decode($t['draft']['items'] ?? '{}',true))) throw new \RuntimeException('两个账户都有选袜清单，请先清空其中一个清单。');
    if (!$t['email'] && !$s['email'] && !$t['identities'] && !$s['identities'] && !$s['wx'] && !$t['wx']) throw new \RuntimeException('合并后必须保留至少一种登录方式。');
    if ($wpdb->last_error) throw new \RuntimeException('无法读取账户数据，请稍后重试。');
    $out['digest'] = hash('sha256',wp_json_encode($out)); return $out;
}
function merge(int $source, int $target, string $digest): void {
    staff(); global $wpdb;
    $ordersTouched = []; $commentsTouched = []; $suppliersTouched = [];
    $mute = static fn() => false;
    add_filter('send_email_change_email', $mute, 999);
    try {
    lock_accounts([$source,$target], static function () use ($source,$target,$digest,&$ordersTouched,&$commentsTouched,&$suppliersTouched): void {
    A\locked(static function () use ($source,$target,$digest,&$ordersTouched,&$commentsTouched,&$suppliersTouched): void {
        SelectionDraft::locks([hash('sha256','account:'.$source),hash('sha256','account:'.$target)], static function () use ($source,$target,$digest,&$ordersTouched,&$commentsTouched,&$suppliersTouched): void {
            global $wpdb;
            // Referrals owns the outer transaction and mutex; order saves do not change status.
            try {
                Referral_Store::transaction(static function () use ($source,$target,$digest,&$ordersTouched,&$commentsTouched,&$suppliersTouched): void {
                    global $wpdb;
                    $p = preview($source,$target);
                    if (!hash_equals($p['digest'],$digest)) throw new \RuntimeException('账户数据已变化，请重新预览后确认。');
                    // Refuse nontransactional installations rather than offering partial rollback.
                    $engines = $wpdb->get_col($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like($wpdb->prefix).'%'));
                    if (array_diff($engines,['InnoDB'])) throw new \RuntimeException('数据库包含非事务表，暂不能安全合并。');
                    $s=$p['users'][$source]; $t=$p['users'][$target];
                    foreach (array_keys($s['orders']) as $oid) {
                        $order=wc_get_order($oid); $ordersTouched[]=$oid;
                        $order->set_customer_id($target); $order->update_meta_data('_sscn_merged_customer_from',$source); check($order->save());
                    }
                    foreach (['ledger'=>['user_id'],'orders'=>['user_id','referrer_id']] as $suffix=>$columns) foreach ($columns as $column) check($wpdb->update($wpdb->prefix.'sscn_referral_'.$suffix,[$column=>$target],[$column=>$source]));
                    if ($s['claims'] && !$t['claims']) { $claim=$s['claims'][0]; $claim['identity_key']='user:'.$target; check($wpdb->insert($wpdb->prefix.'sscn_referral_claims',$claim)); }
                    // Source claim/email history is retained, preventing reuse of first-order eligibility.
                    foreach ($s['identities'] as $identity) {
                        if ($identity['provider']==='email' && $t['email']) { check($wpdb->delete(A\table(),['id'=>$identity['id']])); continue; }
                        if (A\identity($target,$identity['provider'])) check($wpdb->delete(A\table(),['id'=>$identity['id']]));
                        else check($wpdb->update(A\table(),['user_id'=>$target],['id'=>$identity['id']]));
                    }
                    foreach ($s['wx'] as $provider=>$value) {
                        $key='_sscn_wechat_'.substr($provider,3); update_user_meta($target,$key,$value); delete_user_meta($source,$key);
                    }
                    if (!$t['email'] && $s['email']) {
                        check(wp_update_user(['ID'=>$source,'user_email'=>'']));
                        check(wp_update_user(['ID'=>$target,'user_email'=>$s['email']]));
                        // profile_update deliberately drops stale email identity; re-establish only verified proof.
                        foreach ($s['identities'] as $identity) if ($identity['provider']==='email' && $identity['subject_value']===strtolower($s['email'])) A\claim($target,'email',$identity['subject_value']);
                    }
                    // Keep target profile/password. Fill only missing delivery/profile fields.
                    foreach (get_user_meta($source) as $key=>$values) {
                        if ((str_starts_with($key,'billing_') || str_starts_with($key,'shipping_') || in_array($key,['first_name','last_name'],true)) && get_user_meta($target,$key,true)==='') update_user_meta($target,$key,maybe_unserialize($values[0]));
                    }
                    foreach ($s['suppliers'] as $sid=>$users) {
                        $suppliersTouched[]=$sid;
                        update_post_meta($sid,'_sscn_supply_users',array_values(array_unique(array_map(static fn($id)=>$id===$source?$target:$id,$users))));
                    }
                    if (!empty(json_decode($s['draft']['items'] ?? '{}',true))) {
                        check($wpdb->delete(SelectionDraft::table(),['owner_key'=>hash('sha256','account:'.$target)]));
                        check($wpdb->update(SelectionDraft::table(),['owner_key'=>hash('sha256','account:'.$target),'revision'=>(int)$s['draft']['revision']+1],['owner_key'=>hash('sha256','account:'.$source)]));
                    }
                    foreach ($wpdb->get_col($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} WHERE user_id=%d AND comment_type IN ('','comment','review')",$source)) as $commentId) {
                        $commentsTouched[]=$commentId;
                        check(wp_update_comment(['comment_ID'=>$commentId,'user_id'=>$target],true));
                    }
                    // Preserve coupon per-user usage limits when history moves to the target.
                    $couponIds=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_used_by' AND meta_value=%s",(string)$source));
                    foreach ($couponIds as $cid) { $suppliersTouched[]=(int)$cid; update_post_meta((int)$cid,'_used_by',(string)$target,(string)$source); }
                    update_user_meta($source,RETIRED,$target);
                    update_user_meta($source,'_sscn_merge_audit',['at'=>gmdate('c'),'by'=>get_current_user_id(),'target'=>$target,'source_email'=>$s['email'],'orders'=>array_keys($s['orders']),'balance'=>$s['balance'],'digest'=>$digest]);
                    A\changed($source); A\changed($target);
                    \WP_Session_Tokens::get_instance($source)->destroy_all(); \WP_Session_Tokens::get_instance($target)->destroy_all();
                    // No carts are dropped (preview required them empty). Remove old session coupons/credit selections.
                    $sessions=new \WC_Session_Handler(); $sessions->delete_session((string)$source); $sessions->delete_session((string)$target);
                    do_action('sscn_account_merge_before_commit',$source,$target); // Local fault-injection coverage.
                    if ($wpdb->last_error) throw new \RuntimeException('合并未完成，数据已回滚。');
                });
            } finally {
                foreach ([$source,$target] as $id) { clean_user_cache($id); delete_transient('wc_customer_total_spent_'.$id); delete_transient('wc_customer_order_count_'.$id); }
                foreach ($ordersTouched as $id) { clean_post_cache($id); wc_delete_shop_order_transients($id); if (class_exists('Automattic\\WooCommerce\\Caches\\OrderCache')) wc_get_container()->get(\Automattic\WooCommerce\Caches\OrderCache::class)->remove($id); }
                foreach ($commentsTouched as $id) clean_comment_cache($id);
                foreach ($suppliersTouched as $id) clean_post_cache($id);
            }
        });
    });
    });
    } finally { remove_filter('send_email_change_email', $mute, 999); }
}

add_action('admin_menu', static function (): void { add_users_page('合并账户','合并账户','manage_options','sscn-account-merge',__NAMESPACE__.'\\page'); });
add_filter('user_row_actions', static function ($actions,$user) {
    if (current_user_can('manage_options') && !A\privileged($user->ID) && !blocked($user->ID)) $actions['sscn_merge']='<a href="'.esc_url(add_query_arg(['page'=>'sscn-account-merge','source'=>$user->ID],admin_url('users.php'))).'">合并账户（#'.esc_html((string)$user->ID).'）</a>';
    return $actions;
},10,2);
function page(): void {
    staff(); $p=null; $source=absint($_REQUEST['source'] ?? 0); $target=absint($_REQUEST['target'] ?? 0);
    echo '<div class="wrap"><h1>合并账户</h1><p>将重复账户的订单、购物余额和登录绑定归入保留账户。旧账户停用并保留合并记录。请先核实两个账户属于同一人，并取得本人同意。</p>';
    if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
        check_admin_referer('sscn-account-merge');
        try {
            if (($_POST['operation'] ?? '')==='merge') {
                if (($_POST['verified'] ?? '')!=='yes') throw new \RuntimeException('请核对账户归属并确认合并。');
                merge($source,$target,sanitize_text_field(wp_unslash($_POST['digest'] ?? '')));
                echo '<div class="notice notice-success"><p>已合并。保留账户 #'.esc_html((string)$target).'；双方需要重新登录。</p></div>';
            } else $p=preview($source,$target);
        } catch (\Throwable $e) { echo '<div class="notice notice-error"><p>'.esc_html($e instanceof \RuntimeException?$e->getMessage():'操作未完成，请重新预览后重试。').'</p></div>'; }
    }
    echo '<form method="post">'; wp_nonce_field('sscn-account-merge');
    echo '<p><label>重复账户 ID（合并后停用） <input type="number" min="1" required name="source" value="'.esc_attr((string)$source).'"></label></p><p><label>保留账户 ID <input type="number" min="1" required name="target" value="'.esc_attr((string)$target).'"></label></p><button name="operation" value="preview" class="button">预览合并</button></form>';
    if ($p) {
        echo '<h2>合并预览</h2><table class="widefat"><thead><tr><th>账户</th><th>邮箱</th><th>手机 / 微信绑定</th><th>订单数</th><th>购物余额</th><th>供应商编号</th></tr></thead><tbody>';
        foreach ($p['users'] as $id=>$u) {
            $phone=A\identity($id,'phone');
            echo '<tr><td>'.esc_html(($id===$source?'停用：':'保留：').$u['name'].' (#'.$id.')').'</td><td>'.esc_html($u['email'] ?: '未绑定').'</td><td>'.esc_html(($phone?A\mask($phone['subject_value']):'无手机').' / '.(count($u['wx'])?'已绑定微信':'无微信')).'</td><td>'.count($u['orders']).'</td><td>'.wp_kses_post(wc_price($u['balance']/100)).'</td><td>'.esc_html(implode('、',array_keys($u['suppliers'])) ?: '无').'</td></tr>';
        }
        echo '</tbody></table><p>保留账户的密码和邮箱优先；若没有邮箱，采用重复账户的邮箱。重复账户的旧密码不再可用，旧邮箱不再作为登录入口（被保留的邮箱除外）。订单原始收件信息和历史优惠记录不变，不会重新发放奖励。</p><form method="post">';wp_nonce_field('sscn-account-merge');
        foreach (['source'=>$source,'target'=>$target,'digest'=>$p['digest']] as $k=>$v) echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr((string)$v).'">';
        echo '<p><label><input type="checkbox" name="verified" value="yes" required> 已核实是同一人，取得本人同意，并确认上述账户和供应商权限</label></p><button class="button button-primary" name="operation" value="merge">确认合并到 #'.esc_html((string)$target).'</button></form>';
    }
    echo '</div>';
}

function profile_note($user): void {
    if (!current_user_can('manage_options')) return;
    $audit=get_user_meta($user->ID,'_sscn_merge_audit',true);
    if (!is_array($audit)) return;
    echo '<h2>账户合并记录</h2><p>此账户已停用，合并至 <a href="'.esc_url(get_edit_user_link((int)$audit['target'])).'">账户 #'.esc_html((string)$audit['target']).'</a>。时间：'.esc_html($audit['at']).'；操作人 #'.esc_html((string)$audit['by']).'；迁移订单 '.count($audit['orders']).' 笔；迁移余额 '.wp_kses_post(wc_price($audit['balance']/100)).'。</p>';
}
add_action('edit_user_profile',__NAMESPACE__.'\\profile_note');
