<?php
/**
 * Availability statuses and the public view derived from them.
 *
 * Both the blocks (frontend) and the inquiry handler (backend validation) use
 * rentnest_core_flat_view(), so the button a visitor sees and the request the
 * server accepts can never disagree.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Status definitions.
 *
 * Action: book | inquire | interest | none
 *
 * @return array<string,array>
 */
function rentnest_core_statuses() {
	return [
		'available'   => [
			'admin'  => __( 'Available – vacant and ready', 'rentnest-core' ),
			'label'  => __( 'Available now', 'rentnest-core' ),
			'short'  => __( 'Available', 'rentnest-core' ),
			'button' => __( 'Book now', 'rentnest-core' ),
			'action' => 'book',
			'hint'   => __( 'Vacant and ready for immediate move-in.', 'rentnest-core' ),
		],
		'occupied'    => [
			'admin'  => __( 'Occupied – active tenancy', 'rentnest-core' ),
			'label'  => __( 'Currently occupied', 'rentnest-core' ),
			'short'  => __( 'Occupied', 'rentnest-core' ),
			'button' => __( 'Unavailable', 'rentnest-core' ),
			'action' => 'none',
			'hint'   => __( 'Let under an active agreement. Photos and details stay visible.', 'rentnest-core' ),
		],
		'soon'        => [
			'admin'  => __( 'Available soon – tenant leaving', 'rentnest-core' ),
			/* translators: %s: date */
			'label'  => __( 'Available from %s', 'rentnest-core' ),
			/* translators: %s: date */
			'short'  => __( 'From %s', 'rentnest-core' ),
			'button' => __( 'Inquire now', 'rentnest-core' ),
			'action' => 'inquire',
			'hint'   => __( 'Not vacant yet. Register for a move-in on or after this date.', 'rentnest-core' ),
		],
		'reserved'    => [
			'admin'  => __( 'Reserved – booking pending', 'rentnest-core' ),
			'label'  => __( 'Reservation pending', 'rentnest-core' ),
			'short'  => __( 'Pending', 'rentnest-core' ),
			'button' => __( 'Register interest', 'rentnest-core' ),
			'action' => 'interest',
			'hint'   => __( 'An application is under review. You can join the waiting list.', 'rentnest-core' ),
		],
		'maintenance' => [
			'admin'  => __( 'Under maintenance', 'rentnest-core' ),
			'label'  => __( 'Temporarily unavailable', 'rentnest-core' ),
			'short'  => __( 'Maintenance', 'rentnest-core' ),
			'button' => __( 'Unavailable', 'rentnest-core' ),
			'action' => 'none',
			'hint'   => __( 'Closed for maintenance. Please check back soon.', 'rentnest-core' ),
		],
	];
}

/**
 * Everything the frontend needs to show a flat.
 *
 * @param int $post_id Flat ID.
 * @return array<string,mixed>
 */
function rentnest_core_flat_view( $post_id ) {
	$statuses = rentnest_core_statuses();
	$status   = get_post_meta( $post_id, rentnest_core_meta_key( 'status' ), true );
	if ( ! isset( $statuses[ $status ] ) ) {
		$status = 'available';
	}
	$def      = $statuses[ $status ];
	$min_date = current_time( 'Y-m-d' );
	$label    = $def['label'];
	$short    = $def['short'];
	$action   = $def['action'];

	if ( 'soon' === $status ) {
		$from = get_post_meta( $post_id, rentnest_core_meta_key( 'available_from' ), true );
		if ( $from ) {
			$label    = sprintf( $label, date_i18n( get_option( 'date_format' ), strtotime( $from ) ) );
			$short    = sprintf( $short, date_i18n( 'j M', strtotime( $from ) ) );
			$min_date = max( $min_date, $from );
		} else {
			$label = __( 'Available soon', 'rentnest-core' );
			$short = __( 'Soon', 'rentnest-core' );
		}
	}

	if ( 'reserved' === $status && 'disabled' === get_post_meta( $post_id, rentnest_core_meta_key( 'reserved_mode' ), true ) ) {
		$action = 'none';
	}

	$view = [
		'status'   => $status,
		'label'    => $label,
		'short'    => $short,
		'button'   => $def['button'],
		'action'   => $action,
		'enabled'  => 'none' !== $action,
		'hint'     => $def['hint'],
		'min_date' => $min_date,
	];

	/**
	 * Filter the public availability view of a flat.
	 *
	 * Legacy hook name kept for theme and site integrations.
	 *
	 * @param array $view    View data.
	 * @param int   $post_id Flat ID.
	 */
	return apply_filters( 'frc_flat_view', $view, $post_id );
}

/**
 * Backward-compatible wrapper used by the RentNest theme.
 *
 * @param int $post_id Flat ID.
 * @return array<string,mixed>
 */
function frc_flat_view( $post_id ) {
	return rentnest_core_flat_view( $post_id );
}

/**
 * Append an entry to a flat's availability change log.
 *
 * @param int    $post_id Flat ID.
 * @param string $from    Previous status.
 * @param string $to      New status.
 * @return void
 */
function rentnest_core_log_status_change( $post_id, $from, $to ) {
	$log = get_post_meta( $post_id, '_fr_status_log', true );
	$log = is_array( $log ) ? $log : [];
	array_unshift(
		$log,
		[
			'from' => $from,
			'to'   => $to,
			'user' => get_current_user_id(),
			'time' => time(),
		]
	);
	update_post_meta( $post_id, '_fr_status_log', array_slice( $log, 0, 50 ) );
}
