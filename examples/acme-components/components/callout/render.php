<?php
/**
 * Callout — dynamic (server-rendered) frontend markup.
 *
 * DYNAMIC for the reason the WPDS decision rule allows: the post stores an icon
 * NAME, and the SVG is resolved at render time from the framework's filterable
 * registry. Replace that icon through `wpds/icons` and every callout already
 * published updates, with no post edited and nothing re-saved. Nothing else here
 * depends on live state.
 *
 * Available: $attributes (validated), $wpds ['manifest','variants','base','style','api'].
 *
 * @package Acme_Components
 */

defined( 'ABSPATH' ) || exit;

$acme_base    = $wpds['base'];
$acme_variant = isset( $attributes['variant'] ) ? $attributes['variant'] : 'default';
$acme_icon    = isset( $attributes['icon'] ) ? $attributes['icon'] : '';
$acme_heading = isset( $attributes['heading'] ) ? $attributes['heading'] : '';
$acme_text    = isset( $attributes['text'] ) ? $attributes['text'] : '';
$acme_btn     = isset( $attributes['buttonText'] ) ? $attributes['buttonText'] : '';
$acme_url     = isset( $attributes['buttonUrl'] ) ? $attributes['buttonUrl'] : '';

$acme_classes = $wpds['variants']->classes_for( $acme_base, $acme_variant );

$acme_attrs = array( 'class' => $acme_classes );
if ( ! empty( $wpds['style'] ) ) {
	$acme_attrs['style'] = $wpds['style'];
}

$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( $acme_attrs )
	: 'class="' . esc_attr( $acme_classes ) . '"';

$wpds_svg = \WPDS\Icons::resolve( $acme_icon );
?>
<div <?php echo $wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core. ?> role="note">
	<?php if ( $acme_icon ) : ?>
		<span class="<?php echo esc_attr( $acme_base ); ?>__icon" aria-hidden="true">
			<?php
			if ( null !== $wpds_svg ) {
				echo $wpds_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- framework-owned trusted SVG constant.
			} else {
				echo esc_html( $acme_icon );
			}
			?>
		</span>
	<?php endif; ?>

	<div class="<?php echo esc_attr( $acme_base ); ?>__body">
		<?php if ( $acme_heading ) : ?>
			<p class="<?php echo esc_attr( $acme_base ); ?>__heading"><?php echo esc_html( $acme_heading ); ?></p>
		<?php endif; ?>

		<?php if ( $acme_text ) : ?>
			<p class="<?php echo esc_attr( $acme_base ); ?>__text"><?php echo esc_html( $acme_text ); ?></p>
		<?php endif; ?>

		<?php if ( $acme_btn ) : ?>
			<a class="wpds-button wpds-button--primary wpds-button--sm" href="<?php echo esc_url( $acme_url ); ?>">
				<?php echo esc_html( $acme_btn ); ?>
			</a>
		<?php endif; ?>
	</div>
</div>
