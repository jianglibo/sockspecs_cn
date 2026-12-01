<?php
use SockSpecsCN\Auth as A;
use SockSpecsCN\AccountMerge as M;
use SockSpecsCN\Commerce\SelectionDraft as D;
use ParameterCommerce\Referral_Store as R;
use ParameterCommerce\Referrals;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME!=='sockspecs_cn' || wp_get_environment_type()!=='local') throw new RuntimeException('Local only');
function am_ok($ok,$label){if(!$ok)throw new RuntimeException($label); echo "PASS $label\n";}
function am_no($fn,$label){try{$fn();}catch(RuntimeException $e){echo "PASS $label: ".$e->getMessage()."\n";return;}throw new RuntimeException($label);}
ob_start();global $wpdb;$staff=get_current_user_id();$users=[];$orders=[];$posts=[];$comments=[];
$network=static function(){throw new RuntimeException('No external request');};add_filter('pre_http_request',$network,999);add_filter('pre_wp_mail','__return_true',999);
$user=static function($email='')use(&$users){$id=wp_insert_user(['user_login'=>'merge_'.bin2hex(random_bytes(8)),'user_pass'=>wp_generate_password(32),'role'=>'customer','user_email'=>$email]);if(is_wp_error($id))throw new RuntimeException('fixture');$users[]=$id;return $id;};
$order=static function($id)use(&$orders){$o=wc_create_order(['customer_id'=>$id]);$orders[]=$o->get_id();$o->set_billing_email('merge-order-'.$id.'@example.invalid');$o->set_total(10);$o->set_status('completed');$o->set_date_paid(time()-60);$o->save();return $o;};
try{
 R::install();D::install();A\install();
 $s=$user();$t=$user('merge-'.bin2hex(random_bytes(8)).'@example.invalid');$third=$user();
 $phone='+86139'.sprintf('%08d',random_int(0,99999999));A\locked(fn()=>A\claim($s,'phone',$phone));
 $app='merge-fixture-app';$openid='openid-'.bin2hex(random_bytes(8));update_user_meta($s,SockSpecsCN\Commerce\identity_key($app),$openid);A\locked(fn()=>A\claim($s,A\wx_provider($app),$openid));
 $o=$order($s);$other=$order($third);$order($t);
 $wpdb->insert($wpdb->prefix.'sscn_referral_ledger',['user_id'=>$s,'order_id'=>$other->get_id(),'delta'=>500,'reason'=>'referral_earned','created'=>gmdate('Y-m-d H:i:s')]);
 $wpdb->insert($wpdb->prefix.'sscn_referral_ledger',['user_id'=>$s,'order_id'=>$o->get_id(),'delta'=>-100,'reason'=>'credit_reserved','created'=>gmdate('Y-m-d H:i:s')]);
 $wpdb->insert($wpdb->prefix.'sscn_referral_ledger',['user_id'=>$t,'order_id'=>0,'delta'=>200,'reason'=>'fixture','created'=>gmdate('Y-m-d H:i:s')]);
 $wpdb->insert($wpdb->prefix.'sscn_referral_orders',['order_id'=>$o->get_id(),'user_id'=>$s,'credit'=>100,'debit'=>100,'state'=>'paid']);
 $wpdb->insert($wpdb->prefix.'sscn_referral_orders',['order_id'=>$other->get_id(),'user_id'=>$third,'referrer_id'=>$s,'reward'=>500,'state'=>'paid']);
 $wpdb->insert($wpdb->prefix.'sscn_referral_claims',['identity_key'=>'user:'.$s,'order_id'=>$o->get_id(),'permanent'=>1]);
 $sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'MERGE FIXTURE']);$posts[]=$sid;update_post_meta($sid,'_sscn_supply_users',[$s]);update_post_meta($sid,'_sscn_supply_enabled','yes');
 $product=new WC_Product_Simple();$product->set_name('MERGE FIXTURE');$product->set_status('draft');$product->save();$posts[]=$product->get_id();
 $comment=wp_insert_comment(['comment_post_ID'=>$product->get_id(),'user_id'=>$s,'comment_content'=>'MERGE FIXTURE','comment_approved'=>1]);$comments[]=$comment;
 $coupon=new WC_Coupon();$coupon->set_code('merge-'.bin2hex(random_bytes(8)));$coupon->save();$posts[]=$coupon->get_id();add_post_meta($coupon->get_id(),'_used_by',(string)$s);
 $draft=D::read(hash('sha256','account:'.$s));D::write($draft,['items'=>[987654=>2]]);
 $tokenS=WP_Session_Tokens::get_instance($s)->create(time()+3600);$tokenT=WP_Session_Tokens::get_instance($t)->create(time()+3600);
 $p=M\preview($s,$t);am_ok(count($p['users'][$s]['orders'])===1&&$p['users'][$s]['balance']===400,'preview shows orders and exact balance');
 wp_set_current_user($s);am_no(fn()=>M\preview($s,$t),'customer cannot access merge');wp_set_current_user($staff);
 am_no(fn()=>M\preview($staff,$t),'staff account protected');
 A\locked(fn()=>A\claim($t,'phone','+86138'.sprintf('%08d',random_int(0,99999999))));am_no(fn()=>M\preview($s,$t),'distinct phone bindings reject');A\drop($t,'phone');
 $p=M\preview($s,$t);A\changed($t);am_no(fn()=>M\merge($s,$t,$p['digest']),'stale preview rejects');
 $pending=wc_create_order(['customer_id'=>$s]);$orders[]=$pending->get_id();am_no(fn()=>M\preview($s,$t),'pending payment order rejects');$pending->delete(true);array_pop($orders);
 update_user_meta($s,'_woocommerce_persistent_cart_'.get_current_blog_id(),['cart'=>['fixture'=>['quantity'=>1]]]);am_no(fn()=>M\preview($s,$t),'nonempty cart is not discarded');delete_user_meta($s,'_woocommerce_persistent_cart_'.get_current_blog_id());
 $p=M\preview($s,$t);$fail=static function(){throw new RuntimeException('Injected failure');};add_action('sscn_account_merge_before_commit',$fail);
 am_no(fn()=>M\merge($s,$t,$p['digest']),'injected failure rolls back');remove_action('sscn_account_merge_before_commit',$fail);
 am_ok(!M\blocked($s)&&A\owner('phone',$phone)===$s&&wc_get_order($o->get_id())->get_customer_id()===$s&&R::balance($s)===400&&R::balance($t)===200,'rollback restores identity/order/balances');
 am_ok((int)get_comment($comment)->user_id===$s&&get_post_meta($sid,'_sscn_supply_users',true)===[$s],'rollback restores reviews and supplier membership');
 $p=M\preview($s,$t);M\merge($s,$t,$p['digest']);
 am_ok(M\canonical($s)===$t&&M\blocked($s)&&get_userdata($s),'source retired and retained');
 am_ok(A\owner('phone',$phone)===$t&&A\owner(A\wx_provider($app),$openid)===$t&&A\wx_bindings($t)[A\wx_provider($app)]===$openid,'phone and WeChat moved to retained identity');
 am_ok(wc_get_order($o->get_id())->get_customer_id()===$t&&R::balance($s)===0&&R::balance($t)===600,'orders and credit combined once');
 am_ok(Referrals::referrer(Referrals::code($s))===$t,'old referral link resolves retained account');
 am_ok(!R::first_order(get_userdata($t)->user_email,$t),'merge cannot reset first-order eligibility');
 am_ok(get_post_meta($sid,'_sscn_supply_users',true)===[$t]&&(int)get_comment($comment)->user_id===$t,'supplier membership and review author moved');
 wp_cache_delete($coupon->get_id(),'post_meta');am_ok(get_post_meta($coupon->get_id(),'_used_by',true)===(string)$t,'coupon use limit retained');
 am_ok(!WP_Session_Tokens::get_instance($s)->verify($tokenS)&&!WP_Session_Tokens::get_instance($t)->verify($tokenT),'both existing sessions revoked');
 am_ok(is_wp_error(apply_filters('wp_authenticate_user',get_userdata($s))),'retired password sign-in denied');am_no(fn()=>A\customer($s),'retired SMS/email customer denied');
 am_no(fn()=>M\merge($s,$t,$p['digest']),'repeated merge cannot move credit twice');
 am_ok(!empty(D::read(hash('sha256','account:'.$t))['items']),'selection draft retained');
 $other=wc_get_order($other->get_id());$other->set_status('refunded');$other->save();R::sync($other);am_ok(R::balance($t)===100,'later referred-order refund reverses target reward');
 $o=wc_get_order($o->get_id());$o->set_status('refunded');$o->save();R::sync($o);am_ok(R::balance($t)===200,'later source-order refund returns target spent credit');
 // Email-only source + phone-only target; transfer verified email without notification.
 $s2=$user('merge-transfer-'.bin2hex(random_bytes(6)).'@example.invalid');$t2=$user();$email=get_userdata($s2)->user_email;A\locked(fn()=>A\claim($s2,'email',$email));A\locked(fn()=>A\claim($t2,'phone','+86137'.sprintf('%08d',random_int(0,99999999))));
 $p=M\preview($s2,$t2);M\merge($s2,$t2,$p['digest']);am_ok(get_userdata($t2)->user_email===$email&&A\owner('email',$email)===$t2,'verified email transferred when retained account has none');
 echo "All account merge checks passed.\n";
}finally{
 wp_set_current_user($staff);
 foreach($orders as $id){$wpdb->delete($wpdb->prefix.'sscn_referral_orders',['order_id'=>$id]);$wpdb->delete($wpdb->prefix.'sscn_referral_claims',['order_id'=>$id]);$wpdb->delete($wpdb->prefix.'sscn_referral_ledger',['order_id'=>$id]);if($o=wc_get_order($id))$o->delete(true);}
 foreach($comments as $id)wp_delete_comment($id,true);
 foreach($posts as $id)wp_delete_post($id,true);
 require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id){$wpdb->delete($wpdb->prefix.'sscn_referral_ledger',['user_id'=>$id]);$wpdb->delete(D::table(),['owner_key'=>hash('sha256','account:'.$id)]);wp_delete_user($id);}
 remove_filter('pre_http_request',$network,999);remove_filter('pre_wp_mail','__return_true',999);ob_end_flush();
}
