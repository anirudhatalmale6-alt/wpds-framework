<?php
/**
 * Plugin Name: WPDS E2E Helper
 * Description: Test-only endpoint that drives the documented token-override extension point. NOT part of the framework and NOT shipped in the plugin ZIP.
 * Version:     0.3.0
 *
 * The token-propagation test needs to change a token and reload the SAME URL without
 * touching any post. Rebuilding tokens.css mid-test would work locally but not inside
 * a container, so instead the test drives `wpds/token_overrides` — the Level-2
 * extension point a real site would use — through this endpoint.
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

const WPDS_E2E_OPTION = 'wpds_e2e_token_overrides';

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wpds-e2e/v1',
			'/token-overrides',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => function ( WP_REST_Request $request ) {
					$overrides = $request->get_param( 'overrides' );
					$clean     = array();
					foreach ( (array) $overrides as $name => $value ) {
						if ( is_scalar( $value ) ) {
							$clean[ sanitize_key( $name ) ] = (string) $value;
						}
					}
					if ( $clean ) {
						update_option( WPDS_E2E_OPTION, $clean, false );
					} else {
						delete_option( WPDS_E2E_OPTION );
					}
					return array(
						'ok'        => true,
						'overrides' => $clean,
					);
				},
			)
		);
	}
);

add_filter(
	'wpds/token_overrides',
	function ( $overrides ) {
		return array_merge( (array) $overrides, (array) get_option( WPDS_E2E_OPTION, array() ) );
	}
);
