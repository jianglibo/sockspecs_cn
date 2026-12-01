<?php
use SockSpecsCN\FoodChat as H;
use SockSpecsCN\FoodTool as F;
use SockSpecsCN\Official as O;
use SockSpecsCN\Commerce as C;
if(!defined('WP_CLI')||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function chat_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
H\install();F\ai_install();F\wallet_install();$staff=get_current_user_id();$ids=[];$rows=[];$calls=0;$replies=[];$sender='chat_test_'.bin2hex(random_bytes(8));
add_filter('pre_wp_mail','__return_true',99);
add_filter('sscn_official_local_response',static function($old,$path,$body)use(&$replies){if($path==='stable_token')return ['access_token'=>'local-token','expires_in'=>7200];if(str_starts_with($path,'message/custom/send?')){$replies[]=$body;return ['errcode'=>0];}throw new RuntimeException('Unexpected official endpoint');},99,3);
add_filter('pre_http_request',static function($pre,$args,$url)use(&$calls){
 if(str_starts_with($url,'https://api.weixin.qq.com/cgi-bin/media/get?')){
  $im=imagecreatetruecolor(3000,40);ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);return ['headers'=>[],'response'=>['code'=>200,'message'=>'OK'],'body'=>$bytes];
 }
 if(!str_contains($url,'aliyuncs.com'))throw new RuntimeException('External network forbidden');$calls++;
 return ['headers'=>[],'response'=>['code'=>200,'message'=>'OK'],'body'=>wp_json_encode(['id'=>'test','usage'=>['prompt_tokens'=>100,'completion_tokens'=>20],'choices'=>[['message'=>['content'=>wp_json_encode(['items'=>[['sourceName'=>'鸡蛋','origin'=>str_contains($args['body'],'image_url')?'image':'text','name'=>'鸡蛋','amount'=>'两个','foodId'=>'171287','state'=>F\catalog_food('171287')['state'],'grams'=>100,'kcal'=>143,'protein'=>12.6,'basis'=>'estimate','note'=>'约100克']],'message'=>'请核对份量'])]]]])];
},99,3);
try{
 foreach(['a','b'] as $n){$uid=wp_insert_user(['user_login'=>'food_chat_'.$n.'_'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'customer','user_email'=>'chat-'.$n.'-'.bin2hex(random_bytes(4)).'@example.invalid']);if(is_wp_error($uid))throw new RuntimeException('fixture failed');$ids[]=$uid;}
 update_user_meta($ids[0],C\identity_key(O\config()['app_id']),$sender);
 chat_ok(H\owner($sender)===$ids[0],'official openid maps only to existing user');
 $m=['ToUserName'=>O\config()['original_id'],'FromUserName'=>$sender,'MsgType'=>'text','MsgId'=>(string)random_int(100000000,999999999),'Content'=>'两个鸡蛋','CreateTime'=>(string)(time()-120)];
 O\handle_event($m);O\handle_event($m);
 global $wpdb;$t=H\table();$all=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE sender=%s",$sender),ARRAY_A);chat_ok(count($all)===1,'callback retries queue one job');$row=$all[0];$rows[]=(int)$row['id'];
 H\process((int)$row['id']);H\process((int)$row['id']);
 chat_ok($calls===1&&count($replies)===1,'one AI call and one reply for retries');
 chat_ok(str_contains($replies[0]['text']['content'],'确定记录')&&str_contains($replies[0]['text']['content'],'修改'),'two actionable links');
 chat_ok($wpdb->get_var($wpdb->prepare("SELECT payload FROM $t WHERE id=%d",$row['id']))===null,'input removed after processing');
 wp_set_current_user($ids[0]);$_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest');$key=$row['link_key'];$server=rest_get_server();
 $call=static function($method,$in=[])use($server,$key){$r=new WP_REST_Request($method,'/sscn/v1/food-chat');$values=array_merge(['key'=>$key,'offset'=>0],$in);if($method==='GET')$r->set_query_params($values);else{$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($values));}return $server->dispatch($r);};
 $v=$call('GET')->get_data();chat_ok($v['status']==='ready'&&F\diary()['days']===[],'GET preview has no save side effect');
 $otherzone=$call('GET',['offset'=>-480])->get_data();chat_ok($otherzone['date']===gmdate('Y-m-d',(int)$m['CreateTime']+28800),'message time interpreted in browser timezone');
 chat_ok(C\oauth_destination(['next'=>H\link($row,'confirm')])===H\link($row,'confirm'),'OAuth retains exact draft action');
 chat_ok(!H\destination('https://evil.test/cal?food_chat='.$key.'&chat_action=confirm')&&!H\destination(H\link($row,'confirm').'&redirect=evil'),'foreign and extra-parameter return rejected');
 wp_set_current_user($ids[1]);$_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest');chat_ok($call('GET')->get_status()===400,'other account cannot read draft');chat_ok($call('POST',['action'=>'confirm','revision'=>0,'diaryRevision'=>0])->get_status()===400,'other account cannot save draft');
 wp_set_current_user(0);chat_ok($call('GET')->get_status()===401,'anonymous denied');wp_set_current_user($ids[0]);unset($_SERVER['HTTP_X_WP_NONCE']);chat_ok($call('POST')->get_status()===403,'missing nonce denied');$_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest');
 $saved=$call('POST',['action'=>'confirm','revision'=>0,'diaryRevision'=>0]);chat_ok($saved->get_status()===200,'confirmation saved');$v=$saved->get_data();$date=$v['date'];
 chat_ok(count(F\diary()['days'][$date]['entries'])===1,'one diary entry');
 $repeat=$call('POST',['action'=>'confirm','revision'=>0,'diaryRevision'=>0]);chat_ok($repeat->get_status()===200&&F\diary()['revision']===1,'repeat confirmation is read only');
 $entries=$v['result']['items'];$entries[0]['grams']=50;$edit=$call('POST',['action'=>'edit','revision'=>1,'diaryRevision'=>1,'entries'=>$entries]);chat_ok($edit->get_status()===200&&F\diary()['days'][$date]['entries'][0]['grams']==50,'edit same entry and recalculate reference nutrition');
 chat_ok($call('POST',['action'=>'edit','revision'=>1,'diaryRevision'=>2,'entries'=>$entries])->get_status()===409,'stale draft edit blocked');
 $entry=F\diary()['days'][$date]['entries'][0];$entry['grams']=75;update_user_meta($ids[0],F\DIARY_META,F\change_diary(F\diary(),['action'=>'entry_save','entry'=>$entry,'date'=>$date,'offset'=>0]));
 chat_ok($call('GET')->get_data()['result']['items'][0]['grams']==75,'reopen loads latest diary edit');
 chat_ok($call('POST',['action'=>'edit','revision'=>2,'diaryRevision'=>2,'entries'=>$entries])->get_status()===409,'concurrent diary edit blocked');
 // Deliberately fail the second write and verify transaction rolls back the diary too.
 $fail=static fn($sql)=>str_starts_with($sql,"UPDATE `$t` SET `status` = 'complete'")?'INVALID SQL FOR LOCAL ROLLBACK TEST':$sql;
 add_filter('query',$fail);$prev=$wpdb->suppress_errors(true);
 $bad=$call('POST',['action'=>'edit','revision'=>2,'diaryRevision'=>3,'entries'=>$entries]);
 remove_filter('query',$fail);$wpdb->suppress_errors($prev);wp_cache_delete($ids[0],'user_meta');
 chat_ok($bad->get_status()===500&&F\diary()['days'][$date]['entries'][0]['grams']==75,'failed draft write rolls back diary transaction');
 update_user_meta($ids[0],F\DIARY_META,F\change_diary(F\diary(),['action'=>'entry_delete','id'=>$entry['id'],'date'=>$date,'offset'=>0]));
 chat_ok($call('POST',['action'=>'confirm','revision'=>0,'diaryRevision'=>0])->get_status()===200&&F\diary()['days'][$date]['entries']===[],'old confirm does not resurrect deleted entry');
 chat_ok($call('GET')->get_data()['result']['items']===[],'deleted entries absent from edit form');
 $wpdb->update($t,['created_at'=>time()-90000],['id'=>$row['id']]);chat_ok($call('GET')->get_status()===400,'expired draft denied');
 $m['MsgId']=(string)random_int(100000000,999999999);$m['FromUserName']=$sender.'_unknown';H\enqueue($m);$unknown=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE sender=%s",$m['FromUserName']),ARRAY_A);$rows[]=(int)$unknown['id'];H\process((int)$unknown['id']);chat_ok($calls===1&&str_contains(end($replies)['text']['content'],'登录'),'unlinked sender gets login link without AI billing');
 $m['FromUserName']=$sender;$m['MsgId']=(string)random_int(100000000,999999999);$m['MsgType']='voice';$m['Recognition']='一杯牛奶';$m['MediaId']='local-voice';unset($m['Content']);
 H\enqueue($m);$voice=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE sender=%s ORDER BY id DESC LIMIT 1",$sender),ARRAY_A);$rows[]=(int)$voice['id'];H\process((int)$voice['id']);chat_ok($calls===2,'WeChat-provided transcription skips paid ASR');
 $m['MsgId']=(string)random_int(100000000,999999999);$m['MsgType']='image';$m['MediaId']='local-image';$m['PicUrl']='http://127.0.0.1/private';unset($m['Recognition']);
 H\enqueue($m);$pic=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE sender=%s ORDER BY id DESC LIMIT 1",$sender),ARRAY_A);$rows[]=(int)$pic['id'];H\process((int)$pic['id']);chat_ok($calls===3&&$wpdb->get_var($wpdb->prepare("SELECT status FROM $t WHERE id=%d",$pic['id']))==='ready','image fetched via official media ID, resized and analyzed');
 chat_ok(get_current_user_id()===$ids[0],'worker restores caller user');
 echo "All food chat integration tests passed. Provider replies and AI are mocked.\n";
}finally{
 foreach($rows as $id)if(function_exists('as_unschedule_all_actions'))as_unschedule_all_actions('sscn_food_chat_process',[$id],'sscn-food-chat');
 $wpdb->query($wpdb->prepare('DELETE FROM '.H\table().' WHERE sender LIKE %s',$wpdb->esc_like($sender).'%'));
 wp_set_current_user($staff);require_once ABSPATH.'wp-admin/includes/user.php';foreach($ids as $id)wp_delete_user($id);
}
