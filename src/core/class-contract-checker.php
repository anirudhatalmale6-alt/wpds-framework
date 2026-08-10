<?php
/**
 * Contract Checker — the WPDS component contract, as a reusable check.
 *
 * The conformance rules used to live inside WPDS's own PHPUnit suite, which meant
 * they only applied to components in `src/components`. That is fine while the
 * framework is the only thing shipping components, and useless the moment somebody
 * else ships one: a third-party developer would have had to copy the suite, or edit
 * it, to get their component checked. Either is exactly the kind of chore the
 * framework is supposed to remove.
 *
 * So the rules live here instead, as plain data-in/problems-out. Three callers use
 * the same code:
 *
 *   - WPDS's own conformance suite  (tests/phpunit/ContractConformanceTest.php)
 *   - the CLI runner                (bin/conformance.php --dir=…)
 *   - anybody else's CI             (the same runner, pointed at their directory)
 *
 * Nothing here touches WordPress state, so it runs anywhere PHP does.
 *
 * @package WPDS
 * @since   0.5.0
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a component directory against the WPDS component contract.
 *
 * PUBLIC API: `check()`, `check_directory()`, `rules()`.
 */
class Contract_Checker {

	/**
	 * Manifest loader and compiler.
	 *
	 * @var Component_API
	 */
	protected $api;

	/**
	 * Variant compiler.
	 *
	 * @var Variant_System
	 */
	protected $variants;

	/**
	 * Token source.
	 *
	 * @var Token_Engine
	 */
	protected $tokens;

	/**
	 * Component names that exist, for resolving `uses` and detecting undeclared
	 * composition. Populated by {@see check_directory()}.
	 *
	 * @var array<string,string> name => base CSS class
	 */
	protected $known = array();

	/**
	 * Constructor.
	 *
	 * @param Component_API|null  $api      Component API.
	 * @param Variant_System|null $variants Variant system.
	 * @param Token_Engine|null   $tokens   Token engine.
	 */
	public function __construct( Component_API $api = null, Variant_System $variants = null, Token_Engine $tokens = null ) {
		$this->api      = $api ? $api : new Component_API();
		$this->variants = $variants ? $variants : new Variant_System();
		$this->tokens   = $tokens ? $tokens : new Token_Engine();
	}

	/**
	 * The rules this checker enforces, as id => one-line description.
	 *
	 * Useful for reporting, and for a caller that wants to explain what passed.
	 *
	 * @return array<string,string>
	 */
	public static function rules() {
		return array(
			'manifest'    => 'component.json is valid.',
			'identity'    => 'Folder name, manifest name and block.json agree.',
			'files'       => 'The declared rendering strategy has exactly the files it needs.',
			'design-lock' => 'Per-instance design controls are locked in block.json.',
			'attributes'  => 'block.json attributes match what the manifest compiles to.',
			'tokens'      => 'Component CSS references defined SEMANTIC tokens only.',
			'declared'    => 'design.tokens matches what the stylesheet actually uses.',
			'literals'    => 'No hard-coded design values in component CSS.',
			'variants'    => 'Variants agree with the manifest and only repoint tokens.',
			'composition' => 'Rendered component classes are declared in "uses".',
			'escaping'    => 'Dynamic renderers escape everything they print.',
		);
	}

	/**
	 * Register the component names that exist, so composition can be resolved.
	 *
	 * @param array<string,string> $known name => base CSS class.
	 * @return $this
	 */
	public function know( array $known ) {
		$this->known = $known;
		return $this;
	}

