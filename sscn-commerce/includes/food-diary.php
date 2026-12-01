<?php
/** Private daily intake, immutable historical target snapshots and explicit edits. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
const DIARY_META = '_sscn_food_diary_v1';
function diary(?int $id = null): array {
    $id ??= get_current_user_id();
    $v = $id ? get_user_meta($id, DIARY_META, true) : null;
    return is_array($v) ? $v : ['revision'=>0,'settings'=>null,'days'=>[]];
}
function diary_number($n, float $min, float $max, bool $nullable = false): ?float {
    if ($nullable && $n === null) return null;
    if ((!is_int($n) && !is_float($n)) || !is_finite((float)$n) || $n < $min || $n > $max) throw new \InvalidArgumentException('请检查热量、蛋白质和数量的填写范围。');
    return round((float)$n, 2);
}
function diary_text($s, int $max, bool $required = false): string {
    if (!is_string($s) || mb_strlen($s) > $max || $s !== wp_strip_all_tags($s) || ($required && trim($s) === '')) throw new \InvalidArgumentException('请填写简短的纯文字名称或说明。');
    return trim($s);
}
function diary_settings($v): array {
    if (!is_array($v)) throw new \InvalidArgumentException('请先设定每日目标。');
    $out = ['rest'=>diary_number($v['rest']??null, 100, 10000), 'training'=>diary_number($v['training']??null,100,10000), 'protein'=>diary_number($v['protein']??null,1,500)];
    // Optional estimate inputs are private and never sent to an AI provider.
    $out['profile'] = isset($v['profile']) && is_array($v['profile']) ? profile($v['profile']) : null;
    return $out;
}
function diary_day(array $doc, string $date): array {
    return $doc['days'][$date] ?? ['type'=>'rest','targets'=>$doc['settings'],'entries'=>[]];
}
function diary_entry($v): array {
    if (!is_array($v) || !is_string($v['id']??null) || !preg_match('/^d_[a-f0-9]{32}$/D',$v['id'])) throw new \InvalidArgumentException('记录编号无效。');
    if (!is_string($v['time']??null) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$v['time'])) throw new \InvalidArgumentException('请选择有效的时间。');
    $mode=$v['nutritionMode']??'auto';
    if(!in_array($mode,['auto','manual'],true))throw new \InvalidArgumentException('计算方式无效。');
    $out = ['id'=>$v['id'],'time'=>$v['time'],'name'=>diary_text($v['name']??null,100,true),'amount'=>diary_text($v['amount']??'',100),'kcal'=>diary_number($v['kcal']??null,0,10000),'protein'=>diary_number($v['protein']??null,0,500,true),'source'=>'manual'];
    if (($v['source']??'manual') === 'reference') {
        $food = catalog_food(is_string($v['foodId']??null)?$v['foodId']:'');
        if(!$food)foreach (library()['foods'] as $f) if ($f['id'] === ($v['foodId']??'')) { $food=$f; break; }
        if (!$food) throw new \InvalidArgumentException('食物已不存在，请手动填写本次摄入。');
        $g = diary_number($v['grams']??null,.1,10000);
        $portion=null;
        if(isset($v['portion'])){
            $p=food_portion($food);$raw=$v['portion'];
            if(!is_array($raw)||!in_array($raw['unit']??null,['g',$p['unit']],true))throw new \InvalidArgumentException('请检查份量单位。');
            $q=diary_number($raw['quantity']??null,.001,10000);$unit=$raw['unit'];
            $g=diary_number(round($q*($unit==='g'?1:$p['gramsPerUnit']),3),.1,10000);
            $portion=['quantity'=>$q,'unit'=>$unit];
        }
        $out = array_merge($out,['name'=>$food['name'],'amount'=>$g.' g · '.$food['state'],'kcal'=>round($food['kcal']*$g/100,2),'protein'=>round($food['protein']*$g/100,2),'source'=>'reference','foodId'=>$food['id'],'grams'=>$g,'reference'=>['source'=>$food['source']??'个人食物','version'=>$food['sourceVersion']??'','kcalPer100g'=>$food['kcal'],'proteinPer100g'=>$food['protein'],'name'=>$food['name'],'state'=>$food['state'],'portion'=>food_portion($food)]]);
        if($portion){$out['portion']=$portion;$out['amount']=$q.' '.$unit.($unit==='g'?'':'（约 '.$g.' g）').' · '.$food['state'];}
    }
    if(($v['source']??'')==='ai'){
        $out['source']='ai';$out['amount']=diary_text($v['amount']??'',100);
        $out['aiNote']=diary_text($v['aiNote']??'',240);
    }
    if($mode==='manual'){
        $out['nutritionMode']='manual';$out['name']=diary_text($v['name']??null,100,true);
        $out['kcal']=diary_number($v['kcal']??null,0,10000);$out['protein']=diary_number($v['protein']??null,0,500,true);
    }
    diary_number($out['kcal'],0,10000);
    diary_number($out['protein'],0,500,true);
    if ($out['protein']!==null && $out['kcal']+5 < $out['protein']*4) throw new \InvalidArgumentException('热量低于这些蛋白质本身提供的能量，请核对单位。');
    return $out;
}
function change_diary(array $doc, array $in): array {
    $action = $in['action']??'';
    if ($action === 'clear') { $doc['days']=[]; $doc['settings']=null; }
    elseif ($action === 'settings') {
        $date = weight_date($in['date']??null,$in['offset']??null);
        if ($date !== gmdate('Y-m-d',time()-$in['offset']*60)) throw new \InvalidArgumentException('目标设置只应用到今天和以后的日期。');
        $doc['settings']=diary_settings($in['settings']??null);
        $day=diary_day($doc,$date);$day['targets']=$doc['settings'];$doc['days'][$date]=$day;
    } elseif (in_array($action,['type','entry_save','entries_save','entry_delete'],true)) {
        $date=weight_date($in['date']??null,$in['offset']??null);$day=diary_day($doc,$date);
        if ($action==='type') {
            if (!in_array($in['type']??null,['rest','training'],true)) throw new \InvalidArgumentException('请选择运动日或休息日。');
            $day['type']=$in['type'];
        } elseif ($action==='entry_delete') {
            $index=array_search($in['id']??'',array_column($day['entries'],'id'),true);
            if($index===false)throw new \InvalidArgumentException('记录不存在，请刷新后再试。');
            array_splice($day['entries'],$index,1);
        } else {
            
            $batch=$action==='entries_save'?($in['entries']??null):[$in['entry']??null];
            if(!is_array($batch)||!array_is_list($batch)||count($batch)<1||count($batch)>12)throw new \InvalidArgumentException('每次可保存1至12条记录。');
            foreach($batch as $candidate){
            $entry=diary_entry($candidate);$index=array_search($entry['id'],array_column($day['entries'],'id'),true);
            if($index===false) {
                if(count($day['entries'])>=100)throw new \InvalidArgumentException('每天最多保存100条记录。');
                $count=array_sum(array_map(static fn($d)=>count($d['entries']),$doc['days']));
                if($count>=10000)throw new \InvalidArgumentException('记录已达上限，请先导出并清理旧记录。');
                $day['entries'][]=$entry;
            } else $day['entries'][$index]=$entry;
            }
            usort($day['entries'],static fn($a,$b)=>strcmp($a['time'],$b['time'])?:strcmp($a['id'],$b['id']));
        }
        $doc['days'][$date]=$day;
    } else throw new \InvalidArgumentException('未知操作。');
    if(count($doc['days'])>5000)throw new \InvalidArgumentException('记录日期已达上限。');
    $doc['revision']++;return $doc;
}
function diary_response(array $doc, string $date): array {
        $days=$doc['days'];krsort($days);$recent=[];$seen=[];
    foreach($days as $day) foreach(array_reverse($day['entries']) as $entry) {
        $key=$entry['name'].'|'.$entry['amount'];if(isset($seen[$key]))continue;$seen[$key]=true;$recent[]=$entry;if(count($recent)>=10)break 2;
    }
    // Personal ranking from the last 90 calendar days, never edits the shared catalogue.
    $frequency=[];$cutoff=gmdate('Y-m-d',strtotime($date.' UTC')-89*DAY_IN_SECONDS);
    foreach($days as $d=>$day){if($d<$cutoff||$d>$date)continue;foreach($day['entries'] as $entry){if(($entry['source']??'')==='reference'&&!empty($entry['foodId'])){$id=(string)$entry['foodId'];$frequency[$id]=($frequency[$id]??0)+1;}}}
    arsort($frequency);$frequency=array_slice($frequency,0,50,true);$frequent=[];$own=array_column(library()['foods'],null,'id');
    foreach(array_slice(array_keys($frequency),0,8) as $id){$f=catalog_food((string)$id);if(!$f)$f=$own[(string)$id]??null;if($f)$frequent[]=$f;}
    return ['revision'=>$doc['revision'],'settings'=>$doc['settings'],'date'=>$date,'day'=>diary_day($doc,$date),'recent'=>$recent,'foodFrequency'=>(object)$frequency,'frequentFoods'=>$frequent];
}
add_action('rest_api_init',static function():void {
    register_rest_route('sscn/v1','/food-diary',[
        'methods'=>['GET','POST'],'permission_callback'=>static fn()=>is_user_logged_in(),
        'callback'=>static function(\WP_REST_Request $r) {
            try {
                $offset=$r->get_method()==='GET' ? filter_var($r->get_param('offset'),FILTER_VALIDATE_INT) : ($r->get_json_params()['offset']??null);
                $date=weight_date($r->get_param('date'),$offset);
                if($r->get_method()==='GET')$doc=diary();
                else {
                    if(strlen($r->get_body())>10000)return new \WP_Error('diary_size','提交内容过大。',['status'=>413]);
                    $in=$r->get_json_params();if(!is_array($in))throw new \InvalidArgumentException('请求格式无效。');
                    $doc=\SockSpecsCN\Supply\with_lock('food-diary-'.get_current_user_id(),static function()use($in) {
                        wp_cache_delete(get_current_user_id(),'user_meta');$old=diary();
                        if(($in['revision']??null)!==$old['revision'])return new \WP_Error('diary_conflict','记录已在其他页面更新，请刷新记录后再保存。',['status'=>409]);
                        $new=change_diary($old,$in);
                        if(!update_user_meta(get_current_user_id(),DIARY_META,$new))throw new \RuntimeException('Save failed');
                        return $new;
                    });
                }
                if(is_wp_error($doc))return $doc;
                $response=new \WP_REST_Response($r->get_method()==='GET' && $r->get_param('export')==='1' ? ['export'=>$doc] : diary_response($doc,$date));$response->header('Cache-Control','private, no-store');return $response;
            } catch(\InvalidArgumentException $e){return new \WP_Error('diary_invalid',$e->getMessage(),['status'=>400]);}
            catch(\Throwable $e){return new \WP_Error('diary_save','暂时无法保存，请重试。',['status'=>500]);}
        }
    ]);
});
