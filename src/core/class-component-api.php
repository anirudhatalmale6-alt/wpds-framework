<?php
/**
 * Component API — the contract every WPDS component implements.
 *
 * Reads a `component.json` manifest, validates it STRICTLY, enforces the four-category
 * separation, and compiles the block-relevant parts into standard WordPress block
 * attributes.
 *
 *     Component
 *     ├── Content    → per-instance data          → becomes block attributes
 *     ├── Structure  → per-instance, enum-bounded → becomes block attributes
 *     ├── Design     → global tokens + variants   → NOT free-form attributes
 *     └── Behavior   → declarative capabilities    → no attributes
 *
 * The reason Design does not become attributes is the whole point of the framework:
 * if an author can set a colour on an instance, a token change can no longer restyle
 * that instance. Per-instance design is therefore opt-in and explicitly whitelisted,
 * one token at a time, via `design.instanceOverrides`.
 *
 * VALIDATION POLICY (0.3.0): a malformed manifest does not register. Silently
 * accepting a broken component and rendering it wrong is worse than not registering
 * it, because the failure surfaces much later and much further from its cause.
 * Every rejection is recorded in {@see Diagnostics} with an actionable message.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Loads, validates and compiles component manifests.
 *
 * PUBLIC API: `load_manifest()`, `validate_manifest()`, `compile_attributes()`,
 * `validate_instance()`, `instance_style()`, `override_attribute_name()`.
 */
class Component_API {

	/** Manifest schema version this class understands. */
	const MANIFEST_SCHEMA = '1.0';

	/** Component names: `vendor/component`, lowercase, hyphenated. */
	const NAME_PATTERN = '/^[a-z][a-z0-9-]*\/[a-z][a-z0-9-]*$/';

