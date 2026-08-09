<?php
/**
 * Plugin Name:       WPDS — WordPress Design System
 * Plugin URI:        https://github.com/anirudhatalmale6-alt/wpds-framework
 * Description:       A token-driven component framework for native Gutenberg. Content per-instance, design per-component.
 * Version:           0.2.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            WPDS Contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpds
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

define( 'WPDS_VERSION', '0.2.1' );
define( 'WPDS_FILE', __FILE__ );
define( 'WPDS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPDS_URL', plugin_dir_url( __FILE__ ) );

/* Minimal PSR-4-ish autoloader for the WPDS\ namespace (src/core). */
spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'WPDS\\' ) ) {
			return;
		}
		$relative = strtolower( str_replace( array( 'WPDS\\', '_' ), array( '', '-' ), $class ) );
		$file     = WPDS_DIR . 'src/core/class-' . $relative . '.php';
		if ( file_exists( $file ) ) {
			require $file;
		}
	}
);

/**
 * Boot the framework.
 */
function wpds_boot() {
	$token_engine  = new WPDS\Token_Engine();
	$variant       = new WPDS\Variant_System();
	$component_api = new WPDS\Component_API();
	$registry      = new WPDS\Registry( $component_api, $variant );
	$extension     = new WPDS\Extension_API( $registry, $token_engine );

	$token_engine->init();
	$extension->init();

	// Discover first-party components.
	$registry->register_directory( WPDS_DIR . 'src/components' );

	// Let third parties register their own (no core edits).
	do_action( 'wpds/register', $registry );

	$registry->boot();
}
add_action( 'init', 'wpds_boot' );

/**
 * Enqueue the compiled editor bundle (build/index.js) — the ONE script that registers
 * every WPDS component's editor UI. No per-block React is shipped to the frontend.
 */
function wpds_enqueue_editor() {
	$asset_file = WPDS_DIR . 'build/index.asset.php';
	if ( ! file_exists( $asset_file ) ) {
		return;
	}
	$asset = include $asset_file;
	wp_enqueue_script(
		'wpds-editor',
		WPDS_URL . 'build/index.js',
		$asset['dependencies'],
		$asset['version'],
		true
	);
	if ( function_exists( 'wp_set_script_translations' ) ) {
		wp_set_script_translations( 'wpds-editor', 'wpds' );
	}

	/*
	 * Hand the editor the SAME icon registry the PHP renderer uses, so the canvas
	 * preview shows the resolved SVG instead of the raw name. One source of truth:
	 * anything a third party adds through the `wpds/icons` filter appears in the
	 * editor too, with no extra registration step.
	 */
	wp_add_inline_script(
		'wpds-editor',
		'window.wpdsIcons = ' . wp_json_encode( WPDS\Icons::registry() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'wpds_enqueue_editor' );
