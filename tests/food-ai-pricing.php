<?php
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function price_ok($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
function price_reject($fn,$msg){try{$fn();}catch(Throwable $e){price_ok(true,$msg);return;}throw new RuntimeException($msg);}
F\ai_install();F\wallet_install();global $wpdb;$staff=get_current_user_id();$ids=[];$policy=F\ai_policy();$p=F\ai_table('policies');$b=F\ai_table('bills');$u=F\ai_table('usage');$month='2098-02';$pmax=(int)$wpdb->get_var("SELECT MAX(id) FROM $p");$bmax=(int)$wpdb->get_var("SELECT MAX(id) FROM $b");
add_filter('pre_wp_mail','__return_true',99);
try{
 foreach(['a','b']as$n){$id=wp_insert_user(['user_login'=>'price_'.$n.'_'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(),'role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('fixture');$ids[]=$id;}
 price_ok(F\ai_projected_charge('2',1000)==='2.22222222'&&F\ai_month_cents('2.22222222')===222,'10 percent gross margin: cost 2 gives 2.22 monthly');
 price_ok(F\ai_projected_charge(null,1000)===null,'unknown usage remains unpriced');
 price_ok(F\ai_month_bounds('2028-02')===['2028-01-31 16:00:00','2028-02-29 16:00:00'],'Beijing leap-month boundaries');
 price_reject(fn()=>F\ai_month_bounds('2026-13'),'invalid month rejected');price_reject(fn()=>F\ai_money_units('-1'),'negative money rejected');price_reject(fn()=>F\ai_projected_charge('2',10000),'100 percent margin rejected');
 F\ai_save_policy('10',(int)$policy['id']);$old=F\ai_policy();
 // The administrator changes pricing while the provider response is in flight.
 $mock=static function($pre,$args,$url)use($staff){if(!str_contains($url,'aliyuncs.com'))throw new RuntimeException('No live network');$old=F\ai_policy();$actor=get_current_user_id();wp_set_current_user($staff);try{F\ai_save_policy('20',(int)$old['id']);}finally{wp_set_current_user($actor);}return ['headers'=>[],'response'=>['code'=>200],'body'=>wp_json_encode(['id'=>'pricing-mock','usage'=>['prompt_tokens'=>100,'completion_tokens'=>20]])];};
 add_filter('pre_http_request',$mock,99,3);wp_set_current_user($ids[0]);F\ai_call(0,'text',[]);wp_set_current_user($staff);remove_filter('pre_http_request',$mock,99);
 $call=$wpdb->get_row("SELECT * FROM $u WHERE provider_id='pricing-mock' ORDER BY id DESC LIMIT 1",ARRAY_A);
 price_ok(json_decode($call['pricing'],true)['marginBps']===1000&&$call['projected_cny']==='0.00005000','in-flight call retains original margin snapshot');
 price_ok((int)F\ai_policy()['margin_bps']===2000,'new policy effective only for subsequent calls');
 price_ok((int)$wpdb->get_var($wpdb->prepare("SELECT margin_bps FROM $p WHERE id=%d",$old['id']))===1000,'prior policy immutable');
 price_reject(fn()=>F\ai_save_policy('15',(int)$old['id']),'stale policy revision rejected');
 $wpdb->delete($u,['id'=>$call['id']]);
 [$start,$end]=F\ai_month_bounds($month);
 $insert=static function($uid,$date,$cost,$projected)use($wpdb,$u){$ok=$wpdb->insert($u,['request_id'=>0,'user_id'=>$uid,'kind'=>'text','model'=>'test','status'=>'responded','created_at'=>$date,'estimated_cny'=>$cost,'projected_cny'=>$projected,'pricing'=>'{}']);if(!$ok)throw new RuntimeException('fixture insert');};
 foreach($ids as$id){$insert($id,$start,'0.0027','0.003');$insert($id,$start,'0.0027','0.003');$insert($id,$end,'99','99');}
 $report=F\ai_month_report($month);price_ok($report['totals']['calls']===4&&$report['totals']['charge_cents']===2,'sum tiny calls before monthly rounding separately per user; exclusive month end');
 $insert($ids[0],$start,null,null);$insert($ids[1],$start,'1',null);$report=F\ai_month_report($month);price_ok($report['totals']['unknown']===1&&$report['totals']['unpriced']===2,'unknown costs and pre-pricing legacy calls flagged separately');
 F\ai_save_bill($month,'2.00','0.10','Local test scope',0);$bill=F\ai_latest_bill($month);price_ok($bill['provider_cny']==='2.00','scoped actual invoice saved');
 F\ai_save_bill($month,'2.20','0.10','Corrected local test',$bill['id']);price_ok(F\ai_latest_bill($month)['provider_cny']==='2.20'&&$wpdb->get_var($wpdb->prepare("SELECT provider_cny FROM $b WHERE id=%d",$bill['id']))==='2.00','invoice revision preserves original');
 price_reject(fn()=>F\ai_save_bill($month,'3','0','stale',$bill['id']),'invoice stale revision rejected');
 price_reject(fn()=>F\ai_save_bill($month,'2.123','0','invalid',0),'invalid invoice precision rejected');
 price_reject(fn()=>F\ai_save_bill($month,'2','0','',0),'invoice requires scoped source note');
 wp_set_current_user($ids[0]);price_reject(fn()=>F\ai_save_policy('12',F\ai_policy()['id']),'customer cannot change margin');price_reject(fn()=>F\ai_save_bill($month,'2','0','forbidden',0),'customer cannot edit bill');ob_start();F\ai_pricing_admin();$html=ob_get_clean();price_ok($html==='','customer cannot see reconciliation');
 wp_set_current_user($staff);$_GET['month']=$month;ob_start();F\ai_pricing_admin();$html=ob_get_clean();price_ok(str_contains($html,'暂不计算模拟毛利率')&&str_contains($html,'每位用户本月模拟费用'),'admin incomplete-data report rendered');unset($_GET['month']);
 echo "All pricing checks passed; no real provider calls or charges.\n";
}finally{
 if(isset($mock))remove_filter('pre_http_request',$mock,99);wp_set_current_user($staff);require_once ABSPATH.'wp-admin/includes/user.php';foreach($ids as$id){foreach(['ledger','holds']as$t)$wpdb->delete(F\wallet_table($t),['user_id'=>$id]);wp_delete_user($id);}
 $wpdb->query($wpdb->prepare("DELETE FROM $p WHERE id>%d",$pmax));$wpdb->query($wpdb->prepare("DELETE FROM $b WHERE id>%d",$bmax));$wpdb->delete($u,['provider_id'=>'pricing-mock']);
}
