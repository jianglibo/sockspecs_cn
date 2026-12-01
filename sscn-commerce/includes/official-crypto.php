<?php
namespace SockSpecsCN\Official;
defined('ABSPATH') || exit;

/** WeChat safe-mode envelope: AES-256-CBC, 32-byte PKCS#7, receiver AppID binding. */
function signature(string $token, string $timestamp, string $nonce, string $encrypted): string {
    $parts = [$token, $timestamp, $nonce, $encrypted]; sort($parts, SORT_STRING); return sha1(implode('', $parts));
}
function aes_key(string $encoded): string {
    $key = base64_decode($encoded . '=', true);
    if (strlen($encoded) !== 43 || $key === false || strlen($key) !== 32) throw new \RuntimeException('Invalid encryption key');
    return $key;
}
function decrypt(string $cipher, string $encoded, string $appid): string {
    $key = aes_key($encoded); $raw = base64_decode($cipher, true);
    if ($raw === false || !$raw || strlen($raw) % 16) throw new \RuntimeException('Invalid ciphertext');
    $plain = openssl_decrypt($raw, 'aes-256-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr($key, 0, 16));
    if (!is_string($plain) || strlen($plain) < 32) throw new \RuntimeException('Invalid envelope');
    $pad = ord(substr($plain, -1));
    if ($pad < 1 || $pad > 32 || substr($plain, -$pad) !== str_repeat(chr($pad), $pad)) throw new \RuntimeException('Invalid padding');
    $plain = substr($plain, 0, -$pad);
    if (strlen($plain) < 20) throw new \RuntimeException('Invalid envelope');
    $length = unpack('N', substr($plain, 16, 4))[1];
    if ($length > strlen($plain) - 20 || !hash_equals($appid, substr($plain, 20 + $length))) throw new \RuntimeException('Receiver mismatch');
    return substr($plain, 20, $length);
}
function encrypt(string $plain, string $encoded, string $appid): string {
    $key = aes_key($encoded); $raw = random_bytes(16) . pack('N', strlen($plain)) . $plain . $appid;
    $pad = 32 - strlen($raw) % 32; $raw .= str_repeat(chr($pad), $pad);
    $cipher = openssl_encrypt($raw, 'aes-256-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr($key, 0, 16));
    if ($cipher === false) throw new \RuntimeException('Encryption failed');
    return base64_encode($cipher);
}
function parse_xml(string $body): array {
    if (strlen($body) > 65536 || preg_match('/<!DOCTYPE|<!ENTITY/i', $body)) throw new \RuntimeException('Invalid XML');
    $old = libxml_use_internal_errors(true);
    try {
        $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false || $xml->getName() !== 'xml') throw new \RuntimeException('Invalid XML');
        $out = [];
        foreach ($xml->children() as $name => $value) {
            if (isset($out[$name]) || $value->count()) throw new \RuntimeException('Invalid XML fields');
            $out[$name] = (string) $value;
        }
        return $out;
    } finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
}
function verify_envelope(array $query, string $cipher, array $config): string {
    foreach (['timestamp', 'nonce', 'msg_signature'] as $key) if (!is_string($query[$key] ?? null)) throw new \RuntimeException('Missing signature');
    if (!ctype_digit($query['timestamp']) || abs(time() - (int)$query['timestamp']) > 600 || strlen($query['nonce']) > 128) throw new \RuntimeException('Expired signature');
    if (!hash_equals(signature($config['token'], $query['timestamp'], $query['nonce'], $cipher), $query['msg_signature'])) throw new \RuntimeException('Invalid signature');
    return decrypt($cipher, $config['encoding_aes_key'], $config['app_id']);
}

/** Official-account URL verification uses a plain echo with a three-part signature. */
function verify_echo(array $query, array $config): string {
    if (isset($query['msg_signature'])) return verify_envelope($query, (string)($query['echostr'] ?? ''), $config);
    foreach (['timestamp', 'nonce', 'signature', 'echostr'] as $key) if (!is_string($query[$key] ?? null)) throw new \RuntimeException('Missing verification field');
    if (!ctype_digit($query['timestamp']) || abs(time() - (int)$query['timestamp']) > 600 || strlen($query['nonce']) > 128 || strlen($query['echostr']) > 1024) throw new \RuntimeException('Invalid echo');
    if (!hash_equals(signature($config['token'], $query['timestamp'], $query['nonce'], ''), $query['signature'])) throw new \RuntimeException('Invalid signature');
    return $query['echostr'];
}
