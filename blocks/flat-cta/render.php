<?php
/**
 * Booking button driven by the stored status.
 * Disabled states render a real disabled <button>; the server also rejects requests (see inquiries.php).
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
$rentnest_core_view    = rentnest_core_flat_view( $rentnest_core_id );
$rentnest_core_link    = get_permalink( $rentnest_core_id );
$rentnest_core_hint_id = 'fr-hint-' . $rentnest_core_id . '-' . wp_unique_id();
$rentnest_core_kind    = 'book' === $rentnest_core_view['action'] ? 'primary' : ( $rentnest_core_view['enabled'] ? 'secondary' : 'disabled' );
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'fr-cta' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="fr-cta__buttons">
		<?php if ( $rentnest_core_view['enabled'] ) : ?>
			<a class="<?php echo esc_attr( sprintf( 'fr-btn fr-btn--%1$s', $rentnest_core_kind ) ); ?>" href="<?php echo esc_url( $rentnest_core_link . '#inquiry' ); ?>"
				<?php echo ! empty( $attributes['showHint'] ) ? 'aria-describedby="' . esc_attr( $rentnest_core_hint_id ) . '"' : ''; ?>>
				<?php echo esc_html( $rentnest_core_view['button'] ); ?>
				<span class="screen-reader-text">
					<?php
					/* translators: %s: flat name */
					echo esc_html( sprintf( __( 'for %s', 'rentnest-core' ), get_the_title( $rentnest_core_id ) ) );
					?>
				</span>
			</a>
		<?php else : ?>
			<button type="button" class="fr-btn fr-btn--disabled" disabled aria-describedby="<?php echo esc_attr( $rentnest_core_hint_id ); ?>">
				<?php echo esc_html( $rentnest_core_view['button'] ); ?>
			</button>
		<?php endif; ?>

		<?php if ( ! empty( $attributes['showDetails'] ) && ! is_singular( 'flat' ) ) : ?>
			<a class="fr-btn fr-btn--ghost" href="<?php echo esc_url( $rentnest_core_link ); ?>">
				<?php echo esc_html( $attributes['detailsLabel'] ? $attributes['detailsLabel'] : __( 'View flat', 'rentnest-core' ) ); ?>
				<span class="screen-reader-text"><?php echo esc_html( get_the_title( $rentnest_core_id ) ); ?></span>
			</a>
		<?php endif; ?>
	</div>
	<?php if ( ! empty( $attributes['showHint'] ) || ! $rentnest_core_view['enabled'] ) : ?>
		<p class="fr-cta__hint<?php echo empty( $attributes['showHint'] ) ? ' screen-reader-text' : ''; ?>" id="<?php echo esc_attr( $rentnest_core_hint_id ); ?>"><?php echo esc_html( $rentnest_core_view['hint'] ); ?></p>
	<?php endif; ?>
</div>
