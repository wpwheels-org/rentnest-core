<?php
/**
 * Site logo with an optional transparent-background version.
 *
 * In "auto" both images are printed and the theme CSS shows the one that suits the
 * header: the site logo over dark slides, the transparent logo everywhere else.
 * A missing image falls back to the other one, then to the WordPress site logo, then
 * to the site title.
 *
 * @package RentNestCore
 * @var array    $attributes
 * @var WP_Block $block
 */

defined( 'ABSPATH' ) || exit;

$rentnest_core_logo        = absint( $attributes['logoId'] ?? 0 );
$rentnest_core_transparent = absint( $attributes['transparentLogoId'] ?? 0 );
$rentnest_core_display     = $attributes['display'] ?? 'auto';
$rentnest_core_width       = absint( $attributes['width'] ?? 0 );
$rentnest_core_width       = $rentnest_core_width ? min( 600, max( 20, $rentnest_core_width ) ) : 140;

// Ignore images that were deleted from the media library. ID 0 would mean the current post, so never look it up.
$rentnest_core_usable = static function ( $id ) {
	return $id && wp_get_attachment_image_url( $id, 'full' ) ? $id : 0;
};
$rentnest_core_logo   = $rentnest_core_usable( $rentnest_core_logo );
if ( ! $rentnest_core_logo ) {
	$rentnest_core_logo = $rentnest_core_usable( absint( get_option( 'site_logo' ) ) );
}
$rentnest_core_transparent = $rentnest_core_usable( $rentnest_core_transparent );

if ( 'logo' === $rentnest_core_display ) {
	$rentnest_core_images = [ 'default' => $rentnest_core_logo ? $rentnest_core_logo : $rentnest_core_transparent ];
} elseif ( 'transparent' === $rentnest_core_display ) {
	$rentnest_core_images = [ 'transparent' => $rentnest_core_transparent ? $rentnest_core_transparent : $rentnest_core_logo ];
} else {
	$rentnest_core_images = [
		'default'     => $rentnest_core_logo,
		'transparent' => $rentnest_core_transparent,
	];
}
$rentnest_core_images = array_filter( $rentnest_core_images );

if ( ! $rentnest_core_images ) {
	printf(
		'<div %1$s>%2$s</div>',
		get_block_wrapper_attributes( [ 'class' => 'fr-sitelogo fr-sitelogo--text' ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		do_blocks( '<!-- wp:site-title {"level":0} /-->' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core block output.
	);
	return;
}

$rentnest_core_class = 'fr-sitelogo fr-sitelogo--' . ( count( $rentnest_core_images ) > 1 ? 'dual' : key( $rentnest_core_images ) );

echo '<div ' . get_block_wrapper_attributes( [ 'class' => $rentnest_core_class ] ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
printf(
	'<a href="%1$s" rel="home"%2$s>',
	esc_url( home_url( '/' ) ),
	is_front_page() && ! is_paged() ? ' aria-current="page"' : ''
);
foreach ( $rentnest_core_images as $rentnest_core_version => $rentnest_core_image ) {
	// The image is the link's only content, so its alt text always names the site.
	echo wp_get_attachment_image(
		$rentnest_core_image,
		'full',
		false,
		[
			'class'         => 'fr-sitelogo__img fr-sitelogo__img--' . $rentnest_core_version,
			'alt'           => get_bloginfo( 'name', 'display' ),
			'sizes'         => $rentnest_core_width . 'px',
			'style'         => 'width:' . $rentnest_core_width . 'px;height:auto',
			'loading'       => 'eager',
			'fetchpriority' => 'auto', // Leave high priority to the hero photo.
			'decoding'      => 'async',
		]
	);
}
echo '</a></div>';
