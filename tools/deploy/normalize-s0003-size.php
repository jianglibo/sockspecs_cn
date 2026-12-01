<?php
/** Normalize the operator-approved lilac L size, retaining its variant and measurements. */
use ParameterCommerce\Repository as R;
use ParameterCommerce\Validator as V;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') || !in_array(home_url(), ['https://sockspecs.cn','http://127.0.0.1:8089'], true)) throw new RuntimeException('Domestic administrator only.');
$mode=$args[0]??'plan';
if (!in_array($mode,['plan','apply','verify'],true)) throw new RuntimeException('plan/apply/verify only');
$post=get_page_by_path('ss-s0003',OBJECT,'product');
$id=$post ? $post->ID : wc_get_product_id_by_sku('SS-001-364');
$p=wc_get_product($id);
if (!$p || !$p->is_type('variable')) throw new RuntimeException('364 product missing');
$old='L (EU 40-43)';$new='L (EU 39-44)';$target=null;$before=[];
foreach($p->get_children() as $vid){$v=wc_get_product($vid);$before[$vid]=[$v->get_sku(),$v->get_price(),$v->get_regular_price(),$v->get_sale_price(),$v->get_manage_stock(),$v->get_stock_quantity(),$v->get_stock_status(),$v->get_status(),$v->get_weight()];if($v->get_attribute('color')==='丁香紫'){if($target)throw new RuntimeException('Ambiguous lilac');$target=$v;}}
if(!$target || !in_array($target->get_attribute('size'),[$old,$new],true))throw new RuntimeException('Unexpected lilac size');
$attrs=$p->get_attributes();
if(!isset($attrs['size']) || $attrs['size']->is_taxonomy())throw new RuntimeException('Unexpected size attribute');
$plan=[];global $wpdb;
$ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}pc_claims WHERE wc_product_id=%d AND wc_variation_id=%d AND status='published'",$p->get_id(),$target->get_id()));
foreach($ids as $cid){$c=R::find($cid);$input=$c;$input['value']=$c['value_num']??$c['value_enum'];$input['size_scope']=str_replace('40-43','39-44',$c['size_scope']);$input['conditions_json']=str_replace('40-43','39-44',$c['conditions_json']);if($input['size_scope']===$c['size_scope']&&$input['conditions_json']===$c['conditions_json'])continue;$input['note']=trim($c['note']."\n店主确认将丁香紫的销售尺码统一为 L（EU 39–44）；仅调整尺码标注，测量数值不变。");V::publishable(V::claim($input),V::evidence($c['evidence']));$plan[]=[$c,$input];}
echo "Product {$p->get_id()}, lilac {$target->get_id()}; ".count($plan)." current claim labels to update.\n";
if($mode==='plan')return;
if($mode==='apply'){
 $key='sscn_s0003_size_normalization_20261025';
 if(!get_option($key))add_option($key,['variation'=>$target->get_data(),'size_options'=>$attrs['size']->get_options(),'claims'=>array_column($plan,0)],'',false);
 R::atomic_scopes($p->get_id(),[$target->get_id()],static function()use($plan,$p,$target,$attrs,$old,$new){
  foreach($plan as [$c,$input])R::edit($input,$c['evidence'],$c['id'],$c['revision'],true,$c['id'],$c['revision']);
  $va=$target->get_attributes();$va['size']=$new;$target->set_attributes($va);$target->save();
  $attrs['size']=clone $attrs['size'];
  $attrs['size']->set_options(array_values(array_unique(array_map(static fn($s)=>$s===$old?$new:$s,$attrs['size']->get_options()))));$p->set_attributes($attrs);
  $defaults=$p->get_default_attributes();if(($defaults['size']??'')===$old){$defaults['size']=$new;$p->set_default_attributes($defaults);}$p->save();
 });
 WC_Product_Variable::sync($p->get_id());wc_delete_product_transients($p->get_id());clean_post_cache($p->get_id());
}
$p=wc_get_product($p->get_id());$sizes=$p->get_attributes()['size']->get_options();sort($sizes);$expected=['L (EU 39-44)','M (EU 35-39)'];sort($expected);if($sizes!==$expected)throw new RuntimeException('Expected exactly M and L');
foreach($before as $vid=>$data){$v=wc_get_product($vid);$after=[$v->get_sku(),$v->get_price(),$v->get_regular_price(),$v->get_sale_price(),$v->get_manage_stock(),$v->get_stock_quantity(),$v->get_stock_status(),$v->get_status(),$v->get_weight()];if($after!==$data || $v->get_attribute('size')===$old)throw new RuntimeException('Variation verification failed');}
$remaining=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}pc_claims WHERE wc_variation_id=%d AND status='published' AND (size_scope LIKE %s OR conditions_json LIKE %s)",$target->get_id(),'%40-43%','%40-43%'));if($remaining)throw new RuntimeException('Old current scope remains');
echo "PASS exactly two sizes; original variants, prices, stock and measurements preserved.\n";
echo wp_strip_all_tags(ParameterCommerce\Size_Shape::weight_summary($p))."\n";
