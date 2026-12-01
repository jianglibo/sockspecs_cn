<?php
require dirname(__DIR__) . '/sscn-commerce/includes/payment-diagnostics.php';
use function SockSpecsCN\Commerce\notification_error_context;
$secret = 'PRIVATE_KEY=secret customer@example.test SIGNED_PAYLOAD';
$context = notification_error_context(new RuntimeException($secret));
if (str_contains(json_encode($context), $secret) || isset($context['message']) || isset($context['trace'])) {
    throw new RuntimeException('Sensitive diagnostic data leaked');
}
if ($context['reason'] !== 'unexpected-provider-or-runtime-error') { throw new RuntimeException('Unknown errors must be redacted'); }
foreach (['Alipay application mismatch' => 'application-mismatch', 'Alipay signature verification failed' => 'signature-invalid',
    'Payment does not match the order' => 'order-mismatch'] as $message => $reason) {
    if (notification_error_context(new RuntimeException($message))['reason'] !== $reason) { throw new RuntimeException('Wrong reason'); }
}
echo "PASS: notification reason codes distinguish failures without exposing payloads, credentials or exception messages.\n";
