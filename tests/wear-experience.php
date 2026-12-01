<?php
/** Native local WordPress save and tab tests. Fixtures are deleted. */
use SockSpecsCN\WearExperience as W;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local only');
function we_ok($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
function we_save($p,$html,$nonce=null){$_POST=['sscn_wear_experience'=>wp_slash($html),'sscn_wear_experience_nonce'=>$nonce??wp_create_nonce('sscn_wear_experience_'.$p->get_id())];do_action('woocommerce_admin_process_product_object',$p);$p->save();$_POST=[];return wc_get_product($p->get_id());}
$p=new WC_Product_Simple();$p->set_name('FICTIONAL wear experience test');$p->set_status('draft');$p->set_regular_price('15.90');$p->set_manage_stock(true);$p->set_stock_quantity(7);$p->save();$user=get_current_user_id();
try{
 $GLOBALS['product']=$p;we_ok(!isset(W\tabs([])['sscn_wear_experience']),'empty field has no tab');
 $html='<p>测试数据：穿着 8 次，后跟少量起球。</p><table><tr><td>测试洗涤次数</td><td>5</td></tr></table><img src="https://example.com/sample.jpg" alt="测试照片" onerror="alert(1)"><script>alert(2)</script>';
 $p=we_save($p,$html);$GLOBALS['product']=$p;$saved=$p->get_meta(W\META);we_ok(str_contains($saved,'<table>')&&str_contains($saved,'<img')&&!str_contains($saved,'onerror')&&!str_contains($saved,'<script'),'native save preserves rich content and strips executable markup');
 we_ok(isset(W\tabs([])['sscn_wear_experience']),'saved content adds named product tab');ob_start();W\render();$render=ob_get_clean();we_ok(str_contains($render,'后跟少量起球')&&!str_contains($render,'onerror'),'public tab renders sanitized editorial content');
 $p=we_save($p,'unauthorized nonce','wrong');we_ok($p->get_meta(W\META)===$saved,'invalid nonce preserves stored content');
 wp_set_current_user(0);$p=we_save($p,'unauthorized account');we_ok($p->get_meta(W\META)===$saved,'unauthorized save denied');wp_set_current_user($user);
 $_POST=[];do_action('woocommerce_admin_process_product_object',$p);$p->save();we_ok($p->get_meta(W\META)===$saved,'absent field on other product updates preserves content');
 $p=we_save($p,'<p><br></p><p>&nbsp;　</p>');$GLOBALS['product']=$p;we_ok(!$p->get_meta(W\META)&&!isset(W\tabs([])['sscn_wear_experience']),'visually blank editor clears field and hides tab');
 $p=we_save($p,'<p><img src="https://example.com/sample.jpg" alt="测试照片"></p>');$GLOBALS['product']=$p;we_ok(isset(W\tabs([])['sscn_wear_experience']),'image-only experience counts as content');
 $p=we_save($p,'');$GLOBALS['product']=$p;we_ok(!isset(W\tabs([])['sscn_wear_experience']),'explicit removal hides tab again');
 we_ok($p->get_regular_price()==='15.90'&&$p->get_stock_quantity()===7,'price and stock unchanged');
}finally{wp_set_current_user($user);$_POST=[];unset($GLOBALS['product']);$p->delete(true);}
