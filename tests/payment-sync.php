<?php
use SockSpecsCN\PaymentSync as S;
use SockSpecsCN\Commerce as C;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || wp_get_environment_type() !== 'local') throw new RuntimeException('Local only');
function ps_ok($v,$msg){if(!$v)throw new RuntimeException($msg);echo "PASS $msg\n";}
ob_start();$staff=get_current_user_id();$cookies=$_COOKIE;$session=WC()->session;$users=[];$orders=[];$tokens=[];
add_filter('pre_wp_mail','__return_true',999);
$guard=static function(){throw new RuntimeException('External network forbidden');};add_filter('pre_http_request',$guard,999);
try {
 foreach([1,2] as $i){$id=wp_insert_user(['user_login'=>'ps_fixture_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(),'role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('fixture');$users[]=$id;}
 wp_set_current_user($users[0]);$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($users[0],time()+3600,'logged_in');$first_cookie=$_COOKIE[LOGGED_IN_COOKIE];
 $make=static function($user)use(&$orders){$o=wc_create_order(['customer_id'=>$user]);$o->set_payment_method('sscn_alipay');$o->set_total('0.01');$o->update_meta_data(C\ATTEMPT_META,['trade'=>'LOCALONLY','method'=>'sscn_alipay','amount'=>1,'mode'=>'wap','created'=>time(),'last_query'=>time()]);$o->save();$orders[]=$o;return $o;};
 $o=$make($users[0]);
 ps_ok(S\result(str_repeat('a',48))===['state'=>'stop'],'ordinary unpaid order does not activate synchronization');
 S\remember($o);$token=$_COOKIE[S\COOKIE];$tokens[]=$token;
 ps_ok(S\context($token)[1]->get_id()===$o->get_id(),'just-started order remembered across page loads');
 ps_ok(S\result($token)['state']==='pending','pending result retains marker without changing order');
 ps_ok(S\result($token,true)['state']==='pending'&&S\context($token)!==null,'client acknowledgement cannot mark pending paid or delete marker');
 wp_set_current_user($users[1]);$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($users[1],time()+3600,'logged_in');
 ps_ok(S\context($token)===null,'other customer cannot query marker');
 wp_set_current_user($users[0]);$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($users[0],time()+3600,'logged_in');
 ps_ok(S\context($token)===null,'different session of same customer cannot query marker');
 $_COOKIE[LOGGED_IN_COOKIE]=$first_cookie;
 $o->set_status('processing');$o->save();
 ps_ok(S\result($token)['state']==='paid'&&S\context($token)!==null,'callback paid status retained until browser acknowledgement');
 ps_ok(S\result($token,true)['state']==='paid'&&S\context($token)===null,'confirmed browser acknowledgement consumes marker');
 S\remember($o);$t=$_COOKIE[S\COOKIE];$tokens[]=$t;$row=get_transient(S\token_key($t));$row['expires']=time()-1;set_transient(S\token_key($t),$row,60);
 ps_ok(S\result($t)['state']==='stop','expired marker stops without provider request');
 S\remember($o);$old=$_COOKIE[S\COOKIE];$tokens[]=$old;$next=$make($users[0]);S\remember($next);$new=$_COOKIE[S\COOKIE];$tokens[]=$new;
 ps_ok(S\context($old)===null&&S\context($new)[1]->get_id()===$next->get_id(),'new attempt supersedes only this browser previous marker');
 $next->set_status('cancelled');$next->save();ps_ok(S\result($new)['state']==='stop','cancelled order stops without provider request');
 wp_set_current_user(0);unset($_COOKIE[LOGGED_IN_COOKIE]);WC()->session=new class {function get_customer_id(){return 'guest-session-a';}};
 $guest=$make(0);S\remember($guest);$t=$_COOKIE[S\COOKIE];$tokens[]=$t;ps_ok(S\context($t)!==null,'guest marker bound to WooCommerce session');
 WC()->session=new class {function get_customer_id(){return 'guest-session-b';}};ps_ok(S\context($t)===null,'different guest session rejected');
} finally {
 WC()->session=$session;foreach($tokens as $t)delete_transient(S\token_key($t));foreach($orders as $o)$o->delete(true);require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id)wp_delete_user($id);wp_set_current_user($staff);$_COOKIE=$cookies;remove_filter('pre_http_request',$guard,999);remove_filter('pre_wp_mail','__return_true',999);
}
ob_end_flush();echo "Fixtures removed; no payments or messages sent.\n";
