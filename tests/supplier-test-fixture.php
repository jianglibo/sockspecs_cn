<?php
/** Local end-to-end supplier fixture checks. No real message or payment. */
if (!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
use SockSpecsCN\Supply as S;
$d=get_option('sscn_supplier_test_20261028');$p=wc_get_product($d['product']);$sid=(int)$d['supplier'];$staff=get_current_user_id();$members=get_post_meta($sid,'_sscn_supply_users',true);$uid=0;$o=null;$since=get_option('sscn_supply_since',null);$stock=$p->get_stock_quantity();
update_option('sscn_supply_since',time()-30,false);
$deny=static function(){throw new RuntimeException('No network in local fixture');};add_filter('pre_http_request',$deny,999);add_filter('pre_wp_mail','__return_true',999);
try{
 if(!$p||$p->get_catalog_visibility()!=='hidden'||!$p->get_post_password()||$p->get_price()!=='0.01'||(int)$p->get_meta('_pc_supplier_id')!==$sid)throw new RuntimeException('Unexpected fixture settings');
 $uid=wp_insert_user(['user_login'=>'fixture_supplier_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(),'role'=>'customer']);
 if(is_wp_error($uid))throw new RuntimeException('Fixture user failed');update_post_meta($sid,'_sscn_supply_users',[$uid]);
 $o=wc_create_order();$o->set_currency('CNY');$o->set_billing_first_name('LOCAL TEST');$o->set_shipping_address_1('FICTIONAL TEST ADDRESS');$o->add_product($p,1);$o->calculate_totals();$o->save();$o->payment_complete('LOCAL-TEST-NO-PAYMENT');
 $o=wc_get_order($o->get_id());$s=S\state($o);if(!isset($s['parcels'][$sid])||$o->get_total()!=='0.01')throw new RuntimeException('Allocation or total mismatch');
 echo "PASS paid fixture creates only simulated supplier parcel; total 0.01\n";
 wp_set_current_user($uid);if(!S\authorized($sid)||S\authorized(89))throw new RuntimeException('Supplier permissions mismatch');
 S\update_parcel($o->get_id(),$sid,'accept',1);S\update_parcel($o->get_id(),$sid,'ship',2,['carrier'=>'模拟快递','tracking'=>'TESTONLY123456','all_items'=>1]);
 $o=wc_get_order($o->get_id());if(S\state($o)['parcels'][$sid]['status']!=='shipped'||$o->get_status()!=='processing')throw new RuntimeException('Shipment state mismatch');
 echo "PASS ordinary supplier accepts and ships; real supplier denied; no auto-completion\n";
}finally{
 if($since===null)delete_option('sscn_supply_since');else update_option('sscn_supply_since',$since,false);
 wc_update_product_stock($p,$stock,'set');
 wp_set_current_user($staff);update_post_meta($sid,'_sscn_supply_users',$members);
 if($o){wp_clear_scheduled_hook('sscn_supply_sms',[$o->get_id(),$sid]);wp_clear_scheduled_hook('sscn_supply_create',[$o->get_id()]);$o->delete(true);}
 if(is_int($uid)&&$uid){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($uid);}
 remove_filter('pre_http_request',$deny,999);remove_filter('pre_wp_mail','__return_true',999);
}
