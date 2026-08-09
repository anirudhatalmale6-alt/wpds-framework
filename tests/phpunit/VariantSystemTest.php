<?php
/**
 * Variant System — variants are token overrides of the same component, nothing more.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Component_API;
use WPDS\Variant_System;

/**
 * Test case.
 *
 * @covers \WPDS\Variant_System
 */
class VariantSystemTest extends TestCase {

	/**
	 * The system under test.
	 *
	 * @var Variant_System
	 */
	protected $variants;

	/**
	 * Set up.
	 *
	 * @before
	 * @return void
	 */
	protected function make_system() {
		$this->variants = new Variant_System();
	}

	/**
	 * A variant compiles to a scoped class that repoints tokens — and to nothing else.
	 *
	 * @return void
	 */
	public function test_variant_compiles_to_token_overrides_only() {
		$css = $this->variants->compile( $this->component( 'card' ), '.wpds-card' );

		$this->assertStringContainsString( '.wpds-card--elevated{', $css );
		$this->assertStringContainsString( '--wpds-shadow-card:var(--wpds-shadow-3);', $css );

		// Every declaration in the compiled output must be a custom property.
		preg_match_all( '/\{([^}]*)\}/', $css, $blocks );
		foreach ( $blocks[1] as $block ) {
			foreach ( array_filter( explode( ';', $block ) ) as $decl ) {
				$this->assertStringStartsWith(
					'--wpds-',
					trim( $decl ),
					'A variant emitted a plain CSS declaration. Variants may only repoint tokens.'
				);
			}
		}
	}

	/**
	 * The `default` variant is the base look and emits nothing.
	 *
	 * @return void
	 */
	public function test_default_variant_emits_nothing() {
		$css = $this->variants->compile( $this->component( 'card' ), '.wpds-card' );
		$this->assertStringNotContainsString( '.wpds-card--default', $css );
	}

	/**
	 * A component whose variants override no tokens compiles to an empty string.
	 *
	 * @return void
	 */
	public function test_variants_without_token_overrides_compile_to_nothing() {
		$this->assertSame( '', $this->variants->compile( $this->component( 'button' ), '.wpds-button' ) );
	}

	/**
	 * Class resolution.
	 *
	 * @return void
	 */
	public function test_class_resolution() {
		$this->assertSame( 'wpds-card', $this->variants->classes_for( 'wpds-card', 'default' ) );
		$this->assertSame( 'wpds-card wpds-card--elevated', $this->variants->classes_for( 'wpds-card', 'elevated' ) );
		$this->assertSame( 'wpds-card', $this->variants->classes_for( 'wpds-card', '' ) );
	}

	/**
	 * A hostile variant slug cannot escape the class attribute.
	 *
	 * @return void
	 */
	public function test_class_resolution_sanitises_the_slug() {
		$classes = $this->variants->classes_for( 'wpds-card', 'evil" onmouseover="x' );
		$this->assertStringNotContainsString( '"', $classes );
		$this->assertStringNotContainsString( ' onmouseover', $classes );
	}

	/**
	 * Shipped components have no variant drift.
	 *
	 * @return void
	 */
	public function test_shipped_components_have_no_variant_drift() {
		$api = new Component_API();
		foreach ( array( 'button', 'card', 'service-card' ) as $slug ) {
			$dir      = $this->component( $slug );
			$manifest = $api->load_manifest( $dir );
			$this->assertSame( array(), $this->variants->validate( $dir, $manifest ), "$slug has variant drift." );
		}
	}

	/**
	 * Validation catches an option the CSS never defines, and a definition no option
	 * exposes. Both directions matter: one shows an author a variant that does
	 * nothing, the other ships CSS nobody can reach.
	 *
	 * @return void
	 */
	public function test_validation_catches_drift_in_both_directions() {
		$api      = new Component_API();
		$dir      = $this->fixture( 'variant-drift' );
		$manifest = $api->load_manifest( $dir );

		$errors = $this->variants->validate( $dir, $manifest );

		$this->assertCount( 2, $errors );
		$this->assertStringContainsString( 'does not define', $errors[0] );
		$this->assertStringContainsString( 'quiet', $errors[0] );
		$this->assertStringContainsString( 'never offers', $errors[1] );
		$this->assertStringContainsString( 'loud', $errors[1] );
	}

	/**
	 * A variant may not set an arbitrary CSS property, and may not smuggle a value
	 * that breaks out of the declaration.
	 *
	 * @return void
	 */
	public function test_validation_rejects_non_tokens_and_unsafe_values() {
		$api      = new Component_API();
		$dir      = $this->fixture( 'variant-unsafe' );
		$manifest = $api->load_manifest( $dir );

		$errors = $this->variants->validate( $dir, $manifest );

		$this->assertCount( 2, $errors );
		$this->assertStringContainsString( 'not a "--wpds-*" token', $errors[0] );
		$this->assertStringContainsString( 'not a safe CSS value', $errors[1] );

		// And compilation refuses to emit either of them, even if validation is skipped.
		$css = $this->variants->compile( $dir, '.wpds-variant-unsafe' );
		$this->assertStringNotContainsString( 'display:none', $css );
		$this->assertStringNotContainsString( 'color:red', $css );
	}

	/**
	 * A component with no variants.json is legitimate.
	 *
	 * @return void
	 */
	public function test_no_variants_file_is_not_an_error() {
		$api      = new Component_API();
		$dir      = $this->fixture( 'overrides' );
		$manifest = $api->load_manifest( $dir );

		$this->assertSame( array(), $this->variants->validate( $dir, $manifest ) );
		$this->assertSame( '', $this->variants->compile( $dir, '.x' ) );
		$this->assertSame( array(), $this->variants->variants_for( $dir ) );
	}

	/**
	 * The declared variant list is reported.
	 *
	 * @return void
	 */
	public function test_variants_for_lists_slugs() {
		$this->assertSame(
			array( 'default', 'elevated', 'outlined', 'minimal' ),
			$this->variants->variants_for( $this->component( 'card' ) )
		);
	}
}
