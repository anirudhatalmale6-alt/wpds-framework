<?php
/**
 * Component API — the public contract every component implements. Reads a
 * component.json manifest, enforces the four-category separation
 * (content / structure / design / behavior), and compiles the block-relevant
 * parts into standard WordPress block attributes.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

class Component_API {

	/**
	 * Load and validate a component.json manifest.
	 *
	 * @param string $dir Component directory.
	 * @return array|null Manifest array, or null if invalid.
	 */
	public function load_manifest( $dir ) {
		$file = trailingslashit( $dir ) . 'component.json';
		if ( ! file_exists( $file ) ) {
			return null;
		}
		$manifest = json_decode( file_get_contents( $file ), true );
		if ( ! is_array( $manifest ) || empty( $manifest['name'] ) ) {
			return null;
		}
		// Normalise the four categories so downstream code can rely on them.
		$manifest += array(
			'render'    => 'static',
			'content'   => array(),
			'structure' => array(),
			'design'    => array( 'tokens' => array(), 'instanceOverrides' => array() ),
			'behavior'  => array(),
			'supports'  => array(),
			'uses'      => array(),
		);

		/**
		 * Filter a loaded component manifest (Extension API).
		 *
		 * @param array  $manifest The manifest.
		 * @param string $name     Component name.
		 */
		return apply_filters( 'wpds/component/manifest', $manifest, $manifest['name'] );
	}

	/**
	 * Compile the manifest's CONTENT + STRUCTURE into WordPress block attributes.
	 * DESIGN and BEHAVIOR are deliberately NOT turned into free-form attributes —
	 * design is global (tokens/variants); only whitelisted instanceOverrides get
	 * an attribute. This is what keeps every instance visually consistent.
	 *
	 * @param array $manifest Component manifest.
	 * @return array Block attribute definitions.
	 */
	public function compile_attributes( array $manifest ) {
		$attributes = array();

		// CONTENT — per-instance data.
		foreach ( $manifest['content'] as $key => $spec ) {
			$attributes[ $key ] = array(
				'type'    => isset( $spec['type'] ) ? $spec['type'] : 'string',
				'default' => isset( $spec['default'] ) ? $spec['default'] : '',
			);
		}

		// STRUCTURE — per-instance, but constrained to a fixed enum.
		foreach ( $manifest['structure'] as $key => $spec ) {
			$attributes[ $key ] = array(
				'type'    => 'string',
				'default' => isset( $spec['default'] ) ? $spec['default'] : '',
				'enum'    => isset( $spec['options'] ) ? $spec['options'] : null,
			);
		}

		// DESIGN — only explicitly whitelisted token overrides become attributes.
		$overrides = isset( $manifest['design']['instanceOverrides'] ) ? $manifest['design']['instanceOverrides'] : array();
		foreach ( $overrides as $token ) {
			$attr_key                = 'ovr_' . str_replace( array( '--wpds-', '-' ), array( '', '_' ), $token );
			$attributes[ $attr_key ] = array( 'type' => 'string', 'default' => '' );
		}

		return $attributes;
	}

	/**
	 * Validate an instance's attributes against the manifest (structure enums).
	 *
	 * @param array $manifest Manifest.
	 * @param array $attrs    Instance attributes.
	 * @return array Sanitised attributes.
	 */
	public function validate_instance( array $manifest, array $attrs ) {
		foreach ( $manifest['structure'] as $key => $spec ) {
			$options = isset( $spec['options'] ) ? $spec['options'] : array();
			if ( isset( $attrs[ $key ] ) && $options && ! in_array( $attrs[ $key ], $options, true ) ) {
				$attrs[ $key ] = isset( $spec['default'] ) ? $spec['default'] : reset( $options );
			}
		}
		return $attrs;
	}
}
