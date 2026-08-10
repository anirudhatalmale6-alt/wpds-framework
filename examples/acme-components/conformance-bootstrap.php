<?php
/**
 * Loaded by the WPDS conformance runner so it knows about this plugin's own tokens.
 *
 * The plugin file itself cannot be loaded here (it calls WordPress functions the CLI
 * has no reason to provide), so the token registration is repeated against the same
 * documented filter. One file, written once, for the whole plugin.
 *
 * @package Acme_Components
 */

require_once __DIR__ . '/acme-tokens.php';
add_filter( 'wpds/tokens', 'acme_components_tokens' );
