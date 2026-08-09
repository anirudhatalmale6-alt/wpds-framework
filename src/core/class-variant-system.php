<?php
/**
 * Variant System — variants are named token overrides of the SAME component, never
 * separate blocks.
 *
 * A variant may only repoint tokens. It cannot add declarations, change markup or
 * introduce new selectors. That restriction is what keeps a variant cheap: adding
 * one is a JSON entry, and every variant automatically inherits every future change
 * to the component's CSS.
 *
 *     "elevated": { "tokens": { "--wpds-shadow-card": "var(--wpds-shadow-3)" } }
 *
 *                              compiles to
 *
 *     .wpds-card--elevated { --wpds-shadow-card: var(--wpds-shadow-3); }
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Compiles and validates component variants.
 *
 * PUBLIC API: `compile()`, `classes_for()`, `variants_for()`, `validate()`.
 */
class Variant_System {

	/** Variant slugs become CSS class suffixes. */
	const SLUG_PATTERN = '/^[a-z][a-z0-9-]*$/';

	/**
	 * Read a component's variants.json, if any.
	 *
	 * @internal
	 *
	 * @param string $dir Component directory.
	 * @return array|null Decoded data, or null when there is no variants.json.
	 */
	protected function read( $dir ) {
		$file = trailingslashit( $dir ) . 'variants.json';
		if ( ! file_exists( $file ) ) {
			return null;
		}
		$data = json_decode( file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $data ) ? $data : false;
	}

	/**
	 * Validate a component's variants.json against its manifest.
	 *
	 * The cross-check that matters most here is the last one: the `variant` structure
	 * option list and the variants.json keys must agree. When they drift, the editor
	 * offers a variant that has no CSS (or hides one that does), and the mismatch is
	 * invisible until someone looks at a rendered page.
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Normalised manifest.
	 * @return string[] Zero or more problems. Empty means valid.
	 */
	public function validate( $dir, array $manifest ) {
		$data = $this->read( $dir );
		if ( null === $data ) {
			return array(); // No variants.json is legitimate.
		}
		if ( false === $data ) {
			return array( 'variants.json is not valid JSON: ' . json_last_error_msg() . '.' );
		}

		$errors = array();

		if ( isset( $data['component'] ) && $data['component'] !== $manifest['name'] ) {
			$errors[] = sprintf(
				'variants.json declares component "%s" but the manifest is "%s".',
				$data['component'],
				$manifest['name']
			);
		}

		if ( ! isset( $data['variants'] ) || ! is_array( $data['variants'] ) ) {
			return array_merge( $errors, array( 'variants.json must contain a "variants" object.' ) );
		}

		foreach ( $data['variants'] as $slug => $spec ) {
			if ( ! preg_match( self::SLUG_PATTERN, (string) $slug ) ) {
				$errors[] = sprintf( 'Invalid variant slug "%s". Use lowercase letters, digits and hyphens.', $slug );
				continue;
			}
			if ( ! is_array( $spec ) ) {
				$errors[] = sprintf( 'Variant "%s" must be an object.', $slug );
				continue;
			}
			if ( empty( $spec['tokens'] ) ) {
				continue; // A variant with no overrides is the base look; legitimate.
			}
			if ( ! is_array( $spec['tokens'] ) ) {
				$errors[] = sprintf( 'Variant "%s" has a non-object "tokens" value.', $slug );
				continue;
			}
			foreach ( $spec['tokens'] as $token => $value ) {
				if ( ! preg_match( Component_API::TOKEN_PATTERN, (string) $token ) ) {
					$errors[] = sprintf(
						'Variant "%s" overrides "%s", which is not a "--wpds-*" token. Variants may only repoint WPDS tokens.',
						$slug,
						$token
					);
					continue;
				}
				if ( ! is_scalar( $value ) || '' === Component_API::safe_css_value( (string) $value ) ) {
					$errors[] = sprintf(
						'Variant "%s" gives token "%s" a value that is not a safe CSS value.',
						$slug,
						$token
					);
					continue;
				}

				/*
				 * A variant may only repoint a token the component DECLARES — either one
				 * it consumes (`design.tokens`) or one it sets for the components nested
				 * inside it (`design.providesTokens`). Without this, a typo in a variant
				 * emits a custom property nothing reads, which looks like it works and
				 * does nothing at all.
				 */
				$declared = array_merge(
					isset( $manifest['design']['tokens'] ) ? (array) $manifest['design']['tokens'] : array(),
					isset( $manifest['design']['providesTokens'] ) ? (array) $manifest['design']['providesTokens'] : array()
				);
				if ( $declared && ! in_array( $token, $declared, true ) ) {
					$errors[] = sprintf(
						'Variant "%s" repoints "%s", which the manifest declares neither in design.tokens nor in design.providesTokens.',
						$slug,
						$token
					);
				}
			}
		}

		// The editor's variant options and the compiled variants must agree.
		if ( isset( $manifest['structure']['variant']['options'] ) ) {
			$declared = array_map( 'strval', $manifest['structure']['variant']['options'] );
			$compiled = array_map( 'strval', array_keys( $data['variants'] ) );

			$offered_without_css = array_diff( $declared, $compiled );
			if ( $offered_without_css ) {
				$errors[] = sprintf(
					'component.json offers variant(s) [%s] that variants.json does not define.',
					implode( ', ', $offered_without_css )
				);
			}

			$css_without_option = array_diff( $compiled, $declared );
			if ( $css_without_option ) {
				$errors[] = sprintf(
					'variants.json defines variant(s) [%s] that component.json never offers, so nobody can select them.',
					implode( ', ', $css_without_option )
				);
			}
		}

		return $errors;
	}

