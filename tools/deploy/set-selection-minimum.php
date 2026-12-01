<?php
/** Explicit domestic configuration; does not alter prices, stock or existing orders. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || !current_user_can('manage_options') ||
    (wp_get_environment_type() !== 'local' && home_url() !== 'https://sockspecs.cn')) throw new RuntimeException('Domestic staff CLI only');
$value = $args[0] ?? '';
if (!preg_match('/^[1-9][0-9]{0,3}$/D', (string)$value)) throw new RuntimeException('Provide minimum pairs (1–9999)');
add_option('sscn_selection_minimum_before_20261030', ['value'=>get_option('sscn_selection_minimum',false)], '', false);
update_option('sscn_selection_minimum', (int)$value);
if (\SockSpecsCN\Commerce\SelectionCart::minimum() !== (int)$value) throw new RuntimeException('Minimum was not applied');
WP_CLI::success('Minimum pairs set to ' . (int)$value . '; existing orders unchanged.');
