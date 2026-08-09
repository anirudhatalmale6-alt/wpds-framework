<?php
/**
 * WPDS token build: tokens/tokens.json -> build/tokens.css + tokens/theme-fragment.json
 *
 * Deterministic and dependency-free. Run: php bin/tokens-build.php
 *
 * @package WPDS
 */

$root    = dirname( __DIR__ );
$source  = "$root/tokens/tokens.json";
$out_css = "$root/build/tokens.css";
$out_tj  = "$root/tokens/theme-fragment.json";

$data = json_decode( file_get_contents( $source ), true );
if ( ! is_array( $data ) ) {
	fwrite( STDERR, 'Cannot parse tokens.json: ' . json_last_error_msg() . "\n" );
	exit( 1 );
}

$data += array(
	'primitives' => array(),
	'semantic'   => array(),
	'deprecated' => array(),
);

/**
 * Resolve a primitive reference like `{color.blue-600}` to a LIVE var() reference
 * (`var(--wpds-color-blue-600)`), NOT its raw value.
 *
 * This is the mechanism behind token propagation: semantic -> primitive var -> value.
 * Inlining the literal here would freeze the chain, and changing a primitive would
 * stop reaching the semantic tokens (and therefore the components) built on it.
 *
 * @param string $value      Token value, possibly containing {group.key} references.
 * @param array  $primitives Primitive groups.
 * @return string
 */
function wpds_resolve( $value, array $primitives ) {
	return preg_replace_callback(
		'/\{([a-z0-9-]+)\.([a-z0-9-]+)\}/i',
		function ( $m ) use ( $primitives ) {
			if ( ! isset( $primitives[ $m[1] ][ $m[2] ] ) ) {
				fwrite( STDERR, "WARNING: semantic token references unknown primitive {$m[0]}\n" );
				return $m[0];
			}
			return "var(--wpds-{$m[1]}-{$m[2]})";
		},
		$value
	);
}

$primitives = $data['primitives'];

$lines   = array();
$lines[] = '/* WPDS design tokens — GENERATED from tokens/tokens.json. Do not edit by hand. */';
$lines[] = '/* Level 1: framework defaults. Themes and Global Styles override at Level 2. */';
$lines[] = ':root {';

/* Primitive tokens: raw values. Components must not reference these directly. */
$lines[] = '  /* --- primitives: raw values, not for direct component use --- */';
foreach ( $primitives as $group => $entries ) {
	foreach ( $entries as $key => $val ) {
		$lines[] = "  --wpds-$group-$key: $val;";
	}
}

/* Semantic tokens: what components consume. */
$lines[] = '';
$lines[] = '  /* --- semantic: the layer components consume --- */';
foreach ( $data['semantic'] as $name => $val ) {
	$lines[] = "  --wpds-$name: " . wpds_resolve( $val, $primitives ) . ';';
}

/*
 * Deprecated aliases.
 *
 * A renamed token keeps working: the old name is emitted as a live reference to its
 * replacement, so third-party CSS written against the old name is not broken by the
 * rename. The alias is deleted only in the major release named by "removeIn".
 */
$deprecated = array_filter(
	(array) $data['deprecated'],
	function ( $spec ) {
		return is_array( $spec ) && ! empty( $spec['replacement'] );
	}
);
if ( $deprecated ) {
	$lines[] = '';
	$lines[] = '  /* --- deprecated aliases: still resolve, removed in the release named below --- */';
	foreach ( $deprecated as $old => $spec ) {
		$note    = sprintf(
			'deprecated since %s, removed in %s',
			isset( $spec['since'] ) ? $spec['since'] : '?',
			isset( $spec['removeIn'] ) ? $spec['removeIn'] : '?'
		);
		$lines[] = "  --wpds-$old: var(--wpds-{$spec['replacement']}); /* $note */";
	}
}

$lines[] = '}';
$css     = implode( "\n", $lines ) . "\n";

if ( ! is_dir( "$root/build" ) ) {
	mkdir( "$root/build", 0755, true );
}
file_put_contents( $out_css, $css );

/* theme.json fragment: expose the palette so WPDS presets appear in the editor UI. */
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
file_put_contents( $out_tj, json_encode( $fragment, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

printf(
	"Wrote %s (%d primitives, %d semantic, %d deprecated aliases)\n",
	$out_css,
	array_sum( array_map( 'count', $primitives ) ),
	count( $data['semantic'] ),
	count( $deprecated )
);
echo "Wrote $out_tj\n";
