<?php
/**
 * Floors as a taxonomy (`flat_floor`), managed like categories under Flats → Floors.
 *
 * Each floor term has a name ("Garden level") and a number (term meta `floor_number`)
 * that orders the house: 0 = ground floor, negatives = basements. A flat sits on one
 * floor; the plugin mirrors that floor's number into the flat's `fr_floor` meta so
 * ordering, #floor-N anchors and the blocks keep working without term lookups.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

const RENTNEST_CORE_FLOOR_TAX = 'flat_floor';
const RENTNEST_CORE_FLOOR_MIN = -5;
const RENTNEST_CORE_FLOOR_MAX = 200;

add_action( 'init', 'rentnest_core_register_floor_taxonomy', 5 );
add_action( 'init', 'rentnest_core_migrate_floors', 30 );

add_action( 'created_' . RENTNEST_CORE_FLOOR_TAX, 'rentnest_core_floor_term_saved' );
add_action( 'edited_' . RENTNEST_CORE_FLOOR_TAX, 'rentnest_core_floor_term_saved' );
add_action( 'set_object_terms', 'rentnest_core_floor_terms_set', 10, 6 );
add_filter( 'pre_insert_term', 'rentnest_core_floor_check_new_number', 10, 2 );
add_filter( 'get_terms', 'rentnest_core_floor_sort_terms', 10, 3 );

add_action( RENTNEST_CORE_FLOOR_TAX . '_add_form_fields', 'rentnest_core_floor_add_field' );
add_action( RENTNEST_CORE_FLOOR_TAX . '_edit_form_fields', 'rentnest_core_floor_edit_field' );
add_filter( 'manage_edit-' . RENTNEST_CORE_FLOOR_TAX . '_columns', 'rentnest_core_floor_columns' );
add_filter( 'manage_' . RENTNEST_CORE_FLOOR_TAX . '_custom_column', 'rentnest_core_floor_column', 10, 3 );
add_action( 'admin_notices', 'rentnest_core_floor_notices' );

/**
 * Register the Floor taxonomy and its number meta.
 *
 * @return void
 */
function rentnest_core_register_floor_taxonomy() {
	register_taxonomy(
		RENTNEST_CORE_FLOOR_TAX,
		[ 'flat' ],
		[
			'labels'             => [
				'name'                   => __( 'Floors', 'rentnest-core' ),
				'singular_name'          => __( 'Floor', 'rentnest-core' ),
				'menu_name'              => __( 'Floors', 'rentnest-core' ),
				'all_items'              => __( 'All floors', 'rentnest-core' ),
				'edit_item'              => __( 'Edit floor', 'rentnest-core' ),
				'view_item'              => __( 'View floor', 'rentnest-core' ),
				'update_item'            => __( 'Update floor', 'rentnest-core' ),
				'add_new_item'           => __( 'Add new floor', 'rentnest-core' ),
				'new_item_name'          => __( 'New floor name', 'rentnest-core' ),
				'search_items'           => __( 'Search floors', 'rentnest-core' ),
				'not_found'              => __( 'No floors found.', 'rentnest-core' ),
				'no_terms'               => __( 'No floors', 'rentnest-core' ),
				'back_to_items'          => __( '← Go to floors', 'rentnest-core' ),
				'name_field_description' => __( 'How the floor is shown on the site, e.g. “Garden level”.', 'rentnest-core' ),
				'desc_field_description' => __( 'Optional. Not shown on the site by default.', 'rentnest-core' ),
			],
			'description'        => __( 'The floors of the house. Each flat sits on one floor.', 'rentnest-core' ),
			// Hierarchical gives the category-style checklist in the editor; floors have no parents.
			'hierarchical'       => true,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_nav_menus'  => false,
			'show_tagcloud'      => false,
			'show_in_quick_edit' => true,
			'show_admin_column'  => false, // The flats list already has a sortable Floor column.
			'show_in_rest'       => true,
			'rest_base'          => 'flat-floors',
			'query_var'          => true, // Admin only (not publicly queryable): lets "Flats" counts filter the list.
			'rewrite'            => false,
			'default_term'       => [
				'name' => __( 'First floor', 'rentnest-core' ),
				'slug' => 'first-floor',
			],
			'capabilities'       => [
				'manage_terms' => 'manage_categories',
				'edit_terms'   => 'manage_categories',
				'delete_terms' => 'manage_categories',
				'assign_terms' => 'edit_posts',
			],
		]
	);

	register_term_meta(
		RENTNEST_CORE_FLOOR_TAX,
		'floor_number',
		[
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'rentnest_core_clamp_floor_number',
			'auth_callback'     => static function () {
				return current_user_can( 'manage_categories' );
			},
		]
	);
}

