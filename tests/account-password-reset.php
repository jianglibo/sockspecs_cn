<?php
/** Local-only native reset email integration; no messages leave this process. */
use SockSpecsCN\Auth as A;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local only');
function pr_ok($value,$message){if(!$value)throw new RuntimeException($message);echo "PASS $message\n";}
function pr_no($fn,$message){try{$fn();}catch(RuntimeException $e){echo "PASS $message\n";return;}throw new RuntimeException($message);}
ob_start();$staff=get_current_user_id();$users=[];$mails=[];$savedPost=$_POST;$cookies=$_COOKIE;$fail=false;
$guard=static function(){throw new RuntimeException('No network');};add_filter('pre_http_request',$guard,999);
$mail=static function($pre,$args)use(&$mails,&$fail){$mails[]=$args;return !$fail;};add_filter('pre_wp_mail',$mail,999,2);
// Bypass the deliberately disabled local transport, retaining Woo's send wrapper.
$transport=static function()use(&$mails,&$fail){return static function($to,$subject,$message,$headers,$attachments)use(&$mails,&$fail){$mails[]=compact('to','subject','message','headers','attachments');return !$fail;};};
add_filter('woocommerce_mail_callback',$transport,999);
$make=static function($email='')use(&$users){$id=wp_insert_user(['user_login'=>'reset_fixture_'.bin2hex(random_bytes(6)),'user_pass'=>'Old-fixture-pass-2026!','user_email'=>$email,'role'=>'customer']);if(is_wp_error($id))throw new RuntimeException('Fixture insert');$users[]=$id;return $id;};
try{
 $_COOKIE['sscn_auth_browser']=bin2hex(random_bytes(32));$id=$make();wp_set_current_user($id);
 ob_start();A\password_settings_row(get_userdata($id));$html=ob_get_clean();pr_ok(str_contains($html,'先添加并验证邮箱')&&!str_contains($html,'value="password_reset"'),'email-free user prompted to add email');
 pr_no(fn()=>A\request_account_password_reset(),'no-email account cannot request reset');
 $html=wc_get_template_html('myaccount/form-edit-account.php',['user'=>get_userdata($id)]);
 pr_ok(!str_contains($html,'name="password_current"')&&!str_contains($html,'name="password_1"')&&str_contains($html,'readonly'),'profile has no password fields and email is server-rendered read-only');
 $_POST=['password_1'=>'Bypass-password','password_2'=>'Bypass-password'];$errors=new WP_Error();do_action('woocommerce_save_account_details_errors',$errors,(object)['ID'=>$id]);pr_ok($errors->get_error_code()==='sscn_password_reset','profile POST cannot change password directly');$_POST=[];
 $id=$make('reset-'.bin2hex(random_bytes(6)).'@example.invalid');wp_set_current_user($id);$user=get_userdata($id);$oldHash=$user->user_pass;
 $_POST=['target'=>'someone-else@example.invalid','user_login'=>'admin'];A\request_account_password_reset();$_POST=[];
 $email=WC()->mailer()->get_emails()['WC_Email_Customer_Reset_Password'];$key=$email->reset_key;
 pr_ok(count($mails)===1&&$email->get_recipient()===$user->user_email&&str_contains($mails[0]['message'],'key='),'native reset email targets current bound email only');
 pr_ok(get_userdata($id)->user_pass===$oldHash,'sending email does not change password');
 pr_ok(check_password_reset_key($key,$user->user_login) instanceof WP_User,'native email key validates');
 pr_no(fn()=>A\request_account_password_reset(),'repeat reset email request is throttled');
 reset_password(get_userdata($id),'New-fixture-pass-2026!');
 pr_ok(wp_check_password('New-fixture-pass-2026!',get_userdata($id)->user_pass,$id)&&is_wp_error(check_password_reset_key($key,$user->user_login)),'new password works and link is single use');
 $id=$make('fail-reset-'.bin2hex(random_bytes(6)).'@example.invalid');wp_set_current_user($id);$fail=true;
 pr_no(fn()=>A\request_account_password_reset(),'delivery failure is not reported as sent');
 echo "Mock mail only; no real messages sent.\n";
}finally{
 wp_set_current_user($staff);require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id)wp_delete_user($id);
 remove_filter('woocommerce_mail_callback',$transport,999);remove_filter('pre_http_request',$guard,999);remove_filter('pre_wp_mail',$mail,999);$_POST=$savedPost;$_COOKIE=$cookies;
}
ob_end_flush();
