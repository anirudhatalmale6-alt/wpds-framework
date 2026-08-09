<?php
/**
 * Component manifest validation — the component contract.
 *
 * These tests are the executable form of docs/COMPONENT-MANIFEST.md. If a rule is
 * documented there, it is asserted here; if it is asserted here, it is enforced at
 * registration time. That three-way agreement is what makes the contract stable.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Component_API;
use WPDS\Diagnostics;

/**
 * Test case.
 *
 * @covers \WPDS\Component_API
 */
class ManifestValidationTest extends TestCase {

	/**
	 * The system under test.
	 *
	 * @var Component_API
	 */
	protected $api;

	/**
	 * Set up.
	 *
	 * @before
	 * @return void
	 */
	protected function make_api() {
		$this->api = new Component_API();
	}

	/**
	 * Every first-party component satisfies its own contract.
	 *
	 * @return void
	 */
	public function test_all_shipped_components_are_valid() {
		foreach ( array( 'button', 'card', 'service-card' ) as $slug ) {
			$manifest = $this->api->load_manifest( $this->component( $slug ) );
			$this->assertIsArray( $manifest, sprintf( '%s failed to load: %s', $slug, $this->diagnostics() ) );
		}
		$this->assertFalse( Diagnostics::has_errors() );
	}

	/**
	 * A valid fixture loads and normalises.
	 *
	 * @return void
	 */
	public function test_valid_manifest_loads_and_normalises() {
		$manifest = $this->api->load_manifest( $this->fixture( 'valid-basic' ) );

		$this->assertSame( 'fixture/basic', $manifest['name'] );
		$this->assertSame( 'static', $manifest['render'] );
		// Optional keys are filled in so downstream code never has to check isset().
		$this->assertSame( array(), $manifest['uses'] );
		$this->assertSame( array(), $manifest['behavior'] );
		$this->assertArrayHasKey( 'tokens', $manifest['design'] );
		$this->assertArrayHasKey( 'instanceOverrides', $manifest['design'] );
	}

	/**
	 * Registration data flows: name.
	 *
	 * @return void
	 */
	public function test_rejects_a_malformed_component_name() {
		$this->assertNull( $this->api->load_manifest( $this->fixture( 'invalid-name' ) ) );
		$this->assertTrue( Diagnostics::has_errors() );
		$this->assertStringContainsString( 'Invalid "name"', Diagnostics::errors()[0]['message'] );
	}

	/**
	 * A structure default outside its own option list is a contradiction.
	 *
	 * @return void
	 */
	public function test_rejects_a_structure_default_outside_its_options() {
		$this->assertNull( $this->api->load_manifest( $this->fixture( 'invalid-structure' ) ) );
		$messages = $this->diagnostics();
		$this->assertStringContainsString( 'not one of its options', $messages );
	}

	/**
	 * The design lock: a component may not re-open per-instance design through
	 * native block supports. Without this rule, token propagation is a promise the
	 * framework cannot keep.
	 *
	 * @return void
	 */
	public function test_rejects_a_component_that_reopens_design_via_supports() {
		$this->assertNull( $this->api->load_manifest( $this->fixture( 'invalid-supports' ) ) );
		$this->assertStringContainsString( '"supports.color" must be false', $this->diagnostics() );
	}

	/**
	 * A component may only expose an instance override for a token it declares.
	 *
	 * @return void
	 */
	public function test_rejects_an_override_for_an_undeclared_token() {
		$this->assertNull( $this->api->load_manifest( $this->fixture( 'invalid-override' ) ) );
		$this->assertStringContainsString( 'not listed in "design.tokens"', $this->diagnostics() );
	}

	/**
	 * Declaring dynamic rendering without a renderer is caught at load time, not at
	 * render time on somebody's live page.
	 *
	 * @return void
	 */
	public function test_rejects_dynamic_without_render_php() {
		$this->assertNull( $this->api->load_manifest( $this->fixture( 'dynamic-no-render' ) ) );
		$this->assertStringContainsString( 'no render.php', $this->diagnostics() );
	}

	/**
	 * `uses` entries must be component names.
	 *
	 * @return void
	 */
	public function test_rejects_a_malformed_uses_entry() {
		$this->assertNull( $this->api->load_manifest( $this->fixture( 'invalid-uses' ) ) );
		$this->assertStringContainsString( 'Invalid entry in "uses"', $this->diagnostics() );
	}

	/**
	 * A missing manifest is an error with a usable message, not a silent skip.
	 *
	 * @return void
	 */
	public function test_missing_manifest_is_reported() {
		$this->assertNull( $this->api->load_manifest( '/definitely/not/here' ) );
		$this->assertStringContainsString( 'No component.json', $this->diagnostics() );
	}

