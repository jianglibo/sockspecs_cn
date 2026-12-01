<?php
/** Explicit one-time operator request. Never merge or transfer the source OpenID. */
use SockSpecsCN\Auth as A;
use SockSpecsCN\Commerce as C;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || home_url() !== 'https://sockspecs.cn' || !current_user_can('delete_users')) throw new RuntimeException('Domestic administrator CLI required');
function empty_account_checks(): array {
$id=4;$u=A\customer($id);global $wpdb;
$official=C\login_app('official');$website=C\login_app('website');
$session=(new WC_Session_Handler())->get_session('4',[]);
$draft=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.C\SelectionDraft::table().' WHERE owner_key=%s',hash('sha256','account:4')),ARRAY_A);
$checks=['customer_only'=>$u->roles===['customer'],'has_email'=>!!$u->user_email,'has_phone'=>!!A\identity(4,'phone'),'orders'=>wc_get_orders(['customer_id'=>4,'limit'=>1,'paginate'=>true])->total,'posts'=>count(get_posts(['author'=>4,'post_type'=>'any','post_status'=>'any','numberposts'=>1])),'comments'=>(int)get_comments(['user_id'=>4,'count'=>true]),'payment_tokens'=>count(WC_Payment_Tokens::get_customer_tokens(4)),'suppliers'=>count(SockSpecsCN\AccountMerge\suppliers(4)),'cart'=>!!maybe_unserialize($session['cart']??[]),'draft_items'=>!!json_decode($draft['items']??'[]',true)];
foreach(['orders'=>'user_id=4 OR referrer_id=4','ledger'=>'user_id=4','claims'=>"identity_key='user:4'"] as $table=>$where) $checks['referral_'.$table]=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sscn_referral_{$table} WHERE $where");
$checks['only_official_binding']=count(A\wx_bindings(4))===1 && !!get_user_meta(4,C\identity_key($official['app_id']),true);
$checks['persistent_cart']=!empty(get_user_meta(4, '_woocommerce_persistent_cart_'.get_current_blog_id(), true)['cart']);
return $checks;

}
// Read-only identity probe; never log tokens, profile data or raw provider errors.
$a=\SockSpecsCN\Commerce\login_app('official');
$openid=get_user_meta(4,\SockSpecsCN\Commerce\identity_key($a['app_id']),true);
if(!$openid) throw new RuntimeException('Expected account binding absent');
$r=wp_remote_post('https://api.weixin.qq.com/cgi-bin/stable_token',['timeout'=>20,'redirection'=>0,'headers'=>['Content-Type'=>'application/json'],'body'=>wp_json_encode(['grant_type'=>'client_credential','appid'=>$a['app_id'],'secret'=>$a['secret'],'force_refresh'=>false])]);
if(is_wp_error($r)){echo "Stable token transport failed\n";return;}
$d=json_decode(wp_remote_retrieve_body($r),true);
if(empty($d['access_token'])){
 $out=['stage'=>'stable_token','http'=>wp_remote_retrieve_response_code($r),'errcode'=>$d['errcode']??null];
 if(($d['errcode']??null)===40164 && preg_match('/invalid ip ([0-9.]+)/',$d['errmsg']??'',$m)) $out['server_egress_ip']=$m[1];
 echo wp_json_encode($out),"\n";return;
}
$r=wp_remote_get(add_query_arg(['access_token'=>$d['access_token'],'openid'=>$openid,'lang'=>'zh_CN'],'https://api.weixin.qq.com/cgi-bin/user/info'),['timeout'=>20,'redirection'=>0]);
if(is_wp_error($r)){echo "User info transport failed\n";return;}
$d=json_decode(wp_remote_retrieve_body($r),true);
$valid=is_array($d)&&empty($d['errcode'])&&($d['openid']??'')===$openid;
$web=\SockSpecsCN\Commerce\login_app('website');
$old=get_user_meta(3,'_sscn_wechat_union_observation_'.hash('sha256',$web['app_id']),true);
$union=$valid?($d['unionid']??null):null;
echo wp_json_encode(['stage'=>'user_info','http'=>wp_remote_retrieve_response_code($r),'errcode'=>$d['errcode']??null,'identity_matches'=>$valid,'subscribed'=>$d['subscribe']??null,'unionid_present'=>!!$union,'equals_website_unionid'=>$union&&!empty($old['unionid'])?hash_equals($old['unionid'],$union):null]),"\n";

if (!$valid || !$union || empty($old['unionid']) || !hash_equals($old['unionid'],$union)) throw new RuntimeException('Fresh UnionID comparison failed');
$apply=($args[0]??'')==='apply';
if ($apply && (empty($args[1]) || !str_starts_with($args[1],'/var/backups/sockspecs-cn/union-') || !is_file($args[1]) || filesize($args[1])<100)) throw new RuntimeException('Verified private DB backup required');
SockSpecsCN\AccountMerge\lock_accounts([3,4],static function() use($apply,$union): void {
 A\locked(static function() use($apply,$union): void {
  global $wpdb;
  $checks=empty_account_checks();
  foreach($checks as $key=>$value) {
   $expected=in_array($key,['customer_only','only_official_binding'],true);
   if ((bool)$value!==$expected) throw new RuntimeException('Nonempty or unexpected source: '.$key);
  }
  $target=A\customer(3);
  $previous=A\identity(3,'wx_union');
  if (($previous && !hash_equals($previous['subject_value'],$union)) || !in_array(A\owner('wx_union',$union),[0,3],true)) throw new RuntimeException('Union ownership conflict');
  if ($wpdb->last_error) throw new RuntimeException('Audit database error');
  echo "Source #4 empty; same UnionID proven; target #3 preserved.\n";
  if (!$apply) return;
  $target_before=get_user_meta(3);
  $orders_before=wc_get_orders(['customer_id'=>3,'limit'=>-1,'return'=>'ids']);sort($orders_before);
  A\claim(3,'wx_union',$union);
  WP_Session_Tokens::get_instance(4)->destroy_all();
  require_once ABSPATH.'wp-admin/includes/user.php';
  if (!wp_delete_user(4)) throw new RuntimeException('Deletion failed');
  (new WC_Session_Handler())->delete_session('4');
  $wpdb->delete(C\SelectionDraft::table(),['owner_key'=>hash('sha256','account:4')]);
  $orders_after=wc_get_orders(['customer_id'=>3,'limit'=>-1,'return'=>'ids']);sort($orders_after);
  if (get_userdata(4) || A\owner('wx_union',$union)!==3 || $orders_before!==$orders_after || get_user_meta(3)!==$target_before) throw new RuntimeException('Post-operation verification failed');
  echo "Deleted #4 through WordPress API; unique UnionID owned by #3; target metadata and orders unchanged. No OpenID transferred.\n";
 });
});
