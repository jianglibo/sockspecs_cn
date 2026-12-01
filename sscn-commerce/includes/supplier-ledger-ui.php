<?php
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;
function ledger_admin_url(int $supplier): string {return add_query_arg(['page'=>'sscn-ledger','supplier'=>$supplier],admin_url('admin.php'));}
add_action('admin_menu',static function():void {add_submenu_page('woocommerce','供应商往来账','供应商往来账','manage_woocommerce','sscn-ledger',__NAMESPACE__.'\\ledger_admin_page');});
function ledger_admin_page():void {
    if(!current_user_can('manage_woocommerce'))return;
    $ids=suppliers_for_user();$sid=absint($_GET['supplier']??0);if(!in_array($sid,$ids,true))$sid=(int)($ids[0]??0);
    echo '<div class="wrap"><h1>供应商往来账</h1>';
    if($sid)ledger_page($sid,$ids,true);else echo '<p>请先创建供应商。</p>';
    echo '</div>';
}
function ledger_form(int $supplier):void {
    echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('sscn-ledger-record');
    echo '<input type="hidden" name="action" value="sscn_ledger_record"><input type="hidden" name="supplier" value="'.$supplier.'"><input type="hidden" name="request_id" value="'.esc_attr(wp_generate_uuid4()).'">';
}
add_action('admin_post_sscn_ledger_record',static function():void {
    if(!current_user_can('manage_woocommerce'))wp_die('无权登记账目。','',['response'=>403]);
    check_admin_referer('sscn-ledger-record');$sid=absint($_POST['supplier']??0);
    try{$input=wp_unslash($_POST);$proof=ledger_upload(is_array($_FILES['proof']??null)?$_FILES['proof']:[]);$id=ledger_record($sid,$input,$proof);$message='已保存记录 #'.$id.'。';}
    catch(\Throwable $e){$message='未保存：'.$e->getMessage();}
    set_transient('sscn_ledger_notice_'.get_current_user_id(),$message,120);
    wp_safe_redirect(ledger_admin_url($sid));exit;
});
function ledger_pending(int $supplier): array {
    $counts=['unshipped'=>0,'review'=>0,'unknown'=>0,'legacy'=>0];
    for($page=1;;$page++){
        $batch=settlement_query($supplier,[],$page);
        foreach($batch->orders as $o){
            $p=state($o)['parcels'][$supplier]??null;
            if(!$p || (!active_order($o) && empty($p['finance']['ledger_entry'])))continue;
            if(!empty($p['finance']['payments']) && empty($p['finance']['ledger_entry']))$counts['legacy']++;
            if($p['status']!=='shipped')$counts['unshipped']++;
            elseif(finance_status($o,$p)==='review'||empty($p['finance']['ledger_entry'])){
                $counts['review']++;if(finance_total($p)===null)$counts['unknown']++;
            }
        }
        if($page >= $batch->max_num_pages)break;
    }
    return $counts;
}
function ledger_page(int $supplier,array $ids,bool $admin=false):void {
    if(!authorized($supplier))return;
    $base=$admin?admin_url('admin.php'):url();$params=$admin?['page'=>'sscn-ledger']:['view'=>'settlements'];
    echo '<div class="sscn-ledger"><style>.sscn-ledger article{background:#fff;border:1px solid #dce3dd;border-radius:10px;padding:18px;margin:18px 0}.sscn-ledger label{display:inline-block;margin:6px 12px 6px 0}.sscn-ledger input,.sscn-ledger select,.sscn-ledger textarea{max-width:100%;padding:8px;box-sizing:border-box}.sscn-ledger summary{cursor:pointer;padding:12px 0}.sscn-ledger button,.sscn-ledger .button{min-height:44px}.sscn-ledger .notice{padding:12px;background:#fff1cd}.sscn-ledger form{margin:12px 0}.sscn-ledger .ledger-balance{font-size:21px;font-weight:600}</style>';
    if(!$admin)echo '<h2>供货对账</h2>';
    if($admin && ($message=get_transient('sscn_ledger_notice_'.get_current_user_id()))){delete_transient('sscn_ledger_notice_'.get_current_user_id());echo '<p class="notice">'.esc_html($message).'</p>';}
    echo '<form method="get" action="'.esc_url($base).'">';foreach($params as $key=>$v)echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($v).'">';
    echo '<label>供应商 <select name="supplier">';foreach($ids as $sid)echo '<option value="'.$sid.'" '.selected($sid,$supplier,false).'>'.esc_html(get_post_field('post_title',$sid,'raw')).'</option>';echo '</select></label>';
    foreach(['from'=>'记账日期起','to'=>'记账日期止'] as $key=>$label)field($key,$label,sanitize_text_field(is_string($_GET[$key]??null)?$_GET[$key]:''),'date');
    echo '<button class="button">查看</button></form>';
    try{$page=max(1,absint($_GET['pagenum']??1));$q=ledger_query($supplier,$_GET,$page);}catch(\Throwable $e){echo '<p>'.esc_html($e->getMessage()).'</p></div>';return;}
    echo '<p class="ledger-balance">当前已入账：'.esc_html(ledger_balance($q['current'])).'</p><p>仅按已确认入账的费用和已登记付款计算；未核对供货单不计入。</p>';
    $pending_counts=ledger_pending($supplier);
    if($pending_counts['unshipped'] || $pending_counts['review'])echo '<p class="notice">待发货 '.$pending_counts['unshipped'].' 张；已发货待核对 '.$pending_counts['review'].' 张（其中 '.$pending_counts['unknown'].' 张金额待补齐）。未确认的新增或调整费用尚未计入余额。</p>';
    if($pending_counts['legacy'])echo '<p class="notice">存在旧版付款记录尚未导入，请先联系管理员核对，当前余额不完整。</p>';
    echo '<article><h3>所选期间</h3><p>期初：'.esc_html(ledger_balance($q['opening'])).'<br>本期供货费用及调整：'.esc_html(yuan($q['charges'])).'<br>本期实付净额：'.esc_html(yuan($q['paid'])).'<br><strong>期末：'.esc_html(ledger_balance($q['closing'])).'</strong></p><p>供货费用按确认入账日期，资金按实际收付日期。日期留空表示全部记录。</p></article>';
    if(current_user_can('manage_woocommerce')) echo '<p><a class="button" href="'.esc_url(wp_nonce_url(add_query_arg(['action'=>'sscn_supply_export','supplier'=>$supplier,'from'=>$q['from'],'to'=>$q['to']],admin_url('admin-post.php')),'sscn-supply-export')).'">导出本次对账明细</a></p>';
    if($admin){
        echo '<details><summary>登记付款／账目调整</summary><p>仅登记已经发生的收付款，不会发起转账。预付款也在这里登记。供货单费用变更请在对应供货单中调整，避免重复记账。</p>';
        ledger_form($supplier);
        echo '<label>类型 <select name="kind"><option value="payment">向供应商付款</option><option value="cash_return">收到供应商退回款项</option><option value="adjustment">费用调整</option></select></label>';
        field('amount','金额（元；费用调减填写负数）');field('entry_date','实际日期',current_time('Y-m-d'),'date');
        echo '<label>付款方式 <select name="method"><option value="bank">银行转账</option><option value="alipay">支付宝</option><option value="wechat">微信</option><option value="other">其他</option></select></label>';
        field('reference','交易流水号（选填）');
        echo '<p><label>凭证（付款及退回款项必填，图片或PDF，不超过3MB）<br><input type="file" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf"></label></p><p><label>备注／调整原因<br><textarea name="note" maxlength="1000"></textarea></label></p><button class="button button-primary">保存记录</button></form></details>';
    }elseif(current_user_can('manage_woocommerce'))echo '<p><a class="button" href="'.esc_url(ledger_admin_url($supplier)).'">后台登记付款／调整</a></p>';
    $labels=['charge'=>'供货费用入账','payment'=>'付款','cash_return'=>'供应商退回款项','adjustment'=>'费用调整','reversal'=>'冲销'];
    $methods=['bank'=>'银行转账','alipay'=>'支付宝','wechat'=>'微信','other'=>'其他'];
    echo '<h3>往来明细</h3>';
    foreach($q['rows'] as $row){
        $id=(int)$row['id'];$amount=(int)$row['amount'];
        echo '<article><strong>#'.$id.' · '.esc_html($labels[$row['kind']]??$row['kind']).'</strong><p>'.esc_html($row['entry_date']).' · '.esc_html($row['bucket']==='payment' ? (($amount<=0?'付出 ':'收回 ').yuan(abs($amount))) : (($amount<0?'费用减少 ':'费用增加 ').yuan(abs($amount)))).'</p>';
        $actor=get_userdata((int)$row['actor']);
        echo '<p><small>'.esc_html('登记于 '.wp_date('Y-m-d H:i',strtotime($row['created_at'].' UTC')).' · '.($actor?$actor->display_name:'用户 #'.$row['actor'])).'</small></p>';
        if($row['order_id'])echo '<p><a href="'.esc_url(add_query_arg(['order'=>(int)$row['order_id'],'supplier'=>$supplier],url())).'">查看供货单 '.(int)$row['order_id'].'-'.$supplier.'</a></p>';
        if($row['method'])echo '<p>'.esc_html(($methods[$row['method']]??$row['method']).($row['reference']?' · 流水号 '.$row['reference']:'')).'</p>';
        if($row['note'])echo '<p>'.nl2br(esc_html($row['note'])).'</p>';
        if($row['reversal_of'])echo '<p>冲销原记录 #'.(int)$row['reversal_of'].'，原记录保留。</p>';
        $detail=json_decode($row['detail'],true);
        if(is_array($detail)&&isset($detail['items'])){
            echo '<details><summary>本次确认的供货明细</summary>';
            foreach($detail['items'] as $iid=>$line)echo '<p>'.esc_html($line['name'].' · '.$line['spec'].' · '.$line['quantity'].' 双 × '.yuan($detail['prices'][$iid]??null)).'</p>';
            echo '<p>运费 '.esc_html(yuan($detail['freight'])).' · 本单累计确认 '.esc_html(yuan($detail['confirmed_total'])).'</p></details>';
        }
        if($row['proof_name'])echo '<p><a class="button" href="'.esc_url(wp_nonce_url(add_query_arg(['action'=>'sscn_supplier_proof','entry'=>$id],admin_url('admin-post.php')),'sscn-proof-'.$id)).'">查看凭证</a></p>';
        if($admin&&in_array($row['kind'],['payment','cash_return','adjustment'],true)){
            global $wpdb;$reversed=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.ledger_table().' WHERE reversal_of=%d',$id));
            if($reversed)echo '<p>已由记录 #'.(int)$reversed.' 冲销。</p>';
            else {echo '<details><summary>更正这笔记录</summary><p>填写原因后冲销原记录，再登记正确记录。</p>';ledger_form($supplier);echo '<input type="hidden" name="kind" value="reversal"><input type="hidden" name="reversal_of" value="'.$id.'">';field('entry_date','冲销日期',current_time('Y-m-d'),'date');field('note','更正原因');echo '<button class="button">登记冲销</button></form></details>';}
        }
        echo '</article>';
    }
    if(!$q['count'])echo '<p>所选期间没有记账记录。</p>';
    echo wp_kses_post((string)paginate_links(['base'=>add_query_arg($params+['supplier'=>$supplier,'from'=>$q['from'],'to'=>$q['to'],'pagenum'=>'%#%'],$base),'current'=>$page,'total'=>(int)ceil($q['count']/20)]));
    echo '<h3>供货单核对</h3><p>下面按下单时间排列，包含尚未发货或尚未核对的供货单，不受上方记账日期筛选影响。</p>';
    $op=max(1,absint($_GET['orderpage']??1));$orders=settlement_query($supplier,[],$op);$pending=0;
    foreach($orders->orders as $o){$p=state($o)['parcels'][$supplier]??null;if(!$p)continue;$needs=finance_status($o,$p)==='review'||empty($p['finance']['ledger_entry']);
        if($needs)$pending++;
        echo '<article><a href="'.esc_url(add_query_arg(['order'=>$o->get_id(),'supplier'=>$supplier],url())).'">供货单 '.esc_html($o->get_order_number().'-'.$supplier).'</a> · '.esc_html(statuses()[$p['status']]).($needs?' · <strong>尚未入账或需要复核</strong>':' · 已入账');finance_html($o,$supplier,$p,true);echo '</article>';
    }
    if($pending)echo '<p class="notice">本页有 '.$pending.' 张供货单尚未入账或需要复核，当前余额可能还会变化。</p>';
    echo wp_kses_post((string)paginate_links(['base'=>add_query_arg($params+['supplier'=>$supplier,'from'=>$q['from'],'to'=>$q['to'],'orderpage'=>'%#%'],$base),'current'=>$op,'total'=>$orders->max_num_pages]));
    echo '</div>';
}

