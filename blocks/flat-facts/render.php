<?php
/**
 * Key facts.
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

$rentnest_core_fields  = rentnest_core_fields();
$rentnest_core_layout  = in_array( $attributes['layout'] ?? 'grid', [ 'grid', 'compact', 'list' ], true ) ? $attributes['layout'] : 'grid';
$rentnest_core_keys    = array_filter( array_map( 'trim', explode( ',', (string) ( $attributes['fields'] ?? '' ) ) ) );
$rentnest_core_icons   = [
	'parking'     => 'parking',
	'water'       => 'water',
	'electricity' => 'bolt',
	'internet'    => 'wifi',
];
$rentnest_core_virtual = [
	'available_from' => __( 'Available date', 'rentnest-core' ),
];

$rentnest_core_rows = [];
foreach ( $rentnest_core_keys as $rentnest_core_key ) {
	if ( ! isset( $rentnest_core_fields[ $rentnest_core_key ] ) && ! isset( $rentnest_core_virtual[ $rentnest_core_key ] ) ) {
		continue;
	}
	$rentnest_core_value = rentnest_core_display( $rentnest_core_id, $rentnest_core_key );
	if ( 'available_from' === $rentnest_core_key ) {
		$rentnest_core_view  = rentnest_core_flat_view( $rentnest_core_id );
		$rentnest_core_value = 'soon' === $rentnest_core_view['status'] ? $rentnest_core_value : ( 'available' === $rentnest_core_view['status'] ? __( 'Now', 'rentnest-core' ) : '—' );
	}
	if ( '' === $rentnest_core_value ) {
		continue;
	}
	$rentnest_core_rows[] = [
		'key'   => $rentnest_core_key,
		'label' => $rentnest_core_virtual[ $rentnest_core_key ] ?? $rentnest_core_fields[ $rentnest_core_key ]['label'],
		'value' => $rentnest_core_value,
	];
}
if ( ! $rentnest_core_rows ) {
	return;
}
?>
<dl <?php echo get_block_wrapper_attributes( [ 'class' => 'fr-facts fr-facts--' . $rentnest_core_layout ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php foreach ( $rentnest_core_rows as $rentnest_core_row ) : ?>
		<div class="<?php echo esc_attr( 'fr-facts__item fr-facts__item--' . $rentnest_core_row['key'] ); ?>">
			<?php
			if ( 'list' === $rentnest_core_layout && isset( $rentnest_core_icons[ $rentnest_core_row['key'] ] ) ) {
				echo rentnest_core_icon( $rentnest_core_icons[ $rentnest_core_row['key'] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
			<div>
				<dt><?php echo esc_html( $rentnest_core_row['label'] ); ?></dt>
				<dd><?php echo esc_html( $rentnest_core_row['value'] ); ?></dd>
			</div>
		</div>
	<?php endforeach; ?>
</dl>
