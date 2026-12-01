<?php
/** Local WP integration checks; generated identities only, no provider calls. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || home_url() !== 'http://127.0.0.1:8089') { throw new RuntimeException('Local domestic test only'); }
use function SockSpecsCN\Commerce\resolve_customer;
use function SockSpecsCN\Commerce\consume_state;
use function SockSpecsCN\Commerce\safe_next;
use function SockSpecsCN\Commerce\login_button;
use function SockSpecsCN\Commerce\exchange_identity;
function ct_check($ok, $m) { if (!$ok) { throw new RuntimeException($m); } }
function ct_reject($f, $m) { try { $f(); } catch (Throwable $e) { return; } throw new RuntimeException($m); }
$users=[]; $app='test-' . bin2hex(random_bytes(10));
$network_guard=static function () { throw new RuntimeException('External HTTP forbidden in integration test'); };
add_filter('pre_http_request',$network_guard,99);
try {
    ct_check(!SockSpecsCN\Commerce\live_ready(), 'Must be disabled');
    wp_set_current_user(0);
    ob_start(); login_button(); $button=ob_get_clean();
    ct_check(str_contains($button, 'disabled') && str_contains($button, '暂未开放') && !str_contains($button, 'href='), 'Disabled login must show a non-actionable placeholder');
    foreach (['sscn_wechat','sscn_alipay'] as $method) { ct_check(!WC()->payment_gateways()->payment_gateways()[$method]->is_available(), 'Gateway visible without release approval'); }
    $id=resolve_customer($app,'test-openid');$users[]=$id;
    ct_check(resolve_customer($app,'test-openid')===$id,'Duplicate customer');
    ct_check(get_userdata($id)->roles===['customer'],'Wrong privilege');
    $other=resolve_customer($app,'other-openid');$users[]=$other;
    ct_reject(fn()=>resolve_customer($app,'test-openid',$other),'Binding collision accepted');
    ct_reject(fn()=>resolve_customer($app,'replacement',$id),'Identity replacement accepted');
    ct_reject(fn()=>resolve_customer($app,'admin-openid',get_user_by('login','sockspecs_cn')->ID),'Privileged binding accepted');
    $web=resolve_customer($app.'-website','test-openid');$users[]=$web;
    ct_check($web!==$id,'Cross-app identity merged');
    $state=bin2hex(random_bytes(32));$cookie=bin2hex(random_bytes(32));$key='sscn_oauth_'.hash('sha256',$state);
    set_transient($key,['browser'=>hash('sha256',$cookie),'expires'=>time()+300,'kind'=>'official'],300);
    ct_reject(fn()=>consume_state($state,str_repeat('0',64)),'Wrong browser accepted');
    ct_check(consume_state($state,$cookie)['kind']==='official','Valid state failed');
    ct_reject(fn()=>consume_state($state,$cookie),'Replay accepted');
    set_transient($key,['browser'=>hash('sha256',$cookie),'expires'=>time()-1],300);
    ct_reject(fn()=>consume_state($state,$cookie),'Expired state accepted');delete_transient($key);
    ct_check(wp_parse_url(safe_next('https://evil.example/'),PHP_URL_HOST)==='127.0.0.1','Open redirect');
    foreach ([SockSpecsCN\Auth\binding_url(), home_url('/supplier?order=12&supplier=34'), home_url('/?page_id=8&test=a%26b#section')] as $next) {
        parse_str(wp_parse_url(SockSpecsCN\Commerce\login_url($next, 'reauth'), PHP_URL_QUERY), $query);
        ct_check($query['next'] === $next && count($query) === 4, 'Nested return URL lost query parameters or fragment');
    }
    parse_str(wp_parse_url(SockSpecsCN\Commerce\login_url('https://evil.example/', 'reauth'), PHP_URL_QUERY), $query);
    ct_check($query['next'] === wc_get_page_permalink('myaccount'), 'Encoded return URL bypasses same-host validation');
    foreach (['reauth', 'bind'] as $purpose) ct_check(SockSpecsCN\Commerce\oauth_destination(['bind'=>$id, 'purpose'=>$purpose, 'next'=>wc_get_page_permalink('myaccount')])===SockSpecsCN\Auth\binding_url(), 'Old truncated callback state did not return to binding page');
    ct_check(SockSpecsCN\Commerce\oauth_destination(['bind'=>0,'next'=>wc_get_checkout_url()])===wc_get_checkout_url(), 'Checkout return changed');
    ct_check(SockSpecsCN\Commerce\oauth_destination(['bind'=>0,'next'=>''])===SockSpecsCN\Auth\catalog_url(), 'Ordinary sign-in destination changed');
    echo "PASS: nested return URLs, old binding states, checkout and normal login destinations.\n";

    remove_filter('pre_http_request',$network_guard,99);
    $mock=static fn()=>['headers'=>[],'body'=>json_encode(['access_token'=>'ephemeral','openid'=>'verified-openid']),'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[]];
    add_filter('pre_http_request',$mock,99);
    ct_check(exchange_identity('code',['app_id'=>'fake','secret'=>'fake'])===['openid'=>'verified-openid','unionid'=>null,'status'=>'not_returned'],'OAuth exchange');
    remove_filter('pre_http_request',$mock,99);
    $mock=static fn()=>['headers'=>[],'body'=>'{"errcode":40029}','response'=>['code'=>200,'message'=>'OK'],'cookies'=>[]];
    add_filter('pre_http_request',$mock,99);ct_reject(fn()=>exchange_identity('bad',['app_id'=>'fake','secret'=>'fake']),'Rejected OAuth accepted');remove_filter('pre_http_request',$mock,99);
    $response = static fn($data) => ['headers'=>[],'body'=>json_encode($data),'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[]];
    foreach ([
        [['access_token'=>'ephemeral','openid'=>'test-openid','unionid'=>'same-union'], null, 'same-union','token_response',1],
        [['access_token'=>'ephemeral','openid'=>'test-openid','scope'=>'snsapi_login'], ['openid'=>'test-openid','unionid'=>'same-union'],'same-union','userinfo_response',2],
        [['access_token'=>'ephemeral','openid'=>'test-openid','scope'=>'snsapi_base'], null,null,'not_returned',1],
        [['access_token'=>'ephemeral','openid'=>'test-openid','scope'=>'snsapi_login'], ['openid'=>'wrong-user','unionid'=>'wrong-union'],null,'userinfo_unavailable',2],
        [['access_token'=>'ephemeral','openid'=>'test-openid','scope'=>'snsapi_userinfo'], ['errcode'=>40003],null,'userinfo_unavailable',2],
        [['access_token'=>'ephemeral','openid'=>'test-openid','unionid'=>['bad']], null,null,'invalid_unionid',1],
    ] as [$token,$profile,$union,$status,$count]) {
        $calls=0;
        $mock=static function($pre,$args,$url) use (&$calls,$token,$profile,$response) {
            ++$calls;
            ct_check(str_starts_with($url,'https://api.weixin.qq.com/sns/'),'Unexpected OAuth host');
            return $response(str_contains($url,'/sns/userinfo?') ? $profile : $token);
        };
        add_filter('pre_http_request',$mock,99,3);
        try { $identity=exchange_identity('code',['app_id'=>$app,'secret'=>'fake']); }
        finally { remove_filter('pre_http_request',$mock,99); }
        ct_check($identity['unionid']===$union && $identity['status']===$status && $calls===$count,'Union observation result');
        SockSpecsCN\Commerce\record_union_observation($id,$app,$identity);
        $saved=get_user_meta($id,'_sscn_wechat_union_observation_'.hash('sha256',$app),true);
        ct_check($saved['unionid']===$union && !str_contains(json_encode($saved),'ephemeral'),'Union persistence leaked token or stale identity');
        ct_reject(fn()=>SockSpecsCN\Commerce\record_union_observation($other,$app,$identity),'Unrelated account observation allowed');
    }
    $identity=['openid'=>'test-openid','unionid'=>'shared-union','status'=>'token_response'];
    SockSpecsCN\Commerce\record_union_observation($id,$app,$identity);
    SockSpecsCN\Commerce\record_union_observation($web,$app.'-website',$identity);
    ct_check(resolve_customer($app,'test-openid')===$id && resolve_customer($app.'-website','test-openid')===$web,'Union observation merged accounts');
    echo "PASS: UnionID token/profile capture, missing/invalid/mismatched results, private per-app storage, no token retention or account merging.\n";
    ct_check(SockSpecsCN\Commerce\login_scope('official')==='snsapi_userinfo' && SockSpecsCN\Commerce\login_scope('website')==='snsapi_login','Wrong login scopes');
    $union='union-'.bin2hex(random_bytes(12));
    $first=SockSpecsCN\Auth\wechat_customer($app.'-unified-web','web-openid',0,'login',$union,true);$users[]=$first;
    $second=SockSpecsCN\Auth\wechat_customer($app.'-unified-official','official-openid',0,'login',$union,true);
    ct_check($first===$second && SockSpecsCN\Auth\owner('wx_union',$union)===$first,'Cross-app UnionID created a second customer');
    ct_check(count(SockSpecsCN\Auth\wx_bindings($first))===2,'App OpenIDs not retained');
    ct_reject(fn()=>SockSpecsCN\Auth\wechat_customer($app,'other-openid',0,'login',$union,true),'Existing distinct accounts were merged');
    ct_reject(fn()=>SockSpecsCN\Auth\wechat_customer($app.'-unified-web','web-openid',0,'login','different-union',true),'UnionID silently replaced');
    ct_reject(fn()=>SockSpecsCN\Auth\wechat_customer($app.'-unified-web','other-openid',0,'login',$union,true),'App binding silently replaced');
    ct_reject(fn()=>SockSpecsCN\Auth\wechat_customer($app.'-unified-official','official-openid',$other,'bind',$union,true),'UnionID allowed account takeover');
    $before=count_users()['total_users'];
    ct_reject(fn()=>SockSpecsCN\Auth\wechat_customer($app.'-missing','missing',0,'login','',true),'Missing UnionID created duplicate-prone account');
    ct_check(count_users()['total_users']===$before,'Missing UnionID left orphan user');
    ct_check(SockSpecsCN\Auth\wechat_customer($app.'-unified-web','web-openid',0,'login','',true)===$first,'Known OpenID stopped working');
    global $wpdb;
    $suppressed=$wpdb->suppress_errors(true);
    $inserted=$wpdb->insert(SockSpecsCN\Auth\table(),['user_id'=>$other,'provider'=>'wx_union','subject_hash'=>hash('sha256',$union),'subject_value'=>$union,'verified_at'=>gmdate('Y-m-d H:i:s')]);
    $wpdb->suppress_errors($suppressed);
    ct_check($inserted===false,'Database did not enforce unique UnionID');
    // Removing the final WeChat login must remove the UnionID login identity too.
    wp_update_user(['ID'=>$first,'user_email'=>'union-'.bin2hex(random_bytes(8)).'@example.invalid']);
    wp_set_current_user($first);$_COOKIE[LOGGED_IN_COOKIE]=wp_generate_auth_cookie($first,time()+3600,'logged_in');SockSpecsCN\Auth\mark_recent($first);
    SockSpecsCN\Auth\unlink(SockSpecsCN\Auth\wx_provider($app.'-unified-web'));
    ct_check(SockSpecsCN\Auth\owner('wx_union',$union)===$first,'Unlink removed still-used UnionID');
    SockSpecsCN\Auth\mark_recent($first);
    SockSpecsCN\Auth\unlink(SockSpecsCN\Auth\wx_provider($app.'-unified-official'));
    ct_check(SockSpecsCN\Auth\owner('wx_union',$union)===0,'Final unlink retained hidden login identity');
    wp_set_current_user(0);unset($_COOKIE[LOGGED_IN_COOKIE]);
    echo "PASS: unique UnionID database index, cross-app reuse, conflicts, missing identity, binding protection and final unlink.\n";
    echo "PASS: disabled gates, customer creation/reuse, privilege and binding protection, app isolation, browser-bound state, expiry/replay, redirects, mocked OAuth.\n";
} finally {
    require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id){wp_delete_user($id);} remove_filter('pre_http_request',$network_guard,99);
}
