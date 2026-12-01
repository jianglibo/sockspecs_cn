<?php
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function override_ok($v,$message){if(!$v)throw new RuntimeException($message);echo 'PASS '.$message."\n";}
$entry=['id'=>'d_'.str_repeat('f',32),'time'=>'12:00','name'=>'超大苹果','amount'=>'1个','kcal'=>180,'protein'=>1,'source'=>'reference','foodId'=>'171688','grams'=>182,'portion'=>['quantity'=>1,'unit'=>'个']];
$auto=F\diary_entry($entry);override_ok($auto['kcal']!==180.0&&$auto['name']==='苹果','automatic entries still use trusted food reference');
$entry['nutritionMode']='manual';$manual=F\diary_entry($entry);override_ok($manual['kcal']===180.0&&$manual['protein']===1.0&&$manual['name']==='超大苹果','manual totals and name survive server validation');
override_ok($manual['grams']==182&&$manual['portion']['quantity']==1&&isset($manual['reference']['state']),'quantity and reference preserved for restore');
$again=F\diary_entry($manual);override_ok($again['kcal']===180.0&&$again['nutritionMode']==='manual','repeat save retains override');
$unknown=F\diary_entry(array_replace($entry,['protein'=>null]));override_ok($unknown['protein']===null,'manually cleared protein is unknown, not zero');
$restored=F\diary_entry(array_replace($manual,['nutritionMode'=>'auto']));override_ok($restored['kcal']===$auto['kcal']&&!isset($restored['nutritionMode']),'restore recomputes and clears manual flag');
foreach([['kcal'=>-1],['kcal'=>1,'protein'=>100],['nutritionMode'=>'bogus']] as $bad){try{F\diary_entry(array_replace($entry,$bad));throw new RuntimeException('Invalid data accepted');}catch(InvalidArgumentException $err){echo "PASS invalid manual input rejected\n";}}
$ai=F\diary_entry(array_replace($entry,['source'=>'ai','aiNote'=>'估算']));override_ok($ai['kcal']===180.0&&$ai['source']==='ai'&&$ai['nutritionMode']==='manual','AI estimate override retained');
$doc=['revision'=>0,'settings'=>null,'days'=>[]];$day=gmdate('Y-m-d');$doc=F\change_diary($doc,['action'=>'entry_save','date'=>$day,'offset'=>0,'entry'=>$entry]);override_ok($doc['days'][$day]['entries'][0]['kcal']===180.0,'diary mutation retains manual values');
echo "All nutrition override checks passed; no network or user mutations.\n";
