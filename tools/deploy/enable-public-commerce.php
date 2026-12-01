<?php
/** Explicit launch options: domestic store only; repeatable with an initial rollback snapshot. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') || home_url() !== 'https://sockspecs.cn') { throw new RuntimeException('Domestic staff CLI only'); }
$mode=$args[0]??'verify';
if (!in_array($mode,['apply','verify'],true)) { throw new RuntimeException('Use apply or verify'); }
if (!\SockSpecsCN\Commerce\live_ready()) { throw new RuntimeException('Private live configuration must be ready first'); }
$changes=['blog_public'=>'1','woocommerce_coming_soon'=>'no'];
foreach (['sscn_alipay','sscn_wechat'] as $gateway) {
    if (!\SockSpecsCN\Commerce\gateway_ready($gateway)) { throw new RuntimeException('Desktop gateway not ready: '.$gateway); }
    $key='woocommerce_'.$gateway.'_settings';
    $changes[$key]=array_merge((array)get_option($key,[]),['enabled'=>'yes']);
}
if ($mode==='apply') {
    if (!get_option('sscn_public_commerce_before_20261027')) {
        $before=[];foreach($changes as $key=>$value){$before[$key]=get_option($key);}
        add_option('sscn_public_commerce_before_20261027',$before,'',false);
    }
    foreach($changes as $key=>$value){update_option($key,$value);}
}
foreach($changes as $key=>$value){if(get_option($key)!=$value){throw new RuntimeException('Unexpected option: '.$key);}}
WP_CLI::success('Public indexing and desktop checkout enabled; mobile permissions remain gated. No inventory or prices changed.');
