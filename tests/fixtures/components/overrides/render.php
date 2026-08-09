<?php
/**
 * Fixture: proves the whitelisted-instance-override path end to end.
 *
 * @package WPDS
 */

$wpds_attrs = array( 'class' => $wpds['base'] );
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}
?>
<div <?php echo get_block_wrapper_attributes( $wpds_attrs ); ?>>
<?php
	echo esc_html( isset( $attributes['label'] ) ? $attributes['label'] : '' );
?>
</div>
