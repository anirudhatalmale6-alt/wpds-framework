<?php
/**
 * Token Engine — emits the design-token layer and merges it with WordPress's native
 * design system (theme.json / Global Styles) WITHOUT competing with it.
 *
 * THE TOKEN CASCADE
 *
 *     Primitive tokens      --wpds-radius-4: 16px
 *            ↓              (raw values; no component reads these directly)
 *     Semantic tokens       --wpds-radius-card: var(--wpds-radius-4)
 *            ↓              (what components consume)
 *     Component tokens      the subset a component declares in design.tokens
 *            ↓
 *     Variant tokens        .wpds-card--elevated { --wpds-radius-card: ... }
 *            ↓
 *     Instance overrides    style="--wpds-radius-card: ..."  (opt-in, whitelisted)
 *
 * Each level is expressed with `var()` rather than a copied value, so a change at
 * any level flows downward automatically. That is the mechanism behind the promise
 * that a developer can redesign the system at the token level without touching a
 * single component instance.
 *
 * Precedence is ordinary CSS custom-property cascade — no `!important` anywhere, so
 * a theme can always win.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Loads, validates and emits design tokens.
 *
 * PUBLIC API: `tokens()`, `token_version()`, `validate_tokens()`, `deprecations()`.
 */
class Token_Engine {

	/** Token name segments: lowercase, digits, hyphens. */
	const SEGMENT_PATTERN = '/^[a-z][a-z0-9-]*$/';

	/**
	 * Cached, filtered token source.
	 *
	 * @var array|null
	 */
	protected $cache = null;

	/**
	 * Hook into WordPress.
	 *
	 * @internal
	 *
	 * @return void
	 */
	public function init() {
		// Level 1: the generated custom-property layer, front end and editor.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tokens' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_tokens' ) );

		// Ship our theme.json fragment through the NON-destructive default-data filter,
		// so the active theme merges AFTER us and always wins.
		add_filter( 'wp_theme_json_data_default', array( $this, 'merge_theme_json' ) );

		// Level 2: sites and plugins override tokens with inline CSS.
		add_action( 'wp_enqueue_scripts', array( $this, 'emit_overrides' ), 20 );
	}

