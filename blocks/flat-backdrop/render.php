<?php
/**
 * Full-screen slide backdrop: featured image (or filtered fallback) plus an
 * outlined floor number. The data attributes are consumed by the theme slider.
 *
 * @package RentNestCore
 * @var array    $attributes
 * @var WP_Block $block
 */

defined( 'ABSPATH' ) || exit;

$rentnest_core_id    = rentnest_core_block_flat_id( $block );
$rentnest_core_floor = $rentnest_core_id ? (int) rentnest_core_get( $rentnest_core_id, 'floor' ) : 1;
$rentnest_core_image = $rentnest_core_id ? get_the_post_thumbnail_url( $rentnest_core_id, 'full' ) : false;
/* translators: %s: floor number, e.g. 1F */
$rentnest_core_label = sprintf( __( 'Flat %s', 'rentnest-core' ), rentnest_core_floor_short( $rentnest_core_floor ) );

// The id is the target of the #floor-N links in the header menu, hero button and floor stack.
$rentnest_core_attrs = [
	'id'                  => 'floor-' . $rentnest_core_floor,
	'class'               => 'fr-backdrop',
	'data-fr-slide-label' => $rentnest_core_label,
	'data-fr-slide-name'  => $rentnest_core_id ? get_the_title( $rentnest_core_id ) : '',
];

echo '<div ' . get_block_wrapper_attributes( $rentnest_core_attrs ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo '<div class="fr-backdrop__media">';

if ( $rentnest_core_image ) {
	echo wp_get_attachment_image(
		get_post_thumbnail_id( $rentnest_core_id ),
		'full',
		false,
		[
			'class'    => 'fr-backdrop__img',
			'loading'  => 'eager' === ( $attributes['loading'] ?? '' ) ? 'eager' : 'lazy',
			'decoding' => 'async',
			'alt'      => '',
		]
	);
} else {
	$rentnest_core_fallback = apply_filters( 'rentnest_core_backdrop_fallback', '', $rentnest_core_floor );
	if ( $rentnest_core_fallback ) {
		printf(
			'<img class="fr-backdrop__img" src="%s" alt="" loading="lazy" decoding="async">',
			esc_url( $rentnest_core_fallback )
		);
	}
}

echo '<span class="fr-backdrop__shade" aria-hidden="true"></span>';
echo '</div>';

if ( ! empty( $attributes['showNumber'] ) ) {
	printf( '<span class="fr-backdrop__num">%s</span>', esc_html( rentnest_core_floor_short( $rentnest_core_floor ) ) );
}

echo '</div>';
