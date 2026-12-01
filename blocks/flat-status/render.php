<?php
/**
 * Flat status badge.
 *
 * @package RentNestCore
 * @var array    $attributes
 * @var WP_Block $block
 */

defined( 'ABSPATH' ) || exit;

$rentnest_core_id = rentnest_core_block_flat_id( $block );
if ( ! $rentnest_core_id ) {
	echo rentnest_core_block_empty(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}
$rentnest_core_view = rentnest_core_flat_view( $rentnest_core_id );
$rentnest_core_size = in_array( $attributes['size'] ?? 'md', [ 'sm', 'md', 'lg' ], true ) ? $attributes['size'] : 'md';
?>
<span <?php echo get_block_wrapper_attributes( [ 'class' => 'fr-status fr-status--' . $rentnest_core_view['status'] . ' fr-status--' . $rentnest_core_size ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<span class="fr-status__dot" aria-hidden="true"></span><?php echo esc_html( ! empty( $attributes['short'] ) ? $rentnest_core_view['short'] : $rentnest_core_view['label'] ); ?>
</span>