/**
 * Keep a floor number in range.
 *
 * @param mixed $value Raw number.
 * @return int
 */
function rentnest_core_clamp_floor_number( $value ) {
	return max( RENTNEST_CORE_FLOOR_MIN, min( RENTNEST_CORE_FLOOR_MAX, (int) $value ) );
}

/**
 * A floor term's number, or null when it has none yet.
 *
 * @param int $term_id Term ID.
 * @return int|null
 */
function rentnest_core_floor_term_number( $term_id ) {
	$raw = get_term_meta( (int) $term_id, 'floor_number', true );
	return ( '' === $raw || ! is_numeric( $raw ) ) ? null : (int) $raw;
}

/**
 * All numbered floor terms keyed by their number, lowest first.
 *
 * @return array<int,WP_Term>
 */
function rentnest_core_floor_terms() {
	$terms     = get_terms(
		[
			'taxonomy'   => RENTNEST_CORE_FLOOR_TAX,
			'hide_empty' => false,
		]
	);
	$by_number = [];
	foreach ( is_array( $terms ) ? $terms : [] as $term ) {
		$number = rentnest_core_floor_term_number( $term->term_id );
		if ( null !== $number && ! isset( $by_number[ $number ] ) ) {
			$by_number[ $number ] = $term;
		}
	}
	ksort( $by_number, SORT_NUMERIC );
	return $by_number;
}

/**
 * The floors of the house, lowest first: number => name.
 *
 * @return array<int,string>
 */
function rentnest_core_floors() {
	$floors = [];
	foreach ( rentnest_core_floor_terms() as $number => $term ) {
		$floors[ $number ] = $term->name;
	}

	/**
	 * Filter the floors of the house.
	 *
	 * @param array<int,string> $floors Floor number => name.
	 */
	$floors = (array) apply_filters( 'rentnest_core_floors', $floors );
	ksort( $floors, SORT_NUMERIC );
	return $floors;
}

/**
 * Human label for a floor number: the floor's name, otherwise a generated one.
 *
 * @param int $floor Floor number.
 * @return string
 */
function rentnest_core_floor_label( $floor ) {
	$floor = (int) $floor;
	$named = rentnest_core_floors();
	return $named[ $floor ] ?? rentnest_core_default_floor_label( $floor );
}

/**
 * Number of the default floor (the one new flats get), falling back to the lowest floor.
 *
 * @return int
 */
function rentnest_core_default_floor_number() {
	$default = (int) get_option( 'default_term_' . RENTNEST_CORE_FLOOR_TAX );
	$number  = $default ? rentnest_core_floor_term_number( $default ) : null;
	if ( null !== $number ) {
		return $number;
	}
	$floors = rentnest_core_floors();
	return $floors ? (int) array_key_first( $floors ) : 1;
}

/**
 * The number the next new floor gets: one above the highest.
 *
 * @return int
 */
function rentnest_core_next_floor_number() {
	$floors = rentnest_core_floor_terms();
	return $floors ? min( RENTNEST_CORE_FLOOR_MAX, max( array_keys( $floors ) ) + 1 ) : 1;
}

/**
 * Put a flat on the floor with this number, creating the floor if needed.
 *
 * @param int $post_id Flat ID.
 * @param int $number  Floor number.
 * @return void
 */
function rentnest_core_set_flat_floor( $post_id, $number ) {
	$number = rentnest_core_clamp_floor_number( $number );
	$terms  = rentnest_core_floor_terms();
	$term   = $terms[ $number ] ?? null;
	if ( ! $term ) {
		$made = wp_insert_term( rentnest_core_default_floor_label( $number ), RENTNEST_CORE_FLOOR_TAX );
		if ( is_wp_error( $made ) ) {
			return;
		}
		update_term_meta( $made['term_id'], 'floor_number', $number );
		$term = get_term( $made['term_id'], RENTNEST_CORE_FLOOR_TAX );
	}
	wp_set_object_terms( (int) $post_id, [ (int) $term->term_id ], RENTNEST_CORE_FLOOR_TAX );
}

/**
 * Copy a flat's floor number into its `fr_floor` meta.
 *
 * @param int $post_id Flat ID.
 * @return void
 */
