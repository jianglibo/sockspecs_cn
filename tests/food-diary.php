<?php
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function diary_ok($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
$ids=[];$staff=get_current_user_id();add_filter('pre_wp_mail','__return_true',99);add_filter('pre_http_request',static function(){throw new RuntimeException('No external calls');},99);
try {
 foreach(['one','two'] as $name){$id=wp_insert_user(['user_login'=>'diary_'.$name.'_'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(30),'role'=>'customer','user_email'=>'diary-'.$name.'-'.bin2hex(random_bytes(4)).'@example.invalid']);if(is_wp_error($id))throw new RuntimeException('Fixture failed');$ids[]=$id;}
 $server=rest_get_server();$today=gmdate('Y-m-d');$yesterday=gmdate('Y-m-d',time()-86400);
 $call=static function($method,$body=null,$date=null,$route='/food-diary')use($server,$today){$r=new WP_REST_Request($method,'/sscn/v1'.$route);if($method==='GET')$r->set_query_params(['date'=>$date??$today,'offset'=>'0']);else{$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($body));}return $server->dispatch($r);};
 wp_set_current_user(0);diary_ok($call('GET')->get_status()===401,'anonymous read denied');diary_ok($call('POST',[])->get_status()===401,'anonymous writes denied');
 wp_set_current_user($ids[0]);$doc=$call('GET')->get_data();diary_ok($doc['settings']===null&&$doc['day']['entries']===[],'empty diary');
 $mutate=static function($in,$expected=200)use($call,&$doc,$today){$r=$call('POST',array_merge(['date'=>$today,'offset'=>0,'revision'=>$doc['revision']],$in));diary_ok($r->get_status()===$expected,'mutation '.($in['action']??'').' status '.$expected);if($expected===200)$doc=$r->get_data();return $r;};
 $profile=['weight'=>65,'height'=>170,'age'=>30,'factor'=>1.6,'proteinMode'=>'direct','bodyState'=>'fat','exerciseHabit'=>'active','activity'=>'1.2','trainingActivity'=>'1.6'];
 $checked=F\diary_settings(['rest'=>1800,'training'=>2100,'protein'=>104,'profile'=>$profile]);diary_ok($checked['profile']['exerciseHabit']==='active'&&$checked['profile']['trainingActivity']==='1.6','exercise habit and both activity choices persist');
 $s=['rest'=>1800,'training'=>2100,'protein'=>104];$mutate(['action'=>'settings','settings'=>$s]);
 $e=['id'=>'d_'.str_repeat('a',32),'time'=>'14:30','name'=>'奶茶','amount'=>'500 ml，半糖','kcal'=>400,'protein'=>null];
 $mutate(['action'=>'entry_save','entry'=>$e]);diary_ok($doc['day']['entries'][0]['protein']===null,'unknown protein retained');
 $mutate(['action'=>'type','type'=>'training']);diary_ok($doc['day']['type']==='training'&&$doc['day']['targets']['training']==2100,'day type persisted');
 $mutate(['action'=>'entry_save','entry'=>array_replace($e,['kcal'=>350])]);diary_ok(count($doc['day']['entries'])===1&&$doc['day']['entries'][0]['kcal']==350,'same id updates without duplicate');
 $mutate(['action'=>'entry_save','date'=>$yesterday,'entry'=>array_replace($e,['id'=>'d_'.str_repeat('b',32)])]);
 $mutate(['action'=>'settings','settings'=>array_replace($s,['rest'=>1900,'training'=>2300])]);$past=$call('GET',null,$yesterday)->get_data();diary_ok($past['day']['targets']['rest']==1800,'historical targets do not change');diary_ok($doc['day']['type']==='training','target edit retains current day type');
 $ref=array_replace($e,['id'=>'d_'.str_repeat('c',32),'source'=>'reference','foodId'=>'171287','grams'=>50,'kcal'=>1,'protein'=>0]);$mutate(['action'=>'entry_save','entry'=>$ref]);$row=$doc['day']['entries'][1];diary_ok($row['name']==='鸡蛋'&&$row['kcal']>1&&$row['protein']>0,'reference totals recomputed server-side');
 $milk=F\diary_entry(array_replace($ref,['foodId'=>'172217','grams'=>1,'portion'=>['quantity'=>250,'unit'=>'ml','gramsPerUnit'=>999]]));
 diary_ok($milk['grams']===257.5&&str_contains($milk['amount'],'250 ml')&&$milk['kcal']===round(F\catalog_food('172217')['kcal']*2.575,2),'milk quantity converted with trusted server density, not client grams');
 $egg=F\diary_entry(array_replace($ref,['portion'=>['quantity'=>2,'unit'=>'个']]));diary_ok($egg['grams']==100&&str_contains($egg['amount'],'2 个'),'egg unit amount retained');
 try{F\diary_entry(array_replace($ref,['portion'=>['quantity'=>2,'unit'=>'ml']]));throw new RuntimeException('bad unit accepted');}catch(InvalidArgumentException $portionError){}
 diary_ok(($doc['foodFrequency']->{'171287'}??0)===1&&($doc['frequentFoods'][0]['id']??'')==='171287','own reference food frequency and current catalogue returned');
 $mutate(['action'=>'entry_save','entry'=>array_replace($e,['kcal'=>20,'protein'=>50])],400);
 $mutate(['action'=>'entry_save','entry'=>array_replace($e,['name'=>'<script>alert(1)</script>'])],400);
 $mutate(['action'=>'entry_save','entry'=>array_replace($e,['time'=>'25:00'])],400);
 $mutate(['action'=>'type','type'=>'invalid'],400);$mutate(['action'=>'type','type'=>'rest','date'=>gmdate('Y-m-d',time()+86400)],400);
 $mutate(['action'=>'settings','settings'=>$s,'date'=>$yesterday],400);$mutate(['action'=>'clear','revision'=>0],409);
 $r=new WP_REST_Request('GET','/sscn/v1/food-diary');$r->set_query_params(['date'=>$today,'offset'=>'0','export'=>'1']);$export=$server->dispatch($r);diary_ok(count($export->get_data()['export']['days'])===2,'own full export');
 wp_set_current_user($ids[1]);diary_ok($call('GET')->get_data()['day']['entries']===[],'other user isolated');$other=$call('POST',['action'=>'entry_save','entry'=>$e,'date'=>$today,'offset'=>0,'revision'=>0,'user_id'=>$ids[0]]);diary_ok($other->get_status()===200&&count(F\diary($ids[0])['days'][$today]['entries'])===2,'client cannot select storage owner');
 diary_ok($call('POST',[],$today,'/food-diary-estimate')->get_status()===403,'AI calls require explicit REST nonce');
 wp_set_current_user($ids[0]);$mutate(['action'=>'entry_delete','id'=>$e['id']]);diary_ok(count($doc['day']['entries'])===1,'delete updates day');
 $exporters=apply_filters('wp_privacy_personal_data_exporters',[]);$data=$exporters['sscn-food-tool']['callback'](get_userdata($ids[0])->user_email);diary_ok(str_contains($data['data'][0]['data'][0]['value'],'diary'),'privacy export includes diary');
 $erasers=apply_filters('wp_privacy_personal_data_erasers',[]);$erasers['sscn-food-tool']['callback'](get_userdata($ids[0])->user_email);diary_ok(!get_user_meta($ids[0],F\DIARY_META,true),'privacy eraser includes diary');
 echo "All diary integration checks passed; no messages or AI calls sent.\n";
}finally{wp_set_current_user($staff);require_once ABSPATH.'wp-admin/includes/user.php';foreach($ids as $id)wp_delete_user($id);}
