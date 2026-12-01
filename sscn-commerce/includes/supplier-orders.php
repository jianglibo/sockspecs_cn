<?php
namespace SockSpecsCN\Supply;

defined('ABSPATH') || exit;

const META = '_sscn_supply';
const INDEX = '_sscn_supply_index';
const ITEM_SUPPLIER = '_sscn_supplier_snapshot';

function enabled(): bool { return (int) get_option('sscn_supply_since', 0) > 0; }
function url(): string { return home_url('/supplier'); }
function valid_supplier(int $id): bool { return $id > 0 && get_post_type($id) === 'pc_supplier' && get_post_status($id) === 'private'; }
function supplier_for($product): int {
    if (!$product) return 0;
    $id = (int) get_post_meta($product->get_parent_id() ?: $product->get_id(), '_pc_supplier_id', true);
    return valid_supplier($id) ? $id : 0;
}
function with_lock(string $scope, callable $callback) {
    global $wpdb;
    $key = 'sscn_supply_' . substr(hash('sha256', $wpdb->prefix . $scope), 0, 40);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $key)) !== 1) throw new \RuntimeException('操作处理中，请稍后重试。');
    try { return $callback(); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key)); }
}
function snapshot($item): void {
    if ($item->meta_exists(ITEM_SUPPLIER)) return;
    $product = $item->get_product();
    $item->add_meta_data(ITEM_SUPPLIER, supplier_for($product), true);
    $model = $product ? $product->get_meta('_pc_selected_supplier_model') : '';
    if (!$model && $product && $product->get_parent_id()) $model = get_post_meta($product->get_parent_id(), '_pc_selected_supplier_model', true);
    $item->add_meta_data('_sscn_original_model', (string) $model, true);
}
add_action('woocommerce_checkout_create_order_line_item', __NAMESPACE__ . '\\snapshot', 30);
// Covers Store API and admin-created lines as well as classic checkout.
add_action('woocommerce_before_order_item_object_save', static function ($item): void {
    if (enabled() && $item instanceof \WC_Order_Item_Product && !$item->get_id()) snapshot($item);
});

function state($order): array { $s = $order->get_meta(META); return is_array($s) ? $s : []; }
function active_order($order): bool {
    return $order && !\SockSpecsCN\FoodTool\wallet_topup($order) && $order->is_paid() && !$order->has_status(['cancelled', 'failed', 'refunded', 'trash']);
}
function specification($item): string {
    $out = [];
    foreach ($item->get_formatted_meta_data('_', true) as $meta) {
        if (str_starts_with((string) $meta->key, 'sscn') || str_starts_with((string) $meta->key, 'pc_')) continue;
        $out[] = wp_strip_all_tags($meta->display_key . '：' . $meta->display_value);
    }
    return implode('；', $out);
}
function fingerprint($order): string {
    $lines = [];
    foreach ($order->get_items() as $id => $item) {
        $lines[$id] = [$item->get_product_id(), $item->get_variation_id(), $item->get_quantity(), $order->get_qty_refunded_for_item($id), specification($item)];
    }
    return hash('sha256', wp_json_encode([$lines, $order->get_address('shipping'), $order->get_address('billing')]));
}
function save_state($order, array $s): void { $order->update_meta_data(META, $s); $order->save_meta_data(); }
function audit(array &$s, string $event, int $supplier): void {
    $s['events'][] = ['at' => time(), 'user' => get_current_user_id(), 'supplier' => $supplier, 'event' => $event];
}