function rentnest_core_sync_flat_floor( $post_id ) {
	$terms = wp_get_object_terms( (int) $post_id, RENTNEST_CORE_FLOOR_TAX, [ 'fields' => 'ids' ] );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return;
	}
	$number = rentnest_core_floor_term_number( (int) $terms[0] );
	if ( null !== $number ) {
		update_post_meta( (int) $post_id, rentnest_core_meta_key( 'floor' ), $number );
	}
}

/**
 * One floor per flat; none means the default floor. Then mirror the number into meta.
 *
 * Runs whenever a flat's floors are set: the editor panel, quick edit, REST, code,
 * and when a floor is deleted (WordPress moves its flats to the default floor).
 *
 * @param int    $object_id  Object ID.
 * @param array  $terms      Terms as given.
 * @param array  $tt_ids     Term taxonomy IDs now set.
 * @param string $taxonomy   Taxonomy.
 * @param bool   $append     Whether terms were appended.
 * @param array  $old_tt_ids Term taxonomy IDs before.
 * @return void
 */
function rentnest_core_floor_terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
	static $busy = false;
	if ( $busy || RENTNEST_CORE_FLOOR_TAX !== $taxonomy || 'flat' !== get_post_type( $object_id ) ) {
		return;
	}

	$tt_ids = array_map( 'intval', (array) $tt_ids );
	$keep   = 0;
	if ( count( $tt_ids ) > 1 ) {
		// Several ticked: the one just added wins, so ticking a new floor moves the flat.
		$added = array_values( array_diff( $tt_ids, array_map( 'intval', (array) $old_tt_ids ) ) );
		$keep  = $added ? $added[0] : $tt_ids[0];
	} elseif ( ! $tt_ids ) {
		$default = (int) get_option( 'default_term_' . RENTNEST_CORE_FLOOR_TAX );
		$term    = $default ? get_term( $default, RENTNEST_CORE_FLOOR_TAX ) : null;
		$keep    = $term instanceof WP_Term ? (int) $term->term_taxonomy_id : 0;
	}

	if ( $keep ) {
		$term = get_term_by( 'term_taxonomy_id', $keep, RENTNEST_CORE_FLOOR_TAX );
		if ( $term ) {
			$busy = true;
			wp_set_object_terms( (int) $object_id, [ (int) $term->term_id ], RENTNEST_CORE_FLOOR_TAX );
			$busy = false;
		}
	}

	rentnest_core_sync_flat_floor( (int) $object_id );
}

/**
 * Submitted floor number from the term add/edit forms, or null.
 *
 * Core verifies the term form nonce before the created/edited hooks run.
 *
 * @return int|null
 */
function rentnest_core_posted_floor_number() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by core (add-tag / update-tag).
	$raw = isset( $_POST['floor_number'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['floor_number'] ) ) ) : '';
	return '' === $raw || ! is_numeric( $raw ) ? null : rentnest_core_clamp_floor_number( $raw );
}

/**
 * Refuse a new floor whose number is already taken (shows inline on Flats → Floors).
 *
 * @param string|WP_Error $term     Term name.
 * @param string          $taxonomy Taxonomy.
 * @return string|WP_Error
 */
function rentnest_core_floor_check_new_number( $term, $taxonomy ) {
	if ( RENTNEST_CORE_FLOOR_TAX !== $taxonomy || is_wp_error( $term ) ) {
		return $term;
	}
	$number = rentnest_core_posted_floor_number();
	$taken  = rentnest_core_floor_terms();
	if ( null !== $number && isset( $taken[ $number ] ) ) {
		return new WP_Error(
			'rentnest_core_floor_taken',
			/* translators: 1: floor number, 2: floor name */
			sprintf( __( 'Floor number %1$d is already used by “%2$s”. Choose another number.', 'rentnest-core' ), $number, $taken[ $number ]->name )
		);
	}
	return $term;
}

/**
 * Save the number when a floor is created or edited, and re-sync its flats.
 *
 * New floors created without a number (e.g. "Add new floor" in the editor panel)
 * get the next number up. Floors never get a parent.
 *
 * @param int $term_id Term ID.
 * @return void
 */
