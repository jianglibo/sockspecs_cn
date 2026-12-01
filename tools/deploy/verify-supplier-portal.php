<?php
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_woocommerce')) throw new RuntimeException('Domestic staff only');
$missing=[];$supplier_ids=[];
foreach(wc_get_products(['limit'=>-1,'status'=>'publish','type'=>['simple','variable']]) as $p){$id=SockSpecsCN\Supply\supplier_for($p);if(!$id)$missing[]=$p->get_id();else $supplier_ids[$id]=true;}
echo wp_json_encode(['enabled_since'=>get_option('sscn_supply_since',0),'published_products_without_supplier'=>$missing,'supplier_count'=>count($supplier_ids),'sms_configured'=>SockSpecsCN\Supply\sms_ready(),'wechat_website_ready'=>SockSpecsCN\Commerce\login_ready('website'),'wechat_mobile_ready'=>SockSpecsCN\Commerce\login_ready('official'),'order_hook'=>(bool)has_action('woocommerce_order_status_processing','SockSpecsCN\\Supply\\paid'),'portal'=>SockSpecsCN\Supply\url()],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