	/**
	 * The token source: `tokens/tokens.json` after the `wpds/tokens` filter.
	 *
	 * @return array{version:string,primitives:array,semantic:array,deprecated:array}
	 */
	public function tokens() {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$data = array();
		$file = defined( 'WPDS_DIR' ) ? WPDS_DIR . 'tokens/tokens.json' : '';
		if ( $file && file_exists( $file ) ) {
			$decoded = json_decode( file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( is_array( $decoded ) ) {
				$data = $decoded;
			} else {
				Diagnostics::error( 'tokens/tokens.json', 'Not valid JSON: ' . json_last_error_msg() . '.' );
			}
		}

		$data += array(
			'version'    => defined( 'WPDS_VERSION' ) ? WPDS_VERSION : '0.0.0',
			'primitives' => array(),
			'semantic'   => array(),
			'deprecated' => array(),
		);

		/**
		 * Filter the token source before it is used (Extension API).
		 *
		 * Adding a semantic token here makes it available to every component; the
		 * generated stylesheet is rebuilt by `bin/tokens-build.php`, so a filter that
		 * adds tokens at runtime should pair with `wpds/token_overrides` to emit them.
		 *
		 * @since 0.2.0
		 *
		 * @param array $data Decoded tokens.json.
		 */
		$this->cache = apply_filters( 'wpds/tokens', $data );

		return $this->cache;
	}

	/**
	 * The token file as written on disk, before any filter.
	 *
	 * Used to work out what a third party ADDED, which is the part the generated
	 * stylesheet cannot possibly contain.
	 *
	 * @internal
	 *
	 * @return array
	 */
	protected function source() {
		$file = defined( 'WPDS_DIR' ) ? WPDS_DIR . 'tokens/tokens.json' : '';
		if ( ! $file || ! file_exists( $file ) ) {
			return array( 'semantic' => array() );
		}
		$decoded = json_decode( file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $decoded ) ? $decoded + array( 'semantic' => array() ) : array( 'semantic' => array() );
	}

	/**
	 * Semantic tokens introduced by the `wpds/tokens` filter rather than by the file.
	 *
	 * `build/tokens.css` is generated from `tokens/tokens.json` at build time, so a
	 * token a plugin adds at runtime is in the DATA but was never in the stylesheet.
	 * Before 0.5.0 that meant `wpds/tokens` — the documented way to add a token —
	 * changed nothing on the page, and a third-party component reading its own token
	 * silently got no value at all. Found while building a component from outside the
	 * framework.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,string> Token name (without the `--wpds-` prefix) => value.
	 */
	public function added_tokens() {
		$filtered = $this->tokens();
		$on_disk  = $this->source();

		$added = array();
		foreach ( $filtered['semantic'] as $name => $value ) {
			if ( ! array_key_exists( $name, $on_disk['semantic'] ) ) {
				$added[ $name ] = $value;
			}
		}
		return $added;
	}

	/**
	 * Resolve `{group.key}` references to live `var()` references.
	 *
	 * Mirrors the build script exactly: a copied literal would freeze the chain, so a
	 * later change to the primitive would stop reaching the token.
	 *
	 * @internal
	 *
	 * @param string $value      Token value.
	 * @param array  $primitives Primitive groups.
	 * @return string
	 */
	protected function resolve_references( $value, array $primitives ) {
		return preg_replace_callback(
			'/\{([a-z0-9-]+)\.([a-z0-9-]+)\}/i',
			function ( $matches ) use ( $primitives ) {
				if ( ! isset( $primitives[ $matches[1] ][ $matches[2] ] ) ) {
					return $matches[0];
				}
				return sprintf( 'var(--wpds-%s-%s)', $matches[1], $matches[2] );
			},
			$value
		);
	}

	/**
	 * Validate a token source.
	 *
	 * @param array $data Token source (defaults to {@see tokens()}).
	 * @return string[] Zero or more problems.
	 */
	public function validate_tokens( array $data = null ) {
		$data   = null === $data ? $this->tokens() : $data;
		$errors = array();

		if ( ! preg_match( '/^\d+\.\d+\.\d+/', (string) $data['version'] ) ) {
			$errors[] = sprintf( 'Token "version" (%s) must be SemVer, e.g. "0.3.0".', $data['version'] );
		}

		foreach ( $data['primitives'] as $group => $entries ) {
			if ( ! preg_match( self::SEGMENT_PATTERN, (string) $group ) ) {
				$errors[] = sprintf( 'Invalid primitive group "%s".', $group );
				continue;
			}
			if ( ! is_array( $entries ) ) {
				$errors[] = sprintf( 'Primitive group "%s" must be an object.', $group );
				continue;
			}
			foreach ( $entries as $key => $value ) {
				// Numeric scale keys ("1", "4") are the convention for ordered ramps.
				if ( ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', (string) $key ) ) {
					$errors[] = sprintf( 'Invalid primitive key "%s.%s".', $group, $key );
				}
				if ( ! is_scalar( $value ) ) {
					$errors[] = sprintf( 'Primitive "%s.%s" must be a scalar CSS value.', $group, $key );
				}
			}
		}

		foreach ( $data['semantic'] as $name => $value ) {
			if ( ! preg_match( self::SEGMENT_PATTERN, (string) $name ) ) {
				$errors[] = sprintf( 'Invalid semantic token name "%s". Expected e.g. "radius-card".', $name );
			}
			if ( ! is_scalar( $value ) ) {
				$errors[] = sprintf( 'Semantic token "%s" must be a scalar value.', $name );
				continue;
			}
			// Every {group.key} reference must resolve, or the emitted CSS is dead.
			if ( preg_match_all( '/\{([a-z0-9-]+)\.([a-z0-9-]+)\}/i', (string) $value, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					if ( ! isset( $data['primitives'][ $match[1] ][ $match[2] ] ) ) {
						$errors[] = sprintf(
							'Semantic token "%s" references unknown primitive "%s".',
							$name,
							$match[0]
						);
					}
				}
			}
		}

		/*
		 * A primitive and a semantic token must not flatten to the same custom
		 * property. `primitives.width.content` and `semantic.width-content` both emit
		 * `--wpds-width-content`, and the second declaration silently wins — so a
		 * component reading what it believes is a semantic token gets a raw primitive,
		 * and the layering is broken with nothing to show for it.
		 */
		foreach ( $data['primitives'] as $group => $entries ) {
			if ( ! is_array( $entries ) ) {
				continue;
			}
			foreach ( array_keys( $entries ) as $key ) {
				$flat = "$group-$key";
				if ( isset( $data['semantic'][ $flat ] ) ) {
					$errors[] = sprintf(
						'Primitive "%s.%s" and semantic token "%s" both emit --wpds-%s. Rename one.',
						$group,
						$key,
						$flat,
						$flat
					);
				}
			}
		}

		foreach ( $data['deprecated'] as $old => $spec ) {
			if ( ! preg_match( self::SEGMENT_PATTERN, (string) $old ) ) {
				$errors[] = sprintf( 'Invalid deprecated token name "%s".', $old );
				continue;
			}
			if ( ! is_array( $spec ) || empty( $spec['replacement'] ) ) {
				$errors[] = sprintf( 'Deprecated token "%s" must declare a "replacement".', $old );
				continue;
			}
			if ( ! isset( $data['semantic'][ $spec['replacement'] ] ) && ! $this->is_primitive( $data, $spec['replacement'] ) ) {
				$errors[] = sprintf(
					'Deprecated token "%s" points at "%s", which does not exist.',
					$old,
					$spec['replacement']
				);
			}
		}

		return $errors;
	}

	/**
	 * Deprecated token aliases, old name => spec.
	 *
	 * A renamed token keeps working: the build emits `--wpds-old: var(--wpds-new)`,
	 * so third-party CSS written against the old name is not broken by the rename.
	 * The alias is removed only in the major release named by `removeIn`.
	 *
	 * @return array<string,array{replacement:string,since:string,removeIn:string}>
	 */
	public function deprecations() {
		$data = $this->tokens();
		return is_array( $data['deprecated'] ) ? $data['deprecated'] : array();
	}

	/**
	 * Whether a flat name matches a primitive (`color-blue-600` → color.blue-600).
	 *
	 * @internal
	 *
	 * @param array  $data Token source.
	 * @param string $name Flat token name.
	 * @return bool
	 */
	protected function is_primitive( array $data, $name ) {
		foreach ( $data['primitives'] as $group => $entries ) {
			if ( ! is_array( $entries ) ) {
				continue;
			}
			foreach ( array_keys( $entries ) as $key ) {
				if ( "$group-$key" === $name ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Enqueue build/tokens.css (generated from tokens/tokens.json).
	 *
	 * @internal
	 *
	 * @return void
	 */
	public function enqueue_tokens() {
		$rel = 'build/tokens.css';
		if ( ! file_exists( WPDS_DIR . $rel ) ) {
			return;
		}
		wp_register_style( 'wpds-tokens', WPDS_URL . $rel, array(), $this->token_version() );
		wp_enqueue_style( 'wpds-tokens' );
	}

	/**
	 * Merge WPDS palette presets into theme.json defaults (non-destructive).
	 *
	 * @internal
	 *
	 * @param \WP_Theme_JSON_Data $theme_json Incoming default theme.json data.
	 * @return \WP_Theme_JSON_Data
	 */
	public function merge_theme_json( $theme_json ) {
		$fragment_file = WPDS_DIR . 'tokens/theme-fragment.json';
		if ( ! file_exists( $fragment_file ) || ! is_object( $theme_json ) || ! method_exists( $theme_json, 'update_with' ) ) {
			return $theme_json;
		}
		$fragment = json_decode( file_get_contents( $fragment_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( is_array( $fragment ) ) {
			$theme_json->update_with( $fragment );
		}
		return $theme_json;
	}

	/**
	 * Emit Level-2 site token overrides as a single `:root` inline block.
	 *
	 * No `!important` — pure cascade precedence.
	 *
	 * @internal
	 *
	 * @return void
	 */
	public function emit_overrides() {
		/**
		 * Filter: add or override WPDS tokens at the site level (Extension API).
		 *
		 * @since 0.2.0
		 *
		 * @param array $overrides Map of token name (without the `--wpds-` prefix) => value.
		 * @param array $ctx       Reserved for context.
		 */
		$overrides = apply_filters( 'wpds/token_overrides', array(), array() );
		$overrides = is_array( $overrides ) ? $overrides : array();

		/*
		 * Tokens added through `wpds/tokens` are emitted FIRST, so an explicit
		 * override of the same name still wins.
		 */
		$data  = $this->tokens();
		$added = $this->added_tokens();
		foreach ( $added as $name => $value ) {
			if ( ! array_key_exists( $name, $overrides ) ) {
				$overrides[ $name ] = $this->resolve_references( (string) $value, $data['primitives'] );
			}
		}

		if ( empty( $overrides ) ) {
			return;
		}
		$decls = '';
		foreach ( $overrides as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9-]/', '', (string) $name );
			if ( '' === $name || ! is_scalar( $value ) ) {
				continue;
			}
			$value = Component_API::safe_css_value( (string) $value );
			if ( '' === $value ) {
				Diagnostics::warn( 'wpds/token_overrides', sprintf( 'Rejected an unsafe value for token "%s".', $name ) );
				continue;
			}
			$decls .= sprintf( '--wpds-%s:%s;', $name, $value );
		}
		if ( '' === $decls ) {
			return;
		}
		wp_add_inline_style( 'wpds-tokens', ':root{' . $decls . '}' );
	}

	/**
	 * Cache-busting version derived from the token source version + build mtime.
	 *
	 * @return string
	 */
	public function token_version() {
		$data = $this->tokens();
		$ver  = (string) $data['version'];

		$built = WPDS_DIR . 'build/tokens.css';
		if ( file_exists( $built ) ) {
			$ver .= '.' . filemtime( $built );
		}
		return $ver;
	}
}
