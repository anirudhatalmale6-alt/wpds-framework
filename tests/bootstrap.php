<?php
/**
 * PHPUnit bootstrap.
 *
 * The WordPress surface itself lives in `bin/wp-shim.php`, because the CLI tools
 * need it too and they ship in the plugin ZIP where `tests/` does not. This file
 * adds only what is specific to running the suite.
 *
 * Why stubs rather than a real WordPress install:
 *
 * The PHP suite tests WPDS Core — token resolution, manifest validation, the
 * composition graph, variant compilation, attribute compilation, rendering. None of
 * that touches the database, the REST API or the block editor. Stubbing makes the
 * suite run in about a second with no install step, which is what makes it realistic
 * to run on every save.
 *
 * What the stubs deliberately do NOT cover — real block registration semantics, the
 * editor, enqueue ordering on a rendered page — is covered by the Playwright suite
 * in `tests/e2e`, which runs against a real WordPress. The split is documented in
 * docs/TESTING.md so nobody mistakes one for the other.
 *
 * @package WPDS
 */

// The WordPress surface, shared with the shipped CLI tools.
require __DIR__ . '/../bin/wp-shim.php';

/**
 * Registered block types (test helper).
 *
 * @return array<string,WP_Block_Type>
 */
function wpds_test_registered_blocks() {
	global $wpds_test_blocks;
	return $wpds_test_blocks;
}

/**
 * Reset all global test state between cases.
 *
 * @return void
 */
function wpds_test_reset() {
	global $wpds_test_hooks, $wpds_test_styles, $wpds_test_blocks;
	$wpds_test_hooks  = array();
	$wpds_test_styles = new WPDS_Test_Styles();
	$wpds_test_blocks = array();
	WPDS\Diagnostics::reset();
}

/* The shared test base class (loaded eagerly: PHPUnit includes test files itself). */
if ( class_exists( 'PHPUnit\Framework\TestCase' ) ) {
	require __DIR__ . '/phpunit/TestCase.php';
}
