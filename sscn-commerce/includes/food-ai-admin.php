<?php
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
add_action('admin_menu',static function():void {add_management_page('饮食 AI 用量','饮食 AI 用量','manage_options','sscn-food-ai',__NAMESPACE__.'\\ai_admin');});
function ai_admin(): void {
    if(!current_user_can('manage_options'))return;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        check_admin_referer('sscn-food-ai-limits');$limits=[];
        foreach(['user_minute'=>[1,20],'user_day'=>[1,1000],'site_day'=>[1,100000],'concurrent'=>[1,30]]as$k=>$range)$limits[$k]=max($range[0],min($range[1],(int)($_POST[$k]??$range[0])));
        update_option('sscn_food_ai_limits',$limits,false);
    }
    echo '<div class="wrap"><h1>饮食 AI 用量</h1><p>记录实际接口请求，启用预付费后的调用从 AI 额度扣除。金额按调用时公开单价估算；缓存优惠、免费额度及账户折扣以阿里云账单为准。未知用量不能视为零费用。时间为 UTC。</p>';
    echo '<p><a class="button" href="'.esc_url(admin_url('tools.php?page=sscn-food-ai-pricing')).'">计价与月度对账</a></p>';
    if(!get_option('sscn_food_ai_schema')){echo '<p>用量表尚未安装。</p></div>';return;}
    global $wpdb;$t=ai_table('usage');$from=sanitize_text_field(wp_unslash($_GET['from']??gmdate('Y-m-01')));$to=sanitize_text_field(wp_unslash($_GET['to']??gmdate('Y-m-d')));
    foreach(['from','to']as$key)if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',${$key}))${$key}=gmdate('Y-m-d');
    $uid=absint($_GET['user_id']??0);$page=max(1,absint($_GET['paged']??1));
    echo '<form><input type="hidden" name="page" value="sscn-food-ai"><label>开始日期 <input type="date" name="from" value="'.esc_attr($from).'"></label> <label>结束日期 <input type="date" name="to" value="'.esc_attr($to).'"></label> <label>用户ID <input type="number" min="0" name="user_id" value="'.esc_attr((string)$uid).'"></label> <button class="button">查询</button></form>';
    $where=$wpdb->prepare('created_at >= %s AND created_at <= %s',$from.' 00:00:00',$to.' 23:59:59');if($uid)$where.=$wpdb->prepare(' AND user_id=%d',$uid);
    $tot=$wpdb->get_row("SELECT COUNT(*) AS calls,SUM(estimated_cny) AS cost,SUM(estimated_cny IS NULL) AS unknown FROM $t WHERE $where",ARRAY_A);
    echo '<p>请求 '.esc_html($tot['calls']).' 次 · 已知费用估算 ¥'.esc_html(number_format((float)$tot['cost'],6)).' · 用量/费用未知 '.esc_html((string)$tot['unknown']).' 次</p>';
    echo '<h2>按用户汇总（当前筛选）</h2><table class="widefat striped"><thead><tr><th>用户</th><th>请求次数</th><th>输入 / 输出 tokens</th><th>语音秒数</th><th>估算费用</th><th>未知次数</th></tr></thead><tbody>';
    $rows=$wpdb->get_results("SELECT user_id,COUNT(*) AS calls,SUM(input_tokens) AS input_tokens,SUM(output_tokens) AS output_tokens,SUM(audio_seconds) AS audio_seconds,SUM(estimated_cny) AS cost,SUM(estimated_cny IS NULL) AS unknown FROM $t WHERE $where GROUP BY user_id ORDER BY calls DESC LIMIT 100",ARRAY_A);
    foreach($rows as$row){$u=get_userdata((int)$row['user_id']);$url=add_query_arg(['page'=>'sscn-food-ai','user_id'=>$row['user_id'],'from'=>$from,'to'=>$to],admin_url('tools.php'));echo '<tr><td><a href="'.esc_url($url).'">'.esc_html(($u?$u->display_name:'已删除用户').' #'.$row['user_id']).'</a></td><td>'.esc_html($row['calls']).'</td><td>'.esc_html($row['input_tokens'].' / '.$row['output_tokens']).'</td><td>'.esc_html((string)$row['audio_seconds']).'</td><td>¥'.esc_html(number_format((float)$row['cost'],6)).'</td><td>'.esc_html($row['unknown']).'</td></tr>';}
    echo '</tbody></table><h2>调用明细</h2><table class="widefat striped"><thead><tr><th>时间 / 用户</th><th>类型 / 模型</th><th>状态</th><th>用量 / 估算费用</th><th>请求凭据</th></tr></thead><tbody>';
    $rows=$wpdb->get_results("SELECT * FROM $t WHERE $where ORDER BY id DESC LIMIT 50 OFFSET ".(($page-1)*50),ARRAY_A);
    foreach($rows as$row){$states=['pending'=>'待核对','responded'=>'已响应','rejected'=>'被拒绝','unknown'=>'结果未知'];echo '<tr><td>'.esc_html($row['created_at'].' / #'.$row['user_id']).'</td><td>'.esc_html($row['kind'].' / '.$row['model']).'</td><td>'.esc_html($states[$row['status']]??$row['status']).'</td><td>'.esc_html(($row['input_tokens']??'—').' / '.($row['output_tokens']??'—').' tokens; '.($row['audio_seconds']??'—').' 秒; '.($row['estimated_cny']===null?'费用未知':'¥'.$row['estimated_cny'])).'</td><td><details><summary>查看</summary><p>'.esc_html($row['provider_id']).'</p><pre style="white-space:pre-wrap">'.esc_html($row['usage_json']??'未返回用量').'</pre><p>'.esc_html($row['pricing']).'</p><p>拟收：'.esc_html($row['projected_cny']??'未计价').'</p></details></td></tr>';}
    echo '</tbody></table><p>';foreach(['上一页'=>max(1,$page-1),'下一页'=>$page+1]as$label=>$p)echo '<a class="button" href="'.esc_url(add_query_arg(['paged'=>$p])).'">'.esc_html($label).'</a> ';echo '</p><h2>防止异常调用</h2><p>这是运行保护，不是收费套餐。数据库搜索不计入 AI 请求。</p><form method="post">';wp_nonce_field('sscn-food-ai-limits');$l=ai_limits();foreach(['user_minute'=>'每人每分钟','user_day'=>'每人滚动24小时','site_day'=>'全站滚动24小时','concurrent'=>'全站同时处理']as$k=>$label)echo '<p><label>'.esc_html($label).' <input type="number" min="1" name="'.esc_attr($k).'" value="'.esc_attr((string)$l[$k]).'"></label></p>';submit_button('保存调用上限');echo '</form></div>';
}
add_filter('wp_privacy_personal_data_erasers',static function($all){$all['sscn-food-ai']=['eraser_friendly_name'=>'饮食 AI 用量','callback'=>static function($email,$page=1){$u=get_user_by('email',$email);if($u)ai_delete_user((int)$u->ID);return ['items_removed'=>(bool)$u,'items_retained'=>(bool)($u&&wallet_ready()),'messages'=>$u&&wallet_ready()?['充值及扣费关联用量保留用于账目核对。']:[],'done'=>true];}];return $all;});
add_filter('wp_privacy_personal_data_exporters',static function($all){$all['sscn-food-ai']=['exporter_friendly_name'=>'饮食 AI 用量','callback'=>static function($email,$page=1){$u=get_user_by('email',$email);$data=[];if($u&&get_option('sscn_food_ai_schema')){global $wpdb;$t=ai_table('usage');$rows=$wpdb->get_results($wpdb->prepare("SELECT id,created_at,kind,model,status,usage_json,estimated_cny,pricing,projected_cny FROM $t WHERE user_id=%d ORDER BY id LIMIT 100 OFFSET %d",$u->ID,(max(1,$page)-1)*100),ARRAY_A);foreach($rows as$row)$data[]=['group_id'=>'food-ai','group_label'=>'饮食 AI 用量','item_id'=>'ai-'.$row['id'],'data'=>array_map(static fn($k,$v)=>['name'=>$k,'value'=>(string)$v],array_keys($row),array_values($row))];}return ['data'=>$data,'done'=>count($data)<100];}];return $all;});