function rentnest_core_floor_term_saved( $term_id ) {
	$current = rentnest_core_floor_term_number( $term_id );
	$posted  = rentnest_core_posted_floor_number();

	if ( null !== $posted && $posted !== $current ) {
		$taken = rentnest_core_floor_terms();
		if ( isset( $taken[ $posted ] ) && (int) $taken[ $posted ]->term_id !== (int) $term_id ) {
			set_transient(
				'rentnest_core_floor_notice_' . get_current_user_id(),
				/* translators: 1: floor number, 2: floor name */
				sprintf( __( 'Floor number %1$d is already used by “%2$s”, so the number was not changed.', 'rentnest-core' ), $posted, $taken[ $posted ]->name ),
				60
			);
		} else {
			update_term_meta( $term_id, 'floor_number', $posted );
			$current = $posted;
		}
	}
	if ( null === $current ) {
		update_term_meta( $term_id, 'floor_number', rentnest_core_next_floor_number() );
	}

	$term = get_term( $term_id, RENTNEST_CORE_FLOOR_TAX );
	if ( $term instanceof WP_Term && $term->parent ) {
		wp_update_term( $term_id, RENTNEST_CORE_FLOOR_TAX, [ 'parent' => 0 ] );
	}

	$flats = get_objects_in_term( (int) $term_id, RENTNEST_CORE_FLOOR_TAX );
	foreach ( is_array( $flats ) ? $flats : [] as $flat_id ) {
		rentnest_core_sync_flat_floor( (int) $flat_id );
	}
}

/**
 * Order floor terms by number everywhere (term screen, editor panel, REST).
 *
 * @param array $terms      Terms.
 * @param array $taxonomies Taxonomies queried.
 * @param array $args       Query args.
 * @return array
 */
function rentnest_core_floor_sort_terms( $terms, $taxonomies, $args ) {
	if ( [ RENTNEST_CORE_FLOOR_TAX ] !== array_values( (array) $taxonomies ) ) {
		return $terms;
	}
	if ( ! empty( $args['orderby'] ) && ! in_array( $args['orderby'], [ 'name', 'term_order' ], true ) ) {
		return $terms; // Respect an explicit sort, e.g. clicking the Name column.
	}
	if ( ! $terms || ! ( reset( $terms ) instanceof WP_Term ) ) {
		return $terms;
	}
	usort(
		$terms,
		static function ( $a, $b ) {
			$na = rentnest_core_floor_term_number( $a->term_id ) ?? PHP_INT_MAX;
			$nb = rentnest_core_floor_term_number( $b->term_id ) ?? PHP_INT_MAX;
			return $na === $nb ? strcmp( $a->name, $b->name ) : $na <=> $nb;
		}
	);
	return $terms;
}

/**
 * Number field on "Add new floor".
 *
 * @return void
 */
function rentnest_core_floor_add_field() {
	?>
	<div class="form-field term-floor-number-wrap">
		<label for="floor_number"><?php esc_html_e( 'Floor number', 'rentnest-core' ); ?></label>
		<input type="number" name="floor_number" id="floor_number" value="<?php echo esc_attr( (string) rentnest_core_next_floor_number() ); ?>" min="<?php echo esc_attr( (string) RENTNEST_CORE_FLOOR_MIN ); ?>" max="<?php echo esc_attr( (string) RENTNEST_CORE_FLOOR_MAX ); ?>" step="1" aria-describedby="floor-number-description">
		<p id="floor-number-description"><?php esc_html_e( 'Orders the house, lowest first. 0 is the ground floor, negative numbers are basements. Each floor needs its own number.', 'rentnest-core' ); ?></p>
	</div>
	<?php
}

/**
 * Number field on "Edit floor".
 *
 * @param WP_Term $term Term being edited.
 * @return void
 */
function rentnest_core_floor_edit_field( $term ) {
	$number = rentnest_core_floor_term_number( $term->term_id );
	?>
	<tr class="form-field term-floor-number-wrap">
		<th scope="row"><label for="floor_number"><?php esc_html_e( 'Floor number', 'rentnest-core' ); ?></label></th>
		<td>
			<input type="number" name="floor_number" id="floor_number" value="<?php echo esc_attr( (string) $number ); ?>" min="<?php echo esc_attr( (string) RENTNEST_CORE_FLOOR_MIN ); ?>" max="<?php echo esc_attr( (string) RENTNEST_CORE_FLOOR_MAX ); ?>" step="1" aria-describedby="floor-number-description">
			<p class="description" id="floor-number-description"><?php esc_html_e( 'Orders the house and sets the #floor-N link and 1F/2F marker. Changing it moves every flat on this floor with it.', 'rentnest-core' ); ?></p>
		</td>
	</tr>
	<?php
}

/**
 * Columns on Flats → Floors: a Number column, no slug, "Flats" instead of "Count".
 *
 * @param array $columns Columns.
 * @return array
 */
