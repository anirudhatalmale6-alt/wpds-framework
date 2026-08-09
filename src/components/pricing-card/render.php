<?php
/**
 * Pricing Card — dynamic (server-rendered) frontend markup.
 *
 * DYNAMIC because the feature rows store icon NAMES, resolved at render time from
 * the filterable registry — the same reason as Icon and Feature List. Swap an icon
 * and every pricing table on the site updates with nothing re-saved.
 *
 * COMPOSITION: this renders Badge, Feature List, Icon and Button markup, all four
 * declared in `uses`, so their stylesheets load on any page with a pricing card on
 * it even when none of those blocks is present in its own right.
 *
 * Available: $attributes (validated), $wpds ['manifest','variants','base','style','api'].
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

$wpds_base    = $wpds['base'];
$wpds_variant = isset( $attributes['variant'] ) ? $attributes['variant'] : 'default';
$wpds_align   = isset( $attributes['align'] ) ? $attributes['align'] : 'start';

$wpds_plan     = isset( $attributes['planName'] ) ? $attributes['planName'] : '';
$wpds_price    = isset( $attributes['price'] ) ? $attributes['price'] : '';
$wpds_period   = isset( $attributes['period'] ) ? $attributes['period'] : '';
$wpds_badge    = isset( $attributes['badgeText'] ) ? $attributes['badgeText'] : '';
$wpds_features = isset( $attributes['features'] ) ? (array) $attributes['features'] : array();
$wpds_btn_text = isset( $attributes['buttonText'] ) ? $attributes['buttonText'] : '';
$wpds_btn_url  = isset( $attributes['buttonUrl'] ) ? $attributes['buttonUrl'] : '';

$wpds_classes  = $wpds['variants']->classes_for( $wpds_base, $wpds_variant );
$wpds_classes .= ' ' . $wpds_base . '--align-' . sanitize_html_class( $wpds_align );

$wpds_attrs = array( 'class' => $wpds_classes );
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}

$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( $wpds_attrs )
	: 'class="' . esc_attr( $wpds_classes ) . '"';
?>
<article <?php echo $wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core. ?>>
	<div class="<?php echo esc_attr( $wpds_base ); ?>__header">
		<?php if ( $wpds_plan ) : ?>
			<h3 class="<?php echo esc_attr( $wpds_base ); ?>__plan"><?php echo esc_html( $wpds_plan ); ?></h3>
		<?php endif; ?>

		<?php if ( $wpds_badge ) : ?>
			<span class="wpds-badge wpds-badge--primary"><?php echo esc_html( $wpds_badge ); ?></span>
		<?php endif; ?>
	</div>

	<?php if ( $wpds_price ) : ?>
		<p class="<?php echo esc_attr( $wpds_base ); ?>__price">
			<span class="<?php echo esc_attr( $wpds_base ); ?>__amount"><?php echo esc_html( $wpds_price ); ?></span>
			<?php if ( $wpds_period ) : ?>
				<span class="<?php echo esc_attr( $wpds_base ); ?>__period"><?php echo esc_html( $wpds_period ); ?></span>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $wpds_features ) : ?>
		<ul class="wpds-feature-list wpds-feature-list--1">
			<?php
			foreach ( $wpds_features as $wpds_feature ) {
				$wpds_feature = (array) $wpds_feature;
				$wpds_text    = isset( $wpds_feature['text'] ) ? (string) $wpds_feature['text'] : '';
				$wpds_name    = isset( $wpds_feature['icon'] ) ? (string) $wpds_feature['icon'] : 'check';

				if ( '' === $wpds_text ) {
					continue;
				}

				$wpds_svg = \WPDS\Icons::resolve( $wpds_name );
				?>
				<li class="wpds-feature-list__item">
					<span class="wpds-icon wpds-icon--soft wpds-icon--sm" aria-hidden="true">
						<?php
						if ( null !== $wpds_svg ) {
							echo $wpds_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- framework-owned trusted SVG constant.
						} else {
							echo esc_html( $wpds_name );
						}
						?>
					</span>
					<span class="wpds-feature-list__text"><?php echo esc_html( $wpds_text ); ?></span>
				</li>
				<?php
			}
			?>
		</ul>
	<?php endif; ?>

	<?php if ( $wpds_btn_text ) : ?>
		<a class="wpds-button wpds-button--primary wpds-button--md" href="<?php echo esc_url( $wpds_btn_url ); ?>">
			<?php echo esc_html( $wpds_btn_text ); ?>
		</a>
	<?php endif; ?>
</article>
