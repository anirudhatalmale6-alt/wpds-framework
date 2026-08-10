<?php
/**
 * Plugin Name:       Acme Components for WPDS
 * Description:       Two components built on the WPDS framework by a third party, without modifying WPDS core.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Acme
 * License:           GPL-2.0-or-later
 * Text Domain:       acme-components
 *
 * THE POINT OF THIS PLUGIN
 *
 * It is the proof that WPDS is a framework rather than a component library: every
 * line below uses documented, public WPDS API. Nothing in WPDS core was edited to
 * make these components work — no registry change, no entry added to the framework's
 * editor bundle, no core token file touched, no change to the conformance suite.
 *
 * There are exactly four things a third-party plugin has to do:
 *
 *   1. Register its component directory          (wpds_register_component)
 *   2. Register any tokens of its own            (wpds/tokens)
 *   3. Register its own inserter category        (block_categories_all — WordPress)
 *   4. Enqueue its own editor script             (enqueue_block_editor_assets)
 *
 * Numbers 3 and 4 are ordinary WordPress, not WPDS. Everything else — attribute
 * compilation, validation, variant CSS, on-demand stylesheet loading, composition
 * against wpds/button, the design lock — the framework does from the manifests.
 *
 * @package Acme_Components
 */

defined( 'ABSPATH' ) || exit;

define( 'ACME_COMPONENTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACME_COMPONENTS_URL', plugin_dir_url( __FILE__ ) );
define( 'ACME_COMPONENTS_VERSION', '1.0.0' );

/**
 * 1. Register the component directory with WPDS.
 *
 * `wpds_register_component()` is a thin wrapper around the `wpds/register` action.
 * It must be called before `init` priority 10, which is when WPDS boots — hence
 * `plugins_loaded`.
 *
 * The `function_exists` guard is the polite thing to do: without WPDS installed this
 * plugin should do nothing rather than fatal.
 *
 * @return void
 */
function acme_components_register() {
	if ( ! function_exists( 'wpds_register_component' ) ) {
		add_action( 'admin_notices', 'acme_components_missing_notice' );
		return;
	}

	foreach ( array( 'stat', 'callout' ) as $component ) {
		wpds_register_component( ACME_COMPONENTS_DIR . 'components/' . $component );
	}
}
add_action( 'plugins_loaded', 'acme_components_register' );

/**
 * Explain the missing dependency rather than failing silently.
 *
 * @return void
 */
function acme_components_missing_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Acme Components needs the WPDS framework plugin to be active.', 'acme-components' );
	echo '</p></div>';
}

/**
 * 2. Register this plugin's own design tokens.
 *
 * Tokens live in the `--wpds-` namespace because that is the namespace the framework
 * manages; they are prefixed with the vendor (`acme-`) so two plugins cannot collide.
 * Values may reference WPDS primitives with `{group.key}`, exactly as the framework's
 * own tokens do, and the reference stays live — so a site that changes
 * `size.text-3xl` changes this component too.
 *
 * The definitions live in acme-tokens.php so that the plugin and the conformance
 * runner register the same set from one place.
 */
require_once ACME_COMPONENTS_DIR . 'acme-tokens.php';
add_filter( 'wpds/tokens', 'acme_components_tokens' );

/**
 * 3. Register an inserter category of this plugin's own.
 *
 * Plain WordPress, nothing to do with WPDS. A third-party plugin is free to use the
 * framework's category instead; this one uses its own to show that the category is
 * not something WPDS imposes.
 *
 * @param array $categories Block categories.
 * @return array
 */
function acme_components_category( $categories ) {
	array_unshift(
		$categories,
		array(
			'slug'  => 'acme-blocks',
			'title' => __( 'Acme Components', 'acme-components' ),
			'icon'  => null,
		)
	);
	return $categories;
}
add_filter( 'block_categories_all', 'acme_components_category' );

/**
 * 4. Enqueue this plugin's editor script.
 *
 * WPDS registers each component's BLOCK server-side from its manifest, including
 * every attribute — but it cannot supply the editor UI for a component that lives in
 * somebody else's plugin, because its own editor bundle only compiles what is inside
 * the framework. So the plugin ships its own editor script. That is ordinary
 * WordPress, and it is documented in docs/THIRD-PARTY-COMPONENT.md.
 *
 * This one is written in plain JavaScript against `wp.element.createElement`, so the
 * plugin needs no build step at all. A plugin that prefers JSX can use
 * @wordpress/scripts exactly as WPDS does.
 *
 * @return void
 */
function acme_components_editor_assets() {
	wp_enqueue_script(
		'acme-components-editor',
		ACME_COMPONENTS_URL . 'editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		ACME_COMPONENTS_VERSION,
		true
	);
}
add_action( 'enqueue_block_editor_assets', 'acme_components_editor_assets' );
