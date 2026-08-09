<?php
/**
 * Server-side render benchmark.
 *
 * Measures the cost of the framework's own work — manifest validation, attribute
 * coercion, variant class resolution, icon lookup, markup generation — with no
 * database, HTTP or theme in the way. That isolation is the point: a number that
 * includes WordPress boot tells you about WordPress, not about WPDS.
 *
 * This establishes a BASELINE. Nothing here is tuned, and no cache is added, until
 * a measurement says one is needed.
 *
 * Run: php bin/benchmark-render.php [iterations]
 *
 * @package WPDS
 */

// The single WordPress shim layer, shared with the PHPUnit suite.
require __DIR__ . '/../tests/bootstrap.php';

$iterations = isset( $argv[1] ) ? max( 1, (int) $argv[1] ) : 2000;

$registry = new WPDS\Registry( new WPDS\Component_API(), new WPDS\Variant_System() );

$boot_start = microtime( true );
$registry->register_directory( WPDS_DIR . 'src/components' );
$registry->boot();
$boot_ms = ( microtime( true ) - $boot_start ) * 1000;

$blocks   = wpds_test_registered_blocks();
$callback = $blocks['wpds/service-card']->render_callback;

$attributes = array(
	'icon'        => 'code',
	'title'       => 'Custom Development',
	'description' => 'Bespoke builds for teams that have outgrown page builders.',
	'buttonText'  => 'Learn More',
	'buttonUrl'   => 'https://example.test/development',
	'variant'     => 'elevated',
	'alignment'   => 'start',
	'layout'      => 'vertical',
);

/* Warm up so the first-run autoload and JSON parse do not skew the mean. */
for ( $i = 0; $i < 50; $i++ ) {
	call_user_func( $callback, $attributes, '' );
}

$samples = array();
for ( $i = 0; $i < $iterations; $i++ ) {
	$start     = microtime( true );
	$html      = call_user_func( $callback, $attributes, '' );
	$samples[] = ( microtime( true ) - $start ) * 1000;
}

sort( $samples );
$mean   = array_sum( $samples ) / count( $samples );
$median = $samples[ (int) floor( count( $samples ) / 2 ) ];
$p95    = $samples[ (int) floor( count( $samples ) * 0.95 ) ];

printf( "WPDS render baseline (%d iterations, PHP %s)\n\n", $iterations, PHP_VERSION );
$component_count = count( $registry->components() );
printf(
	"  Registration (%d components, once per request) %8.3f ms  (%.3f ms each)\n",
	$component_count,
	$boot_ms,
	$boot_ms / max( 1, $component_count )
);
printf( "  Service Card render — mean                     %8.4f ms\n", $mean );
printf( "  Service Card render — median                   %8.4f ms\n", $median );
printf( "  Service Card render — p95                      %8.4f ms\n", $p95 );
printf( "  Markup size                                    %8d bytes\n", strlen( $html ) );
printf( "  Peak memory                                    %8.2f MB\n", memory_get_peak_usage( true ) / 1048576 );
printf( "\n  Projected: 50 cards on one page                %8.3f ms\n", $mean * 50 );
printf( "  Projected: registering a 50-component library  %8.3f ms\n", ( $boot_ms / max( 1, $component_count ) ) * 50 );