	/** Attribute keys must be safe JS identifiers (they become block attributes). */
	const KEY_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]*$/';

	/** Token names must be namespaced to WPDS so nothing can squat theme variables. */
	const TOKEN_PATTERN = '/^--wpds-[a-z0-9-]+$/';

	/** Attribute types WordPress understands. */
	const VALID_TYPES = array( 'string', 'number', 'integer', 'boolean', 'array', 'object' );

	/** Rendering strategies. */
	const VALID_RENDER = array( 'static', 'dynamic' );

	/**
	 * Load, validate and normalise a component.json manifest.
	 *
	 * @param string $dir Component directory.
	 * @return array|null Normalised manifest, or null when the manifest is invalid
	 *                    (in which case the reasons are in {@see Diagnostics}).
	 */
	public function load_manifest( $dir ) {
		$dir  = untrailingslashit( $dir );
		$file = $dir . '/component.json';

		if ( ! file_exists( $file ) ) {
			Diagnostics::error( $dir, 'No component.json found in this directory.' );
			return null;
		}

		$raw      = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$manifest = json_decode( $raw, true );

		if ( ! is_array( $manifest ) ) {
			Diagnostics::error( $file, 'component.json is not valid JSON: ' . json_last_error_msg() . '.' );
			return null;
		}

		$manifest = $this->normalise( $manifest );

		$errors = $this->validate_manifest( $manifest, $dir );
		if ( $errors ) {
			$source = ! empty( $manifest['name'] ) ? $manifest['name'] : $file;
			foreach ( $errors as $error ) {
				Diagnostics::error( $source, $error );
			}
			return null;
		}

		/**
		 * Filter a loaded component manifest (Extension API).
		 *
		 * Fires AFTER validation, so a filter can add fields without having to satisfy
		 * the validator — and cannot smuggle an invalid manifest past it either, since
		 * the compiled output is re-checked per instance.
		 *
		 * @since 0.2.0
		 *
		 * @param array  $manifest The normalised manifest.
		 * @param string $name     Component name.
		 */
		return apply_filters( 'wpds/component/manifest', $manifest, $manifest['name'] );
	}

	/**
	 * Fill in every optional key so downstream code never has to check `isset()`.
	 *
	 * @internal
	 *
	 * @param array $manifest Raw decoded manifest.
	 * @return array
	 */
	protected function normalise( array $manifest ) {
		$manifest += array(
			'name'      => '',
			'title'     => '',
			'version'   => '0.0.0',
			'render'    => 'static',
			'category'  => 'wpds-cards',
			'uses'      => array(),
			'requires'  => array(),
			'content'   => array(),
			'structure' => array(),
			'design'    => array(),
			'behavior'  => array(),
			'supports'  => array(),
			'a11y'      => array(),
		);

		$manifest['design'] += array(
			'tokens'            => array(),
			'providesTokens'    => array(),
			'instanceOverrides' => array(),
		);

		foreach ( array( 'uses', 'content', 'structure', 'behavior', 'supports', 'a11y', 'requires' ) as $key ) {
			if ( ! is_array( $manifest[ $key ] ) ) {
				$manifest[ $key ] = array();
			}
		}

		return $manifest;
	}

	/**
	 * Validate a normalised manifest.
	 *
	 * @param array  $manifest Normalised manifest.
	 * @param string $dir      Component directory (checked for render.php etc.).
	 * @return string[] Zero or more human-readable problems. Empty means valid.
	 */
	public function validate_manifest( array $manifest, $dir = '' ) {
		$errors = array();

		// Callers normally pass a normalised manifest, but validate_manifest() is public
		// API and is legitimately called on a hand-built array. Fill in the design keys
		// so the checks below can read them without guarding every access.
		$manifest['design'] = isset( $manifest['design'] ) && is_array( $manifest['design'] )
			? $manifest['design'] + array(
				'tokens'            => array(),
				'providesTokens'    => array(),
				'instanceOverrides' => array(),
			)
			: array(
				'tokens'            => array(),
				'providesTokens'    => array(),
				'instanceOverrides' => array(),
			);

		// --- Identity -------------------------------------------------------
		if ( '' === $manifest['name'] ) {
			$errors[] = 'Missing required field "name".';
		} elseif ( ! preg_match( self::NAME_PATTERN, $manifest['name'] ) ) {
			$errors[] = sprintf(
				'Invalid "name" (%s). Expected lowercase "vendor/component", e.g. "acme/pricing-card".',
				$manifest['name']
			);
		}

		if ( '' === $manifest['title'] ) {
			$errors[] = 'Missing required field "title" (shown in the block inserter).';
		}

		if ( ! preg_match( '/^\d+\.\d+\.\d+/', (string) $manifest['version'] ) ) {
			$errors[] = sprintf(
				'Invalid "version" (%s). Components are versioned with SemVer, e.g. "1.0.0".',
				$manifest['version']
			);
		}

		// --- Rendering strategy ---------------------------------------------
		if ( ! in_array( $manifest['render'], self::VALID_RENDER, true ) ) {
			$errors[] = sprintf(
				'Invalid "render" (%s). Must be "static" or "dynamic".',
				$manifest['render']
			);
		} elseif ( 'dynamic' === $manifest['render'] && $dir && ! file_exists( untrailingslashit( $dir ) . '/render.php' ) ) {
			$errors[] = 'Declared "render": "dynamic" but no render.php exists in the component directory.';
		}

		// --- Framework compatibility ----------------------------------------
		if ( ! empty( $manifest['requires']['wpds'] ) ) {
			$constraint = (string) $manifest['requires']['wpds'];
			if ( ! $this->satisfies_framework( $constraint ) ) {
				$errors[] = sprintf(
					'Requires WPDS %s but this is WPDS %s.',
					$constraint,
					defined( 'WPDS_VERSION' ) ? WPDS_VERSION : 'unknown'
				);
			}
		}

		// --- Composition -----------------------------------------------------
		foreach ( $manifest['uses'] as $use ) {
			if ( ! is_string( $use ) || ! preg_match( self::NAME_PATTERN, $use ) ) {
				$errors[] = sprintf(
					'Invalid entry in "uses" (%s). Each entry must be a component name like "wpds/button".',
					is_scalar( $use ) ? (string) $use : gettype( $use )
				);
			} elseif ( $use === $manifest['name'] ) {
				$errors[] = 'A component cannot list itself in "uses".';
			}
		}

		// --- Content ---------------------------------------------------------
		foreach ( $manifest['content'] as $key => $spec ) {
			if ( ! preg_match( self::KEY_PATTERN, (string) $key ) ) {
				$errors[] = sprintf( 'Invalid content key "%s". Use a JS-safe identifier, e.g. "buttonText".', $key );
				continue;
			}
			if ( ! is_array( $spec ) ) {
				$errors[] = sprintf( 'Content field "%s" must be an object, e.g. { "type": "string" }.', $key );
				continue;
			}
			$type = isset( $spec['type'] ) ? $spec['type'] : 'string';
			if ( ! in_array( $type, self::VALID_TYPES, true ) ) {
				$errors[] = sprintf(
					'Content field "%s" has type "%s". Allowed: %s.',
					$key,
					$type,
					implode( ', ', self::VALID_TYPES )
				);
			}
		}

		// --- Structure -------------------------------------------------------
		foreach ( $manifest['structure'] as $key => $spec ) {
			if ( ! preg_match( self::KEY_PATTERN, (string) $key ) ) {
				$errors[] = sprintf( 'Invalid structure key "%s". Use a JS-safe identifier.', $key );
				continue;
			}
			if ( ! is_array( $spec ) || empty( $spec['options'] ) || ! is_array( $spec['options'] ) ) {
				$errors[] = sprintf(
					'Structure field "%s" must declare a non-empty "options" array. Structure is deliberately bounded — free-form structure is content, not structure.',
					$key
				);
				continue;
			}
			if ( isset( $spec['default'] ) && ! in_array( $spec['default'], $spec['options'], true ) ) {
				$errors[] = sprintf(
					'Structure field "%s" has default "%s", which is not one of its options (%s).',
					$key,
					is_scalar( $spec['default'] ) ? (string) $spec['default'] : gettype( $spec['default'] ),
					implode( ', ', array_map( 'strval', $spec['options'] ) )
				);
			}
		}

		// --- Design ----------------------------------------------------------
		if ( ! is_array( $manifest['design']['tokens'] ) ) {
			$errors[]                     = '"design.tokens" must be an array of token names.';
			$manifest['design']['tokens'] = array();
		}
		foreach ( $manifest['design']['tokens'] as $token ) {
			if ( ! is_string( $token ) || ! preg_match( self::TOKEN_PATTERN, $token ) ) {
				$errors[] = sprintf(
					'Invalid design token "%s". Tokens are namespaced custom properties, e.g. "--wpds-radius-card".',
					is_scalar( $token ) ? (string) $token : gettype( $token )
				);
			}
		}

		/*
		 * `providesTokens` — tokens this component repoints FOR ITS DESCENDANTS rather
		 * than consuming itself. A Hero with a contrast variant sets --wpds-color-heading
		 * so the Heading inside it inverts; the Hero's own stylesheet never reads it.
		 *
		 * Without this key such a token has nowhere honest to live: putting it in
		 * `tokens` makes the manifest claim a dependency the CSS does not have, and
		 * leaving it out entirely means a variant silently repoints something the
		 * manifest never mentions.
		 */
		if ( ! is_array( $manifest['design']['providesTokens'] ) ) {
			$errors[]                             = '"design.providesTokens" must be an array of token names.';
			$manifest['design']['providesTokens'] = array();
		}
		foreach ( $manifest['design']['providesTokens'] as $token ) {
			if ( ! is_string( $token ) || ! preg_match( self::TOKEN_PATTERN, $token ) ) {
				$errors[] = sprintf(
					'Invalid entry in "design.providesTokens" (%s). Must be a "--wpds-*" token name.',
					is_scalar( $token ) ? (string) $token : gettype( $token )
				);
				continue;
			}
			if ( in_array( $token, $manifest['design']['tokens'], true ) ) {
				$errors[] = sprintf(
					'"%s" is in both "design.tokens" and "design.providesTokens". A token is either one this component reads, or one it sets for its descendants.',
					$token
				);
			}
		}

		if ( ! is_array( $manifest['design']['instanceOverrides'] ) ) {
			$errors[]                                = '"design.instanceOverrides" must be an array of token names.';
			$manifest['design']['instanceOverrides'] = array();
		}
		foreach ( $manifest['design']['instanceOverrides'] as $token ) {
			if ( ! is_string( $token ) || ! preg_match( self::TOKEN_PATTERN, $token ) ) {
				$errors[] = sprintf(
					'Invalid instance override "%s". Must be a "--wpds-*" token name.',
					is_scalar( $token ) ? (string) $token : gettype( $token )
				);
				continue;
			}
			if ( ! in_array( $token, $manifest['design']['tokens'], true ) ) {
				$errors[] = sprintf(
					'Instance override "%s" is not listed in "design.tokens". A component may only expose tokens it actually consumes.',
					$token
				);
			}
		}

		// --- Supports: the design lock --------------------------------------
		// The framework refuses to register a component that re-opens per-instance
		// design through native block supports. Otherwise the inspector would offer
		// colour/typography/spacing controls and token propagation would be a lie.
		foreach ( array( 'color', 'typography', 'spacing' ) as $locked ) {
			if ( ! empty( $manifest['supports'][ $locked ] ) ) {
				$errors[] = sprintf(
					'"supports.%s" must be false. Per-instance design is granted one token at a time through "design.instanceOverrides", never through native block supports.',
					$locked
				);
			}
		}

		return $errors;
	}

	/**
	 * Compile the manifest's CONTENT + STRUCTURE into WordPress block attributes.
	 *
	 * DESIGN contributes attributes only for explicitly whitelisted overrides.
	 * BEHAVIOR contributes none — it is declarative metadata.
	 *
	 * @param array $manifest Normalised manifest.
	 * @return array Block attribute definitions.
	 */
	public function compile_attributes( array $manifest ) {
		$attributes = array();

		// CONTENT — per-instance data.
		foreach ( $manifest['content'] as $key => $spec ) {
			$type               = isset( $spec['type'] ) ? $spec['type'] : 'string';
			$attributes[ $key ] = array(
				'type'    => $type,
				'default' => array_key_exists( 'default', $spec ) ? $spec['default'] : $this->empty_value( $type ),
			);
		}

		// STRUCTURE — per-instance, constrained to a fixed set of options.
		foreach ( $manifest['structure'] as $key => $spec ) {
			$options            = isset( $spec['options'] ) ? array_values( $spec['options'] ) : array();
			$attributes[ $key ] = array(
				'type'    => 'string',
				'default' => isset( $spec['default'] ) ? $spec['default'] : ( $options ? $options[0] : '' ),
			);
			if ( $options ) {
				$attributes[ $key ]['enum'] = $options;
			}
		}

		// DESIGN — only explicitly whitelisted token overrides become attributes.
		foreach ( $manifest['design']['instanceOverrides'] as $token ) {
			$attributes[ $this->override_attribute_name( $token ) ] = array(
				'type'    => 'string',
				'default' => '',
			);
		}

		return $attributes;
	}

	/**
	 * The block attribute name that carries a whitelisted token override.
	 *
	 * `--wpds-radius-card` becomes `ovr_radius_card`. Stable since 0.2.0; changing
	 * this mapping would be a breaking change for saved content.
	 *
	 * @param string $token Token name.
	 * @return string Attribute key.
	 */
	public function override_attribute_name( $token ) {
		return 'ovr_' . str_replace( array( '--wpds-', '-' ), array( '', '_' ), $token );
	}

	/**
	 * Validate and coerce an instance's attributes against the manifest.
	 *
	 * Structure values outside their enum fall back to the declared default rather
	 * than rendering an unknown class name. Content values are coerced to the
	 * declared type. Overrides are sanitised by {@see instance_style()}.
	 *
	 * @param array $manifest Normalised manifest.
	 * @param array $attrs    Instance attributes.
	 * @return array Sanitised attributes.
	 */
	public function validate_instance( array $manifest, array $attrs ) {
		foreach ( $manifest['structure'] as $key => $spec ) {
			$options = isset( $spec['options'] ) ? $spec['options'] : array();
			if ( ! $options ) {
				continue;
			}
			$fallback = isset( $spec['default'] ) ? $spec['default'] : reset( $options );
			if ( ! isset( $attrs[ $key ] ) || ! in_array( $attrs[ $key ], $options, true ) ) {
				$attrs[ $key ] = $fallback;
			}
		}

		foreach ( $manifest['content'] as $key => $spec ) {
			if ( ! isset( $attrs[ $key ] ) ) {
				continue;
			}
			$type = isset( $spec['type'] ) ? $spec['type'] : 'string';
			switch ( $type ) {
				case 'boolean':
					$attrs[ $key ] = (bool) $attrs[ $key ];
					break;
				case 'number':
					$attrs[ $key ] = is_numeric( $attrs[ $key ] ) ? $attrs[ $key ] + 0 : 0;
					break;
				case 'integer':
					$attrs[ $key ] = (int) $attrs[ $key ];
					break;
				case 'array':
					$attrs[ $key ] = (array) $attrs[ $key ];
					break;
				case 'string':
					$attrs[ $key ] = is_scalar( $attrs[ $key ] ) ? (string) $attrs[ $key ] : '';
					break;
			}
		}

		return $attrs;
	}

	/**
	 * Build the inline `style` value for an instance's whitelisted token overrides.
	 *
	 * This is the ONLY sanctioned route from an instance to a design value, and it
	 * is deliberately narrow:
	 *
	 *   - the token must appear in `design.instanceOverrides`;
	 *   - the value must survive {@see safe_css_value()}, which rejects anything
	 *     that could break out of the declaration or fetch a remote resource.
	 *
	 * Everything else stays global, which is what keeps token propagation true.
	 *
	 * @param array $manifest Normalised manifest.
	 * @param array $attrs    Instance attributes.
	 * @return string Declarations such as `--wpds-radius-card:2px;`, or ''.
	 */
	public function instance_style( array $manifest, array $attrs ) {
		$decls = '';
		foreach ( $manifest['design']['instanceOverrides'] as $token ) {
			$key = $this->override_attribute_name( $token );
			if ( empty( $attrs[ $key ] ) || ! is_scalar( $attrs[ $key ] ) ) {
				continue;
			}
			$value = self::safe_css_value( (string) $attrs[ $key ] );
			if ( '' === $value ) {
				continue;
			}
			$decls .= $token . ':' . $value . ';';
		}
		return $decls;
	}

	/**
	 * Allow a conservative CSS value, or return '' if anything looks unsafe.
	 *
	 * Rejects declaration/rule terminators, comments, at-rules, remote fetches and
	 * legacy `expression()`. An allow-list of characters follows, so novel syntax is
	 * rejected by default rather than by enumeration.
	 *
	 * @internal
	 *
	 * @param string $value Candidate value.
	 * @return string Safe value or ''.
	 */
	public static function safe_css_value( $value ) {
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 200 ) {
			return '';
		}
		$lower = strtolower( $value );
		foreach ( array( ';', '{', '}', '<', '>', '\\', '/*', '*/', '@', 'url(', 'expression(', 'javascript:', 'image-set(' ) as $needle ) {
			if ( false !== strpos( $lower, $needle ) ) {
				return '';
			}
		}
		// Allow-list: alphanumerics, whitespace and the punctuation CSS values need.
		if ( ! preg_match( '/^[a-zA-Z0-9\s#%.,()_+*\/-]+$/', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Whether the running framework satisfies a `requires.wpds` constraint.
	 *
	 * Supports `>=x.y.z` (the form the documentation recommends) and a bare version,
	 * which is treated as a minimum.
	 *
	 * @internal
	 *
	 * @param string $constraint Constraint string.
	 * @return bool
	 */
	protected function satisfies_framework( $constraint ) {
		if ( ! defined( 'WPDS_VERSION' ) ) {
			return true;
		}
		$constraint = trim( $constraint );
		if ( preg_match( '/^(>=|>|<=|<|=)?\s*(\d+\.\d+(\.\d+)?)$/', $constraint, $m ) ) {
			$operator = $m[1] ? $m[1] : '>=';
			return version_compare( WPDS_VERSION, $m[2], $operator );
		}
		// Unparseable constraint: do not block registration, but say so.
		Diagnostics::warn( 'requires.wpds', sprintf( 'Unrecognised version constraint "%s"; ignoring.', $constraint ) );
		return true;
	}

	/**
	 * The empty value for an attribute type.
	 *
	 * @internal
	 *
	 * @param string $type Attribute type.
	 * @return mixed
	 */
	protected function empty_value( $type ) {
		switch ( $type ) {
			case 'boolean':
				return false;
			case 'number':
			case 'integer':
				return 0;
			case 'array':
				return array();
			case 'object':
				return array();
			default:
				return '';
		}
	}
}
