<?php
namespace SockSpecsCN\Supply;

defined('ABSPATH') || exit;
require_once __DIR__ . '/supplier-user-picker.php';

function field(string $name, string $label, string $value = '', string $type = 'text'): void {
    echo '<p><label>' . esc_html($label) . '<br><input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"></label></p>';
}
add_action('add_meta_boxes', static function (): void {
    add_meta_box('sscn-supplier-access', '供货工作台', __NAMESPACE__ . '\\supplier_box', 'pc_supplier', 'normal', 'high');
    $screens = ['shop_order'];
    if (function_exists('wc_get_page_screen_id')) $screens[] = wc_get_page_screen_id('shop-order');
    foreach (array_unique($screens) as $screen) add_meta_box('sscn-supply-order', '供应商与包裹', __NAMESPACE__ . '\\order_box', $screen, 'normal', 'default');
});
function supplier_box($post): void {
    if (!current_user_can('manage_woocommerce')) return;
    wp_nonce_field('sscn-supplier-settings', 'sscn_supplier_nonce');
    echo '<p><label><input type="checkbox" name="sscn_supplier_enabled" value="1" ' . checked(get_post_meta($post->ID, '_sscn_supply_enabled', true), 'yes', false) . '> 允许该供应商登录工作台</label></p>';
    field('sscn_supplier_phone', '新供货单短信通知手机号', (string) get_post_meta($post->ID, '_sscn_supply_phone', true), 'tel');
    $users = array_filter(array_map('intval', (array) get_post_meta($post->ID, '_sscn_supply_users', true)));
    supplier_user_picker((int)$post->ID, $users);
    do_action('sscn_supplier_admin_follow_status', (int)$post->ID, $users);
    echo '<p><button class="button" name="sscn_new_invite" value="1">保存并生成一次性邀请链接</button></p><p>链接有效期为48小时，登录后确认加入。重新生成会使旧邀请失效。</p>';
    $key = 'sscn_invite_display_' . get_current_user_id() . '_' . $post->ID;
    if ($link = get_transient($key)) echo '<p><input class="large-text" readonly value="' . esc_attr($link) . '"></p>';
    echo '<p><a href="' . esc_url(url()) . '">打开供应商工作台</a> · <a href="' . esc_url(admin_url('admin.php?page=sscn-supply')) . '">查看供货单</a></p>';
    echo '<p>短信状态：' . esc_html(sms_ready() ? '接口已配置（实际发送结果见供货单）' : '未配置；不会发送短信') . '</p>';
}
add_action('save_post_pc_supplier', static function ($id): void {
    if (!user_picker_allowed((int)$id) || wp_is_post_autosave($id) || wp_is_post_revision($id) || !wp_verify_nonce($_POST['sscn_supplier_nonce'] ?? '', 'sscn-supplier-settings')) return;
    try {
        $phone = trim((string) wp_unslash($_POST['sscn_supplier_phone'] ?? ''));
        if ($phone && !preg_match('/^1[3-9][0-9]{9}$/D', $phone)) throw new \RuntimeException('请填写有效的中国大陆手机号。');
        $users = (array) get_post_meta($id, '_sscn_supply_users', true);
        if (isset($_POST['sscn_supplier_users_picker'])) {
            $selected = $_POST['sscn_supplier_users_selected'] ?? [];
            if (!is_array($selected)) throw new \RuntimeException('请选择有效的关联用户。');
            $users = [];
            foreach ($selected as $value) {
                if (!is_scalar($value) || !ctype_digit((string)$value) || (int)$value < 1) throw new \RuntimeException('请选择有效的关联用户。');
                $users[] = (int)$value;
            }
        } elseif (isset($_POST['sscn_supplier_users'])) {
            // Support forms opened before deployment.
            $raw = trim((string) wp_unslash($_POST['sscn_supplier_users']));
            if ($raw && !preg_match('/^[0-9,，\s]+$/u', $raw)) throw new \RuntimeException('请选择有效的关联用户。');
            $users = array_filter(array_map('intval', preg_split('/[,，\s]+/u', $raw)));
        }
        $users = array_values(array_unique($users));
        foreach ($users as $user) {
            if (!get_userdata($user)) throw new \RuntimeException('关联用户不存在：' . $user);
            if (get_user_meta($user, '_sscn_merged_into', true)) throw new \RuntimeException('该账户已合并，请选择保留的账户。');
        }
        with_lock('supplier' . $id, static function () use ($id, $phone, $users): void {
            update_post_meta($id, '_sscn_supply_phone', $phone); update_post_meta($id, '_sscn_supply_users', $users);
            update_post_meta($id, '_sscn_supply_enabled', isset($_POST['sscn_supplier_enabled']) ? 'yes' : 'no');
        });
        if (isset($_POST['sscn_new_invite'])) set_transient('sscn_invite_display_' . get_current_user_id() . '_' . $id, invite((int) $id), 300);
    } catch (\Throwable $e) { wp_die(esc_html($e->getMessage()), '供应商设置未保存', ['back_link' => true]); }
}, 30);
function order_box($object): void {
    if (!current_user_can('manage_woocommerce')) return;
    $order = $object instanceof \WC_Order ? $object : wc_get_order($object->ID);
    if (!$order) return;
    $s = state($order);
    if (!$s) echo '<p>尚未生成供货单。仅为功能启用后的已付款订单自动生成。</p>';
    else {
        customer_render($order);
        if ($reason = hold($order, $s)) echo '<p><strong>' . esc_html($reason) . '</strong></p>';
    }
    echo '<p><a class="button" href="' . esc_url(add_query_arg('order', $order->get_id(), url())) . '">查看／处理供货单</a></p>';
}
add_action('admin_menu', static function (): void {
    add_submenu_page('woocommerce', '供应商供货单', '供应商供货单', 'manage_woocommerce', 'sscn-supply', __NAMESPACE__ . '\\admin_page');
});
function admin_page(): void {
    echo '<div class="wrap"><h1>供应商供货单</h1><p><a class="button" href="' . esc_url(admin_url('edit.php?post_type=pc_supplier')) . '">管理供应商及登录人员</a> <a class="button" href="' . esc_url(url()) . '">打开工作台</a></p>';
    echo '<p><a class="button" href="' . esc_url(add_query_arg(['view'=>'settlements','supplier'=>absint($_GET['supplier'] ?? 0)], url())) . '">供货对账</a></p>';
    if (!sms_ready()) echo '<div class="notice notice-warning"><p>短信接口尚未配置。供货单正常生成，通知状态保留为“待配置”。</p></div>';
    echo '<p>按供应商分单；仅处理功能启用后的已付款订单。已发货不会自动将整单标为完成。</p>';
    $page = max(1, absint($_GET['paged'] ?? 1));
    $result = wc_get_orders(['limit' => 20, 'paged' => $page, 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => [['key' => META, 'compare' => 'EXISTS']]]);
    foreach ($result->orders as $order) {
        $s = state($order);
        echo '<p><a href="' . esc_url(add_query_arg('order', $order->get_id(), url())) . '">订单 #' . esc_html($order->get_order_number()) . '</a> · ' . count($s['parcels']) . ' 个供应商';
        if ($reason = hold($order, $s)) echo ' · ' . esc_html($reason);
        echo '</p>';
    }
    if (!$result->total) echo '<p>暂时没有供货单。</p>';
    echo wp_kses_post((string) paginate_links(['base' => add_query_arg('paged', '%#%'), 'current' => $page, 'total' => $result->max_num_pages]));
    echo '</div>';
}
function form_start(string $action, int $order = 0, int $supplier = 0, int $revision = 0): void {
    echo '<form method="post" action="' . esc_url(url()) . '">';
    wp_nonce_field('sscn-supply-action');
    foreach (['supply_action' => $action, 'order' => $order, 'supplier' => $supplier, 'revision' => $revision, 'pagenum' => max(1, absint($_GET['pagenum'] ?? 1))] as $key => $value) echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '">';
}
function statuses(): array { return ['pending' => '待接单', 'accepted' => '待发货', 'issue' => '缺货／异常', 'shipped' => '已发货']; }
function parcel_html($order, int $supplier, array $p): void {
    if (!authorized($supplier)) return;
    $s = state($order); $reason = hold($order, $s);
    echo '<article><h2>供货单 ' . esc_html($order->get_order_number() . '-' . $supplier) . ' · ' . esc_html(statuses()[$p['status']]) . '</h2>';
    if (current_user_can('manage_woocommerce')) echo '<p>供应商：' . esc_html(get_the_title($supplier)) . '</p>';
    echo '<div class="supply-items">';
    foreach ($p['items'] as $item_id => $line) {
        $unit = $p['finance']['prices'][$item_id] ?? null;
        echo '<section class="supply-item">' . (!empty($line['image']) ? '<img width="64" height="64" alt="" src="' . esc_url($line['image']) . '">' : '') . '<div><strong>' . esc_html($line['name']) . '</strong><br>原厂型号：' . esc_html($line['model']) . '<br>' . esc_html($line['spec']) . '<br><strong>' . (int)$line['quantity'] . ' 双</strong> · 单价 ' . esc_html(yuan($unit)) . ' · 小计 ' . esc_html(yuan($unit === null ? null : $unit * $line['quantity'])) . '</div></section>';
        $order_item = $order->get_item($item_id);
        $current_product = $order_item ? $order_item->get_product() : false;
        if ($current_product && supplier_for($current_product) === $supplier) {
            echo '<details><summary>此规格供货状态</summary>';
            availability_control($current_product, $supplier, availability_state($current_product->get_parent_id() ?: $current_product->get_id()));
            echo '</details>';
        }
    }
    echo '</div>';
    echo '<p><a class="button" href="'.esc_url(add_query_arg(['view'=>'availability','supplier'=>$supplier],url())).'">管理商品缺货状态</a></p>';
    replacement_html($order, $supplier, $p);
    // Never expose address for cancelled/refunded orders. Shipping address includes only fulfillment data.
    if (active_order($order) && !$reason) {
        echo '<h3>收货信息</h3><p>' . wp_kses_post($order->get_formatted_shipping_address() ?: $order->get_formatted_billing_address()) . '</p><p>' . esc_html($order->get_shipping_phone() ?: $order->get_billing_phone()) . '</p>';
        $copy = wp_strip_all_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $order->get_formatted_shipping_address() ?: $order->get_formatted_billing_address())) . "\n" . ($order->get_shipping_phone() ?: $order->get_billing_phone());
        echo '<button type="button" data-supply-copy="' . esc_attr($copy) . '" hidden>复制收货信息</button>';
        if ($order->get_customer_note()) echo '<p>客户备注：' . esc_html($order->get_customer_note()) . '</p>';
    }
    finance_html($order, $supplier, $p);
    if (!empty($p['issue'])) echo '<p>异常反馈：' . esc_html($p['issue']) . '</p>';
    if ($reason) echo '<p class="notice">' . esc_html($reason) . '</p>';
    if ($p['status'] === 'shipped') echo '<p>' . esc_html($p['carrier'] . ' · ' . $p['tracking']) . '</p>';
    elseif (!$reason) {
        if (in_array($p['status'], ['pending', 'issue'], true)) { form_start('accept', $order->get_id(), $supplier, $p['revision']); echo '<button>确认接单</button></form>'; }
        if ($p['status'] === 'accepted') {
            form_start('ship', $order->get_id(), $supplier, $p['revision']);
            field('carrier', '快递公司'); field('tracking', '运单号');
            echo '<p><label><input type="checkbox" name="all_items" value="1" required> 本供货单全部商品已装入包裹，规格与数量核对无误</label></p><button>确认已发货</button></form>';
        }
        echo '<details><summary>报告缺货或其他问题</summary>';
        form_start('issue', $order->get_id(), $supplier, $p['revision']);
        echo '<p><label>缺货或其他问题<br><textarea name="note" maxlength="1000" required></textarea></label></p><button>反馈问题</button></form><p>未经客户授权的换色或其他商品调整，请先联系店主。</p></details>';
    }
    if (current_user_can('manage_woocommerce')) {
        do_action('sscn_supplier_notification_status', $order, $supplier);
        $labels = ['pending' => '等待发送', 'sent' => '平台已接受', 'unconfigured' => '待配置', 'failed' => '发送失败', 'unknown' => '发送结果不确定，请先核对', 'sending' => '发送结果待核对', 'skipped' => '无需发送'];
        echo '<p>短信：' . esc_html($labels[$p['sms']['status']] ?? $p['sms']['status']) . '</p>';
        if (!in_array($p['sms']['status'], ['sent', 'sending', 'unknown'], true) && !$reason && $p['status'] === 'pending') { form_start('retry_sms', $order->get_id(), $supplier); echo '<button>重试短信通知</button></form>'; }
    }
    echo '</article>';
}
function portal_content(): void {
    $supplier = absint($_REQUEST['supplier'] ?? 0);
    $token = is_string($_GET['invite'] ?? null) ? $_GET['invite'] : '';
    if (!is_user_logged_in()) {
        $next = $token ? add_query_arg(['supplier' => $supplier, 'invite' => $token], url()) : url();
        echo '<h2>登录供货工作台</h2>';
        $kind = \SockSpecsCN\Commerce\login_kind();
        if (\SockSpecsCN\Commerce\login_ready($kind)) echo '<div class="sscn-wechat-login">' . \SockSpecsCN\Commerce\login_link($next) . '</div>';
        else echo '<p>微信登录尚未开放，可以先使用已关联的账户登录。</p>';
        wp_login_form(['redirect' => $next]);
        echo '<p>尚无账户？<a href="' . esc_url(wc_get_page_permalink('myaccount')) . '">注册账户</a>后，重新打开邀请链接即可。</p>';
        return;
    }
    if ($token) {
        echo '<p>当前账户：' . esc_html(wp_get_current_user()->display_name) . '</p>';
        form_start('join', 0, $supplier); echo '<input type="hidden" name="token" value="' . esc_attr($token) . '"><button>确认加入供应商工作台</button></form>'; return;
    }
    if ($notice = get_transient('sscn_supply_notice_' . get_current_user_id())) { delete_transient('sscn_supply_notice_' . get_current_user_id()); echo '<p class="notice">' . esc_html($notice) . '</p>'; }
    $ids = suppliers_for_user();
    if (!$ids) { echo '<p>此账户尚未关联供应商，请联系店主发送邀请。</p>'; return; }
    if (($_GET['view'] ?? '') === 'notifications') {
        echo '<h2>微信通知设置</h2>';
        do_action('sscn_supplier_notification_preferences', $ids);
        list_return_button($ids);
        return;
    }
    do_action('sscn_supplier_notification_hint', $ids);
    $order_id = absint($_GET['order'] ?? 0);
    if ($order_id) {
        $order = wc_get_order($order_id); $s = $order ? state($order) : [];
        $visible = array_intersect(array_keys($s['parcels'] ?? []), $ids);
        if (!current_user_can('manage_woocommerce') && !$visible) { echo '<p>供货单不存在或无权访问。</p>'; list_return_button($ids); return; }
        if (!$s && current_user_can('manage_woocommerce')) { form_start('create', $order_id); echo '<button>重试生成供货单</button></form>'; list_return_button($ids); return; }
        foreach ($visible as $sid) parcel_html($order, (int) $sid, $s['parcels'][$sid]);
        if (current_user_can('manage_woocommerce')) {
            if (!empty($s['unassigned'])) echo '<p class="notice">有商品未关联有效供应商。请先在商品编辑页补齐供应商，再重新分配。</p>';
            if ($s && hold($order, $s)) { form_start('rebuild', $order_id); echo '<p>仅在所有供应商尚未接单时可重新分配。已接单的异常订单请先协调处理。</p><button>核对后重新分配</button></form>'; }
            echo '<details><summary>操作记录</summary>';
            foreach ($s['events'] ?? [] as $e) echo '<p>' . esc_html(wp_date('Y-m-d H:i', $e['at']) . ' · 用户 ' . $e['user'] . ' · 供应商 ' . $e['supplier'] . ' · ' . $e['event']) . '</p>';
            echo '</details>';
        }
        list_return_button($ids);
        return;
    }
    $supplier = in_array($supplier, $ids, true) ? $supplier : (int) $ids[0];
    if (in_array($_GET['view'] ?? '', ['availability','shortages'], true)) { availability_list($supplier, $ids); return; }
    if (($_GET['view'] ?? '') === 'settlements') { settlement_list($supplier, $ids); return; }
    if (count($ids) > 1) { echo '<nav>'; foreach ($ids as $id) echo '<a class="button" href="' . esc_url(add_query_arg('supplier', $id, url())) . '">' . esc_html(get_the_title($id)) . '</a> '; echo '</nav>'; }
    $page = max(1, absint($_GET['pagenum'] ?? 1)); $result = orders_for($supplier, $page);
    if (!$result->total) echo '<p>目前没有分配给您的供货单。</p>';
    foreach ($result->orders as $order) {
        $s = state($order); if (!isset($s['parcels'][$supplier])) continue;
        echo '<article><a href="' . esc_url(add_query_arg(['order' => $order->get_id(), 'supplier' => $supplier, 'pagenum' => $page], url())) . '">供货单 ' . esc_html($order->get_order_number() . '-' . $supplier) . '</a> · ' . esc_html(statuses()[$s['parcels'][$supplier]['status']]) . '<p>' . count($s['parcels'][$supplier]['items']) . ' 种规格，共 ' . (int)array_sum(array_column($s['parcels'][$supplier]['items'], 'quantity')) . ' 双</p>';
        finance_html($order, $supplier, $s['parcels'][$supplier], true);
        echo '<p>' . esc_html(\SockSpecsCN\Commerce\ColorSubstitution::consent_text($order)) . '</p></article>';
    }
    echo wp_kses_post((string) paginate_links(['base' => add_query_arg(['supplier' => $supplier, 'pagenum' => '%#%'], url()), 'current' => $page, 'total' => $result->max_num_pages]));
}
add_action('template_redirect', static function (): void {
    if (!portal_request()) return;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    nocache_headers(); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow'); header('X-Frame-Options: DENY');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!is_user_logged_in()) { wp_safe_redirect(url()); exit; }
        check_admin_referer('sscn-supply-action');
        $id = absint($_POST['order'] ?? 0); $supplier = absint($_POST['supplier'] ?? 0); $action = sanitize_key($_POST['supply_action'] ?? '');
        try {
            if ($action === 'join') claim_invite($supplier, (string) wp_unslash($_POST['token'] ?? ''));
            elseif (str_starts_with($action, 'availability_')) availability_update($supplier, absint($_POST['target'] ?? 0), substr($action, 13), absint($_POST['revision'] ?? 0), !empty($_POST['confirm_all']));
            elseif ($action === 'rebuild') rebuild($id);
            elseif ($action === 'create' && current_user_can('manage_woocommerce')) create($id);
            elseif (str_starts_with($action, 'finance_')) finance_update($id, $supplier, $action, absint($_POST['revision'] ?? 0), wp_unslash($_POST));
            elseif ($action === 'retry_sms' && current_user_can('manage_woocommerce')) retry_sms($id, $supplier);
            else update_parcel($id, $supplier, $action, absint($_POST['revision'] ?? 0), wp_unslash($_POST));
            $notice = '已保存。';
        } catch (\Throwable $e) { $notice = $e->getMessage(); }
        set_transient('sscn_supply_notice_' . get_current_user_id(), $notice, 60);
        if (str_starts_with($action, 'availability_')) { wp_safe_redirect(add_query_arg(['view'=>(($_POST['return_view']??'')==='shortages'?'shortages':'availability'),'supplier'=>$supplier,'q'=>sanitize_text_field(wp_unslash(is_string($_POST['q']??null)?$_POST['q']:'')),'pagenum'=>max(1,absint($_POST['pagenum']??1))], url())); exit; }
        wp_safe_redirect($id ? add_query_arg(['order' => $id, 'supplier' => $supplier, 'pagenum' => max(1, absint($_POST['pagenum'] ?? 1))], url()) : url()); exit;
    }
    status_header(200);
    portal_document(); exit;
}, 5);
add_action('woocommerce_account_dashboard', static function (): void {
    if (suppliers_for_user()) echo '<p><a class="button" href="' . esc_url(url()) . '">进入供应商工作台</a></p>';
});

