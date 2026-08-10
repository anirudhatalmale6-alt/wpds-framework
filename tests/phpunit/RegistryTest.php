<?php
/**
 * Component registration and asset wiring.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Component_API;
use WPDS\Diagnostics;
use WPDS\Registry;
use WPDS\Variant_System;

/**
 * Test case.
 *
 * @covers \WPDS\Registry
 */
class RegistryTest extends TestCase {

	/**
	 * A registry wired the same way the plugin wires it.
	 *
	 * @return Registry
	 */
	protected function registry() {
		return new Registry( new Component_API(), new Variant_System() );
	}

	/**
	 * The three shipped components register cleanly, with no diagnostics.
	 *
	 * @return void
	 */
	public function test_registers_the_shipped_components() {
		$registry = $this->registry();
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$components = $registry->components();

		$this->assertArrayHasKey( 'wpds/button', $components );
		$this->assertArrayHasKey( 'wpds/card', $components );
		$this->assertArrayHasKey( 'wpds/service-card', $components );

		// Count against the filesystem rather than a literal. A hard-coded number here
		// would have to be edited for every new component — which is exactly the kind of
		// per-component chore the library phase is supposed to eliminate.
		$this->assertCount(
			count( glob( WPDS_DIR . 'src/components/*', GLOB_ONLYDIR ) ),
			$components,
			'Every component directory should have produced a registered component.'
		);
		$this->assertSame( array(), Diagnostics::errors(), 'Shipped components must register without diagnostics.' );
	}

	/**
	 * Rendering strategy comes from the manifest, per component — dynamic is not
	 * mandatory, and static is not mandatory either.
	 *
	 * @return void
	 */
	public function test_render_strategy_is_per_component() {
		$registry = $this->registry();
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$this->assertSame( 'static', $registry->get( 'wpds/button' )['render'] );
		$this->assertSame( 'static', $registry->get( 'wpds/card' )['render'] );
		$this->assertSame( 'dynamic', $registry->get( 'wpds/service-card' )['render'] );
	}

	/**
	 * Only dynamic components get a render callback.
	 *
	 * @return void
	 */
	public function test_only_dynamic_components_get_a_render_callback() {
		$registry = $this->registry();
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$blocks = wpds_test_registered_blocks();

		$this->assertNull( $blocks['wpds/button']->render_callback );
		$this->assertIsCallable( $blocks['wpds/service-card']->render_callback );
	}

	/**
	 * An invalid component does not register, and does not take the valid ones with it.
	 *
	 * @return void
	 */
	public function test_an_invalid_component_is_rejected_without_blocking_the_others() {
		$registry = $this->registry();
		$registry->register_component( $this->fixture( 'valid-basic' ) );
		$registry->register_component( $this->fixture( 'invalid-name' ) );
		$registry->boot();

		$this->assertArrayHasKey( 'fixture/basic', $registry->components() );
		$this->assertCount( 1, $registry->components() );
		$this->assertTrue( Diagnostics::has_errors() );
	}

	/**
	 * Registering the same component name twice is reported, not silently merged.
	 *
	 * @return void
	 */
	public function test_duplicate_registration_is_reported() {
		$registry = $this->registry();
		$registry->register_component( $this->fixture( 'valid-basic' ) );
		$registry->register_component( $this->fixture( 'valid-basic' ) . '/../valid-basic' );
		$registry->boot();

		// The path is queued twice under different spellings; the second is refused
		// at the name level.
		$this->assertCount( 1, $registry->components() );
	}

	/**
	 * Variant CSS is attached to the component's OWN style handle, so WordPress
	 * loads it only when the component is on the page.
	 *
	 * @return void
	 */
	public function test_variant_css_is_attached_to_the_components_own_handle() {
		$registry = $this->registry();
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$handle = $registry->get( 'wpds/service-card' )['handle'];
		$this->assertSame( 'wpds-service-card-style', $handle );

		$inline = implode( '', wp_styles()->registered[ $handle ]->extra['after'] );
		$this->assertStringContainsString( '.wpds-service-card--elevated{', $inline );
		$this->assertStringContainsString( '--wpds-shadow-card:var(--wpds-shadow-3);', $inline );
	}

