<?php
/**
 * Booking requests and inquiries.
 *
 * Submissions are stored as private `flat_inquiry` posts. They never create a
 * tenancy or change a flat's status: the owner reviews each one. The handler
 * re-checks availability on the server, so a visitor cannot book a flat that
 * became unavailable after the page loaded.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'rentnest_core_register_inquiry_type' );
add_action( 'admin_post_nopriv_rentnest_core_inquiry', 'rentnest_core_handle_inquiry' );
add_action( 'admin_post_rentnest_core_inquiry', 'rentnest_core_handle_inquiry' );
add_action( 'add_meta_boxes_flat_inquiry', 'rentnest_core_inquiry_meta_boxes' );
add_action( 'save_post_flat_inquiry', 'rentnest_core_save_inquiry_admin', 10, 2 );

/**
 * Inquiry statuses.
 *
 * @return array<string,string>
 */
function rentnest_core_inquiry_statuses() {
	return [
		'new'       => __( 'New', 'rentnest-core' ),
		'contacted' => __( 'Contacted', 'rentnest-core' ),
		'approved'  => __( 'Approved', 'rentnest-core' ),
		'rejected'  => __( 'Rejected', 'rentnest-core' ),
		'closed'    => __( 'Closed', 'rentnest-core' ),
	];
}

/**
 * Register the private inquiry post type.
 *
 * @return void
 */
function rentnest_core_register_inquiry_type() {
	register_post_type(
		'flat_inquiry',
		[
			'labels'          => [
				'name'          => __( 'Inquiries', 'rentnest-core' ),
				'singular_name' => __( 'Inquiry', 'rentnest-core' ),
				'edit_item'     => __( 'Review inquiry', 'rentnest-core' ),
				'all_items'     => __( 'Inquiries', 'rentnest-core' ),
				'not_found'     => __( 'No inquiries yet.', 'rentnest-core' ),
			],
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=flat',
			'show_in_rest'    => false,
			'supports'        => [ 'title' ],
			'capability_type' => 'post',
			// Inquiries hold applicants' contact details: only users who can edit
			// other people's posts (Editors, Administrators) can list or open them.
			'capabilities'    => [
				'create_posts' => 'do_not_allow',
				'edit_posts'   => 'edit_others_posts',
			],
			'map_meta_cap'    => true,
		]
	);
}

/**
 * Handle a frontend inquiry submission.
 *
 * @return void
 */
