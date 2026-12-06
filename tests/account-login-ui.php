<?php
/** Local-only presentation and no-JavaScript navigation regression. */
use SockSpecsCN\Auth as A;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || wp_get_environment_type() !== 'local') throw new RuntimeException('Local domestic only');
function login_ui_ok($value, $message) { if (!$value) throw new RuntimeException($message); echo "PASS $message\n"; }
function login_ui_render() { ob_start(); wc_get_template('myaccount/form-login.php'); return ob_get_clean(); }
$cookies = $_COOKIE; $staff = get_current_user_id(); $get = $_GET; $post = $_POST; $register = get_option('woocommerce_enable_myaccount_registration');
ob_start();
try {
 wp_set_current_user(0); $_COOKIE['sscn_auth_browser'] = bin2hex(random_bytes(32)); $_POST = []; update_option('woocommerce_enable_myaccount_registration', 'yes');
 foreach (['phone','wechat','email','password','register'] as $view) {
  $_GET = ['auth_view'=>$view]; $html = login_ui_render();
  $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); $xp = new DOMXPath($dom);
  $methods = $xp->query('//nav[@aria-label="登录方式"]/a');
  login_ui_ok($methods->length === 4, 'four peer login methods');
  if ($view !== 'register') {
   $active = $xp->query('//nav[@aria-label="登录方式"]/a[@aria-current="true"]');
   login_ui_ok($active->length === 1 && $active->item(0)->getAttribute('data-auth-show') === $view, 'selected method matches its form including password');
  }
  $panels = $xp->query('//*[@data-auth-panel and not(@hidden)]');
  login_ui_ok($panels->length === 1 && $panels->item(0)->getAttribute('data-auth-panel') === $view, "direct $view URL shows only selected form without JS");
  login_ui_ok(!str_contains($html, '重新发送注册邮件'), "$view does not show unrelated resend registration panel");
  login_ui_ok(str_contains($html, 'woocommerce-login-nonce') && str_contains($html, 'woocommerce-register-nonce') && str_contains($html, 'auth_csrf'), 'native and OTP form protections retained');
 }
 $_GET = []; $_POST = ['login'=>'登录']; login_ui_ok(A\login_view()==='password', 'failed password submission stays in password view');
 $_POST = ['register'=>'注册']; login_ui_ok(A\login_view()==='register', 'failed registration stays in registration view');
 $_POST = []; $_GET = ['registration'=>'pending']; $html = login_ui_render();
 login_ui_ok(str_contains($html,'重新发送注册邮件') && str_contains($html,'Spam／Junk') && !str_contains($html,'data-auth-panel='), 'pending email has resend and junk help without other login forms');
 $_GET = ['auth_view'=>'invalid']; login_ui_ok(A\login_view()==='phone', 'unknown view falls back safely');
 update_option('woocommerce_enable_myaccount_registration','no'); $_GET=['auth_view'=>'register']; $html=login_ui_render();
 login_ui_ok(!str_contains($html,'data-auth-panel="register"') && str_contains($html,'data-auth-view="email"'), 'disabled registration is respected');
} finally { $_COOKIE=$cookies; $_GET=$get; $_POST=$post; update_option('woocommerce_enable_myaccount_registration',$register); wp_set_current_user($staff); }
ob_end_flush();
