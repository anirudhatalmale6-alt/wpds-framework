<?php
/**
 * Token Engine — emits the design-token CSS layer and merges it with WordPress's
 * native design system (theme.json / Global Styles) WITHOUT competing with it.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

class Token_Engine {

	/**
	 * Hook into WordPress.
	 */
	public function init() {
		// Level 1: enqueue the generated token custom-property layer, front and editor.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tokens' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_tokens' ) );

		// Ship our theme.json fragment via the NON-destructive default-data filter,
		// so the active theme still merges AFTER us and always wins (§2.4 rule 2).
		add_filter( 'wp_theme_json_data_default', array( $this, 'merge_theme_json' ) );

		// Level 2: allow sites/plugins to override tokens with inline CSS.
		add_action( 'wp_enqueue_scripts', array( $this, 'emit_overrides' ), 20 );
	}

	/**
	 * Enqueue build/tokens.css (generated from tokens/tokens.json).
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
	 * @param \WP_Theme_JSON_Data $theme_json Incoming default theme.json data.
	 * @return \WP_Theme_JSON_Data
	 */
	public function merge_theme_json( $theme_json ) {
		$fragment_file = WPDS_DIR . 'tokens/theme-fragment.json';
		if ( ! file_exists( $fragment_file ) || ! is_object( $theme_json ) || ! method_exists( $theme_json, 'update_with' ) ) {
			return $theme_json;
		}
		$fragment = json_decode( file_get_contents( $fragment_file ), true );
		if ( is_array( $fragment ) ) {
			$theme_json->update_with( $fragment );
		}
		return $theme_json;
	}

	/**
	 * Emit Level-2 site token overrides (from the wpds/token_overrides filter) as
	 * a single :root inline block. No !important — pure cascade precedence.
	 */
	public function emit_overrides() {
		/**
		 * Filter: add or override WPDS tokens at the site level.
		 *
		 * @param array $overrides Map of token-name (without --) => value.
		 * @param array $ctx       Context.
		 */
		$overrides = apply_filters( 'wpds/token_overrides', array(), array() );
		if ( empty( $overrides ) || ! is_array( $overrides ) ) {
			return;
		}
		$decls = '';
		foreach ( $overrides as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9-]/', '', $name );
			$decls .= sprintf( '--wpds-%s:%s;', $name, esc_attr( $value ) );
		}
		wp_add_inline_style( 'wpds-tokens', ':root{' . $decls . '}' );
	}

	/**
	 * Cache-busting version derived from the token source version + file mtime.
	 *
	 * @return string
	 */
	protected function token_version() {
		$src = WPDS_DIR . 'tokens/tokens.json';
		$ver = WPDS_VERSION;
		if ( file_exists( $src ) ) {
			$json = json_decode( file_get_contents( $src ), true );
			if ( isset( $json['version'] ) ) {
				$ver = $json['version'];
			}
			$ver .= '.' . filemtime( WPDS_DIR . 'build/tokens.css' );
		}
		return $ver;
	}
}
