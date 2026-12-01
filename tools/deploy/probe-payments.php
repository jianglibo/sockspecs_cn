<?php
/** Credential/permission probe. Never charges a payer or creates a WooCommerce order. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') || home_url() !== 'https://sockspecs.cn') { throw new RuntimeException('Domestic staff CLI only'); }
$provider = \SockSpecsCN\Commerce\Providers::production();
foreach (['alipay', 'wechat'] as $method) {
    $trade = 'SCNPROBE' . gmdate('YmdHis') . bin2hex(random_bytes(4));
    try {
        if ($method === 'alipay') {
            // Inspect only provider status codes; do not log SDK payloads or signatures.
            $factory = new ReflectionMethod($provider, 'alipay');
            $response = $factory->invoke($provider)->common()->query($trade);
            echo json_encode(['provider'=>$method,'code'=>$response->code,'sub_code'=>$response->subCode], JSON_UNESCAPED_UNICODE) . "\n";
        } else {
            $url = $provider->wechat_create($trade, 1, home_url('/wc-api/sscn_wechat/'), time()+600);
            echo json_encode(['provider'=>$method,'native_qr'=>str_starts_with($url,'weixin://wxpay/')]) . "\n";
            $provider->wechat_close($trade);
            echo "WeChat probe closed (unpaid).\n";
        }
    } catch (Throwable $e) {
        $result = ['provider'=>$method, 'error_class'=>get_class($e)];
        if ($e instanceof \GuzzleHttp\Exception\RequestException && $e->hasResponse()) {
            $data=json_decode((string)$e->getResponse()->getBody(),true);
            $result['http']=$e->getResponse()->getStatusCode();
            $result['provider_code']=$data['code']??null;
            $message = (string) ($data['message'] ?? '');
            array_walk_recursive(\SockSpecsCN\Commerce\config(), static function ($value) use (&$message) {
                if (is_string($value) && strlen($value) > 3) { $message = str_replace($value, '[redacted]', $message); }
            });
            $result['message'] = $message;
        }
        echo json_encode($result) . "\n";
    }
}
