<?php
/**
 * One flat field.
 *
 * Virtual fields: floor_short (1F), floor_number (1).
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

$rentnest_core_field  = sanitize_key( $attributes['field'] ?? 'floor' );
$rentnest_core_format = $attributes['format'] ?? 'text';
$rentnest_core_prefix = (string) ( $attributes['prefix'] ?? '' );
$rentnest_core_class  = 'fr-field fr-field--' . $rentnest_core_field . ' fr-field--' . $rentnest_core_format;

if ( in_array( $rentnest_core_format, [ 'list', 'chips' ], true ) ) {
	$rentnest_core_items = rentnest_core_get_lines( $rentnest_core_id, $rentnest_core_field );
	if ( ! $rentnest_core_items ) {
		return;
	}
	echo '<ul ' . get_block_wrapper_attributes( [ 'class' => $rentnest_core_class ] ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	foreach ( $rentnest_core_items as $rentnest_core_item ) {
		echo '<li>' . esc_html( $rentnest_core_item ) . '</li>';
	}
	echo '</ul>';
	return;
}

$rentnest_core_value = rentnest_core_display( $rentnest_core_id, $rentnest_core_field );
if ( '' === $rentnest_core_value ) {
	return;
}
$rentnest_core_tag = [
	'heading'   => 'h2',
	'paragraph' => 'p',
	'text'      => 'div',
][ $rentnest_core_format ] ?? 'div';

printf(
	'<%1$s %2$s>%3$s%4$s</%1$s>',
	tag_escape( $rentnest_core_tag ),
	get_block_wrapper_attributes( [ 'class' => $rentnest_core_class ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	$rentnest_core_prefix ? '<span class="fr-field__prefix">' . esc_html( $rentnest_core_prefix ) . '</span> ' : '',
	'paragraph' === $rentnest_core_format ? nl2br( esc_html( $rentnest_core_value ) ) : esc_html( $rentnest_core_value ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
);
