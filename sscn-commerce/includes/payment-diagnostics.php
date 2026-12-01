<?php
namespace SockSpecsCN\Commerce;

/** Log only fixed reason codes and code locations, never SDK messages or request data. */
function notification_error_context(\Throwable $error): array {
    $reasons = [
        'Oversized notification' => 'body-too-large',
        'Domestic commerce is not configured' => 'configuration-unavailable',
        'Invalid notification fields' => 'invalid-field-types',
        'Invalid Alipay notification route' => 'route-invalid',
        'Alipay application mismatch' => 'application-mismatch',
        'Alipay signature fields invalid' => 'signature-fields-invalid',
        'Alipay signature verification failed' => 'signature-invalid',
        'Invalid CNY amount' => 'invalid-amount-format',
        'Unrecognized payment order' => 'trade-format-invalid',
        'Order not found' => 'order-not-found',
        'No payment attempt' => 'attempt-missing',
        'Payment does not match the order' => 'order-mismatch',
        'Payment method changed' => 'payment-method-changed',
        'Conflicting transaction' => 'transaction-conflict',
        'Order requires manual review' => 'manual-review-required',
        'Could not complete payment' => 'order-update-failed',
        'Order payment is busy' => 'order-lock-busy',
    ];
    return [
        'reason' => $reasons[$error->getMessage()] ?? 'unexpected-provider-or-runtime-error',
        'exception_class' => get_class($error),
        'code_file' => basename($error->getFile()),
        'code_line' => $error->getLine(),
    ];
}

