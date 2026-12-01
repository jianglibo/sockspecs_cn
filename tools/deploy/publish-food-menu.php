<?php
/** Explicit CLI operation: back up, publish and verify the approved service-account menu. */
use SockSpecsCN\Official as O;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || home_url() !== 'https://sockspecs.cn') throw new RuntimeException('Domestic live CLI only');
$remote = O\api('menu/get');
if (!empty($remote['errcode']) || !isset($remote['menu']['button'])) throw new RuntimeException('Unable to read current menu');
$previous = array_map(static fn($item) => ['type'=>'view','name'=>$item[0],'url'=>home_url('/?sscn_menu='.$item[1])], [['选购袜子','shop'],['我的订单','orders'],['供货工作台','supplier']]);
$actual = O\menu_buttons($remote['menu']['button']);
$target = O\menu_buttons(O\menu()['button']);
if ($actual !== $target) {
    if ($actual !== O\menu_buttons($previous)) throw new RuntimeException('Menu changed since review; inspect before replacing');
    add_option('sscn_official_menu_before_food_20261101', $remote, '', false);
    O\publish_menu();
}
$verified = O\api('menu/get');
if (!empty($verified['errcode']) || O\menu_buttons($verified['menu']['button'] ?? []) !== $target) throw new RuntimeException('Published menu not yet verified; inspect without blind retry');
WP_CLI::success('Verified service-account menu: 选购袜子 / 食物计算 / 我的服务（我的订单、供货工作台）');
