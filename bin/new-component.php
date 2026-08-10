<?php
/**
 * Scaffold a new WPDS component.
 *
 * The point of this script is not to save typing. It is to make "the same process"
 * literal: every component starts from the same wired skeleton, so the contract is
 * satisfied by construction rather than by remembering a checklist. What is left to
 * do afterwards is the part that is genuinely specific to the component — its
 * content fields, its markup and its CSS.
 *
 * Usage:
 *   php bin/new-component.php <name> [--dynamic] [--title="Human Name"]
 *                                    [--uses=wpds/button,wpds/icon]
 *                                    [--dir=src/components]
 *
 * Examples:
 *   php bin/new-component.php wpds/hero --uses=wpds/heading,wpds/button
 *   php bin/new-component.php acme/pricing-card --dynamic --title="Pricing Card"
 *
 * @package WPDS
 */

// The single WordPress shim layer, shared with the PHPUnit suite.
require __DIR__ . '/wp-shim.php';

/**
 * Parse `--key=value` and `--flag` arguments.
 *
 * @param string[] $argv Raw arguments.
 * @return array{name:string,options:array}
 */
function wpds_scaffold_args( array $argv ) {
	$name    = '';
	$options = array();

	foreach ( array_slice( $argv, 1 ) as $arg ) {
		if ( 0 === strpos( $arg, '--' ) ) {
			$parts                = explode( '=', substr( $arg, 2 ), 2 );
			$options[ $parts[0] ] = isset( $parts[1] ) ? trim( $parts[1], '"\'' ) : true;
			continue;
		}
		if ( '' === $name ) {
			$name = $arg;
		}
	}

	return array(
		'name'    => $name,
		'options' => $options,
	);
}

/**
 * "wpds/pricing-card" → "Pricing Card".
 *
 * @param string $slug Component slug.
 * @return string
 */
function wpds_scaffold_title( $slug ) {
	return ucwords( str_replace( '-', ' ', $slug ) );
}

/**
 * "pricing-card" → "PricingCard".
 *
 * @param string $slug Component slug.
 * @return string
 */
function wpds_scaffold_studly( $slug ) {
	return str_replace( ' ', '', ucwords( str_replace( '-', ' ', $slug ) ) );
}

$parsed  = wpds_scaffold_args( $argv );
$name    = $parsed['name'];
$options = $parsed['options'];

if ( '' === $name ) {
	fwrite( STDERR, "Usage: php bin/new-component.php <vendor/name> [--dynamic] [--title=\"…\"] [--uses=a,b]\n" );
	exit( 1 );
}

if ( ! preg_match( WPDS\Component_API::NAME_PATTERN, $name ) ) {
	fwrite( STDERR, "Invalid name \"$name\". Expected lowercase \"vendor/component\", e.g. acme/pricing-card.\n" );
	exit( 1 );
}

$slug    = substr( $name, strpos( $name, '/' ) + 1 );
$label   = isset( $options['title'] ) && is_string( $options['title'] ) ? $options['title'] : wpds_scaffold_title( $slug );
$dynamic = ! empty( $options['dynamic'] );
$vendor  = substr( $name, 0, strpos( $name, '/' ) );
$base    = WPDS\Registry::base_class( $name );

$uses = array();
if ( ! empty( $options['uses'] ) && is_string( $options['uses'] ) ) {
	foreach ( explode( ',', $options['uses'] ) as $use ) {
		$use = trim( $use );
		if ( '' !== $use ) {
			$uses[] = $use;
		}
	}
}

$root = dirname( __DIR__ );

/*
 * --dir may be absolute or relative. Relative resolves against the framework root
 * (convenient for first-party components); absolute lets a third-party plugin
 * anywhere on disk be scaffolded. Only supporting the relative form meant the
 * generator could only ever create components inside WPDS itself — which defeats
 * the point of it being the documented way to build a component.
 */
$target = isset( $options['dir'] ) && is_string( $options['dir'] ) ? $options['dir'] : 'src/components';
$rel    = $target;
if ( 0 === strpos( $target, '/' ) ) {
	$dir = untrailingslashit( $target ) . '/' . $slug;
} else {
	$rel = trim( $target, '/' );
	$dir = "$root/$rel/$slug";
}

