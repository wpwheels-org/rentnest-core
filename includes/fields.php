<?php
/**
 * Field definitions: the single source of truth for flat meta.
 * Meta registration, the meta box, sanitising and the blocks all read from here.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a string is a real calendar date in Y-m-d form.
 *
 * The format check alone would accept dates such as 2027-99-99.
 *
 * @param string $value Date string.
 * @return bool
 */
function rentnest_core_is_date( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
		return false;
	}
	return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
}

/**
 * Meta box sections.
 *
 * @return array<string,string>
 */
function rentnest_core_sections() {
	return [
		'availability' => __( 'Listing & availability', 'rentnest-core' ),
		'rent'         => __( 'Rent & deposit', 'rentnest-core' ),
		'layout'       => __( 'Layout & specs', 'rentnest-core' ),
		'utilities'    => __( 'Utilities & facilities', 'rentnest-core' ),
		'rules'        => __( 'House rules & conditions', 'rentnest-core' ),
		'media'        => __( 'Photo gallery', 'rentnest-core' ),
	];
}

/**
 * Generated name for a floor number (used for new floors and as a fallback).
 *
 * @param int $floor Floor number. 0 is the ground floor, negatives are basements.
 * @return string
 */
function rentnest_core_default_floor_label( $floor ) {
	$floor = (int) $floor;
	$named = [
		0 => __( 'Ground floor', 'rentnest-core' ),
		1 => __( 'First floor', 'rentnest-core' ),
		2 => __( 'Second floor', 'rentnest-core' ),
		3 => __( 'Third floor', 'rentnest-core' ),
		4 => __( 'Fourth floor', 'rentnest-core' ),
		5 => __( 'Fifth floor', 'rentnest-core' ),
	];
	if ( isset( $named[ $floor ] ) ) {
		return $named[ $floor ];
	}
	if ( $floor < 0 ) {
		/* translators: %d: basement level, e.g. 1 */
		return sprintf( __( 'Basement %d', 'rentnest-core' ), abs( $floor ) );
	}
	/* translators: %d: floor number */
	return sprintf( __( 'Floor %d', 'rentnest-core' ), $floor );
}

/**
 * Compact floor marker: 1F, 2F… G for the ground floor, B1 for basements.
 *
 * @param int $floor Floor number.
 * @return string
 */
function rentnest_core_floor_short( $floor ) {
	$floor = (int) $floor;
	if ( 0 === $floor ) {
		return _x( 'G', 'ground floor marker', 'rentnest-core' );
	}
	if ( $floor < 0 ) {
		/* translators: %d: basement level */
		return sprintf( _x( 'B%d', 'basement marker', 'rentnest-core' ), abs( $floor ) );
	}
	/* translators: %d: floor number */
	return sprintf( _x( '%dF', 'floor marker', 'rentnest-core' ), $floor );
}

/**
 * Floors that published flats actually use, lowest first, without duplicates.
 *
 * Read live from flat meta, so a new floor appears as soon as a flat on it is published.
 *
 * @return array<int,array{value:int,label:string,count:int}>
 */
function rentnest_core_used_floors() {
	$ids = get_posts(
		[
			'post_type'      => 'flat',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]
	);
	if ( ! $ids ) {
		return [];
	}
	update_meta_cache( 'post', $ids );

	$counts = [];
	foreach ( $ids as $id ) {
		$raw = get_post_meta( $id, rentnest_core_meta_key( 'floor' ), true );
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			continue;
		}
		$floor            = (int) $raw;
		$counts[ $floor ] = ( $counts[ $floor ] ?? 0 ) + 1;
	}
	ksort( $counts, SORT_NUMERIC );

	$floors = [];
	foreach ( $counts as $floor => $count ) {
		$floors[] = [
			'value' => (int) $floor,
			'label' => rentnest_core_floor_label( $floor ),
			'count' => $count,
		];
	}
	return $floors;
}

