<?php
/** Payment availability follows separately verified provider products. */
require dirname(__DIR__).'/commerce-libraries/vendor/autoload.php';
define('ABSPATH',__DIR__); define('DB_NAME','sockspecs_cn');
$file=tempnam(sys_get_temp_dir(),'sscn-config-test-');define('SSCN_COMMERCE_CONFIG',$file);
function add_action(...$args){} function add_filter(...$args){}
function wp_parse_url($url,$component){return parse_url($url,$component);}
function home_url(){return 'https://sockspecs.cn';}
function untrailingslashit($url){return rtrim($url,'/');}
function wp_is_mobile(){return $GLOBALS['mobile']??false;}
require dirname(__DIR__).'/sscn-commerce/includes/config.php';
function assert_gateway($expected){if(\SockSpecsCN\Commerce\gateway_ready('sscn_alipay')!==$expected){throw new RuntimeException('Unexpected gateway availability');}}
try {
 $c=['site_url'=>home_url(),'live_enabled'=>true,'alipay'=>['enabled'=>true,'app_id'=>'fixture','private_key'=>$file,'app_cert'=>$file,'public_cert'=>$file,'root_cert'=>$file,'modes'=>['page'=>true,'wap'=>false]]];
 file_put_contents($file,json_encode($c));assert_gateway(true);
 $GLOBALS['mobile']=true;assert_gateway(false);
 $c['alipay']['modes']['wap']=true;file_put_contents($file,json_encode($c));assert_gateway(true);
 $_SERVER['HTTP_USER_AGENT']='MicroMessenger';assert_gateway(false);
 unset($_SERVER['HTTP_USER_AGENT']);$GLOBALS['mobile']=false;unset($c['alipay']['modes']);file_put_contents($file,json_encode($c));assert_gateway(false);
 echo "PASS: desktop/mobile Alipay permissions fail closed; WeChat browser cannot offer Alipay.\n";
} finally {unlink($file);}