	/**
	 * A framework-version constraint the running build cannot satisfy blocks
	 * registration, with a message naming both versions.
	 *
	 * @return void
	 */
	public function test_rejects_a_component_requiring_a_newer_framework() {
		$errors = $this->api->validate_manifest(
			array(
				'name'      => 'fixture/future',
				'title'     => 'Future',
				'version'   => '1.0.0',
				'render'    => 'static',
				'requires'  => array( 'wpds' => '>=99.0.0' ),
				'uses'      => array(),
				'content'   => array(),
				'structure' => array(),
				'design'    => array(
					'tokens'            => array(),
					'instanceOverrides' => array(),
				),
				'supports'  => array(),
			)
		);

		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'Requires WPDS >=99.0.0', $errors[0] );
	}

	/**
	 * CONTENT and STRUCTURE become block attributes; DESIGN and BEHAVIOR do not.
	 *
	 * @return void
	 */
	public function test_compiles_content_and_structure_but_not_design() {
		$manifest   = $this->api->load_manifest( $this->component( 'service-card' ) );
		$attributes = $this->api->compile_attributes( $manifest );

		// Content.
		$this->assertArrayHasKey( 'title', $attributes );
		$this->assertArrayHasKey( 'buttonText', $attributes );
		// Structure, bounded by an enum.
		$this->assertArrayHasKey( 'variant', $attributes );
		$this->assertSame( array( 'default', 'elevated', 'outlined', 'minimal' ), $attributes['variant']['enum'] );
		// Design contributes nothing: Service Card whitelists no overrides.
		foreach ( array_keys( $attributes ) as $key ) {
			$this->assertStringStartsNotWith( 'ovr_', $key );
		}
	}

	/**
	 * A whitelisted override becomes exactly one attribute, under a stable name.
	 *
	 * @return void
	 */
	public function test_whitelisted_override_becomes_one_attribute() {
		$manifest   = $this->api->load_manifest( $this->fixture( 'overrides' ) );
		$attributes = $this->api->compile_attributes( $manifest );

		$this->assertArrayHasKey( 'ovr_radius_card', $attributes );
		$this->assertArrayNotHasKey( 'ovr_color_primary', $attributes );
		$this->assertSame( 'ovr_radius_card', $this->api->override_attribute_name( '--wpds-radius-card' ) );
	}

	/**
	 * Attribute defaults follow the declared type.
	 *
	 * @return void
	 */
	public function test_attribute_defaults_match_their_declared_type() {
		$attributes = $this->api->compile_attributes(
			array(
				'content'   => array(
					'flag'  => array( 'type' => 'boolean' ),
					'count' => array( 'type' => 'integer' ),
					'items' => array( 'type' => 'array' ),
					'text'  => array( 'type' => 'string' ),
				),
				'structure' => array(),
				'design'    => array( 'instanceOverrides' => array() ),
			)
		);

		$this->assertFalse( $attributes['flag']['default'] );
		$this->assertSame( 0, $attributes['count']['default'] );
		$this->assertSame( array(), $attributes['items']['default'] );
		$this->assertSame( '', $attributes['text']['default'] );
	}

	/**
	 * An out-of-enum structure value falls back to the declared default rather than
	 * emitting an unknown class name onto the page.
	 *
	 * @return void
	 */
	public function test_instance_validation_clamps_structure_to_its_options() {
		$manifest = $this->api->load_manifest( $this->component( 'service-card' ) );

		$clean = $this->api->validate_instance(
			$manifest,
			array(
				'variant'   => 'wat',
				'alignment' => 'center',
			)
		);

		$this->assertSame( 'default', $clean['variant'], 'Unknown variant should fall back to the default.' );
		$this->assertSame( 'center', $clean['alignment'], 'A valid option must be preserved.' );
	}

	/**
	 * Content values are coerced to their declared types.
	 *
	 * @return void
	 */
	public function test_instance_validation_coerces_content_types() {
		$manifest = array(
			'structure' => array(),
			'content'   => array(
				'flag'  => array( 'type' => 'boolean' ),
				'count' => array( 'type' => 'integer' ),
			),
			'design'    => array( 'instanceOverrides' => array() ),
		);

		$clean = $this->api->validate_instance(
			$manifest,
			array(
				'flag'  => '1',
				'count' => '7',
			)
		);

		$this->assertTrue( $clean['flag'] );
		$this->assertSame( 7, $clean['count'] );
	}

	/**
	 * The instance-override escape hatch is narrow by construction: only whitelisted
	 * tokens, only safe values.
	 *
	 * @dataProvider unsafe_css_values
	 *
	 * @param string $value Candidate value.
	 * @return void
	 */
	public function test_instance_overrides_reject_unsafe_values( $value ) {
		$manifest = $this->api->load_manifest( $this->fixture( 'overrides' ) );
		$style    = $this->api->instance_style( $manifest, array( 'ovr_radius_card' => $value ) );
		$this->assertSame( '', $style, sprintf( 'Accepted an unsafe override value: %s', $value ) );
	}

	/**
	 * Values that must never survive sanitisation.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function unsafe_css_values() {
		return array(
			'declaration break-out' => array( '2px;} body { display:none' ),
			'remote fetch'          => array( 'url(https://evil.example/x.png)' ),
			'legacy expression'     => array( 'expression(alert(1))' ),
			'comment injection'     => array( '2px /* } */' ),
			'at-rule'               => array( '@import "x"' ),
			'markup'                => array( '<script>' ),
		);
	}

	/**
	 * A legitimate override value passes through.
	 *
	 * @return void
	 */
	public function test_instance_override_emits_a_single_declaration() {
		$manifest = $this->api->load_manifest( $this->fixture( 'overrides' ) );

		$this->assertSame(
			'--wpds-radius-card:2px;',
			$this->api->instance_style( $manifest, array( 'ovr_radius_card' => '2px' ) )
		);
		// A token that is NOT whitelisted contributes nothing, even if an attribute
		// with the right shape is forged onto the instance.
		$this->assertSame(
			'--wpds-radius-card:2px;',
			$this->api->instance_style(
				$manifest,
				array(
					'ovr_radius_card'   => '2px',
					'ovr_color_primary' => 'red',
				)
			)
		);
	}
}
