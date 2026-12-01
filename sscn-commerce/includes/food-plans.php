<?php
/** Private profiles, food labels and immutable-at-rest plan snapshots. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
const STORE = '_sscn_food_library_v2';
function profile(array $v): array {
    $out = [];
    foreach (['weight'=>[20,300], 'factor'=>[.1,3], 'proteinTarget'=>[1,500], 'calorieTarget'=>[100,10000], 'height'=>[100,230], 'age'=>[18,100]] as $key=>[$min,$max]) {
        $n=$v[$key]??null;
        if ($n===null && $key!=='factor') { $out[$key]=null; continue; }
        if ((!is_int($n)&&!is_float($n))||!is_finite((float)$n)||$n<$min||$n>$max||($key==='age'&&floor($n)!=$n)) throw new \InvalidArgumentException('请检查体重、年龄、身高或目标范围。');
        $out[$key]=(float)$n;
    }
    foreach (['bodyState'=>['','slim','fat','recomp','maintain'], 'sex'=>['','male','female'], 'activity'=>['','1.2','1.4','1.6','1.8'], 'exerciseHabit'=>['','low','active','strength'], 'trainingActivity'=>['','1.2','1.4','1.6','1.8'], 'proteinMode'=>['weight','direct']] as $key=>$allowed) {
        $s=$v[$key]??($key==='proteinMode'?'weight':'');
        if (!is_string($s)||!in_array($s,$allowed,true)) throw new \InvalidArgumentException('目标设置无效。');
        $out[$key]=$s;
    }
    return $out;
}
function private_food($v): array {
    if (!is_array($v)||!is_string($v['id']??null)||!preg_match('/^c_[a-f0-9]{16}$/D',$v['id'])) throw new \InvalidArgumentException('自定义食物编号无效。');
    $name=$v['name']??''; $state=$v['state']??'';
    if (!is_string($name)||!is_string($state)||trim($name)===''||mb_strlen($name)>60||mb_strlen($state)>30||$name!==wp_strip_all_tags($name)||$state!==wp_strip_all_tags($state)) throw new \InvalidArgumentException('请填写食物名称和简短的称量状态，不要输入网页代码。');
    foreach (['protein'=>100,'kcal'=>900] as $key=>$max) {
        $n=$v[$key]??null;
        if ((!is_int($n)&&!is_float($n))||!is_finite((float)$n)||$n<0||$n>$max) throw new \InvalidArgumentException('请填写每100克的蛋白质（0–100 g）和热量（0–900千卡）。');
    }
    if($v['kcal']+5<$v['protein']*4)throw new \InvalidArgumentException('请核对能量单位，热量低于蛋白质本身提供的能量。');
    return ['id'=>$v['id'],'name'=>trim($name),'state'=>trim($state)?:'按包装标签','protein'=>(float)$v['protein'],'kcal'=>(float)$v['kcal'],'category'=>'我的食物','unit'=>'g','unitGrams'=>1];
}
function library(?int $id = null): array {
    $id ??= get_current_user_id();
    $v=$id?get_user_meta($id,STORE,true):null;
    if (is_array($v)&&($v['version']??0)===2) {
        // Only load usable plans; removed catalogue entries have no fallback values.
        $v['plans']=array_values(array_filter($v['plans'],static function($plan){
            try { validate($plan['settings']); return true; } catch(\Throwable $e) { return false; }
        }));
        if(!in_array($v['activeId'],array_column($v['plans'],'id'),true))$v['activeId']=$v['plans'][0]['id']??'';
        return $v;
    }
    $base=['version'=>2,'revision'=>0,'profile'=>null,'foods'=>[],'plans'=>[],'activeId'=>''];
    // Read-only migration view: first successful write persists it, keeping v1 as backup.
    $legacy=$id?get_user_meta($id,META,true):null;
    if($legacy)try{
        $s=validate($legacy);$base['profile']=profile($s);
        $base['plans'][]=['id'=>'legacy','name'=>'原来的常用搭配','settings'=>$s,'updatedAt'=>''];$base['activeId']='legacy';
    }catch(\Throwable $e){}
    return $base;
}
function modify_library(array $doc, array $input): array {
    $action=$input['action']??'';
    if($action==='profile') $doc['profile']=profile(is_array($input['profile']??null)?$input['profile']:[]);
    elseif($action==='food_save') {
        $food=private_food($input['food']??null);$index=array_search($food['id'],array_column($doc['foods'],'id'),true);
        if($index===false){if(count($doc['foods'])>=30)throw new \InvalidArgumentException('最多保存30种个人食物。');$doc['foods'][]=$food;}else $doc['foods'][$index]=$food;
    } elseif($action==='food_delete') {
        $doc['foods']=array_values(array_filter($doc['foods'],static fn($f)=>$f['id']!==($input['id']??'')));
    } elseif($action==='plan_save') {
        $name=$input['name']??'';
        if(!is_string($name)||trim($name)===''||mb_strlen($name)>40||wp_strip_all_tags($name)!==$name)throw new \InvalidArgumentException('请填写40字以内的方案名称。');
        $settings=validate($input['settings']??null);
        if(!$settings['items'])throw new \InvalidArgumentException('请先选择食物。');
        if(($settings['mode']==='kcal'&&$settings['calorieTarget']===null)||($settings['mode']==='protein'&&($settings['proteinMode']==='weight'?$settings['weight']===null:$settings['proteinTarget']===null)))throw new \InvalidArgumentException('请先填写计算目标。');
        $id=$input['id']??'';$index=array_search($id,array_column($doc['plans'],'id'),true);
        if($id!==''&&$index===false)throw new \InvalidArgumentException('此方案已不存在，请另存为新方案。');
        if($id==='') {if(count($doc['plans'])>=20)throw new \InvalidArgumentException('最多保存20套方案，请先删除不需要的方案。');$id='p_'.bin2hex(random_bytes(8));}
        $plan=['id'=>$id,'name'=>trim($name),'settings'=>$settings,'updatedAt'=>gmdate('c')];
        if($index===false)$doc['plans'][]=$plan;else $doc['plans'][$index]=$plan;
        $doc['activeId']=$id;
        // Carry user-added labels into their private library without overwriting newer labels.
        foreach($settings['customFoods'] as $food) if(!in_array($food['id'],array_column($doc['foods'],'id'),true)&&count($doc['foods'])<30)$doc['foods'][]=$food;
    } elseif($action==='plan_delete') {
        $id=$input['id']??'';$doc['plans']=array_values(array_filter($doc['plans'],static fn($p)=>$p['id']!==$id));
        if($doc['activeId']===$id)$doc['activeId']=$doc['plans'][0]['id']??'';
    } elseif($action==='clear') {
        $doc=array_merge($doc,['profile'=>null,'foods'=>[],'plans'=>[],'activeId'=>'']);
    } else throw new \InvalidArgumentException('未知操作。');
    $doc['revision']++;return $doc;
}
add_action('rest_api_init',static function():void{
    register_rest_route('sscn/v1','/food-library',[
        'methods'=>['GET','POST'],'permission_callback'=>static fn()=>is_user_logged_in(),
        'callback'=>static function(\WP_REST_Request $request){
            if($request->get_method()==='GET')$data=library();
            else {
                if(strlen($request->get_body())>48000)return new \WP_Error('food_size','提交内容过大。',['status'=>413]);
                $input=$request->get_json_params();
                if(!is_array($input))return new \WP_Error('food_input','请求格式无效。',['status'=>400]);
                try{$data=\SockSpecsCN\Supply\with_lock('food-library-'.get_current_user_id(),static function()use($input){
                    wp_cache_delete(get_current_user_id(),'user_meta');
                    $old=library();
                    if(($input['revision']??null)!==$old['revision'])return new \WP_Error('food_conflict','其他页面已更新设置。请先重新载入已保存数据；本页搭配会保留。',['status'=>409]);
                    $new=modify_library($old,$input);
                    if(!update_user_meta(get_current_user_id(),STORE,$new))throw new \RuntimeException('保存失败，请重试。');
                    if(($input['action']??'')==='clear')delete_user_meta(get_current_user_id(),META);
                    return $new;
                });}catch(\InvalidArgumentException $e){return new \WP_Error('food_invalid',$e->getMessage(),['status'=>400]);}
                catch(\Throwable $e){return new \WP_Error('food_save','暂时无法保存，请重试。',['status'=>500]);}
            }
            if(is_wp_error($data))return $data;
            $response=new \WP_REST_Response(['library'=>$data]);$response->header('Cache-Control','private, no-store');return $response;
        }
    ]);
});