add_action('admin_post_sscn_supply_export',static function():void {
    if(!current_user_can('manage_woocommerce'))wp_die('无权导出。','',['response'=>403]);
    check_admin_referer('sscn-supply-export');$sid=absint($_GET['supplier']??0);
    try{
        // Hold the journal lock for a consistent export across pages.
        $rows=with_lock('ledger',static function()use($sid):array {
            $q=ledger_query($sid,$_GET);if($q['count']>5000)throw new \RuntimeException('一次最多导出5000笔，请缩小日期范围。');
            $rows=[['记账日期','记录编号','类型','供货单','余额增减（元，正为应付增加）','付款方式','交易流水号','备注'],['','', '期初余额','',decimal($q['opening']),'','','']];
            $labels=['charge'=>'供货费用入账','payment'=>'付款','cash_return'=>'供应商退回款项','adjustment'=>'费用调整','reversal'=>'冲销'];
            for($page=1;$page<=max(1,(int)ceil($q['count']/20));$page++){
                $batch=$page===1?$q:ledger_query($sid,$_GET,$page);
                foreach($batch['rows'] as $r)$rows[]=[$r['entry_date'],$r['id'],$labels[$r['kind']],$r['order_id']?$r['order_id'].'-'.$sid:'',decimal((int)$r['amount']),$r['method'],$r['reference'],$r['note']];
            }
            $rows[]=['','','期末余额','',decimal($q['closing']),'','',''];return $rows;
        });
    }catch(\Throwable $e){wp_die(esc_html($e->getMessage()));}
    nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="supplier-ledger.csv"');
    $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");foreach($rows as $r)fputcsv($out,array_map(static fn($v)=>preg_match('/^[\s]*[=+@-]/u',(string)$v)?"'".$v:$v,$r),',','"','');fclose($out);exit;
});
