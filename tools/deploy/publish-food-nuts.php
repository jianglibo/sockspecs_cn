<?php
/** Publish reviewed USDA nut/seed labels without importing or changing nutrient values. */
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||DB_NAME!=='sockspecs_cn'||!current_user_can('manage_options')||(wp_get_environment_type()!=='local'&&home_url()!=='https://sockspecs.cn'))throw new RuntimeException('Domestic staff CLI only');
$doc=json_decode(file_get_contents(WP_PLUGIN_DIR.'/sscn-commerce/data/food-catalog-zh.json'),true,32,JSON_THROW_ON_ERROR);
$labels=array_column($doc['foods'],null,'id');$ids=['170572','170567','170563','172430'];
global $wpdb;$table=F\catalog_table();$changes=[];
foreach($ids as $id){
    $label=$labels[$id]??null;$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE fdc_id=%s",$id),ARRAY_A);
    if(!$label||!$row||$row['source_type']!=='SR Legacy'||$row['original_name']!==$label['description']||$row['kcal']===null||$row['protein']===null)throw new RuntimeException('Expected verified USDA record missing: '.$id);
    $provenance=json_decode($row['provenance'],true,32,JSON_THROW_ON_ERROR);$provenance['label']=$label;
    $changes[$id]=['name_zh'=>$label['name'],'aliases'=>$label['aliases'],'food_state'=>$label['state'],'category'=>$label['category'],'unit'=>$label['unit'],'unit_grams'=>$label['unitGrams'],'published'=>1,'sort_order'=>$label['sort'],'provenance'=>wp_json_encode($provenance,JSON_UNESCAPED_UNICODE)];
}
if(($args[0]??'')!=='apply'){WP_CLI::success('Verified nut/seed records. Pass apply to publish.');return;}
\SockSpecsCN\Supply\with_lock('food-catalog-import',static function()use($wpdb,$table,$changes){
    $wpdb->query('START TRANSACTION');
    try{foreach($changes as $id=>$row)if($wpdb->update($table,$row,['fdc_id'=>$id])===false)throw new RuntimeException('Label update failed');if($wpdb->query('COMMIT')===false)throw new RuntimeException('Commit failed');}
    catch(Throwable $e){$wpdb->query('ROLLBACK');throw $e;}
});
update_option('sscn_food_catalog_version',$doc['version'],false);
WP_CLI::success('Published cashew, almond and sunflower seed, updated peanut aliases; nutrients and diaries unchanged.');
