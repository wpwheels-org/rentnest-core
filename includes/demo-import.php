<?php
/**
 * Demo import: Tools → RentNest demo.
 *
 * Imports demo/rentnest-demo.xml (a WordPress export of the demo flats, floors,
 * blog posts and Home/Blog pages) with the photos bundled in demo/images/, so it
 * works on a live site that cannot reach the site the demo was exported from.
 * Featured images and flat galleries are relinked to the new photo IDs.
 *
 * Everything it creates carries the `_rentnest_demo` mark, so "Remove demo
 * content" (and `wp rentnest-core demo --reset`) deletes only demo items.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', [ 'RentNest_Core_Demo_Import', 'menu' ] );
add_action( 'admin_post_rentnest_core_demo_import', [ 'RentNest_Core_Demo_Import', 'handle_import' ] );
add_action( 'admin_post_rentnest_core_demo_remove', [ 'RentNest_Core_Demo_Import', 'handle_remove' ] );

/**
 * Imports and removes the bundled demo content.
 */
class RentNest_Core_Demo_Import {

	/**
	 * Meta key on every demo post, photo and term.
	 */
	const MARK = '_rentnest_demo';

	/**
	 * Meta key holding a demo photo's file name, so a second import reuses it.
	 */
	const FILE = '_rentnest_demo_file';

	/**
	 * Tools page slug.
	 */
	const PAGE = 'rentnest-core-demo';

	/**
	 * WXR 1.2 namespace.
	 */
	const WP_NS = 'http://wordpress.org/export/1.2/';

	/**
	 * Post types the demo file may create.
	 */
	const TYPES = [ 'flat', 'post', 'page' ];

	/**
	 * Meta keys not copied as-is: relinked, derived, or editor state.
	 */
	const SKIP_META = [ '_thumbnail_id', 'fr_gallery', 'fr_floor', '_edit_lock', '_edit_last', '_wp_old_slug', '_fr_status_log', '_wp_attached_file', '_wp_attachment_metadata' ];

	/**
	 * Path of the bundled demo file.
	 *
	 * @return string
	 */
	public static function file() {
		return RENTNEST_CORE_DIR . 'demo/rentnest-demo.xml';
	}

	/**
	 * Add Tools → RentNest demo.
	 *
	 * @return void
	 */
	public static function menu() {
		add_management_page(
			__( 'RentNest demo content', 'rentnest-core' ),
			__( 'RentNest demo', 'rentnest-core' ),
			'manage_options',
			self::PAGE,
			[ __CLASS__, 'render' ]
		);
	}

