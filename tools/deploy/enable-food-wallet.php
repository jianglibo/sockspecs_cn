<?php
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||DB_NAME!=='sockspecs_cn'||!current_user_can('manage_options')||(wp_get_environment_type()!=='local'&&home_url()!=='https://sockspecs.cn'))throw new RuntimeException('Domestic staff CLI only');
$mode=$args[0]??'verify';if(!in_array($mode,['apply','verify'],true))throw new RuntimeException('apply or verify required');
if($mode==='apply'){F\ai_install();F\wallet_install();F\wallet_install_product();}
if(!F\wallet_ready())throw new RuntimeException('Wallet schema unavailable');
$p=wc_get_product(F\wallet_product());
if(!$p->is_virtual()||$p->get_catalog_visibility()!=='hidden'||$p->get_manage_stock()||$p->get_tax_status()!=='none')throw new RuntimeException('Top-up isolation check failed');
echo wp_json_encode(['wallet_ready'=>F\wallet_ready(),'ai_ready'=>F\ai_ready(),'product_id'=>$p->get_id(),'rolling_cost_limit'=>get_option('sscn_food_wallet_day_limit'),'paused'=>(bool)get_option('sscn_food_wallet_pause')],JSON_UNESCAPED_UNICODE)."\n";
