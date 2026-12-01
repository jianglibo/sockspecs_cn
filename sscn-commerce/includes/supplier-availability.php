<?php
/** Supplier availability overlays Woo stock; it never changes counted inventory. */
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;
const AVAIL_META = '_sscn_supplier_availability';
function availability_state(int $parent): array {
    $s = get_post_meta($parent, AVAIL_META, true);
    return is_array($s) ? $s : ['revision'=>0, 'supplier'=>0, 'paused'=>[]];
}
function supply_paused($product): bool {
    if (!$product) return false;
    $parent = $product->get_parent_id() ?: $product->get_id();
    $s = availability_state($parent);
    return $s['supplier'] > 0 && (int)$s['supplier'] === supplier_for($product) &&
        (isset($s['paused'][$parent]) || isset($s['paused'][$product->get_id()]));
}
function availability_update(int $supplier, int $target, string $action, int $revision, bool $confirmed = false): void {
    if (!in_array($action, ['pause','resume'], true)) throw new \RuntimeException('无效操作。');
    $p = wc_get_product($target);
    if (!$p) throw new \RuntimeException('商品不存在。');
    $parent = $p->get_parent_id() ?: $target;
    with_lock('availability'.$parent, static function () use ($supplier,$target,$action,$revision,$confirmed,$parent): void {
        // Re-read identity and revision inside the lock. Old supplier links confer no rights.
        clean_post_cache($parent);
        $p = wc_get_product($target);
        if (!valid_supplier($supplier) || !authorized($supplier) || supplier_for($p) !== $supplier) throw new \RuntimeException('无权管理此商品。');
        $s = availability_state($parent);
        if ((int)$s['revision'] !== $revision) throw new \RuntimeException('供货状态已更新，请刷新后重试。');
        if ($target === $parent && $action === 'pause' && !$confirmed) throw new \RuntimeException('请确认暂停整款商品。');
        if ((int)$s['supplier'] !== $supplier) $s['paused'] = [];
        $s['supplier'] = $supplier;
        $event = ['at'=>time(),'by'=>get_current_user_id(),'supplier'=>$supplier,'target'=>$target,'action'=>$action];
        if ($action === 'pause') $s['paused'][$target] = $event;
        else unset($s['paused'][$target]);
        $s['revision']++;
        update_post_meta($parent, AVAIL_META, $s);
        // Indexed by supplier for the shortage list; audit is append-only, including restores.
        update_post_meta($parent, '_sscn_supplier_shortage', $s['paused'] ? $supplier : 0);
        add_post_meta($parent, '_sscn_supplier_availability_event', $event);
        wc_delete_product_transients($parent);
        clean_post_cache($target);
    });
}
foreach (['woocommerce_product_is_in_stock','woocommerce_is_purchasable','woocommerce_variation_is_purchasable','woocommerce_variation_is_active'] as $hook) {
    add_filter($hook, static function ($allowed,$product) { return $allowed && !supply_paused($product); }, 100, 2);
}
add_filter('woocommerce_add_to_cart_validation', static function ($ok,$product,$qty,$variation=0) {
    if (supply_paused(wc_get_product($variation ?: $product))) {
        wc_add_notice('所选商品或规格暂时缺货，请重新选择。','error'); return false;
    }
    return $ok;
}, 100, 4);
add_action('woocommerce_check_cart_items', static function (): void {
    foreach (WC()->cart ? WC()->cart->get_cart() : [] as $line) {
        if (supply_paused($line['data'])) {
            wc_add_notice($line['data']->get_name().' 暂时缺货，请移除或更换规格后结账。','error');
        }
    }
});
// Also guard direct Store API checkout; Woo's own stock checks consume the filters above.
add_action('woocommerce_store_api_cart_errors', static function ($errors,$cart): void {
    foreach ($cart->get_cart() as $line) if (supply_paused($line['data'])) $errors->add('sscn_supplier_shortage','所选商品暂时缺货，请调整购物车。');
}, 100, 2);
function availability_control($p, int $supplier, array $s): void {
    $id = $p->get_id(); $parent = $p->get_parent_id() ?: $id;
    $paused = (int)$s['supplier'] === $supplier && isset($s['paused'][$id]);
    echo '<div class="supply-availability"><strong>'.esc_html($p->is_type('variation') ? wc_get_formatted_variation($p,true,true) : '整款商品').'</strong>';
    if ($paused) echo '<p>已标记缺货 · '.esc_html(wp_date('Y-m-d H:i',$s['paused'][$id]['at'])).'</p>';
    elseif ($id !== $parent && (int)$s['supplier'] === $supplier && isset($s['paused'][$parent])) echo '<p>整款暂停供货中</p>';
    elseif (!$p->is_in_stock() || !$p->is_purchasable()) echo '<p>网站当前不可购买，请联系管理员核对上架、价格或库存。</p>';
    form_start('availability_'.($paused ? 'resume' : 'pause'),0,$supplier,(int)$s['revision']);
    echo '<input type="hidden" name="target" value="'.$id.'"><input type="hidden" name="return_view" value="'.(($_GET['view']??'')==='shortages'?'shortages':'availability').'"><input type="hidden" name="q" value="'.esc_attr(sanitize_text_field(wp_unslash(is_string($_GET['q']??null)?$_GET['q']:''))).'">';
    if (!$paused && $id === $parent) echo '<p><label><input type="checkbox" name="confirm_all" value="1" required> 确认整款所有颜色、尺码暂停供货</label></p>';
    echo '<button>'.($paused ? '恢复供货' : ($id === $parent ? '整款标记缺货' : '此规格标记缺货')).'</button></form></div>';
}
function availability_list(int $supplier, array $ids): void {
    if (!authorized($supplier)) return;
    $only = ($_GET['view'] ?? '') === 'shortages';
    $search = sanitize_text_field(wp_unslash(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''));
    echo '<h2>'.($only ? '缺货列表' : '商品供货').'</h2><p>标记缺货后停止接受该商品的新订单。已有订单请在供货单中处理。</p>';
    echo '<form method="get" action="'.esc_url(url()).'"><input type="hidden" name="view" value="'.($only?'shortages':'availability').'"><label>供应商 <select name="supplier">';
    foreach($ids as $sid) echo '<option value="'.(int)$sid.'" '.selected($supplier,$sid,false).'>'.esc_html(get_the_title($sid)).'</option>';
    echo '</select></label><p><label>商品名／原厂型号 <input name="q" value="'.esc_attr($search).'"></label></p><button>查找</button></form>';
    $meta = [['key'=>'_pc_supplier_id','value'=>$supplier]];
    if ($only) $meta[] = ['key'=>'_sscn_supplier_shortage','value'=>$supplier];
    $filter = static function ($where,$query) use ($search) {
        if (!$query->get('sscn_availability_search') || !$search) return $where;
        global $wpdb; $like='%'.$wpdb->esc_like($search).'%';
        return $where.$wpdb->prepare(" AND ({$wpdb->posts}.post_title LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} sm WHERE sm.post_id={$wpdb->posts}.ID AND sm.meta_key='_pc_selected_supplier_model' AND sm.meta_value LIKE %s))",$like,$like);
    };
    add_filter('posts_where',$filter,10,2);
    try { $result = new \WP_Query(['post_type'=>'product','post_status'=>['publish','private','draft','pending'],'posts_per_page'=>15,'paged'=>max(1,absint($_GET['pagenum']??1)), 'meta_query'=>$meta,'orderby'=>'ID','order'=>'ASC','sscn_availability_search'=>true]); }
    finally { remove_filter('posts_where',$filter,10); }
    if (!$result->posts) echo '<p>没有符合条件的商品。</p>';
    foreach($result->posts as $post) {
        $p=wc_get_product($post->ID); if (!$p || supplier_for($p)!==$supplier) continue;
        $s=availability_state($p->get_id());
        echo '<article id="supply-product-'.$p->get_id().'"><h3>'.esc_html($p->get_name()).'</h3><p>原厂型号：'.esc_html($p->get_meta('_pc_selected_supplier_model')).'</p>';
        if (!$only || !empty($s['paused'][$p->get_id()])) availability_control($p,$supplier,$s);
        if ($p->is_type('variable')) {
            echo '<details'.($only?' open':'').'><summary>按颜色、尺码查看规格</summary>';
            foreach($p->get_children() as $vid) {
                if ($only && empty($s['paused'][$p->get_id()]) && empty($s['paused'][$vid])) continue;
                $v=wc_get_product($vid); if($v) availability_control($v,$supplier,$s);
            }
            echo '</details>';
        }
        $events = get_post_meta($p->get_id(), '_sscn_supplier_availability_event');
        $events = array_filter($events, static fn($e) => (int)$e['supplier']===$supplier);
        if ($events) { echo '<details><summary>最近操作</summary>'; foreach(array_reverse(array_slice($events,-10)) as $e) { $actor=get_userdata($e['by']); echo '<p>'.esc_html(wp_date('Y-m-d H:i',$e['at']).' · '.($actor?$actor->display_name:'用户 '.$e['by']).' · '.($e['action']==='pause'?'标记缺货':'恢复供货').' · '.($e['target']===$p->get_id()?'整款':'规格 #'.$e['target'])).'</p>'; } echo '</details>'; }
        echo '</article>';
    }
    echo wp_kses_post((string)paginate_links(['base'=>add_query_arg(['view'=>$only?'shortages':'availability','supplier'=>$supplier,'q'=>$search,'pagenum'=>'%#%'],url()),'current'=>max(1,absint($_GET['pagenum']??1)),'total'=>$result->max_num_pages]));
    list_return_button($ids);
}
