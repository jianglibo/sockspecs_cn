<?php
/** Enable for new orders only; never backfill historical orders or send notifications. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_woocommerce') || !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['127.0.0.1', 'sockspecs.cn'], true)) throw new RuntimeException('Domestic staff only');
if (!function_exists('SockSpecsCN\\Supply\\create')) throw new RuntimeException('Supplier module missing');
add_option('sscn_supply_since', time(), '', false);
echo wp_json_encode(['enabled_since' => (int) get_option('sscn_supply_since'), 'portal' => SockSpecsCN\Supply\url(), 'sms_configured' => SockSpecsCN\Supply\sms_ready()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
