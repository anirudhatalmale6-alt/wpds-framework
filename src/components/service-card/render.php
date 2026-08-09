<?php
/**
 * Service Card — dynamic (server-rendered) frontend markup.
 *
 * Emits semantic, escaped HTML. NO design values are printed here — every visual
 * value comes from tokens in component.css, resolved at paint time. That is why a
 * global token change propagates to every instance without re-saving posts.
 *
 * Available: $attributes (validated), $wpds ['manifest','variants','base','style','api'].
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

$wpds_base    = $wpds['base'];                 // For example: wpds-service-card.
$wpds_variant = isset( $attributes['variant'] ) ? $attributes['variant'] : 'default';
$wpds_align   = isset( $attributes['alignment'] ) ? $attributes['alignment'] : 'start';
$wpds_layout  = isset( $attributes['layout'] ) ? $attributes['layout'] : 'vertical';

$wpds_classes  = $wpds['variants']->classes_for( $wpds_base, $wpds_variant );
$wpds_classes .= ' ' . $wpds_base . '--align-' . sanitize_html_class( $wpds_align );
$wpds_classes .= ' ' . $wpds_base . '--' . sanitize_html_class( $wpds_layout );

/*
 * Whitelisted per-instance token overrides, already sanitised by the Component API.
 * Service Card whitelists none today, so this is an empty string — the plumbing is
 * here because every dynamic component gets it for free, not because this one uses it.
 */
$wpds_attrs = array( 'class' => $wpds_classes );
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}

$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( $wpds_attrs )
	: 'class="' . esc_attr( $wpds_classes ) . '"';

$wpds_icon  = isset( $attributes['icon'] ) ? $attributes['icon'] : '';
$wpds_title = isset( $attributes['title'] ) ? $attributes['title'] : '';
$wpds_desc  = isset( $attributes['description'] ) ? $attributes['description'] : '';
$wpds_btnt  = isset( $attributes['buttonText'] ) ? $attributes['buttonText'] : '';
$wpds_btnu  = isset( $attributes['buttonUrl'] ) ? $attributes['buttonUrl'] : '';
?>
<article <?php echo $wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php
	if ( $wpds_icon ) :
		// DYNAMIC BEHAVIOUR: resolve the icon NAME to inline SVG at render time from the
		// central WPDS icon registry. Unknown names fall back to the raw value (e.g. emoji),
		// safely escaped. This is why Service Card is dynamic — see docstring in class-icons.php.
		$wpds_svg = \WPDS\Icons::resolve( $wpds_icon );
		?>
		<span class="<?php echo esc_attr( $wpds_base ); ?>__icon" aria-hidden="true">
			<?php
			if ( null !== $wpds_svg ) {
				echo $wpds_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- framework-owned trusted SVG constant.
			} else {
				echo esc_html( $wpds_icon );
			}
			?>
		</span>
	<?php endif; ?>

	<?php if ( $wpds_title ) : ?>
		<h3 class="<?php echo esc_attr( $wpds_base ); ?>__title"><?php echo esc_html( $wpds_title ); ?></h3>
	<?php endif; ?>

	<?php if ( $wpds_desc ) : ?>
		<p class="<?php echo esc_attr( $wpds_base ); ?>__desc"><?php echo esc_html( $wpds_desc ); ?></p>
	<?php endif; ?>

	<?php if ( $wpds_btnt ) : ?>
		<a class="wpds-button wpds-button--primary" href="<?php echo esc_url( $wpds_btnu ); ?>">
			<?php echo esc_html( $wpds_btnt ); ?>
		</a>
	<?php endif; ?>
</article>
