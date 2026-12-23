<?php
/**
 * Dynamic blocks. Each block lives in /blocks/<name>/ with block.json + render.php.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'rentnest_core_register_blocks' );
add_filter( 'block_categories_all', 'rentnest_core_block_category' );
add_action( 'rest_api_init', 'rentnest_core_register_block_routes' );

/**
 * Register the editor script and every block folder.
 *
 * @return void
 */
function rentnest_core_register_blocks() {
	// The build time is the version, so browsers fetch the new file after every build.
	$script = RENTNEST_CORE_DIR . 'assets/build/js/blocks-editor.js';
	wp_register_script(
		'rentnest-core-blocks-editor',
		RENTNEST_CORE_URL . 'assets/build/js/blocks-editor.js',
		[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch', 'wp-data', 'wp-core-data' ],
		file_exists( $script ) ? (string) filemtime( $script ) : RENTNEST_CORE_VERSION,
		true
	);

	$names = [];
	foreach ( glob( RENTNEST_CORE_DIR . 'blocks/*/block.json' ) as $file ) {
		$type = register_block_type( dirname( $file ) );
		if ( $type ) {
			$names[] = $type->name;
		}
	}

	wp_add_inline_script( 'rentnest-core-blocks-editor', 'window.rentnestCoreBlocks = ' . wp_json_encode( $names ) . ';', 'before' );
}

/**
 * REST routes the block editor controls read their options from.
 *
 * GET rentnest-core/v1/floors returns the floors published flats use, so the
 * floor-stack Floors control always lists the current floors.
 *
 * @return void
 */
function rentnest_core_register_block_routes() {
	register_rest_route(
		'rentnest-core/v1',
		'/floors',
		[
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => static function () {
				return rest_ensure_response( rentnest_core_used_floors() );
			},
			'permission_callback' => static function () {
				return current_user_can( 'edit_posts' );
			},
		]
	);
}

/**
 * Add the "Flats" inserter category.
 *
 * @param array $categories Existing categories.
 * @return array
 */
function rentnest_core_block_category( $categories ) {
	array_unshift(
		$categories,
		[
			'slug'  => 'flatrent',
			'title' => __( 'Flats', 'rentnest-core' ),
			'icon'  => 'building',
		]
	);
	return $categories;
}

/**
 * Resolve which flat a block is rendering.
 *
 * Inside a Query Loop it uses the loop context; anywhere else it uses the current post.
 *
 * @param WP_Block $block Block instance.
 * @return int
 */
function rentnest_core_block_flat_id( $block ) {
	$id = 0;
	if ( isset( $block->context['postId'] ) ) {
		$id = (int) $block->context['postId'];
	}
	if ( ! $id ) {
		$id = (int) get_the_ID();
	}
	if ( $id && 'flat' === get_post_type( $id ) ) {
		return $id;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return 0;
	}
	return $id;
}

/**
 * Backward-compatible alias used by earlier block templates.
 *
 * @param WP_Block $block Block instance.
 * @return int
 */
function rentnest_core_resolve_flat_id( $block ) {
	return rentnest_core_block_flat_id( $block );
}

/**
 * Editor placeholder when no flat is in context.
 *
 * @return string
 */
function rentnest_core_block_empty() {
	return '<p class="frc-empty">' . esc_html__( 'Add a flat under Flats → Add flat to preview this block.', 'rentnest-core' ) . '</p>';
}

/**
 * Render a small inline SVG icon.
 *
 * @param string $name Icon name.
 * @return string
 */
function rentnest_core_icon( $name ) {
	$paths = [
		'arrow-down'  => '<path d="M12 5v14M5 12l7 7 7-7"/>',
		'arrow-right' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
		'calendar'    => '<rect x="3" y="4" width="18" height="17" rx="3"/><path d="M3 9h18M8 2v4M16 2v4"/>',
		'check'       => '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
		'water'       => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
		'bolt'        => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
		'wifi'        => '<path d="M2 9a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r="1"/>',
		'parking'     => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M9 17V7h4a3 3 0 0 1 0 6H9"/>',
	];
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="fr-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}
