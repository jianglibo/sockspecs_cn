<?php
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
function wallet_gateways(): array {
    if(!WC()->session)WC()->initialize_session();
    $all=WC()->payment_gateways()->get_available_payment_gateways();$out=[];
    foreach(['sscn_wechat','sscn_alipay']as$id)if(isset($all[$id]))$out[]=['id'=>$id,'name'=>wp_strip_all_tags($all[$id]->get_title())];return $out;
}
function wallet_api(\WP_REST_Request $r) {
    try {
        if(!wallet_ready())throw new \RuntimeException('AI 余额暂不可用。');
        $uid=get_current_user_id();
        if($r->get_method()==='POST'){
            $in=$r->get_json_params();if(!is_array($in))throw new \InvalidArgumentException('充值请求无效。');
            foreach(['amount','requestId','method']as$k)if(!is_string($in[$k]??null))throw new \InvalidArgumentException('充值请求无效。');
            $available=wallet_gateways();if(!in_array($in['method'],array_column($available,'id'),true))throw new \InvalidArgumentException('当前浏览器暂不支持此支付方式。');
            $o=wallet_new_order($in['amount'],$in['requestId'],$in['method']);
            if($o->is_paid()){$response=['redirect'=>$o->get_checkout_order_received_url(),'order'=>$o->get_id()];}
            elseif(!$o->needs_payment())throw new \RuntimeException('这笔充值已关闭，请重新发起。');
            else{$g=WC()->payment_gateways()->payment_gateways()[$in['method']];$payment=$g->process_payment($o->get_id());
                if(($payment['result']??'')!=='success')throw new \RuntimeException('暂时无法发起支付，请在充值记录中继续付款。');$response=['redirect'=>$payment['redirect'],'order'=>$o->get_id()];}
        }else{
            $response=wallet_snapshot($uid);$response['gateways']=wallet_gateways();$response['pending']=[];
            foreach(wc_get_orders(['customer_id'=>$uid,'status'=>'pending','limit'=>5,'meta_key'=>'_sscn_ai_topup','meta_compare'=>'EXISTS','orderby'=>'date','order'=>'DESC'])as$o){
                if($o->get_date_paid())wallet_credit_order($o);
                if($o->needs_payment())$response['pending'][]=['id'=>$o->get_id(),'amount'=>$o->get_total(),'url'=>$o->get_checkout_payment_url(),'view'=>$o->get_view_order_url()];
            }
            foreach(wc_get_orders(['customer_id'=>$uid,'status'=>['processing','completed'],'limit'=>5,'meta_key'=>'_sscn_ai_topup','meta_compare'=>'EXISTS'])as$paid)wallet_credit_order($paid);
            $response=array_merge($response,wallet_snapshot($uid));
            $recent=absint($r->get_param('order'));
            if($recent){$o=wc_get_order($recent);if(!$o||!wallet_topup($o)||(int)$o->get_customer_id()!==$uid)throw new \RuntimeException('无法查看该充值订单。',403);
                // Only the recently initiated recharge is reconciled; no polling historical orders.
                if($o->needs_payment()&&$o->get_date_created()->getTimestamp()>time()-900){try{\SockSpecsCN\Commerce\reconcile($recent);}catch(\Throwable $ignored){}}
                $o=wc_get_order($recent);wallet_credit_order($o);$response=array_merge($response,wallet_snapshot($uid));$response['paid']=wallet_topup_recorded($recent);}
        }
        $res=new \WP_REST_Response($response);$res->header('Cache-Control','private, no-store');return $res;
    }catch(\Throwable $e){return new \WP_Error('wallet_error',$e instanceof \InvalidArgumentException||in_array($e->getCode(),[402,403,429])?$e->getMessage():'暂时无法处理，请刷新或查看我的订单。',['status'=>in_array($e->getCode(),[402,403,429])?$e->getCode():400]);}
}
add_action('rest_api_init',static function(){register_rest_route('sscn/v1','/food-wallet',['methods'=>['GET','POST'],'permission_callback'=>static fn()=>is_user_logged_in()&&wp_verify_nonce($_SERVER['HTTP_X_WP_NONCE']??'','wp_rest'),'callback'=>__NAMESPACE__.'\\wallet_api']);});
function wallet_panel(): void {
    $policy=ai_policy();$margin=(int)$policy['margin_bps'];$example=number_format((10000-$margin)/10000,2,'.','');
    echo '<section class="panel" data-tool-panel="wallet" data-panel-title="AI 余额" hidden><p>可用额度 <strong id="wallet-available">—</strong></p><p id="wallet-held" class="help"></p><p id="wallet-estimate" class="help"></p><button type="button" id="wallet-refresh" class="text-button">刷新余额与支付结果</button><div id="wallet-pending"></div><form id="wallet-form"><h3>充值</h3><div class="wallet-presets">';
    foreach([5,10,20,50]as$v)echo '<button class="secondary" type="button" data-wallet-amount="'.$v.'">¥'.$v.'</button>';
    echo '</div><label>金额（元）<input id="wallet-amount" type="number" inputmode="decimal" min="1" max="99.99" step="0.01" value="5" required></label><label>支付方式<select id="wallet-method" required></select></label><p class="help">单次 ¥1–¥99.99，仅用于 AI 识别，不自动续费。</p><button type="submit" id="wallet-pay">充值并前往支付</button></form><p id="wallet-status" role="status" class="help"></p><details><summary>额度与扣费说明</summary><p class="help">计价以国内 AI 服务商的模型公开用量价为基础，当前目标毛利率 '.esc_html(number_format($margin/100,2)).'%。例如模型费用 ¥'.esc_html($example).'，扣费 ¥1.00。计价调整只影响之后的调用。</p><p class="help">每个账号一次性赠送 ¥2。食物库查询、手动录入和查看记录免费。文字识别、图片识别和普通浏览器语音转写按实际模型用量计费；语音转写后再次识别文字，是两次调用。微信内使用微信转文字，不扣本站 AI 额度，后续文字识别正常计费。费用按调用时模型单价和计价比例计算，具体金额见下方明细。未识别出有效食物也可能产生模型费用。</p><p class="help">调用前会预留本次费用上限，结束后结算并释放差额。费用暂不确定时保留预留额，核对后处理。扣费保留八位小数，不会每次向上取整到分。余额仅限本站 AI 工具使用；需要退回未使用的充值款，请联系 hello@sockspecs.cn，赠送额度不可退款。</p></details><h3>最近30条明细</h3><div id="wallet-history"></div></section>';
}
add_action('admin_menu',static function(){add_management_page('AI 余额与充值','AI 余额与充值','manage_options','sscn-ai-wallet',__NAMESPACE__.'\\wallet_admin');});
function wallet_admin(): void {
    if(!current_user_can('manage_options'))return;
    echo '<div class="wrap"><h1>AI 余额与充值</h1>';
    if(!wallet_ready()){echo '<p>尚未安装余额数据表。</p></div>';return;}
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        check_admin_referer('sscn-ai-wallet');
        try{
            if(($_POST['wallet_action']??'')==='limits'){
                $v=is_string($_POST['day_limit']??null)?trim(wp_unslash($_POST['day_limit'])):'';
                if(!preg_match('/^(?:[1-9][0-9]{0,3}|10000)(?:\.[0-9]{1,2})?$/D',$v)||ai_money_units($v)>10000*WALLET_SCALE)throw new \RuntimeException('请填写 ¥1–¥10000 的全站上限。');
                wallet_lock(static function()use($v){update_option('sscn_food_wallet_day_limit',$v,false);update_option('sscn_food_wallet_pause',isset($_POST['paused'])?'管理员暂停':'',false);});
            }elseif(($_POST['wallet_action']??'')==='resolve'){
                $id=absint($_POST['usage']??0);$note=sanitize_textarea_field(wp_unslash($_POST['note']??''));$cost=is_string($_POST['actual_cost']??null)?trim(wp_unslash($_POST['actual_cost'])):'';
                if(!$note||mb_strlen($note)>300)throw new \RuntimeException('请填写核对依据。');
                global $wpdb;$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.ai_table('usage').' WHERE id=%d',$id),ARRAY_A);
                if(!$row)throw new \RuntimeException('调用记录不存在。');if($row['status']==='pending'&&strtotime($row['created_at'].' UTC')>time()-120)throw new \RuntimeException('调用仍在处理中，请稍后核对。');$price=json_decode($row['pricing'],true);
                $units=ai_money_units($cost);$charge=ai_money_units(ai_projected_charge($cost,(int)$price['marginBps']));
                wallet_settle($id,$units,$charge,'管理员 #'.get_current_user_id().' 核对：'.$note);
            }else throw new \RuntimeException('无效操作。');
            echo '<div class="notice notice-success"><p>已保存。</p></div>';
        }catch(\Throwable $e){echo '<div class="notice notice-error"><p>'.esc_html($e->getMessage()).'</p></div>';}
    }
    echo '<p>一次性赠额 ¥2；充值 ¥1–¥99.99。充值不参与袜子优惠、推荐奖励或供货商分单。历史试算费用不追扣。</p><p><a href="'.esc_url(admin_url('tools.php?page=sscn-food-ai-pricing')).'">计价与阿里云对账</a></p>';
    echo '<form method="post">';wp_nonce_field('sscn-ai-wallet');echo '<input type="hidden" name="wallet_action" value="limits"><label>全站滚动24小时模型成本上限（元） <input type="number" min="1" max="10000" step="0.01" name="day_limit" value="'.esc_attr(get_option('sscn_food_wallet_day_limit','10.00')).'" required></label><p><label><input type="checkbox" name="paused" '.checked((bool)get_option('sscn_food_wallet_pause'),true,false).'> 暂停所有 AI 调用</label> '.esc_html((string)get_option('sscn_food_wallet_pause','')).'</p><p>已用及预留成本 ¥'.esc_html(wallet_amount(wallet_daily_cost())).'。未知调用按预留上限占用预算，跨日也不会自动放行。</p>';submit_button('保存限额');echo '</form>';
    global $wpdb;$h=wallet_table('holds');$l=wallet_table('ledger');
    echo '<h2>待核对调用</h2><p>超时或缺失用量不会自动扣款或释放预留额。核对阿里云记录后填写实际模型成本；确认未计费可填0。</p>';
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $h WHERE status='review' OR (status='held' AND created_at<%s) ORDER BY usage_id DESC LIMIT 50",gmdate('Y-m-d H:i:s',time()-120)),ARRAY_A);
    foreach($rows as$r){echo '<form method="post"><p>调用 #'.(int)$r['usage_id'].' · 用户 #'.(int)$r['user_id'].' · 预留 ¥'.esc_html(wallet_amount((int)$r['reserved'])).'</p>';wp_nonce_field('sscn-ai-wallet');echo '<input type="hidden" name="wallet_action" value="resolve"><input type="hidden" name="usage" value="'.(int)$r['usage_id'].'"><label>实际模型成本 <input name="actual_cost" type="number" min="0" step="0.00000001" required></label> <label>核对依据 <input name="note" maxlength="300" required></label> <button class="button">确认结算</button></form>';}
    echo '<h2>用户余额</h2><table class="widefat striped"><tr><th>用户</th><th>账面余额</th><th>预留</th><th>可用</th></tr>';
    foreach($wpdb->get_col("SELECT DISTINCT user_id FROM $l ORDER BY user_id DESC LIMIT 100")as$id){$t=wallet_totals((int)$id);$u=get_userdata($id);echo '<tr><td>'.esc_html(($u?$u->display_name:'已删除用户').' #'.$id).'</td>';foreach(['balance','held','available']as$k)echo '<td>¥'.esc_html(wallet_amount($t[$k])).'</td>';echo '</tr>';}
    echo '</table><h2>最近充值与退款</h2><table class="widefat striped"><tr><th>时间 UTC</th><th>用户</th><th>金额</th><th>订单</th></tr>';
    foreach($wpdb->get_results("SELECT * FROM $l WHERE kind IN ('topup','refund') ORDER BY id DESC LIMIT 50",ARRAY_A)as$r){$o=wc_get_order($r['reference_id']);echo '<tr><td>'.esc_html($r['created_at']).'</td><td>#'.(int)$r['user_id'].'</td><td>¥'.esc_html(wallet_amount((int)$r['amount'],2)).'</td><td>'.($o?'<a href="'.esc_url($o->get_edit_order_url()).'">#'.(int)$o->get_id().'</a>':'—').'</td></tr>';}
    echo '</table></div>';
}
