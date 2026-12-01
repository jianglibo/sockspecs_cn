<?php
/** Run with local wp eval-file. Creates/deletes two local-only test users. */
use function SockSpecsCN\FoodTool\validate;
if (wp_get_environment_type() !== 'local') throw new RuntimeException('Local only');
function food_assert($ok, $msg) { if (!$ok) throw new RuntimeException($msg); }
$ids = [];
try {
    foreach (['a', 'b'] as $suffix) {
        $id = wp_insert_user(['user_login' => 'food_test_' . $suffix . '_' . bin2hex(random_bytes(4)), 'user_pass' => wp_generate_password(40), 'role' => 'customer']);
        food_assert(!is_wp_error($id), 'create fixture'); $ids[] = $id;
    }
    $data = ['version'=>1,'mode'=>'protein','proteinMode'=>'weight','weight'=>60,'factor'=>0.8,'proteinTarget'=>null,'calorieTarget'=>null,'items'=>[['id'=>'174030','fixed'=>false,'share'=>1,'grams'=>100]]];
    food_assert(validate($data)['weight'] === 60.0, 'valid settings');
    foreach ([['weight'=>-1],['factor'=>INF],['mode'=>'anything'],['items'=>[['id'=>'unknown','fixed'=>false,'share'=>1,'grams'=>100]]],['items'=>array_fill(0,2,$data['items'][0])],['items'=>[['id'=>'174030','fixed'=>false,'share'=>0,'grams'=>100]]]] as $invalid) {
        $thrown=false;try {validate(array_replace($data,$invalid));} catch(InvalidArgumentException $e){$thrown=true;}food_assert($thrown,'invalid input rejected');
    }
    $server = rest_get_server();
    $call = static function($method,$data=null) use($server) {
        $request = new WP_REST_Request($method, '/sscn/v1/food-settings');
        if($data!==null){$request->set_header('Content-Type','application/json');$request->set_body(wp_json_encode($data));}
        return $server->dispatch($request);
    };
    wp_set_current_user(0);food_assert($call('GET')->get_status()===401,'guest cannot read');food_assert($call('POST',$data)->get_status()===401,'guest cannot save');
    wp_set_current_user($ids[0]);food_assert($call('POST',$data)->get_status()===200,'save own');food_assert($call('GET')->get_data()['settings']['weight']===60.0,'read own');
    wp_set_current_user($ids[1]);food_assert($call('GET')->get_data()['settings']===null,'other account isolated');
    $attack=$data;$attack['user_id']=$ids[0];$attack['weight']=75;food_assert($call('POST',$attack)->get_status()===200,'save ignores client user id');
    food_assert(get_user_meta($ids[0],SockSpecsCN\FoodTool\META,true)['weight']===60.0,'cannot overwrite other account');
    food_assert($call('DELETE')->get_data()['settings']===null,'delete own');food_assert(get_user_meta($ids[0],SockSpecsCN\FoodTool\META,true)!=='','delete does not cross users');
    $bad=$data;$bad['items'][0]['grams']=-2;food_assert($call('POST',$bad)->get_status()===400,'server rejects invalid amounts');
    food_assert(isset(apply_filters('wp_privacy_personal_data_exporters',[])['sscn-food-tool']),'privacy exporter');
    // V2: migrate without losing v1, isolate private labels, and preserve plan snapshots.
    $libcall = static function($method,$input=null) use($server) {
        $request=new WP_REST_Request($method,'/sscn/v1/food-library');
        if($input!==null){$request->set_header('Content-Type','application/json');$request->set_body(wp_json_encode($input));}
        return $server->dispatch($request);
    };
    wp_set_current_user(0);food_assert($libcall('GET')->get_status()===401,'private library guest denial');
    wp_set_current_user($ids[0]);
    $doc=$libcall('GET')->get_data()['library'];food_assert(count($doc['plans'])===1 && $doc['plans'][0]['id']==='legacy','legacy migration');
    food_assert(!get_user_meta($ids[0],SockSpecsCN\FoodTool\STORE,true),'GET does not mutate');
    $mutate=static function($input) use($libcall,&$doc){$r=$libcall('POST',array_merge($input,['revision'=>$doc['revision']]));food_assert($r->get_status()===200,'library mutation '.wp_json_encode($r->get_data()));$doc=$r->get_data()['library'];return $doc;};
    $food=['id'=>'c_1234567890abcdef','name'=>'My powder','state'=>'dry','protein'=>80,'kcal'=>400];
    $mutate(['action'=>'food_save','food'=>$food]);
    $settings=$data;$settings['customFoods']=[$food];$settings['items']=[['id'=>$food['id'],'fixed'=>false,'share'=>1,'grams'=>100]];
    $mutate(['action'=>'plan_save','id'=>'','name'=>'Powder plan','settings'=>$settings]);$first=$doc['activeId'];
    $mutate(['action'=>'plan_save','id'=>'','name'=>'Other plan','settings'=>$data]);$second=$doc['activeId'];
    food_assert($first!==$second && count($doc['plans'])===3,'multiple independent plans');
    $original=$doc['plans'];$newprofile=$data;$newprofile['weight']=80;
    $mutate(['action'=>'profile','profile'=>$newprofile]);food_assert($doc['plans']===$original,'profile does not mutate plans');
    $food['protein']=70;$mutate(['action'=>'food_save','food'=>$food]);food_assert($doc['plans']===$original,'food updates preserve snapshots');
    $mutate(['action'=>'food_delete','id'=>$food['id']]);food_assert($doc['foods']===[] && $doc['plans']===$original,'label deletion preserves plans');
    food_assert($libcall('POST',['action'=>'clear','revision'=>0])->get_status()===409,'stale revision rejected');
    food_assert($call('POST',$data)->get_status()===409,'old client cannot overwrite v2');
    food_assert($call('DELETE')->get_status()===409,'old client cannot erase v2');
    foreach ([['action'=>'food_save','food'=>array_replace($food,['kcal'=>10])],['action'=>'plan_save','id'=>'foreign','name'=>'bad','settings'=>$data],['action'=>'profile','profile'=>array_replace($data,['age'=>17])]] as $bad) {
        food_assert($libcall('POST',array_merge($bad,['revision'=>$doc['revision']]))->get_status()===400,'bad v2 data rejected');
    }
    wp_set_current_user($ids[1]);food_assert($libcall('GET')->get_data()['library']['plans']===[],'other user sees no plans');
    food_assert($libcall('POST',['action'=>'plan_save','id'=>$first,'name'=>'attack','settings'=>$data,'revision'=>0,'user_id'=>$ids[0]])->get_status()===400,'cannot edit another user plan');
    $r=$libcall('POST',['action'=>'food_save','food'=>$food,'revision'=>0,'user_id'=>$ids[0]]);food_assert($r->get_status()===200,'own food save ignores client owner');
    food_assert(get_user_meta($ids[0],SockSpecsCN\FoodTool\STORE,true)['foods']===[],'owner not overridden');
    wp_set_current_user($ids[0]);$mutate(['action'=>'clear']);
    food_assert($doc['plans']===[] && $doc['foods']===[] && $doc['profile']===null,'clear library');
    food_assert(!get_user_meta($ids[0],SockSpecsCN\FoodTool\META,true),'clear removes legacy backup');
    food_assert($libcall('GET')->get_data()['library']['plans']===[],'cleared legacy cannot return');
    echo "V2 migration, plan/label snapshots, profile independence, account isolation and stale-write rejection passed.\n";
    $_COOKIE['sscn_auth_browser'] = bin2hex(random_bytes(32));
    set_transient(SockSpecsCN\FoodTool\return_key(), 'food', 60);
    food_assert(SockSpecsCN\Auth\login_destination() === SockSpecsCN\FoodTool\url(), 'SMS/email destination returns to tool');
    food_assert(SockSpecsCN\FoodTool\login_return() === '', 'destination consumed');
    set_transient(SockSpecsCN\FoodTool\return_key(), 'food', 60);
    food_assert(SockSpecsCN\Commerce\oauth_destination(['next'=>home_url('/')]) === SockSpecsCN\FoodTool\url(), 'WeChat destination returns to tool');
    food_assert(SockSpecsCN\Auth\login_destination() === SockSpecsCN\Auth\catalog_url(), 'ordinary login unchanged');
    echo "Food settings validation, anonymous denial, account isolation, delete and privacy hooks passed.\n";
} finally {
    wp_set_current_user(0);require_once ABSPATH.'wp-admin/includes/user.php';foreach($ids as $id) wp_delete_user($id);
}