/** One durable order snapshot, grouped by supplier. No changes to price, payment or inventory. */
function create(int $id): void {
    if (!enabled()) return;
    with_lock('order' . $id, static function () use ($id): void {
        $order = wc_get_order($id);
        if (!active_order($order) || $order->get_currency() !== 'CNY' || !$order->get_date_created() || $order->get_date_created()->getTimestamp() < (int) get_option('sscn_supply_since')) return;
        if (state($order)) { queue($order); return; }
        $s = ['version' => 1, 'created' => time(), 'parcels' => [], 'events' => [], 'unassigned' => []];
        foreach ($order->get_items() as $item_id => $item) {
            if (!$item->meta_exists(ITEM_SUPPLIER)) { snapshot($item); $item->save(); }
            $supplier = (int) $item->get_meta(ITEM_SUPPLIER);
            $quantity = (int) $item->get_quantity() + (int) $order->get_qty_refunded_for_item($item_id);
            if ($quantity <= 0) continue;
            $line = ['name' => $item->get_name(), 'model' => $item->get_meta('_sscn_original_model'), 'spec' => specification($item), 'quantity' => $quantity, 'image' => ($item->get_product() ? wp_get_attachment_image_url($item->get_product()->get_image_id(), 'thumbnail') : '')];
            if (!valid_supplier($supplier)) { $s['unassigned'][$item_id] = $line; continue; }
            if (!isset($s['parcels'][$supplier])) $s['parcels'][$supplier] = ['status' => 'pending', 'items' => [], 'sms' => ['status' => 'pending', 'attempts' => 0], 'revision' => 1];
            $s['parcels'][$supplier]['items'][$item_id] = $line;
        }
        foreach ($s['parcels'] as $sid => &$parcel) $parcel['finance'] = finance_snapshot($order, (int)$sid, $parcel);
        unset($parcel);
        $s['fingerprint'] = fingerprint($order);
        audit($s, '生成供货单', 0);
        $order->update_meta_data(INDEX, '|' . implode('|', array_keys($s['parcels'])) . '|');
        save_state($order, $s);
        queue($order);
    });
}
function queue($order): void {
    foreach (state($order)['parcels'] ?? [] as $supplier => $p) {
        if (function_exists('SockSpecsCN\\Official\\queue_notification')) \SockSpecsCN\Official\queue_notification($order, (int)$supplier);
        if (in_array($p['sms']['status'], ['pending'], true) && !wp_next_scheduled('sscn_supply_sms', [$order->get_id(), (int) $supplier])) wp_schedule_single_event(time() + 15, 'sscn_supply_sms', [$order->get_id(), (int) $supplier]);
    }
}
function paid($id): void {
    try { create((int) $id); }
    catch (\Throwable $e) { wc_get_logger()->error('Supply generation requires retry', ['source' => 'sscn-supply', 'order_id' => (int) $id]); if (current_filter() !== 'sscn_supply_create' && !wp_next_scheduled('sscn_supply_create', [(int) $id])) wp_schedule_single_event(time() + 60, 'sscn_supply_create', [(int) $id]); }
}
add_action('woocommerce_payment_complete', __NAMESPACE__ . '\\paid', 5);
add_action('woocommerce_order_status_processing', __NAMESPACE__ . '\\paid', 5);
add_action('woocommerce_order_status_completed', __NAMESPACE__ . '\\paid', 5);
add_action('sscn_supply_create', __NAMESPACE__ . '\\paid');

