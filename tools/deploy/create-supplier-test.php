<?php
/** Operator-requested disposable domestic supplier/product. Does not create orders or send messages. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME!=='sockspecs_cn' || !current_user_can('manage_woocommerce') || !in_array(home_url(),['https://sockspecs.cn','http://127.0.0.1:8089'],true)) throw new RuntimeException('Domestic staff only');
$phone=(string)(getenv('SSCN_TEST_SUPPLIER_PHONE') ?: '');
if($phone && !preg_match('/^1[3-9][0-9]{9}$/D',$phone))throw new RuntimeException('Invalid test recipient');
$key='sscn_supplier_test_20261028';$data=get_option($key,[]);
if (!$data) {
    $sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'模拟供应商（仅流程测试）','post_content'=>'仅用于店主测试接单、短信和发货流程，不是真实供货商。'],true);
    if(is_wp_error($sid))throw new RuntimeException('Cannot create test supplier');
    $data=['supplier'=>(int)$sid,'product'=>0];update_option($key,$data,false);
    update_post_meta($sid,'_sscn_test_fixture','supplier-flow-20261028');
    update_post_meta($sid,'_sscn_supply_enabled','yes');
    // Recipient explicitly provided by operator; never use the real supplier's phone.
    update_post_meta($sid,'_sscn_supply_phone',$phone);
    update_post_meta($sid,'_sscn_supply_users',[]);
}
$sid=(int)$data['supplier'];
if(get_post_type($sid)!=='pc_supplier'||get_post_meta($sid,'_sscn_test_fixture',true)!=='supplier-flow-20261028')throw new RuntimeException('Fixture supplier changed; inspect manually');
if (!$data['product']) {
    $p=new WC_Product_Simple();$p->set_name('模拟商品（仅流程测试，不发实物）');$p->set_slug('supplier-flow-test');
    $p->set_status('draft');$p->set_catalog_visibility('hidden');$p->set_regular_price('0.01');$p->set_tax_status('none');
    $p->set_description('<p>仅用于测试下单、支付、供应商短信通知、接单和物流信息填写，不发实物。</p><p>支付会产生真实的小额交易。测试后可在商户平台退款，并在订单中记录。</p>');
    $p->set_short_description('供货流程测试专用商品，不发实物。');$p->set_reviews_allowed(false);
    $p->set_manage_stock(true);$p->set_stock_quantity(20);$p->set_backorders('no');$p->set_sold_individually(true);$p->set_virtual(false);
    $p->update_meta_data('_pc_supplier_id',$sid);$p->update_meta_data('_pc_selected_supplier_model','TEST-FLOW');
    $p->update_meta_data('_sscn_test_fixture','supplier-flow-20261028');$p->save();
    // Password protection uses WooCommerce's existing native add-to-cart validation.
    $p->set_post_password(wp_generate_password(12,false));
    $data['product']=$p->get_id();update_option($key,$data,false);
    $p->set_status('publish');$p->save();
}
$p=wc_get_product((int)$data['product']);
if(!$p||$p->get_meta('_sscn_test_fixture')!=='supplier-flow-20261028')throw new RuntimeException('Fixture product changed; inspect manually');
echo wp_json_encode(['supplier_id'=>$sid,'supplier_edit'=>get_edit_post_link($sid,'raw'),'product_id'=>$p->get_id(),'product_url'=>get_permalink($p->get_id()),'product_password'=>get_post_field('post_password',$p->get_id()),'price'=>$p->get_price(),'visibility'=>$p->get_catalog_visibility(),'status'=>$p->get_status()],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
