<?php
/**
 * Personal data: export and erase inquiries through Tools → Export / Erase Personal Data.
 *
 * Inquiries are matched by the applicant's email address.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'wp_privacy_personal_data_exporters', 'rentnest_core_register_privacy_exporter' );
add_filter( 'wp_privacy_personal_data_erasers', 'rentnest_core_register_privacy_eraser' );
add_action( 'admin_init', 'rentnest_core_privacy_policy_text' );

/**
 * Number of inquiries handled per exporter/eraser page.
 */
const RENTNEST_CORE_PRIVACY_PAGE = 50;

/**
 * Register the inquiry exporter.
 *
 * @param array $exporters Exporters.
 * @return array
 */
function rentnest_core_register_privacy_exporter( $exporters ) {
	$exporters['rentnest-core-inquiries'] = [
		'exporter_friendly_name' => __( 'Flat inquiries', 'rentnest-core' ),
		'callback'               => 'rentnest_core_privacy_export',
	];
	return $exporters;
}

/**
 * Register the inquiry eraser.
 *
 * @param array $erasers Erasers.
 * @return array
 */
function rentnest_core_register_privacy_eraser( $erasers ) {
	$erasers['rentnest-core-inquiries'] = [
		'eraser_friendly_name' => __( 'Flat inquiries', 'rentnest-core' ),
		'callback'             => 'rentnest_core_privacy_erase',
	];
	return $erasers;
}

/**
 * Inquiry IDs sent from an email address.
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1.
 * @return int[]
 */
function rentnest_core_privacy_inquiries( $email, $page ) {
	if ( ! is_email( $email ) ) {
		return [];
	}
	return get_posts(
		[
			'post_type'        => 'flat_inquiry',
			'post_status'      => 'any',
			'fields'           => 'ids',
			'posts_per_page'   => RENTNEST_CORE_PRIVACY_PAGE,
			'paged'            => max( 1, (int) $page ),
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'meta_key'         => 'fr_inq_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only runs for a personal data export or erase request.
			'meta_value'       => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		]
	);
}

/**
 * Export inquiries for an email address.
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1.
 * @return array{data:array,done:bool}
 */
function rentnest_core_privacy_export( $email, $page = 1 ) {
	$ids    = rentnest_core_privacy_inquiries( $email, $page );
	$labels = [
		'fr_inq_name'       => __( 'Name', 'rentnest-core' ),
		'fr_inq_phone'      => __( 'Phone', 'rentnest-core' ),
		'fr_inq_email'      => __( 'Email', 'rentnest-core' ),
		'fr_inq_move_in'    => __( 'Preferred move-in', 'rentnest-core' ),
		'fr_inq_occupants'  => __( 'Occupants', 'rentnest-core' ),
		'fr_inq_employment' => __( 'Employment / details', 'rentnest-core' ),
		'fr_inq_message'    => __( 'Message', 'rentnest-core' ),
	];

	$items = [];
	foreach ( $ids as $id ) {
		$flat_id = (int) get_post_meta( $id, 'fr_inq_flat', true );
		$data    = [
			[
				'name'  => __( 'Flat', 'rentnest-core' ),
				'value' => $flat_id ? get_the_title( $flat_id ) : '—',
			],
			[
				'name'  => __( 'Received', 'rentnest-core' ),
				'value' => get_the_date( 'Y-m-d H:i', $id ),
			],
		];
		foreach ( $labels as $key => $label ) {
			$data[] = [
				'name'  => $label,
				'value' => (string) get_post_meta( $id, $key, true ),
			];
		}
		$items[] = [
			'group_id'    => 'rentnest-core-inquiries',
			'group_label' => __( 'Flat inquiries', 'rentnest-core' ),
			'item_id'     => 'inquiry-' . $id,
			'data'        => $data,
		];
	}

	return [
		'data' => $items,
		'done' => count( $ids ) < RENTNEST_CORE_PRIVACY_PAGE,
	];
}

/**
 * Erase inquiries for an email address.
 *
 * Each inquiry is deleted outright: it exists only to hold the applicant's request.
 * Always reads page 1, because deleting shifts the remaining posts forward.
 *
 * @param string $email Email address.
 * @param int    $page  Page (unused, see above).
 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
 */
function rentnest_core_privacy_erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	$ids      = rentnest_core_privacy_inquiries( $email, 1 );
	$removed  = false;
	$retained = false;
	$messages = [];

	foreach ( $ids as $id ) {
		if ( wp_delete_post( $id, true ) ) {
			$removed = true;
		} else {
			$retained = true;
			/* translators: %d: inquiry ID */
			$messages[] = sprintf( __( 'Inquiry %d could not be deleted.', 'rentnest-core' ), $id );
		}
	}

	return [
		'items_removed'  => $removed,
		'items_retained' => $retained,
		'messages'       => $messages,
		'done'           => count( $ids ) < RENTNEST_CORE_PRIVACY_PAGE || $retained,
	];
}

/**
 * Suggested privacy policy text (Settings → Privacy → Policy guide).
 *
 * @return void
 */
function rentnest_core_privacy_policy_text() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	wp_add_privacy_policy_content(
		__( 'RentNest Core', 'rentnest-core' ),
		wp_kses_post(
			wpautop(
				__( 'When you send a booking request or inquiry for a flat, we store your name, phone number, email address, preferred move-in date, number of occupants, employment details and message, and email them to the owner. We keep them until the request is closed or you ask us to delete them. A one-way hash of your IP address is kept for up to 10 minutes to limit repeated submissions.', 'rentnest-core' )
			)
		)
	);
}
