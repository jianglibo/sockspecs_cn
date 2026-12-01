<?php
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;

add_action('add_meta_boxes', static function (): void {
    add_meta_box('sscn-agreed-cost', '约定采购价与商品毛利率', __NAMESPACE__ . '\\cost_box', 'product', 'normal');
    add_meta_box('sscn-freight-terms', '供货运费约定', __NAMESPACE__ . '\\terms_box', 'pc_supplier', 'normal');
});
function cost_box($post): void {
    if (!current_user_can('manage_woocommerce')) return;
    $product = wc_get_product($post->ID); if (!$product) return;
    $sid = supplier_for($product);
    echo '<p>当前供应商：' . esc_html($sid ? get_the_title($sid) : '尚未关联') . '。人民币／双，包含双方约定的税费。供应商变更后请先保存，再填写新采购价。</p>';
    if (!$sid) return;
    wp_nonce_field('sscn-cost-' . $post->ID, 'sscn_cost_nonce');
    echo '<input type="hidden" name="sscn_cost_supplier" value="' . (int)$sid . '">';
    $ids = array_merge([$product->get_id()], $product->is_type('variable') ? $product->get_children() : []);
    foreach ($ids as $id) {
        $p = wc_get_product($id); if (!$p) continue;
        $r = $p->get_meta(COST_META); $value = is_array($r) && (int)$r['supplier'] === $sid ? decimal($r['fen'] ?? null) : '';
        $label = $id === $product->get_id() ? '默认每双采购价' : '#' . $id . ' ' . wp_strip_all_tags(wc_get_formatted_variation($p, true, true, true));
        echo '<p><label>' . esc_html($label) . ' <input type="text" inputmode="decimal" name="sscn_cost[' . (int)$id . ']" value="' . esc_attr($value) . '" placeholder="' . ($id === $product->get_id() ? '未约定' : '沿用默认价') . '"></label></p>';
    }
    $margin = \SockSpecsCN\Margin\label($product);
    echo '<p><strong>当前商品毛利率：' . esc_html($margin ?: '待填写完整的采购价和售价') . '</strong></p>';
    echo '<p>毛利率＝（当前含税售价－实际约定采购价）÷当前含税售价。商品页会公开此比例，尚未扣除支付手续费、退换货等经营费用。保存后重新计算。</p>';
    echo '<p>规格留空时沿用默认价。全部留空时供货单金额待确认，不展示毛利率；此处不修改零售价。</p>';
}
function save_costs(int $id, int $sid, array $input): void {
    if (!current_user_can('manage_woocommerce') || !current_user_can('edit_post', $id)) throw new \RuntimeException('无权修改采购价。');
    $product = wc_get_product($id);
    if (!$product || !$sid || supplier_for($product) !== $sid) throw new \RuntimeException('供应商已变化，请保存后刷新商品，再填写采购价。');
    $ids = array_merge([$id], $product->is_type('variable') ? $product->get_children() : []); $values = [];
    foreach ($input as $pid => $value) {
        if (!in_array((int)$pid, $ids, true)) throw new \RuntimeException('采购价规格不属于本商品。');
        $values[(int)$pid] = money_input($value);
    }
    foreach ($values as $pid => $value) {
        update_post_meta($pid, COST_META, ['supplier' => $sid, 'fen' => $value, 'at' => time(), 'by' => get_current_user_id()]);
    }
}
add_action('save_post_product', static function ($id): void {
    if (!isset($_POST['sscn_cost_nonce']) || !wp_verify_nonce($_POST['sscn_cost_nonce'], 'sscn-cost-' . $id) || wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
    try { save_costs((int)$id, absint($_POST['sscn_cost_supplier'] ?? 0), (array)wp_unslash($_POST['sscn_cost'] ?? [])); }
    catch (\Throwable $e) { \WC_Admin_Meta_Boxes::add_error('采购价未保存：' . $e->getMessage()); }
}, 100);
function terms_box($post): void {
    if (!current_user_can('manage_woocommerce')) return;
    $t = get_post_meta($post->ID, TERMS_META, true); $t = is_array($t) ? $t : [];
    wp_nonce_field('sscn-terms-' . $post->ID, 'sscn_terms_nonce');
    field('sscn_threshold', '货款满多少元包邮（0 表示始终包邮）', decimal($t['threshold'] ?? null));
    field('sscn_freight', '未满门槛的运费（元／供货单）', decimal($t['fee'] ?? null));
    echo '<p>两项均留空表示未约定。按本供应商的供货单计算，不使用客户订单总额。</p><details><summary>需要单独确认运费的地区</summary>';
    foreach (WC()->countries->get_states('CN') as $code => $name) echo '<label style="display:inline-block;margin:6px"><input type="checkbox" name="sscn_excluded[]" value="' . esc_attr($code) . '" ' . checked(in_array($code, $t['excluded'] ?? [], true), true, false) . '> ' . esc_html($name) . '</label>';
    echo '</details><p><label>运费约定备注<br><textarea name="sscn_terms_note" rows="3" maxlength="1000" style="width:100%">' . esc_textarea($t['note'] ?? '') . '</textarea></label></p>';
}
add_action('save_post_pc_supplier', static function ($id): void {
    if (!current_user_can('manage_woocommerce') || !current_user_can('edit_post', $id) || !isset($_POST['sscn_terms_nonce']) || !wp_verify_nonce($_POST['sscn_terms_nonce'], 'sscn-terms-' . $id) || wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
    try {
        $threshold = money_input(wp_unslash($_POST['sscn_threshold'] ?? '')); $fee = money_input(wp_unslash($_POST['sscn_freight'] ?? ''));
        if (($threshold === null) !== ($fee === null)) throw new \RuntimeException('包邮门槛和未满运费请一起填写，或一起留空。');
        $excluded = array_values(array_intersect(array_keys(WC()->countries->get_states('CN')), (array)wp_unslash($_POST['sscn_excluded'] ?? [])));
        $note = sanitize_textarea_field(wp_unslash($_POST['sscn_terms_note'] ?? ''));
        if (mb_strlen($note) > 1000) throw new \RuntimeException('运费备注不能超过1000字。');
        update_post_meta($id, TERMS_META, ['threshold' => $threshold, 'fee' => $fee, 'excluded' => $excluded, 'note' => $note, 'at' => time(), 'by' => get_current_user_id()]);
    } catch (\Throwable $e) { wp_die(esc_html($e->getMessage()), '运费约定未保存', ['back_link' => true]); }
}, 100);
function finance_html($order, int $supplier, array $p, bool $compact = false): void {
    $f = $p['finance'] ?? []; $total = finance_total($p);
    $goods = goods_total($p, $f['prices'] ?? []);
    $status = finance_labels()[finance_status($order, $p)];
    if ($compact) {
        echo '<p>货款 ' . esc_html(yuan($goods)) . ' ＋ 运费 ' . esc_html(yuan($f['freight'] ?? null)) . ' · 应付 <strong>' . esc_html(yuan($total)) . '</strong> · ' . esc_html($status) . '</p>'; return;
    }
    echo '<section class="supply-finance"><h3>金额与结算 · ' . esc_html($status) . '</h3><p>商品货款：' . esc_html(yuan($goods)) . '<br>运费：' . esc_html(yuan($f['freight'] ?? null)) . '</p>';
    $terms = $f['terms'] ?? [];
    if (isset($terms['threshold'], $terms['fee'])) echo '<p>本单运费约定：满 ' . esc_html(yuan($terms['threshold'])) . ' 包邮，未满收取 ' . esc_html(yuan($terms['fee'])) . (!empty($terms['excluded']) ? '；约定例外地区需单独核对。' : '。') . '</p>';
    if (!empty($terms['note'])) echo '<p>' . esc_html($terms['note']) . '</p>';
    foreach ($f['entries'] ?? [] as $entry) echo '<p>调整 ' . esc_html(yuan($entry['amount']) . ' · ' . $entry['note']) . '</p>';
    echo '<p><strong>本单费用合计：' . esc_html(yuan($total)) . '</strong></p>';
    if (isset($f['ledger_total'])) echo '<p>本单已确认入账：'.esc_html(yuan((int)$f['ledger_total'])).'</p>';
    else echo '<p>本单尚未入账。</p>';
    echo '<p><a href="'.esc_url(add_query_arg(['view'=>'settlements','supplier'=>$supplier],url())).'">查看供应商往来账与付款记录</a></p>';
    if (!empty($f['history'])) { echo '<details><summary>核对记录</summary>'; foreach ($f['history'] as $e) echo '<p>' . esc_html(wp_date('Y-m-d H:i', $e['at']) . ' · ' . $e['action'] . ' · ' . $e['note']) . '</p>'; echo '</details>'; }
    if (current_user_can('manage_woocommerce') && current_user_can('edit_shop_order', $order->get_id())) {
        echo '<details><summary>管理员核对与结算</summary><p>核对实际供货费用。付款和预付款统一在供应商往来账登记。</p>';
        if ($total === null) {
            form_start('finance_fill', $order->get_id(), $supplier, $p['revision']);
            foreach ($p['items'] as $id => $line) if (!isset($f['prices'][$id])) field('unit[' . $id . ']', $line['name'] . ' · ' . $line['spec'] . ' 每双采购价（元）');
            if (!isset($f['freight'])) field('freight', '本单运费（元）');
            field('finance_note', '约定来源／核对说明'); echo '<button>补齐金额</button></form>';
        } else {
            form_start('finance_adjust', $order->get_id(), $supplier, $p['revision']);
            field('adjustment', '金额调整（元，减少请填负数）'); field('finance_note', '调整原因，如取消商品、退货或运费修正'); echo '<button>追加调整</button></form>';
            if (finance_status($order, $p) === 'review' && $p['status'] === 'shipped') {
                form_start('finance_confirm', $order->get_id(), $supplier, $p['revision']); field('finance_note', '核对说明'); field('posting_date', '入账日期', current_time('Y-m-d'), 'date');
                echo '<p><label><input type="checkbox" name="reconciled" value="1" required> 已核对实际发货、退货、缺货和运费</label></p><button>确认并入账</button></form>';
            }
            if ($p['status'] !== 'shipped') echo '<p>供应商确认发货后，再核对费用入账。</p>';
            form_start('finance_review', $order->get_id(), $supplier, $p['revision']); field('finance_note', '重新核对原因'); echo '<button>转为待核对</button></form>';
        }
        echo '</details>';
    }
    echo '</section>';
}
function replacement_html($order, int $sid, array $p): void {
    echo '<aside class="notice"><strong>' . esc_html(\SockSpecsCN\Commerce\ColorSubstitution::consent_text($order)) . '</strong><br>仅可替换颜色，型号、尺码、袜筒长度和数量不变。</aside>';
    foreach ($p['replacements'] ?? [] as $id => $r) echo '<p>已登记换色：' . esc_html($p['items'][$id]['name'] . ' · ' . $p['items'][$id]['spec'] . ' → ' . $r['color'] . ' × ' . $r['quantity'] . '双') . '</p>';
    if ($p['status'] !== 'shipped' && !hold($order, state($order)) && replacement_allowed($order)) {
        echo '<details><summary>实际需要换色时登记</summary>';
        form_start('replace', $order->get_id(), $sid, $p['revision']);
        foreach ($p['items'] as $id => $line) {
            echo '<fieldset><legend>' . esc_html($line['name'] . ' · ' . $line['spec'] . '（订购' . $line['quantity'] . '双）') . '</legend>';
            field('replacement[' . $id . '][qty]', '换色双数', (string)($p['replacements'][$id]['quantity'] ?? ''), 'number');
            field('replacement[' . $id . '][color]', '实际颜色（多色时注明各色数量）', $p['replacements'][$id]['color'] ?? ''); echo '</fieldset>';
        }
        echo '<p>未换色的商品留空。客户补偿由店主处理，不自动扣供应商货款。</p><button>保存换色记录</button></form></details>';
    }
}

function settlement_query(int $supplier, array $input, int $page = 1) {
    if (!authorized($supplier)) throw new \RuntimeException('无权访问。');
    $args = ['limit' => 20, 'paged' => max(1, $page), 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => [['key' => INDEX, 'value' => '|' . $supplier . '|', 'compare' => 'LIKE']]];
    $dates = [];
    foreach (['from', 'to'] as $name) {
        $value = $input[$name] ?? '';
        if (!is_string($value)) throw new \RuntimeException('日期无效。');
        if ($value === '') continue;
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, wp_timezone());
        if (!$d || $d->format('Y-m-d') !== $value) throw new \RuntimeException('请填写有效日期。');
        $dates[$name] = $d;
    }
    if (isset($dates['from'], $dates['to']) && $dates['from'] > $dates['to']) throw new \RuntimeException('开始日期不能晚于结束日期。');
    if ($dates) $args['date_created'] = ($dates['from'] ?? new \DateTimeImmutable('1970-01-01', wp_timezone()))->getTimestamp() . '...' . (isset($dates['to']) ? $dates['to']->modify('+1 day')->getTimestamp() - 1 : time());
    return wc_get_orders($args);
}
function settlement_list(int $supplier, array $ids): void { ledger_page($supplier,$ids); list_return_button($ids); }
