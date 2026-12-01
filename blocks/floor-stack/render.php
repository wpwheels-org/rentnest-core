<?php
/**
 * The house drawn floor by floor (top floor first) with each flat's live status.
 *
 * @package RentNestCore
 * @var array $attributes
 */

defined( 'ABSPATH' ) || exit;

$rentnest_core_link  = 'anchor' === ( $attributes['linkTo'] ?? 'anchor' );
$rentnest_core_flats = rentnest_core_get_flats( 'DESC' );
?>
<figure <?php echo get_block_wrapper_attributes( [ 'class' => 'fr-stack' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<ol class="fr-stack__floors">
		<?php foreach ( $rentnest_core_flats as $rentnest_core_flat ) : ?>
			<?php
			$rentnest_core_id     = $rentnest_core_flat->ID;
			$rentnest_core_floor  = (int) rentnest_core_get( $rentnest_core_id, 'floor' );
			$rentnest_core_view   = rentnest_core_flat_view( $rentnest_core_id );
			$rentnest_core_href   = $rentnest_core_link ? '#floor-' . $rentnest_core_floor : get_permalink( $rentnest_core_id );
			$rentnest_core_status = $rentnest_core_view['status'];
			?>
			<li class="fr-stack__floor fr-stack__floor--<?php echo esc_attr( $rentnest_core_status ); ?>">
				<a href="<?php echo esc_url( $rentnest_core_href ); ?>">
					<span class="fr-stack__num"><?php echo esc_html( $rentnest_core_floor . 'F' ); ?></span>
					<span class="fr-stack__name"><?php echo esc_html( get_the_title( $rentnest_core_id ) ); ?></span>
					<span class="fr-stack__flat"><?php echo esc_html( $rentnest_core_view['short'] ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ol>
	<div class="fr-stack__base" aria-hidden="true"></div>
	<figcaption class="screen-reader-text"><?php esc_html_e( 'The house, floor by floor, with current availability', 'rentnest-core' ); ?></figcaption>
</figure>