	/**
	 * Render the Tools page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice = get_transient( 'rentnest_core_demo_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'rentnest_core_demo_notice_' . get_current_user_id() );
		}
		$count = count( self::demo_posts( self::TYPES ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'RentNest demo content', 'rentnest-core' ); ?></h1>

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<p><?php esc_html_e( 'Imports the demo flats (one per floor, with photos and every detail filled in), nine blog posts and the Home and Blog pages. Photos come from the plugin, so nothing is downloaded.', 'rentnest-core' ); ?></p>
			<p><?php esc_html_e( 'Anything that already exists with the same address (slug) is left alone, so it is safe to run again.', 'rentnest-core' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="rentnest_core_demo_import">
				<?php wp_nonce_field( 'rentnest_core_demo_import' ); ?>
				<p>
					<label>
						<input type="checkbox" name="set_pages" value="1" checked>
						<?php esc_html_e( 'Use the demo Home and Blog pages as the homepage and posts page (changes Settings → Reading)', 'rentnest-core' ); ?>
					</label>
				</p>
				<?php submit_button( __( 'Import demo content', 'rentnest-core' ), 'primary', 'submit', false ); ?>
			</form>

			<?php if ( $count ) : ?>
				<h2><?php esc_html_e( 'Remove demo content', 'rentnest-core' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %d: number of demo flats, posts and pages */
						esc_html( _n( '%d demo item is on this site.', '%d demo items are on this site.', $count, 'rentnest-core' ) ),
						(int) $count
					);
					echo ' ';
					esc_html_e( 'Removing deletes only what the demo created, with its photos. Inquiries and your own content are kept.', 'rentnest-core' );
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="rentnest_core_demo_remove">
					<?php wp_nonce_field( 'rentnest_core_demo_remove' ); ?>
					<?php submit_button( __( 'Remove demo content', 'rentnest-core' ), 'delete', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle the import button.
	 *
	 * @return void
	 */
	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import demo content.', 'rentnest-core' ), 403 );
		}
		check_admin_referer( 'rentnest_core_demo_import' );

		$result = self::import( ! empty( $_POST['set_pages'] ) );
		if ( is_wp_error( $result ) ) {
			self::finish( 'error', $result->get_error_message() );
		}
		self::finish(
			'success',
			sprintf(
				/* translators: 1: items created, 2: photos added, 3: items skipped */
				__( 'Demo imported: %1$d items created, %2$d photos added, %3$d already existed and were left alone.', 'rentnest-core' ),
				$result['created'],
				$result['photos'],
				$result['skipped']
			)
		);
	}

	/**
	 * Handle the remove button.
	 *
	 * @return void
	 */
	public static function handle_remove() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to remove demo content.', 'rentnest-core' ), 403 );
		}
		check_admin_referer( 'rentnest_core_demo_remove' );

		$result = self::remove();
		self::finish(
			'success',
			sprintf(
				/* translators: 1: items removed, 2: photos removed */
				__( 'Removed %1$d demo items and %2$d demo photos.', 'rentnest-core' ),
				$result['posts'],
				$result['photos']
			)
		);
	}

	/**
	 * Store a notice and go back to the Tools page.
	 *
	 * @param string $type    notice type: success or error.
	 * @param string $message Message.
	 * @return void
	 */
	private static function finish( $type, $message ) {
		set_transient(
			'rentnest_core_demo_notice_' . get_current_user_id(),
			[
				'type'    => $type,
				'message' => $message,
			],
			60
		);
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Import the bundled demo file.
	 *
	 * @param bool $set_pages Use the demo Home/Blog pages as the front and posts page.
	 * @return array{created:int,photos:int,skipped:int}|WP_Error
	 */
	public static function import( $set_pages = true ) {
		if ( ! function_exists( 'simplexml_load_file' ) ) {
			return new WP_Error( 'rentnest_core_demo_xml', __( 'The PHP SimpleXML extension is needed to read the demo file.', 'rentnest-core' ) );
		}
		$xml = is_readable( self::file() ) ? simplexml_load_file( self::file(), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET ) : false;
		if ( ! $xml || ! isset( $xml->channel ) ) {
			return new WP_Error( 'rentnest_core_demo_xml', __( 'The demo file is missing or cannot be read.', 'rentnest-core' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_raise_memory_limit( 'image' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- resizing 18 photos can take a while.
		}

		$stats = [
			'created' => 0,
			'photos'  => 0,
			'skipped' => 0,
		];
		$ids   = []; // Old ID => new ID.
		$new   = []; // New ID => item, for posts this run created.
		$pages = [];

		// Posts, flats and pages first, so photos can be attached to them.
		foreach ( $xml->channel->item as $item ) {
			$wp   = $item->children( self::WP_NS );
			$type = (string) $wp->post_type;
			if ( ! in_array( $type, self::TYPES, true ) ) {
				continue;
			}
			$old  = (int) $wp->post_id;
			$slug = (string) $wp->post_name;

			$existing = get_page_by_path( $slug, OBJECT, $type );
			if ( $existing && 'trash' !== $existing->post_status ) {
				$ids[ $old ] = (int) $existing->ID;
				++$stats['skipped'];
			} else {
				$id = self::insert_post( $item, $wp, $type );
				if ( ! $id ) {
					continue;
				}
				$ids[ $old ] = $id;
				$new[ $id ]  = $item;
				++$stats['created'];
			}
			if ( 'page' === $type ) {
				$pages[ $slug ] = $ids[ $old ];
			}
		}

		// Photos.
		foreach ( $xml->channel->item as $item ) {
			$wp = $item->children( self::WP_NS );
			if ( 'attachment' !== (string) $wp->post_type ) {
				continue;
			}
			$made   = false;
			$parent = $ids[ (int) $wp->post_parent ] ?? 0;
			$photo  = self::photo( $item, $wp, $parent, $made );
			if ( $photo ) {
				$ids[ (int) $wp->post_id ] = $photo;
				$stats['photos']          += $made ? 1 : 0;
			}
		}

		// Relink featured images and galleries on the items this run created.
		foreach ( $new as $id => $item ) {
			$meta = self::meta( $item );
			if ( isset( $meta['_thumbnail_id'], $ids[ (int) $meta['_thumbnail_id'] ] ) ) {
				set_post_thumbnail( $id, $ids[ (int) $meta['_thumbnail_id'] ] );
			}
			if ( isset( $meta['fr_gallery'] ) ) {
				$gallery = [];
				foreach ( explode( ',', $meta['fr_gallery'] ) as $old_photo ) {
					if ( isset( $ids[ (int) $old_photo ] ) ) {
						$gallery[] = $ids[ (int) $old_photo ];
					}
				}
				update_post_meta( $id, rentnest_core_meta_key( 'gallery' ), implode( ',', $gallery ) );
			}
		}

		if ( $set_pages && isset( $pages['home'], $pages['blog'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $pages['home'] );
			update_option( 'page_for_posts', $pages['blog'] );
		}

		flush_rewrite_rules( false );
		return $stats;
	}

	/**
	 * Create one flat, post or page from the export.
	 *
	 * @param SimpleXMLElement $item Item.
	 * @param SimpleXMLElement $wp   Item's wp: children.
	 * @param string           $type Post type.
	 * @return int New post ID, or 0.
	 */
	private static function insert_post( $item, $wp, $type ) {
		$status = in_array( (string) $wp->status, [ 'publish', 'draft', 'private', 'pending', 'future' ], true ) ? (string) $wp->status : 'draft';
		$id     = wp_insert_post(
			wp_slash(
				[
					'post_type'      => $type,
					'post_status'    => $status,
					'post_title'     => (string) $item->title,
					'post_name'      => (string) $wp->post_name,
					'post_content'   => (string) $item->children( 'http://purl.org/rss/1.0/modules/content/' )->encoded,
					'post_excerpt'   => (string) $item->children( 'http://wordpress.org/export/1.2/excerpt/' )->encoded,
					'post_date'      => (string) $wp->post_date,
					'comment_status' => (string) $wp->comment_status,
					'ping_status'    => (string) $wp->ping_status,
					'menu_order'     => (int) $wp->menu_order,
				]
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}

		$meta = self::meta( $item );
		foreach ( $meta as $key => $value ) {
			if ( ! in_array( $key, self::SKIP_META, true ) ) {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
		}
		update_post_meta( $id, self::MARK, 1 );

		// Categories and tags.
		$terms = [];
		foreach ( $item->category as $category ) {
			$taxonomy = (string) $category['domain'];
			if ( in_array( $taxonomy, [ 'category', 'post_tag' ], true ) ) {
				$term = self::term( (string) $category['nicename'], (string) $category, $taxonomy );
				if ( $term ) {
					$terms[ $taxonomy ][] = $term;
				}
			} elseif ( RENTNEST_CORE_FLOOR_TAX === $taxonomy && isset( $meta['fr_floor'] ) ) {
				self::floor( $id, (int) $meta['fr_floor'], (string) $category );
			}
		}
		foreach ( $terms as $taxonomy => $term_ids ) {
			wp_set_object_terms( $id, $term_ids, $taxonomy );
		}

		if ( '1' === (string) $wp->is_sticky ) {
			stick_post( $id );
		}
		return (int) $id;
	}

	/**
	 * Find or create a category or tag. Terms this creates get the demo mark.
	 *
	 * @param string $slug     Slug.
	 * @param string $name     Name.
	 * @param string $taxonomy Taxonomy.
	 * @return int Term ID, or 0.
	 */
	private static function term( $slug, $name, $taxonomy ) {
		$term = get_term_by( 'slug', $slug, $taxonomy );
		if ( $term ) {
			return (int) $term->term_id;
		}
		$made = wp_insert_term( $name, $taxonomy, [ 'slug' => $slug ] );
		if ( is_wp_error( $made ) ) {
			return 0;
		}
		add_term_meta( $made['term_id'], self::MARK, 1, true );
		return (int) $made['term_id'];
	}

	/**
	 * Put a demo flat on its floor, creating the floor (with the demo's name) if needed.
	 *
	 * @param int    $flat_id Flat ID.
	 * @param int    $number  Floor number.
	 * @param string $name    Floor name from the export.
	 * @return void
	 */
	private static function floor( $flat_id, $number, $name ) {
		$number = rentnest_core_clamp_floor_number( $number );
		$floors = rentnest_core_floor_terms();
		if ( ! isset( $floors[ $number ] ) && '' !== $name && ! term_exists( $name, RENTNEST_CORE_FLOOR_TAX ) ) {
			$made = wp_insert_term( $name, RENTNEST_CORE_FLOOR_TAX );
			if ( ! is_wp_error( $made ) ) {
				update_term_meta( $made['term_id'], 'floor_number', $number );
				add_term_meta( $made['term_id'], self::MARK, 1, true );
			}
		}
		rentnest_core_set_flat_floor( $flat_id, $number );
	}

	/**
	 * Add one bundled photo to the Media Library, or reuse it from an earlier import.
	 *
	 * @param SimpleXMLElement $item   Item.
	 * @param SimpleXMLElement $wp     Item's wp: children.
	 * @param int              $owner  Post it belongs to.
	 * @param bool             $made   Set to whether a new attachment was created.
	 * @return int Attachment ID, or 0.
	 */
	private static function photo( $item, $wp, $owner, &$made = false ) {
		$made = false;
		$file = sanitize_file_name( wp_basename( (string) $wp->attachment_url ) );
		$src  = RENTNEST_CORE_DIR . 'demo/images/' . $file;
		if ( '' === $file || ! is_readable( $src ) ) {
			return 0;
		}

		$existing = get_posts(
			[
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => self::FILE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value'       => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			]
		);
		if ( $existing ) {
			return (int) $existing[0];
		}

		$tmp = wp_tempnam( $file );
		if ( ! $tmp || ! copy( $src, $tmp ) ) {
			return 0;
		}
		$id = media_handle_sideload(
			[
				'name'     => $file,
				'tmp_name' => $tmp,
			],
			$owner,
			(string) $item->title,
			[ 'post_excerpt' => (string) $item->children( 'http://wordpress.org/export/1.2/excerpt/' )->encoded ]
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}

		$meta = self::meta( $item );
		if ( isset( $meta['_wp_attachment_image_alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $meta['_wp_attachment_image_alt'] ) );
		}
		update_post_meta( $id, self::MARK, 1 );
		update_post_meta( $id, self::FILE, $file );
		$made = true;
		return (int) $id;
	}

	/**
	 * An item's post meta as key => value (the first value of each key).
	 *
	 * @param SimpleXMLElement $item Item.
	 * @return array<string,string>
	 */
	private static function meta( $item ) {
		$meta = [];
		foreach ( $item->children( self::WP_NS )->postmeta as $row ) {
			$key = (string) $row->meta_key;
			if ( '' !== $key && ! isset( $meta[ $key ] ) ) {
				$meta[ $key ] = (string) $row->meta_value;
			}
		}
		return $meta;
	}

	/**
	 * IDs of demo-marked posts of the given types.
	 *
	 * @param string[] $types  Post types.
	 * @param string   $status Post status.
	 * @return int[]
	 */
	private static function demo_posts( $types, $status = 'any' ) {
		return get_posts(
			[
				'post_type'        => $types,
				'post_status'      => $status,
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => self::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
			]
		);
	}

	/**
	 * Delete everything the demo created: flats, posts, pages, photos and demo terms.
	 *
	 * @return array{posts:int,photos:int}
	 */
	public static function remove() {
		$ids         = self::demo_posts( self::TYPES );
		$attachments = self::demo_posts( 'attachment', 'inherit' );

		foreach ( $attachments as $id ) {
			wp_delete_attachment( $id, true );
		}
		foreach ( $ids as $id ) {
			if ( (int) get_option( 'page_on_front' ) === $id || (int) get_option( 'page_for_posts' ) === $id ) {
				update_option( 'show_on_front', 'posts' );
				update_option( 'page_on_front', 0 );
				update_option( 'page_for_posts', 0 );
			}
			wp_delete_post( $id, true );
		}
		foreach ( [ 'category', 'post_tag', RENTNEST_CORE_FLOOR_TAX ] as $taxonomy ) {
			$terms = get_terms(
				[
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'meta_key'   => self::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				]
			);
			foreach ( is_array( $terms ) ? $terms : [] as $term ) {
				wp_delete_term( $term->term_id, $taxonomy );
			}
		}

		return [
			'posts'  => count( $ids ),
			'photos' => count( $attachments ),
		];
	}
}