/**
 * Normalise a floors attribute to a sorted list of unique integers.
 *
 * @param mixed $floors Raw attribute value.
 * @return int[]
 */
function rentnest_core_sanitize_floors( $floors ) {
	if ( ! is_array( $floors ) ) {
		return [];
	}
	$clean = [];
	foreach ( $floors as $floor ) {
		if ( is_numeric( $floor ) ) {
			$clean[ (int) $floor ] = (int) $floor;
		}
	}
	ksort( $clean, SORT_NUMERIC );
	return array_values( $clean );
}

/**
 * All flat fields. Keys are stored as post meta with the `fr_` prefix.
 *
 * Types: text, textarea, lines (one item per line), int, number, date, select, gallery.
 *
 * @return array<string,array>
 */
function rentnest_core_fields() {
	static $fields = null;
	if ( null !== $fields ) {
		return $fields;
	}

	$fields = [
		// Listing & availability.
		'floor'          => [
			// Not edited here: set from the Floor taxonomy (see includes/floors.php) and
			// kept as a number so ordering, #floor-N anchors and blocks stay fast and simple.
			'section' => 'availability',
			'label'   => __( 'Floor', 'rentnest-core' ),
			'type'    => 'int',
			'default' => 1,
			'cast'    => 'integer',
			'derived' => true,
		],
		'status'         => [
			'section' => 'availability',
			'label'   => __( 'Availability status', 'rentnest-core' ),
			'type'    => 'select',
			'options' => wp_list_pluck( rentnest_core_statuses(), 'admin' ),
			'default' => 'available',
			'help'    => __( 'Controls the public label and the booking button. Changing it never ends a tenancy.', 'rentnest-core' ),
		],
		'available_from' => [
			'section'   => 'availability',
			'label'     => __( 'Available from', 'rentnest-core' ),
			'type'      => 'date',
			'default'   => '',
			'help'      => __( 'Required for “Available soon”. Set it after the current tenant’s expected move-out date.', 'rentnest-core' ),
			'show_when' => [ 'soon' ],
		],
		'reserved_mode'  => [
			'section'   => 'availability',
			'label'     => __( 'While reserved, visitors can…', 'rentnest-core' ),
			'type'      => 'select',
			'options'   => [
				'interest' => __( 'Register interest (waiting list)', 'rentnest-core' ),
				'disabled' => __( 'Nothing – button disabled', 'rentnest-core' ),
			],
			'default'   => 'interest',
			'show_when' => [ 'reserved' ],
		],
		'intro'          => [
			'section' => 'availability',
			'label'   => __( 'Short intro (home slider)', 'rentnest-core' ),
			'type'    => 'textarea',
			'default' => '',
			'help'    => __( 'One or two sentences shown on the full-screen floor slide.', 'rentnest-core' ),
		],

		// Rent.
		'rent'           => [
			'section' => 'rent',
			'label'   => __( 'Monthly rent', 'rentnest-core' ),
			'type'    => 'number',
			'default' => 0,
			'cast'    => 'number',
		],
		'deposit'        => [
			'section' => 'rent',
			'label'   => __( 'Security deposit', 'rentnest-core' ),
			'type'    => 'number',
			'default' => 0,
			'cast'    => 'number',
			'help'    => __( 'Leave 0 if no deposit applies.', 'rentnest-core' ),
		],
		'currency'       => [
			'section' => 'rent',
			'label'   => __( 'Currency label', 'rentnest-core' ),
			'type'    => 'text',
			'default' => '',
			'help'    => __( 'Shown before amounts, e.g. NPR, USD, €.', 'rentnest-core' ),
		],

		// Layout.
		'bedrooms'       => [
			'section' => 'layout',
			'label'   => __( 'Bedrooms', 'rentnest-core' ),
			'type'    => 'int',
			'default' => 0,
			'cast'    => 'integer',
		],
		'bathrooms'      => [
			'section' => 'layout',
			'label'   => __( 'Bathrooms', 'rentnest-core' ),
			'type'    => 'int',
			'default' => 0,
			'cast'    => 'integer',
		],
		'area'           => [
			'section' => 'layout',
			'label'   => __( 'Floor area', 'rentnest-core' ),
			'type'    => 'number',
			'default' => 0,
			'cast'    => 'number',
		],
		'area_unit'      => [
			'section' => 'layout',
			'label'   => __( 'Area unit', 'rentnest-core' ),
			'type'    => 'select',
			'options' => [
				'sq ft' => 'sq ft',
				'm²'    => 'm²',
			],
			'default' => 'sq ft',
		],
		'kitchen_living' => [
			'section' => 'layout',
			'label'   => __( 'Kitchen & living room', 'rentnest-core' ),
			'type'    => 'text',
			'default' => '',
		],
		'furnishing'     => [
			'section' => 'layout',
			'label'   => __( 'Furnishing', 'rentnest-core' ),
			'type'    => 'select',
			'options' => [
				'unfurnished' => __( 'Unfurnished', 'rentnest-core' ),
				'semi'        => __( 'Semi-furnished', 'rentnest-core' ),
				'furnished'   => __( 'Furnished', 'rentnest-core' ),
			],
			'default' => 'unfurnished',
		],

		// Utilities.
		'parking'        => [
			'section' => 'utilities',
			'label'   => __( 'Parking', 'rentnest-core' ),
			'type'    => 'text',
			'default' => '',
		],
		'water'          => [
			'section' => 'utilities',
			'label'   => __( 'Water supply', 'rentnest-core' ),
			'type'    => 'text',
			'default' => '',
		],
		'electricity'    => [
			'section' => 'utilities',
			'label'   => __( 'Electricity', 'rentnest-core' ),
			'type'    => 'text',
			'default' => '',
		],
		'internet'       => [
			'section' => 'utilities',
			'label'   => __( 'Internet', 'rentnest-core' ),
			'type'    => 'text',
			'default' => '',
		],
		'facilities'     => [
			'section' => 'utilities',
			'label'   => __( 'Facility tags', 'rentnest-core' ),
			'type'    => 'lines',
			'default' => '',
			'help'    => __( 'One per line, e.g. Balcony, Terrace access.', 'rentnest-core' ),
		],

		// Rules.
		'house_rules'    => [
			'section' => 'rules',
			'label'   => __( 'House rules & rental conditions', 'rentnest-core' ),
			'type'    => 'lines',
			'default' => '',
			'help'    => __( 'One rule per line.', 'rentnest-core' ),
		],
		'max_occupants'  => [
			'section' => 'rules',
			'label'   => __( 'Maximum occupants', 'rentnest-core' ),
			'type'    => 'int',
			'default' => 0,
			'cast'    => 'integer',
		],

		// Media.
		'gallery'        => [
			'section' => 'media',
			'label'   => __( 'Gallery images', 'rentnest-core' ),
			'type'    => 'gallery',
			'default' => '',
			'help'    => __( 'The featured image is the full-screen slide background; these appear on the detail page.', 'rentnest-core' ),
		],
	];

	/**
	 * Filter the flat field definitions.
	 *
	 * @param array $fields Field definitions.
	 */
	$fields = apply_filters( 'rentnest_core_fields', $fields );
	return $fields;
}