	/**
	 * Check every component directory under a parent path.
	 *
	 * Discovers the components first so that composition between them resolves, then
	 * checks each one.
	 *
	 * @param string   $parent_dir Directory containing component folders.
	 * @param string[] $also       Extra component names that exist elsewhere (e.g. the
	 *                             WPDS library, when checking a third-party plugin).
	 * @return array<string,array<string,string[]>> component dir => rule => problems.
	 */
	public function check_directory( $parent_dir, array $also = array() ) {
		$dirs = glob( trailingslashit( $parent_dir ) . '*', GLOB_ONLYDIR );
		$dirs = array_values(
			array_filter(
				(array) $dirs,
				function ( $dir ) {
					return file_exists( "$dir/component.json" );
				}
			)
		);

		$known = array();
		foreach ( $also as $name ) {
			$known[ $name ] = Registry::base_class( $name );
		}
		foreach ( $dirs as $dir ) {
			$decoded = json_decode( file_get_contents( "$dir/component.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( isset( $decoded['name'] ) ) {
				$known[ $decoded['name'] ] = Registry::base_class( $decoded['name'] );
			}
		}
		$this->know( $known );

		$results = array();
		foreach ( $dirs as $dir ) {
			$results[ $dir ] = $this->check( $dir );
		}
		return $results;
	}

	/**
	 * Check one component directory.
	 *
	 * @param string $dir Component directory.
	 * @return array<string,string[]> rule id => problems (empty arrays mean pass).
	 */
	public function check( $dir ) {
		$dir     = untrailingslashit( $dir );
		$results = array_fill_keys( array_keys( self::rules() ), array() );

		Diagnostics::reset();
		$manifest = $this->api->load_manifest( $dir );

		if ( ! $manifest ) {
			foreach ( Diagnostics::errors() as $item ) {
				$results['manifest'][] = $item['message'];
			}
			// Everything else depends on a readable manifest.
			return $results;
		}

		$this->check_identity( $dir, $manifest, $results );
		$this->check_files( $dir, $manifest, $results );
		$this->check_block_json( $dir, $manifest, $results );
		$this->check_css( $dir, $manifest, $results );
		$this->check_variants( $dir, $manifest, $results );
		$this->check_composition( $dir, $manifest, $results );
		$this->check_escaping( $dir, $manifest, $results );

		return $results;
	}

	/**
	 * Folder name, manifest name and block.json must agree.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_identity( $dir, array $manifest, array &$results ) {
		$slug          = basename( $dir );
		$manifest_slug = substr( $manifest['name'], strpos( $manifest['name'], '/' ) + 1 );
		if ( $manifest_slug !== $slug ) {
			$results['identity'][] = sprintf(
				'Folder is "%s" but the manifest is "%s".',
				$slug,
				$manifest['name']
			);
		}

		if ( ! file_exists( "$dir/block.json" ) ) {
			$results['identity'][] = 'No block.json.';
			return;
		}

		$block = json_decode( file_get_contents( "$dir/block.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_array( $block ) ) {
			$results['identity'][] = 'block.json is not valid JSON.';
			return;
		}
		if ( ! isset( $block['name'] ) || $block['name'] !== $manifest['name'] ) {
			$results['identity'][] = 'block.json name disagrees with the manifest.';
		}
		if ( ! isset( $block['title'] ) || $block['title'] !== $manifest['title'] ) {
			$results['identity'][] = 'block.json title disagrees with the manifest.';
		}
	}

	/**
	 * The rendering strategy must have exactly its own files.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_files( $dir, array $manifest, array &$results ) {
		if ( ! file_exists( "$dir/edit.js" ) ) {
			$results['files'][] = 'No edit.js, so the component has no editor UI.';
		}

		if ( 'dynamic' === $manifest['render'] ) {
			if ( ! file_exists( "$dir/render.php" ) ) {
				$results['files'][] = 'Declared dynamic but ships no render.php.';
			}
			if ( file_exists( "$dir/save.js" ) ) {
				$results['files'][] = 'Declared dynamic but also ships save.js; one of the two is dead code.';
			}
			return;
		}

		if ( ! file_exists( "$dir/save.js" ) ) {
			$results['files'][] = 'Declared static but ships no save.js.';
		}
		if ( file_exists( "$dir/render.php" ) ) {
			$results['files'][] = 'Declared static but also ships render.php; one of the two is dead code.';
		}
	}

	/**
	 * The design lock, and attribute agreement with the manifest.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_block_json( $dir, array $manifest, array &$results ) {
		if ( ! file_exists( "$dir/block.json" ) ) {
			return;
		}
		$block = json_decode( file_get_contents( "$dir/block.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_array( $block ) ) {
			return;
		}

		foreach ( array( 'color', 'typography', 'spacing' ) as $locked ) {
			if ( ! isset( $block['supports'][ $locked ] ) ) {
				$results['design-lock'][] = sprintf(
					'block.json does not state supports.%s. State it explicitly, so the lock is visible where WordPress reads it.',
					$locked
				);
				continue;
			}
			if ( false !== $block['supports'][ $locked ] ) {
				$results['design-lock'][] = sprintf( 'block.json enables supports.%s.', $locked );
			}
		}

		if ( empty( $block['style'] ) ) {
			$results['design-lock'][] = 'block.json has no "style", so this component gets no on-demand CSS and no composition wiring.';
		}

		$compiled = $this->api->compile_attributes( $manifest );
		$declared = isset( $block['attributes'] ) ? $block['attributes'] : array();

		foreach ( $compiled as $key => $spec ) {
			if ( ! array_key_exists( $key, $declared ) ) {
				$results['attributes'][] = sprintf( 'block.json is missing the "%s" attribute.', $key );
				continue;
			}
			$declared_default = isset( $declared[ $key ]['default'] ) ? $declared[ $key ]['default'] : null;
			if ( $declared_default !== $spec['default'] ) {
				$results['attributes'][] = sprintf(
					'Default for "%s" differs between component.json and block.json.',
					$key
				);
			}
		}
		foreach ( array_keys( $declared ) as $key ) {
			if ( ! array_key_exists( $key, $compiled ) ) {
				$results['attributes'][] = sprintf(
					'block.json declares "%s", which the manifest does not produce.',
					$key
				);
			}
		}
	}

	/**
	 * Component CSS: semantic tokens only, declared accurately, no design literals.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_css( $dir, array $manifest, array &$results ) {
		$file = "$dir/component.css";
		if ( ! file_exists( $file ) ) {
			return;
		}
		$css = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$data       = $this->tokens->tokens();
		$semantic   = array_keys( $data['semantic'] );
		$deprecated = array_keys( (array) $data['deprecated'] );

		$primitive = array();
		foreach ( $data['primitives'] as $group => $entries ) {
			foreach ( array_keys( (array) $entries ) as $key ) {
				$primitive[] = "$group-$key";
			}
		}

		preg_match_all( '/--wpds-[a-z0-9-]+/', $css, $matches );
		$used = array_values( array_unique( $matches[0] ) );

		foreach ( $used as $token ) {
			$bare = substr( $token, strlen( '--wpds-' ) );

			if ( in_array( $bare, $primitive, true ) ) {
				$results['tokens'][] = sprintf(
					'component.css reads the PRIMITIVE token %s. Components consume semantic tokens; add one that points at this primitive.',
					$token
				);
			} elseif ( in_array( $bare, $deprecated, true ) ) {
				$results['tokens'][] = sprintf(
					'component.css uses the DEPRECATED token %s. Move to --wpds-%s.',
					$token,
					$data['deprecated'][ $bare ]['replacement']
				);
			} elseif ( ! in_array( $bare, $semantic, true ) ) {
				$results['tokens'][] = sprintf(
					'component.css references %s, which is not defined. Add it through the wpds/tokens filter, or fix the name.',
					$token
				);
			}
		}

		$declared = $manifest['design']['tokens'];
		sort( $used );
		sort( $declared );

		foreach ( array_diff( $used, $declared ) as $token ) {
			$results['declared'][] = sprintf( 'component.css uses %s but design.tokens omits it.', $token );
		}
		foreach ( array_diff( $declared, $used ) as $token ) {
			$results['declared'][] = sprintf( 'design.tokens declares %s but component.css never uses it.', $token );
		}

		/* Design literals. Comments are stripped so prose about colour does not trip. */
		$body = preg_replace( '#/\*.*?\*/#s', '', $css );

		if ( false !== strpos( $body, '!important' ) ) {
			$results['literals'][] = '!important would stop a theme from winning on cascade.';
		}
		if ( preg_match( '/#[0-9a-f]{3,8}\b/i', $body ) ) {
			$results['literals'][] = 'A colour literal belongs in a token, not in component CSS.';
		}
		if ( preg_match( '/\brgba?\s*\(/i', $body ) ) {
			$results['literals'][] = 'A colour literal belongs in a token, not in component CSS.';
		}

		$tokenised = array( 'font-family', 'box-shadow' );
		$keywords  = array( 'none', 'inherit', 'initial', 'unset', 'revert' );

		preg_match_all( '/([a-z-]+)\s*:\s*([^;{}]+)/i', $body, $declarations, PREG_SET_ORDER );
		foreach ( $declarations as $declaration ) {
			$property = strtolower( trim( $declaration[1] ) );
			$value    = trim( $declaration[2] );
			if ( ! in_array( $property, $tokenised, true ) ) {
				continue;
			}
			if ( in_array( strtolower( $value ), $keywords, true ) || 0 === strpos( $value, 'var(' ) ) {
				continue;
			}
			$results['literals'][] = sprintf( '`%s: %s` hard-codes a design value. It belongs in a token.', $property, $value );
		}
	}

