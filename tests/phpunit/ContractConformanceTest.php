<?php
/**
 * The component contract, enforced over EVERY registered component.
 *
 * This is the file that makes "adding the 50th component is the same process as
 * adding the 4th" true rather than aspirational.
 *
 * Every other test names a component. That is fine for testing the framework, but
 * it is exactly how a contract quietly stops being enforced: component #12 gets
 * written, nobody writes its tests, and two releases later half the library
 * silently violates a rule everyone still believes is in force.
 *
 * So the checks are parameterised over whatever is registered. Add a component and
 * it is covered the moment it exists — no new test file, no checklist to remember.
 *
 * The rules themselves live in {@see \WPDS\Contract_Checker}, not here, so that the
 * CLI runner (`bin/conformance.php`) and anybody else's CI enforce exactly the same
 * contract rather than a copy of it that drifts.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Component_API;
use WPDS\Contract_Checker;
use WPDS\Diagnostics;
use WPDS\Registry;
use WPDS\Variant_System;

/**
 * Test case.
 *
 * @covers \WPDS\Contract_Checker
 */
class ContractConformanceTest extends TestCase {

	/**
	 * Cached check results, keyed by component directory.
	 *
	 * The checker walks the whole directory once so that composition between
	 * components resolves; caching keeps that to a single pass for the whole suite.
	 *
	 * @var array<string,array<string,string[]>>|null
	 */
	protected static $results = null;

	/**
	 * Run the contract over every first-party component, once.
	 *
	 * @return array<string,array<string,string[]>>
	 */
	protected static function results() {
		if ( null === self::$results ) {
			self::$results = ( new Contract_Checker() )->check_directory( WPDS_DIR . 'src/components' );
			Diagnostics::reset();
		}
		return self::$results;
	}

	/**
	 * Every first-party component directory.
	 *
	 * A data provider runs before the test-case instance exists, so this reads the
	 * filesystem directly rather than going through the registry.
	 *
	 * @return array<string,array{0:string,1:string}> label => [ slug, dir ]
	 */
	public function components() {
		$dirs = glob( dirname( __DIR__, 2 ) . '/src/components/*', GLOB_ONLYDIR );
		$out  = array();
		foreach ( (array) $dirs as $dir ) {
			$out[ basename( $dir ) ] = array( basename( $dir ), $dir );
		}
		return $out;
	}

	/**
	 * Assert one contract rule passes for one component.
	 *
	 * @param string $rule Rule id.
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	protected function assertRulePasses( $rule, $slug, $dir ) {
		$results = self::results();
		$this->assertArrayHasKey( $dir, $results, "$slug was not discovered by the checker." );

		$this->assertSame(
			array(),
			$results[ $dir ][ $rule ],
			sprintf(
				"%s fails the \"%s\" rule (%s):\n  - %s",
				$slug,
				$rule,
				Contract_Checker::rules()[ $rule ],
				implode( "\n  - ", $results[ $dir ][ $rule ] )
			)
		);
	}

	/* ---------------------------------------------------- one rule each --- */

	/**
	 * The component.json manifest is valid.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_manifest_is_valid( $slug, $dir ) {
		$this->assertRulePasses( 'manifest', $slug, $dir );
	}

	/**
	 * Folder name, manifest name and block.json agree.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_identity_is_consistent( $slug, $dir ) {
		$this->assertRulePasses( 'identity', $slug, $dir );
	}

	/**
	 * The declared rendering strategy has exactly the files it needs — and none it
	 * does not. A stray render.php beside a save.js is dead code that someone will
	 * eventually edit while wondering why nothing changes.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_render_strategy_has_its_files( $slug, $dir ) {
		$this->assertRulePasses( 'files', $slug, $dir );
	}

	/**
	 * No component re-opens per-instance design through native block supports.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_design_supports_are_locked( $slug, $dir ) {
		$this->assertRulePasses( 'design-lock', $slug, $dir );
	}

	/**
	 * Block attributes and the compiled manifest agree.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_block_attributes_match_the_manifest( $slug, $dir ) {
		$this->assertRulePasses( 'attributes', $slug, $dir );
	}

	/**
	 * Component CSS consumes defined SEMANTIC tokens only.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_css_uses_semantic_tokens_only( $slug, $dir ) {
		$this->assertRulePasses( 'tokens', $slug, $dir );
	}

	/**
	 * The design.tokens list matches what the stylesheet actually uses.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_declared_tokens_match_actual_usage( $slug, $dir ) {
		$this->assertRulePasses( 'declared', $slug, $dir );
	}

	/**
	 * No component hard-codes a design value its tokens should own.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_css_hard_codes_no_design_values( $slug, $dir ) {
		$this->assertRulePasses( 'literals', $slug, $dir );
	}

	/**
	 * Variants agree with the manifest and only repoint tokens.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_variants_conform( $slug, $dir ) {
		$this->assertRulePasses( 'variants', $slug, $dir );
	}

	/**
	 * A component that renders another component's markup declares it in `uses`.
	 *
	 * This is the check that would have caught the 0.2.1 under-loading defect at
	 * authoring time rather than on a rendered page.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_composition_is_declared( $slug, $dir ) {
		$this->assertRulePasses( 'composition', $slug, $dir );
	}

	/**
	 * Dynamic renderers escape everything they print.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_dynamic_renderers_escape_their_output( $slug, $dir ) {
		$this->assertRulePasses( 'escaping', $slug, $dir );
	}

	/* ------------------------------------------------- beyond the checker --- */

