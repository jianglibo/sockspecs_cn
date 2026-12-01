<?php
use SockSpecsCN\Supply as S;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type()!=='local' || DB_NAME!=='sockspecs_cn') throw new RuntimeException('Local only');
function av_ok($x,$m){if(!$x)throw new RuntimeException($m);echo "PASS $m\n";}
function av_no($f,$m){try{$f();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
$staff=get_current_user_id();$users=[];$suppliers=[];$products=[];$oldGet=$_GET;$oldRequest=$_REQUEST;
add_filter('pre_http_request', '__return_false',99);add_filter('pre_wp_mail','__return_true',99);
try {
 foreach(['A','B'] as $n){$sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'AVAIL TEST '.$n]);$suppliers[]=$sid;$uid=wp_insert_user(['user_login'=>'av_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(),'role'=>'customer']);$users[]=$uid;update_post_meta($sid,'_sscn_supply_enabled','yes');update_post_meta($sid,'_sscn_supply_users',[$uid]);}
 [$sa,$sb]=$suppliers;[$ua,$ub]=$users;
 $p=new WC_Product_Variable();$p->set_name('Availability fixture');$p->set_status('publish');$attr=new WC_Product_Attribute();$attr->set_name('color');$attr->set_options(['black','white']);$attr->set_variation(true);$p->set_attributes([$attr]);$p->update_meta_data('_pc_pack_enabled','yes');$p->update_meta_data('_pc_supplier_id',$sa);$p->update_meta_data('_pc_selected_supplier_model','AV-X123');$p->save();$products[]=$p;
 foreach(['black','white'] as $color){$v=new WC_Product_Variation();$v->set_parent_id($p->get_id());$v->set_attributes(['color'=>$color]);$v->set_regular_price('12');$v->set_status('publish');$v->set_manage_stock(true);$v->set_stock_quantity(60);$v->save();$products[]=$v;}
 $pid=$p->get_id();$one=$products[1];$two=$products[2];$vid=$one->get_id();
 wp_set_current_user($ua);
 WC_Product_Variable::sync($pid);wc_delete_product_transients($pid);
 av_ok($one->is_in_stock()&&$one->is_purchasable(),'baseline purchasable');
 $quote=\SockSpecsCN\Commerce\SelectionCart::quote(4,[$vid=>4],true);av_ok($quote['size']===4,'selection baseline quote');
 S\availability_update($sa,$vid,'pause',0);
 av_ok(!$one->is_in_stock()&&!$one->is_purchasable()&&$two->is_in_stock(),'pause affects one variation even for previously loaded objects');
 av_no(fn()=>\SockSpecsCN\Commerce\SelectionCart::quote(4,[$vid=>4],true),'saved selection cannot quote paused variant');
 av_ok((int)wc_get_product($vid)->get_stock_quantity()===60,'physical quantity preserved');
 if(!WC()->session) WC()->initialize_session();if(!WC()->cart)WC()->initialize_cart();
 av_ok(!apply_filters('woocommerce_add_to_cart_validation',true,$pid,1,$vid),'direct cart add rejected');wc_clear_notices();
 $cart=new class($one){public $p;function __construct($p){$this->p=$p;}function get_cart(){return [['data'=>$this->p,'product_id'=>$this->p->get_parent_id(),'variation_id'=>$this->p->get_id(),'quantity'=>1]];}};
 $errors=new WP_Error();do_action('woocommerce_store_api_cart_errors',$errors,$cart);av_ok($errors->has_errors(),'Store API cart rejects paused item');
 $originalCart=WC()->cart;WC()->cart=$cart;do_action('woocommerce_check_cart_items');av_ok(wc_notice_count('error')>0,'existing classic cart blocks checkout');WC()->cart=$originalCart;wc_clear_notices();
 av_no(fn()=>S\availability_update($sa,$vid,'resume',0),'stale resume rejected');
 wp_set_current_user($ub);av_no(fn()=>S\availability_update($sa,$vid,'resume',1),'other supplier cannot restore');wp_set_current_user($ua);
 av_no(fn()=>S\availability_update($sa,$pid,'pause',1),'whole product requires confirmation');
 S\availability_update($sa,$pid,'pause',1,true);av_ok(!$two->is_in_stock(),'whole product blocks other variations');
 S\availability_update($sa,$vid,'resume',2);av_ok(!$one->is_in_stock(),'resuming child cannot override whole product pause');
 S\availability_update($sa,$vid,'pause',3);S\availability_update($sa,$pid,'resume',4);av_ok(!$one->is_in_stock()&&$two->is_in_stock(),'whole product resume preserves child pause');
 $one->set_stock_quantity(0);$one->save();S\availability_update($sa,$vid,'resume',5);av_ok(!wc_get_product($vid)->is_in_stock(),'resume cannot manufacture admin stock');
 S\availability_update($sa,$vid,'pause',6);
 $_GET=['view'=>'shortages','supplier'=>$sa,'q'=>'AV-X123'];$_REQUEST=$_GET;ob_start();S\portal_content();$html=ob_get_clean();av_ok(str_contains($html,'AV-X123')&&str_contains($html,'恢复供货')&&str_contains($html,'black'),'shortage list searches private original model and exposes exact variation');
 wp_set_current_user($ub);$_GET=['view'=>'shortages','supplier'=>$sa];$_REQUEST=$_GET;ob_start();S\portal_content();$html=ob_get_clean();av_ok(!str_contains($html,'AV-X123'),'forged supplier query cannot read another supplier product');
 wp_set_current_user($staff);update_post_meta($pid,'_pc_supplier_id',$sb);av_ok(!S\supply_paused(wc_get_product($vid)),'old supplier pause does not transfer to new supplier');
 wp_set_current_user($ua);av_no(fn()=>S\availability_update($sa,$vid,'resume',7),'reassignment revokes old supplier action');
 wp_set_current_user($ub);S\availability_update($sb,$two->get_id(),'pause',7);av_ok(S\supply_paused($two)&&!S\supply_paused($one),'new supplier state replaces stale owner state');
 av_ok(count(get_post_meta($pid,'_sscn_supplier_availability_event'))===8,'audit retains pause and resume actor history');
 update_post_meta($sb,'_sscn_supply_users',[]);av_no(fn()=>S\availability_update($sb,$two->get_id(),'resume',8),'revoked staff cannot restore');
 wp_set_current_user($staff);$_GET=['view'=>'availability','supplier'=>$sb];$_REQUEST=$_GET;ob_start();S\portal_document();$html=ob_get_clean();av_ok(str_contains($html,'缺货列表')&&str_contains($html,'supplier-portal.js')&&str_contains($html,'整款标记缺货'),'full portal and footer render');
} finally {
 if(isset($originalCart))WC()->cart=$originalCart;
 wp_set_current_user($staff);$_GET=$oldGet;$_REQUEST=$oldRequest;
 foreach(array_reverse($products) as $p)$p->delete(true);foreach($suppliers as $sid)wp_delete_post($sid,true);require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $uid)wp_delete_user($uid);
 remove_filter('pre_http_request','__return_false',99);remove_filter('pre_wp_mail','__return_true',99);
}
