<?php
/** Read-only account identity details for the staff user list. */
namespace SockSpecsCN\Auth;
defined('ABSPATH') || exit;

add_filter('manage_users_columns', static function (array $columns): array {
    if (!current_user_can('list_users')) return $columns;
    $result = [];
    foreach ($columns as $key => $label) {
        $result[$key] = $label;
        if ($key === 'email') $result['sscn_bound_phone'] = '绑定手机号';
    }
    if (!isset($result['sscn_bound_phone'])) $result['sscn_bound_phone'] = '绑定手机号';
    return $result;
});
add_filter('manage_users_custom_column', static function ($output, string $column, int $user): string {
    if ($column !== 'sscn_bound_phone') return (string)$output;
    if (!current_user_can('list_users') || !current_user_can('edit_user', $user)) return '—';
    $row = identity($user, 'phone');
    if (!$row) return '<span class="description">未绑定</span>';
    // Stored identities use +86. Display the familiar mainland national number.
    $value = $row['subject_value'];
    if (preg_match('/^\+86(1[3-9][0-9]{9})$/D', $value, $match)) $value = $match[1];
    return esc_html($value);
}, 10, 3);
