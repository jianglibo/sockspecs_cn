<?php
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function food_assert($condition,$message){if(!$condition)throw new RuntimeException($message);echo "PASS $message\n";}
global $wpdb;$table=F\catalog_table();$staff=get_current_user_id();wp_set_current_user(0);
$server=rest_get_server();$call=static function($q)use($server){$r=new WP_REST_Request('GET','/sscn/v1/food-catalog');$r->set_query_params(['q'=>$q]);return $server->dispatch($r);};
try{
 food_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===13649,'full reference import');
 food_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE published=1")===57,'only reviewed Chinese foods published');
 food_assert(count($call('')->get_data()['foods'])===6,'bounded default results');
 $result=$call('西红柿');food_assert($result->get_status()===200&&$result->get_data()['foods'][0]['id']==='170457','anonymous alias search');
 food_assert($call('桔子')->get_data()['foods'][0]['id']==='169105','alternate Chinese spelling');
 food_assert(count($call('牛肉')->get_data()['foods'])>=2,'Chinese beef search');
 food_assert($call('tomatoes')->get_data()['foods'][0]['id']==='170457','original English name searchable');
 food_assert(count($call('%')->get_data()['foods'])<6&&$call("' OR 1=1 --")->get_data()['foods']===[],'wildcards and SQL metacharacters are literal');
 food_assert($call(['bad'])->get_status()===400&&$call(str_repeat('食',61))->get_status()===400,'invalid queries rejected');
 food_assert($call('Milk, human')->get_data()['foods']===[]&&F\catalog_food('2705383')===null,'unreviewed and unknown-nutrient foods hidden');
 food_assert(count($call('raw')->get_data()['foods'])===20&&$call('raw')->get_data()['more'],'search capped with refinement hint');
 food_assert(!isset($call('西红柿')->get_data()['foods'][0]['provenance']),'internal source data not dumped');
 $e=['id'=>'d_'.str_repeat('a',32),'time'=>'12:00','name'=>'tampered','kcal'=>1,'protein'=>0,'source'=>'reference','foodId'=>'170457','grams'=>200];
 $stored=F\diary_entry($e);food_assert($stored['name']==='番茄'&&$stored['kcal']===36.0&&$stored['protein']===1.76,'new catalogue reference recomputed');
 food_assert($stored['reference']['source']==='USDA · SR Legacy','source saved with intake');
 try{F\diary_entry(array_replace($e,['foodId'=>'171413','grams'=>2000]));throw new RuntimeException('Excess totals accepted');}catch(InvalidArgumentException $expected){food_assert(true,'computed totals respect entry limits');}
 $wpdb->query('START TRANSACTION');
 try{
  $wpdb->update($table,['kcal'=>99],['fdc_id'=>170457]);
  food_assert(F\diary_entry($e)['kcal']===198.0&&$stored['kcal']===36.0,'catalogue updates do not change saved snapshot');
  $wpdb->update($table,['published'=>0],['fdc_id'=>170457]);
  try{F\diary_entry($e);throw new RuntimeException('Hidden accepted');}catch(InvalidArgumentException $expected){food_assert(true,'unpublished reference cannot be added');}
 }finally{$wpdb->query('ROLLBACK');}
 $neg=json_decode($wpdb->get_var("SELECT provenance FROM $table WHERE fdc_id=2727566"),true);
 food_assert($neg['carbohydrate']===null&&$neg['rawNutrients']['1005']<0,'negative source by-difference value retained but not treated as intake');
 echo "Food catalogue checks complete.\n";
}finally{wp_set_current_user($staff);}
