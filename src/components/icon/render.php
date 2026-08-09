<?php
/**
 * Icon — dynamic (server-rendered) frontend markup.
 *
 * DYNAMIC because the post stores an icon NAME and the SVG is derived at render time
 * from the filterable registry (`WPDS\Icons`). Replace an icon through the
 * `wpds/icons` filter and every existing instance updates, with no post edited and
 * nothing re-saved. A static block would freeze whatever SVG existed at save time.
 * See docs/STATIC-VS-DYNAMIC.md.
 *
 * Available: $attributes (validated), $wpds ['manifest','variants','base','style','api'].
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

$wpds_base    = $wpds['base'];
$wpds_variant = isset( $attributes['variant'] ) ? $attributes['variant'] : 'soft';
$wpds_size    = isset( $attributes['size'] ) ? $attributes['size'] : 'md';
$wpds_name    = isset( $attributes['name'] ) ? $attributes['name'] : '';
$wpds_label   = isset( $attributes['label'] ) ? $attributes['label'] : '';

$wpds_classes  = $wpds['variants']->classes_for( $wpds_base, $wpds_variant );
$wpds_classes .= ' ' . $wpds_base . '--' . sanitize_html_class( $wpds_size );

/*
 * An icon with a label is meaningful and gets an accessible name; an icon without
 * one is decorative and is hidden. An unlabelled img role would be an element that
 * announces itself as an image with nothing to say.
 */
$wpds_attrs = array( 'class' => $wpds_classes );
if ( '' !== $wpds_label ) {
	$wpds_attrs['role']       = 'img';
	$wpds_attrs['aria-label'] = $wpds_label;
} else {
	$wpds_attrs['aria-hidden'] = 'true';
}
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}

$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( $wpds_attrs )
	: 'class="' . esc_attr( $wpds_classes ) . '"';

$wpds_svg = \WPDS\Icons::resolve( $wpds_name );
?>
<span <?php echo $wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core. ?>>
	<?php
	if ( null !== $wpds_svg ) {
		echo $wpds_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- framework-owned trusted SVG constant.
	} else {
		// Unknown name: fall back to the raw value, escaped, so an emoji still works.
		echo esc_html( $wpds_name );
	}
	?>
</span>
