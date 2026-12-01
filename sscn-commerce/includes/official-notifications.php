<?php
namespace SockSpecsCN\Official;
use SockSpecsCN\Supply as S;
defined('ABSPATH') || exit;

const LEDGER = '_sscn_official_notices';
function notification_settings(): array { $v = get_option('sscn_official_notification', []); return is_array($v) ? $v : []; }
function notification_ready(): bool {
    $s = notification_settings();
    return ready() && !empty($s['enabled']) && !empty($s['template_id']) && !empty($s['mapping']) && !empty($s['since']);
}
function recipients(int $supplier): array {
    if (!S\valid_supplier($supplier) || get_post_meta($supplier, '_sscn_supply_enabled', true) !== 'yes') return [];
    $members = array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_users', true));
    $subscribed = array_map('intval', (array)get_post_meta($supplier, '_sscn_supply_wechat_users', true));
    return array_values(array_filter(array_intersect($members, $subscribed), static fn($uid) => get_userdata($uid) && openid($uid) !== ''));
}
function queue_notification($order, int $supplier): void {
    $settings = notification_settings();
    if (!notification_ready() || !$order->get_date_paid() || $order->get_date_paid()->getTimestamp() < $settings['since'] || !recipients($supplier)) return;
    $args = [$order->get_id(), $supplier];
    if (!wp_next_scheduled('sscn_supply_wechat', $args)) wp_schedule_single_event(time() + 10, 'sscn_supply_wechat', $args);
}
/** Mapping is validated against the selected approved template; no customer details are sent. */
function validate_template(array $templates, string $id, array $mapping): void {
    $selected = null;
    foreach ($templates as $t) if (($t['template_id'] ?? '') === $id) $selected = $t;
    if (!$selected || !preg_match('/订单|供货|接单/u', (string)($selected['title'] ?? ''))) throw new \RuntimeException('请选择已审核的订单或供货通知模板。');
    preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\.DATA\s*\}\}/', $selected['content'] ?? '', $matches);
    $keys = array_unique($matches[1]); sort($keys); $provided = array_keys($mapping); sort($provided);
    if (!$keys || $keys !== $provided) throw new \RuntimeException('字段映射必须与模板字段完全一致。');
    foreach ($mapping as $key => $value) if (!in_array($value, ['order', 'time', 'summary'], true)) throw new \RuntimeException('字段值只允许 order、time 或 summary。');
}
function notice_data($order, int $supplier, array $mapping): array {
    $values = ['order' => $order->get_id() . '-' . $supplier, 'time' => wp_date('Y-m-d H:i', $order->get_date_paid()->getTimestamp()), 'summary' => '新供货订单，请查看并处理'];
    $data = []; foreach ($mapping as $key => $source) $data[$key] = ['value' => $values[$source]];
    return $data;
}
function ledger($order): array { $v = $order->get_meta(LEDGER); return is_array($v) ? $v : []; }
function save_ledger($order, array $v): void { $order->update_meta_data(LEDGER, $v); $order->save_meta_data(); }
function receipt_key(string $msg): string { return 'sscn_oa_receipt_' . hash('sha256', config()['app_id'] . ':' . $msg); }
/** Provider receipts may arrive before the outgoing HTTP response. Keep a short-lived inbox. */
function receipt(string $msg, string $recipient, string $status): void {
    if (!preg_match('/^[0-9]{1,32}$/D', $msg)) return;
    $key = receipt_key($msg);
    set_transient($key . '_event', ['recipient' => $recipient, 'status' => $status], 7 * DAY_IN_SECONDS);
    $index = get_transient($key);
    if (is_array($index)) apply_receipt($index, $msg);
}
function apply_receipt(array $index, string $msg): void {
    $event = get_transient(receipt_key($msg) . '_event'); if (!is_array($event)) return;
    S\with_lock('order' . $index['order'], static function () use ($index, $msg, $event): void {
        $order = wc_get_order($index['order']); if (!$order) return;
        $v = ledger($order); $r = &$v[$index['key']];
        if (!is_array($r) || ($r['msgid'] ?? '') !== $msg || !hash_equals((string)$r['openid_hash'], hash('sha256', $event['recipient']))) return;
        if (in_array($r['status'], ['delivered', 'delivery_failed'], true)) return;
        $r['status'] = $event['status'] === 'success' ? 'delivered' : 'delivery_failed';
        $r['receipt_at'] = time(); save_ledger($order, $v);
    });
}
function notify(int $id, int $supplier): void {
    if (!notification_ready()) return;
    foreach (recipients($supplier) as $uid) {
        $claim = S\with_lock('order' . $id, static function () use ($id, $supplier, $uid): ?array {
            $order = wc_get_order($id); $s = $order ? S\state($order) : [];
            $settings = notification_settings();
            if (!$order || ($s['parcels'][$supplier]['status'] ?? '') !== 'pending' || empty($s['fingerprint']) || S\hold($order, $s) || !$order->get_date_paid() || $order->get_date_paid()->getTimestamp() < $settings['since'] || !in_array($uid, recipients($supplier), true)) return null;
            $key = $supplier . ':' . $uid; $v = ledger($order);
            if (isset($v[$key])) return null; // Includes uncertain/crashed requests: never automatically duplicate.
            $oid = openid($uid); $token = bin2hex(random_bytes(16));
            $v[$key] = ['supplier' => $supplier, 'user' => $uid, 'status' => 'sending', 'at' => time(), 'token' => $token, 'openid_hash' => hash('sha256', $oid)]; save_ledger($order, $v);
            return ['key' => $key, 'token' => $token, 'openid' => $oid, 'body' => ['touser' => $oid, 'template_id' => $settings['template_id'], 'url' => home_url('/?sscn_menu=supplier'), 'data' => notice_data($order, $supplier, $settings['mapping'])]];
        });
        if (!$claim) continue;
        $result = ['status' => 'unknown'];
        try {
            if (!follower($claim['openid'], true)) $result = ['status' => 'not_following'];
            else {
                $d = api('message/template/send', $claim['body']);
                if (array_key_exists('errcode', $d) && (int)$d['errcode'] !== 0) $result = ['status' => 'failed', 'code' => (int)$d['errcode']];
                elseif (isset($d['msgid']) && preg_match('/^[0-9]{1,32}$/D', (string)$d['msgid'])) $result = ['status' => 'accepted', 'msgid' => (string)$d['msgid']];
            }
        } catch (\Throwable $e) { /* Provider might have accepted it. Preserve uncertainty, no automatic retry. */ }
        S\with_lock('order' . $id, static function () use ($id, $claim, $result): void {
            $order = wc_get_order($id); if (!$order) return;
            $v = ledger($order); if (($v[$claim['key']]['token'] ?? '') !== $claim['token']) return;
            $v[$claim['key']] = array_merge($v[$claim['key']], $result); save_ledger($order, $v);
        });
        if (!empty($result['msgid'])) {
            $index = ['order' => $id, 'key' => $claim['key']];
            set_transient(receipt_key($result['msgid']), $index, 7 * DAY_IN_SECONDS);
            apply_receipt($index, $result['msgid']);
        }
    }
}
add_action('sscn_supply_wechat', __NAMESPACE__ . '\\notify', 10, 2);
