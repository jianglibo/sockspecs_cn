<?php
define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/sscn-commerce/includes/official-crypto.php';
use SockSpecsCN\Official as O;
function oc_ok($x,$m){if(!$x)throw new RuntimeException($m);echo "PASS $m\n";}
function oc_no($f,$m){try{$f();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
$c=['token'=>'TEST-TOKEN','encoding_aes_key'=>rtrim(base64_encode(str_repeat('k',32)),'='),'app_id'=>'wx-fixture'];
$xml='<xml><ToUserName><![CDATA[gh_fixture]]></ToUserName><FromUserName>o_fixture</FromUserName><MsgType>event</MsgType><Event>subscribe</Event></xml>';
$enc=O\encrypt($xml,$c['encoding_aes_key'],$c['app_id']);$q=['timestamp'=>(string)time(),'nonce'=>'fixture'];$q['msg_signature']=O\signature($c['token'],$q['timestamp'],$q['nonce'],$enc);
oc_ok(O\verify_envelope($q,$enc,$c)===$xml,'encrypted callback verifies and decrypts');
oc_ok(O\parse_xml($xml)['ToUserName']==='gh_fixture','CDATA parsed');
$q['msg_signature']='wrong';oc_no(fn()=>O\verify_envelope($q,$enc,$c),'forged signature rejected');
oc_no(fn()=>O\decrypt($enc,$c['encoding_aes_key'],'otherapp'),'cross-app ciphertext rejected');
oc_no(fn()=>O\parse_xml('<!DOCTYPE xml [<!ENTITY ext SYSTEM "file:///etc/passwd">]><xml><a>&ext;</a></xml>'),'external entities rejected');
oc_no(fn()=>O\parse_xml('<xml><a>1</a><a>2</a></xml>'),'duplicate fields rejected');
oc_no(fn()=>O\parse_xml('<xml><a><b>1</b></a></xml>'),'unexpected nested fields rejected');
oc_no(fn()=>O\parse_xml(str_repeat('x',65537)),'oversized payload rejected');
$q=['timestamp'=>(string)time(),'nonce'=>'fixture','echostr'=>'echo123'];$q['signature']=O\signature($c['token'],$q['timestamp'],$q['nonce'],'');
oc_ok(O\verify_echo($q,$c)==='echo123','official-account plain URL verification');
$q['timestamp']=(string)(time()-700);$q['signature']=O\signature($c['token'],$q['timestamp'],$q['nonce'],'');oc_no(fn()=>O\verify_echo($q,$c),'expired verification rejected');
