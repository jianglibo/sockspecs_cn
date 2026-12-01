<?php
/** Standalone food calculator. No order, catalogue or identity data is changed. */
namespace SockSpecsCN\FoodTool;
defined('ABSPATH') || exit;
const META = '_sscn_food_tool_v1';
require_once __DIR__ . '/food-plans.php';
require_once __DIR__ . '/food-weight.php';
require_once __DIR__ . '/food-catalog.php';
require_once __DIR__ . '/food-diary.php';
require_once __DIR__ . '/food-ai.php';
require_once __DIR__ . '/food-wechat.php';
require_once __DIR__ . '/food-chat.php';
require_once __DIR__ . '/food-ai-admin.php';
require_once __DIR__ . '/food-ai-pricing.php';
require_once __DIR__ . '/food-wallet.php';
require_once __DIR__ . '/food-wallet-orders.php';
require_once __DIR__ . '/food-wallet-ui.php';
function url(): string { return home_url('/cal'); }
function catalogue(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(dirname(__DIR__) . '/data/food-reference.json'), true, 32, JSON_THROW_ON_ERROR);
}
/** Reject rather than silently repair corrupted/past-version saved configurations. */
function validate($value): array {
    if (!is_array($value) || ($value['version'] ?? null) !== 1 || !in_array($value['mode'] ?? '', ['protein', 'kcal'], true) || !in_array($value['proteinMode'] ?? '', ['weight', 'direct'], true)) throw new \InvalidArgumentException('设置格式无效，请刷新页面。');
    $out = ['version' => 1, 'mode' => $value['mode'], 'proteinMode' => $value['proteinMode']];
    foreach (['weight' => [20, 300], 'factor' => [0.1, 3], 'proteinTarget' => [1, 500], 'calorieTarget' => [100, 10000]] as $key => [$min, $max]) {
        $v = $value[$key] ?? null;
        if ($v === null && $key !== 'factor') { $out[$key] = null; continue; }
        if ((!is_int($v) && !is_float($v)) || !is_finite((float)$v) || $v < $min || $v > $max) throw new \InvalidArgumentException('请检查目标和体重的填写范围。');
        $out[$key] = (float)$v;
    }
    $items = $value['items'] ?? null;
    if (!is_array($items) || !array_is_list($items) || count($items) > 12) throw new \InvalidArgumentException('每组搭配最多选择12种食物。');
    $out = array_merge($out, profile($value));
    $custom=$value['customFoods']??[];
    if(!is_array($custom)||!array_is_list($custom)||count($custom)>12)throw new \InvalidArgumentException('自定义食物无效。');
    $out['customFoods']=[];$ids=[];
    foreach($custom as $f){$f=private_food($f);if(isset($ids[$f['id']]))throw new \InvalidArgumentException('食物重复。');$ids[$f['id']]=true;$out['customFoods'][]=$f;}
    $foods = array_column(array_merge(catalogue()['foods'],$out['customFoods']), null, 'id'); $seen = []; $out['items'] = [];
    foreach ($items as $item) {
        $id = $item['id'] ?? '';
        if (!is_string($id) || !isset($foods[$id]) || isset($seen[$id]) || !is_bool($item['fixed'] ?? null)) throw new \InvalidArgumentException('食物选择无效或重复。');
        $seen[$id] = true;
        $share = $item['share'] ?? null; $grams = $item['grams'] ?? null;
        if (!is_int($share) || $share < 1 || $share > 5 || (!is_int($grams) && !is_float($grams)) || !is_finite((float)$grams) || $grams < 0 || $grams > 10000) throw new \InvalidArgumentException('请检查食物的数量和比例。');
        $out['items'][] = ['id' => $id, 'fixed' => $item['fixed'], 'share' => $share, 'grams' => (float)$grams];
    }
    return $out;
}
function saved(): ?array {
    $v = get_user_meta(get_current_user_id(), META, true);
    if (!$v) return null;
    try { return validate($v); } catch (\Throwable $e) { return null; }
}
add_action('rest_api_init', static function (): void {
    register_rest_route('sscn/v1', '/food-settings', [
        'methods' => ['GET', 'POST', 'DELETE'],
        'permission_callback' => static fn() => is_user_logged_in(),
        'callback' => static function (\WP_REST_Request $request) {
            // Cookie authentication + core REST nonce; never accept a client-provided user ID.
            if ($request->get_method() !== 'GET' && get_user_meta(get_current_user_id(), STORE, true)) return new \WP_Error('food_upgrade', '工具已更新，请刷新页面后再保存。', ['status' => 409]);
            if ($request->get_method() === 'POST') {
                if (strlen($request->get_body()) > 12000) return new \WP_Error('food_too_large', '设置过大。', ['status' => 413]);
                try { $data = validate($request->get_json_params()); }
                catch (\Throwable $e) { return new \WP_Error('food_invalid', $e->getMessage(), ['status' => 400]); }
                $old = get_user_meta(get_current_user_id(), META, true);
                if ($old !== $data && !update_user_meta(get_current_user_id(), META, $data)) return new \WP_Error('food_save_failed', '暂时无法保存，请重试。', ['status' => 500]);
            } elseif ($request->get_method() === 'DELETE') { delete_user_meta(get_current_user_id(), META); }
            $response = new \WP_REST_Response(['settings' => saved()]);
            $response->header('Cache-Control', 'private, no-store');
            return $response;
        },
    ]);
});
// Explicit tool login preserves its destination for SMS, email and both WeChat flows.
function return_key(): string { return 'sscn_food_return_' . hash('sha256', \SockSpecsCN\Auth\browser()); }
function login_return(bool $consume = false): string {
    if (!\SockSpecsCN\Auth\browser()) return '';
    $active = get_transient(return_key());
    if ($consume) delete_transient(return_key());
    return $active === 'food' ? url() : '';
}
add_action('template_redirect', static function (): void {
    $path = untrailingslashit((string)wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
    if ($path !== untrailingslashit((string)wp_parse_url(url(), PHP_URL_PATH))) {
        if (is_account_page() && is_user_logged_in() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && login_return()) { login_return(true); wp_safe_redirect(url()); exit; }
        return;
    }
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    nocache_headers(); status_header(200);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Referrer-Policy: same-origin');
    if (isset($_GET['login']) && !is_user_logged_in()) {
        \SockSpecsCN\Auth\ensure_browser();
        // Cancel a stale supplier-login destination only on this explicit tool login action.
        \SockSpecsCN\Supply\login_return(true);
        set_transient(return_key(), 'food', 30 * MINUTE_IN_SECONDS);
        wp_safe_redirect(wc_get_page_permalink('myaccount')); exit;
    }
    if (is_user_logged_in()) login_return(true);
    $config = ['catalogueApi' => rest_url('sscn/v1/food-catalog'), 'catalogueVersion'=>(string)get_option('sscn_food_catalog_version','').'-portions-2', 'loggedIn' => is_user_logged_in(), 'nonce' => wp_create_nonce('wp_rest'), 'api' => rest_url('sscn/v1/food-settings'), 'library' => ['foods'=>is_user_logged_in() ? (get_user_meta(get_current_user_id(),STORE,true)['foods']??[]) : []], 'libraryApi' => rest_url('sscn/v1/food-library'), 'weightLog' => weight_log(), 'weightApi' => rest_url('sscn/v1/food-weight')];
    $config['chatApi']=rest_url('sscn/v1/food-chat');
    $config['wechatVoiceApi']=rest_url('sscn/v1/food-wechat-config');
    $config['aiApi']=rest_url('sscn/v1/food-diary-estimate');
    $config['aiResultApi']=rest_url('sscn/v1/food-ai-result');
    $config['aiEnabled']=ai_ready();
    $config['walletApi']=rest_url('sscn/v1/food-wallet');
    $config['walletEnabled']=wallet_ready();
    $config['diaryApi'] = rest_url('sscn/v1/food-diary');
    $config['diarySettings'] = diary()['settings'];
    require dirname(__DIR__) . '/templates/food-diary.php';
    exit;
}, -9);
add_action('woocommerce_before_customer_login_form', static function (): void {
    if (!is_user_logged_in() && login_return()) echo '<p class="woocommerce-info">登录后返回工具，记录饮食和体重。</p>';
}, -2);
add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
    $exporters['sscn-food-tool'] = ['exporter_friendly_name' => '饮食与体重记录', 'callback' => static function ($email, $page = 1): array {
        $user = get_user_by('email', $email); $v = $user ? ['legacy'=>get_user_meta($user->ID, META, true),'library'=>get_user_meta($user->ID, STORE, true),'weightLog'=>get_user_meta($user->ID, WEIGHT_META, true),'diary'=>get_user_meta($user->ID, DIARY_META, true)] : null;
        return ['data' => $v ? [['group_id' => 'sscn-food-tool', 'group_label' => '食物计算', 'item_id' => 'food-settings', 'data' => [['name' => '保存的设置与搭配', 'value' => wp_json_encode($v, JSON_UNESCAPED_UNICODE)]]]] : [], 'done' => true];
    }]; return $exporters;
});
add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
    $erasers['sscn-food-tool'] = ['eraser_friendly_name' => '饮食与体重记录', 'callback' => static function ($email, $page = 1): array {
        $user = get_user_by('email', $email); $removed = false; if($user){$a=delete_user_meta($user->ID,META);$b=delete_user_meta($user->ID,STORE);$c=delete_user_meta($user->ID,WEIGHT_META);$d=delete_user_meta($user->ID,DIARY_META);$removed=$a||$b||$c||$d;}
        return ['items_removed' => (bool)$removed, 'items_retained' => false, 'messages' => [], 'done' => true];
    }]; return $erasers;
});
