<?php
use function SockSpecsCN\FoodTool\weight_log;
use function SockSpecsCN\FoodTool\change_weight_log;
if(wp_get_environment_type()!=='local')throw new RuntimeException('Local only');
function weight_assert($ok,$message){if(!$ok)throw new RuntimeException($message);}
$ids=[];
try{
    foreach(['a','b']as$suffix){$name='weight_test_'.$suffix.'_'.bin2hex(random_bytes(4));$id=wp_insert_user(['user_login'=>$name,'user_pass'=>wp_generate_password(40),'user_email'=>$name.'@example.invalid','role'=>'customer']);weight_assert(!is_wp_error($id),'fixture');$ids[]=$id;}
    $server=rest_get_server();
    $call=static function($input=null)use($server){$r=new WP_REST_Request($input===null?'GET':'POST','/sscn/v1/food-weight');if($input!==null){$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($input));}return $server->dispatch($r);};
    wp_set_current_user(0);weight_assert($call()->get_status()===401,'guest read denied');weight_assert($call(['action'=>'clear','revision'=>0])->get_status()===401,'guest mutation denied');
    wp_set_current_user($ids[0]);$doc=$call()->get_data()['log'];weight_assert($doc['entries']===[],'empty');
    $mutate=static function($payload)use(&$doc,$call){$r=$call(array_merge(['revision'=>$doc['revision'],'offset'=>0],$payload));weight_assert($r->get_status()===200,'mutation '.wp_json_encode($r->get_data()));$doc=$r->get_data()['log'];};
    $original=['version'=>2,'revision'=>3,'profile'=>['weight'=>65],'foods'=>[],'plans'=>[],'activeId'=>''];update_user_meta($ids[0],SockSpecsCN\FoodTool\STORE,$original);
    $mutate(['action'=>'save','date'=>'2024-02-29','kg'=>65.2]);
    $mutate(['action'=>'save','date'=>'2024-02-28','kg'=>65.8]);weight_assert($doc['entries'][0]['date']==='2024-02-28','ordered backfill');
    $mutate(['action'=>'save','date'=>'2024-02-29','kg'=>65.4]);weight_assert(count($doc['entries'])===2&&$doc['entries'][1]['kg']===65.4,'same day updates, not duplicates');
    weight_assert(get_user_meta($ids[0],SockSpecsCN\FoodTool\STORE,true)===$original,'recording never changes diet/profile');
    weight_assert($call(['action'=>'clear','revision'=>0])->get_status()===409,'stale changes rejected');
    foreach([['date'=>'2025-02-29'],['date'=>gmdate('Y-m-d',time()+172800)],['kg'=>0],['kg'=>301],['kg'=>'65'],['kg'=>65.123],['offset'=>999],['date'=>'2026-2-2']] as$bad){$r=$call(array_merge(['revision'=>$doc['revision'],'action'=>'save','date'=>'2024-02-29','kg'=>60,'offset'=>0],$bad));weight_assert($r->get_status()===400,'invalid date, unit or amount rejected');}
    foreach([-840,720] as$offset){$d=gmdate('Y-m-d',time()-$offset*60);$mutate(['action'=>'save','date'=>$d,'kg'=>66,'offset'=>$offset]);}
    $copy=$doc;
    wp_set_current_user($ids[1]);weight_assert($call()->get_data()['log']['entries']===[],'other account empty');
    weight_assert($call(['action'=>'save','revision'=>0,'date'=>'2024-02-29','kg'=>90,'offset'=>0,'user_id'=>$ids[0]])->get_status()===200,'owner ignores supplied id');
    weight_assert(weight_log($ids[0])===$copy,'other account untouched');
    wp_set_current_user($ids[0]);$mutate(['action'=>'delete','date'=>'2024-02-29']);weight_assert(!in_array('2024-02-29',array_column($doc['entries'],'date'),true),'delete one');
    $export=apply_filters('wp_privacy_personal_data_exporters',[])['sscn-food-tool']['callback'];$email=get_userdata($ids[0])->user_email;
    weight_assert(str_contains(wp_json_encode($export($email)),'weightLog'),'privacy export includes weights');
    $mutate(['action'=>'clear']);weight_assert(weight_log()['entries']===[],'clear own weights');weight_assert(weight_log($ids[1])['entries']!==[],'clear is isolated');
    $mutate(['action'=>'save','date'=>'2024-02-29','kg'=>65]);
    $erase=apply_filters('wp_privacy_personal_data_erasers',[])['sscn-food-tool']['callback'];weight_assert($erase($email)['items_removed'],'privacy erase');weight_assert(!get_user_meta($ids[0],SockSpecsCN\FoodTool\WEIGHT_META,true),'weight data removed');
    echo "Weight API: authentication, ownership, daily upsert, valid dates/timezones, concurrency, delete/clear, independent goals and privacy passed.\n";
}finally{wp_set_current_user(0);require_once ABSPATH.'wp-admin/includes/user.php';foreach($ids as$id)wp_delete_user($id);}
