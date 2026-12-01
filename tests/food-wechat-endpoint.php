<?php
namespace {
 define('ABSPATH',__DIR__);$GLOBALS['routes']=[];$GLOBALS['cache']=[];$GLOBALS['logged']=false;$GLOBALS['nonce_ok']=false;$GLOBALS['provider_calls']=0;
 function add_action($hook,$f){if($hook==='rest_api_init')$f();}
 function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$path]=$args;}
 function wp_parse_url($u){return parse_url($u);}
 function home_url($p){return 'https://sockspecs.cn'.$p;}
 function get_transient($key){return $GLOBALS['cache'][$key]??false;}
 function set_transient($key,$value,$ttl){$GLOBALS['cache'][$key]=$value;}
 function is_user_logged_in(){return $GLOBALS['logged'];}
 function wp_verify_nonce($v,$action){return $GLOBALS['nonce_ok']&&$v==='valid'&&$action==='wp_rest';}
 class WP_REST_Request {public function __construct(private array $p){}public function get_param($k){return $this->p[$k]??null;}}
 class WP_REST_Response {public array $headers=[];public function __construct(public array $data){}public function header($k,$v){$this->headers[$k]=$v;}}
 class WP_Error {public function __construct(public string $code,public string $message,public array $data){}}
}
namespace SockSpecsCN\Commerce {function domestic_site(){return true;}}
namespace SockSpecsCN\Supply {function with_lock($key,$f){return $f();}}
namespace SockSpecsCN\Official {
 function ready(){return true;}
 function config(){return ['app_id'=>'wx-test','secret'=>'SECRET-NOT-FOR-BROWSER'];}
 function api($path){if($path!=='ticket/getticket?type=jsapi')throw new \RuntimeException('Unexpected endpoint');$GLOBALS['provider_calls']++;return ['ticket'=>'PRIVATE-TICKET','expires_in'=>7200];}
}
namespace {
 require dirname(__DIR__).'/sscn-commerce/includes/food-wechat.php';
 function wc_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
 $route=$GLOBALS['routes']['/food-wechat-config'];$permission=$route['permission_callback'];
 wc_ok(!$permission(),'anonymous signer denied');$GLOBALS['logged']=true;wc_ok(!$permission(),'missing nonce denied');$_SERVER['HTTP_X_WP_NONCE']='invalid';wc_ok(!$permission(),'invalid nonce denied');$GLOBALS['nonce_ok']=true;$_SERVER['HTTP_X_WP_NONCE']='valid';wc_ok($permission(),'authenticated nonce accepted');
 $callback=$route['callback'];$bad=$callback(new WP_REST_Request(['url'=>'https://evil.test/cal']));wc_ok($bad instanceof WP_Error&&$bad->data['status']===400&&$GLOBALS['provider_calls']===0,'invalid URL rejected before provider access');
 $r=$callback(new WP_REST_Request(['url'=>'https://sockspecs.cn/cal?b=2&a=1']));wc_ok($r instanceof WP_REST_Response&&$r->headers['Cache-Control']==='private, no-store','private uncached signed response');
 wc_ok(array_keys($r->data)===['appId','timestamp','nonceStr','signature']&&!str_contains(json_encode($r->data),'PRIVATE-TICKET')&&!str_contains(json_encode($r->data),'SECRET'),'no ticket or secret in response');
 $again=$callback(new WP_REST_Request(['url'=>'https://sockspecs.cn/cal']));wc_ok($GLOBALS['provider_calls']===1&&$r->data['nonceStr']!==$again->data['nonceStr'],'ticket cached, each signature has fresh nonce');
}