function rentnest_core_handle_inquiry() {
	$flat_id = isset( $_POST['flat_id'] ) ? absint( $_POST['flat_id'] ) : 0;
	$back    = $flat_id ? get_permalink( $flat_id ) : home_url( '/' );
	$back    = $back ? $back : home_url( '/' );

	$redirect = static function ( $result, $extra = [] ) use ( $back ) {
		wp_safe_redirect( add_query_arg( array_merge( [ 'fr_inquiry' => $result ], $extra ), $back ) . '#inquiry' );
		exit;
	};

	if ( ! isset( $_POST['rentnest_core_inquiry_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rentnest_core_inquiry_nonce'] ) ), 'rentnest_core_inquiry_' . $flat_id ) ) {
		$redirect( 'expired' );
	}

	if ( ! empty( $_POST['website'] ) ) {
		$redirect( 'sent' );
	}

	$throttle = rentnest_core_inquiry_throttle_key();
	if ( rentnest_core_inquiry_is_throttled( $throttle ) ) {
		$redirect( 'busy' );
	}

	$flat = get_post( $flat_id );
	if ( ! $flat || 'flat' !== $flat->post_type || 'publish' !== $flat->post_status ) {
		$redirect( 'invalid' );
	}

	$view = rentnest_core_flat_view( $flat_id );
	if ( ! $view['enabled'] || 'book' !== $view['action'] ) {
		$redirect( 'conflict' );
	}

	$data = [
		'name'       => sanitize_text_field( wp_unslash( $_POST['fr_name'] ?? '' ) ),
		'phone'      => sanitize_text_field( wp_unslash( $_POST['fr_phone'] ?? '' ) ),
		'email'      => sanitize_email( wp_unslash( $_POST['fr_email'] ?? '' ) ),
		'move_in'    => sanitize_text_field( wp_unslash( $_POST['fr_move_in'] ?? '' ) ),
		'occupants'  => absint( $_POST['fr_occupants'] ?? 0 ),
		'employment' => sanitize_text_field( wp_unslash( $_POST['fr_employment'] ?? '' ) ),
		'message'    => sanitize_textarea_field( wp_unslash( $_POST['fr_message'] ?? '' ) ),
	];

	$errors = [];
	if ( '' === $data['name'] ) {
		$errors[] = 'name';
	}
	if ( '' === $data['phone'] ) {
		$errors[] = 'phone';
	}
	if ( ! is_email( $data['email'] ) ) {
		$errors[] = 'email';
	}
	if ( ! rentnest_core_is_date( $data['move_in'] ) || $data['move_in'] < $view['min_date'] ) {
		$errors[] = 'move_in';
	}

	$max = (int) rentnest_core_get( $flat_id, 'max_occupants' );
	if ( $data['occupants'] < 1 || ( $max && $data['occupants'] > $max ) ) {
		$errors[] = 'occupants';
	}
	if ( $errors ) {
		$redirect( 'invalid', [ 'fr_fields' => implode( ',', $errors ) ] );
	}

	$types = [
		'book'     => __( 'Booking request', 'rentnest-core' ),
		'inquire'  => __( 'Future rental inquiry', 'rentnest-core' ),
		'interest' => __( 'Waiting list', 'rentnest-core' ),
	];
	$type  = $types[ $view['action'] ] ?? $types['book'];

	$inquiry_id = wp_insert_post(
		[
			'post_type'   => 'flat_inquiry',
			'post_status' => 'publish',
			/* translators: 1: inquiry type, 2: flat title, 3: applicant name */
			'post_title'  => sprintf( __( '%1$s – %2$s – %3$s', 'rentnest-core' ), $type, get_the_title( $flat ), $data['name'] ),
		],
		true
	);
	if ( is_wp_error( $inquiry_id ) ) {
		$redirect( 'error' );
	}
	rentnest_core_inquiry_count( $throttle );

	foreach ( $data as $key => $value ) {
		update_post_meta( $inquiry_id, 'fr_inq_' . $key, $value );
	}
	update_post_meta( $inquiry_id, 'fr_inq_flat', $flat_id );
	update_post_meta( $inquiry_id, 'fr_inq_type', $view['action'] );
	update_post_meta( $inquiry_id, 'fr_inq_flat_status', $view['status'] );
	update_post_meta( $inquiry_id, 'fr_inq_status', 'new' );

	$to   = apply_filters( 'rentnest_core_owner_email', get_option( 'admin_email' ) );
	$body = sprintf(
		"%s\n\n%s: %s\n%s: %s\n%s: %s\n%s: %s\n%s: %d\n%s: %s\n\n%s\n\n%s",
		$type . ' – ' . get_the_title( $flat ),
		__( 'Name', 'rentnest-core' ),
		$data['name'],
		__( 'Phone', 'rentnest-core' ),
		$data['phone'],
		__( 'Email', 'rentnest-core' ),
		$data['email'],
		__( 'Move-in', 'rentnest-core' ),
		$data['move_in'],
		__( 'Occupants', 'rentnest-core' ),
		$data['occupants'],
		__( 'Employment / details', 'rentnest-core' ),
		$data['employment'],
		$data['message'],
		admin_url( 'post.php?post=' . $inquiry_id . '&action=edit' )
	);
	wp_mail(
		$to,
		/* translators: %s: flat title */
		sprintf( __( 'New inquiry for %s', 'rentnest-core' ), get_the_title( $flat ) ),
		$body,
		[ 'Reply-To: ' . rentnest_core_header_name( $data['name'] ) . ' <' . $data['email'] . '>' ]
	);

	$redirect( 'sent' );
}

