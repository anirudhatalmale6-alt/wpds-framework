<?php
/**
 * FAQ — dynamic (server-rendered) frontend markup.
 *
 * DYNAMIC because the chevron is an icon NAME resolved at render time from the
 * filterable registry, exactly as in Icon and Feature List.
 *
 * The disclosure is native <details>/<summary>: keyboard accessible, correctly
 * announced, and functional with no JavaScript at all.
 *
 * Available: $attributes (validated), $wpds ['manifest','variants','base','style','api'].
 *
 * @package WPDS
 */

defined( 'ABSPATH' ) || exit;

$wpds_base    = $wpds['base'];
$wpds_variant = isset( $attributes['variant'] ) ? $attributes['variant'] : 'default';
$wpds_items   = isset( $attributes['items'] ) ? (array) $attributes['items'] : array();

$wpds_classes = $wpds['variants']->classes_for( $wpds_base, $wpds_variant );

$wpds_attrs = array( 'class' => $wpds_classes );
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}

$wpds_wrapper = function_exists( 'get_block_wrapper_attributes' )
	? get_block_wrapper_attributes( $wpds_attrs )
	: 'class="' . esc_attr( $wpds_classes ) . '"';

$wpds_svg = \WPDS\Icons::resolve( 'chevron' );
?>
<div <?php echo $wpds_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core. ?>>
	<?php
	foreach ( $wpds_items as $wpds_item ) {
		$wpds_item     = (array) $wpds_item;
		$wpds_question = isset( $wpds_item['question'] ) ? (string) $wpds_item['question'] : '';
		$wpds_answer   = isset( $wpds_item['answer'] ) ? (string) $wpds_item['answer'] : '';

		if ( '' === $wpds_question ) {
			continue;
		}
		?>
		<details class="<?php echo esc_attr( $wpds_base ); ?>__item">
			<summary class="<?php echo esc_attr( $wpds_base ); ?>__question">
				<span><?php echo esc_html( $wpds_question ); ?></span>
				<span class="wpds-icon wpds-icon--default wpds-icon--sm" aria-hidden="true">
					<?php
					if ( null !== $wpds_svg ) {
						echo $wpds_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- framework-owned trusted SVG constant.
					}
					?>
				</span>
			</summary>
			<p class="<?php echo esc_attr( $wpds_base ); ?>__answer"><?php echo esc_html( $wpds_answer ); ?></p>
		</details>
		<?php
	}
	?>
</div>
