<?php
/** Restore known Mingjun source links only where absent. No order/price/stock changes. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_woocommerce')) throw new RuntimeException('Domestic staff only');
$mode=$args[0]??'plan';if(!in_array($mode,['plan','apply'],true))throw new RuntimeException('plan or apply');
$suppliers=get_posts(['post_type'=>'pc_supplier','post_status'=>'private','numberposts'=>2,'meta_key'=>'_pc_supplier_code','meta_value'=>'001']);
if(count($suppliers)!==1||$suppliers[0]->post_title!=='名郡')throw new RuntimeException('Mingjun supplier identity mismatch');
$sid=$suppliers[0]->ID;$changes=[];
foreach(['364','X109']as $model){
 $matches=[];
 foreach(wc_get_products(['limit'=>-1,'type'=>['simple','variable'],'status'=>['publish','draft','private']])as $p)if($p->get_meta('_pc_selected_supplier_model')===$model)$matches[]=$p;
 if(count($matches)!==1)throw new RuntimeException('Expected one product per original model');
 $p=$matches[0];$old=(int)$p->get_meta('_pc_supplier_id');
 if($old&&$old!==$sid)throw new RuntimeException('Different supplier already assigned; no overwrite');
 if(!$old)$changes[]=['product'=>$p->get_id(),'model'=>$model,'before'=>$old,'after'=>$sid];
}
if($mode==='apply'){
 add_option('sscn_supplier_link_repair_20261025',$changes,'',false);
 foreach($changes as $row){$p=wc_get_product($row['product']);$p->update_meta_data('_pc_supplier_id',$sid);$p->save_meta_data();}
}
echo wp_json_encode(['mode'=>$mode,'changes'=>$changes],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
