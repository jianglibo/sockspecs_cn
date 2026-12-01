<?php
/** Service-account capture; authenticated message -> bounded async draft -> owner-only POST commit. */
namespace SockSpecsCN\FoodChat;
use SockSpecsCN\FoodTool as F;
use SockSpecsCN\Official as O;
use SockSpecsCN\Commerce as C;
use SockSpecsCN\Auth as A;
use SockSpecsCN\Supply as S;
defined('ABSPATH') || exit;
function table(): string { global $wpdb; return $wpdb->prefix.'sscn_food_chat'; }
function install(): void {
    if (!C\domestic_site() || get_option('sscn_food_chat_schema')==='1') return;
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
    dbDelta('CREATE TABLE '.table()." (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        message_key char(64) NOT NULL,
        link_key char(64) NOT NULL,
        user_id bigint unsigned NOT NULL DEFAULT 0,
        sender varchar(128) NOT NULL,
        payload longtext NULL,
        status varchar(20) NOT NULL DEFAULT 'queued',
        result longtext NULL,
        saved_date varchar(10) NOT NULL DEFAULT '',
        revision int unsigned NOT NULL DEFAULT 0,
        created_at bigint unsigned NOT NULL,
        notified tinyint NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY message_key (message_key),
        UNIQUE KEY link_key (link_key),
        KEY owner (user_id,created_at),
        KEY pending (status,created_at)
    ) ENGINE=InnoDB ".$wpdb->get_charset_collate().';');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',table()))===table()) update_option('sscn_food_chat_schema','1',false);
}
add_action('init',__NAMESPACE__.'\\install');
function owner(string $sender): int {
    $app=O\config()['app_id'];
    $ids=array_map('intval',get_users(['meta_key'=>C\identity_key($app),'meta_value'=>$sender,'fields'=>'ID','number'=>2]));
    $id=A\owner(A\wx_provider($app),$sender); if($id)$ids[]=$id;
    $ids=array_values(array_unique($ids));
    if(count($ids)!==1 || !get_userdata($ids[0]) || get_user_meta($ids[0],'_sscn_merged_into',true))return 0;
    return $ids[0];
}
function enqueue(array $m): void {
    if (!C\domestic_site() || !in_array($m['MsgType']??'', ['text','image','voice','video','shortvideo'],true)) return;
    $sender=$m['FromUserName']??'';$msg=$m['MsgId']??'';
    if(!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$sender)||!preg_match('/^[0-9]{1,30}$/D',$msg))return;
    global $wpdb;$t=table();$key=hash('sha256',O\config()['app_id'].':'.$msg);
    S\with_lock('food-chat-queue',static function()use($wpdb,$t,$key,$sender,$m):void{
        $old=$wpdb->get_row($wpdb->prepare("SELECT id,status FROM $t WHERE message_key=%s",$key),ARRAY_A);
        if($old){if($old['status']==='queued')schedule((int)$old['id']);return;}
        // Queue limits apply even before a sender has linked an account.
        $n=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE sender=%s AND created_at>%d",$sender,time()-60));
        if($n>=5)return;
        $n=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE created_at>%d",time()-86400));
        if($n>=2000)return;
        $payload=array_intersect_key($m,array_flip(['MsgType','Content','MediaId','Recognition','CreateTime']));
        if(!$wpdb->insert($t,['message_key'=>$key,'link_key'=>bin2hex(random_bytes(32)),'user_id'=>owner($sender),'sender'=>$sender,'payload'=>wp_json_encode($payload),'created_at'=>time()]))throw new \RuntimeException('Message queue unavailable');
        schedule((int)$wpdb->insert_id);
    });
}
function schedule(int $id): void {
    if(function_exists('as_enqueue_async_action')){
        as_enqueue_async_action('sscn_food_chat_process',[$id],'sscn-food-chat',true);
        // Incoming WeChat callbacks are not wp-admin requests, so AS's normal shutdown kick does not run.
        if(wp_get_environment_type()!=='local'&&!has_action('shutdown',__NAMESPACE__.'\\kick'))add_action('shutdown',__NAMESPACE__.'\\kick');
    }
    else if(!wp_next_scheduled('sscn_food_chat_process',[$id]))wp_schedule_single_event(time()+1,'sscn_food_chat_process',[$id]);
}
function kick(): void {
    if(!class_exists('ActionScheduler_AsyncRequest_QueueRunner'))return;
    try{(new \ActionScheduler_AsyncRequest_QueueRunner(\ActionScheduler::store()))->maybe_dispatch();}
    catch(\Throwable $e){if(function_exists('wc_get_logger'))wc_get_logger()->warning('Food chat async dispatch deferred to cron',['source'=>'sscn-food-chat']);}
}
function link(array $row,string $action): string {return add_query_arg(['food_chat'=>$row['link_key'],'chat_action'=>$action],F\url());}
function anchor(string $url,string $label): string {return '<a href="'.esc_url($url).'">'.esc_html($label).'</a>';}
function reply(array $row,string $text): void {
    global $wpdb;
    // Claim before sending. An uncertain HTTP result must not send duplicate notifications.
    if(!$wpdb->query($wpdb->prepare('UPDATE '.table().' SET notified=1 WHERE id=%d AND notified=0',$row['id'])))return;
    $r=O\api('message/custom/send',['touser'=>$row['sender'],'msgtype'=>'text','text'=>['content'=>$text]]);
    if(!empty($r['errcode']))throw new \RuntimeException('WeChat reply rejected: '.(int)$r['errcode']);
}
function request_id(array $row,string $stage): string {
    $h=hash('sha256',$row['message_key'].':'.$stage);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);
}
function estimate(array $row,string $kind,string $text='',string $media=''): array {
    $r=new \WP_REST_Request('POST');$r->set_header('Content-Type','application/json');
    $r->set_body(wp_json_encode(['requestId'=>request_id($row,$kind),'kind'=>$kind,'text'=>$text,'media'=>$media]));
    $result=F\ai_endpoint($r);if(is_wp_error($result))throw new \RuntimeException($result->get_error_message());return $result->get_data();
}
/** Download only authenticated media IDs from WeChat, never a user-provided URL. */
function media(string $id,string $kind): string {
    if(!preg_match('/^[A-Za-z0-9_-]{1,256}$/D',$id))throw new \RuntimeException('媒体编号无效，请重新发送。');
    $r=wp_remote_get('https://api.weixin.qq.com/cgi-bin/media/get?access_token='.rawurlencode(O\access_token()).'&media_id='.rawurlencode($id),['timeout'=>20,'redirection'=>0,'limit_response_size'=>10000001]);
    if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)throw new \RuntimeException('暂时无法读取媒体，请稍后重发。');
    $bytes=wp_remote_retrieve_body($r);
    if(strlen($bytes)>10000000||strlen($bytes)<10)throw new \RuntimeException('文件过大或已失效。');
    $src=wp_tempnam('food-chat');$out=$src.'.'.($kind==='image'?'jpg':'wav');
    try{
        file_put_contents($src,$bytes);
        if($kind==='image'){
            $info=@getimagesizefromstring($bytes);
            if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||$info[0]*$info[1]>24000000)throw new \RuntimeException('请发送普通照片，或缩小图片后再试。');
            $editor=wp_get_image_editor($src);if(is_wp_error($editor))throw new \RuntimeException('图片无法读取。');
            $editor->resize(1280,1280,false);$editor->set_quality(82);$saved=$editor->save($out,'image/jpeg');
            if(is_wp_error($saved))throw new \RuntimeException('图片转换失败。');
            return 'data:image/jpeg;base64,'.base64_encode(file_get_contents($out));
        }
        if(!is_executable('/usr/bin/ffmpeg')||!function_exists('proc_open'))throw new \RuntimeException('暂时无法转换语音，请使用文字或打开饮食页面录音。');
        $format=str_starts_with($bytes,"#!AMR\n")||str_starts_with($bytes,"#!AMR-WB\n")?'amr':(str_starts_with($bytes,'OggS')?'ogg':'');
        if(!$format)throw new \RuntimeException('此语音格式暂不支持，请发送文字或在饮食页面录音。');
        $proc=proc_open(['/usr/bin/timeout','12','/usr/bin/ffmpeg','-nostdin','-v','error','-protocol_whitelist','file,pipe','-f',$format,'-i',$src,'-t','61','-ac','1','-ar','16000','-f','s16le','pipe:1'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
        if(!is_resource($proc))throw new \RuntimeException('无法读取录音。');
        $pcm=stream_get_contents($pipes[1],1952001);fclose($pipes[1]);$exit=proc_close($proc);
        if($exit!==0||strlen($pcm)<3200||strlen($pcm)>1920000)throw new \RuntimeException('请发送不超过60秒的语音。');
        $wav='RIFF'.pack('V',36+strlen($pcm)).'WAVEfmt '.pack('VvvVVvv',16,1,1,16000,32000,2,16).'data'.pack('V',strlen($pcm)).$pcm;
        return 'data:audio/wav;base64,'.base64_encode($wav);
    }finally{@unlink($src);@unlink($out);}
}
function process(int $id): void {
    global $wpdb;$t=table();$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",$id),ARRAY_A);
    if(!$row||$row['status']!=='queued')return;
    if(!$wpdb->query($wpdb->prepare("UPDATE $t SET status='processing' WHERE id=%d AND status='queued'",$id)))return;
    $previous=get_current_user_id();
    try{
        if((int)$row['created_at']<time()-3600)throw new \RuntimeException('这条消息已过期，请重新发送。');
        $uid=owner($row['sender']);
        if(!$uid||(int)$row['user_id']!==$uid){
            $text='这里可以记录饮食。请先'.anchor(home_url('/?sscn_menu=food'),'打开饮食记录并登录').'，再发送吃了什么。AI 识别使用账户中的 AI 额度。';
            $wpdb->update($t,['status'=>'error'],['id'=>$id]);reply($row,$text);return;
        }
        wp_set_current_user($uid);$m=json_decode($row['payload'],true);$kind=$m['MsgType'];$text=trim($m['Content']??'');
        if(in_array($text,['帮助','菜单','打开记录','今天吃了什么','今天吃了多少'],true)){
            $wpdb->update($t,['status'=>'error'],['id'=>$id]);reply($row,'发送吃了什么的文字、语音或照片，识别后点击确定或修改。'."\n".anchor(home_url('/?sscn_menu=food'),'查看饮食记录').'（AI 识别使用账户额度）');return;
        }
        if(in_array($kind,['video','shortvideo'],true))throw new \RuntimeException('暂不识别视频，请发送文字、语音或食物照片。');
        if($kind==='voice'){
            $text=trim($m['Recognition']??'');
            if($text==='')$text=estimate($row,'audio','',media($m['MediaId']??'','audio'))['text']??'';
            $kind='text';
        }
        $result=estimate($row,$kind,$text,$kind==='image'?media($m['MediaId']??'','image'):'');
        if(empty($result['items']))throw new \RuntimeException($result['message']?:'没有识别出食物，请说明吃了什么和大约的份量。');
        $timestamp=(int)($m['CreateTime']??$row['created_at']);
        if(abs($timestamp-(int)$row['created_at'])>3600)$timestamp=(int)$row['created_at'];
        $result['timestamp']=$timestamp;
        if($wpdb->update($t,['status'=>'ready','result'=>wp_json_encode($result)],['id'=>$id])===false)throw new \RuntimeException('识别结果未保存，请稍后再试。');
        $lines=[];$kcal=0;$protein=0;$unknown=false;
        foreach($result['items'] as $e){$lines[]=mb_substr($e['name'].' '.$e['amount'],0,65);$kcal+=$e['kcal'];if($e['protein']===null)$unknown=true;else $protein+=$e['protein'];}
        $summary=implode("\n",$lines)."\n合计约 ".round($kcal).' 千卡，蛋白质 '.($unknown?'待补充':round($protein,1).' 克')."\n";
        reply($row,$summary.anchor(link($row,'confirm'),'确定记录').'　'.anchor(link($row,'edit'),'修改')."\n尚未保存；份量为估计，请核对。链接24小时内有效。");
    }catch(\Throwable $e){
        // Never repeat a paid AI call after an uncertain provider response or worker crash.
        $wpdb->query($wpdb->prepare("UPDATE $t SET status='error' WHERE id=%d AND status='processing'",$id));
        try{reply($row,mb_substr($e->getMessage(),0,220)."\n".anchor(home_url('/?sscn_menu=food'),'打开饮食记录'));}catch(\Throwable $ignored){}
        if(function_exists('wc_get_logger'))wc_get_logger()->warning('Food chat #'.$id.' processing/reply failed',['source'=>'sscn-food-chat']);
    }finally{$wpdb->update($t,['payload'=>null],['id'=>$id]);wp_set_current_user($previous);}
}
add_action('sscn_food_chat_process',__NAMESPACE__.'\\process');
function get_row(string $key): array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \InvalidArgumentException('链接无效。');
    global $wpdb;$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.table().' WHERE link_key=%s AND user_id=%d',$key,get_current_user_id()),ARRAY_A);
    if(!$row||(int)$row['created_at']<time()-DAY_IN_SECONDS)throw new \InvalidArgumentException('链接已过期或不属于当前账户，请从服务号重新发送。');
    if(!in_array($row['status'],['ready','complete'],true))throw new \InvalidArgumentException('这条识别结果尚未就绪。');
    return $row;
}
function view(array $row,int $offset): array {
    if($offset < -840 || $offset > 720)throw new \InvalidArgumentException('时区无效。');
    $result=json_decode($row['result'],true);if(!is_array($result))throw new \InvalidArgumentException('识别结果已过期。');
    $date=$row['saved_date']?:gmdate('Y-m-d',$result['timestamp']-$offset*60);
    if($row['status']==='complete'){
        $map=array_column(F\diary_day(F\diary(),$date)['entries'],null,'id');$items=[];
        foreach($result['items'] as $e)if(isset($map[$e['id']])){
            $item=$map[$e['id']];
            if(($item['source']??'')==='reference'){
                $food=F\catalog_food($item['foodId']);
                if(!$food)foreach(F\library()['foods'] as $f)if($f['id']===$item['foodId']){$food=$f;break;}
                if($food){$item['food']=$food;$item['basis']='database';}
                else $item['source']='manual';
            }
            $items[]=$item;
        }
        // Edited entries are loaded from the diary, never from stale model output.
        $result['items']=$items;
    }else foreach($result['items'] as &$e){$e['time']=gmdate('H:i',$result['timestamp']-$offset*60);$e['aiNote']=$e['note']??'';}unset($e);
    return ['status'=>$row['status'],'revision'=>(int)$row['revision'],'date'=>$date,'result'=>$result];
}
function endpoint(\WP_REST_Request $r) {
    try{
        $key=(string)$r->get_param('key');$rawOffset=$r->get_param('offset');$offset=filter_var($rawOffset,FILTER_VALIDATE_INT);
        if($offset===false||$rawOffset===null)throw new \InvalidArgumentException('时区无效。');
        if($r->get_method()==='GET')$out=view(get_row($key),$offset);
        else{
            if(strlen($r->get_body())>20000)throw new \InvalidArgumentException('提交内容过大。');
            $in=$r->get_json_params();
            $out=S\with_lock('food-diary-'.get_current_user_id(),static function()use($key,$offset,$in){
                global $wpdb;wp_cache_delete(get_current_user_id(),'user_meta');$row=get_row($key);$v=view($row,$offset);
                if(($in['action']??'')==='confirm'&&$row['status']==='complete')return $v;
                if((int)$row['revision']!==($in['revision']??null))return new \WP_Error('chat_conflict','这条记录已修改，请刷新后再试。',['status'=>409]);
                if(!in_array($in['action']??'',['confirm','edit'],true))throw new \InvalidArgumentException('操作无效。');
                $entries=$in['action']==='confirm'?$v['result']['items']:($in['entries']??[]);
                if(!is_array($entries)||!array_is_list($entries)||count($entries)>12)throw new \InvalidArgumentException('食物列表无效。');
                $allowed=array_column($v['result']['items'],'id');$ids=array_column($entries,'id');
                if(!$entries||count($ids)!==count(array_unique($ids))||array_diff($ids,$allowed))throw new \InvalidArgumentException('请检查食物记录。');
                $old=F\diary();
                if(($in['diaryRevision']??null)!==$old['revision'])return new \WP_Error('chat_diary_conflict','饮食记录已在其他页面更新，请刷新后重试。',['status'=>409]);
                if($row['status']==='complete')foreach(array_diff($allowed,$ids) as $remove)$old=F\change_diary($old,['action'=>'entry_delete','date'=>$v['date'],'offset'=>$offset,'id'=>$remove]);
                $new=F\change_diary($old,['action'=>'entries_save','date'=>$v['date'],'offset'=>$offset,'entries'=>$entries]);
                // One DB transaction keeps idempotency state and user diary in agreement on failures.
                $wpdb->query('START TRANSACTION');
                try{
                    if(!update_user_meta(get_current_user_id(),F\DIARY_META,$new))throw new \RuntimeException('Diary save failed');
                    $result=$v['result'];$result['items']=$entries;
                    if($wpdb->update(table(),['status'=>'complete','saved_date'=>$v['date'],'result'=>wp_json_encode($result),'revision'=>(int)$row['revision']+1],['id'=>$row['id']])===false)throw new \RuntimeException('Draft save failed');
                    if($wpdb->query('COMMIT')===false)throw new \RuntimeException('Commit failed');
                }catch(\Throwable $e){$wpdb->query('ROLLBACK');wp_cache_delete(get_current_user_id(),'user_meta');throw $e;}
                return view(get_row($key),$offset);
            });
        }
        if(is_wp_error($out))return $out;$res=new \WP_REST_Response($out);$res->header('Cache-Control','private, no-store');return $res;
    }catch(\InvalidArgumentException $e){return new \WP_Error('chat_invalid',$e->getMessage(),['status'=>400]);}
    catch(\Throwable $e){return new \WP_Error('chat_failed','暂时无法保存，请刷新后重试，不会重复添加。',['status'=>500]);}
}
add_action('rest_api_init',static function():void{register_rest_route('sscn/v1','/food-chat',['methods'=>['GET','POST'],'permission_callback'=>static fn()=>C\domestic_site()&&is_user_logged_in()&&wp_verify_nonce($_SERVER['HTTP_X_WP_NONCE']??'','wp_rest'),'callback'=>__NAMESPACE__.'\\endpoint']);});
function destination(string $url): bool {return (bool)preg_match('~^'.preg_quote(F\url(),'~').'\?food_chat=[a-f0-9]{64}&chat_action=(?:confirm|edit)$~D',$url);}
// OAuth only authenticates; opening/previewing a link never saves a draft.
add_action('template_redirect',static function():void{
    if(!isset($_GET['food_chat'])||rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/')!=='/cal')return;
    nocache_headers();header('Referrer-Policy: no-referrer');
    if(!is_user_logged_in()&&C\in_wechat()&&C\login_ready('official')){
        $key=is_string($_GET['food_chat'])?$_GET['food_chat']:'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))return;
        $next=add_query_arg(['food_chat'=>$key,'chat_action'=>($_GET['chat_action']??'')==='confirm'?'confirm':'edit'],F\url());
        wp_safe_redirect(C\login_url($next,'login'));exit;
    }
},-11);
add_action('sscn_food_ai_cleanup',static function():void{global $wpdb;$t=table();$wpdb->query($wpdb->prepare("DELETE FROM $t WHERE created_at<%d",time()-DAY_IN_SECONDS));});
add_action('delete_user',static function(int $id):void{global $wpdb;$wpdb->delete(table(),['user_id'=>$id]);});

add_filter('wp_privacy_personal_data_exporters',static function(array $list):array{
    $list['sscn-food-chat']=['exporter_friendly_name'=>'服务号待确认饮食','callback'=>static function($email,$page=1):array{
        global $wpdb;$user=get_user_by('email',$email);$rows=$user?$wpdb->get_results($wpdb->prepare('SELECT status,result,created_at FROM '.table().' WHERE user_id=%d',$user->ID),ARRAY_A):[];
        return ['data'=>$rows?[['group_id'=>'sscn-food-chat','group_label'=>'服务号待确认饮食','item_id'=>'food-chat','data'=>[['name'=>'待确认记录','value'=>wp_json_encode($rows,JSON_UNESCAPED_UNICODE)]]]]:[],'done'=>true];
    }];return $list;
});
add_filter('wp_privacy_personal_data_erasers',static function(array $list):array{
    $list['sscn-food-chat']=['eraser_friendly_name'=>'服务号待确认饮食','callback'=>static function($email,$page=1):array{
        global $wpdb;$user=get_user_by('email',$email);$n=$user?$wpdb->delete(table(),['user_id'=>$user->ID]):0;
        return ['items_removed'=>(bool)$n,'items_retained'=>false,'messages'=>[],'done'=>true];
    }];return $list;
});