	/**
	 * Every component groups under the WPDS inserter category.
	 *
	 * Not part of the shared contract: a third-party plugin may legitimately want its
	 * own category, so this is a first-party house rule rather than a framework rule.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_category_is_consistent( $slug, $dir ) {
		$block = json_decode( file_get_contents( "$dir/block.json" ), true );
		$this->assertSame( 'wpds-cards', $block['category'], "$slug is not in the WPDS inserter category." );
	}

	/**
	 * A dynamic component's rendered markup carries no design values.
	 *
	 * Renders every dynamic component with its declared defaults. This is the
	 * property that lets a token change restyle content published a year ago, and it
	 * needs a running registry rather than static analysis.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_dynamic_render_emits_no_design_values( $slug, $dir ) {
		$api      = new Component_API();
		$manifest = $api->load_manifest( $dir );

		$this->assertIsArray( $manifest, $this->diagnostics() );

		if ( 'dynamic' !== $manifest['render'] ) {
			$this->assertTrue( true, 'Static component; covered by the saved-content E2E check.' );
			return;
		}

		$registry = new Registry( new Component_API(), new Variant_System() );
		$registry->register_component( $dir );
		$registry->boot();

		$blocks = wpds_test_registered_blocks();
		$this->assertArrayHasKey( $manifest['name'], $blocks, "$slug did not register." );

		$attributes = array();
		foreach ( $api->compile_attributes( $manifest ) as $key => $spec ) {
			$attributes[ $key ] = $spec['default'];
		}

		$html = call_user_func( $blocks[ $manifest['name'] ]->render_callback, $attributes, '' );

		// Framework-owned icon geometry is not instance design.
		$markup = preg_replace( '#<svg.*?</svg>#s', '', $html );

		$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b/i', $markup, "$slug: colour literal in rendered markup." );
		$this->assertDoesNotMatchRegularExpression( '/\d+(px|rem|em)\b/i', $markup, "$slug: dimension literal in rendered markup." );
		$this->assertStringNotContainsString( 'box-shadow', $markup, "$slug: shadow in rendered markup." );
		$this->assertStringNotContainsString( 'font-family', $markup, "$slug: font family in rendered markup." );
	}

	/* -------------------------------------------------------------- whole --- */

	/**
	 * The whole library registers together, cleanly, with composition wired.
	 *
	 * @return void
	 */
	public function test_the_library_registers_as_a_whole() {
		$registry = new Registry( new Component_API(), new Variant_System() );
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$this->assertSame( array(), Diagnostics::errors(), 'The library produced diagnostics: ' . $this->diagnostics() );
		$this->assertCount(
			count( $this->components() ),
			$registry->components(),
			'Not every component directory produced a registered component.'
		);
		$this->assertSame( array(), $registry->resolver()->cycles(), 'The composition graph has a cycle.' );
		$this->assertSame( array(), $registry->resolver()->missing(), 'A declared dependency does not exist.' );
	}

	/**
	 * Every component that composes another gets its stylesheet dependency wired.
	 *
	 * @return void
	 */
	public function test_composition_is_wired_for_the_whole_library() {
		$registry = new Registry( new Component_API(), new Variant_System() );
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();

		$styles  = wp_styles();
		$checked = 0;

		foreach ( $registry->components() as $name => $info ) {
			foreach ( $registry->dependencies_of( $name ) as $dependency ) {
				$dep_handle = $registry->get( $dependency )['handle'];
				if ( ! $dep_handle || ! $info['handle'] ) {
					continue;
				}
				$this->assertContains(
					$dep_handle,
					$styles->registered[ $info['handle'] ]->deps,
					"$name composes $dependency but its CSS dependency was not wired."
				);
				++$checked;
			}
		}

		$this->assertGreaterThan( 0, $checked, 'No composition edges were checked — the library should have some.' );
	}

	/**
	 * Every rule the checker advertises is actually exercised by this suite.
	 *
	 * Guards the thing this file exists to prevent: a rule that is defined, believed
	 * to be enforced, and silently never run.
	 *
	 * @return void
	 */
	public function test_every_contract_rule_is_exercised() {
		$methods = get_class_methods( $this );
		$source  = '';
		foreach ( $methods as $method ) {
			$source .= $method;
		}
		$source .= file_get_contents( __FILE__ );

		foreach ( array_keys( Contract_Checker::rules() ) as $rule ) {
			$this->assertStringContainsString(
				"'$rule'",
				$source,
				sprintf( 'Contract rule "%s" is defined but no test asserts it.', $rule )
			);
		}
	}
}
