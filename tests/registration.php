<?php
use SockSpecsCN\Registration as R;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME!=='sockspecs_cn' || wp_get_environment_type()!=='local') throw new RuntimeException('Local domestic only');
function reg_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
ob_start();$staff=get_current_user_id();$users=[];$mails=[];$orders=[];
$block=static function($pre,$args)use(&$mails){$mails[]=$args;return true;};add_filter('pre_wp_mail',$block,999,2);
$network=static function(){throw new RuntimeException('External HTTP forbidden');};add_filter('pre_http_request',$network,999);
try{
 WC()->mailer();wp_set_current_user(0);$email='registration-'.bin2hex(random_bytes(5)).'@example.invalid';
 $id=wc_create_new_customer($email);if(is_wp_error($id))throw new RuntimeException($id->get_error_message());$users[]=$id;
 reg_ok(R\pending($id),'new WooCommerce email account is pending');
 reg_ok(apply_filters('woocommerce_registration_auth_new_customer',true,$id)===false,'registration does not log in');
 reg_ok(apply_filters('send_auth_cookies',true,0,0,$id)===false,'checkout cannot issue pending authentication cookie');
 reg_ok(apply_filters('determine_current_user',$id)===false,'pending cookie identity rejected');
 $auth=apply_filters('wp_authenticate_user',get_userdata($id));reg_ok(is_wp_error($auth)&&str_contains($auth->get_error_message(),'Junk'),'pending login shows registration and junk-folder help');
 reg_ok(count($mails)===1&&str_contains($mails[0]['message'],'设置密码')&&str_contains($mails[0]['message'],'Junk'),'initial email contains completion link and junk reminder');
 $first=get_userdata($id)->user_activation_key;R\resend($email,'fixture-1');$second=get_userdata($id)->user_activation_key;
 reg_ok($first!==$second&&count($mails)===2,'resend generates a new native registration link');
 R\resend($email,'fixture-1');reg_ok(count($mails)===2,'immediate repeated resend is throttled');
 R\resend('unknown-'.bin2hex(random_bytes(3)).'@example.invalid','fixture-1');reg_ok(count($mails)===2,'unknown email does not create an account or send');
 $user=get_userdata($id);$old=get_password_reset_key($user);$key=get_password_reset_key($user);
 reg_ok(is_wp_error(check_password_reset_key($old,$user->user_login)),'new link invalidates old link');
 reg_ok(check_password_reset_key($key,$user->user_login) instanceof WP_User,'new valid key accepted');
 global $wpdb;$wpdb->update($wpdb->users,['user_activation_key'=>(time()-86401).':'.wp_fast_hash($key)],['ID'=>$id]);clean_user_cache($id);
 reg_ok(is_wp_error(check_password_reset_key($key,$user->user_login)),'24-hour expiry enforced');
 wp_set_current_user($id);wc_set_customer_auth_cookie($id);
 reg_ok(get_current_user_id()===0,'checkout stays guest before verification');
 foreach(['checkout','store-api'] as $via){
  $o=new WC_Order();$o->set_created_via($via);$o->set_billing_email($email);$o->set_customer_id($id);$o->save();$orders[]=$o->get_id();
  reg_ok($o->get_customer_id()===0&&(int)$o->get_meta('_sscn_pending_registration_customer')===$id,$via.' order keeps guest payment and receipt access');
 }
 $key=get_password_reset_key(get_userdata($id));$verified=check_password_reset_key($key,$user->user_login);
 reset_password($verified,'Fixture-password-2026-Strong');
 reg_ok(!R\pending($id)&&get_user_meta($id,R\VERIFIED,true),'successful native password setup completes registration');
 foreach($orders as $oid)reg_ok(wc_get_order($oid)->get_customer_id()===$id,'only linked checkout order attached after email verification');
 reg_ok(is_wp_error(check_password_reset_key($key,$user->user_login)),'used link cannot be replayed');
 reg_ok(!is_wp_error(wp_authenticate($user->user_login,'Fixture-password-2026-Strong')),'chosen password works after verification');
 do_action('woocommerce_customer_reset_password',get_userdata($id));reg_ok(get_current_user_id()===$id,'WooCommerce completion signs in verified user');
 $legacy=wp_insert_user(['user_login'=>'legacy_fixture_'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'customer']);$users[]=$legacy;
 reg_ok(!R\pending($legacy)&&apply_filters('send_auth_cookies',true,0,0,$legacy)===true,'existing/admin-created accounts remain unaffected');
 wp_set_current_user(0);$secondid=wc_create_new_customer('pending-'.bin2hex(random_bytes(4)).'@example.invalid');$users[]=$secondid;
 wp_set_current_user($secondid);reg_ok(!SockSpecsCN\Supply\authorized(89),'pending account cannot access supplier portal');
 try{SockSpecsCN\Supply\claim_invite(89,'not-a-token');throw new RuntimeException('Pending invite unexpectedly passed');}catch(RuntimeException $e){reg_ok(str_contains($e->getMessage(),'注册'),'pending account cannot accept supplier invite');}
 wp_set_current_user(0);$_GET=['registration'=>'pending','resent'=>'1'];ob_start();R\panel();$html=ob_get_clean();reg_ok(str_contains($html,'Spam／Junk')&&str_contains($html,'重新发送注册邮件')&&str_contains($html,'24小时'),'resend UI contains expiry and junk guidance');$_GET=[];
 echo 'MAILS_INTERCEPTED='.count($mails)."; no real messages sent\n";
}finally{
 foreach($orders as $oid){$o=wc_get_order($oid);if($o)$o->delete(true);}
 wp_set_current_user($staff);require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id)wp_delete_user($id);
 unset($GLOBALS['sscn_new_pending_registration'],$GLOBALS['sscn_registration_completed']);$_GET=[];
 remove_filter('pre_wp_mail',$block,999);remove_filter('pre_http_request',$network,999);
}

ob_end_flush();
