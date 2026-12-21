<?php
/**
 * The house drawn floor by floor (top floor first) with each flat's live status,
 * rent and key details.
 *
 * @package RentNestCore
 * @var array $attributes
 */

defined( 'ABSPATH' ) || exit;

$rentnest_core_link      = 'anchor' === ( $attributes['linkTo'] ?? 'anchor' );
$rentnest_core_details   = (bool) ( $attributes['showDetails'] ?? true );
$rentnest_core_floors    = rentnest_core_sanitize_floors( $attributes['floors'] ?? [] );
$rentnest_core_flats     = rentnest_core_get_flats( 'DESC', $rentnest_core_floors );
$rentnest_core_available = 0;
$rentnest_core_rows      = [];

foreach ( $rentnest_core_flats as $rentnest_core_flat ) {
	$rentnest_core_id    = $rentnest_core_flat->ID;
	$rentnest_core_view  = rentnest_core_flat_view( $rentnest_core_id );
	$rentnest_core_floor = (int) rentnest_core_get( $rentnest_core_id, 'floor' );
	$rentnest_core_beds  = (int) rentnest_core_get( $rentnest_core_id, 'bedrooms' );
	$rentnest_core_area  = rentnest_core_display( $rentnest_core_id, 'area' );
	$rentnest_core_meta  = [];

	if ( $rentnest_core_beds ) {
		/* translators: %s: number of bedrooms */
		$rentnest_core_meta[] = sprintf( _n( '%s bed', '%s beds', $rentnest_core_beds, 'rentnest-core' ), number_format_i18n( $rentnest_core_beds ) );
	}
	if ( '—' !== $rentnest_core_area ) {
		$rentnest_core_meta[] = $rentnest_core_area;
	}

	$rentnest_core_available += 'available' === $rentnest_core_view['status'] ? 1 : 0;
	$rentnest_core_rows[]     = [
		'floor'  => $rentnest_core_floor,
		'href'   => $rentnest_core_link ? '#floor-' . $rentnest_core_floor : get_permalink( $rentnest_core_id ),
		'title'  => get_the_title( $rentnest_core_id ),
		'view'   => $rentnest_core_view,
		'meta'   => $rentnest_core_meta,
		'rent'   => rentnest_core_display( $rentnest_core_id, 'rent' ),
		'priced' => (float) rentnest_core_get( $rentnest_core_id, 'rent' ) > 0,
	];
}

// Nothing to draw: explain why in the editor preview, print nothing on the site.
if ( ! $rentnest_core_rows ) {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		echo '<p class="frc-empty">' . esc_html(
			$rentnest_core_floors
				? __( 'No published flats on the selected floors. Choose other floors or clear the selection to show every floor.', 'rentnest-core' )
				: __( 'Add a flat under Flats → Add flat to preview this block.', 'rentnest-core' )
		) . '</p>';
	}
	return;
}

$rentnest_core_classes = 'fr-stack' . ( $rentnest_core_details ? ' fr-stack--details' : '' );
?>
<figure <?php echo get_block_wrapper_attributes( [ 'class' => $rentnest_core_classes ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="fr-stack__head">
		<span class="fr-stack__title"><?php esc_html_e( 'Floor by floor', 'rentnest-core' ); ?></span>
		<?php if ( $rentnest_core_rows ) : ?>
			<span class="fr-stack__count<?php echo $rentnest_core_available ? ' fr-stack__count--open' : ''; ?>"><span class="fr-stack__pulse" aria-hidden="true"></span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: flats available now, 2: total flats */
						__( '%1$d of %2$d available', 'rentnest-core' ),
						$rentnest_core_available,
						count( $rentnest_core_rows )
					)
				);
				?>
			</span>
		<?php endif; ?>
	</div>
	<ol class="fr-stack__floors">
		<?php foreach ( $rentnest_core_rows as $rentnest_core_row ) : ?>
			<li class="fr-stack__floor fr-stack__floor--<?php echo esc_attr( $rentnest_core_row['view']['status'] ); ?>">
				<a href="<?php echo esc_url( $rentnest_core_row['href'] ); ?>">
					<span class="fr-stack__num"><?php echo esc_html( rentnest_core_floor_short( $rentnest_core_row['floor'] ) ); ?></span>
					<span class="fr-stack__body">
						<span class="fr-stack__name"><?php echo esc_html( $rentnest_core_row['title'] ); ?></span>
						<?php if ( $rentnest_core_details && $rentnest_core_row['meta'] ) : ?>
							<span class="fr-stack__meta"><?php echo esc_html( implode( ' · ', $rentnest_core_row['meta'] ) ); ?></span>
						<?php endif; ?>
					</span>
					<span class="fr-stack__aside">
						<?php if ( $rentnest_core_details ) : ?>
							<span class="fr-stack__rent">
								<?php
								echo esc_html( $rentnest_core_row['rent'] );
								if ( $rentnest_core_row['priced'] ) {
									echo '<span class="fr-stack__per">' . esc_html__( '/mo', 'rentnest-core' ) . '</span>';
								}
								?>
							</span>
						<?php endif; ?>
						<span class="fr-stack__flat"><span class="fr-stack__dot" aria-hidden="true"></span><?php echo esc_html( $rentnest_core_row['view']['short'] ); ?></span>
					</span>
				</a>
			</li>
		<?php endforeach; ?>
	</ol>
	<div class="fr-stack__base" aria-hidden="true"></div>
	<figcaption class="screen-reader-text"><?php esc_html_e( 'The house, floor by floor, with current availability', 'rentnest-core' ); ?></figcaption>
</figure>
