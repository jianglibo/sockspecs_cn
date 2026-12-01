<?php
namespace SockSpecsCN\Supply;

defined('ABSPATH') || exit;

function sms_config(): array {
    $c = \SockSpecsCN\Commerce\config()['supplier_sms'] ?? [];
    return is_array($c) ? $c : [];
}
function sms_ready(): bool {
    $c = sms_config();
    return ($c['enabled'] ?? false) === true && ($c['provider'] ?? '') === 'aliyun' &&
        !empty($c['access_key_id']) && !empty($c['access_key_secret']) && !empty($c['sign_name']) && !empty($c['template_code']);
}
/** Aliyun RPC signature, POST form, HTTPS only. Template parameters contain no customer data. */
function sms_request(array $c, string $phone, string $reference): array {
    $params = [];
    foreach (($c['template_params'] ?? ['order' => '{order}']) as $key => $value) {
        $params[$key] = str_replace('{order}', $reference, (string) $value);
    }
    $p = ['AccessKeyId' => $c['access_key_id'], 'Action' => 'SendSms', 'Format' => 'JSON', 'Version' => '2017-05-25',
        'RegionId' => 'cn-hangzhou', 'SignatureMethod' => 'HMAC-SHA1', 'SignatureVersion' => '1.0',
        'SignatureNonce' => bin2hex(random_bytes(16)), 'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'PhoneNumbers' => $phone, 'SignName' => $c['sign_name'], 'TemplateCode' => $c['template_code'],
        'TemplateParam' => wp_json_encode((object) $params, JSON_UNESCAPED_UNICODE), 'OutId' => $reference];
    ksort($p);
    $query = http_build_query($p, '', '&', PHP_QUERY_RFC3986);
    $p['Signature'] = base64_encode(hash_hmac('sha1', 'POST&%2F&' . rawurlencode($query), $c['access_key_secret'] . '&', true));
    return ['timeout' => 15, 'redirection' => 0, 'limit_response_size' => 8192, 'body' => $p];
}
function sms_send(string $phone, string $reference): string {
    if (!sms_ready() || wp_get_environment_type() === 'local') return 'unconfigured';
    $r = wp_remote_post('https://dysmsapi.aliyuncs.com/', sms_request(sms_config(), $phone, $reference));
    if (is_wp_error($r)) return 'unknown'; // May have reached the provider; never auto-resend.
    $data = json_decode(wp_remote_retrieve_body($r), true);
    if (!is_array($data) || !isset($data['Code'])) return 'unknown';
    return $data['Code'] === 'OK' ? 'sent' : 'failed';
}
function notify_sms(int $id, int $supplier): void {
    $claim = with_lock('order' . $id, static function () use ($id, $supplier) {
        $order = wc_get_order($id); $s = $order ? state($order) : [];
        if (!isset($s['parcels'][$supplier])) return null;
        $p = &$s['parcels'][$supplier];
        if ($p['sms']['status'] !== 'pending') return null;
        if (hold($order, $s) || $p['status'] !== 'pending') { $p['sms']['status'] = 'skipped'; save_state($order, $s); return null; }
        $phone = get_post_meta($supplier, '_sscn_supply_phone', true);
        if (!sms_ready() || get_post_meta($supplier, '_sscn_supply_enabled', true) !== 'yes' || !preg_match('/^1[3-9][0-9]{9}$/D', (string) $phone) || wp_get_environment_type() === 'local') {
            $p['sms']['status'] = 'unconfigured'; save_state($order, $s); return null;
        }
        if ($p['sms']['attempts'] >= 3) return null;
        $token = bin2hex(random_bytes(16));
        $p['sms'] = ['status' => 'sending', 'attempts' => $p['sms']['attempts'] + 1, 'at' => time(), 'token' => $token];
        save_state($order, $s);
        return ['token' => $token, 'phone' => $phone, 'reference' => $id . '-' . $supplier];
    });
    if (!$claim) return;
    $result = sms_send($claim['phone'], $claim['reference']);
    with_lock('order' . $id, static function () use ($id, $supplier, $claim, $result): void {
        $order = wc_get_order($id); if (!$order) return;
        $s = state($order);
        if (($s['parcels'][$supplier]['sms']['token'] ?? '') !== $claim['token']) return;
        $s['parcels'][$supplier]['sms']['status'] = $result;
        audit($s, '短信通知：' . $result, $supplier); save_state($order, $s);
    });
}
add_action('sscn_supply_sms', __NAMESPACE__ . '\\notify_sms', 10, 2);
function retry_sms(int $id, int $supplier): void {
    if (!current_user_can('manage_woocommerce')) throw new \RuntimeException('无权操作。');
    with_lock('order' . $id, static function () use ($id, $supplier): void {
        $order = wc_get_order($id); $s = $order ? state($order) : [];
        if (!isset($s['parcels'][$supplier]) || hold($order, $s)) throw new \RuntimeException('请先处理订单异常。');
        $sms = &$s['parcels'][$supplier]['sms'];
        if (in_array($sms['status'], ['sent', 'sending', 'unknown'], true)) throw new \RuntimeException('已发送或结果不确定，请先核对短信平台记录。');
        if ($sms['attempts'] >= 3 || time() - ($sms['at'] ?? 0) < 60) throw new \RuntimeException('重试次数或频率已达上限。');
        $sms['status'] = 'pending'; save_state($order, $s); queue($order);
    });
}