/**
 * Meta key for a field.
 *
 * @param string $key Field key.
 * @return string
 */
function rentnest_core_meta_key( $key ) {
	return 'fr_' . $key;
}

/**
 * REST/meta type for a field.
 *
 * @param array $field Field definition.
 * @return string
 */
function rentnest_core_meta_type( array $field ) {
	if ( isset( $field['cast'] ) ) {
		return $field['cast'];
	}
	return 'string';
}

/**
 * Sanitise one field value according to its definition.
 *
 * @param mixed $value Raw value.
 * @param array $field Field definition.
 * @return mixed
 */
function rentnest_core_sanitize_field( $value, array $field ) {
	switch ( $field['type'] ) {
		case 'int':
			return max( 0, (int) $value );
		case 'number':
			return max( 0, round( (float) $value, 2 ) );
		case 'date':
			$value = sanitize_text_field( (string) $value );
			return rentnest_core_is_date( $value ) ? $value : '';
		case 'select':
			$value = sanitize_text_field( (string) $value );
			$keys  = array_map( 'strval', array_keys( $field['options'] ) );
			if ( ! in_array( $value, $keys, true ) ) {
				$value = (string) $field['default'];
			}
			return ( isset( $field['cast'] ) && 'integer' === $field['cast'] ) ? (int) $value : $value;
		case 'gallery':
			$ids = array_filter( array_map( 'absint', explode( ',', (string) $value ) ) );
			return implode( ',', array_unique( $ids ) );
		case 'textarea':
		case 'lines':
			return sanitize_textarea_field( (string) $value );
		default:
			return sanitize_text_field( (string) $value );
	}
}

