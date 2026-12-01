<?php
/**
 * Photo gallery: featured image first, then the gallery field.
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

$rentnest_core_ids = array_filter( array_map( 'absint', explode( ',', (string) rentnest_core_get( $rentnest_core_id, 'gallery' ) ) ) );
if ( ! empty( $attributes['includeFeatured'] ) && has_post_thumbnail( $rentnest_core_id ) ) {
	array_unshift( $rentnest_core_ids, (int) get_post_thumbnail_id( $rentnest_core_id ) );
}
$rentnest_core_ids   = array_values( array_unique( $rentnest_core_ids ) );
$rentnest_core_total = count( $rentnest_core_ids );
$rentnest_core_max   = max( 1, (int) ( $attributes['max'] ?? 5 ) );
if ( ! $rentnest_core_total ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'fr-gallery fr-gallery--count-' . min( $rentnest_core_total, $rentnest_core_max ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php
	foreach ( array_slice( $rentnest_core_ids, 0, $rentnest_core_max ) as $rentnest_core_i => $rentnest_core_attachment ) :
		$rentnest_core_full = wp_get_attachment_image_url( $rentnest_core_attachment, 'full' );
		?>
		<a class="fr-gallery__item" href="<?php echo esc_url( $rentnest_core_full ? $rentnest_core_full : wp_get_attachment_url( $rentnest_core_attachment ) ); ?>">
			<?php
			echo wp_get_attachment_image(
				$rentnest_core_attachment,
				0 === $rentnest_core_i ? 'large' : 'medium_large',
				false,
				[
					'class'   => 'fr-gallery__img',
					'loading' => 0 === $rentnest_core_i ? 'eager' : 'lazy',
				]
			);
			?>
			<?php if ( $rentnest_core_i === $rentnest_core_max - 1 && $rentnest_core_total > $rentnest_core_max ) : ?>
				<span class="fr-gallery__more">
					<?php
					/* translators: %d: number of photos */
					echo esc_html( sprintf( _n( '+%d photo', '+%d photos', $rentnest_core_total - $rentnest_core_max, 'rentnest-core' ), $rentnest_core_total - $rentnest_core_max ) );
					?>
				</span>
			<?php endif; ?>
		</a>
	<?php endforeach; ?>
</div>
