<?php
/** Prospective pricing and manual reconciliation. This module never collects money. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
function ai_pricing_install(): void {
    global $wpdb;$cc=$wpdb->get_charset_collate();$p=ai_table('policies');$b=ai_table('bills');
    dbDelta("CREATE TABLE $p (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        margin_bps int unsigned NOT NULL,
        actor_id bigint unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id)
    ) ENGINE=InnoDB $cc;");
    dbDelta("CREATE TABLE $b (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        month varchar(7) NOT NULL,
        provider_cny decimal(16,2) NOT NULL,
        other_cny decimal(16,2) NOT NULL,
        note text NOT NULL,
        actor_id bigint unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY month_id (month,id)
    ) ENGINE=InnoDB $cc;");
    foreach([$p,$b]as$t)if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))!==$t)throw new \RuntimeException('Pricing schema missing');
    \SockSpecsCN\Supply\with_lock('food-ai-pricing',static function()use($wpdb,$p){
        if(!$wpdb->get_var("SELECT id FROM $p LIMIT 1")&&!$wpdb->insert($p,['margin_bps'=>1000,'actor_id'=>get_current_user_id(),'created_at'=>gmdate('Y-m-d H:i:s')]))throw new \RuntimeException('Pricing initialization failed');
    });
}
function ai_policy(): array {
    global $wpdb;$row=$wpdb->get_row('SELECT * FROM '.ai_table('policies').' ORDER BY id DESC LIMIT 1',ARRAY_A);
    if(!$row)throw new \RuntimeException('AI pricing unavailable');return $row;
}
/** Exact fixed-point arithmetic: eight decimal CNY units, never per-call cent rounding. */
function ai_money_units(string $s): int {
    if(!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,8}))?$/D',$s,$m))throw new \InvalidArgumentException('金额格式无效。');
    return (int)$m[1]*100000000+(int)str_pad($m[2]??'',8,'0');
}
function ai_money_string(int $units): string {return intdiv($units,100000000).'.'.str_pad((string)($units%100000000),8,'0',STR_PAD_LEFT);}
function ai_month_cents(string $sum): int {return intdiv(ai_money_units($sum)+500000,1000000);}
function ai_projected_charge(?string $cost,int $bps): ?string {
    if($cost===null)return null;
    if($bps<0||$bps>9000)throw new \InvalidArgumentException('毛利率应在0%到90%之间。');
    $u=ai_money_units($cost);if($u>10000000000000)throw new \InvalidArgumentException('单次费用超出范围。');
    $den=10000-$bps;return ai_money_string(intdiv($u*10000+intdiv($den,2),$den));
}
function ai_month_bounds(string $month): array {
    if(!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month))throw new \InvalidArgumentException('请选择有效月份。');
    $start=new \DateTimeImmutable($month.'-01 00:00:00',new \DateTimeZone('Asia/Shanghai'));
    $utc=new \DateTimeZone('UTC');return [$start->setTimezone($utc)->format('Y-m-d H:i:s'),$start->modify('+1 month')->setTimezone($utc)->format('Y-m-d H:i:s')];
}
function ai_month_report(string $month): array {
    global $wpdb;[$start,$end]=ai_month_bounds($month);$t=ai_table('usage');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT user_id,COUNT(*) AS calls,COALESCE(SUM(estimated_cny),0) AS cost,COALESCE(SUM(projected_cny),0) AS projected,SUM(estimated_cny IS NULL) AS unknown,SUM(projected_cny IS NULL) AS unpriced FROM $t WHERE created_at >= %s AND created_at < %s GROUP BY user_id ORDER BY user_id",$start,$end),ARRAY_A);
    if($wpdb->last_error)throw new \RuntimeException('用量读取失败。');
    $tot=['calls'=>0,'cost_units'=>0,'charge_cents'=>0,'unknown'=>0,'unpriced'=>0];
    foreach($rows as&$r){$r['charge_cents']=ai_month_cents($r['projected']);$tot['calls']+=(int)$r['calls'];$tot['cost_units']+=ai_money_units($r['cost']);$tot['charge_cents']+=$r['charge_cents'];$tot['unknown']+=(int)$r['unknown'];$tot['unpriced']+=(int)$r['unpriced'];}unset($r);
    return ['users'=>$rows,'totals'=>$tot];
}
function ai_save_policy(string $percent,int $expected): void {
    if(!current_user_can('manage_options'))throw new \RuntimeException('没有管理权限。');
    if(!preg_match('/^(0|[1-9][0-9]?)(?:\.([0-9]{1,2}))?$/D',$percent,$m))throw new \InvalidArgumentException('请输入0到90之间的百分比，最多两位小数。');
    $bps=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');if($bps>9000)throw new \InvalidArgumentException('毛利率不能超过90%。');
    \SockSpecsCN\Supply\with_lock('food-ai-pricing',static function()use($bps,$expected){
        global $wpdb;$old=ai_policy();if((int)$old['id']!==$expected)throw new \RuntimeException('计价设置已被修改，请刷新后重试。');
        if((int)$old['margin_bps']===$bps)return;
        if(!$wpdb->insert(ai_table('policies'),['margin_bps'=>$bps,'actor_id'=>get_current_user_id(),'created_at'=>gmdate('Y-m-d H:i:s')]))throw new \RuntimeException('计价设置保存失败。');
    });
}
function ai_latest_bill(string $month): ?array {
    global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.ai_table('bills').' WHERE month=%s ORDER BY id DESC LIMIT 1',$month),ARRAY_A);
}
function ai_save_bill(string $month,string $provider,string $other,string $note,int $expected): void {
    if(!current_user_can('manage_options'))throw new \RuntimeException('没有管理权限。');ai_month_bounds($month);
    foreach([$provider,$other]as$s)if(!preg_match('/^(0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D',$s))throw new \InvalidArgumentException('请填写非负金额，最多两位小数；没有额外成本可填0。');
    $note=sanitize_textarea_field($note);if($note===''||mb_strlen($note)>1000)throw new \InvalidArgumentException('请简要记录账单来源和费用范围（最多1000字）。');
    \SockSpecsCN\Supply\with_lock('food-ai-pricing',static function()use($month,$provider,$other,$note,$expected){
        global $wpdb;$old=ai_latest_bill($month);if((int)($old['id']??0)!==$expected)throw new \RuntimeException('本月账单已被修改，请刷新后重试。');
        if(!$wpdb->insert(ai_table('bills'),['month'=>$month,'provider_cny'=>$provider,'other_cny'=>$other,'note'=>$note,'actor_id'=>get_current_user_id(),'created_at'=>gmdate('Y-m-d H:i:s')]))throw new \RuntimeException('账单保存失败。');
    });
}
add_action('admin_menu',static function():void {add_management_page('AI 计价与对账','AI 计价与对账','manage_options','sscn-food-ai-pricing',__NAMESPACE__.'\\ai_pricing_admin');});
function ai_pricing_admin(): void {
    if(!current_user_can('manage_options'))return;
    echo '<div class="wrap"><h1>AI 计价与对账</h1><p><a href="'.esc_url(admin_url('tools.php?page=sscn-food-ai')).'">查看调用用量</a> · 按用量计价；充值与实际扣费见“AI 余额与充值”。以下月度对照含历史试算和免费额度消耗，不代表实际收款。</p>';
    if(get_option('sscn_food_ai_schema')!=='2'){echo '<p>计价数据表尚未安装。</p></div>';return;}
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        check_admin_referer('sscn-food-ai-pricing');
        try{
            $field=static fn($k)=>is_string($_POST[$k]??null)?trim(wp_unslash($_POST[$k])):'';
            if($field('action')==='margin')ai_save_policy($field('margin'),absint($_POST['revision']??0));
            elseif($field('action')==='bill')ai_save_bill($field('month'),$field('provider'),$field('other'),$field('note'),absint($_POST['revision']??0));
            else throw new \InvalidArgumentException('无效操作。');
            echo '<div class="notice notice-success"><p>已保存。</p></div>';
        }catch(\Throwable $e){echo '<div class="notice notice-error"><p>'.esc_html($e->getMessage()).'</p></div>';}
    }
    $policy=ai_policy();$percent=number_format((int)$policy['margin_bps']/100,2,'.','');
    echo '<h2>新调用的计价规则</h2><p>拟收费用 = 模型成本估算 ÷（1 − 毛利率）。每次调用保留单价、用量和毛利率快照，余额按八位小数扣减；本页月度对照合计四舍五入到分。修改只影响新调用。</p><form method="post">';wp_nonce_field('sscn-food-ai-pricing');
    echo '<input type="hidden" name="action" value="margin"><input type="hidden" name="revision" value="'.esc_attr($policy['id']).'"><label>目标毛利率 <input name="margin" type="number" min="0" max="90" step="0.01" required value="'.esc_attr($percent).'"> %</label>';
    submit_button('保存新毛利率','primary','submit',false);echo '</form><p>当前规则下，模型成本 ¥2 对应拟收 ¥'.esc_html(number_format(ai_month_cents(ai_projected_charge('2',(int)$policy['margin_bps']))/100,2)).'。这是毛利率，不是成本加价率。</p>';
    $month=is_string($_GET['month']??null)?sanitize_text_field(wp_unslash($_GET['month'])):wp_date('Y-m',null,new \DateTimeZone('Asia/Shanghai'));
    try{$report=ai_month_report($month);}catch(\Throwable $e){echo '<p>'.esc_html($e->getMessage()).'</p></div>';return;}
    $t=$report['totals'];$bill=ai_latest_bill($month);
    echo '<h2>月度对账</h2><form><input type="hidden" name="page" value="sscn-food-ai-pricing"><label>北京时间月份 <input type="month" name="month" required value="'.esc_attr($month).'"></label> <button class="button">查询</button></form>';
    echo '<p>请求 '.esc_html((string)$t['calls']).' 次；已知模型成本估算 ¥'.esc_html(ai_money_string($t['cost_units'])).'；已计价部分拟收合计 ¥'.esc_html(number_format($t['charge_cents']/100,2)).'。</p>';
    $complete=$t['unknown']===0&&$t['unpriced']===0;
    echo '<p>费用未知 '.esc_html((string)$t['unknown']).' 次；未计价 '.esc_html((string)$t['unpriced']).' 次（包含未知费用或启用计价前的调用）。历史调用不会补收或重新定价。</p>';
    if($month>=wp_date('Y-m',null,new \DateTimeZone('Asia/Shanghai')))echo '<p><strong>本月尚未结束，以下结果为临时对照。</strong></p>';
    if($bill){
        $actual=ai_month_cents($bill['provider_cny'])+ai_month_cents($bill['other_cny']);$delta=$actual-ai_month_cents(ai_money_string($t['cost_units']));
        echo '<p>阿里云实际费用 ¥'.esc_html($bill['provider_cny']).'；其他成本 ¥'.esc_html($bill['other_cny']).'；总成本与模型估算的差额 ¥'.esc_html(number_format($delta/100,2)).'。</p>';
        if($complete&&$t['charge_cents']>0){$surplus=$t['charge_cents']-$actual;echo '<p><strong>模拟结余 ¥'.esc_html(number_format($surplus/100,2)).'；按实际总成本计算的模拟毛利率 '.esc_html(number_format($surplus/$t['charge_cents']*100,2)).'%</strong>（拟收合计减实际总成本；尚未实际收费）</p>';}
        else echo '<p>存在未计价调用或拟收合计为零，暂不计算模拟毛利率。</p>';
    }
    echo '<h3>录入本工具的实际费用</h3><p>只填写该月份饮食工具的费用，不要直接使用含其他项目的阿里云账户总账单。按实际优惠后的费用填写；支付手续费、分摊的服务器费用等可记在其他成本。每次修改保留历史版本。</p><form method="post">';wp_nonce_field('sscn-food-ai-pricing');
    echo '<input type="hidden" name="action" value="bill"><input type="hidden" name="month" value="'.esc_attr($month).'"><input type="hidden" name="revision" value="'.esc_attr((string)($bill['id']??0)).'">';
    foreach(['provider'=>['阿里云实际费用',$bill['provider_cny']??''],'other'=>['其他成本',$bill['other_cny']??'']]as$k=>$v)echo '<p><label>'.esc_html($v[0]).'（元） <input type="number" min="0" max="9999999" step="0.01" name="'.esc_attr($k).'" required value="'.esc_attr($v[1]).'"></label></p>';
    echo '<p><label>账单来源与费用范围<br><textarea name="note" rows="3" cols="60" maxlength="1000" required>'.esc_textarea($bill['note']??'').'</textarea></label></p>';submit_button('保存对账金额');echo '</form>';
    echo '<h3>每位用户本月模拟费用</h3><table class="widefat striped"><tr><th>用户</th><th>调用次数</th><th>已知模型成本</th><th>已计价部分拟收</th><th>未计价次数</th></tr>';
    foreach($report['users']as$r){$u=get_userdata((int)$r['user_id']);echo '<tr><td>'.esc_html(($u?$u->display_name:'已删除用户').' #'.$r['user_id']).'</td><td>'.esc_html($r['calls']).'</td><td>¥'.esc_html($r['cost']).'</td><td>¥'.esc_html(number_format($r['charge_cents']/100,2)).'</td><td>'.esc_html($r['unpriced']).'</td></tr>';}echo '</table>';
    global $wpdb;echo '<details><summary>最近50次计价设置及本月账单修订</summary><ul>';
    foreach($wpdb->get_results('SELECT * FROM '.ai_table('policies').' ORDER BY id DESC LIMIT 50',ARRAY_A)as$r)echo '<li>'.esc_html('规则 #'.$r['id'].' · '.$r['created_at'].' UTC · 管理员 #'.$r['actor_id'].' · '.number_format((int)$r['margin_bps']/100,2).'%').'</li>';
    foreach($wpdb->get_results($wpdb->prepare('SELECT * FROM '.ai_table('bills').' WHERE month=%s ORDER BY id DESC LIMIT 50',$month),ARRAY_A)as$r)echo '<li>'.esc_html('账单 #'.$r['id'].' · '.$r['created_at'].' UTC · 管理员 #'.$r['actor_id'].' · 阿里云 ¥'.$r['provider_cny'].' + 其他 ¥'.$r['other_cny'].' · '.$r['note']).'</li>';
    echo '</ul></details><p>实际账单用于核对，不会分摊修改用户的历史费用。后续调用按新毛利率计价。用户删除或隐私擦除会移除其用量，本页会相应重算；账单修订记录仍保留。此页不是财务结算凭证。</p></div>';
}