	/**
	 * Compile a component's variants.json into CSS.
	 *
	 * Assumes the manifest already passed {@see validate()}; invalid tokens and
	 * values are skipped rather than silently rewritten.
	 *
	 * @param string $dir  Component directory.
	 * @param string $base Base class selector (e.g. `.wpds-service-card`).
	 * @return string Compiled CSS (may be empty).
	 */
	public function compile( $dir, $base ) {
		$data = $this->read( $dir );
		if ( ! $data || empty( $data['variants'] ) ) {
			return '';
		}

		$css = '';
		foreach ( $data['variants'] as $variant => $spec ) {
			if ( 'default' === $variant || empty( $spec['tokens'] ) ) {
				continue;
			}
			$decls = '';
			foreach ( $spec['tokens'] as $token => $value ) {
				if ( ! preg_match( Component_API::TOKEN_PATTERN, (string) $token ) ) {
					continue;
				}
				$value = Component_API::safe_css_value( (string) $value );
				if ( '' === $value ) {
					continue;
				}
				$decls .= sprintf( '%s:%s;', $token, $value );
			}
			if ( '' === $decls ) {
				continue;
			}
			$css .= sprintf( '%s--%s{%s}', $base, sanitize_html_class( $variant ), $decls );
		}
		return $css;
	}

	/**
	 * The variant slugs a component defines.
	 *
	 * @param string $dir Component directory.
	 * @return string[]
	 */
	public function variants_for( $dir ) {
		$data = $this->read( $dir );
		if ( ! $data || empty( $data['variants'] ) ) {
			return array();
		}
		return array_map( 'strval', array_keys( $data['variants'] ) );
	}

	/**
	 * Resolve the CSS class list for an instance's chosen variant.
	 *
	 * @param string $base    Base class (e.g. `wpds-service-card`).
	 * @param string $variant Variant slug.
	 * @return string Space-separated class list.
	 */
	public function classes_for( $base, $variant ) {
		$classes = array( $base );
		if ( $variant && 'default' !== $variant ) {
			$classes[] = $base . '--' . sanitize_html_class( $variant );
		}

		/**
		 * Filter the resolved variant classes (Extension API).
		 *
		 * @since 0.2.0
		 *
		 * @param string[] $classes Class list.
		 * @param string   $base    Base class.
		 * @param string   $variant Variant slug.
		 */
		$classes = apply_filters( 'wpds/variant/classes', $classes, $base, $variant );

		return implode( ' ', array_map( 'sanitize_html_class', (array) $classes ) );
	}
}
