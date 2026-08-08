<?php
/**
 * Variant System — variants are named token overrides of the SAME component,
 * never separate blocks. Reads variants.json and compiles each variant into a
 * scoped class that repoints semantic tokens. Adding a variant = one JSON entry.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

class Variant_System {

	/**
	 * Compile a component's variants.json into CSS. Each variant becomes a scoped
	 * class such as `.wpds-service-card--elevated { --wpds-shadow-card: ...; }`.
	 *
	 * @param string $dir  Component directory.
	 * @param string $base Base class selector (e.g. .wpds-service-card).
	 * @return string Compiled CSS (may be empty).
	 */
	public function compile( $dir, $base ) {
		$file = trailingslashit( $dir ) . 'variants.json';
		if ( ! file_exists( $file ) ) {
			return '';
		}
		$data = json_decode( file_get_contents( $file ), true );
		if ( empty( $data['variants'] ) ) {
			return '';
		}

		$css = '';
		foreach ( $data['variants'] as $variant => $spec ) {
			if ( 'default' === $variant || empty( $spec['tokens'] ) ) {
				continue;
			}
			$decls = '';
			foreach ( $spec['tokens'] as $token => $value ) {
				$token  = preg_replace( '/[^a-z0-9-]/i', '', $token );
				$decls .= sprintf( '%s:%s;', $token, $value );
			}
			$selector = sprintf( '%s--%s', $base, sanitize_html_class( $variant ) );
			$css     .= sprintf( '%s{%s}', $selector, $decls );
		}
		return $css;
	}

	/**
	 * Resolve the CSS class list for an instance's chosen variant.
	 *
	 * @param string $base    Base class (e.g. wpds-service-card).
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
		 * @param array  $classes Class list.
		 * @param string $base    Base class.
		 * @param string $variant Variant slug.
		 */
		$classes = apply_filters( 'wpds/variant/classes', $classes, $base, $variant );
		return implode( ' ', array_map( 'sanitize_html_class', $classes ) );
	}
}
