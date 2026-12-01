<?php
/** Real local WooCommerce objects; no SMS, email or payment requests. Deletes fixtures. */
use SockSpecsCN\Supply as S;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local domestic only');
function sp_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function sp_no($f,$m){try{$f();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
$oldGet=$_GET;$oldRequest=$_REQUEST;$oldCookie=$_COOKIE['sscn_auth_browser']??null;$oldUri=$_SERVER['REQUEST_URI']??null;
$staff=get_current_user_id(); $since=get_option('sscn_supply_since',null); $users=[];$suppliers=[];$products=[];$orders=[];
$guard=static function(){throw new RuntimeException('No external HTTP in fixtures');}; add_filter('pre_http_request',$guard,99);
add_filter('pre_wp_mail','__return_true',99);
update_option('sscn_supply_since',time()-30,false);
try{
 sp_ok(S\url()===home_url('/supplier'),'fixed supplier URL has no routing query');
 sp_ok(S\portal_path('/supplier')&&S\portal_path('/supplier/')&&!S\portal_path('/supplier-extra'),'exact path routing');
 $_GET=['sscn_supplier'=>'1','supplier'=>'42','order'=>'123','invite'=>str_repeat('a',64),'redirect_to'=>'https://invalid.example/'];
 $canonical=S\request_url();parse_str(wp_parse_url($canonical,PHP_URL_QUERY),$q);
 sp_ok(!isset($q['sscn_supplier'])&&!isset($q['redirect_to'])&&$q['supplier']==='42'&&$q['invite']===str_repeat('a',64),'legacy navigation preserves only supported selectors and invite');
 $_COOKIE['sscn_auth_browser']=bin2hex(random_bytes(32));S\remember_login_return();$cookie=$_COOKIE['sscn_auth_browser'];
 sp_ok(S\login_return()===$canonical,'login remembers exact internal destination');
 $_COOKIE['sscn_auth_browser']=bin2hex(random_bytes(32));sp_ok(S\login_return()==='','return destination isolated by browser');$_COOKIE['sscn_auth_browser']=$cookie;
 SockSpecsCN\Auth\save_state([]);sp_ok(S\login_return()===$canonical,'SMS signup state reset preserves portal return');
 sp_ok(S\login_return(true)===$canonical&&S\login_return()==='','return destination consumed once');
 set_transient(S\return_key(),'https://invalid.example/supplier',60);sp_ok(S\login_return(true)==='','external return URL refused');
 $_GET=[];$_REQUEST=[];
 foreach(['A','B'] as $name){
  $sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'FIXTURE supplier '.$name]);$suppliers[]=$sid;
  $uid=wp_insert_user(['user_login'=>'supply_test_'.strtolower($name).'_'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'customer']);$users[]=$uid;
  update_post_meta($sid,'_sscn_supply_enabled','yes');update_post_meta($sid,'_sscn_supply_users',[$uid]);
  $p=new WC_Product_Simple();$p->set_name('FIXTURE product '.$name);$p->set_status('draft');$p->set_regular_price('15');$p->update_meta_data('_pc_supplier_id',$sid);$p->update_meta_data('_pc_selected_supplier_model','MODEL-'.$name);$p->save();$products[]=$p;
 }
 [$sa,$sb]=$suppliers;[$ua,$ub]=$users;
 $make=static function($both=true)use(&$orders,$products){$o=wc_create_order();$orders[]=$o->get_id();$o->set_currency('CNY');$o->set_shipping_first_name('FICTIONAL');$o->set_shipping_address_1('TEST ADDRESS ONLY');$o->set_shipping_phone('13800000000');$o->add_product($products[0],2);if($both)$o->add_product($products[1],2);$o->calculate_totals();$o->save();return $o;};
 $o=$make();S\create($o->get_id());sp_ok(!S\state(wc_get_order($o->get_id())),'unpaid order not allocated');
 $o->payment_complete('TEST-SUPPLY');$o=wc_get_order($o->get_id());$s=S\state($o);sp_ok(count($s['parcels'])===2,'paid order creates two supplier parcels');
 $before=$s;S\create($o->get_id());sp_ok(S\state(wc_get_order($o->get_id()))===$before,'duplicate payment does not recreate allocations');
 $products[0]->update_meta_data('_pc_supplier_id',$sb);$products[0]->save();sp_ok(array_key_exists($sa,S\state(wc_get_order($o->get_id()))['parcels']),'product supplier change does not change existing order');
 $products[0]->update_meta_data('_pc_supplier_id',$sa);$products[0]->save();
 wp_set_current_user($ua);
 sp_ok(S\authorized($sa)&&!S\authorized($sb),'supplier ownership enforcement');
 $_GET=['supplier'=>(string)$sb];$_REQUEST=$_GET;ob_start();S\portal_content();$portal=ob_get_clean();
 sp_ok(str_contains($portal,$o->get_order_number().'-'.$sa)&&!str_contains($portal,$o->get_order_number().'-'.$sb),'forged supplier selector cannot change account permissions');$_GET=[];$_REQUEST=[];
 sp_ok(S\suppliers_for_user()===[$sa],'supplier login discovers only own supplier');
 $result=S\orders_for($sa);sp_ok(in_array($o->get_id(),array_map(fn($r)=>$r->get_id(),$result->orders),true),'scoped WooCommerce order query works');
 ob_start();S\parcel_html($o,$sb,$s['parcels'][$sb]);$html=ob_get_clean();sp_ok($html==='','unauthorized parcel renders no data');
 ob_start();S\parcel_html($o,$sa,$s['parcels'][$sa]);$html=ob_get_clean();sp_ok(str_contains($html,'MODEL-A')&&!str_contains($html,'MODEL-B')&&!str_contains($html,'订单总额'),'supplier sees own original model, not other lines or totals');
 sp_no(fn()=>S\update_parcel($o->get_id(),$sb,'accept',1),'cross-supplier modification denied');
 sp_no(fn()=>S\update_parcel($o->get_id(),$sa,'ship',1,['carrier'=>'测试','tracking'=>'TEST123456','all_items'=>1]),'shipping before acceptance denied');
 S\update_parcel($o->get_id(),$sa,'accept',1);
 sp_no(fn()=>S\update_parcel($o->get_id(),$sa,'issue',1,['note'=>'旧页面']),'stale page revision denied');
 sp_no(fn()=>S\update_parcel($o->get_id(),$sa,'ship',2,['carrier'=>'测试','tracking'=>'TEST123456']),'all-item confirmation required');
 S\update_parcel($o->get_id(),$sa,'ship',2,['carrier'=>'测试快递','tracking'=>'TEST123456','all_items'=>1]);
 $o=wc_get_order($o->get_id());sp_ok($o->get_status()==='processing'&&S\state($o)['parcels'][$sb]['status']==='pending','partial shipment leaves order processing and other parcel pending');
 $lines=implode('\n',S\customer_lines($o));sp_ok(str_contains($lines,'2 个包裹')&&str_contains($lines,'TEST123456')&&!str_contains($lines,'MODEL-A'),'customer parcel summary hides private model');
 wp_set_current_user($ub);S\update_parcel($o->get_id(),$sb,'issue',1,['note'=>'蓝色暂缺']);sp_ok(S\state(wc_get_order($o->get_id()))['parcels'][$sb]['status']==='issue','shortage recorded without replacing goods');
 S\update_parcel($o->get_id(),$sb,'accept',2);S\update_parcel($o->get_id(),$sb,'ship',3,['carrier'=>'测试','tracking'=>'TEST999999','all_items'=>1]);
 sp_ok(wc_get_order($o->get_id())->get_status()==='processing','all shipped does not trigger completion/referral rewards');
 wp_set_current_user($staff);$single=$make(false);$single->payment_complete('TEST-SINGLE');$single=wc_get_order($single->get_id());sp_ok(!str_contains(implode('',S\customer_lines($single)),'分别发货'),'one supplier has no split message');
 S\notify_sms($single->get_id(),$sa);sp_ok(S\state(wc_get_order($single->get_id()))['parcels'][$sa]['sms']['status']==='unconfigured','missing SMS config is explicit, no transmission');
 $single->set_shipping_address_1('CHANGED');$single->save();wp_set_current_user($ua);sp_no(fn()=>S\update_parcel($single->get_id(),$sa,'accept',1),'changed address suspends supplier actions');
 wp_set_current_user($staff);S\rebuild($single->get_id());sp_ok(!S\hold(wc_get_order($single->get_id()),S\state(wc_get_order($single->get_id()))),'staff can rebuild before acceptance');
 $single=wc_get_order($single->get_id());$single->update_status('cancelled');wp_set_current_user($ua);sp_no(fn()=>S\update_parcel($single->get_id(),$sa,'accept',1),'cancelled order cannot ship');
 wp_set_current_user($staff);$link=S\invite($sa);parse_str(wp_parse_url($link,PHP_URL_QUERY),$q);wp_set_current_user($ub);S\claim_invite($sa,$q['invite']);sp_ok(S\authorized($sa),'single-use invite binds an existing ordinary account');
 sp_no(fn()=>S\claim_invite($sa,$q['invite']),'invitation replay denied');
 update_post_meta($sa,'_sscn_supply_enabled','no');sp_ok(!S\authorized($sa),'disabled supplier loses access immediately');
 wp_set_current_user($staff);update_post_meta($sa,'_sscn_supply_enabled','yes');$link=S\invite($sa);parse_str(wp_parse_url($link,PHP_URL_QUERY),$q);$i=get_post_meta($sa,'_sscn_supply_invite',true);$i['expires']=time()-1;update_post_meta($sa,'_sscn_supply_invite',$i);wp_set_current_user($ua);sp_no(fn()=>S\claim_invite($sa,$q['invite']),'expired invite denied');
 wp_set_current_user(0);sp_no(fn()=>S\orders_for($sa),'anonymous data access denied');
 wp_set_current_user($staff);$legacy=$make(false);$legacy->set_date_created(time()-86400);$legacy->save();$legacy->payment_complete('TEST-OLD');sp_ok(!S\state(wc_get_order($legacy->get_id())),'old orders not automatically imported');
 $request=S\sms_request(['access_key_id'=>'fixture','access_key_secret'=>'fixture-secret','sign_name'=>'测试','template_code'=>'SMS_TEST'], '13800000000','123-45');
 $params=$request['body'];$signature=$params['Signature'];unset($params['Signature']);ksort($params);sp_ok(hash_equals($signature,base64_encode(hash_hmac('sha1','POST&%2F&'.rawurlencode(http_build_query($params,'','&',PHP_QUERY_RFC3986)),'fixture-secret&',true))),'SMS signature and fixed payload validated without sending');
 $fixed=S\sms_request(['access_key_id'=>'fixture','access_key_secret'=>'fixture-secret','sign_name'=>'测试','template_code'=>'SMS_512652179','template_params'=>[]], '13800000000','123-45')['body'];
 sp_ok($fixed['TemplateParam']==='{}'&&$fixed['TemplateCode']==='SMS_512652179'&&$fixed['OutId']==='123-45','approved fixed supplier template sends zero variables; internal reference is only provider metadata');
 sp_ok($products[0]->get_regular_price()==='15'&&wc_get_order($o->get_id())->get_total()==='60.00','prices and order total unchanged');
}finally{
 wp_set_current_user($staff);foreach($orders as $id){foreach($suppliers as $sid)wp_clear_scheduled_hook('sscn_supply_sms',[$id,$sid]);wp_clear_scheduled_hook('sscn_supply_create',[$id]);$o=wc_get_order($id);if($o)$o->delete(true);}
 foreach($products as $p)$p->delete(true);foreach($suppliers as $sid)wp_delete_post($sid,true);
 require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $uid)wp_delete_user($uid);
 if($since===null)delete_option('sscn_supply_since');else update_option('sscn_supply_since',$since,false);
 $_GET=$oldGet;$_REQUEST=$oldRequest;if($oldCookie===null)unset($_COOKIE['sscn_auth_browser']);else $_COOKIE['sscn_auth_browser']=$oldCookie;if($oldUri===null)unset($_SERVER['REQUEST_URI']);else $_SERVER['REQUEST_URI']=$oldUri;
 remove_filter('pre_http_request',$guard,99);remove_filter('pre_wp_mail','__return_true',99);
}
