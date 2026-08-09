<?php
/**
 * Feature List — dynamic (server-rendered) frontend markup.
 *
 * DYNAMIC for the same reason Icon is: each row stores an icon NAME, and the SVG is
 * resolved at render time from the filterable registry. Swap an icon through the
 * `wpds/icons` filter and every feature list on the site updates, with nothing
 * re-saved. See docs/STATIC-VS-DYNAMIC.md.
 *
 * Available: $attributes (validated), $wpds ['manifest','variants','base','style','api'].
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

$wpds_base    = $wpds['base'];
$wpds_variant = isset( $attributes['variant'] ) ? $attributes['variant'] : 'default';
$wpds_columns = isset( $attributes['columns'] ) ? $attributes['columns'] : '1';
$wpds_items   = isset( $attributes['items'] ) ? (array) $attributes['items'] : array();

$wpds_classes  = $wpds['variants']->classes_for( $wpds_base, $wpds_variant );
$wpds_classes .= ' ' . $wpds_base . '--' . sanitize_html_class( $wpds_columns );

$wpds_attrs = array( 'class' => $wpds_classes );
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}

$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( $wpds_attrs )
	: 'class="' . esc_attr( $wpds_classes ) . '"';
?>
<ul <?php echo $wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core. ?>>
	<?php
	foreach ( $wpds_items as $wpds_item ) {
		$wpds_item = (array) $wpds_item;
		$wpds_text = isset( $wpds_item['text'] ) ? (string) $wpds_item['text'] : '';
		$wpds_name = isset( $wpds_item['icon'] ) ? (string) $wpds_item['icon'] : 'check';

		if ( '' === $wpds_text ) {
			continue;
		}

		// Composition: this is Icon's markup and Icon's classes, so Icon's CSS styles
		// it — which is why "wpds/icon" is declared in this component's `uses`.
		$wpds_svg = \WPDS\Icons::resolve( $wpds_name );
		?>
		<li class="<?php echo esc_attr( $wpds_base ); ?>__item">
			<span class="wpds-icon wpds-icon--soft wpds-icon--sm" aria-hidden="true">
				<?php
				if ( null !== $wpds_svg ) {
					echo $wpds_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- framework-owned trusted SVG constant.
				} else {
					echo esc_html( $wpds_name );
				}
				?>
			</span>
			<span class="<?php echo esc_attr( $wpds_base ); ?>__text"><?php echo esc_html( $wpds_text ); ?></span>
		</li>
		<?php
	}
	?>
</ul>
