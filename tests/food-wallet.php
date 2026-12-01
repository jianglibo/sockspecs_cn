<?php
use SockSpecsCN\FoodTool as F;
use SockSpecsCN\Commerce as C;
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local fixtures only');
function wallet_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function wallet_no($fn,$m){try{$fn();}catch(Throwable $e){echo "PASS $m\n";return $e;}throw new RuntimeException($m);}
F\ai_install();F\wallet_install();F\wallet_install_product();global $wpdb;$staff=get_current_user_id();$users=[];$orders=[];$usage=[];$pause=get_option('sscn_food_wallet_pause');$limit=get_option('sscn_food_wallet_day_limit');$httpCalls=0;
add_filter('pre_wp_mail','__return_true',99);
$mock=static function($pre,$args,$url)use(&$httpCalls){++$httpCalls;if(!str_contains($url,'aliyuncs.com'))throw new RuntimeException('Blocked external HTTP');return ['headers'=>[],'response'=>['code'=>200],'body'=>wp_json_encode(['id'=>'wallet-test','usage'=>['prompt_tokens'=>100,'completion_tokens'=>20],'choices'=>[['message'=>['content'=>'{"items":[],"message":"无食物"}']]]])];};add_filter('pre_http_request',$mock,99,3);
try{
 update_option('sscn_food_wallet_pause','');update_option('sscn_food_wallet_day_limit','10000.00');
 foreach(['a','b']as$n){$id=wp_insert_user(['user_login'=>'wallet_'.$n.'_'.bin2hex(random_bytes(5)),'user_email'=>'wallet_'.$n.'_'.bin2hex(random_bytes(5)).'@example.test','user_pass'=>wp_generate_password(),'role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('user fixture');$users[]=$id;}
 [$a,$b]=$users;wp_set_current_user($a);
 wallet_ok(F\wallet_snapshot($a)['available']==='2.0000'&&F\wallet_snapshot($a)['available']==='2.0000','welcome allowance exactly once across refreshes');
 wallet_ok(F\wallet_topup_fen('1')===100&&F\wallet_topup_fen('99.99')===9999,'recharge lower and upper bounds');
 foreach(['0','0.99','100','100.00','1.001','1e1','-5','01','NaN']as$amount)wallet_no(fn()=>F\wallet_topup_fen($amount),'invalid recharge '.$amount);
 $key=wp_generate_uuid4();$o=F\wallet_new_order('5',$key,'sscn_alipay');$orders[]=$o->get_id();
 wallet_ok(F\wallet_new_order('5',$key,'sscn_alipay')->get_id()===$o->get_id(),'double-submit creates only one recharge order');
 wallet_no(fn()=>F\wallet_new_order('6',$key,'sscn_alipay'),'same request cannot change amount');
 wallet_ok(!$o->needs_shipping_address()&&!$o->get_items('coupon')&&!$o->get_items('shipping')&&$o->get_total()==='5.00','virtual top-up needs no shipping, discount, or minimum socks');
 F\wallet_credit_order($o);wallet_ok(F\wallet_snapshot($a)['balance']==='2.0000','unpaid recharge never credited');
 $trade='SCN'.$o->get_id().'X'.bin2hex(random_bytes(8));$attempt=['trade'=>$trade,'amount'=>500,'method'=>'sscn_alipay','mode'=>'page','created'=>time()];$o->update_meta_data(C\ATTEMPT_META,$attempt);$o->save();
 $event=['trade'=>$trade,'amount'=>500,'currency'=>'CNY','transaction'=>'WALLET_TEST_123'];
 wallet_no(fn()=>C\complete_payment('sscn_alipay',array_replace($event,['amount'=>100])),'wrong callback amount cannot credit wallet');
 C\complete_payment('sscn_alipay',$event);C\complete_payment('sscn_alipay',$event);
 $o=wc_get_order($o->get_id());wallet_ok(F\wallet_snapshot($a)['balance']==='7.0000','verified completion credited once after duplicate notifications');
 wallet_ok(!SockSpecsCN\Supply\state($o),'recharge creates no supplier parcel or notice');
 wallet_ok(ParameterCommerce\Referral_Store::first_order(get_userdata($a)->user_email,$a),'paid recharge does not consume merchandise first-order eligibility');
 $o->set_total('4.00');wallet_no(fn()=>F\wallet_topup_validate($o),'modified order total invalidates recharge');$o->set_total('5.00');
 $refund=wc_create_refund(['order_id'=>$o->get_id(),'amount'=>'1.00','reason'=>'fixture','refund_payment'=>false,'restock_items'=>false]);if(is_wp_error($refund))throw new RuntimeException($refund->get_error_message());
 F\wallet_recover($o->get_id());F\wallet_recover($o->get_id());wallet_ok(F\wallet_snapshot($a)['balance']==='6.0000','partial refund debited once');
 $make=static function($uid)use($wpdb,&$usage){$wpdb->insert(F\ai_table('usage'),['request_id'=>0,'user_id'=>$uid,'kind'=>'text','model'=>'fixture','status'=>'pending','created_at'=>gmdate('Y-m-d H:i:s'),'pricing'=>'{}']);$id=(int)$wpdb->insert_id;$usage[]=$id;return$id;};
 $id=$make($a);F\wallet_reserve($id,90000000,1000);wallet_ok(F\wallet_snapshot($a)['available']==='5.0000','reserve spending before provider call');
 wallet_no(fn()=>F\wallet_reserve($id,90000000,1000),'same usage cannot invoke provider twice');
 F\wallet_settle($id,9000000,10000000);F\wallet_settle($id,9000000,10000000);wallet_ok(F\wallet_snapshot($a)['balance']==='5.9000'&&F\wallet_snapshot($a)['held']==='0.0000','actual charge settles once and releases reserve difference');
 $id=$make($a);F\wallet_reserve($id,9000000,1000);F\wallet_settle($id,null,null);wallet_ok(F\wallet_snapshot($a)['held']==='0.1000','timeout or unknown usage remains reserved');
 $wpdb->update(F\wallet_table('holds'),['created_at'=>'2020-01-01 00:00:00'],['usage_id'=>$id]);wallet_ok(F\wallet_daily_cost()>=9000000,'unknown usage still counts against budget across days');
 F\wallet_settle($id,0,0,'provider verified no charge');wallet_ok(F\wallet_snapshot($a)['held']==='0.0000','confirmed no-charge releases hold');
 wp_set_current_user($b);$id=$make($b);F\wallet_reserve($id,180000000,1000);
 $second=$make($b);wallet_no(fn()=>F\wallet_reserve($second,1000,1000),'concurrent reservation cannot spend already-held welcome credit');
 F\wallet_settle($id,180000000,200000000);wallet_ok(F\wallet_snapshot($b)['available']==='0.0000','welcome allowance can be exhausted');
 $before=$httpCalls;wallet_no(fn()=>F\ai_call(0,'text',['messages'=>[['role'=>'user','content'=>'一个鸡蛋']]]),'empty balance rejects before provider HTTP');wallet_ok($httpCalls===$before,'no external cost for rejected request');
 wp_set_current_user($a);update_option('sscn_food_wallet_day_limit','1.00');$id=$make($a);wallet_no(fn()=>F\wallet_reserve($id,10000,1000),'global rolling cost cap stops user with money');update_option('sscn_food_wallet_day_limit','10000.00');
 $before=F\wallet_totals($a)['balance'];F\ai_call(0,'text',['messages'=>[['role'=>'user','content'=>'一个鸡蛋']]]);$row=$wpdb->get_row("SELECT * FROM ".F\ai_table('usage')." WHERE provider_id='wallet-test' ORDER BY id DESC LIMIT 1",ARRAY_A);
 wallet_ok(F\wallet_totals($a)['balance']===$before-F\ai_money_units($row['projected_cny']),'real metering path charges precise fractional cents');
 wallet_ok(json_decode($row['pricing'],true)['mode']==='prepaid','provider call retains prepaid price snapshot');
 $id=$make($a);F\wallet_reserve($id,100,1000);F\wallet_settle($id,200,300);wallet_ok((bool)get_option('sscn_food_wallet_pause'),'unexpected cost above bound trips global circuit breaker');update_option('sscn_food_wallet_pause','');
 $allBefore=F\wallet_totals($a)['balance'];F\ai_delete_user($a);wallet_ok(F\wallet_totals($a)['balance']===$allBefore&&F\wallet_snapshot($a)['balance']!=='2.0000','privacy erasure does not reset financial balance or gift');
 $r=new WP_REST_Request('GET','/sscn/v1/food-wallet');$r->set_param('order',$o->get_id());wp_set_current_user($b);$resp=F\wallet_api($r);wallet_ok(is_wp_error($resp)&&$resp->get_error_data()['status']===403,'another user cannot read recharge status');
 wp_set_current_user($a);ob_start();F\wallet_admin();wallet_ok(ob_get_clean()==='','customer cannot change budget or resolve charges');
 echo "Wallet tests complete; all provider responses mocked, no real payment or messages.\n";
}finally{
 remove_filter('pre_http_request',$mock,99);wp_set_current_user($staff);
 foreach($orders as$id){wp_clear_scheduled_hook('sscn_ai_topup_recover',[$id]);wp_clear_scheduled_hook('sscn_payment_reconcile',[$id]);$o=wc_get_order($id);if($o){foreach($o->get_refunds()as$refund)$refund->delete(true);$o->delete(true);}}
 foreach($users as$id){foreach(['ledger','holds']as$t)$wpdb->delete(F\wallet_table($t),['user_id'=>$id]);$wpdb->delete(F\ai_table('usage'),['user_id'=>$id]);$wpdb->delete(F\ai_table(),['user_id'=>$id]);}
 require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as$id)wp_delete_user($id);
 update_option('sscn_food_wallet_pause',$pause);update_option('sscn_food_wallet_day_limit',$limit);remove_filter('pre_wp_mail','__return_true',99);
}
