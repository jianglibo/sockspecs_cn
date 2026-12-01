<?php
/** Explicit, idempotent reference-data import; no customer or order mutations. */
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||DB_NAME!=='sockspecs_cn'||!current_user_can('manage_options')||(wp_get_environment_type()!=='local'&&home_url()!=='https://sockspecs.cn'))throw new RuntimeException('Domestic staff CLI only');
$path=$args[0]??'';$sha=$args[1]??'';
if(!is_file($path)||filesize($path)>30000000||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!hash_equals($sha,hash_file('sha256',$path)))throw new RuntimeException('Verified import file required');
$doc=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
if(empty($doc['version'])||!is_array($doc['foods'])||count($doc['foods'])>50000)throw new RuntimeException('Invalid import');
$labels=array_column(json_decode(file_get_contents(WP_PLUGIN_DIR.'/sscn-commerce/data/food-catalog-zh.json'),true,32,JSON_THROW_ON_ERROR)['foods'],null,'id');
$seen=[];$public=0;$rows=[];
foreach($doc['foods'] as $f){
    $id=$f['id']??'';$label=$f['label']??null;
    if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,11}$/D',$id)||isset($seen[$id])||!is_string($f['description'])||!in_array($f['dataset'],['Foundation Foods','SR Legacy','FNDDS'],true))throw new RuntimeException('Invalid food record');
    $seen[$id]=true;
    foreach(['kcal'=>2000,'protein'=>100] as $key=>$max)if($f[$key]!==null&&(!is_numeric($f[$key])||!is_finite((float)$f[$key])||$f[$key]<0||$f[$key]>$max))throw new RuntimeException('Invalid nutrient');
    if($label!==null&&(!isset($labels[$id])||$label!==$labels[$id]||$label['description']!==$f['description']||$f['kcal']===null||$f['protein']===null))throw new RuntimeException('Unreviewed publication');
    if($label)$public++;
    $rows[]=['fdc_id'=>$id,'source_type'=>$f['dataset'],'source_release'=>$f['release'],'original_name'=>$f['description'],'name_zh'=>$label['name']??'','aliases'=>$label['aliases']??'','food_state'=>$label['state']??'','category'=>$label['category']??'','kcal'=>$f['kcal'],'protein'=>$f['protein'],'unit'=>$label['unit']??'g','unit_grams'=>$label['unitGrams']??1,'published'=>$label?1:0,'sort_order'=>$label['sort']??9999,'provenance'=>wp_json_encode($f,JSON_UNESCAPED_UNICODE)];
}
if($public!==count($labels))throw new RuntimeException('Missing reviewed foods');
F\catalog_install();global $wpdb;$table=F\catalog_table();
\SockSpecsCN\Supply\with_lock('food-catalog-import',static function()use($wpdb,$table,$rows,$doc){
    $wpdb->query('START TRANSACTION');
    try{
        if($wpdb->query("UPDATE $table SET published=0")===false)throw new RuntimeException('Update failed');
        foreach($rows as $row)if($wpdb->replace($table,$row)===false)throw new RuntimeException('Import failed: '.$wpdb->last_error);
        if($wpdb->query('COMMIT')===false)throw new RuntimeException('Commit failed');
    }catch(Throwable $e){$wpdb->query('ROLLBACK');throw $e;}
    update_option('sscn_food_catalog_version',$doc['version'],false);
});
WP_CLI::success(count($rows).' USDA records imported; '.$public.' reviewed foods searchable.');