/**
 * Throttle bucket for the current visitor (a hash of the IP, never the IP itself).
 *
 * @return string Transient key.
 */
function rentnest_core_inquiry_throttle_key() {
	// Runs on an uncached admin-post.php POST. REMOTE_ADDR is set by the server, and is
	// validated as an IP; forwarded headers are ignored because visitors can spoof them.
	// phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders, WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR__
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : '';
	return 'rentnest_core_inq_' . md5( wp_salt( 'nonce' ) . $ip );
}

/**
 * Inquiry rate limit: how many submissions one visitor may send per window.
 *
 * @return array{0:int,1:int} Maximum submissions, window length in seconds.
 */
function rentnest_core_inquiry_limit() {
	/**
	 * Filters the inquiry rate limit.
	 *
	 * @param array{0:int,1:int} $limit Maximum submissions and window in seconds. Default 3 per 10 minutes.
	 */
	$limit = apply_filters( 'rentnest_core_inquiry_limit', [ 3, 10 * MINUTE_IN_SECONDS ] );
	return [ max( 1, (int) ( $limit[0] ?? 3 ) ), max( 1, (int) ( $limit[1] ?? 600 ) ) ];
}

/**
 * Whether this visitor has used up their inquiries for the current window.
 *
 * @param string $key Throttle key.
 * @return bool
 */
function rentnest_core_inquiry_is_throttled( $key ) {
	list( $max ) = rentnest_core_inquiry_limit();
	return (int) get_transient( $key ) >= $max;
}

/**
 * Count one accepted inquiry against the visitor's window.
 *
 * @param string $key Throttle key.
 * @return void
 */
function rentnest_core_inquiry_count( $key ) {
	list( , $window ) = rentnest_core_inquiry_limit();
	set_transient( $key, (int) get_transient( $key ) + 1, $window );
}

/**
 * Make a visitor-supplied name safe for an email address header.
 *
 * Strips characters that would split or quote the address list.
 *
 * @param string $name Name.
 * @return string
 */
function rentnest_core_header_name( $name ) {
	return trim( preg_replace( '/[\r\n,;:"<>\\\\]+/', ' ', (string) $name ) );
}

/**
 * Register inquiry meta boxes.
 *
 * @return void
 */
function rentnest_core_inquiry_meta_boxes() {
	add_meta_box( 'frc-inquiry', __( 'Applicant', 'rentnest-core' ), 'rentnest_core_render_inquiry_box', 'flat_inquiry', 'normal', 'high' );
	add_meta_box( 'frc-inquiry-status', __( 'Follow-up', 'rentnest-core' ), 'rentnest_core_render_inquiry_status_box', 'flat_inquiry', 'side', 'high' );
}

/**
 * Render applicant details.
 *
 * @param WP_Post $post Inquiry post.
 * @return void
 */
function rentnest_core_render_inquiry_box( $post ) {
	$flat_id = (int) get_post_meta( $post->ID, 'fr_inq_flat', true );
	$rows    = [
		__( 'Flat', 'rentnest-core' )                 => $flat_id ? get_the_title( $flat_id ) : '—',
		__( 'Type', 'rentnest-core' )                 => get_post_meta( $post->ID, 'fr_inq_type', true ),
		__( 'Name', 'rentnest-core' )                 => get_post_meta( $post->ID, 'fr_inq_name', true ),
		__( 'Phone', 'rentnest-core' )                => get_post_meta( $post->ID, 'fr_inq_phone', true ),
		__( 'Email', 'rentnest-core' )                => get_post_meta( $post->ID, 'fr_inq_email', true ),
		__( 'Preferred move-in', 'rentnest-core' )    => get_post_meta( $post->ID, 'fr_inq_move_in', true ),
		__( 'Occupants', 'rentnest-core' )            => get_post_meta( $post->ID, 'fr_inq_occupants', true ),
		__( 'Employment / details', 'rentnest-core' ) => get_post_meta( $post->ID, 'fr_inq_employment', true ),
		__( 'Message', 'rentnest-core' )              => get_post_meta( $post->ID, 'fr_inq_message', true ),
		__( 'Received', 'rentnest-core' )             => get_the_date( get_option( 'date_format' ) . ' H:i', $post ),
	];

	echo '<table class="widefat striped frc-inq-table"><tbody>';
	foreach ( $rows as $label => $value ) {
		printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), nl2br( esc_html( (string) $value ) ) );
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'Approving an inquiry does not create a tenancy or change the flat’s status. Update the flat when the agreement is finalised.', 'rentnest-core' ) . '</p>';
}