function portal_document(): void {
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>供应商工作台 · 索克派</title><style>body{font:16px/1.6 system-ui,sans-serif;color:#20332d;background:#f6f7f4;margin:0}main{max-width:960px;margin:auto;padding:24px}h1{font-size:26px}article{background:white;border:1px solid #dce3dd;border-radius:12px;padding:20px;margin:20px 0}table{width:100%;border-collapse:collapse}td,th{padding:10px 5px;border-bottom:1px solid #eee;text-align:left;overflow-wrap:anywhere}button,.button{background:#285345;color:white;border:0;border-radius:6px;padding:10px 16px;display:inline-block;text-decoration:none;cursor:pointer}input:not([type=checkbox]):not([type=hidden]),textarea{box-sizing:border-box;width:100%;max-width:480px;padding:10px;border:1px solid #aab7af;border-radius:4px}textarea{min-height:90px}.notice{padding:12px;background:#fff1cd}.supply-item{display:flex;gap:12px;padding:16px 0;border-bottom:1px solid #ddd;overflow-wrap:anywhere}.supply-item img{object-fit:contain;flex-shrink:0}.supply-availability{border-top:1px solid #ddd;padding:14px 0}.supply-finance{border-top:1px solid #ddd;margin-top:24px;padding-top:8px}summary{cursor:pointer;padding:12px 0;font-weight:600}fieldset{border:1px solid #ddd;margin:12px 0}button,.button{min-height:44px}button[hidden]{display:none}select{max-width:100%;padding:10px}form{margin:16px 0}.sscn-supply-return{margin:32px 0 16px}.sscn-supply-return .button{min-height:44px;box-sizing:border-box;font-weight:600}a{color:#285345}@media(max-width:600px){main{padding:14px}article{padding:12px}td{font-size:14px}}</style>';
    wp_enqueue_style('sscn-official-follow', plugins_url('../assets/official-follow.css', __FILE__), [], '1.0.0');
    wp_print_styles(['sscn-official-follow']);
    echo '</head><body><main><h1>索克派 · 供应商工作台</h1><p><a href="' . esc_url(url()) . '">供货单列表</a>';
    if (is_user_logged_in() && suppliers_for_user()) echo ' · <a href="' . esc_url(add_query_arg(['view'=>'availability','supplier'=>absint($_GET['supplier'] ?? 0)], url())) . '">商品供货</a> · <a href="' . esc_url(add_query_arg(['view'=>'shortages','supplier'=>absint($_GET['supplier'] ?? 0)], url())) . '">缺货列表</a> · <a href="' . esc_url(add_query_arg(['view'=>'settlements','supplier'=>absint($_GET['supplier'] ?? 0)], url())) . '">供货对账</a> · <a href="' . esc_url(add_query_arg('view', 'notifications', url())) . '">微信通知设置</a>';
    if (is_user_logged_in()) echo ' · <a href="' . esc_url(wp_logout_url(url())) . '">退出登录</a>';
    echo '</p>';
    portal_content(); echo '</main>';
    // This standalone document bypasses wp_head/wp_footer. Print only its own queued script.
    if (wp_script_is('sscn-follow-status', 'enqueued')) wp_print_scripts(['sscn-follow-status']);
    wp_enqueue_script('sscn-supplier-portal', plugins_url('../assets/supplier-portal.js', __FILE__), [], '1.0.0', true);
    wp_print_scripts(['sscn-supplier-portal']);
    echo '</body></html>';
}

function list_return_button(array $ids): void {
    $supplier = absint($_REQUEST['supplier'] ?? 0);
    $supplier = in_array($supplier, $ids, true) ? $supplier : (int)($ids[0] ?? 0);
    $args = ['pagenum' => max(1, absint($_GET['pagenum'] ?? 1))];
    if ($supplier) $args['supplier'] = $supplier;
    echo '<p class="sscn-supply-return"><a class="button" href="' . esc_url(add_query_arg($args, url())) . '">返回供货单列表</a></p>';
}
