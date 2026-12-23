<?php
/**
 * Flat post type, meta registration, admin list columns and ordering.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'rentnest_core_register_post_types' );
add_action( 'init', 'rentnest_core_register_meta', 20 );

/**
 * Register the `flat` post type.
 *
 * @return void
 */
function rentnest_core_register_post_types() {
	register_post_type(
		'flat',
		[
			'labels'          => [
				'name'               => __( 'Flats', 'rentnest-core' ),
				'singular_name'      => __( 'Flat', 'rentnest-core' ),
				'add_new'            => __( 'Add flat', 'rentnest-core' ),
				'add_new_item'       => __( 'Add new flat', 'rentnest-core' ),
				'edit_item'          => __( 'Edit flat', 'rentnest-core' ),
				'new_item'           => __( 'New flat', 'rentnest-core' ),
				'view_item'          => __( 'View flat', 'rentnest-core' ),
				'all_items'          => __( 'All flats', 'rentnest-core' ),
				'search_items'       => __( 'Search flats', 'rentnest-core' ),
				'not_found'          => __( 'No flats found.', 'rentnest-core' ),
				'featured_image'     => __( 'Slide background photo', 'rentnest-core' ),
				'set_featured_image' => __( 'Set slide background photo', 'rentnest-core' ),
				'menu_name'          => __( 'Flats', 'rentnest-core' ),
			],
			'public'          => true,
			'show_in_rest'    => true,
			'has_archive'     => 'flats',
			'rewrite'         => [
				'slug'       => 'flats',
				'with_front' => false,
			],
			'menu_icon'       => 'dashicons-building',
			'menu_position'   => 20,
			'supports'        => [ 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ],
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'template'        => [
				[
					'core/paragraph',
					[
						'placeholder' => __( 'Describe the flat: layout, light, views, and who it suits…', 'rentnest-core' ),
					],
				],
			],
			'template_lock'   => 'all',
		]
	);
}

/**
 * Register meta for every field.
 *
 * @return void
 */
function rentnest_core_register_meta() {
	foreach ( rentnest_core_fields() as $key => $field ) {
		register_post_meta(
			'flat',
			rentnest_core_meta_key( $key ),
			[
				'type'              => rentnest_core_meta_type( $field ),
				'single'            => true,
				// Derived fields (the floor number) are written by the plugin, not by the editor.
				'show_in_rest'      => empty( $field['derived'] ),
				'sanitize_callback' => static function ( $value ) use ( $field ) {
					return rentnest_core_sanitize_field( $value, $field );
				},
				'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
			]
		);
	}
}

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( 'flat' ) ) {
			return;
		}
		$query->set( 'meta_key', rentnest_core_meta_key( 'floor' ) );
		$query->set( 'orderby', 'meta_value_num' );
		$query->set( 'order', 'ASC' );
	}
);

add_filter(
	'query_loop_block_query_vars',
	static function ( $query ) {
		$type = isset( $query['post_type'] ) ? (array) $query['post_type'] : [];
		if ( [ 'flat' ] === $type ) {
			$query['meta_key'] = rentnest_core_meta_key( 'floor' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorts a handful of flats by floor.
			$query['orderby']  = 'meta_value_num';
			$query['order']    = 'ASC';
		}
		return $query;
	}
);

/**
 * Get flats ordered by floor.
 *
 * @param string $order  Sort direction.
 * @param int[]  $floors Only flats on these floors. Empty means every floor.
 * @return WP_Post[]
 */
function rentnest_core_get_flats( $order = 'ASC', $floors = [] ) {
	$args = [
		'post_type'      => 'flat',
		'post_status'    => 'publish',
		'posts_per_page' => 10,
		'meta_key'       => rentnest_core_meta_key( 'floor' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorts a handful of flats by floor.
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC' === $order ? 'DESC' : 'ASC',
		'no_found_rows'  => true,
	];

	$floors = rentnest_core_sanitize_floors( $floors );
	if ( $floors ) {
		$args['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			[
				'key'     => rentnest_core_meta_key( 'floor' ),
				'value'   => $floors,
				'compare' => 'IN',
				'type'    => 'NUMERIC',
			],
		];
	}

	return get_posts( $args );
}

add_filter(
	'manage_flat_posts_columns',
	static function ( $columns ) {
		$new = [];
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				continue;
			}
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['fr_floor']  = __( 'Floor', 'rentnest-core' );
				$new['fr_status'] = __( 'Status', 'rentnest-core' );
				$new['fr_rent']   = __( 'Rent', 'rentnest-core' );
			}
		}
		return $new;
	}
);

add_action(
	'manage_flat_posts_custom_column',
	static function ( $column, $post_id ) {
		switch ( $column ) {
			case 'fr_floor':
				echo esc_html( rentnest_core_display( $post_id, 'floor_short' ) );
				break;
			case 'fr_status':
				$view = rentnest_core_flat_view( $post_id );
				printf(
					'<span class="frc-pill frc-pill--%1$s">%2$s</span>',
					esc_attr( $view['status'] ),
					esc_html( $view['label'] )
				);
				break;
			case 'fr_rent':
				echo esc_html( rentnest_core_display( $post_id, 'rent' ) );
				break;
		}
	},
	10,
	2
);

add_filter(
	'manage_edit-flat_sortable_columns',
	static function ( $columns ) {
		$columns['fr_floor'] = 'fr_floor';
		return $columns;
	}
);

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'flat' !== $query->get( 'post_type' ) ) {
			return;
		}
		$orderby = $query->get( 'orderby' );
		if ( '' === $orderby || 'fr_floor' === $orderby ) {
			$query->set( 'meta_key', rentnest_core_meta_key( 'floor' ) );
			$query->set( 'orderby', 'meta_value_num' );
			if ( '' === $orderby ) {
				$query->set( 'order', 'ASC' );
			}
		}
	}
);

add_action(
	'admin_notices',
	static function () {
		$screen = get_current_screen();
		if ( ! $screen || 'flat' !== $screen->post_type || 'edit-flat' !== $screen->id ) {
			return;
		}

		$flats = get_posts(
			[
				'post_type'      => 'flat',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			]
		);

		$seen = [];
		foreach ( $flats as $flat ) {
			$floor = (int) rentnest_core_get( $flat->ID, 'floor' );
			if ( isset( $seen[ $floor ] ) ) {
				printf(
					'<div class="notice notice-warning"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: 1: floor name, 2: flat title, 3: flat title */
							__( 'Two flats are set to the %1$s: “%2$s” and “%3$s”. Each floor should have one flat.', 'rentnest-core' ),
							rentnest_core_floor_label( $floor ),
							$seen[ $floor ],
							get_the_title( $flat )
						)
					)
				);
			}
			$seen[ $floor ] = get_the_title( $flat );
		}
	}
);