function rentnest_core_floor_columns( $columns ) {
	$out = [];
	foreach ( $columns as $key => $label ) {
		if ( 'slug' === $key ) {
			continue;
		}
		if ( 'name' === $key ) {
			$out['floor_number'] = __( 'Number', 'rentnest-core' );
		}
		$out[ $key ] = $label;
	}
	if ( isset( $out['posts'] ) ) {
		$out['posts'] = __( 'Flats', 'rentnest-core' );
	}
	return $out;
}

/**
 * Number column content.
 *
 * @param string $content Column content.
 * @param string $column  Column key.
 * @param int    $term_id Term ID.
 * @return string
 */
function rentnest_core_floor_column( $content, $column, $term_id ) {
	if ( 'floor_number' !== $column ) {
		return $content;
	}
	$number = rentnest_core_floor_term_number( $term_id );
	return null === $number ? '—' : esc_html( (string) $number );
}

/**
 * Show a deferred floor notice (e.g. a refused number change).
 *
 * @return void
 */
function rentnest_core_floor_notices() {
	$key     = 'rentnest_core_floor_notice_' . get_current_user_id();
	$message = get_transient( $key );
	if ( $message ) {
		delete_transient( $key );
		printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $message ) );
	}
}

/**
 * One-time move from the numeric Floor field (and the earlier Floors settings
 * screen) to floor terms. Only fills in what is missing.
 *
 * @return void
 */
function rentnest_core_migrate_floors() {
	if ( 1 <= (int) get_option( 'rentnest_core_floor_terms_version' ) ) {
		return;
	}

	// Names from the earlier Floors settings screen, if it was ever saved.
	$names = get_option( 'rentnest_core_floors' );
	$names = is_array( $names ) ? $names : [];

	// Number terms that exist without one (e.g. the default "First floor").
	$existing = get_terms(
		[
			'taxonomy'   => RENTNEST_CORE_FLOOR_TAX,
			'hide_empty' => false,
		]
	);
	foreach ( is_array( $existing ) ? $existing : [] as $term ) {
		if ( null === rentnest_core_floor_term_number( $term->term_id ) ) {
			update_term_meta( $term->term_id, 'floor_number', 'first-floor' === $term->slug ? 1 : rentnest_core_next_floor_number() );
		}
	}

	// Every floor the house had: saved names (or the original three) and any a flat uses.
	$numbers = $names ? array_map( 'intval', array_keys( $names ) ) : [ 1, 2, 3 ];
	$flats   = get_posts(
		[
			'post_type'      => 'flat',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]
	);
	foreach ( $flats as $flat_id ) {
		$raw = get_post_meta( $flat_id, rentnest_core_meta_key( 'floor' ), true );
		if ( '' !== $raw && is_numeric( $raw ) ) {
			$numbers[] = (int) $raw;
		}
	}

	$terms = rentnest_core_floor_terms();
	foreach ( array_unique( $numbers ) as $number ) {
		$saved = isset( $names[ $number ] ) ? trim( (string) $names[ $number ] ) : '';
		$name  = '' !== $saved ? $saved : rentnest_core_default_floor_label( $number );
		if ( isset( $terms[ $number ] ) ) {
			if ( '' !== $saved && $terms[ $number ]->name !== $saved ) {
				wp_update_term( $terms[ $number ]->term_id, RENTNEST_CORE_FLOOR_TAX, [ 'name' => $saved ] );
			}
			continue;
		}
		$made = wp_insert_term( $name, RENTNEST_CORE_FLOOR_TAX );
		if ( ! is_wp_error( $made ) ) {
			update_term_meta( $made['term_id'], 'floor_number', $number );
		}
	}

	// Put each flat on the floor for its stored number.
	foreach ( $flats as $flat_id ) {
		$assigned = wp_get_object_terms( $flat_id, RENTNEST_CORE_FLOOR_TAX, [ 'fields' => 'ids' ] );
		$raw      = get_post_meta( $flat_id, rentnest_core_meta_key( 'floor' ), true );
		$number   = ( '' !== $raw && is_numeric( $raw ) ) ? (int) $raw : rentnest_core_default_floor_number();
		$current  = ( ! is_wp_error( $assigned ) && $assigned ) ? rentnest_core_floor_term_number( (int) $assigned[0] ) : null;
		if ( $current !== $number ) {
			rentnest_core_set_flat_floor( $flat_id, $number );
		}
	}

	delete_option( 'rentnest_core_floors' );
	update_option( 'rentnest_core_floor_terms_version', 1, false );
}