function authorized(int $supplier): bool {
    if (current_user_can('manage_woocommerce')) return true;
    if (function_exists('SockSpecsCN\\Registration\\pending') && \SockSpecsCN\Registration\pending(get_current_user_id())) return false;
    return is_user_logged_in() && valid_supplier($supplier) && get_post_meta($supplier, '_sscn_supply_enabled', true) === 'yes' && in_array(get_current_user_id(), array_map('intval', (array) get_post_meta($supplier, '_sscn_supply_users', true)), true);
}
function suppliers_for_user(): array {
    $all = get_posts(['post_type' => 'pc_supplier', 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids']);
    return array_values(array_filter($all, static fn($id) => authorized((int) $id)));
}
function hold($order, array $s): string {
    if (!active_order($order)) return '订单已暂停或取消，请勿发货。';
    if (!empty($s['unassigned'])) return '部分商品尚未分配供应商，请等待店主处理。';
    if (!hash_equals($s['fingerprint'], fingerprint($order))) return '订单商品、退款或收货信息有变化，请等待店主核对。';
    return '';
}
function update_parcel(int $id, int $supplier, string $action, int $revision, array $input = []): void {
    with_lock('order' . $id, static function () use ($id, $supplier, $action, $revision, $input): void {
        if (!authorized($supplier)) throw new \RuntimeException('无权处理这张供货单。');
        $order = wc_get_order($id); $s = $order ? state($order) : [];
        if (!isset($s['parcels'][$supplier])) throw new \RuntimeException('供货单不存在。');
        if ($reason = hold($order, $s)) throw new \RuntimeException($reason);
        $p = &$s['parcels'][$supplier];
        if ($p['revision'] !== $revision) throw new \RuntimeException('记录已更新，请刷新页面后重试。');
        if ($p['status'] === 'shipped') throw new \RuntimeException('已经发货；如需修改物流，请联系店主。');
        if ($action === 'accept' && in_array($p['status'], ['pending', 'issue'], true)) {
            $p['status'] = 'accepted'; $p['issue'] = '';
        } elseif ($action === 'issue') {
            $note = sanitize_textarea_field($input['note'] ?? '');
            if (!$note || mb_strlen($note) > 1000) throw new \RuntimeException('请填写缺货或异常情况（1000字以内）。');
            $p['status'] = 'issue'; $p['issue'] = $note;
        } elseif ($action === 'replace') {
            $before = $p['replacements'] ?? [];
            $p['replacements'] = replacement_input($order, $p, $input);
            $p['replacement_history'][] = ['at' => time(), 'by' => get_current_user_id(), 'before' => $before, 'after' => $p['replacements']];
        } elseif ($action === 'ship' && $p['status'] === 'accepted') {
            if (!empty($p['replacements']) && !replacement_allowed($order)) throw new \RuntimeException('换色授权已变化，请联系店主确认后再发货。');
            $carrier = sanitize_text_field($input['carrier'] ?? ''); $tracking = trim($input['tracking'] ?? '');
            if (!$carrier || mb_strlen($carrier) > 40 || !preg_match('/^[A-Za-z0-9-]{6,64}$/D', $tracking)) throw new \RuntimeException('请填写快递公司及有效运单号。');
            if (empty($input['all_items'])) throw new \RuntimeException('请确认此供货单全部商品均已装入包裹。');
            $p['status'] = 'shipped'; $p['carrier'] = $carrier; $p['tracking'] = $tracking; $p['shipped_at'] = time();
        } else { throw new \RuntimeException('请先接单，再填写发货信息。'); }
        $p['revision']++; audit($s, ['accept' => '确认接单', 'issue' => '反馈异常', 'ship' => '标记发货', 'replace' => '登记实际换色'][$action], $supplier);
        save_state($order, $s);
        if ($action === 'ship') {
            $message = count($s['parcels']) > 1 ? '您的订单中一个包裹已发货：' : '您的订单已发货：';
            $order->add_order_note($message . $p['carrier'] . '，运单号 ' . $p['tracking'] . '。商品及其他包裹进度可在订单详情中查看。', true);
        }
    });
}

/** Safe review: retain shipped lines; unshipped allocations may only be rebuilt by staff explicitly. */
function rebuild(int $id): void {
    if (!current_user_can('manage_woocommerce')) throw new \RuntimeException('无权操作。');
    with_lock('order' . $id, static function () use ($id): void {
        $order = wc_get_order($id); $s = $order ? state($order) : [];
        if (!$s || !active_order($order)) throw new \RuntimeException('订单当前不能重新分配。');
        foreach ($s['parcels'] as $p) if ($p['status'] !== 'pending' || !empty($p['replacements']) || !empty($p['finance']['history']) || !empty($p['finance']['entries']) || !empty($p['finance']['payments'])) throw new \RuntimeException('已有供应商接单或反馈；请先与供应商协调，本版不自动重分配。');
        $history = $order->get_meta('_sscn_supply_history') ?: [];
        $history[] = $s;
        $order->update_meta_data('_sscn_supply_history', $history);
        foreach ($order->get_items() as $item) {
            $item->delete_meta_data(ITEM_SUPPLIER); $item->delete_meta_data('_sscn_original_model'); snapshot($item); $item->save();
        }
        $order->delete_meta_data(META); $order->delete_meta_data(INDEX); $order->save_meta_data();
    });
    create($id);
}
function invite(int $supplier): string {
    if (!current_user_can('manage_woocommerce') || !valid_supplier($supplier)) throw new \RuntimeException('无权操作。');
    return with_lock('supplier' . $supplier, static function () use ($supplier): string {
        $token = bin2hex(random_bytes(32));
        update_post_meta($supplier, '_sscn_supply_invite', ['hash' => hash('sha256', $token), 'expires' => time() + 172800]);
        return add_query_arg(['supplier' => $supplier, 'invite' => $token], url());
    });
}
function claim_invite(int $supplier, string $token): void {
    if (!is_user_logged_in()) throw new \RuntimeException('请先登录。');
    if (function_exists('SockSpecsCN\\Registration\\pending') && \SockSpecsCN\Registration\pending(get_current_user_id())) throw new \RuntimeException('请先通过注册邮件设置密码，完成邮箱注册。');
    with_lock('supplier' . $supplier, static function () use ($supplier, $token): void {
        $i = get_post_meta($supplier, '_sscn_supply_invite', true);
        if (!valid_supplier($supplier) || get_post_meta($supplier, '_sscn_supply_enabled', true) !== 'yes' || !is_array($i) || $i['expires'] < time() || !hash_equals($i['hash'], hash('sha256', $token))) throw new \RuntimeException('邀请已失效，请联系店主。');
        $users = array_filter(array_map('intval', (array) get_post_meta($supplier, '_sscn_supply_users', true)));
        $users[] = get_current_user_id();
        update_post_meta($supplier, '_sscn_supply_users', array_values(array_unique($users)));
        delete_post_meta($supplier, '_sscn_supply_invite');
    });
}
function orders_for(int $supplier, int $page = 1) {
    if (!authorized($supplier)) throw new \RuntimeException('无权访问。');
    return wc_get_orders(['limit' => 20, 'paged' => max(1, $page), 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => [['key' => INDEX, 'value' => '|' . $supplier . '|', 'compare' => 'LIKE']]]);
}
function cart_notice(): string {
    if (!enabled() || !WC()->cart) return '';
    $ids = [];
    foreach (WC()->cart->get_cart() as $line) { $sid = supplier_for($line['data']); if (!$sid) return ''; $ids[$sid] = true; }
    return count($ids) > 1 ? '本订单由不同供应商分别发货，共有 ' . count($ids) . ' 个包裹，到达时间可能不同。' : '';
}
add_action('woocommerce_review_order_before_payment', static function (): void { if ($text = cart_notice()) echo '<p>' . esc_html($text) . '</p>'; });
add_filter('render_block_woocommerce/checkout', static function ($content) { $text = cart_notice(); return ($text ? '<p class="sscn-parcel-notice">' . esc_html($text) . '</p>' : '') . $content; });
function customer_lines($order): array {
    $s = state($order); if (!$s) return [];
    $parcels = $s['parcels']; $lines = []; $count = count($parcels);
    if ($count > 1 && empty($s['unassigned'])) $lines[] = '本订单共 ' . $count . ' 个包裹，分别发货，到达时间可能不同。';
    $held = hold($order, $s); $i = 0;
    foreach ($parcels as $p) {
        $i++; $label = $count > 1 ? '包裹 ' . $i : '发货进度';
        $lines[] = $label . '：' . ($p['status'] === 'shipped' ? '已发货 · ' . $p['carrier'] . ' · ' . $p['tracking'] : ($held ? '待店主处理' : ($p['status'] === 'issue' ? '备货处理中' : '待发货')));
        foreach ($p['items'] as $line) $lines[] = $line['name'] . ($line['spec'] ? ' · ' . $line['spec'] : '') . ' × ' . $line['quantity'] . ' 双';
    }
    if (!empty($s['unassigned'])) $lines[] = '部分商品正在安排发货。';
    return $lines;
}
function customer_render($order): void {
    $lines = customer_lines($order); if (!$lines) return;
    echo '<section class="sscn-parcels"><h2>物流与发货</h2>';
    foreach ($lines as $line) echo '<p>' . esc_html($line) . '</p>';
    echo '</section>';
}
add_action('woocommerce_order_details_after_order_table', __NAMESPACE__ . '\\customer_render', 25);
add_action('woocommerce_email_after_order_table', static function ($order, $admin, $plain): void {
    // Status emails may hold the pre-allocation order object. Read fresh native metadata.
    $order = wc_get_order($order->get_id());
    if (!$order) return;
    if ($plain) { $lines = customer_lines($order); if ($lines) echo "\n物流与发货\n" . implode("\n", $lines) . "\n"; }
    else customer_render($order);
}, 25, 3);
