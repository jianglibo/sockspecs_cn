<?php
use SockSpecsCN\Supply as S;
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function sl_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
function sl_no($f,$m){try{$f();}catch(Throwable $e){echo "PASS $m\n";return;}throw new RuntimeException($m);}
$staff=get_current_user_id();$suppliers=[];$users=[];$oldGet=$_GET;$oldRequest=$_REQUEST;
$guard=static function(){throw new RuntimeException('No external HTTP');};add_filter('pre_http_request',$guard,99);add_filter('pre_wp_mail','__return_true',99);
try {
 foreach(['A','B'] as $n){$sid=wp_insert_post(['post_type'=>'pc_supplier','post_status'=>'private','post_title'=>'LEDGER FIXTURE '.$n]);$suppliers[]=$sid;$u=wp_insert_user(['user_login'=>'ledger_'.bin2hex(random_bytes(6)),'user_pass'=>wp_generate_password(),'role'=>'customer']);$users[]=$u;update_post_meta($sid,'_sscn_supply_enabled','yes');update_post_meta($sid,'_sscn_supply_users',[$u]);}
 [$sa,$sb]=$suppliers;[$ua,$ub]=$users;
 $today=current_time('Y-m-d');$prior=wp_date('Y-m-d',time()-DAY_IN_SECONDS);$earlier=wp_date('Y-m-d',time()-2*DAY_IN_SECONDS);
 $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a+o0AAAAASUVORK5CYII=');$png.='local-'.wp_generate_uuid4();$proof=S\ledger_proof_bytes($png,'测试转账.png');
 sl_no(fn()=>S\ledger_proof_bytes('<svg><script>alert(1)</script></svg>','evil.png'),'script disguised as image rejected');sl_no(fn()=>S\ledger_proof_bytes(str_repeat('a',3*1024*1024+1),'big.pdf'),'oversize receipt rejected');
 $input=['request_id'=>wp_generate_uuid4(),'kind'=>'payment','amount'=>'1000.00','entry_date'=>$earlier,'method'=>'bank','reference'=>'TEST-BANK-001','note'=>'预付款测试'];
 sl_no(fn()=>S\ledger_record($sa,$input),'payment requires receipt');
 $id=S\ledger_record($sa,$input,$proof);sl_ok($id===S\ledger_record($sa,$input,$proof),'duplicate submission returns same record');
 $dup=$input;$dup['request_id']=wp_generate_uuid4();sl_no(fn()=>S\ledger_record($sa,$dup,$proof),'same receipt or reference blocked');sl_no(fn()=>S\ledger_record($sb,$dup,$proof),'cross-supplier duplicate payment blocked');
 sl_ok(wp_delete_post($sa,true)===false&&get_post($sa),'supplier with ledger cannot be deleted');
 $q=S\ledger_query($sa,[]);sl_ok($q['current']===-100000&&$q['paid']===100000&&$q['count']===1,'1000 yuan prepayment leaves credit of 1000');
 $adjust=['kind'=>'adjustment','amount'=>'300','entry_date'=>$prior,'note'=>'供货费用测试','request_id'=>wp_generate_uuid4()];S\ledger_record($sa,$adjust);
 sl_ok(S\ledger_query($sa,[])['current']===-70000,'300 cost consumes credit leaving 700');
 $adjust['request_id']=wp_generate_uuid4();$adjust['entry_date']=$today;$adjust['amount']='900';$adjustId=S\ledger_record($sa,$adjust);sl_ok(S\ledger_query($sa,[])['current']===20000,'next 900 cost produces payable 200');
 $period=S\ledger_query($sa,['from'=>$today,'to'=>$today]);sl_ok($period['opening']===-70000&&$period['charges']===90000&&$period['closing']===20000,'date filter carries prior period opening balance and inclusive end');
 sl_no(fn()=>S\ledger_query($sa,['from'=>'2026-02-30']),'invalid calendar date rejected');sl_no(fn()=>S\ledger_query($sa,['from'=>$today,'to'=>$prior]),'reversed period rejected');
 $rev=['kind'=>'reversal','entry_date'=>$today,'reversal_of'=>$adjustId,'note'=>'金额填写错误','request_id'=>wp_generate_uuid4()];S\ledger_record($sa,$rev);sl_ok(S\ledger_query($sa,[])['current']===-70000,'reversal preserves original and cancels effect');
 $rev['request_id']=wp_generate_uuid4();sl_no(fn()=>S\ledger_record($sa,$rev),'same row cannot be reversed twice');sl_no(fn()=>S\ledger_record($sb,$rev),'reversal cannot target another supplier');
 wp_set_current_user($ua);sl_ok(S\ledger_evidence($id)['proof_data']===$proof['proof_data'],'linked supplier can read only own receipt');
 sl_no(fn()=>S\ledger_record($sa,$input,$proof),'supplier cannot register money');sl_no(fn()=>S\ledger_query($sb,[]),'supplier cannot inspect other ledger');
 $_GET=['view'=>'settlements','supplier'=>$sa];$_REQUEST=$_GET;ob_start();S\portal_content();$html=ob_get_clean();sl_ok(str_contains($html,'预付余额 ¥700.00')&&str_contains($html,'查看凭证')&&!str_contains($html,'保存记录')&&!str_contains($html,'登记冲销')&&!str_contains($html,$proof['proof_data']),'supplier read-only account excludes mutation forms and raw evidence');
 wp_set_current_user($ub);sl_no(fn()=>S\ledger_evidence($id),'other supplier cannot retrieve evidence by ID');wp_set_current_user(0);sl_no(fn()=>S\ledger_evidence($id),'anonymous evidence denied');
 wp_set_current_user($ua);update_post_meta($sa,'_sscn_supply_users',[]);sl_no(fn()=>S\ledger_evidence($id),'unlink immediately revokes evidence access');update_post_meta($sa,'_sscn_supply_users',[$ua]);
 wp_set_current_user($staff);$before=S\ledger_query($sa,[])['count'];sl_no(function()use($sa,$today){S\ledger_transaction(function()use($sa,$today){S\ledger_insert(['supplier_id'=>$sa,'kind'=>'adjustment','bucket'=>'charge','amount'=>123,'entry_date'=>$today,'source_key'=>'rollback:'.wp_generate_uuid4(),'note'=>'rollback']);throw new RuntimeException('forced rollback');});},'transaction failure rolls back');sl_ok(S\ledger_query($sa,[])['count']===$before,'failed transaction leaves no phantom charge');
 $rev=['kind'=>'reversal','entry_date'=>$today,'reversal_of'=>$id,'note'=>'付款记录错误重录','request_id'=>wp_generate_uuid4()];S\ledger_record($sa,$rev);$dup['entry_date']=$today;S\ledger_record($sa,$dup,$proof);sl_ok(S\ledger_query($sa,[])['current']===-70000,'reversed payment can be corrected with same receipt without double count');
 $pdf=S\ledger_proof_bytes("%PDF-1.4\n% local test only\n%%EOF",'退款凭证.pdf');$ret=['kind'=>'cash_return','amount'=>'100','entry_date'=>$today,'method'=>'bank','reference'=>'RETURN-1','note'=>'退回预付款','request_id'=>wp_generate_uuid4()];S\ledger_record($sa,$ret,$pdf);sl_ok(S\ledger_query($sa,[])['current']===-60000,'supplier cash return reduces credit');
 $_GET=['supplier'=>$sa];ob_start();S\ledger_admin_page();$html=ob_get_clean();sl_ok(str_contains($html,'enctype="multipart/form-data"')&&str_contains($html,'sscn_ledger_record')&&str_contains($html,'_wpnonce')&&str_contains($html,'登记冲销'),'admin has nonce-protected evidence form and append-only corrections');
 global $wpdb;$engine=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s',$wpdb->esc_like(S\ledger_table())));sl_ok($engine->Engine==='InnoDB','ledger uses transactional storage');
}finally{wp_set_current_user($staff);$_GET=$oldGet;$_REQUEST=$oldRequest;global $wpdb;foreach($suppliers as $sid){$wpdb->delete(S\ledger_table(),['supplier_id'=>$sid]);wp_delete_post($sid,true);}require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $uid)wp_delete_user($uid);remove_filter('pre_http_request',$guard,99);remove_filter('pre_wp_mail','__return_true',99);}
