<?php
/** Dedicated virtual top-ups, independent of the customer's shopping cart. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
function wallet_topup($order): bool {return $order && is_array($order->get_meta('_sscn_ai_topup'));}
function wallet_product(): int {
    $id=(int)get_option('sscn_food_wallet_product');$p=$id?wc_get_product($id):null;
    if(!$p||!$p->is_virtual()||$p->get_meta('_sscn_ai_topup_product')!=='yes')throw new \RuntimeException('充值暂未开放。');return $id;
}
function wallet_install_product(): void {
    if(get_option('sscn_food_wallet_product')){wallet_product();return;}
    $p=new \WC_Product_Simple();$p->set_name('AI 使用额度充值');$p->set_status('publish');$p->set_catalog_visibility('hidden');$p->set_virtual(true);$p->set_regular_price('1.00');$p->set_tax_status('none');$p->set_manage_stock(false);$p->set_reviews_allowed(false);$p->update_meta_data('_sscn_ai_topup_product','yes');$p->save();
    update_option('sscn_food_wallet_product',$p->get_id(),false);
}
function wallet_topup_fen($amount): int {
    if(!is_string($amount)||!preg_match('/^(?:[1-9]|[1-9][0-9])(?:\.[0-9]{1,2})?$/D',$amount))throw new \InvalidArgumentException('单次充值金额为 ¥1–¥99.99，最多两位小数。');
    return \SockSpecsCN\Commerce\minor_units($amount);
}
function wallet_topup_validate($order): array {
    if(!wallet_topup($order))throw new \RuntimeException('不是充值订单。');
    $m=$order->get_meta('_sscn_ai_topup');$uid=(int)($m['user']??0);$fen=(int)($m['fen']??0);$items=$order->get_items();
    if(!$uid||!get_userdata($uid)||(int)$order->get_customer_id()!==$uid||$fen<100||$fen>9999||$order->get_currency()!=='CNY'||count($items)!==1||$order->get_items('coupon')||$order->get_items('fee')||$order->get_items('shipping')||\SockSpecsCN\Commerce\minor_units($order->get_total())!==$fen||floatval($order->get_total_tax())!==0.0)throw new \RuntimeException('充值订单信息不一致，请联系客服。');
    $item=reset($items);
    if((int)$item->get_product_id()!==(int)$m['product']||(int)$item->get_quantity()!==1||\SockSpecsCN\Commerce\minor_units($item->get_total())!==$fen||\SockSpecsCN\Commerce\minor_units($item->get_subtotal())!==$fen)throw new \RuntimeException('充值商品或金额不一致。');
    return $m;
}
function wallet_new_order(string $amount,string $key,string $method): \WC_Order {
    if(!wallet_ready()||!is_user_logged_in())throw new \RuntimeException('请先登录后充值。');
    $uid=get_current_user_id();$fen=wallet_topup_fen($amount);
    if(!wp_is_uuid($key)||!in_array($method,['sscn_alipay','sscn_wechat'],true))throw new \InvalidArgumentException('充值请求无效。');
    return \SockSpecsCN\Supply\with_lock('food-topup-'.$uid,static function()use($uid,$fen,$key,$method){
        $prior=wc_get_orders(['customer_id'=>$uid,'limit'=>1,'meta_key'=>'_sscn_ai_topup_key','meta_value'=>$key]);
        if($prior){$o=$prior[0];$m=wallet_topup_validate($o);if((int)$m['fen']!==$fen||$o->get_payment_method()!==$method)throw new \RuntimeException('充值请求已使用，请刷新后重新选择。');return $o;}
        $pending=wc_get_orders(['customer_id'=>$uid,'status'=>'pending','limit'=>5,'meta_key'=>'_sscn_ai_topup','meta_compare'=>'EXISTS']);
        if(count($pending)>=5)throw new \InvalidArgumentException('已有多笔待付款充值，请先处理已有订单。');
        $product=wc_get_product(wallet_product());$o=wc_create_order(['customer_id'=>$uid,'created_via'=>'sscn-ai-wallet']);
        if(is_wp_error($o))throw new \RuntimeException('暂时无法创建充值订单。');
        try {
            $o->set_currency('CNY');$o->set_payment_method($method);$o->set_payment_method_title($method==='sscn_wechat'?'微信支付':'支付宝');
            $email=get_userdata($uid)->user_email;if(is_email($email))$o->set_billing_email($email);
            $decimal=number_format($fen/100,2,'.','');
            $o->add_product($product,1,['subtotal'=>$decimal,'total'=>$decimal]);$o->set_total($decimal);
            $o->update_meta_data('_sscn_ai_topup',['user'=>$uid,'fen'=>$fen,'product'=>$product->get_id()]);$o->update_meta_data('_sscn_ai_topup_key',$key);$o->save();wallet_topup_validate($o);
            wp_schedule_single_event(time()+300,'sscn_ai_topup_recover',[$o->get_id()]);return $o;
        } catch(\Throwable $e){$o->delete(true);throw $e;}
    });
}
/** Set only inside verified provider completion, never from browser return/status parameters. */
function wallet_verify_payment($order,string $transaction): void {
    if(!wallet_topup($order))return;
    wallet_topup_validate($order);$order->update_meta_data('_sscn_ai_verified',$transaction);$order->save_meta_data();
}
function wallet_credit_order($order): void {
    if(!wallet_topup($order))return;
    $m=wallet_topup_validate($order);$verified=(string)$order->get_meta('_sscn_ai_verified');
    if(!$verified||!hash_equals($verified,(string)$order->get_transaction_id())||!$order->get_date_paid())return;
    if((float)$order->get_total_refunded()>(int)$m['fen']/100)throw new \RuntimeException('退款超过充值金额，请核对。');
    wallet_lock(static function()use($m,$order){
        wallet_entry((int)$m['user'],'topup:'.$order->get_id(),(int)$m['fen']*1000000,'topup',$order->get_id(),'充值订单 #'.$order->get_order_number());
        foreach($order->get_refunds() as $refund){
            $fen=\SockSpecsCN\Commerce\minor_units(wc_format_decimal($refund->get_amount(),2));
            wallet_entry((int)$m['user'],'refund:'.$refund->get_id(),-$fen*1000000,'refund',$order->get_id(),'充值退款 #'.$refund->get_id());
        }
    });
}
function wallet_recover(int $id): void {
    $o=wc_get_order($id);if(!$o||!wallet_topup($o))return;
    try{wallet_credit_order($o);}catch(\Throwable $e){wc_get_logger()->error('AI top-up credit requires review #'.$id,['source'=>'sscn-ai-wallet']);}
    // Recover interrupted callbacks and refunds independently of a browser visit.
    if((($o->needs_payment()&&$o->get_date_created()->getTimestamp()>time()-7200)||($o->get_date_paid()&&!wallet_topup_recorded($id)))&&!wp_next_scheduled('sscn_ai_topup_recover',[$id]))wp_schedule_single_event(time()+300,'sscn_ai_topup_recover',[$id]);
}
function wallet_topup_recorded(int $id): bool {global $wpdb;return (bool)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.wallet_table('ledger').' WHERE event_key=%s','topup:'.$id));}
add_action('sscn_ai_topup_recover',__NAMESPACE__.'\\wallet_recover');
add_action('woocommerce_order_refunded',static function($id){wallet_recover((int)$id);});
add_action('woocommerce_order_details_after_order_table',static function($o){
    if(!wallet_topup($o)||!\SockSpecsCN\Orders\can_view($o))return;
    wallet_recover($o->get_id());
    echo '<p><strong>'.esc_html(wallet_topup_recorded($o->get_id())?'AI 充值已到账。':'支付确认后，额度将自动到账。').'</strong> <a class="button" href="'.esc_url(url().'#ai-wallet').'">返回 AI 余额</a></p>';
},35);
add_filter('woocommerce_add_to_cart_validation',static function($ok,$id){if((int)$id===(int)get_option('sscn_food_wallet_product')){wc_add_notice('请从饮食工具的“AI 余额”入口充值。','error');return false;}return $ok;},99,2);
// A hidden product is an order line, never a public shop product or supplier allocation.
add_action('template_redirect',static function(){if(is_product()&&get_queried_object_id()===(int)get_option('sscn_food_wallet_product')){wp_safe_redirect(url().'#ai-wallet');exit;}},0);
add_filter('woocommerce_available_payment_gateways',static function($gateways){
    $id=absint(get_query_var('order-pay'));$o=$id?wc_get_order($id):null;
    if(wallet_topup($o))foreach($gateways as $key=>$g)if(!in_array($key,['sscn_alipay','sscn_wechat'],true))unset($gateways[$key]);return $gateways;
},100);
add_action('woocommerce_before_pay_action',static function($o){if(wallet_topup($o))wallet_topup_validate($o);},1);
