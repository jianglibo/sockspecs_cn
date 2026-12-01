<?php
/** JS-SDK signatures for the food tool only. Never exposes the account ticket/token. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
function voice_page_url($value): string {
    if(!is_string($value)||strlen($value)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$value))throw new \InvalidArgumentException('页面地址无效。');
    $u=wp_parse_url($value);$home=wp_parse_url(home_url('/'));
    if(!is_array($u)||isset($u['user'],$u['pass'])||isset($u['user'])||isset($u['pass'])||isset($u['fragment'])||($u['scheme']??'')!==($home['scheme']??'')||strtolower($u['host']??'')!==strtolower($home['host']??'')||($u['port']??null)!==($home['port']??null)||!in_array($u['path']??'',['/cal','/cal/'],true))throw new \InvalidArgumentException('仅支持本站饮食记录页面。');
    return $value; // Preserve query order and escaping: WeChat signs the exact URL without hash.
}
function voice_signature(string $ticket,string $nonce,int $timestamp,string $url): string {
    return sha1('jsapi_ticket='.$ticket.'&noncestr='.$nonce.'&timestamp='.$timestamp.'&url='.$url);
}
function voice_ticket(): string {
    $key='sscn_food_jsapi_'.hash('sha256',\SockSpecsCN\Official\config()['app_id']);
    return \SockSpecsCN\Supply\with_lock('food-jsapi-ticket',static function()use($key):string{
        $ticket=get_transient($key);if(is_string($ticket)&&$ticket!=='')return $ticket;
        $d=\SockSpecsCN\Official\api('ticket/getticket?type=jsapi');
        if(!empty($d['errcode'])||empty($d['ticket'])||!is_string($d['ticket']))throw new \RuntimeException('JS-SDK ticket unavailable');
        set_transient($key,$d['ticket'],max(60,min(7200,(int)($d['expires_in']??7200))-300));return $d['ticket'];
    });
}
function voice_config_endpoint(\WP_REST_Request $r) {
    try{
        $url=voice_page_url($r->get_param('url'));
        if(!\SockSpecsCN\Official\ready())return new \WP_Error('voice_unavailable','微信录音暂不可用，可以使用键盘语音输入。',['status'=>503]);
        $nonce=bin2hex(random_bytes(16));$time=time();
        $res=new \WP_REST_Response(['appId'=>\SockSpecsCN\Official\config()['app_id'],'timestamp'=>$time,'nonceStr'=>$nonce,'signature'=>voice_signature(voice_ticket(),$nonce,$time,$url)]);
        $res->header('Cache-Control','private, no-store');return $res;
    }catch(\InvalidArgumentException $e){return new \WP_Error('voice_url',$e->getMessage(),['status'=>400]);}
    catch(\Throwable $e){return new \WP_Error('voice_unavailable','微信录音准备失败，请稍后重试或使用键盘语音输入。',['status'=>503]);}
}
add_action('rest_api_init',static function():void {
    register_rest_route('sscn/v1','/food-wechat-config',['methods'=>'POST','permission_callback'=>static fn()=>\SockSpecsCN\Commerce\domestic_site()&&is_user_logged_in()&&wp_verify_nonce($_SERVER['HTTP_X_WP_NONCE']??'','wp_rest'),'callback'=>__NAMESPACE__.'\\voice_config_endpoint']);
});
