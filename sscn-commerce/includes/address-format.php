<?php
namespace SockSpecsCN\Commerce;
defined('ABSPATH') || exit;

// Address line 1 is the street/building; line 2 is the apartment/room.
// The same country format feeds Checkout Blocks, order emails and supplier views.
add_filter('woocommerce_localisation_address_formats', static function (array $formats): array {
    $formats['CN'] = "{country}\n{state}{city}{address_1}{address_2}\n{company}\n{name}\n{postcode}";
    return $formats;
});
