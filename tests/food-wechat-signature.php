<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
function wp_parse_url($u){return parse_url($u);}
function home_url($p){return 'https://sockspecs.cn'.$p;}
require dirname(__DIR__).'/sscn-commerce/includes/food-wechat.php';
use SockSpecsCN\FoodTool as F;
function vw_ok($yes,$message){if(!$yes)throw new RuntimeException($message);echo "PASS $message\n";}
$url='https://sockspecs.cn/cal?b=2&a=1%20x';vw_ok(F\voice_page_url($url)===$url,'signature preserves the exact page query');
foreach(['https://sockspecs.cn/cal/','https://sockspecs.cn/cal']as$u)vw_ok(F\voice_page_url($u)===$u,'canonical food paths accepted');
foreach(['https://evil.test/cal','https://sockspecs.cn.evil.test/cal','https://sockspecs.cn@evil.test/cal','https://name@sockspecs.cn/cal','https://sockspecs.cn:444/cal','http://sockspecs.cn/cal','https://sockspecs.cn/wp-admin/','https://sockspecs.cn/cal#intake-form',"https://sockspecs.cn/cal\n",'https://sockspecs.cn/ca%6c','https://sockspecs.cn/cal/../cal',[],str_repeat('a',2049)]as$u){$rejected=false;try{F\voice_page_url($u);}catch(InvalidArgumentException $e){$rejected=true;}vw_ok($rejected,'foreign/malformed/non-food URL rejected');}
$expected=sha1('jsapi_ticket=ticket-test&noncestr=nonce-test&timestamp=1700000000&url='.$url);
vw_ok(hash_equals($expected,F\voice_signature('ticket-test','nonce-test',1700000000,$url)),'SHA1 signature canonical lowercase key order');
