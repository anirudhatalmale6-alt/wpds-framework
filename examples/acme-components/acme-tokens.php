<?php
/**
 * This plugin's design tokens, in one place so both the plugin and the conformance
 * runner register exactly the same set.
 *
 * @package Acme_Components
 */

/**
 * Register Acme's semantic tokens with WPDS.
 *
 * @param array $data Decoded token source.
 * @return array
 */
function acme_components_tokens( $data ) {
	$data['semantic']['acme-stat-size']       = '{size.text-3xl}';
	$data['semantic']['acme-stat-value']      = 'var(--wpds-color-text)';
	$data['semantic']['acme-callout-surface'] = 'var(--wpds-color-surface-subtle)';
	$data['semantic']['acme-callout-accent']  = 'var(--wpds-color-primary)';

	return $data;
}
