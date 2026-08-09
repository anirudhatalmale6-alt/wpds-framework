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
 * So the checks below are parameterised over whatever is registered. Add a
 * component and it is covered the moment it exists — no new test file, no
 * checklist to remember. Fail to conform and CI fails, naming the component and
 * the rule.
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
 * @covers \WPDS\Component_API
 * @covers \WPDS\Registry
 * @covers \WPDS\Variant_System
 */
class ContractConformanceTest extends TestCase {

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
			$slug         = basename( $dir );
			$out[ $slug ] = array( $slug, $dir );
		}
		return $out;
	}

	/**
	 * Read a component's manifest, failing the test with the diagnostics if invalid.
	 *
	 * @param string $dir Component directory.
	 * @return array
	 */
	protected function manifest( $dir ) {
		$manifest = ( new Component_API() )->load_manifest( $dir );
		$this->assertIsArray( $manifest, 'Manifest did not load: ' . $this->diagnostics() );
		return $manifest;
	}

	/**
	 * The tokens a stylesheet references.
	 *
	 * @param string $file Stylesheet path.
	 * @return string[]
	 */
	protected function tokens_used( $file ) {
		if ( ! file_exists( $file ) ) {
			return array();
		}
		preg_match_all( '/--wpds-[a-z0-9-]+/', file_get_contents( $file ), $m );
		return array_values( array_unique( $m[0] ) );
	}

	/* ------------------------------------------------------------ manifest --- */

	/**
	 * Every component's manifest is valid.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_manifest_is_valid( $slug, $dir ) {
		$this->manifest( $dir );
		$this->assertFalse( Diagnostics::has_errors(), "$slug produced diagnostics: " . $this->diagnostics() );
	}

	/**
	 * The manifest name, the folder name and block.json agree.
	 *
	 * Drift here produces a component that registers under a name nobody expects,
	 * which then fails to resolve when another component lists it in `uses`.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_identity_is_consistent( $slug, $dir ) {
		$manifest = $this->manifest( $dir );

		$this->assertSame(
			$slug,
			substr( $manifest['name'], strpos( $manifest['name'], '/' ) + 1 ),
			"Folder name and manifest name disagree for $slug."
		);

		$this->assertFileExists( "$dir/block.json", "$slug has no block.json." );
		$block = json_decode( file_get_contents( "$dir/block.json" ), true );

		$this->assertIsArray( $block, "$slug has malformed block.json." );
		$this->assertSame( $manifest['name'], $block['name'], "$slug: block.json name disagrees with the manifest." );
		$this->assertSame( $manifest['title'], $block['title'], "$slug: block.json title disagrees with the manifest." );
	}

	/**
	 * Every component ships the files its declared rendering strategy needs.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_render_strategy_has_its_files( $slug, $dir ) {
		$manifest = $this->manifest( $dir );

		$this->assertFileExists( "$dir/edit.js", "$slug has no editor UI." );

		if ( 'dynamic' === $manifest['render'] ) {
			$this->assertFileExists( "$dir/render.php", "$slug is dynamic but ships no renderer." );
			$this->assertFileDoesNotExist(
				"$dir/save.js",
				"$slug is dynamic but also ships save.js — one of the two is dead code and will mislead."
			);
		} else {
			$this->assertFileExists( "$dir/save.js", "$slug is static but ships no save.js." );
			$this->assertFileDoesNotExist( "$dir/render.php", "$slug is static but also ships render.php." );
		}
	}

	/* --------------------------------------------------------- design lock --- */

	/**
	 * No component re-opens per-instance design through native block supports.
	 *
	 * Checked in BOTH files. The manifest check is enforced by the validator; the
	 * block.json check matters because that is the file WordPress actually reads.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_design_supports_are_locked( $slug, $dir ) {
		$manifest = $this->manifest( $dir );
		$block    = json_decode( file_get_contents( "$dir/block.json" ), true );

		foreach ( array( 'color', 'typography', 'spacing' ) as $locked ) {
			$this->assertEmpty(
				isset( $manifest['supports'][ $locked ] ) ? $manifest['supports'][ $locked ] : null,
				"$slug: component.json enables supports.$locked."
			);
			$this->assertArrayHasKey(
				$locked,
				$block['supports'],
				"$slug: block.json must state supports.$locked explicitly, so the lock is visible where WordPress reads it."
			);
			$this->assertFalse( $block['supports'][ $locked ], "$slug: block.json enables supports.$locked." );
		}
	}

	/**
	 * Block attributes and the compiled manifest agree.
	 *
	 * The manifest is the source of truth; block.json is the file WordPress reads.
	 * If they drift, the editor and the renderer disagree about what an instance is.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_block_attributes_match_the_manifest( $slug, $dir ) {
		$manifest = $this->manifest( $dir );
		$compiled = ( new Component_API() )->compile_attributes( $manifest );
		$block    = json_decode( file_get_contents( "$dir/block.json" ), true );
		$declared = isset( $block['attributes'] ) ? $block['attributes'] : array();

		foreach ( $compiled as $key => $spec ) {
			$this->assertArrayHasKey( $key, $declared, "$slug: block.json is missing the \"$key\" attribute." );
			$this->assertSame(
				$spec['default'],
				$declared[ $key ]['default'],
				"$slug: default for \"$key\" differs between component.json and block.json."
			);
		}

		foreach ( array_keys( $declared ) as $key ) {
			$this->assertArrayHasKey(
				$key,
				$compiled,
				"$slug: block.json declares \"$key\", which the manifest does not produce."
			);
		}
	}

	/* ---------------------------------------------------------------- CSS --- */

	/**
	 * Component CSS consumes SEMANTIC tokens only — never a primitive, never an
	 * undefined name, never a deprecated one.
	 *
	 * Reading a primitive directly couples a component to a raw value and means a
	 * re-theme can no longer be done at the semantic layer.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_css_uses_semantic_tokens_only( $slug, $dir ) {
		$data       = ( new \WPDS\Token_Engine() )->tokens();
		$semantic   = array_keys( $data['semantic'] );
		$deprecated = array_keys( (array) $data['deprecated'] );

		$primitive = array();
		foreach ( $data['primitives'] as $group => $entries ) {
			foreach ( array_keys( (array) $entries ) as $key ) {
				$primitive[] = "$group-$key";
			}
		}

		foreach ( $this->tokens_used( "$dir/component.css" ) as $token ) {
			$bare = substr( $token, strlen( '--wpds-' ) );

			$this->assertNotContains(
				$bare,
				$primitive,
				"$slug: component.css reads the primitive token $token. Add a semantic token that points at it."
			);
			$this->assertNotContains(
				$bare,
				$deprecated,
				"$slug: component.css uses the deprecated token $token."
			);
			$this->assertContains(
				$bare,
				$semantic,
				"$slug: component.css references $token, which tokens.json does not define."
			);
		}
	}

	/**
	 * The manifest's `design.tokens` matches what the stylesheet actually uses.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_declared_tokens_match_actual_usage( $slug, $dir ) {
		$manifest = $this->manifest( $dir );
		$used     = $this->tokens_used( "$dir/component.css" );
		$declared = $manifest['design']['tokens'];

		sort( $used );
		sort( $declared );

		$this->assertSame(
			$used,
			$declared,
			"$slug: design.tokens and component.css disagree about which tokens this component consumes."
		);
	}

	/**
	 * No component hard-codes a design value its tokens should own.
	 *
	 * Structural values (a 1px hairline, a line-height, a percentage) are fine —
	 * they are not design decisions a token layer wants to control. Colours,
	 * shadows and font families are not.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_css_hard_codes_no_design_values( $slug, $dir ) {
		$file = "$dir/component.css";
		if ( ! file_exists( $file ) ) {
			return;
		}
		$css = file_get_contents( $file );

		// Strip comments so prose about colours does not trip the checks.
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );

		$this->assertStringNotContainsString(
			'!important',
			$css,
			"$slug: !important would stop a theme from being able to win on cascade."
		);
		$this->assertDoesNotMatchRegularExpression(
			'/#[0-9a-f]{3,8}\b/i',
			$css,
			"$slug: a colour literal belongs in tokens.json, not in component CSS."
		);
		$this->assertDoesNotMatchRegularExpression(
			'/\brgba?\s*\(/i',
			$css,
			"$slug: a colour literal belongs in tokens.json, not in component CSS."
		);

		/*
		 * Parse declarations rather than pattern-matching the raw text. A negative
		 * lookahead after `\s*` backtracks — `box-shadow: var(…)` matches
		 * `/box-shadow\s*:\s*(?!var\()/` by consuming zero spaces — so it reports
		 * every correct declaration as a violation. Read the value, then judge it.
		 */
		$tokenised = array( 'font-family', 'box-shadow' );
		$literals  = array( 'none', 'inherit', 'initial', 'unset', 'revert' );

		preg_match_all( '/([a-z-]+)\s*:\s*([^;{}]+)/i', $css, $declarations, PREG_SET_ORDER );

		foreach ( $declarations as $declaration ) {
			$property = strtolower( trim( $declaration[1] ) );
			$value    = trim( $declaration[2] );

			if ( ! in_array( $property, $tokenised, true ) ) {
				continue;
			}
			if ( in_array( strtolower( $value ), $literals, true ) || 0 === strpos( $value, 'var(' ) ) {
				continue;
			}
			$this->fail( "$slug: `$property: $value` hard-codes a design value. It belongs in a token." );
		}
	}

	/* ------------------------------------------------------------ variants --- */

	/**
	 * Variants and the manifest agree, and variants only repoint tokens.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_variants_conform( $slug, $dir ) {
		$manifest = $this->manifest( $dir );
		$variants = new Variant_System();

		$this->assertSame(
			array(),
			$variants->validate( $dir, $manifest ),
			"$slug: " . implode( ' ', $variants->validate( $dir, $manifest ) )
		);

		$base = '.wpds-' . $slug;
		$css  = $variants->compile( $dir, $base );

		preg_match_all( '/\{([^}]*)\}/', $css, $blocks );
		foreach ( $blocks[1] as $block ) {
			foreach ( array_filter( explode( ';', $block ) ) as $declaration ) {
				$this->assertStringStartsWith(
					'--wpds-',
					trim( $declaration ),
					"$slug: a variant emitted a plain CSS declaration. Variants may only repoint tokens."
				);
			}
		}
	}

	/* --------------------------------------------------------- composition --- */

	/**
	 * Every `uses` entry resolves to a component that actually exists.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_composition_resolves( $slug, $dir ) {
		$manifest = $this->manifest( $dir );
		if ( empty( $manifest['uses'] ) ) {
			$this->assertTrue( true, 'No composition declared.' );
			return;
		}

		$known = array();
		foreach ( glob( dirname( $dir ) . '/*', GLOB_ONLYDIR ) as $candidate ) {
			$other = json_decode( file_get_contents( "$candidate/component.json" ), true );
			if ( isset( $other['name'] ) ) {
				$known[] = $other['name'];
			}
		}

		foreach ( $manifest['uses'] as $use ) {
			$this->assertContains( $use, $known, "$slug: uses \"$use\", which no component provides." );
		}
	}

	/**
	 * A component that renders another component's markup declares it in `uses`.
	 *
	 * This is the check that would have caught the 0.2.1 under-loading defect at
	 * authoring time: Service Card emitted `.wpds-button` without declaring it, so
	 * Button's CSS never arrived on a Service-Card-only page.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_rendered_component_classes_are_declared_as_uses( $slug, $dir ) {
		$manifest = $this->manifest( $dir );

		$sources = '';
		foreach ( array( 'render.php', 'save.js', 'edit.js' ) as $file ) {
			if ( file_exists( "$dir/$file" ) ) {
				$sources .= file_get_contents( "$dir/$file" );
			}
		}

		// Class names of OTHER components appearing in this component's own markup.
		$others = array();
		foreach ( glob( dirname( $dir ) . '/*', GLOB_ONLYDIR ) as $candidate ) {
			$other_slug = basename( $candidate );
			if ( $other_slug === $slug ) {
				continue;
			}
			$other = json_decode( file_get_contents( "$candidate/component.json" ), true );
			if ( isset( $other['name'] ) ) {
				$others[ 'wpds-' . $other_slug ] = $other['name'];
			}
		}

		foreach ( $others as $class => $name ) {
			// Match the class as a whole word so `wpds-icon` does not match
			// `wpds-icon-size` or a BEM element like `wpds-card__icon`.
			if ( ! preg_match( '/[\'"\s]' . preg_quote( $class, '/' ) . '(?![a-z0-9_-])/', $sources ) ) {
				continue;
			}
			$this->assertContains(
				$name,
				$manifest['uses'],
				"$slug renders .$class but does not declare \"$name\" in uses, so that component's CSS will not load."
			);
		}
	}

	/* ---------------------------------------------------------- rendering --- */

	/**
	 * Dynamic renderers escape everything they print.
	 *
	 * A static check rather than a runtime one, because an unescaped attribute is
	 * only exploitable on the one code path nobody exercised. Every `echo` must
	 * either use an escaping function, or be one of the two framework-owned values
	 * that are documented as pre-escaped.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_dynamic_renderers_escape_their_output( $slug, $dir ) {
		$file = "$dir/render.php";
		if ( ! file_exists( $file ) ) {
			$this->assertTrue( true, 'Static component.' );
			return;
		}

		$allowed = array(
			'esc_html',
			'esc_attr',
			'esc_url',
			'esc_textarea',
			'wp_kses_post',
			'get_block_wrapper_attributes',
			// Framework-owned, documented as trusted where they are printed.
			'$wpds_wrapper',
			'$wpds_svg',
		);

		preg_match_all( '/echo\s+([^;]+);/', file_get_contents( $file ), $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$statement = trim( $match[1] );
			$safe      = false;
			foreach ( $allowed as $token ) {
				if ( 0 === strpos( $statement, $token ) ) {
					$safe = true;
					break;
				}
			}
			$this->assertTrue(
				$safe,
				"$slug/render.php prints an unescaped value: echo $statement;"
			);
		}
	}

	/**
	 * A dynamic component's rendered markup carries no design values.
	 *
	 * Renders every dynamic component with its declared defaults. This is the
	 * property that lets a token change restyle content published a year ago.
	 *
	 * @dataProvider components
	 *
	 * @param string $slug Component folder.
	 * @param string $dir  Component directory.
	 * @return void
	 */
	public function test_dynamic_render_emits_no_design_values( $slug, $dir ) {
		$manifest = $this->manifest( $dir );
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
		foreach ( ( new Component_API() )->compile_attributes( $manifest ) as $key => $spec ) {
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
	 * Every component appears in the same inserter category.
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
}