	/**
	 * Button defines variants with no token overrides, so it emits no inline CSS —
	 * an asymmetry worth pinning down so it is not mistaken for a bug later.
	 *
	 * @return void
	 */
	public function test_a_component_whose_variants_override_nothing_emits_no_inline_css() {
		$registry = $this->registry();
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$handle = $registry->get( 'wpds/button' )['handle'];
		$this->assertArrayNotHasKey( 'after', wp_styles()->registered[ $handle ]->extra );
	}

	/**
	 * Composition becomes a real stylesheet dependency.
	 *
	 * @return void
	 */
	public function test_composition_becomes_a_stylesheet_dependency() {
		$registry = $this->registry();
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$deps = wp_styles()->registered['wpds-service-card-style']->deps;
		$this->assertContains( 'wpds-button-style', $deps, 'Service Card renders a .wpds-button and must pull its CSS.' );

		// ...and not the other way round: Button must stay standalone.
		$this->assertNotContains( 'wpds-service-card-style', wp_styles()->registered['wpds-button-style']->deps );
	}

	/**
	 * THE REGRESSION GUARD FOR THE 0.2.1 DEFECT, generalised.
	 *
	 * Top → middle → leaf, where `middle` ships no stylesheet at all. Wiring only
	 * direct edges would attach nothing (middle has no handle) and leaf's CSS would
	 * never load. Wiring the transitive closure keeps the chain intact.
	 *
	 * @return void
	 */
	public function test_transitive_css_survives_a_dependency_that_ships_no_stylesheet() {
		$registry = $this->registry();
		foreach ( array( 'chain-leaf', 'chain-middle', 'chain-top' ) as $fixture ) {
			$registry->register_component( $this->fixture( $fixture ) );
		}
		$registry->boot();

		$this->assertSame( '', $registry->get( 'fixture/chain-middle' )['handle'], 'Fixture precondition: middle ships no CSS.' );

		$deps = wp_styles()->registered['fixture-chain-top-style']->deps;
		$this->assertContains(
			'fixture-chain-leaf-style',
			$deps,
			'A dependency without CSS broke the chain — this is the 0.2.1 under-loading defect returning.'
		);
	}

	/**
	 * A composition cycle is reported and does not hang registration.
	 *
	 * @return void
	 */
	public function test_a_composition_cycle_is_reported() {
		$registry = $this->registry();
		$registry->register_component( $this->fixture( 'cycle-a' ) );
		$registry->register_component( $this->fixture( 'cycle-b' ) );
		$registry->boot();

		$this->assertStringContainsString( 'Circular composition', $this->diagnostics() );
	}

	/**
	 * A `uses` entry naming a component nobody registered is reported.
	 *
	 * @return void
	 */
	public function test_a_missing_dependency_is_reported() {
		$registry = $this->registry();
		$registry->register_component( $this->fixture( 'missing-dep' ) );
		$registry->boot();

		$this->assertStringContainsString( 'no such component is registered', $this->diagnostics() );
	}

	/**
	 * Variant drift between component.json and variants.json blocks registration.
	 *
	 * @return void
	 */
	public function test_variant_drift_blocks_registration() {
		$registry = $this->registry();
		$registry->register_component( $this->fixture( 'variant-drift' ) );
		$registry->boot();

		$this->assertSame( array(), $registry->components() );
		$messages = $this->diagnostics();
		$this->assertStringContainsString( 'does not define', $messages );
		$this->assertStringContainsString( 'never offers', $messages );
	}

	/**
	 * Booting twice is a no-op rather than a double registration.
	 *
	 * @return void
	 */
	public function test_double_boot_is_refused() {
		$registry = $this->registry();
		$registry->register_component( $this->fixture( 'valid-basic' ) );
		$registry->boot();
		$registry->boot();

		$this->assertCount( 1, $registry->components() );
		$this->assertStringContainsString( 'more than once', $this->diagnostics() );
	}

	/**
	 * Third-party registration goes through the same path as first-party.
	 *
	 * @return void
	 */
	public function test_third_parties_register_through_the_same_contract() {
		$registry = $this->registry();

		add_action(
			'wpds/register',
			function ( $r ) {
				$r->register_component( dirname( __DIR__ ) . '/fixtures/components/valid-basic' );
			}
		);
		do_action( 'wpds/register', $registry );
		$registry->boot();

		$this->assertArrayHasKey( 'fixture/basic', $registry->components() );
	}
}