if ( is_dir( $dir ) ) {
	fwrite( STDERR, "$dir already exists.\n" );
	exit( 1 );
}
mkdir( $dir, 0755, true );

/* --------------------------------------------------------------- files --- */

$files = array();

$files['component.json'] = wp_json_encode(
	array_filter(
		array(
			'$schema'   => 'https://wpds.dev/schema/component/1.0.json',
			'name'      => $name,
			'title'     => $label,
			'version'   => '1.0.0',
			'render'    => $dynamic ? 'dynamic' : 'static',
			'category'  => 'wpds-cards',
			'requires'  => array( 'wpds' => '>=' . WPDS_VERSION ),
			'uses'      => $uses,
			'content'   => array(
				'text' => array(
					'type'    => 'string',
					'control' => 'text',
					'default' => '',
				),
			),
			'structure' => array(
				'variant' => array(
					'type'    => 'enum',
					'options' => array( 'default' ),
					'default' => 'default',
				),
			),
			'design'    => array(
				'tokens'            => array( '--wpds-color-text', '--wpds-font-body' ),
				'instanceOverrides' => array(),
			),
			'behavior'  => array(
				'interactions'  => array(),
				'reducedMotion' => true,
			),
			'supports'  => array( 'anchor' => true ),
			'a11y'      => array( 'role' => 'group' ),
		),
		function ( $value ) {
			return array() !== $value;
		}
	)
);

$files['block.json'] = wp_json_encode(
	array(
		'$schema'     => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion'  => 3,
		'name'        => $name,
		'title'       => $label,
		'category'    => 'wpds-cards',
		'description' => "A token-driven $label. Content is per-instance; design comes from tokens.",
		'textdomain'  => 'wpds',
		'attributes'  => array(
			'text'    => array(
				'type'    => 'string',
				'default' => '',
			),
			'variant' => array(
				'type'    => 'string',
				'default' => 'default',
			),
		),
		'supports'    => array(
			'anchor'     => true,
			'html'       => false,
			'color'      => false,
			'spacing'    => false,
			'typography' => false,
		),
		'style'       => 'file:./component.css',
	)
);

$files['variants.json'] = wp_json_encode(
	array(
		'component' => $name,
		'base'      => ".$base",
		'variants'  => array( 'default' => new stdClass() ),
	)
);

$files['component.css'] = <<<CSS
/**
 * $label — SEMANTIC TOKENS ONLY.
 *
 * No colour literals, no shadows, no font families, no !important. Every visual
 * value arrives from a token so one token change restyles every instance.
 * `php bin/lint.php` and the conformance suite enforce this.
 */

.$base {
	color: var(--wpds-color-text);
	font-family: var(--wpds-font-body);
}

CSS;

$uses_note = '';
if ( $uses ) {
	$uses_note = "\n * Renders: " . implode( ', ', $uses ) . " — declared in component.json \"uses\",\n"
		. " * so the framework loads their CSS whenever this component is on the page.\n *";
}

