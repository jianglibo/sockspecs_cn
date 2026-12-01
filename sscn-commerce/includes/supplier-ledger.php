<?php
/** Append-only supplier current account. All amounts are signed CNY fen. */
namespace SockSpecsCN\Supply;
defined('ABSPATH') || exit;
function ledger_table(): string { global $wpdb; return $wpdb->prefix.'sscn_supplier_ledger'; }
function ledger_install(): void {
    if (get_option('sscn_supplier_ledger_schema') === '1') return;
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $t=ledger_table();
    dbDelta("CREATE TABLE $t (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        supplier_id bigint unsigned NOT NULL,
        order_id bigint unsigned NOT NULL DEFAULT 0,
        kind varchar(24) NOT NULL,
        bucket varchar(16) NOT NULL,
        amount bigint NOT NULL,
        entry_date date NOT NULL,
        created_at datetime NOT NULL,
        actor bigint unsigned NOT NULL,
        source_key varchar(191) NOT NULL,
        reversal_of bigint unsigned DEFAULT NULL,
        method varchar(24) NOT NULL DEFAULT '',
        reference varchar(191) NOT NULL DEFAULT '',
        ref_hash char(64) DEFAULT NULL,
        note text NOT NULL,
        detail longtext NOT NULL,
        proof_name varchar(191) NOT NULL DEFAULT '',
        proof_mime varchar(64) NOT NULL DEFAULT '',
        proof_hash char(64) DEFAULT NULL,
        proof_data longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY source_key (source_key),
        UNIQUE KEY reversal_of (reversal_of),
        KEY supplier_date (supplier_id,entry_date,id),
        KEY order_supplier (order_id,supplier_id),
        KEY ref_hash (ref_hash),
        KEY proof_hash (proof_hash)
    ) ENGINE=InnoDB {$wpdb->get_charset_collate()};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))!==$t) throw new \RuntimeException('往来账数据表尚未就绪。');
    update_option('sscn_supplier_ledger_schema','1',false);
}
add_action('init', __NAMESPACE__.'\\ledger_install', 20);
function ledger_date($value): string {
    if (!is_string($value)) throw new \RuntimeException('请填写有效日期。');
    $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,wp_timezone());
    if (!$d || $d->format('Y-m-d')!==$value || $value>current_time('Y-m-d')) throw new \RuntimeException('请填写有效且不晚于今天的日期。');
    return $value;
}
/** Files never enter the public media library or uploads directory. */
function ledger_proof_bytes(string $bytes, string $name): array {
    if (!$bytes || strlen($bytes)>3*1024*1024) throw new \RuntimeException('凭证请使用不超过3MB的图片或PDF。');
    $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime,['image/jpeg','image/png','image/webp','application/pdf'],true)) throw new \RuntimeException('凭证仅支持 JPG、PNG、WebP 或 PDF。');
    if ($mime==='application/pdf' ? !str_starts_with($bytes,'%PDF-') : !@getimagesizefromstring($bytes)) throw new \RuntimeException('凭证文件内容无效。');
    return ['proof_name'=>mb_substr(sanitize_file_name($name),0,191),'proof_mime'=>$mime,'proof_hash'=>hash('sha256',$bytes),'proof_data'=>base64_encode($bytes)];
}
function ledger_upload(array $file): array {
    if (($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return [];
    if (($file['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'') || (int)($file['size']??0)>3*1024*1024) throw new \RuntimeException('凭证上传失败，请选择不超过3MB的文件。');
    return ledger_proof_bytes((string)file_get_contents($file['tmp_name']), (string)$file['name']);
}
function ledger_transaction(callable $fn) {
    ledger_install();
    return with_lock('ledger', static function() use($fn) {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION')===false) throw new \RuntimeException('暂时无法记账。');
        try { $result=$fn(); if($wpdb->query('COMMIT')===false) throw new \RuntimeException('账目提交失败。'); return $result; }
        catch(\Throwable $e) { $wpdb->query('ROLLBACK'); throw $e; }
    });
}
function ledger_insert(array $row): int {
    global $wpdb;
    $row+=['order_id'=>0,'created_at'=>gmdate('Y-m-d H:i:s'),'actor'=>get_current_user_id(),'method'=>'','reference'=>'','note'=>'','detail'=>'','proof_name'=>'','proof_mime'=>'','proof_data'=>''];
    if (!$wpdb->insert(ledger_table(),$row)) throw new \RuntimeException('账目未保存，请刷新后核对并重试。');
    return (int)$wpdb->insert_id;
}
/** Caller holds order lock; transaction covers journal insert and Woo order metadata. */
function ledger_post_charge($order, int $supplier, array &$p, string $date, string $note): void {
    global $wpdb; $t=ledger_table();
    $prior=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $t WHERE supplier_id=%d AND order_id=%d AND bucket='charge'",$supplier,$order->get_id()));
    if($wpdb->last_error) throw new \RuntimeException('无法读取已有账目，请稍后重试。');
    $last_date=$wpdb->get_var($wpdb->prepare("SELECT MAX(entry_date) FROM $t WHERE supplier_id=%d AND order_id=%d AND bucket='charge'",$supplier,$order->get_id()));
    if($last_date && $date<$last_date) throw new \RuntimeException('调整入账日期不能早于本单已有入账日期。');
    $total=finance_total($p); if($total===null) throw new \RuntimeException('供货金额不完整。');
    $snapshot=['items'=>$p['items'],'prices'=>$p['finance']['prices'],'freight'=>$p['finance']['freight'],'adjustments'=>$p['finance']['entries'],'confirmed_total'=>$total];
    $entry=ledger_insert(['supplier_id'=>$supplier,'order_id'=>$order->get_id(),'kind'=>'charge','bucket'=>'charge','amount'=>$total-$prior,'entry_date'=>$date,'source_key'=>'order:'.$order->get_id().':'.$supplier.':'.$p['revision'],'note'=>$note,'detail'=>wp_json_encode($snapshot)]);
    $p['finance']['ledger_entry']=$entry;
    $p['finance']['ledger_total']=$total;
}
function ledger_record(int $supplier, array $input, array $proof=[]): int {
    if (!current_user_can('manage_woocommerce') || !valid_supplier($supplier)) throw new \RuntimeException('只有管理员可以登记供应商账目。');
    $token=$input['request_id']??'';
    if (!is_string($token)||!wp_is_uuid($token)) throw new \RuntimeException('表单已失效，请刷新后重试。');
    return ledger_transaction(static function() use($supplier,$input,$proof,$token): int {
        global $wpdb; $t=ledger_table();
        $source='manual:'.$supplier.':'.$token;
        $existing=$wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE source_key=%s",$source));
        if($existing) return (int)$existing;
        $kind=$input['kind']??'';
        if(!in_array($kind,['payment','cash_return','adjustment','reversal'],true)) throw new \RuntimeException('请选择记录类型。');
        $date=ledger_date($input['entry_date']??'');
        $note=sanitize_textarea_field(is_string($input['note']??null)?$input['note']:'');
        if(mb_strlen($note)>1000) throw new \RuntimeException('备注最多1000字。');
        if($kind==='reversal') {
            $id=absint($input['reversal_of']??0);
            $old=$wpdb->get_row($wpdb->prepare("SELECT id,supplier_id,kind,bucket,amount,entry_date,order_id FROM $t WHERE id=%d",$id),ARRAY_A);
            if(!$old || (int)$old['supplier_id']!==$supplier || !in_array($old['kind'],['payment','cash_return','adjustment'],true)) throw new \RuntimeException('只能冲销本供应商的手工记录；供货费用请从供货单调整。');
            if(!$note || $date<$old['entry_date']) throw new \RuntimeException('请填写冲销原因，冲销日期不得早于原记录。');
            if($wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE reversal_of=%d",$id))) throw new \RuntimeException('该记录已经冲销。');
            return ledger_insert(['supplier_id'=>$supplier,'kind'=>$kind,'bucket'=>$old['bucket'],'amount'=>-(int)$old['amount'],'entry_date'=>$date,'source_key'=>$source,'reversal_of'=>$id,'note'=>$note]);
        }
        $amount=money_input($input['amount']??'', $kind==='adjustment');
        if($amount===null||$amount===0) throw new \RuntimeException('请填写非零金额。');
        $method=is_string($input['method']??null)?$input['method']:'';
        $ref=sanitize_text_field(is_string($input['reference']??null)?$input['reference']:'');
        if(mb_strlen($ref)>191) throw new \RuntimeException('流水号过长。');
        $refhash=null;
        if($kind==='adjustment') { if(!$note) throw new \RuntimeException('账目调整必须填写原因。'); $method='';$ref=''; }
        else {
            if(!in_array($method,['bank','alipay','wechat','other'],true)) throw new \RuntimeException('请选择付款方式。');
            if(empty($proof['proof_data'])) throw new \RuntimeException('请上传汇款回单或转账截图。');
            if($ref) $refhash=hash('sha256',$method.':'.mb_strtoupper(preg_replace('/\s+/u','',$ref)));
            $duplicate=$wpdb->get_var($wpdb->prepare("SELECT e.id FROM $t e WHERE e.kind IN ('payment','cash_return') AND (e.proof_hash=%s OR (%s<>'' AND e.ref_hash=%s)) AND NOT EXISTS (SELECT 1 FROM $t r WHERE r.reversal_of=e.id) LIMIT 1",$proof['proof_hash'],$refhash??'',$refhash??''));
            if($duplicate) throw new \RuntimeException('该流水号或凭证已登记，请核对已有记录，不要重复记账。');
        }
        $row=['supplier_id'=>$supplier,'kind'=>$kind,'bucket'=>$kind==='adjustment'?'charge':'payment','amount'=>$kind==='payment'?-$amount:$amount,'entry_date'=>$date,'source_key'=>$source,'method'=>$method,'reference'=>$ref,'ref_hash'=>$refhash,'note'=>$note];
        // Only validated evidence keys may be persisted.
        foreach(['proof_name','proof_mime','proof_hash','proof_data'] as $key) if(isset($proof[$key])) $row[$key]=$proof[$key];
        return ledger_insert($row);
    });
}
function ledger_evidence(int $id): array {
    global $wpdb;$t=ledger_table();
    $sid=(int)$wpdb->get_var($wpdb->prepare("SELECT supplier_id FROM $t WHERE id=%d",$id));
    if(!$sid || !is_user_logged_in() || !authorized($sid)) throw new \RuntimeException('无权查看此凭证。');
    $row=$wpdb->get_row($wpdb->prepare("SELECT proof_name,proof_mime,proof_data FROM $t WHERE id=%d",$id),ARRAY_A);
    if(empty($row['proof_data'])) throw new \RuntimeException('该记录没有凭证。');
    return $row;
}
add_action('admin_post_sscn_supplier_proof', static function(): void {
    $id=absint($_GET['entry']??0);check_admin_referer('sscn-proof-'.$id);
    try{$r=ledger_evidence($id);}catch(\Throwable $e){wp_die(esc_html($e->getMessage()),'', ['response'=>403]);}
    nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Security-Policy: sandbox');header('Referrer-Policy: no-referrer');
    header('Content-Type: '.$r['proof_mime']);header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($r['proof_name']));
    echo base64_decode($r['proof_data'],true);exit;
});
function ledger_query(int $supplier, array $input, int $page=1): array {
    if(!valid_supplier($supplier)||!authorized($supplier)) throw new \RuntimeException('无权查看供应商账本。');
    global $wpdb;$t=ledger_table();$from=$input['from']??'';$to=$input['to']??'';
    if($from!=='')$from=ledger_date($from);if($to!=='')$to=ledger_date($to);
    if($from!==''&&$to!==''&&$from>$to)throw new \RuntimeException('开始日期不能晚于结束日期。');
    $end=$to?:current_time('Y-m-d');$start=$from?:'0001-01-01';
    // One aggregate snapshot; rows use its maximum ID so concurrent receipts cannot
    // appear in the detail list without being included in the displayed balances.
    $period=$wpdb->get_row($wpdb->prepare("SELECT COALESCE(MAX(id),0) AS asof, COALESCE(SUM(amount),0) AS current_total,
        COALESCE(SUM(CASE WHEN entry_date<%s THEN amount ELSE 0 END),0) AS opening,
        COALESCE(SUM(CASE WHEN entry_date BETWEEN %s AND %s THEN 1 ELSE 0 END),0) AS count,
        COALESCE(SUM(CASE WHEN bucket='charge' AND entry_date BETWEEN %s AND %s THEN amount ELSE 0 END),0) AS charges,
        COALESCE(SUM(CASE WHEN bucket='payment' AND entry_date BETWEEN %s AND %s THEN amount ELSE 0 END),0) AS cash
        FROM $t WHERE supplier_id=%d",$start,$start,$end,$start,$end,$start,$end,$supplier),ARRAY_A);
    if($wpdb->last_error || !$period) throw new \RuntimeException('暂时无法读取账目。');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,order_id,kind,bucket,amount,entry_date,created_at,actor,reversal_of,method,reference,note,detail,proof_name,proof_mime FROM $t WHERE supplier_id=%d AND id<=%d AND entry_date BETWEEN %s AND %s ORDER BY entry_date DESC,id DESC LIMIT 20 OFFSET %d",$supplier,$period['asof'],$start,$end,(max(1,$page)-1)*20),ARRAY_A);
    if($wpdb->last_error) throw new \RuntimeException('暂时无法读取账目。');
    $opening=(int)$period['opening'];
    return ['opening'=>$opening,'charges'=>(int)$period['charges'],'paid'=>-(int)$period['cash'],'closing'=>$opening+(int)$period['charges']+(int)$period['cash'],'current'=>(int)$period['current_total'],'count'=>(int)$period['count'],'rows'=>$rows,'from'=>$from,'to'=>$to];
}
function ledger_balance(int $amount): string {return $amount>0?'待付货款 '.yuan($amount):($amount<0?'预付余额 '.yuan(-$amount):'已平账 ¥0.00');}

// Keep the supplier identity reachable for existing financial records.
foreach(['pre_delete_post','pre_trash_post'] as $hook) add_filter($hook,static function($override,$post){
    if($post->post_type!=='pc_supplier' || get_option('sscn_supplier_ledger_schema')!=='1')return $override;
    global $wpdb;
    if($wpdb->get_var($wpdb->prepare('SELECT id FROM '.ledger_table().' WHERE supplier_id=%d LIMIT 1',$post->ID)))return false;
    return $override;
},10,2);
add_action('add_meta_boxes',static function():void {
    add_meta_box('sscn-ledger-access','供应商往来账',static function($post):void {
        if(!current_user_can('manage_woocommerce'))return;
        echo '<p><a class="button" href="'.esc_url(ledger_admin_url((int)$post->ID)).'">查看账本／登记付款</a></p><p>已有往来记录的供应商不能删除；停止合作时可停用工作台访问。</p>';
    },'pc_supplier','side');
});
