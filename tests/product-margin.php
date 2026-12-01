<?php
use SockSpecsCN\Margin as M;
use SockSpecsCN\Supply as S;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local domestic only');
function margin_ok($value,$message) { if (!$value) throw new RuntimeException($message); echo "PASS $message\n"; }
$pageFixture=0;if(!get_page_by_path('pricing'))$pageFixture=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_name'=>'pricing','post_title'=>'MARGIN HELP FIXTURE']);
$ids=[];$suppliers=[];$oldTax=get_option('woocommerce_calc_taxes');
add_filter('pre_http_request', '__return_true',99);add_filter('pre_wp_mail','__return_true',99);
try {
 update_option('woocommerce_calc_taxes','no');
 foreach(['A','B'] as $name) $suppliers[]=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'MARGIN FIXTURE '.$name]);
 $p=new WC_Product_Simple();$p->set_status('draft');$p->set_name('MARGIN TEST');$p->set_regular_price('9.60');$p->update_meta_data('_pc_supplier_id',$suppliers[0]);$p->save();$ids[]=$p->get_id();
 margin_ok(M\label($p)==='', 'missing agreed cost never becomes zero cost or assumed margin');
 S\save_costs($p->get_id(),$suppliers[0],[$p->get_id()=>'8.64']);$p=wc_get_product($p->get_id());
 margin_ok(M\label($p)==='10%', 'X31 actual cost 8.64 / retail 9.60 gives 10 percent');
 $p->set_sale_price('8.00');$p->set_price('8.00');$p->save();
 margin_ok(M\label($p)==='-8%', 'sale price used and negative margins retained');
 $p->set_price('0');margin_ok(M\label($p)==='', 'zero selling price has no divide by zero');
 $p->set_price('10');$p->update_meta_data('_pc_supplier_id',$suppliers[1]);$p->save();
 margin_ok(M\label($p)==='', 'new supplier does not inherit old agreed cost');
 $parent=new WC_Product_Variable();$parent->set_name('MARGIN VARIANTS');$parent->set_status('publish');$parent->update_meta_data('_pc_supplier_id',$suppliers[0]);$parent->save();$ids[]=$parent->get_id();
 $variants=[];
 foreach([10,20] as $price) {$v=new WC_Product_Variation();$v->set_parent_id($parent->get_id());$v->set_status('publish');$v->set_regular_price((string)$price);$v->set_stock_status('instock');$v->save();$ids[]=$v->get_id();$variants[]=$v;}
 WC_Product_Variable::sync($parent->get_id());
 S\save_costs($parent->get_id(),$suppliers[0],[$parent->get_id()=>'8.00',$variants[1]->get_id()=>'18.00']);$parent=wc_get_product($parent->get_id());
 margin_ok(M\label($parent)==='10%–20%', 'range calculated from paired variation price/cost rather than independent extremes');
 margin_ok(M\label(wc_get_product($variants[0]->get_id()))==='20%', 'variation inherits parent agreed cost');
 $html=M\html($parent);margin_ok(str_contains($html,esc_url(get_permalink(get_page_by_path('pricing')))) && str_contains($html,'aria-label') && !str_contains($html,'supplier') && !str_contains($html,'18.00'), 'help link accessible; only derived percentage published');
 margin_ok(!str_contains(M\html(wc_get_product($variants[0]->get_id()),false),'<a'), 'variation labels do not contain interactive links');
 S\save_costs($parent->get_id(),$suppliers[0],[$parent->get_id()=>'']);$parent=wc_get_product($parent->get_id());
 margin_ok(M\label($parent)==='', 'partial costs do not misrepresent whole product range');
 ob_start(); S\cost_box(get_post($parent->get_id()));$admin=ob_get_clean();margin_ok(str_contains($admin,'待填写完整') && str_contains($admin,'公开此比例'),'admin explains incomplete costs and public disclosure');
 margin_ok(M\format(-0.001)==='0%' && M\format(33.333)==='33.3%', 'sensible one-decimal rounding');
} finally {
 foreach(array_reverse($ids) as $id){$p=wc_get_product($id);if($p)$p->delete(true);}
 foreach($suppliers as $id)wp_delete_post($id,true);
 if($pageFixture)wp_delete_post($pageFixture,true);
 update_option('woocommerce_calc_taxes',$oldTax);remove_filter('pre_http_request','__return_true',99);remove_filter('pre_wp_mail','__return_true',99);
}
