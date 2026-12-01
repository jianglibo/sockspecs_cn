<?php
/** Local WooCommerce integration, mocked WeChat only. All fixtures/config restored. */
use SockSpecsCN\Official as O;
use SockSpecsCN\Supply as S;
use SockSpecsCN\Commerce as C;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || DB_NAME !== 'sockspecs_cn') throw new RuntimeException('Local only');
function oa_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function oa_no($f,$m){try{$f();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
$path=SSCN_COMMERCE_CONFIG;$raw=file_get_contents($path);$staff=get_current_user_id();$users=[];$orders=[];$products=[];$supplier=0;
$old=[];foreach(['sscn_supply_since','sscn_official_notification','sscn_official_menu_backup','sscn_official_menu_published'] as $k)$old[$k]=get_option($k,null);
$sent=0;$mode='success';$follows=true;$lastMsg='';$lastOid='';$publish=0;$transients=[];
add_filter('pre_http_request',static function(){throw new RuntimeException('External requests prohibited');},99);
add_filter('pre_wp_mail','__return_true',99);
function oa_remote_buttons(array $buttons): array { return array_map(static function($b){$b['sub_button']=oa_remote_buttons($b['sub_button']??[]);return $b;},$buttons); }
$mock=static function($v,$path,$body)use(&$sent,&$mode,&$follows,&$lastMsg,&$lastOid,&$publish,&$transients){
 if($path==='stable_token')return ['access_token'=>'fixture-token','expires_in'=>7200];
 if(str_starts_with($path,'user/info?')) { if ($mode==='follow-error') throw new RuntimeException('Fixture query failure'); return ['subscribe'=>$follows?1:0]; }
 if(str_starts_with($path,'menu/get?') && $publish)return ['menu'=>['button'=>oa_remote_buttons(O\menu()['button'])]];
 if(str_starts_with($path,'menu/get?'))return ['menu'=>['button'=>[['type'=>'click','name'=>'旧菜单','key'=>'OLD']]]];
 if(str_starts_with($path,'menu/create?')){$publish++;return ['errcode'=>0];}
 if(str_starts_with($path,'message/template/send?')){
  $sent++;oa_ok(!str_contains(json_encode($body),'shipping')&&!str_contains(json_encode($body),'billing'),'notification excludes customer delivery data');
  if($mode==='timeout')throw new RuntimeException('Timeout after provider acceptance');
  if($mode==='reject')return ['errcode'=>40037];
  $lastMsg=(string)(990000+$sent);$lastOid=$body['touser'];$transients[]=O\receipt_key($lastMsg);
  if($mode==='early')O\receipt($lastMsg,$lastOid,'success');
  return ['errcode'=>0,'msgid'=>$lastMsg];
 }
 throw new RuntimeException('Unexpected mocked endpoint');
};add_filter('sscn_official_local_response',$mock,10,3);
try{
 $c=json_decode($raw,true);$c['login']['official']=['app_id'=>'wx-fixture-oa','secret'=>'fixture'];$c['official_account']=['enabled'=>true,'token'=>'fixture-token','encoding_aes_key'=>rtrim(base64_encode(str_repeat('k',32)),'='),'original_id'=>'gh_fixture'];file_put_contents($path,json_encode($c));
 update_option('sscn_supply_since',time()-60,false);
 update_option('sscn_official_notification',['enabled'=>true,'since'=>time()-30,'template_id'=>'fixture-template','mapping'=>['thing1'=>'summary','character_string2'=>'order','time3'=>'time']],false);
 oa_ok(O\ready()&&O\notification_ready(),'configured callback and notification ready');
 oa_ok(str_contains(O\encode_payload(O\menu()),'选购袜子') && !str_contains(O\encode_payload(O\menu()),'\\u'),'WeChat payload uses literal UTF-8, no Unicode escapes');
 $template=[['title'=>'新订单通知','template_id'=>'fixture-template','content'=>'{{thing1.DATA}} {{character_string2.DATA}} {{time3.DATA}}']];
 O\validate_template($template,'fixture-template',O\notification_settings()['mapping']);
 oa_no(fn()=>O\validate_template($template,'fixture-template',['thing1'=>'summary']),'missing template fields rejected');
 oa_no(fn()=>O\validate_template([['title'=>'设备离线通知','template_id'=>'device','content'=>'{{thing1.DATA}}']],'device',['thing1'=>'summary']),'unrelated device notification template rejected');
 O\publish_menu();oa_ok($publish===1&&!empty(get_option('sscn_official_menu_backup')['menu']['menu']),'menu backup saved before publishing');
 O\publish_menu();oa_ok($publish===1,'repeat menu publish preserves original backup');
 oa_ok(O\menu()['button'][1]['name']==='食物计算' && O\menu()['button'][1]['url']===home_url('/?sscn_menu=food'),'food calculator has direct menu entry');
 oa_ok(array_column(O\menu()['button'][2]['sub_button'],'name')===['我的订单','供货工作台'],'existing service destinations retained');
 oa_ok(O\destination('food')===SockSpecsCN\FoodTool\url(),'food menu resolves to canonical calculator');
 oa_ok(C\oauth_destination(['next'=>O\destination('food')])===SockSpecsCN\FoodTool\url(),'menu OAuth returns to calculator without a saved login hint');
 oa_ok(C\oauth_destination(['bind'=>true,'next'=>O\destination('food')])===SockSpecsCN\Auth\binding_url(),'food destination does not override binding return');
 $changed=oa_remote_buttons(O\menu()['button']);$changed[2]['sub_button'][0]['url']=home_url('/changed');
 oa_ok(O\menu_buttons($changed)!==O\menu_buttons(O\menu()['button']),'nested destination change is detected');
 ob_start();O\menu_preview(O\menu()['button']);$preview=ob_get_clean();
 oa_ok(str_contains($preview,'食物计算')&&str_contains($preview,'我的服务<ul>')&&str_contains($preview,'sscn_menu=supplier'),'nested admin preview retains all links');
 oa_ok(C\oauth_destination(['next'=>O\destination('orders')])===O\destination('orders'),'menu OAuth returns to orders');
 oa_ok(C\oauth_destination(['next'=>S\url()])===S\url(),'menu OAuth returns to supplier workbench');
 oa_ok(C\oauth_destination(['bind'=>true,'next'=>S\url()])===SockSpecsCN\Auth\binding_url(),'binding still returns to binding editor');
 oa_ok(C\oauth_destination(['next'=>'https://invalid.example/'])===SockSpecsCN\Auth\catalog_url(),'external menu return cannot escape');
 $supplier=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'FIXTURE OA supplier']);update_post_meta($supplier,'_sscn_supply_enabled','yes');
 foreach(['member','outsider'] as $name)$users[]=wp_insert_user(['user_login'=>'oa_'.$name.'_'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'customer']);
 [$uid,$outsider]=$users;update_post_meta($supplier,'_sscn_supply_users',[$uid]);update_user_meta($uid,C\identity_key('wx-fixture-oa'),'o_fixture_member');wp_set_current_user($uid);
 O\set_preference($supplier,$uid,true);oa_ok(O\recipients($supplier)===[$uid],'only consenting linked supplier selected');
 ob_start();O\follow_card('footer');$card=ob_get_clean();oa_ok(!str_contains($card,' open>')&&str_contains($card,'loading="lazy"'),'footer QR collapsed and lazy loaded');
 ob_start();O\follow_card('supplier');$card=ob_get_clean();oa_ok(!str_contains($card,' open>'),'recently confirmed follower sees collapsed supplier QR');
 delete_transient(O\follower_key(O\openid($uid)));
 ob_start();O\follow_card('supplier');$card=ob_get_clean();oa_ok(str_contains($card,' open>')&&str_contains($card,'索克派运营方服务号'),'unknown follow status shows supplier QR without network calls');


 oa_ok(O\follow_status($uid)['code']==='unknown','expired follow cache is unknown, not unfollowed');
 oa_ok(O\follow_status($outsider)['code']==='unlinked','missing official identity is separate from not following');
 $beforePref=get_post_meta($supplier,'_sscn_supply_wechat_users',true);
 oa_ok(O\refresh_follow_status($supplier,$uid)['code']==='following','member can refresh own follow state');
 $follows=false;
 oa_ok(O\refresh_follow_status($supplier,$uid)['code']==='following','rapid repeated query uses ten-second cache');
 delete_transient(O\follower_key(O\openid($uid)));
 oa_ok(O\refresh_follow_status($supplier,$uid)['code']==='not_following','provider unfollowed result displayed');
 delete_transient(O\follower_key(O\openid($uid)));$mode='follow-error';
 oa_ok(O\refresh_follow_status($supplier,$uid)['code']==='error','provider failure is not reported as unfollowed');
 oa_ok(get_post_meta($supplier,'_sscn_supply_wechat_users',true)===$beforePref,'status queries do not change reminder consent');
 $mode='success';$follows=true;
 wp_set_current_user($outsider);oa_no(fn()=>O\refresh_follow_status($supplier,$uid),'unrelated account cannot inspect member follow status');
 wp_set_current_user($staff);oa_ok(O\follow_status_allowed($supplier,$uid),'staff may inspect linked supplier member');
 oa_ok(!O\follow_status_allowed($supplier,$outsider),'staff query still scoped to linked members');
 wp_set_current_user($uid);O\refresh_follow_status($supplier,$uid);
 $savedGet=$_GET;$_GET['view']='notifications';
 ob_start();S\portal_document();$document=ob_get_clean();
 $_GET=$savedGet;
 oa_ok(str_contains($document,'official-follow-status.js')&&str_contains($document,'official-follow.css'),'standalone workbench outputs query script and QR stylesheet');
 oa_ok(strpos($document,'sscn-follow-status-label') < strpos($document,'official-follow-status.js'),'query script follows the rendered controls');
 ob_start();S\portal_content();$daily=ob_get_clean();oa_ok(!str_contains($daily,'关注服务号，接收供货提醒')&&!str_contains($daily,'刷新关注状态')&&!str_contains($daily,'微信接单提醒尚未就绪'),'configured daily page hides notification setup entirely');
 O\set_preference($supplier,$uid,false);ob_start();S\portal_content();$daily=ob_get_clean();oa_ok(str_contains($daily,'设置微信通知')&&!str_contains($daily,'official-account-qr.jpg'),'unconfigured daily page shows compact setup link only');O\set_preference($supplier,$uid,true);


 ob_start();O\follow_status_html($supplier,$uid);$statusHtml=ob_get_clean();oa_ok(str_contains($statusHtml,'已关注')&&str_contains($statusHtml,'刷新关注状态'),'workbench renders follow status and refresh button');

 wp_set_current_user($outsider);oa_no(fn()=>O\set_preference($supplier,$uid,true),'outsider cannot enable another user');wp_set_current_user($uid);
 $p=new WC_Product_Simple();$p->set_name('FIXTURE OA product');$p->set_status('draft');$p->set_regular_price('10');$p->update_meta_data('_pc_supplier_id',$supplier);$p->save();$products[]=$p;
 $make=static function()use(&$orders,$p){$o=wc_create_order();$orders[]=$o->get_id();$o->set_currency('CNY');$o->add_product($p,4);$o->calculate_totals();$o->save();$o->payment_complete('FIXTURE-OA');return wc_get_order($o->get_id());};
 $o=$make();$key=$supplier.':'.$uid;
 $savedGet=$_GET;$savedRequest=$_REQUEST;$_GET=['order'=>$o->get_id(),'supplier'=>$supplier,'pagenum'=>2];$_REQUEST=$_GET;ob_start();S\portal_content();$detail=ob_get_clean();$_GET=$savedGet;$_REQUEST=$savedRequest;
 oa_ok(str_contains($detail,'返回供货单列表')&&str_contains($detail,'pagenum=2')&&str_contains($detail,'supplier='.$supplier),'detail has explicit return preserving supplier and page');

 oa_ok((bool)wp_next_scheduled('sscn_supply_wechat',[$o->get_id(),$supplier]),'new paid order schedules notification');
 O\notify($o->get_id(),$supplier);oa_ok($sent===1&&O\ledger(wc_get_order($o->get_id()))[$key]['status']==='accepted','API acceptance is not delivery');
 O\notify($o->get_id(),$supplier);S\create($o->get_id());O\notify($o->get_id(),$supplier);oa_ok($sent===1,'duplicate payment and jobs do not resend');
 O\receipt($lastMsg,'wrong_user','success');oa_ok(O\ledger(wc_get_order($o->get_id()))[$key]['status']==='accepted','receipt recipient must match');
 O\receipt($lastMsg,$lastOid,'success');oa_ok(O\ledger(wc_get_order($o->get_id()))[$key]['status']==='delivered','authenticated matching receipt confirms delivery');
 $mode='early';$o=$make();O\notify($o->get_id(),$supplier);oa_ok(O\ledger(wc_get_order($o->get_id()))[$key]['status']==='delivered','receipt before send response reconciles');
 $mode='timeout';$o=$make();$before=$sent;O\notify($o->get_id(),$supplier);O\notify($o->get_id(),$supplier);oa_ok($sent===$before+1&&O\ledger(wc_get_order($o->get_id()))[$key]['status']==='unknown','ambiguous timeout is not automatically retried');
 $mode='success';$o=$make();$o->update_status('cancelled');$before=$sent;O\notify($o->get_id(),$supplier);oa_ok($sent===$before,'cancelled order not notified');
 $o=$make();update_post_meta($supplier,'_sscn_supply_users',[]);O\notify($o->get_id(),$supplier);oa_ok($sent===$before,'revoked supplier membership stops queued notice');update_post_meta($supplier,'_sscn_supply_users',[$uid]);
 $o=$make();$o->set_date_paid(time()-3600);$o->save();O\notify($o->get_id(),$supplier);oa_ok($sent===$before,'old paid orders not backfilled');
 $follows=false;$o=$make();O\notify($o->get_id(),$supplier);oa_ok($sent===$before&&O\ledger(wc_get_order($o->get_id()))[$key]['status']==='not_following','nonfollowers not sent templates');
 $follows=true;O\set_preference($supplier,$uid,false);oa_ok(O\recipients($supplier)===[],'supplier may stop reminders');
 echo "All official-account integration checks passed; no real messages sent.\n";
}finally{
 file_put_contents($path,$raw);wp_set_current_user($staff);
 foreach($orders as $id){wp_clear_scheduled_hook('sscn_supply_wechat',[$id,$supplier]);wp_clear_scheduled_hook('sscn_supply_sms',[$id,$supplier]);$o=wc_get_order($id);if($o)$o->delete(true);}
 foreach($products as $p)$p->delete(true);if($supplier)wp_delete_post($supplier,true);
 require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $uid)wp_delete_user($uid);
 foreach($old as $key=>$value){if($value===null)delete_option($key);else update_option($key,$value,false);}
 foreach($transients as $key){delete_transient($key);delete_transient($key.'_event');}
 delete_transient('sscn_oa_token_'.hash('sha256','wx-fixture-oa'));delete_transient('sscn_oa_follow_'.hash('sha256','wx-fixture-oa'.'o_fixture_member'));
}
