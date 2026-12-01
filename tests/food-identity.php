<?php
use SockSpecsCN\FoodTool as F;
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||DB_NAME!=='sockspecs_cn')throw new RuntimeException('Local only');
function identity_ok($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$foods=F\ai_candidates();$base=['sourceName'=>'青占鱼','origin'=>'text','name'=>'青占鱼','foodId'=>'','state'=>'熟重','grams'=>100,'amount'=>'100g熟鱼','kcal'=>220,'protein'=>22,'basis'=>'estimate','note'=>'AI估算'];
$run=static fn($item,$text='青占鱼100克',$kind='text')=>F\ai_normalize(['items'=>[$item]],$foods,'identity-test',['text'=>$text,'kind'=>$kind]);
$r=$run($base)['items'][0];identity_ok($r['name']==='青占鱼'&&$r['source']==='ai'&&$r['kcal']===220.0,'unknown original food stays an independent estimate');
foreach([
 ['name'=>'三文鱼','foodId'=>'175167','state'=>'生重'],
 ['sourceName'=>'三文鱼','name'=>'三文鱼','foodId'=>'175167','state'=>'生重'],
 ['sourceName'=>'','name'=>'三文鱼','foodId'=>'175167'],
 ['origin'=>'image','name'=>'三文鱼'],
 ['origin'=>'inferred','sourceName'=>'三文鱼','name'=>'三文鱼','foodId'=>''],
 ['name'=>'三文鱼','foodId'=>'','state'=>'熟重'],
 ['name'=>'三文鱼','foodId'=>'','basis'=>'label'],
] as $bad){try{$run(array_replace($base,$bad));throw new RuntimeException('Fish substitution accepted');}catch(RuntimeException $e){identity_ok($e->getCode()===422,'wrong fish/name/origin rejected');}}
$salmon=array_replace($base,['sourceName'=>'三文鱼','name'=>'三文鱼','foodId'=>'175167','state'=>'生重']);
identity_ok($run($salmon,'三文鱼100克生重')['items'][0]['source']==='reference','real salmon still matches');
$peanut=array_replace($base,['sourceName'=>'花生米','name'=>'花生米','foodId'=>'172430','state'=>'生重']);identity_ok($run($peanut,'花生米20颗')['items'][0]['foodId']==='172430','reviewed alias matches its own food');
$generic=array_replace($base,['sourceName'=>'鱼肉','name'=>'罗非鱼','foodId'=>'175176','state'=>'生重']);try{$run($generic,'鱼肉100克');throw new RuntimeException('Broad search alias accepted');}catch(RuntimeException $e){identity_ok($e->getCode()===422,'search category fish is not a species alias');}
$known=$run(array_replace($base,['sourceName'=>'鸡蛋','name'=>'鸡蛋','foodId'=>'171284','state'=>'生重']),'两个鸡蛋');identity_ok($known['items'][0]['foodId']==='171287','ID typo repair retains original identity');
$oil=array_replace($base,['sourceName'=>'食用油','origin'=>'inferred','name'=>'食用油','kcal'=>90,'protein'=>0,'grams'=>10]);identity_ok($run($oil,'煎青占鱼100克')['items'][0]['source']==='ai','implicit cooking oil allowed without inventing main food');
$photo=$run(array_replace($salmon,['origin'=>'image']),'','image');identity_ok($photo['items'][0]['source']==='reference','image-only food still supported');
foreach([
 ['sourceName'=>'','origin'=>'text'],
 ['sourceName'=>null,'origin'=>'inferred'],
 ['sourceName'=>'烤鱼','origin'=>'image'],
] as $provenance){$r=$run(array_replace($salmon,$provenance),'','image');identity_ok($r['items'][0]['name']==='三文鱼','captionless image does not require model provenance fields');}
$missing=$salmon;unset($missing['sourceName'],$missing['origin']);identity_ok($run($missing,'  ','image')['items'][0]['source']==='reference','captionless image allows absent provenance');
try{$run($salmon,'青占鱼100克','image');throw new RuntimeException('Caption conflict accepted');}catch(RuntimeException $e){identity_ok($e->getCode()===422,'image text-origin conflict remains rejected');}
echo "Identity checks passed without network or user mutations.\n";
