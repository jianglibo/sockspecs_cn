<?php
/** Render environment routing with public fixtures; never contact WeChat. */
namespace SockSpecsCN\Auth {
 function login_view_url($view) { return 'https://sockspecs.cn/?page_id=8&auth_view='.$view; }
 function catalog_url() { return 'https://sockspecs.cn/?page_id=12'; }
}
namespace {
 define('ABSPATH', __DIR__); define('DB_NAME', 'sockspecs_cn');
 $file=tempnam(sys_get_temp_dir(),'sscn-guide-'); define('SSCN_COMMERCE_CONFIG',$file);
 function add_action(...$a) {} function add_filter(...$a) {}
 function get_option($key,$default=false) { return $key==='sscn_wechat_login_enabled' ? 'yes' : $default; }
 function wp_is_mobile() { return $GLOBALS['mobile']; }
 function is_user_logged_in() { return $GLOBALS['signed_in']??false; }
 function is_checkout() { return false; }
 function esc_attr($v) { return htmlspecialchars($v,ENT_QUOTES); }
 function esc_html($v) { return esc_attr($v); }
 function esc_url($v) { return esc_attr($v); }
 function wp_parse_url($v,$c) { return parse_url($v,$c); }
 function home_url($p='') { return 'https://sockspecs.cn'.$p; }
 function untrailingslashit($v) { return rtrim($v,'/'); }
 function plugins_url($p,$f='') { return '/assets/'.basename($p); }
 function wp_enqueue_script(...$a) {}
 function wp_validate_redirect($v,$fallback) { return $v?:$fallback; }
 function wc_get_page_permalink($p) { return home_url('/?page_id=8'); }
 function wp_create_nonce($v) { return 'fixture'; }
 function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
 require dirname(__DIR__).'/sscn-commerce/includes/config.php';
 require dirname(__DIR__).'/sscn-commerce/includes/official-follow.php';
 require dirname(__DIR__).'/sscn-commerce/includes/login.php';
 function guide_ok($v,$m) { if(!$v) throw new \RuntimeException($m); echo "PASS $m\n"; }
 function render_guide() { ob_start(); \SockSpecsCN\Commerce\login_button(); return ob_get_clean(); }
 try {
  $app=['enabled'=>true,'app_id'=>'public-fixture','secret'=>'not-a-real-secret'];
  file_put_contents($file,json_encode(['site_url'=>home_url(),'live_enabled'=>true,'login'=>['website'=>$app,'official'=>$app]]));
  $GLOBALS['mobile']=false; $_SERVER['HTTP_USER_AGENT']='Desktop'; $html=render_guide();
  guide_ok(str_contains($html,'微信扫码登录')&&!str_contains($html,'data-wechat-copy'),'desktop retains QR login');
  $GLOBALS['mobile']=true; $_SERVER['HTTP_USER_AGENT']='Android Mobile'; $html=render_guide();
  guide_ok(str_contains($html,'在微信中使用索克派')&&substr_count($html,'data-wechat-copy')===2,'ordinary mobile gets two copy controls');
  guide_ok(str_contains($html,'源界星图科技')&&str_contains($html,'coderealm-atlas'),'public service account identifiers present');
  guide_ok(str_contains($html,'data-auth-show="phone"')&&str_contains($html,'<summary>用另一台手机扫码</summary>'),'phone fallback and collapsed secondary QR retained');
  if(!empty($argv[1])) file_put_contents($argv[1],$html);
  $_SERVER['HTTP_USER_AGENT']='Android Mobile MicroMessenger'; $html=render_guide();
  guide_ok(str_contains($html,'<span>微信登录</span>')&&!str_contains($html,'data-wechat-copy'),'WeChat browser keeps direct authorization');
  $GLOBALS['mobile']=false; $html=render_guide();
  guide_ok(!str_contains($html,'data-wechat-copy'),'WeChat detection takes priority over device type');
  $GLOBALS['signed_in']=true; guide_ok(render_guide()==='','signed-in user sees no login guide');
 } finally { unlink($file); }
}
