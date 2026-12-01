<?php
/** Prepaid AI credits. Integer 1e-8 CNY, immutable entries, serialized reservations. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
const WALLET_SCALE = 100000000;
function wallet_ready(): bool { return get_option('sscn_food_wallet_schema') === '1'; }
function wallet_table(string $name): string { return ai_table('wallet_' . $name); }
function wallet_install(): void {
    if (!\SockSpecsCN\Commerce\domestic_site()) throw new \RuntimeException('Domestic only');
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $cc=$wpdb->get_charset_collate();
    $l=wallet_table('ledger'); $h=wallet_table('holds');
    dbDelta("CREATE TABLE $l (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint unsigned NOT NULL,
        event_key varchar(100) NOT NULL,
        amount bigint NOT NULL,
        kind varchar(24) NOT NULL,
        reference_id bigint unsigned NOT NULL DEFAULT 0,
        note varchar(500) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY event_key (event_key),
        KEY user_time (user_id,created_at)
    ) ENGINE=InnoDB $cc;");
    dbDelta("CREATE TABLE $h (
        usage_id bigint unsigned NOT NULL,
        user_id bigint unsigned NOT NULL,
        reserved bigint unsigned NOT NULL,
        cost_bound bigint unsigned NOT NULL,
        cost bigint unsigned NULL,
        charged bigint unsigned NULL,
        status varchar(24) NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (usage_id),
        KEY user_status (user_id,status),
        KEY time_status (created_at,status)
    ) ENGINE=InnoDB $cc;");
    foreach([$l,$h] as $t) {
        $table=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s',$wpdb->esc_like($t)),ARRAY_A);
        if(!$table||strcasecmp((string)$table['Engine'],'InnoDB')!==0)throw new \RuntimeException('Wallet requires transactional InnoDB tables');
    }
    add_option('sscn_food_wallet_day_limit','10.00','',false);
    update_option('sscn_food_wallet_schema','1',false);
}
function wallet_lock(callable $fn) {
    if(!wallet_ready())throw new \RuntimeException('AI 余额暂不可用。');
    return \SockSpecsCN\Supply\with_lock('food-wallet',static function()use($fn){
        global $wpdb;
        if($wpdb->query('START TRANSACTION')===false)throw new \RuntimeException('Wallet transaction unavailable');
        try {$out=$fn();if($wpdb->query('COMMIT')===false)throw new \RuntimeException('Wallet commit failed');return $out;}
        catch(\Throwable $e){$wpdb->query('ROLLBACK');throw $e;}
    });
}
function wallet_entry(int $uid,string $key,int $amount,string $kind,int $ref=0,string $note=''): void {
    global $wpdb; $t=wallet_table('ledger');
    $old=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE event_key=%s",$key),ARRAY_A);
    if($wpdb->last_error)throw new \RuntimeException('Wallet read failed');
    if($old){if((int)$old['user_id']!==$uid||(int)$old['amount']!==$amount)throw new \RuntimeException('Wallet event conflict');return;}
    if(!$wpdb->insert($t,['user_id'=>$uid,'event_key'=>$key,'amount'=>$amount,'kind'=>$kind,'reference_id'=>$ref,'note'=>$note,'created_at'=>gmdate('Y-m-d H:i:s')]))throw new \RuntimeException('Wallet entry failed');
}
function wallet_grant(int $uid): void {
    if($uid<=0||!get_userdata($uid))throw new \RuntimeException('请先登录。');
    wallet_entry($uid,'welcome:'.$uid,2*WALLET_SCALE,'welcome',0,'一次性免费额度');
}
/** Call under wallet_lock whenever used to authorize spending. */
function wallet_totals(int $uid): array {
    global $wpdb;$l=wallet_table('ledger');$h=wallet_table('holds');
    $balance=$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM $l WHERE user_id=%d",$uid));
    if($balance===null||$wpdb->last_error)throw new \RuntimeException('Balance unavailable');
    $held=$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(reserved),0) FROM $h WHERE user_id=%d AND status IN ('held','review')",$uid));
    if($held===null||$wpdb->last_error)throw new \RuntimeException('Reservations unavailable');
    return ['balance'=>(int)$balance,'held'=>(int)$held,'available'=>(int)$balance-(int)$held];
}
function wallet_daily_cost(): int {
    global $wpdb;$h=wallet_table('holds');
    $cost=$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(CASE WHEN status IN ('held','review') THEN cost_bound ELSE cost END),0) FROM $h WHERE created_at >= %s OR status IN ('held','review')",gmdate('Y-m-d H:i:s',time()-DAY_IN_SECONDS)));
    if($cost===null||$wpdb->last_error)throw new \RuntimeException('Site budget unavailable');return (int)$cost;
}
/** Bounded request: byte count is conservative for text tokens, image <=16,384 tokens. */
function wallet_bound(string $kind,array $body,array $price): int {
    if($kind==='audio')return ai_money_units(number_format(60*$price['audioPerSecond'],8,'.',''));
    $plain=$body;
    foreach($plain['messages']??[] as $i=>$message) if(is_array($message['content']??null))foreach($message['content'] as $j=>$part)if(($part['type']??'')==='image_url')$plain['messages'][$i]['content'][$j]=['type'=>'image'];
    $tokens=strlen(wp_json_encode($plain,JSON_UNESCAPED_UNICODE))+2048+($kind==='image'?16384:0);
    if($tokens>100000)throw new \RuntimeException('本次内容过长，请减少内容后重试。');
    // Upper tier for bounded image input; actual tier is selected from returned input usage.
    $input=$kind==='image'?1.5:$price['inputPerMillion'];$output=$kind==='image'?15:$price['outputPerMillion'];
    return ai_money_units(number_format(($tokens*$input+2500*$output)/1000000,8,'.',''));
}
function wallet_reserve(int $usage,int $bound,int $margin): void {
    wallet_lock(static function()use($usage,$bound,$margin){
        global $wpdb;$h=wallet_table('holds');$u=ai_table('usage');
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $u WHERE id=%d",$usage),ARRAY_A);$uid=get_current_user_id();
        if(!$row||(int)$row['user_id']!==$uid||$bound<=0)throw new \RuntimeException('Invalid wallet request');
        if($wpdb->get_var($wpdb->prepare("SELECT usage_id FROM $h WHERE usage_id=%d",$usage)))throw new \RuntimeException('Duplicate provider invocation');
        wallet_grant($uid);
        if(get_option('sscn_food_wallet_pause'))throw new \RuntimeException('AI 服务暂时达到支出上限，食物库和手动记录仍可使用。',429);
        $charge=ai_money_units(ai_projected_charge(ai_money_string($bound),$margin));
        if(wallet_totals($uid)['available']<$charge)throw new \RuntimeException('AI 可用额度不足，请充值后继续。食物库和手动记录不受影响。',402);
        $limit=ai_money_units((string)get_option('sscn_food_wallet_day_limit','10.00'));
        if(wallet_daily_cost()+$bound>$limit)throw new \RuntimeException('AI 服务暂时达到全站使用上限，请稍后再试。',429);
        $now=gmdate('Y-m-d H:i:s');
        if(!$wpdb->insert($h,['usage_id'=>$usage,'user_id'=>$uid,'reserved'=>$charge,'cost_bound'=>$bound,'status'=>'held','created_at'=>$now,'updated_at'=>$now]))throw new \RuntimeException('Wallet reservation failed');
    });
}
/** Known usage settles exactly once; unknown stays held, never automatically declared free. */
function wallet_settle(int $usage,?int $cost,?int $charge,string $note=''): void {
    wallet_lock(static function()use($usage,$cost,$charge,$note){
        global $wpdb;$h=wallet_table('holds');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $h WHERE usage_id=%d",$usage),ARRAY_A);
        if(!$row)throw new \RuntimeException('Wallet reservation missing');
        if($row['status']==='settled')return;
        if($cost===null||$charge===null){$values=['status'=>'review'];}
        else {
            if($cost<0||$charge<0)throw new \RuntimeException('Invalid settlement');
            if($cost>(int)$row['cost_bound']||$charge>(int)$row['reserved'])update_option('sscn_food_wallet_pause','费用超过预留上限，请核对模型用量和计价。',false);
            $charged=min($charge,(int)$row['reserved']); // Never debit beyond the authorized reservation.
            wallet_entry((int)$row['user_id'],'usage:'.$usage,-$charged,'usage',$usage,$note?:'AI 调用');
            $values=['status'=>'settled','cost'=>$cost,'charged'=>$charged];
        }
        $values['updated_at']=gmdate('Y-m-d H:i:s');
        if($wpdb->update($h,$values,['usage_id'=>$usage])===false)throw new \RuntimeException('Wallet settlement failed');
    });
}
function wallet_finish(int $usage): void {
    global $wpdb;$row=$wpdb->get_row($wpdb->prepare('SELECT estimated_cny,projected_cny FROM '.ai_table('usage').' WHERE id=%d',$usage),ARRAY_A);
    if(!$row)throw new \RuntimeException('Metering missing');
    wallet_settle($usage,$row['estimated_cny']===null?null:ai_money_units($row['estimated_cny']),$row['projected_cny']===null?null:ai_money_units($row['projected_cny']));
}
function wallet_amount(int $units,int $digits=4): string {return number_format($units/WALLET_SCALE,$digits,'.','');}
function wallet_snapshot(int $uid): array {
    return wallet_lock(static function()use($uid){
        global $wpdb;wallet_grant($uid);$tot=wallet_totals($uid);$l=wallet_table('ledger');
        $first=$wpdb->get_var($wpdb->prepare("SELECT MIN(created_at) FROM $l WHERE user_id=%d AND kind='usage' AND amount<0",$uid));
        $days=$first?min(30,max(1,(int)floor((time()-strtotime($first.' UTC'))/DAY_IN_SECONDS))):0;
        $spent=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(-SUM(amount),0) FROM $l WHERE user_id=%d AND kind='usage' AND created_at>=%s",$uid,gmdate('Y-m-d H:i:s',time()-30*DAY_IN_SECONDS)));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id,kind,amount,note,created_at,reference_id FROM $l WHERE user_id=%d ORDER BY id DESC LIMIT 30",$uid),ARRAY_A);
        if($wpdb->last_error)throw new \RuntimeException('Wallet history unavailable');
        return ['available'=>wallet_amount($tot['available']),'held'=>wallet_amount($tot['held']),'balance'=>wallet_amount($tot['balance']),'spent'=>wallet_amount($spent),'days'=>$days,'forecast'=>$days>=7?wallet_amount((int)round($spent*30/$days),2):null,'entries'=>array_map(static fn($r)=>['id'=>(int)$r['id'],'kind'=>$r['kind'],'amount'=>wallet_amount((int)$r['amount'],8),'note'=>$r['note'],'time'=>wp_date('Y-m-d H:i',strtotime($r['created_at'].' UTC'))],$rows)];
    });
}
// Erasing diet data must not reset the welcome grant or erase prepaid accounting.
add_filter('wp_privacy_personal_data_erasers',static function($all){$all['sscn-ai-wallet']=['eraser_friendly_name'=>'AI 充值及用量账目','callback'=>static function($email,$page=1){$u=get_user_by('email',$email);global $wpdb;$has=$u&&wallet_ready()&&$wpdb->get_var($wpdb->prepare('SELECT id FROM '.wallet_table('ledger').' WHERE user_id=%d LIMIT 1',$u->ID));return ['items_removed'=>false,'items_retained'=>(bool)$has,'messages'=>$has?['AI 充值及扣费账目保留用于余额和交易核对；删除饮食记录不会重置免费额度。']:[],'done'=>true];}];return $all;});

add_filter('wp_privacy_personal_data_exporters',static function($all){$all['sscn-ai-wallet']=['exporter_friendly_name'=>'AI 余额账目','callback'=>static function($email,$page=1){
    $user=get_user_by('email',$email);$items=[];global $wpdb;
    if($user&&wallet_ready())foreach($wpdb->get_results($wpdb->prepare('SELECT id,kind,amount,note,created_at FROM '.wallet_table('ledger').' WHERE user_id=%d ORDER BY id LIMIT 100 OFFSET %d',$user->ID,(max(1,(int)$page)-1)*100),ARRAY_A)as$row)$items[]=['group_id'=>'ai-wallet','group_label'=>'AI 充值与扣费','item_id'=>'wallet-'.$row['id'],'data'=>[['name'=>'类型','value'=>$row['kind']],['name'=>'金额（元）','value'=>wallet_amount((int)$row['amount'],8)],['name'=>'说明','value'=>$row['note']],['name'=>'时间 UTC','value'=>$row['created_at']]]];
    return ['data'=>$items,'done'=>count($items)<100];
}];return $all;});
