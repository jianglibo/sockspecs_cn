<?php
/** Crawl-control regressions without a WordPress/database dependency. */
require __DIR__ . '/bootstrap.php';
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
require dirname( __DIR__ ) . '/parameter-commerce/includes/class-comparison.php';
use ParameterCommerce\Comparison;
$count = 0;
foreach ( array(
    'https://example.test/?product=sock' => '',
    'https://example.test/?product=sock&pc_lang=zh' => '',
    'https://example.test/?product=sock&pc_compare=1,2' => 'nofollow',
    'https://example.test/?pc_compare=' => 'nofollow',
    'https://example.test/?pc_compare%5B%5D=1' => 'nofollow',
    'https://example.test/?product=pc_compare' => '',
    'https://example.test/product/#pc_compare=1' => '',
) as $url => $expected ) {
    pc_assert( $expected === Comparison::link_rel( $url ), 'State URL crawl metadata mismatch' );
    ++$count;
}
$before = array( 'index' => true, 'max-image-preview' => 'large' );
$_GET = array();
pc_assert( $before === Comparison::crawl_robots( $before ), 'Normal product directives changed' );
++$count;
foreach ( array( '1,2', '', array( '1' ) ) as $state ) {
    $_GET = array( 'pc_compare' => $state );
    $after = Comparison::crawl_robots( $before );
    pc_assert( true === $after['noindex'] && ! isset( $after['index'] ) && 'large' === $after['max-image-preview'], 'State directives must reject indexing and preserve other metadata' );
    ++$count;
}
$native = "User-agent: *\nDisallow: /wp-admin/\nSitemap: https://sockspecs.cn/?sitemap=index\n";
$rules = Comparison::crawl_rules( $native );
pc_assert( str_contains( $rules, $native ) && str_contains( $rules, 'Disallow: /*?*pc_compare=' ), 'Native robots rules must survive' );
++$count;
$_GET = array();
echo "PASS: crawl controls — $count assertions.\n";
