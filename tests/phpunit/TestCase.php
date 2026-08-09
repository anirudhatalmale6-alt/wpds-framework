<?php
/**
 * Shared base for the WPDS unit suite.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Resets all global WordPress-stub state between cases so tests cannot leak into
 * each other through the hook, style or block registries.
 */
abstract class TestCase extends PHPUnitTestCase {

	/**
	 * Absolute path to the fixture component directory.
	 *
	 * @param string $name Fixture folder name.
	 * @return string
	 */
	protected function fixture( $name ) {
		return dirname( __DIR__ ) . '/fixtures/components/' . $name;
	}

	/**
	 * Absolute path to a first-party component directory.
	 *
	 * @param string $name Component folder name.
	 * @return string
	 */
	protected function component( $name ) {
		return WPDS_DIR . 'src/components/' . $name;
	}

	/**
	 * Recorded diagnostic messages as one newline-joined string.
	 *
	 * Asserting against this rather than against JSON keeps the expectations readable
	 * — quoted token names survive instead of turning into `\"`.
	 *
	 * @return string
	 */
	protected function diagnostics() {
		return implode(
			"\n",
			array_map(
				function ( $item ) {
					return $item['source'] . ': ' . $item['message'];
				},
				\WPDS\Diagnostics::errors()
			)
		);
	}

	/**
	 * Reset stub state.
	 *
	 * @before
	 * @return void
	 */
	protected function reset_state() {
		wpds_test_reset();
	}
}