/**
 * Get a field value for a flat, falling back to the default.
 *
 * @param int    $post_id Flat ID.
 * @param string $key     Field key.
 * @return mixed
 */
function rentnest_core_get( $post_id, $key ) {
	$fields = rentnest_core_fields();
	if ( ! isset( $fields[ $key ] ) ) {
		return '';
	}
	$value = get_post_meta( $post_id, rentnest_core_meta_key( $key ), true );
	if ( '' === $value || null === $value || false === $value ) {
		return 'floor' === $key ? rentnest_core_default_floor_number() : $fields[ $key ]['default'];
	}
	return $value;
}

/**
 * Split a "lines" field into an array.
 *
 * @param int    $post_id Flat ID.
 * @param string $key     Field key.
 * @return string[]
 */
function rentnest_core_get_lines( $post_id, $key ) {
	$raw = (string) rentnest_core_get( $post_id, $key );
	return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ) );
}

/**
 * Human-readable value for display.
 *
 * Extra virtual keys: floor_short (1F), floor_number (1).
 *
 * @param int    $post_id Flat ID.
 * @param string $key     Field key.
 * @return string
 */
function rentnest_core_display( $post_id, $key ) {
	switch ( $key ) {
		case 'floor_short':
			return rentnest_core_floor_short( (int) rentnest_core_get( $post_id, 'floor' ) );
		case 'floor_number':
			return (string) (int) rentnest_core_get( $post_id, 'floor' );
		case 'floor':
			return rentnest_core_floor_label( (int) rentnest_core_get( $post_id, 'floor' ) );
		case 'rent':
		case 'deposit':
			$amount = (float) rentnest_core_get( $post_id, $key );
			if ( ! $amount ) {
				return 'deposit' === $key ? __( 'None', 'rentnest-core' ) : __( 'On request', 'rentnest-core' );
			}
			$currency = trim( (string) rentnest_core_get( $post_id, 'currency' ) );
			return trim( $currency . ' ' . number_format_i18n( $amount ) );
		case 'area':
			$area = (float) rentnest_core_get( $post_id, 'area' );
			return $area ? number_format_i18n( $area ) . ' ' . rentnest_core_get( $post_id, 'area_unit' ) : '—';
		case 'available_from':
			$date = rentnest_core_get( $post_id, 'available_from' );
			return $date ? date_i18n( get_option( 'date_format' ), strtotime( $date ) ) : '';
	}

	$fields = rentnest_core_fields();
	if ( ! isset( $fields[ $key ] ) ) {
		return '';
	}
	$field = $fields[ $key ];
	$value = rentnest_core_get( $post_id, $key );

	if ( 'select' === $field['type'] ) {
		return isset( $field['options'][ $value ] ) ? (string) $field['options'][ $value ] : '';
	}
	if ( in_array( $field['type'], [ 'int', 'number' ], true ) ) {
		return (float) $value ? number_format_i18n( (float) $value ) : '—';
	}
	return (string) $value;
}
