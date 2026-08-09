<?php
/**
 * Token Engine — token resolution, primitive → semantic inheritance, deprecation
 * aliasing and token-source validation.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Token_Engine;

/**
 * Test case.
 *
 * @covers \WPDS\Token_Engine
 */
class TokenEngineTest extends TestCase {

	/**
	 * The shipped token source must be valid. This is the check that stops a typo in
	 * tokens.json from reaching a release.
	 *
	 * @return void
	 */
	public function test_shipped_tokens_are_valid() {
		$engine = new Token_Engine();
		$this->assertSame( array(), $engine->validate_tokens(), 'tokens/tokens.json failed validation.' );
	}

	/**
	 * Semantic tokens must reference primitives through var(), never by copying the
	 * literal value — that live reference IS the propagation mechanism.
	 *
	 * @return void
	 */
	public function test_generated_css_keeps_the_primitive_reference_live() {
		$css = file_get_contents( WPDS_DIR . 'build/tokens.css' );

		$this->assertStringContainsString( '--wpds-radius-3: 12px;', $css, 'Primitive missing.' );
		$this->assertStringContainsString(
			'--wpds-radius-card: var(--wpds-radius-3);',
			$css,
			'Semantic token inlined a literal instead of referencing its primitive — token propagation would break.'
		);
	}

	/**
	 * No semantic token may inline a raw value where a primitive reference was written.
	 *
	 * @return void
	 */
	public function test_no_semantic_token_inlines_a_primitive_value() {
		$engine = new Token_Engine();
		$data   = $engine->tokens();
		$css    = file_get_contents( WPDS_DIR . 'build/tokens.css' );

		foreach ( $data['semantic'] as $name => $value ) {
			if ( ! preg_match( '/\{([a-z0-9-]+)\.([a-z0-9-]+)\}/i', (string) $value, $m ) ) {
				continue;
			}
			$expected = sprintf( 'var(--wpds-%s-%s)', $m[1], $m[2] );
			$this->assertMatchesRegularExpression(
				'/--wpds-' . preg_quote( $name, '/' ) . ':[^;]*' . preg_quote( $expected, '/' ) . '/',
				$css,
				sprintf( 'Semantic token "%s" does not reference %s live.', $name, $expected )
			);
		}
	}

	/**
	 * A renamed token keeps resolving through an emitted alias, so third-party CSS
	 * written against the old name survives the rename.
	 *
	 * @return void
	 */
	public function test_deprecated_tokens_still_resolve_through_an_alias() {
		$engine       = new Token_Engine();
		$deprecations = $engine->deprecations();
		$css          = file_get_contents( WPDS_DIR . 'build/tokens.css' );

		$this->assertNotEmpty( $deprecations, 'Expected the 0.3.0 token renames to be recorded as deprecations.' );

		foreach ( $deprecations as $old => $spec ) {
			$this->assertStringContainsString(
				sprintf( '--wpds-%s: var(--wpds-%s);', $old, $spec['replacement'] ),
				$css,
				sprintf( 'Deprecated token "%s" has no emitted alias; existing CSS using it would silently break.', $old )
			);
			$this->assertArrayHasKey( 'removeIn', $spec, 'A deprecation must say which release removes it.' );
		}
	}

	/**
	 * Validation catches a semantic token pointing at a primitive that does not exist.
	 *
	 * @return void
	 */
	public function test_validation_rejects_a_dangling_primitive_reference() {
		$engine = new Token_Engine();
		$errors = $engine->validate_tokens(
			array(
				'version'    => '1.0.0',
				'primitives' => array( 'color' => array( 'red' => '#f00' ) ),
				'semantic'   => array( 'color-primary' => '{color.blue}' ),
				'deprecated' => array(),
			)
		);

		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'unknown primitive', $errors[0] );
	}

	/**
	 * Validation catches a deprecation whose replacement does not exist.
	 *
	 * @return void
	 */
	public function test_validation_rejects_a_deprecation_pointing_nowhere() {
		$engine = new Token_Engine();
		$errors = $engine->validate_tokens(
			array(
				'version'    => '1.0.0',
				'primitives' => array(),
				'semantic'   => array( 'radius-card' => '12px' ),
				'deprecated' => array( 'radius-box' => array( 'replacement' => 'radius-nope' ) ),
			)
		);

		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'does not exist', $errors[0] );
	}

	/**
	 * Token names follow the documented convention.
	 *
	 * @return void
	 */
	public function test_validation_rejects_a_badly_named_semantic_token() {
		$engine = new Token_Engine();
		$errors = $engine->validate_tokens(
			array(
				'version'    => '1.0.0',
				'primitives' => array(),
				'semantic'   => array( 'Radius_Card' => '12px' ),
				'deprecated' => array(),
			)
		);

		$this->assertNotEmpty( $errors );
		$this->assertStringContainsString( 'Invalid semantic token name', $errors[0] );
	}

	/**
	 * The `wpds/tokens` filter is applied to the token source.
	 *
	 * @return void
	 */
	public function test_tokens_filter_is_applied() {
		add_filter(
			'wpds/tokens',
			function ( $data ) {
				$data['semantic']['color-brand'] = '#abcdef';
				return $data;
			}
		);

		$engine = new Token_Engine();
		$this->assertArrayHasKey( 'color-brand', $engine->tokens()['semantic'] );
	}

	/**
	 * Site-level overrides are emitted, and unsafe values are rejected rather than
	 * escaped into something that still parses as CSS.
	 *
	 * @return void
	 */
	public function test_site_overrides_reject_unsafe_values() {
		wp_register_style( 'wpds-tokens' );

		add_filter(
			'wpds/token_overrides',
			function () {
				return array(
					'radius-card' => '2px',
					'color-text'  => 'red;}body{display:none',
				);
			}
		);

		$engine = new Token_Engine();
		$engine->emit_overrides();

		$inline = implode( '', wp_styles()->registered['wpds-tokens']->extra['after'] );
		$this->assertStringContainsString( '--wpds-radius-card:2px;', $inline );
		$this->assertStringNotContainsString( 'display:none', $inline );
		$this->assertStringNotContainsString( '--wpds-color-text', $inline );
	}

	/**
	 * The token layer never uses !important — a theme must always be able to win.
	 *
	 * @return void
	 */
	public function test_no_important_anywhere_in_the_generated_css() {
		$css = file_get_contents( WPDS_DIR . 'build/tokens.css' );
		$this->assertStringNotContainsString( '!important', $css );
	}
}
