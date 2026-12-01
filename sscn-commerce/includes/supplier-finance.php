<?php
/** Private procurement ledger. Amounts are integer CNY fen; never moves customer money. */
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;

const COST_META = '_sscn_agreed_cost';
const TERMS_META = '_sscn_freight_terms';
function money_input($value, bool $signed = false): ?int {
    if (!is_scalar($value)) throw new \RuntimeException('请填写有效金额。');
    $value = trim((string)$value);
    if ($value === '') return null;
    if (!preg_match($signed ? '/^-?\d{1,7}(?:\.\d{1,2})?$/D' : '/^\d{1,7}(?:\.\d{1,2})?$/D', $value)) throw new \RuntimeException('金额最多两位小数，不能为负数（调整项除外）。');
    $negative = str_starts_with($value, '-');
    $parts = explode('.', ltrim($value, '-'));
    $amount = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
    return $negative ? -$amount : $amount;
}
function yuan(?int $fen): string { return $fen === null ? '待确认' : '¥' . number_format($fen / 100, 2, '.', ''); }
function decimal(?int $fen): string { return $fen === null ? '' : number_format($fen / 100, 2, '.', ''); }
function agreed_cost($product, int $supplier): ?int {
    if (!$product || supplier_for($product) !== $supplier) return null;
    $record = $product->get_meta(COST_META);
    if (is_array($record) && (int)$record['supplier'] === $supplier && isset($record['fen'])) return (int)$record['fen'];
    if ($product->get_parent_id()) return agreed_cost(wc_get_product($product->get_parent_id()), $supplier);
    return null;
}
function finance_snapshot($order, int $supplier, array $parcel): array {
    $prices = [];
    foreach ($parcel['items'] as $id => $line) {
        $item = $order->get_item($id);
        $prices[$id] = agreed_cost($item ? $item->get_product() : null, $supplier);
    }
    $terms = get_post_meta($supplier, TERMS_META, true);
    $terms = is_array($terms) ? $terms : [];
    $goods = goods_total($parcel, $prices);
    $country = $order->get_shipping_country() ?: $order->get_billing_country();
    $province = $order->get_shipping_state() ?: $order->get_billing_state();
    $freight = null;
    if ($goods !== null && isset($terms['threshold'], $terms['fee']) && $country === 'CN' && $province && !in_array($province, $terms['excluded'] ?? [], true)) {
        $freight = $goods >= $terms['threshold'] ? 0 : $terms['fee'];
    }
    return ['prices' => $prices, 'freight' => $freight, 'terms' => $terms, 'created' => time(), 'status' => 'review', 'entries' => [], 'payments' => [], 'paid' => 0];
}
function goods_total(array $p, array $prices): ?int {
    $total = 0;
    foreach ($p['items'] as $id => $line) {
        if (!isset($prices[$id])) return null;
        $total += (int)$prices[$id] * (int)$line['quantity'];
    }
    return $total;
}
function finance_total(array $p): ?int {
    $f = $p['finance'] ?? [];
    $goods = goods_total($p, $f['prices'] ?? []);
    if ($goods === null || !isset($f['freight'])) return null;
    return $goods + $f['freight'] + array_sum(array_column($f['entries'] ?? [], 'amount'));
}
function finance_fingerprint($order, array $p): string {
    return hash('sha256', wp_json_encode([fingerprint($order), $order->get_status(), $order->get_total_refunded(), $p['status'], $p['replacements'] ?? []]));
}
function finance_status($order, array $p): string {
    $f = $p['finance'] ?? []; $status = $f['status'] ?? 'review';
    if ($status !== 'review' && ($f['confirmed_fingerprint'] ?? '') !== finance_fingerprint($order, $p)) return 'review';
    return $status;
}
function finance_labels(): array { return ['review' => '待核对', 'confirmed' => '已确认', 'settled' => '已结算']; }
function finance_update(int $id, int $supplier, string $action, int $revision, array $input): void {
    if (!current_user_can('manage_woocommerce') || !current_user_can('edit_shop_order', $id)) throw new \RuntimeException('只有管理员可以修改结算。');
    with_lock('order' . $id, static function () use ($id, $supplier, $action, $revision, $input): void {
        $o = wc_get_order($id); $s = $o ? state($o) : [];
        if (!$o || $o->get_currency() !== 'CNY' || !isset($s['parcels'][$supplier])) throw new \RuntimeException('供货单不存在。');
        $p = &$s['parcels'][$supplier];
        if ($p['revision'] !== $revision) throw new \RuntimeException('记录已更新，请刷新重试。');
        $f = $p['finance'] ?? ['prices' => [], 'freight' => null, 'terms' => [], 'status' => 'review', 'entries' => [], 'payments' => [], 'paid' => 0];
        $note = sanitize_textarea_field(is_string($input['finance_note'] ?? null) ? $input['finance_note'] : '');
        if (!$note || mb_strlen($note) > 1000) throw new \RuntimeException('请填写核对、调整或付款说明（1000字以内）。');
        $event = ['at' => time(), 'by' => get_current_user_id(), 'note' => $note];
        if ($action === 'finance_fill') {
            // Missing historical prices are explicitly entered; never copy today's catalog price.
            foreach ($p['items'] as $item => $line) {
                if (!isset($f['prices'][$item])) {
                    $value = money_input($input['unit'][$item] ?? '');
                    if ($value === null) throw new \RuntimeException('请补齐每个商品的约定采购价。');
                    $f['prices'][$item] = $value;
                }
            }
            if (!isset($f['freight'])) {
                $f['freight'] = money_input($input['freight'] ?? '');
                if ($f['freight'] === null) throw new \RuntimeException('请填写本单约定运费。');
            }
            $f['status'] = 'review';
            $f['history'][] = $event + ['action' => '补齐约定金额'];
        } elseif ($action === 'finance_adjust') {
            if (finance_total($p) === null) throw new \RuntimeException('请先补齐基础金额。');
            $amount = money_input($input['adjustment'] ?? '', true);
            if ($amount === null || $amount === 0) throw new \RuntimeException('请填写非零调整金额，减少货款请填负数。');
            $f['entries'][] = $event + ['amount' => $amount]; $f['status'] = 'review';
        } elseif ($action === 'finance_confirm') {
            if ($p['status'] !== 'shipped') throw new \RuntimeException('请在供应商确认发货后核对入账。');
            if (finance_total($p) === null) throw new \RuntimeException('金额尚未齐全。');
            if (finance_status($o, $p) !== 'review') throw new \RuntimeException('无需重复确认。');
            if (empty($input['reconciled'])) throw new \RuntimeException('请确认已核对实际发货、退货、缺货和运费。');
            $f['status'] = 'confirmed'; $f['confirmed_fingerprint'] = finance_fingerprint($o, $p);
            $f['history'][] = $event + ['action' => '确认账目'];
        } elseif ($action === 'finance_settle') {
            throw new \RuntimeException('请到后台供应商往来账登记实际付款。');
        } elseif ($action === 'finance_review') {
            $f['status'] = 'review'; $f['history'][] = $event + ['action' => '重新核对'];
        } else throw new \RuntimeException('不支持的结算操作。');
        $p['finance'] = $f; $p['revision']++;
        audit($s, $action . '：' . $note, $supplier);
        if ($action === 'finance_confirm') {
            $date=ledger_date($input['posting_date'] ?? current_time('Y-m-d'));
            ledger_transaction(static function() use($o,$supplier,&$s,$date,$note):void {
                ledger_post_charge($o,$supplier,$s['parcels'][$supplier],$date,$note);
                save_state($o,$s);
            });
        } else save_state($o, $s);
    });
}
function replacement_allowed($order): bool {
    return \SockSpecsCN\Commerce\ColorSubstitution::accepted($order) || \SockSpecsCN\Commerce\ColorSubstitution::state($order)['later'];
}
function replacement_input($order, array $p, array $input): array {
    $rows = $input['replacement'] ?? [];
    if (!is_array($rows)) throw new \RuntimeException('换色记录格式错误。');
    $out = [];
    foreach ($rows as $id => $row) {
        if (!isset($p['items'][$id]) || !is_array($row)) throw new \RuntimeException('只能填写本供货单的商品。');
        $qty = (string)($row['qty'] ?? ''); $color = sanitize_text_field($row['color'] ?? '');
        if (($qty === '' || $qty === '0') && $color === '') continue;
        if (!ctype_digit($qty) || (int)$qty < 1 || (int)$qty > $p['items'][$id]['quantity'] || !$color || mb_strlen($color) > 100) throw new \RuntimeException('请填写有效的换色双数及实际颜色（多色时注明各色数量）。');
        if (!replacement_allowed($order)) throw new \RuntimeException('客户尚未同意换色，请先报告缺货。');
        $out[$id] = ['quantity' => (int)$qty, 'color' => $color, 'at' => time(), 'by' => get_current_user_id()];
    }
    return $out;
}

/** Public fulfillment facts only; procurement prices and private model codes never leave the portal. */
function shipped_replacement_details($order): string {
    $lines = [];
    foreach (state($order)['parcels'] ?? [] as $p) {
        if ($p['status'] !== 'shipped') continue;
        foreach ($p['replacements'] ?? [] as $id => $r) {
            if (isset($p['items'][$id])) $lines[] = $p['items'][$id]['name'] . ' · ' . $p['items'][$id]['spec'] . ' → ' . $r['color'] . ' × ' . $r['quantity'] . '双';
        }
    }
    return implode('；', $lines);
}
