<?php
/**
 * WPDS token build: tokens/tokens.json -> build/tokens.css + tokens/theme-fragment.json
 *
 * Deterministic, dependency-free. Run: php bin/tokens-build.php
 * Also invokable via WP-CLI: wp wpds tokens:build
 *
 * @package WPDS
 */

$root   = dirname( __DIR__ );
$source = "$root/tokens/tokens.json";
$outCss = "$root/build/tokens.css";
$outTj  = "$root/tokens/theme-fragment.json";

$data = json_decode( file_get_contents( $source ), true );
if ( ! is_array( $data ) ) {
	fwrite( STDERR, "Cannot parse tokens.json\n" );
	exit( 1 );
}

/**
 * Resolve a primitive reference like "{color.blue-600}" to a LIVE var() reference
 * (--wpds-color-blue-600), NOT its raw value. This keeps the cascade chain intact:
 * semantic -> primitive var -> value, so changing a primitive at any level flows
 * down to every semantic token (and thus every component) automatically.
 * Leaves var(...) expressions and raw values untouched (only swaps {group.key}).
 */
function wpds_resolve( $value, array $primitives ) {
	return preg_replace_callback(
		'/\{([a-z0-9-]+)\.([a-z0-9-]+)\}/i',
		function ( $m ) use ( $primitives ) {
			$group = $m[1];
			$key   = $m[2];
			if ( ! isset( $primitives[ $group ][ $key ] ) ) {
				return $m[0];
			}
			return "var(--wpds-$group-$key)";
		},
		$value
	);
}

$primitives = $data['primitives'];

$lines   = array();
$lines[] = '/* WPDS design tokens — GENERATED from tokens/tokens.json. Do not edit by hand. */';
$lines[] = '/* Level 1: framework defaults. Themes/Global Styles override at Level 2. */';
$lines[] = ':root {';

/* Primitive tokens. */
$lines[] = '  /* --- primitives --- */';
foreach ( $primitives as $group => $entries ) {
	foreach ( $entries as $key => $val ) {
		$lines[] = "  --wpds-$group-$key: $val;";
	}
}

/* Semantic tokens (reference primitives + WP presets). */
$lines[] = '  /* --- semantic (what components consume) --- */';
foreach ( $data['semantic'] as $name => $val ) {
	$resolved = wpds_resolve( $val, $primitives );
	$lines[]  = "  --wpds-$name: $resolved;";
}

$lines[] = '}';
$css     = implode( "\n", $lines ) . "\n";

if ( ! is_dir( "$root/build" ) ) {
	mkdir( "$root/build", 0755, true );
}
file_put_contents( $outCss, $css );

/* theme.json fragment: expose palette so WPDS presets appear in the editor UI. */
$palette = array();
foreach ( $data['themeFragment']['colorPresets'] as $preset ) {
	$palette[] = array(
		'slug'  => $preset['slug'],
		'name'  => $preset['name'],
		'color' => $preset['color'],
	);
}
$fragment = array(
	'version'  => 2,
	'settings' => array(
		'color' => array(
			'palette' => $palette,
		),
	),
);
file_put_contents( $outTj, json_encode( $fragment, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

echo "Wrote $outCss\n";
echo "Wrote $outTj\n";
