<?php
/** USDA reference catalogue; private intake records remain independent snapshots. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
function catalog_table(): string { global $wpdb; return $wpdb->prefix.'sscn_food_catalog'; }
function catalog_install(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=catalog_table();$charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        fdc_id bigint unsigned NOT NULL,
        source_type varchar(40) NOT NULL,
        source_release varchar(60) NOT NULL,
        original_name text NOT NULL,
        name_zh varchar(180) NOT NULL DEFAULT '',
        aliases text NOT NULL,
        food_state varchar(80) NOT NULL DEFAULT '',
        category varchar(80) NOT NULL DEFAULT '',
        kcal decimal(12,4) NULL,
        protein decimal(12,4) NULL,
        unit varchar(20) NOT NULL DEFAULT 'g',
        unit_grams decimal(12,4) NOT NULL DEFAULT 1,
        published tinyint unsigned NOT NULL DEFAULT 0,
        sort_order int unsigned NOT NULL DEFAULT 9999,
        provenance longtext NOT NULL,
        PRIMARY KEY  (fdc_id),
        KEY public_order (published,sort_order,fdc_id)
    ) ENGINE=InnoDB $charset;");
    if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)throw new \RuntimeException('Food table not created');
}
/** Entry conveniences only; nutrition remains per 100 g and historical entries are snapshots. */
function food_portion(array $food): array {
    static $portions=null;
    if($portions===null)$portions=json_decode(file_get_contents(__DIR__.'/../data/food-portions.json'),true)?:[];
    return $portions[(string)$food['id']]??['quantity'=>100,'unit'=>'g','gramsPerUnit'=>1,'shortcuts'=>[50,100,150,200],'note'=>'按实际吃下的可食部分填写；留意生重、熟重或干重。'];
}
function catalog_public(array $r): array {
    $provenance=json_decode($r['provenance'],true);
    $note=$provenance['label']['note']??'';
    return ['portion'=>food_portion(['id'=>(string)$r['fdc_id']]),'id'=>(string)$r['fdc_id'],'name'=>$r['name_zh'],'category'=>$r['category'],'note'=>is_string($note)?$note:'','state'=>$r['food_state'],'protein'=>(float)$r['protein'],'kcal'=>(float)$r['kcal'],'unit'=>$r['unit'],'unitGrams'=>(float)$r['unit_grams'],'description'=>$r['original_name'],'url'=>'https://fdc.nal.usda.gov/food-details/'.$r['fdc_id'].'/nutrients','source'=>'USDA · '.$r['source_type'],'sourceVersion'=>$r['source_release']];
}
function catalog_food(string $id): ?array {
    if(!preg_match('/^[1-9][0-9]{0,11}$/D',$id)||!get_option('sscn_food_catalog_version'))return null;
    global $wpdb;$t=catalog_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE fdc_id=%s AND published=1 AND kcal IS NOT NULL AND protein IS NOT NULL",$id),ARRAY_A);
    return $row?catalog_public($row):null;
}
function catalog_search(string $query): array {
    global $wpdb;$t=catalog_table();
    $where='published=1 AND kcal IS NOT NULL AND protein IS NOT NULL';$args=[];
    foreach(preg_split('/\s+/u',trim($query),-1,PREG_SPLIT_NO_EMPTY) as $term){
        $like='%'.$wpdb->esc_like($term).'%';
        $where.=' AND (name_zh LIKE %s OR aliases LIKE %s OR original_name LIKE %s)';array_push($args,$like,$like,$like);
    }
    $limit=$query===''?6:20;
    $sql="SELECT * FROM $t WHERE $where ORDER BY sort_order,fdc_id LIMIT ".($limit+1);
    $rows=$wpdb->get_results($args?$wpdb->prepare($sql,...$args):$sql,ARRAY_A);
    if($wpdb->last_error)throw new \RuntimeException('Food search failed');
    return ['foods'=>array_map(__NAMESPACE__.'\\catalog_public',array_slice($rows,0,$limit)),'more'=>count($rows)>$limit];
}
add_action('rest_api_init',static function():void {
    register_rest_route('sscn/v1','/food-catalog',[
        'methods'=>'GET','permission_callback'=>'__return_true',
        'callback'=>static function(\WP_REST_Request $r){
            $q=$r->get_param('q')??'';
            if(!is_string($q)||mb_strlen($q)>60||preg_match('/[\x00-\x1F]/',$q))return new \WP_Error('food_query','请输入不超过60字的食物名称。',['status'=>400]);
            if(!get_option('sscn_food_catalog_version'))return new \WP_Error('food_catalog_unavailable','食物库正在准备，可先直接填写。',['status'=>503]);
            try{$data=catalog_search(trim($q));}catch(\Throwable $e){return new \WP_Error('food_catalog_unavailable','暂时无法搜索，请重试或直接填写。',['status'=>503]);}
            $response=new \WP_REST_Response($data);$response->header('Cache-Control','public, max-age=300');return $response;
        }
    ]);
});
