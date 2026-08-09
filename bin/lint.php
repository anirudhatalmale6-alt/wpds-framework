<?php
/**
 * WPDS project lint — checks the rules that live BETWEEN files.
 *
 * PHPUnit checks behaviour and PHPCS checks style; neither can see that a stylesheet
 * quietly started reading a primitive token, or that a manifest claims a token its CSS
 * never uses. Those are the drifts that make a design system stop being a system, so
 * they get their own gate:
 *
 *   1. tokens.json is valid (naming, references resolve, deprecations point somewhere).
 *   2. Every token a component's CSS references is DEFINED.
 *   3. No component CSS reads a PRIMITIVE token directly — components consume the
 *      semantic layer, which is what makes a re-theme a one-file change.
 *   4. A component's declared `design.tokens` matches what its CSS actually uses.
 *   5. Every component manifest passes the Component API's own validation.
 *   6. Every component's variants agree with its manifest.
 *
 * Run: php bin/lint.php   (exit code 1 on any problem)
 *
 * @package WPDS
 */

// The single WordPress shim layer, shared with the PHPUnit suite.
require __DIR__ . '/../tests/bootstrap.php';

/**
 * Run every project-level check.
 *
 * @return array{problems:string[],checks:int}
 */
function wpds_lint_run() {
	$root     = dirname( __DIR__ );
	$problems = array();
	$checks   = 0;

	$engine = new WPDS\Token_Engine();
	foreach ( $engine->validate_tokens() as $error ) {
		$problems[] = sprintf( '  %-22s %s', 'tokens.json', $error );
	}
	++$checks;

	$tokens     = $engine->tokens();
	$semantic   = array_keys( $tokens['semantic'] );
	$deprecated = (array) $tokens['deprecated'];

	$primitive = array();
	foreach ( $tokens['primitives'] as $group => $entries ) {
		foreach ( array_keys( (array) $entries ) as $key ) {
			$primitive[] = "$group-$key";
		}
	}

	$api      = new WPDS\Component_API();
	$variants = new WPDS\Variant_System();

	foreach ( glob( "$root/src/components/*", GLOB_ONLYDIR ) as $dir ) {
		$slug = basename( $dir );

		/* 5. Manifest validity. */
		WPDS\Diagnostics::reset();
		$manifest = $api->load_manifest( $dir );
		++$checks;
		if ( ! $manifest ) {
			foreach ( WPDS\Diagnostics::errors() as $item ) {
				$problems[] = sprintf( '  %-22s %s', $slug, $item['message'] );
			}
			continue;
		}

		/* 6. Variants agree with the manifest. */
		foreach ( $variants->validate( $dir, $manifest ) as $error ) {
			$problems[] = sprintf( '  %-22s %s', $slug, $error );
		}
		++$checks;

		$css_file = "$dir/component.css";
		if ( ! file_exists( $css_file ) ) {
			continue;
		}

		preg_match_all( '/--wpds-[a-z0-9-]+/', file_get_contents( $css_file ), $matches );
		$used = array_values( array_unique( $matches[0] ) );

		/* 2 + 3. Every referenced token is defined, and is a semantic one. */
		foreach ( $used as $token ) {
			$bare = substr( $token, strlen( '--wpds-' ) );
			++$checks;

			if ( in_array( $bare, $primitive, true ) ) {
				$problems[] = sprintf(
					'  %-22s component.css reads the PRIMITIVE token %s. Components consume semantic tokens — add one that points at this primitive.',
					$slug,
					$token
				);
			} elseif ( isset( $deprecated[ $bare ] ) ) {
				$problems[] = sprintf(
					'  %-22s component.css uses the DEPRECATED token %s. Move to --wpds-%s.',
					$slug,
					$token,
					$deprecated[ $bare ]['replacement']
				);
			} elseif ( ! in_array( $bare, $semantic, true ) ) {
				$problems[] = sprintf(
					'  %-22s component.css references %s, which tokens.json does not define.',
					$slug,
					$token
				);
			}
		}

		/* 4. Manifest and stylesheet agree about which tokens the component uses. */
		++$checks;
		$declared = $manifest['design']['tokens'];
		foreach ( array_diff( $used, $declared ) as $token ) {
			$problems[] = sprintf(
				'  %-22s component.css uses %s but component.json omits it from design.tokens.',
				$slug,
				$token
			);
		}
		foreach ( array_diff( $declared, $used ) as $token ) {
			$problems[] = sprintf(
				'  %-22s component.json declares %s in design.tokens but component.css never uses it.',
				$slug,
				$token
			);
		}
	}

	return array(
		'problems' => $problems,
		'checks'   => $checks,
	);
}

$wpds_lint_result = wpds_lint_run();

if ( $wpds_lint_result['problems'] ) {
	printf( "WPDS lint: %d problem(s) across %d checks\n\n", count( $wpds_lint_result['problems'] ), $wpds_lint_result['checks'] );
	echo implode( "\n", $wpds_lint_result['problems'] ) . "\n";
	exit( 1 );
}

printf( "WPDS lint: OK (%d checks)\n", $wpds_lint_result['checks'] );