/**
 * Render follow-up controls.
 *
 * @param WP_Post $post Inquiry post.
 * @return void
 */
function rentnest_core_render_inquiry_status_box( $post ) {
	wp_nonce_field( 'rentnest_core_save_inquiry', 'rentnest_core_inq_nonce' );

	$current = (string) get_post_meta( $post->ID, 'fr_inq_status', true );
	echo '<p><label for="frc-inq-status"><strong>' . esc_html__( 'Status', 'rentnest-core' ) . '</strong></label><br><select id="frc-inq-status" name="fr_inq_status" class="widefat">';
	foreach ( rentnest_core_inquiry_statuses() as $key => $label ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $key ),
			selected( $current, $key, false ),
			esc_html( $label )
		);
	}
	echo '</select></p>';

	printf(
		'<p><label for="frc-inq-notes"><strong>%1$s</strong></label><textarea id="frc-inq-notes" name="fr_inq_notes" rows="6" class="widefat">%2$s</textarea></p>',
		esc_html__( 'Owner notes', 'rentnest-core' ),
		esc_textarea( (string) get_post_meta( $post->ID, 'fr_inq_notes', true ) )
	);
}

/**
 * Save follow-up changes.
 *
 * @param int     $post_id Inquiry ID.
 * @param WP_Post $post    Inquiry post.
 * @return void
 */
function rentnest_core_save_inquiry_admin( $post_id, $post ) {
	if ( ! isset( $_POST['rentnest_core_inq_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rentnest_core_inq_nonce'] ) ), 'rentnest_core_save_inquiry' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$statuses = rentnest_core_inquiry_statuses();
	$status   = sanitize_key( wp_unslash( $_POST['fr_inq_status'] ?? 'new' ) );
	if ( ! isset( $statuses[ $status ] ) ) {
		$status = 'new';
	}
	update_post_meta( $post_id, 'fr_inq_status', $status );
	update_post_meta( $post_id, 'fr_inq_notes', sanitize_textarea_field( wp_unslash( $_POST['fr_inq_notes'] ?? '' ) ) );
}

add_filter(
	'manage_flat_inquiry_posts_columns',
	static function () {
		return [
			'cb'           => '<input type="checkbox" />',
			'title'        => __( 'Inquiry', 'rentnest-core' ),
			'fr_inq_flat'  => __( 'Flat', 'rentnest-core' ),
			'fr_inq_move'  => __( 'Move-in', 'rentnest-core' ),
			'fr_inq_state' => __( 'Status', 'rentnest-core' ),
			'date'         => __( 'Received', 'rentnest-core' ),
		];
	}
);

add_action(
	'manage_flat_inquiry_posts_custom_column',
	static function ( $column, $post_id ) {
		switch ( $column ) {
			case 'fr_inq_flat':
				$flat_id = (int) get_post_meta( $post_id, 'fr_inq_flat', true );
				echo esc_html( $flat_id ? get_the_title( $flat_id ) : '—' );
				break;
			case 'fr_inq_move':
				echo esc_html( (string) get_post_meta( $post_id, 'fr_inq_move_in', true ) );
				break;
			case 'fr_inq_state':
				$state = (string) get_post_meta( $post_id, 'fr_inq_status', true );
				printf( '<span class="frc-pill frc-pill--inq-%1$s">%2$s</span>', esc_attr( $state ), esc_html( rentnest_core_inquiry_statuses()[ $state ] ?? $state ) );
				break;
		}
	},
	10,
	2
);
