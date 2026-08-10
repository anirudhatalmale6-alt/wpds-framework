<?php
/**
 * Run the WPDS component contract over any directory of components.
 *
 * This is the piece that makes the contract usable by somebody who did not write the
 * framework. WPDS's own conformance suite only ever looked at `src/components`, so a
 * third-party developer had two bad options: copy the suite, or edit it. Both mean
 * their components are checked by a fork of the rules rather than by the rules.
 *
 * Point this at your own directory instead:
 *
 *   php vendor/wpds/framework/bin/conformance.php --dir=components
 *
 * It exits non-zero on any problem, so it drops straight into CI. Every component in
 * the directory is checked; you never write a per-component contract test.
 *
 * Options:
 *   --dir=PATH     Directory containing component folders. Repeatable. Default:
 *                  the framework's own src/components.
 *   --also=NAME    A component name that exists elsewhere, so composition against it
 *                  resolves. Repeatable. WPDS's own components are known by default.
 *   --bootstrap=F  A PHP file to load first. Use it to register your own tokens
 *                  through the `wpds/tokens` filter, so the checker knows they
 *                  exist. Repeatable.
 *   --quiet        Print only failures.
 *
 * @package WPDS
 */

// The single WordPress shim layer, shared with the PHPUnit suite.
require __DIR__ . '/wp-shim.php';

/**
 * Collect repeatable `--key=value` options.
 *
 * @param string[] $argv Raw arguments.
 * @param string   $key  Option name.
 * @return string[]
 */
function wpds_conformance_values( array $argv, $key ) {
	$values = array();
	foreach ( $argv as $arg ) {
		if ( 0 === strpos( $arg, "--$key=" ) ) {
			$values[] = trim( substr( $arg, strlen( $key ) + 3 ), '"\'' );
		}
	}
	return $values;
}

/*
 * Load the caller's own bootstrap BEFORE anything reads tokens. A third-party
 * component legitimately consumes tokens its own plugin defines through the
 * `wpds/tokens` filter; without this the checker would report every one of them as
 * undefined, and the developer's only recourse would be to edit the checker.
 */
foreach ( wpds_conformance_values( $argv, 'bootstrap' ) as $wpds_bootstrap ) {
	$wpds_file = 0 === strpos( $wpds_bootstrap, '/' ) ? $wpds_bootstrap : getcwd() . '/' . $wpds_bootstrap;
	if ( ! file_exists( $wpds_file ) ) {
		fwrite( STDERR, "Bootstrap file not found: $wpds_bootstrap\n" );
		exit( 2 );
	}
	require_once $wpds_file;
}

$wpds_root  = dirname( __DIR__ );
$wpds_dirs  = wpds_conformance_values( $argv, 'dir' );
$wpds_also  = wpds_conformance_values( $argv, 'also' );
$wpds_quiet = in_array( '--quiet', $argv, true );

if ( ! $wpds_dirs ) {
	$wpds_dirs = array( "$wpds_root/src/components" );
}

/*
 * Every WPDS component is a legitimate composition target for anybody, so their
 * names are known by default. Without this, a third-party component declaring
 * `"uses": ["wpds/button"]` would be reported as depending on something that does
 * not exist — which would be the framework's fault, not the developer's.
 */
foreach ( (array) glob( "$wpds_root/src/components/*", GLOB_ONLYDIR ) as $wpds_own ) {
	$wpds_decoded = json_decode( file_get_contents( "$wpds_own/component.json" ), true );
	if ( isset( $wpds_decoded['name'] ) ) {
		$wpds_also[] = $wpds_decoded['name'];
	}
}

$wpds_checker  = new WPDS\Contract_Checker();
$wpds_rules    = WPDS\Contract_Checker::rules();
$wpds_failed   = 0;
$wpds_checked  = 0;
$wpds_problems = array();

foreach ( $wpds_dirs as $wpds_dir ) {
	$wpds_path = 0 === strpos( $wpds_dir, '/' ) ? $wpds_dir : getcwd() . '/' . $wpds_dir;

	if ( ! is_dir( $wpds_path ) ) {
		fwrite( STDERR, "Not a directory: $wpds_dir\n" );
		exit( 2 );
	}

	foreach ( $wpds_checker->check_directory( $wpds_path, $wpds_also ) as $wpds_component => $wpds_result ) {
		++$wpds_checked;
		$wpds_name = basename( $wpds_component );

		$wpds_broken = array();
		foreach ( $wpds_result as $wpds_rule => $wpds_list ) {
			foreach ( $wpds_list as $wpds_message ) {
				$wpds_broken[] = array( $wpds_rule, $wpds_message );
			}
		}

		if ( $wpds_broken ) {
			++$wpds_failed;
			$wpds_problems[ $wpds_name ] = $wpds_broken;
			printf( "FAIL  %s\n", $wpds_name );
			continue;
		}

		if ( ! $wpds_quiet ) {
			printf( "ok    %s\n", $wpds_name );
		}
	}
}

if ( $wpds_problems ) {
	echo "\n";
	foreach ( $wpds_problems as $wpds_name => $wpds_broken ) {
		printf( "%s\n", $wpds_name );
		foreach ( $wpds_broken as $wpds_entry ) {
			printf( "  [%s] %s\n", $wpds_entry[0], $wpds_entry[1] );
		}
		echo "\n";
	}
	printf(
		"WPDS conformance: %d of %d component(s) failed, against %d contract rules.\n",
		$wpds_failed,
		$wpds_checked,
		count( $wpds_rules )
	);
	exit( 1 );
}

printf(
	"WPDS conformance: %d component(s) pass all %d contract rules.\n",
	$wpds_checked,
	count( $wpds_rules )
);
