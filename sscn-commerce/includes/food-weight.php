<?php
/** Account-private daily measurements; independent of diet plans and targets. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
const WEIGHT_META = '_sscn_food_weight_v1';
function weight_log(?int $user_id = null): array {
    $user_id ??= get_current_user_id();
    $v=$user_id?get_user_meta($user_id,WEIGHT_META,true):null;
    return is_array($v)?$v:['revision'=>0,'entries'=>[]];
}
function weight_date($value, $offset): string {
    if(!is_int($offset)||$offset < -840||$offset > 720)throw new \InvalidArgumentException('无法确定当前日期，请刷新页面。');
    if(!is_string($value)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$value<'1900-01-01'||$value>gmdate('Y-m-d',time()-$offset*60))throw new \InvalidArgumentException('请选择有效且不晚于今天的日期。');
    return $value;
}
function change_weight_log(array $old, array $input): array {
    $action=$input['action']??'';
    if($action==='clear')$old['entries']=[];
    elseif(in_array($action,['save','delete'],true)){
        $date=weight_date($input['date']??null,$input['offset']??null);
        $index=array_search($date,array_column($old['entries'],'date'),true);
        if($action==='delete'){
            if($index===false)throw new \InvalidArgumentException('该日期没有记录，请刷新列表。');
            array_splice($old['entries'],$index,1);
        }else{
            $kg=$input['kg']??null;
            if((!is_int($kg)&&!is_float($kg))||!is_finite((float)$kg)||$kg<20||$kg>300||abs($kg*10-round($kg*10))>0.00001)throw new \InvalidArgumentException('请输入20–300 kg之间的体重，最多一位小数。');
            $entry=['date'=>$date,'kg'=>(float)$kg];
            if($index===false){if(count($old['entries'])>=5000)throw new \InvalidArgumentException('记录已达5000条，请先清理不需要的记录。');$old['entries'][]=$entry;}
            else $old['entries'][$index]=$entry;
        }
        usort($old['entries'],static fn($a,$b)=>strcmp($a['date'],$b['date']));
    }else throw new \InvalidArgumentException('未知操作。');
    $old['revision']++;return $old;
}
add_action('rest_api_init',static function():void{
    register_rest_route('sscn/v1','/food-weight',[
        'methods'=>['GET','POST'],'permission_callback'=>static fn()=>is_user_logged_in(),
        'callback'=>static function(\WP_REST_Request $request){
            if($request->get_method()==='GET')$data=weight_log();
            else{
                if(strlen($request->get_body())>2000)return new \WP_Error('weight_size','提交内容过大。',['status'=>413]);
                $input=$request->get_json_params();
                if(!is_array($input))return new \WP_Error('weight_input','请求格式无效。',['status'=>400]);
                try{$data=\SockSpecsCN\Supply\with_lock('food-weight-'.get_current_user_id(),static function()use($input){
                    wp_cache_delete(get_current_user_id(),'user_meta');$old=weight_log();
                    if(($input['revision']??null)!==$old['revision'])return new \WP_Error('weight_conflict','记录已在其他页面更新，请先刷新记录再保存。',['status'=>409]);
                    $new=change_weight_log($old,$input);
                    if(!update_user_meta(get_current_user_id(),WEIGHT_META,$new))throw new \RuntimeException('Save failed');
                    return $new;
                });}catch(\InvalidArgumentException $e){return new \WP_Error('weight_invalid',$e->getMessage(),['status'=>400]);}
                catch(\Throwable $e){return new \WP_Error('weight_save','暂时无法保存，请重试。',['status'=>500]);}
            }
            if(is_wp_error($data))return $data;
            $r=new \WP_REST_Response(['log'=>$data]);$r->header('Cache-Control','private, no-store');return $r;
        }
    ]);
});
