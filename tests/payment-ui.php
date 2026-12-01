<?php
/** Offline tests for adapting SDK forms without altering their signatures. */
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
require dirname(__DIR__) . '/commerce-libraries/vendor/autoload.php';
require dirname(__DIR__) . '/sscn-commerce/includes/payment-ui.php';
$fields = ['sign' => 'signed+value/==', 'biz_content' => '{"out_trade_no":"SCN42","total_amount":"12.34"}', 'return_url' => 'https://example.test/?key=abc&order_id=42'];
$original = (new \Alipay\EasySDK\Kernel\Util\PageUtil())->buildForm('https://openapi.alipay.com/gateway.do', $fields);
$adapted = \SockSpecsCN\Commerce\alipay_handoff_form($original);
preg_match_all('/<input type=\'hidden\'.*?\/>/', $original, $before);
preg_match_all('/<input type=\'hidden\'.*?\/>/', $adapted, $after);
if ($before !== $after || str_contains($adapted, '<script>') || !str_contains($adapted, 'data-payment-continue')) { throw new RuntimeException('Form adaptation failed'); }
try { \SockSpecsCN\Commerce\alipay_handoff_form('<form>changed SDK</form>'); throw new LogicException('Unexpected SDK markup accepted'); }
catch (RuntimeException $expected) {}
echo "PASS: SDK request fields unchanged, auto-submit replaced with manual fallback, SDK drift rejected.\n";