$files['edit.js'] = <<<JS
/**
 * $label — editor authoring UI.
 *$uses_note
 * The inspector offers Content and Structure only. Design is global: it comes from
 * tokens and variants, never from a per-instance control.
 *
 * Keep the canvas visually identical to the rendered output — a canvas that differs
 * from the front end is a defect, not a convenience.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls, RichText } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { text, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `$base $base--\${ variant }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [ { label: 'Default', value: 'default' } ] }
						onChange={ ( value ) => setAttributes( { variant: value } ) }
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<RichText
					tagName="p"
					value={ text }
					onChange={ ( value ) => setAttributes( { text: value } ) }
					placeholder={ __( 'Text…', 'wpds' ) }
				/>
			</div>
		</>
	);
}
JS;

if ( $dynamic ) {
	$files['render.php'] = <<<PHP
<?php
/**
 * $label — dynamic (server-rendered) frontend markup.
 *
 * Dynamic because its output is NOT fully determined by its saved attributes.
 * State that reason here; if you cannot, the component should be static.
 * See docs/STATIC-VS-DYNAMIC.md.
 *
 * Available: \$attributes (validated), \$wpds ['manifest','variants','base','style','api'].
 *
 * Escape everything you print — the conformance suite checks this statically.
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

\$wpds_base    = \$wpds['base'];
\$wpds_variant = isset( \$attributes['variant'] ) ? \$attributes['variant'] : 'default';
\$wpds_text    = isset( \$attributes['text'] ) ? \$attributes['text'] : '';

\$wpds_classes = \$wpds['variants']->classes_for( \$wpds_base, \$wpds_variant );

\$wpds_attrs = array( 'class' => \$wpds_classes );
if ( ! empty( \$wpds['style'] ) ) {
	\$wpds_attrs['style'] = \$wpds['style'];
}

\$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( \$wpds_attrs )
	: 'class="' . esc_attr( \$wpds_classes ) . '"';
?>
<div <?php echo \$wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core. ?>>
	<?php if ( \$wpds_text ) : ?>
		<p class="<?php echo esc_attr( \$wpds_base ); ?>__text"><?php echo esc_html( \$wpds_text ); ?></p>
	<?php endif; ?>
</div>

PHP;
} else {
	$files['save.js'] = <<<JS
/**
 * $label — static save.
 *
 * Saves class names and content ONLY. No design values, so a future token change
 * still restyles every existing instance purely through CSS.
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { text, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `$base $base--\${ variant }`,
	} );

	return (
		<div { ...blockProps }>
			<RichText.Content tagName="p" value={ text } />
		</div>
	);
}
JS;
}

foreach ( $files as $filename => $contents ) {
	if ( 'json' === pathinfo( $filename, PATHINFO_EXTENSION ) ) {
		$contents = json_encode( json_decode( $contents ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$contents = str_replace( '    ', '  ', $contents ) . "\n";
	}
	file_put_contents( "$dir/$filename", $contents );
}

/* -------------------------------------------------------------- report --- */

printf( "Created %s (%s)\n\n", "$rel/$slug", $dynamic ? 'dynamic' : 'static' );
foreach ( array_keys( $files ) as $filename ) {
	printf( "  %s\n", "$rel/$slug/$filename" );
}

echo "\nNext:\n";
echo "  1. Fill in content and structure fields in component.json, and mirror them\n";
echo "     into block.json attributes (the conformance suite checks they agree).\n";
echo "  2. Write component.css using SEMANTIC tokens only, and list exactly those\n";
echo "     tokens in design.tokens.\n";
echo '  3. Build the editor UI in edit.js and the output in ' . ( $dynamic ? 'render.php' : 'save.js' ) . ".\n";
echo "  4. php bin/lint.php && ./vendor/bin/phpunit && npm run build:all\n\n";if ( 0 === strpos( $target, '/' ) ) {
	/*
	 * Scaffolded OUTSIDE the framework, so this is somebody else's plugin. Auto
	 * discovery does not reach here — say so plainly, rather than let the developer
	 * find out by wondering why nothing appears in the inserter.
	 */
	echo "\nThis component is outside the framework, so your plugin registers it:\n\n";
	printf( "  add_action( 'plugins_loaded', function () {\n" );
	printf( "      wpds_register_component( __DIR__ . '/%s/%s' );\n", basename( dirname( $dir ) ), $slug );
	printf( "  } );\n" );
	echo "\nYour plugin also enqueues its own editor script, and may register tokens of\n";
	echo "its own through the `wpds/tokens` filter. Full walkthrough:\n";
	echo "  docs/THIRD-PARTY-COMPONENT.md\n";
	printf( "\nCheck it against the framework's own contract rules:\n  php bin/conformance.php --dir=%s\n", dirname( $dir ) );
} else {
	echo "\nNo registration step: src/components is discovered by the PHP registry and the\n";
	echo "editor bundle alike, so the component is live as soon as the files exist.\n";
}
