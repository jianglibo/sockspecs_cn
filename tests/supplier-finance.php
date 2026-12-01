<?php
/** Domestic local fixtures only. No real payment, mail or SMS. */
use SockSpecsCN\Supply as S;
use SockSpecsCN\Commerce\ColorSubstitution as C;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local domestic only');
function sf_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function sf_no($f,$m){try{$f();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
$staff=get_current_user_id();$since=get_option('sscn_supply_since',null);$users=[];$suppliers=[];$products=[];$orders=[];$oldGet=$_GET;$oldRequest=$_REQUEST;
$guard=static function(){throw new RuntimeException('No external HTTP in fixtures');};add_filter('pre_http_request',$guard,99);add_filter('pre_wp_mail','__return_true',99);update_option('sscn_supply_since',time()-60,false);
try {
 foreach(['A','B'] as $name){
  $sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'FINANCE FIXTURE '.$name]);$suppliers[]=$sid;
  $uid=wp_insert_user(['user_login'=>'finance_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(),'role'=>'customer']);$users[]=$uid;
  update_post_meta($sid,'_sscn_supply_enabled','yes');update_post_meta($sid,'_sscn_supply_users',[$uid]);
  update_post_meta($sid,S\TERMS_META,['threshold'=>2000,'fee'=>500,'excluded'=>['CN30'],'note'=>'测试约定']);
  $p=new WC_Product_Simple();$p->set_name('FINANCE FIXTURE '.$name);$p->set_regular_price('99');$p->set_status('draft');$p->update_meta_data('_pc_supplier_id',$sid);$p->update_meta_data('_pc_selected_supplier_model','PRIVATE-'.$name);$p->save();$products[]=$p;
  S\save_costs($p->get_id(),$sid,[$p->get_id()=>'8.10']);
 }
 [$sa,$sb]=$suppliers;[$ua,$ub]=$users;
 $variable=new WC_Product_Variable();$variable->set_name('FINANCE variable');$variable->set_status('draft');$variable->update_meta_data('_pc_supplier_id',$sa);$variable->save();$products_extra=[];$products_extra[]=$variable;
 $variant=new WC_Product_Variation();$variant->set_parent_id($variable->get_id());$variant->set_regular_price('20');$variant->save();$products_extra[]=$variant;
 S\save_costs($variable->get_id(),$sa,[$variable->get_id()=>'7.50',$variant->get_id()=>'']);
 sf_ok(S\agreed_cost(wc_get_product($variant->get_id()),$sa)===750,'blank variation price inherits supplier-bound parent price');
 S\save_costs($variable->get_id(),$sa,[$variant->get_id()=>'8.25']);sf_ok(S\agreed_cost(wc_get_product($variant->get_id()),$sa)===825,'variation agreed price overrides default');
 S\save_costs($variable->get_id(),$sa,[$variable->get_id()=>'',$variant->get_id()=>'']);sf_ok(S\agreed_cost(wc_get_product($variant->get_id()),$sa)===null,'blank prices remain unknown');
 sf_ok(S\money_input('8.10')===810&&S\money_input('')===null&&S\money_input('-2.35',true)===-235,'exact fen parsing and unknown distinction');
 sf_no(fn()=>S\money_input('1.234'),'fractional fen rejected');sf_no(fn()=>S\money_input('-1'),'negative base cost rejected');
 $make=static function($consent=false,$region='CN11')use(&$orders,$products){$o=wc_create_order();$orders[]=$o->get_id();$o->set_currency('CNY');$o->set_shipping_country('CN');$o->set_shipping_state($region);$o->set_shipping_address_1('FICTIONAL ADDRESS');foreach($products as $p)$o->add_product($p,2);C::capture($o,$consent);$o->calculate_totals();$o->save();$o->payment_complete('FIXTURE-FINANCE');return wc_get_order($o->get_id());};
 $o=$make();$id=$o->get_id();$s=S\state($o);$p=$s['parcels'][$sa];$item=array_key_first($p['items']);
 sf_ok(S\finance_total($p)===2120&&$p['finance']['freight']===500,'supplier subtotal, not retail or whole order, determines freight');
 S\save_costs($products[0]->get_id(),$sa,[$products[0]->get_id()=>'9.99']);update_post_meta($sa,S\TERMS_META,['threshold'=>0,'fee'=>0]);S\create($id);
 sf_ok(S\finance_total(S\state(wc_get_order($id))['parcels'][$sa])===2120,'existing price and freight snapshots immutable');
 update_post_meta($products[0]->get_id(),'_pc_supplier_id',$sb);sf_ok(S\agreed_cost(wc_get_product($products[0]->get_id()),$sb)===null,'cost not inherited by a new supplier');update_post_meta($products[0]->get_id(),'_pc_supplier_id',$sa);
 sf_no(fn()=>S\save_costs($products[0]->get_id(),$sb,[$products[0]->get_id()=>'1']),'stale supplier cost save rejected');
 wp_set_current_user($ua);
 sf_no(fn()=>S\finance_update($id,$sa,'finance_adjust',1,['finance_note'=>'fake','adjustment'=>'-1']),'supplier cannot alter settlement');
 sf_no(fn()=>S\update_parcel($id,$sb,'replace',1,[]),'cross-supplier replacement denied');
 sf_no(fn()=>S\update_parcel($id,$sa,'replace',1,['replacement'=>[$item=>['qty'=>'1','color'=>'蓝色']]]),'replacement without customer permission denied');
 ob_start();S\parcel_html($o,$sa,$p);$html=ob_get_clean();sf_ok(str_contains($html,'¥8.10')&&str_contains($html,'¥21.20')&&!str_contains($html,'PRIVATE-B')&&!str_contains($html,'¥99.00'),'mobile parcel shows private own costs, no other supplier or retail price');
 wp_set_current_user($staff);$note=['finance_note'=>'核对测试','reconciled'=>'1'];
 sf_no(fn()=>S\finance_update($id,$sa,'finance_confirm',1,$note),'unshipped costs cannot enter ledger');
 S\update_parcel($id,$sa,'accept',1);S\update_parcel($id,$sa,'ship',2,['carrier'=>'测试快递','tracking'=>'TESTFIN123','all_items'=>'1']);
 S\finance_update($id,$sa,'finance_confirm',3,$note);
 sf_no(fn()=>S\finance_update($id,$sa,'finance_confirm',3,$note),'stale charge confirmation rejected');
 sf_no(fn()=>S\finance_update($id,$sa,'finance_settle',4,$note),'legacy settle button disabled in favor of supplier ledger');
 sf_ok(S\ledger_query($sa,[])['charges']===2120,'confirmed shipped costs enter supplier account');
 S\finance_update($id,$sa,'finance_adjust',4,['finance_note'=>'退款差额','adjustment'=>'-2']);
 sf_ok(S\ledger_query($sa,[])['charges']===2120,'unconfirmed cost changes preserve posted ledger');
 S\finance_update($id,$sa,'finance_confirm',5,$note);
 sf_ok(S\ledger_query($sa,[])['charges']===1920,'reconfirmation posts only cost adjustment delta');
 $o=$make(true);$id=$o->get_id();$p=S\state($o)['parcels'][$sa];$item=array_key_first($p['items']);wp_set_current_user($ua);
 sf_no(fn()=>S\update_parcel($id,$sa,'replace',1,['replacement'=>[$item=>['qty'=>'3','color'=>'蓝色']]]),'replacement quantity bounded by ordered line');
 S\update_parcel($id,$sa,'replace',1,['replacement'=>[$item=>['qty'=>'1','color'=>'蓝色']]]);
 sf_ok(S\shipped_replacement_details(wc_get_order($id))==='','draft replacements not yet represented as shipped');
 S\update_parcel($id,$sa,'accept',2);S\update_parcel($id,$sa,'ship',3,['carrier'=>'测试快递','tracking'=>'TEST123456','all_items'=>'1']);
 $o=wc_get_order($id);sf_ok(str_contains(implode('',C::summary($o)),'待退 ¥2')&&!str_contains(S\shipped_replacement_details($o),'PRIVATE-'),'shipped replacements feed existing once-per-order compensation summary without private model');
 wp_set_current_user($staff);C::update($id,['revision'=>0,'later'=>'','performed'=>'','details'=>'','refund_id'=>0]);sf_ok(C::state(wc_get_order($id))['performed'],'admin compensation editor incorporates supplier fulfillment');
 $o=$make();sf_ok(S\state($o)['parcels'][$sa]['finance']['freight']===0,'zero threshold means free freight');
 $o=$make(false,'CN30');$p=S\state($o)['parcels'][$sb];sf_ok($p['finance']['freight']===null,'excluded province waits for manual freight');
 $s=S\state($o);unset($s['parcels'][$sb]['finance']);S\save_state($o,$s);$p=$s['parcels'][$sb];sf_ok(S\finance_total($p)===null,'legacy parcel not silently repriced');$units=[];foreach($p['items'] as $key=>$v)$units[$key]='7.00';
 S\finance_update($o->get_id(),$sb,'finance_fill',1,['unit'=>$units,'freight'=>'3','finance_note'=>'旧单双方核对']);sf_ok(S\finance_total(S\state(wc_get_order($o->get_id()))['parcels'][$sb])===1700,'explicit legacy completion with audit');
 sf_no(fn()=>S\rebuild($o->get_id()),'audited finances prevent destructive allocation rebuild');
 wp_set_current_user($ua);sf_no(fn()=>S\settlement_query($sb,[]),'cross-supplier settlement query denied');sf_no(fn()=>S\settlement_query($sa,['from'=>'2026-02-30']),'invalid date rejected');
 $_GET=['view'=>'settlements','supplier'=>$sa];$_REQUEST=$_GET;ob_start();S\portal_content();$html=ob_get_clean();sf_ok(str_contains($html,'供货对账')&&!str_contains($html,'导出本次'),'supplier sees read-only ledger without admin export');
 $_GET=['order'=>$id,'supplier'=>$sa];$_REQUEST=$_GET;ob_start();S\portal_document();$html=ob_get_clean();sf_ok(str_contains($html,'返回供货单列表')&&str_contains($html,'supply-item'),'full mobile portal detail renders');
 wp_set_current_user($staff);wp_scripts()->done=array_values(array_diff(wp_scripts()->done,['sscn-supplier-portal']));ob_start();S\portal_document();$adminHtml=ob_get_clean();sf_ok(str_contains($adminHtml,'管理员核对与结算')&&str_contains($adminHtml,'返回供货单列表')&&str_contains($adminHtml,'supplier-portal.js'),'complete admin detail and footer assets render through notification hooks');
 ob_start();S\cost_box(get_post($products[0]->get_id()));S\terms_box(get_post($sa));$html=ob_get_clean();sf_ok(str_contains($html,'默认每双采购价')&&str_contains($html,'包邮'),'admin cost and freight forms render');
 sf_ok(wc_get_order($id)->get_total()==='396.00','procurement and compensation records do not change customer total');
} finally {
 wp_set_current_user($staff);$_GET=$oldGet;$_REQUEST=$oldRequest;
 foreach($orders as $id){foreach($suppliers as $sid){wp_clear_scheduled_hook('sscn_supply_sms',[$id,$sid]);wp_clear_scheduled_hook('sscn_supply_wechat',[$id,$sid]);}wp_clear_scheduled_hook('sscn_supply_create',[$id]);$o=wc_get_order($id);if($o)$o->delete(true);}
 global $wpdb;foreach($suppliers as $sid)$wpdb->delete(S\ledger_table(),['supplier_id'=>$sid]);
 foreach(array_reverse($products_extra ?? []) as $p)$p->delete(true);foreach($products as $p)$p->delete(true);foreach($suppliers as $sid)wp_delete_post($sid,true);require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $uid)wp_delete_user($uid);
 if($since===null)delete_option('sscn_supply_since');else update_option('sscn_supply_since',$since,false);remove_filter('pre_http_request',$guard,99);remove_filter('pre_wp_mail','__return_true',99);
}
