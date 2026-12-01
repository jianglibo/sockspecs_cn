<?php
/** Local-only order discovery/ownership/status integration. Never pay or call providers. */
use SockSpecsCN\Orders as O;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local only');
function po_ok($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
$users=[];$orders=[];$staff=get_current_user_id();$get=$_GET;
$guard=static function(){throw new RuntimeException('External HTTP forbidden');};add_filter('pre_http_request',$guard,999);
$make_user=static function()use(&$users){$id=wp_insert_user(['user_login'=>'pending_fixture_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(32),'role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('Fixture user');$users[]=$id;return $id;};
$make_order=static function($id,$status,$amount=25)use(&$orders){$o=wc_create_order(['customer_id'=>$id]);$orders[]=$o;$o->set_total($amount);$o->set_status($status);$o->save();return $o;};
try{
 $a=$make_user();$b=$make_user();
 $pending=$make_order($a,'pending');$failed=$make_order($a,'failed');$cancelled=$make_order($a,'cancelled');$complete=$make_order($a,'completed');$zero=$make_order($a,'pending',0);$draft=$make_order($a,'checkout-draft');$other=$make_order($b,'pending');$guest=$make_order(0,'pending');
 wp_set_current_user($a);
 $ids=array_map(fn($o)=>$o->get_id(),O\pending());sort($ids);$expected=[$pending->get_id(),$failed->get_id()];sort($expected);
 po_ok($ids===$expected,'only own payable pending/failed orders count; excludes cancelled, paid, zero and drafts');
 $html=O\summary();po_ok(str_contains($html,'2 笔待付款订单')&&str_contains($html,'继续付款')&&str_contains($html,'查看全部待付款订单'),'summary links to payment and complete pending list');
 po_ok(O\card($other,'test')===''&&O\card($cancelled,'test')==='','cards reject other customers and cancelled orders');
 ob_start();sscn_header_account_cart();$menu=ob_get_clean();po_ok(str_contains($menu,'<details')&&str_contains($menu,'待付款 2')&&!str_contains($menu,'已登录'),'account dropdown has count and removes redundant state');
 $_GET['sscn_pending']='1';$q=apply_filters('woocommerce_my_account_my_orders_query',['customer'=>$a,'paginate'=>true]);$list=wc_get_orders($q);po_ok((int)$list->total===2,'native pending filter returns only payable own orders');
 po_ok(str_contains(O\orders_url(true),'sscn_pending=1')&&!str_contains(O\orders_url(),'sscn_pending'),'pending pagination and all-orders links stay distinct');
 wp_set_current_user($b);po_ok(count(O\pending())===1&&O\card($pending,'test')==='','second customer cannot see first customer order');
 wp_set_current_user(0);$_GET=[];po_ok(O\pending()===[]&&O\card($guest,'test')==='','guest header reveals no orders and card requires key');
 $_GET['key']=$guest->get_order_key();po_ok(str_contains(O\card($guest,'订单尚未支付'),'继续付款'),'guest return with native key can continue payment');
 $_GET['key']=$pending->get_order_key();po_ok(O\card($pending,'test')==='','guest cannot use registered customer key to reveal order');
 wp_set_current_user($a);$_GET=[];
 ob_start();wc_get_template('checkout/thankyou.php',['order'=>$pending]);$html=ob_get_clean();po_ok(str_contains($html,'订单尚未支付')&&str_contains($html,'继续付款'),'native return template shows unpaid status and retry');
 $pending->set_status('cancelled');$pending->save();$failed->set_status('cancelled');$failed->save();po_ok(O\summary()==='','reminder disappears after pending orders close');
 $_GET['sscn_pending']='1';$q=apply_filters('woocommerce_my_account_my_orders_query',['customer'=>$a,'paginate'=>true]);po_ok((int)wc_get_orders($q)->total===0,'empty pending filter cannot expose all orders');
}finally{
 foreach($orders as $o)$o->delete(true);wp_set_current_user($staff);require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id)wp_delete_user($id);$_GET=$get;remove_filter('pre_http_request',$guard,999);
}
echo "All fixtures deleted; no payment, SMS or mail sent.\n";
