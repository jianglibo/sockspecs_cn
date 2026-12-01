<?php
/** Local-only identity integration tests. No real SMS, email or provider calls. */
use SockSpecsCN\Auth as A;
use SockSpecsCN\Registration as R;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || wp_get_environment_type() !== 'local') throw new RuntimeException('Local domestic only');
function aa_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function aa_no($fn,$m){try{$fn();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
function aa_session($id){wp_set_current_user($id);if($id)$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($id,time()+3600,'logged_in');else unset($_COOKIE[LOGGED_IN_COOKIE]);}
ob_start();$staff=get_current_user_id();$users=[];$orders=[];$suppliers=[];$cookies=$_COOKIE;$sent=[];$remote=$_SERVER['REMOTE_ADDR']??null;
$guard=static function(){throw new RuntimeException('External network forbidden');};add_filter('pre_http_request',$guard,999);add_filter('pre_wp_mail','__return_true',999);
$mock=static function($ok,$channel,$target,$code)use(&$sent){$sent[$target]=$code;return true;};add_filter('sscn_auth_test_delivery',$mock,10,4);
global $wpdb;$prefixes=['_transient_sscn_auth_','_transient_timeout_sscn_auth_'];$saved=[];
foreach($prefixes as $p)foreach($wpdb->get_results($wpdb->prepare("SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like($p).'%'),ARRAY_A) as $r)$saved[$r['option_name']]=$r['option_value'];
$nextPhone=static function(){return '139'.sprintf('%08d',random_int(0,99999999));};
$otp=static function($purpose,$target)use(&$sent){$_SERVER['REMOTE_ADDR']='192.0.2.'.random_int(1,254);$r=A\request_code($purpose,$target);$value=str_starts_with($purpose,'phone')?A\phone($target):A\email($target);return [$r['id'],$sent[$value]];};
$fixture=static function($email='')use(&$users){$id=wp_insert_user(['user_login'=>'auth_fixture_'.bin2hex(random_bytes(6)),'user_pass'=>'Fixture-pass-2026!','user_email'=>$email,'role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('fixture insert');$users[]=$id;return $id;};
try{
 A\install();$_COOKIE['sscn_auth_browser']=bin2hex(random_bytes(32));aa_session(0);
 aa_ok(A\phone('138 1234 5678')==='+8613812345678'&&A\phone('+86 13812345678')==='+8613812345678','phone normalization');
 aa_no(fn()=>A\phone('+1 2125550199'),'non-mainland phone rejected');
 [$challenge,$code]=$otp('phone_login',$p=$nextPhone());$row=get_transient(A\challenge_key($challenge));
 aa_ok($row['hash']!==$code&&!isset($row['code']),'OTP stored as keyed hash');
 aa_no(fn()=>A\request_code('phone_login',$p),'resend throttled');
 $cookie=$_COOKIE['sscn_auth_browser'];$_COOKIE['sscn_auth_browser']=bin2hex(random_bytes(32));aa_no(fn()=>A\verify_code($challenge,$code),'OTP bound to initiating browser');$_COOKIE['sscn_auth_browser']=$cookie;
 $wrong=$code==='000000'?'000001':'000000';aa_no(fn()=>A\verify_code($challenge,$wrong),'wrong OTP rejected');
 $result=A\verify_code($challenge,$code);aa_ok(isset($result['resolve'])&&!A\owner('phone',A\phone($p)),'unknown phone does not create user automatically');
 aa_no(fn()=>A\verify_code($challenge,$code),'OTP replay rejected');
 $id=A\create_phone_user();$users[]=$id;aa_ok(get_userdata($id)->roles===['customer']&&get_userdata($id)->user_email==='','explicit phone registration creates email-free customer');
 aa_no(fn()=>A\create_phone_user(),'phone proof single use');
 aa_session($id);ob_start();do_action('woocommerce_edit_account_form_fields');$html=ob_get_clean();aa_ok(str_contains($html,'管理邮箱')&&str_contains($html,'#sscn-email'),'email-free customer has direct add-email control');
 aa_session($id);aa_ok(!A\recent($id),'new session requires reauthentication');
 aa_no(fn()=>A\request_code('phone_bind',$nextPhone()),'binding requires recent authentication');
 aa_no(fn()=>A\password_reauth('bad'),'incorrect account password rejected');
 A\begin_binding('email');
 ob_start();A\bindings();$html=ob_get_clean();aa_ok(str_contains($html,'<dialog open')&&!str_contains($html,'value="email_bind"'),'unverified operation renders identity modal only');
 // Simulate the send cooldown elapsing for this fixture phone only.
 $h=hash_hmac('sha256',A\phone($p),wp_salt('nonce'));delete_transient('sscn_auth_cool_'.$h);delete_transient('sscn_auth_rate_'.hash('sha256','cool-'.$h.':'.(int)floor(time()/60)));
 [$ch,$c]=$otp('phone_reauth',$p);$s=A\state();$s['challenge']=$ch;A\save_state($s);
 ob_start();A\bindings();$html=ob_get_clean();aa_ok(str_contains($html,'<dialog open')&&str_contains($html,'name="code"'),'current phone verification code stays in modal');
 A\verify_code($ch,$c);ob_start();A\bindings();$html=ob_get_clean();aa_ok(!str_contains($html,'<dialog open')&&str_contains($html,'value="email_bind"'),'phone identity verification resumes chosen email operation');
 $f=A\state();$f['binding_flow']['expires']=time()-1;A\save_state($f);aa_ok(!A\binding_flow(),'expired operation is not resumed');A\clear_binding_flow();
 aa_no(fn()=>A\begin_binding('unlink:email'),'unavailable operation rejected');

 A\mark_recent($id);aa_no(fn()=>A\unlink('phone'),'cannot unlink last usable method');
 [$ch,$c]=$otp('email_bind',$email='auth-'.bin2hex(random_bytes(5)).'@example.invalid');A\verify_code($ch,$c);
 aa_ok(get_userdata($id)->user_email===$email&&A\owner('email',$email)===$id,'verified email bound to original user');
 ob_start();do_action('woocommerce_edit_account_form_fields');$html=ob_get_clean();aa_ok(str_contains($html,'管理邮箱'),'email customer has manage-email link');
 [$ch,$c]=$otp('email_bind',$replacement='replace-'.bin2hex(random_bytes(5)).'@example.invalid');
 aa_ok(get_userdata($id)->user_email===$email,'requesting replacement leaves current email intact');
 A\verify_code($ch,$c);aa_ok(get_userdata($id)->user_email===$replacement&&!A\owner('email',$email)&&A\owner('email',$replacement)===$id,'verified replacement releases old email identity');$email=$replacement;
 $other=$fixture('other-'.bin2hex(random_bytes(5)).'@example.invalid');
 [$ch,$c]=$otp('email_bind',get_userdata($other)->user_email);aa_no(fn()=>A\verify_code($ch,$c),'email belonging to another user not overwritten');
 $otherPhone=A\phone($nextPhone());A\locked(fn()=>A\claim($other,'phone',$otherPhone));
 [$ch,$c]=$otp('phone_bind',$otherPhone);aa_no(fn()=>A\verify_code($ch,$c),'phone belonging to another user not overwritten');
 aa_ok(A\owner('phone',$otherPhone)===$other&&A\owner('phone',A\phone($p))===$id,'collisions preserve both identities');
 $err=new WP_Error();do_action('woocommerce_save_account_details_errors',$err,(object)['ID'=>$id,'user_email'=>'unverified@example.invalid']);aa_ok($err->has_errors(),'native email edit cannot bypass verification');
 $rest=new WP_REST_Request('POST','/wp/v2/users/me');$rest['id']=$id;aa_ok(is_wp_error(apply_filters('rest_pre_insert_user',(object)['user_email'=>'unverified@example.invalid'],$rest)),'REST self-service email cannot bypass verification');
 $err=new WP_Error();do_action('user_profile_update_errors',$err,true,(object)['ID'=>$id,'user_email'=>'unverified@example.invalid']);aa_ok($err->has_errors(),'native profile email cannot bypass verification');
 $err=new WP_Error();do_action('woocommerce_save_account_details_errors',$err,(object)['ID'=>$id]);aa_ok(!$err->has_errors(),'ordinary profile edit remains allowed');
 // A real order and supplier membership continue to use the unchanged user ID.
 $o=wc_create_order(['customer_id'=>$id]);$orders[]=$o->get_id();$o->set_billing_email($email);$o->save();
 $sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'AUTH FIXTURE']);$suppliers[]=$sid;update_post_meta($sid,'_sscn_supply_enabled','yes');update_post_meta($sid,'_sscn_supply_users',[$id]);
 update_user_meta($id,'auth_fixture_ledger','keep');
 [$ch,$c]=$otp('phone_bind',$new=$nextPhone());A\verify_code($ch,$c);
 aa_ok(!A\owner('phone',A\phone($p))&&A\owner('phone',A\phone($new))===$id,'verified phone replacement releases old phone');
 aa_ok(wc_get_order($o->get_id())->get_customer_id()===$id&&SockSpecsCN\Supply\authorized($sid)&&get_user_meta($id,'auth_fixture_ledger',true)==='keep','binding preserves order ownership and supplier membership');
 A\unlink('email');aa_ok(get_userdata($id)->user_email===''&&!A\identity($id,'email'),'email can unlink with usable phone remaining');
 aa_ok(!isset(apply_filters('woocommerce_save_account_details_required_fields',['account_email'=>'Email'])['account_email']),'phone-only profile does not require fake email');
 // Existing email account joins verified phone without losing its user ID.
 aa_session(0);A\save_state([]);[$ch,$c]=$otp('phone_login',$join=$nextPhone());A\verify_code($ch,$c);
 $existing=$fixture($e='existing-'.bin2hex(random_bytes(5)).'@example.invalid');
 [$ch,$c]=$otp('email_login',$e);$r=A\verify_code($ch,$c);aa_ok($r['login']===$existing&&A\owner('phone',A\phone($join))===$existing,'verified email joins phone to existing account');
 aa_session(0);A\save_state([]);[$ch,$c]=$otp('phone_login',$replace=$nextPhone());A\verify_code($ch,$c);aa_no(fn()=>A\join_phone($existing,A\phone($replace)),'join cannot silently replace an existing phone');
 // Email registration pending state completes only after actual email verification.
 A\save_state([]);$pending=wc_create_new_customer($pe='pending-auth-'.bin2hex(random_bytes(4)).'@example.invalid');if(is_wp_error($pending))throw new RuntimeException('pending fixture');$users[]=$pending;
 aa_ok(R\pending($pending),'email signup starts pending');[$ch,$c]=$otp('email_login',$pe);$r=A\verify_code($ch,$c);aa_ok($r['login']===$pending&&!R\pending($pending),'verified email OTP completes pending email registration');
 A\save_state([]);[$ch,$c]=$otp('phone_login',$nextPhone());$r=get_transient(A\challenge_key($ch));$r['expires']=time()-1;set_transient(A\challenge_key($ch),$r,60);aa_no(fn()=>A\verify_code($ch,$c),'expired OTP rejected');
 [$ch,$c]=$otp('phone_login',$nextPhone());$bad=$c==='999999'?'999998':'999999';for($i=0;$i<5;$i++)aa_no(fn()=>A\verify_code($ch,$bad),'wrong attempt counted');aa_no(fn()=>A\verify_code($ch,$c),'five failed guesses exhaust challenge');
 // WeChat legacy mapping is migrated, never merged across apps or users.
 $app='auth-fixture-'.bin2hex(random_bytes(5));$wx=$fixture();update_user_meta($wx,SockSpecsCN\Commerce\identity_key($app),'fixture-openid');
 aa_ok(A\wechat_customer($app,'fixture-openid')===$wx&&A\owner(A\wx_provider($app),'fixture-openid')===$wx,'legacy WeChat resolves to original user');
 aa_session($wx);A\save_state([]);A\begin_binding('email');
 aa_ok(!A\recent($wx),'WeChat identity starts without recent verification');
 parse_str(wp_parse_url(SockSpecsCN\Commerce\login_url(A\binding_url(),'reauth'),PHP_URL_QUERY),$returnQuery);
 aa_ok($returnQuery['next']===A\binding_url(),'WeChat verification link preserves binding endpoint');
 A\wechat_customer($app,'fixture-openid',$wx,'reauth');
 aa_ok(A\recent($wx)&&A\binding_flow()['action']==='email'&&SockSpecsCN\Commerce\oauth_destination(['bind'=>$wx,'next'=>$returnQuery['next']])===A\binding_url(),'WeChat proof returns to binding and preserves add-email operation');
 ob_start();A\bindings();$html=ob_get_clean();aa_ok(str_contains($html,'id="sscn-email"')&&str_contains($html,'name="purpose" value="email_bind"'),'WeChat-only account exposes email form without expanding details');
 [$ch,$c]=$otp('email_bind',$we='wx-'.bin2hex(random_bytes(5)).'@example.invalid');A\verify_code($ch,$c);aa_ok(get_userdata($wx)->user_email===$we&&A\owner(A\wx_provider($app),'fixture-openid')===$wx,'WeChat-only account adds verified email without changing WeChat identity');
 aa_session($existing);A\mark_recent($existing);aa_no(fn()=>A\wechat_customer($app,'fixture-openid',$existing,'bind'),'WeChat collision denied');
 A\wechat_customer($app,'new-openid',$existing,'bind');aa_no(fn()=>A\wechat_customer($app,'another-openid',$existing,'reauth'),'reauth requires currently bound WeChat');
 A\wechat_customer($app,'new-openid',$existing,'reauth');aa_ok(A\recent($existing),'same WeChat can reauthenticate');
 aa_no(fn()=>A\wechat_customer($app,'admin',$staff,'bind'),'staff cannot bind through customer flow');
 // Render guest and account controls without executing external delivery.
 aa_session(0);A\save_state([]);ob_start();do_action('woocommerce_before_customer_login_form');do_action('woocommerce_after_customer_login_form');$html=ob_get_clean();
 aa_ok(str_contains($html,'手机号登录')&&str_contains($html,'auth_csrf')&&str_contains($html,'邮箱登录 / 注册'),'guest forms render phone, email and CSRF');
 aa_session($existing);A\mark_recent($existing);A\save_state([]);ob_start();A\bindings();$html=ob_get_clean();aa_ok(str_contains($html,'登录与绑定')&&!str_contains($html,A\phone($join)),'binding UI masks phone');
 aa_session(0);A\save_state([]);[$ch,$c]=$otp('phone_login',$loginPhone=$nextPhone());A\verify_code($ch,$c);$loginId=A\create_phone_user();$users[]=$loginId;A\login_user($loginId);aa_ok(get_current_user_id()===$loginId,'SMS user authenticates without pending email block');
 echo 'Mock delivery only; real SMS delivery remains for operator testing.'."\n";
}finally{
 wp_set_current_user($staff);foreach($orders as $oid){$o=wc_get_order($oid);if($o)$o->delete(true);}foreach($suppliers as $sid)wp_delete_post($sid,true);
 require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id)wp_delete_user($id);
 foreach($prefixes as $p)foreach($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like($p).'%')) as $name)delete_option($name);
 foreach($saved as $name=>$value)update_option($name,maybe_unserialize($value),false);
 $_COOKIE=$cookies;if($remote===null)unset($_SERVER['REMOTE_ADDR']);else $_SERVER['REMOTE_ADDR']=$remote;
 remove_filter('pre_http_request',$guard,999);remove_filter('pre_wp_mail','__return_true',999);remove_filter('sscn_auth_test_delivery',$mock,10);
 unset($GLOBALS['sscn_new_pending_registration'],$GLOBALS['sscn_registration_completed']);
}
ob_end_flush();