	/**
	 * Variants agree with the manifest, and only repoint tokens.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_variants( $dir, array $manifest, array &$results ) {
		foreach ( $this->variants->validate( $dir, $manifest ) as $problem ) {
			$results['variants'][] = $problem;
		}

		$css = $this->variants->compile( $dir, '.' . Registry::base_class( $manifest['name'] ) );
		preg_match_all( '/\{([^}]*)\}/', $css, $blocks );
		foreach ( $blocks[1] as $block ) {
			foreach ( array_filter( explode( ';', $block ) ) as $declaration ) {
				if ( 0 !== strpos( trim( $declaration ), '--wpds-' ) ) {
					$results['variants'][] = 'A variant emitted a plain CSS declaration. Variants may only repoint tokens.';
				}
			}
		}
	}

	/**
	 * A component that renders another component's markup must declare it in `uses`.
	 *
	 * This is the check that would have caught the 0.2.1 under-loading defect at
	 * authoring time rather than on a rendered page.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_composition( $dir, array $manifest, array &$results ) {
		foreach ( $manifest['uses'] as $use ) {
			if ( $this->known && ! isset( $this->known[ $use ] ) ) {
				$results['composition'][] = sprintf( 'Declares uses "%s", which no known component provides.', $use );
			}
		}

		$sources = '';
		foreach ( array( 'render.php', 'save.js', 'edit.js' ) as $file ) {
			if ( file_exists( "$dir/$file" ) ) {
				$sources .= file_get_contents( "$dir/$file" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}

		foreach ( $this->known as $name => $class ) {
			if ( $name === $manifest['name'] ) {
				continue;
			}
			// Whole-word match so `acme-icon` does not match `acme-icon-size` or a BEM
			// element such as `acme-card__icon`.
			if ( ! preg_match( '/[\'"\s]' . preg_quote( $class, '/' ) . '(?![a-z0-9_-])/', $sources ) ) {
				continue;
			}
			if ( ! in_array( $name, $manifest['uses'], true ) ) {
				$results['composition'][] = sprintf(
					'Renders .%s but does not declare "%s" in uses, so that component\'s CSS will not load.',
					$class,
					$name
				);
			}
		}
	}

	/**
	 * Dynamic renderers escape everything they print.
	 *
	 * A static check rather than a runtime one, because an unescaped attribute is
	 * only exploitable on the one code path nobody exercised.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Manifest.
	 * @param array  $results  Results (by reference).
	 * @return void
	 */
	protected function check_escaping( $dir, array $manifest, array &$results ) {
		$file = "$dir/render.php";
		if ( ! file_exists( $file ) ) {
			return;
		}

		$allowed = array(
			'esc_html',
			'esc_attr',
			'esc_url',
			'esc_textarea',
			'wp_kses_post',
			'get_block_wrapper_attributes',
			// Framework-owned values, documented as pre-escaped where they are printed.
			'$wpds_wrapper',
			'$wpds_svg',
		);

		preg_match_all( '/echo\s+([^;]+);/', file_get_contents( $file ), $matches, PREG_SET_ORDER ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		foreach ( $matches as $match ) {
			$statement = trim( $match[1] );
			$safe      = false;
			foreach ( $allowed as $token ) {
				if ( 0 === strpos( $statement, $token ) ) {
					$safe = true;
					break;
				}
			}
			if ( ! $safe ) {
				$results['escaping'][] = sprintf( 'render.php prints an unescaped value: echo %s;', $statement );
			}
		}
	}
}
