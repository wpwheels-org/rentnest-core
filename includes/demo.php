<?php
/**
 * Demo content for local development and theme previews: `wp rentnest-core demo`.
 *
 * Creates one flat per floor (all fields, photos, gallery) and a set of blog posts with
 * categories, tags and featured images. Everything it creates is marked with the
 * `_rentnest_demo` meta key so it can be removed again with `--reset`.
 * Photos are copied from files already in wp-content/uploads; any that are missing
 * are replaced by illustrations drawn locally with GD. Nothing is downloaded.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Create or remove RentNest demo content.
 */
class RentNest_Core_Demo_Command {

	const MARK = '_rentnest_demo';

	/**
	 * Add demo flats and blog posts.
	 *
	 * ## OPTIONS
	 *
	 * [--reset]
	 * : Delete the existing demo content (flats, posts, pages, images) first.
	 *
	 * [--only=<what>]
	 * : Only create one kind of content.
	 * ---
	 * options:
	 *   - flats
	 *   - posts
	 * ---
	 *
	 * [--[no-]pages]
	 * : Create Home/Blog pages and set them as the front and posts pages (default).
	 * Use --no-pages to leave the Reading settings alone.
	 *
	 * ## EXAMPLES
	 *
	 *     wp rentnest-core demo
	 *     wp rentnest-core demo --reset
	 *     wp rentnest-core demo --only=posts
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			WP_CLI::error( 'The PHP GD extension is needed to draw the demo images.' );
		}

		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'reset', false ) ) {
			$this->remove();
		}

		$only = $assoc_args['only'] ?? '';
		if ( 'posts' !== $only ) {
			$this->flats();
		}
		if ( 'flats' !== $only ) {
			$this->posts();
		}
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'pages', true ) ) {
			$this->pages();
		}

		flush_rewrite_rules( false );
		WP_CLI::success( 'Demo content is ready: ' . home_url( '/' ) );
	}

	/**
	 * Delete everything earlier runs created, including attachments.
	 *
	 * @return void
	 */
	private function remove() {
		$ids         = get_posts(
			[
				'post_type'      => [ 'flat', 'post', 'page' ],
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'no_found_rows'  => true,
			]
		);
		$attachments = get_posts(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'no_found_rows'  => true,
			]
		);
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
		foreach ( [ 'category', 'post_tag' ] as $taxonomy ) {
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
		WP_CLI::log( sprintf( 'Removed %d demo posts and %d demo images.', count( $ids ), count( $attachments ) ) );
	}

	/**
	 * One flat per floor. Floors that already have a flat are skipped.
	 *
	 * @return void
	 */
	private function flats() {
		$taken = [];
		foreach ( get_posts(
			[
				'post_type'      => 'flat',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			]
		) as $id ) {
			$taken[ (int) rentnest_core_get( $id, 'floor' ) ] = get_the_title( $id );
		}

		foreach ( $this->flat_data() as $flat ) {
			$floor = $flat['meta']['floor'];
			if ( isset( $taken[ $floor ] ) ) {
				WP_CLI::log( sprintf( 'Floor %d already has “%s”; skipped.', $floor, $taken[ $floor ] ) );
				continue;
			}

			$id = wp_insert_post(
				[
					'post_type'    => 'flat',
					'post_status'  => 'publish',
					'post_title'   => $flat['title'],
					'post_name'    => $flat['slug'],
					'post_excerpt' => $flat['excerpt'],
					'post_content' => $this->paragraphs( $flat['content'] ),
					'meta_input'   => [ self::MARK => 1 ],
				],
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( $flat['title'] . ': ' . $id->get_error_message() );
				continue;
			}

			foreach ( $flat['meta'] as $key => $value ) {
				if ( 'floor' !== $key ) {
					update_post_meta( $id, rentnest_core_meta_key( $key ), $value );
				}
			}
			rentnest_core_set_flat_floor( $id, $floor ); // Floor taxonomy; also sets the floor number.

			$palette = $flat['palette'];
			$hero    = $this->photo( $flat['hero'], $flat['slug'], $flat['title'], $id );
			if ( ! $hero ) {
				$hero = $this->image( $flat['slug'] . '-hero', $flat['title'], $palette, $floor, 1920, 1200, $id );
			}
			set_post_thumbnail( $id, $hero );

			$gallery = [];
			$i       = 0;
			foreach ( $flat['gallery'] as $room => $file ) {
				$alt  = $flat['title'] . ' – ' . $room;
				$slug = $flat['slug'] . '-' . sanitize_title( $room );
				// Reuse the hero attachment when the gallery shows the same photo.
				$att = ( $file === $flat['hero'] && $hero ) ? $hero : $this->photo( $file, $slug, $alt, $id );
				if ( ! $att ) {
					$att = $this->image( $slug, $alt, $this->shift( $palette, $i + 1 ), $i + 2, 1600, 1066, $id );
				}
				$gallery[] = $att;
				++$i;
			}
			update_post_meta( $id, rentnest_core_meta_key( 'gallery' ), implode( ',', array_filter( $gallery ) ) );

			WP_CLI::log( sprintf( 'Flat: %s (floor %d, %s)', $flat['title'], $floor, $flat['meta']['status'] ) );
		}
	}

	/**
	 * Blog posts with categories, tags and featured images, dated over recent weeks.
	 *
	 * @return void
	 */
	private function posts() {
		$author = (int) ( get_users(
			[
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			]
		)[0] ?? 0 );

		foreach ( $this->post_data() as $i => $post ) {
			if ( get_page_by_path( $post['slug'], OBJECT, 'post' ) ) {
				WP_CLI::log( sprintf( 'Post “%s” already exists; skipped.', $post['title'] ) );
				continue;
			}

			$date = gmdate( 'Y-m-d H:i:s', strtotime( '-' . ( 4 + $i * 9 ) . ' days 09:30', time() ) );
			$id   = wp_insert_post(
				[
					'post_type'     => 'post',
					'post_status'   => 'publish',
					'post_author'   => $author,
					'post_title'    => $post['title'],
					'post_name'     => $post['slug'],
					'post_excerpt'  => $post['excerpt'],
					'post_content'  => $post['content'],
					'post_date'     => get_date_from_gmt( $date ),
					'post_date_gmt' => $date,
					'meta_input'    => [ self::MARK => 1 ],
				],
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( $post['title'] . ': ' . $id->get_error_message() );
				continue;
			}

			wp_set_post_categories( $id, [ $this->term( $post['category'], 'category' ) ] );
			wp_set_post_tags( $id, $post['tags'] );
			foreach ( $post['tags'] as $tag ) {
				$this->term( $tag, 'post_tag' );
			}
			if ( ! empty( $post['sticky'] ) ) {
				stick_post( $id );
			}

			$thumb = $this->photo( $post['photo'] ?? '', $post['slug'], $post['title'], $id );
			set_post_thumbnail( $id, $thumb ? $thumb : $this->image( $post['slug'], $post['title'], $post['palette'], $i + 1, 1600, 1066, $id ) );
			WP_CLI::log( 'Post: ' . $post['title'] );
		}
	}

	/**
	 * A Home and a Blog page so the blog index (home.html) is reachable.
	 * Leaves the Reading settings alone if the site already uses a static front page.
	 *
	 * @return void
	 */
	private function pages() {
		if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_for_posts' ) ) {
			WP_CLI::log( 'Reading settings already use a static front page; left unchanged.' );
			return;
		}

		$home = $this->page( 'home', 'Home', '' );
		$blog = $this->page( 'blog', 'Blog', '' );
		if ( $home && $blog ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $home );
			update_option( 'page_for_posts', $blog );
			WP_CLI::log( 'Reading settings: front page “Home”, posts page “Blog” (' . get_permalink( $blog ) . ').' );
		}
	}

	/**
	 * Find or create a demo page.
	 *
	 * @param string $slug    Slug.
	 * @param string $title   Title.
	 * @param string $content Content.
	 * @return int
	 */
	private function page( $slug, $title, $content ) {
		$existing = get_page_by_path( $slug );
		if ( $existing ) {
			return (int) $existing->ID;
		}
		$id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
				'meta_input'   => [ self::MARK => 1 ],
			]
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Find or create a term and mark it as demo content when created here.
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private function term( $name, $taxonomy ) {
		$found = term_exists( $name, $taxonomy );
		if ( $found ) {
			return (int) ( is_array( $found ) ? $found['term_id'] : $found );
		}
		$made = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $made ) ) {
			return 0;
		}
		add_term_meta( $made['term_id'], self::MARK, 1, true );
		return (int) $made['term_id'];
	}

	/**
	 * Wrap plain paragraphs in paragraph blocks.
	 *
	 * @param string[] $paragraphs Text.
	 * @return string
	 */
	private function paragraphs( $paragraphs ) {
		$out = [];
		foreach ( $paragraphs as $text ) {
			$out[] = "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->";
		}
		return implode( "\n\n", $out );
	}

	/**
	 * Rotate a palette so gallery images of one flat differ but stay related.
	 *
	 * @param array $palette Three hex colours.
	 * @param int   $step    How far to rotate.
	 * @return array
	 */
	private function shift( $palette, $step ) {
		$step = $step % count( $palette );
		return array_merge( array_slice( $palette, $step ), array_slice( $palette, 0, $step ) );
	}

	/**
	 * Draw a simple architectural illustration and add it to the media library.
	 *
	 * @param string $slug    File name without extension.
	 * @param string $title   Attachment title and alt text.
	 * @param array  $palette Sky top, sky bottom and building colours (hex).
	 * @param int    $variant Changes the building layout.
	 * @param int    $w       Width.
	 * @param int    $h       Height.
	 * @param int    $post_parent Post the image belongs to.
	 * @return int Attachment ID, 0 on failure.
	 */
	private function image( $slug, $title, $palette, $variant, $w, $h, $post_parent ) {
		$img = imagecreatetruecolor( $w, $h );
		if ( ! $img ) {
			return 0;
		}
		list( $top, $bottom, $building ) = array_map( [ $this, 'rgb' ], $palette );

		// Sky gradient.
		for ( $y = 0; $y < $h; $y++ ) {
			$t = $y / $h;
			$c = imagecolorallocate(
				$img,
				(int) ( $top[0] + ( $bottom[0] - $top[0] ) * $t ),
				(int) ( $top[1] + ( $bottom[1] - $top[1] ) * $t ),
				(int) ( $top[2] + ( $bottom[2] - $top[2] ) * $t )
			);
			imageline( $img, 0, $y, $w, $y, $c );
		}

		// Sun.
		$sun = imagecolorallocatealpha( $img, 255, 244, 214, 40 );
		imagefilledellipse( $img, (int) ( $w * [ 0.12, 0.22, 0.8, 0.9 ][ $variant % 4 ] ), (int) ( $h * 0.22 ), (int) ( $h * 0.18 ), (int) ( $h * 0.18 ), $sun );

		// Skyline in the back.
		$far = imagecolorallocatealpha( $img, $building[0], $building[1], $building[2], 85 );
		// Seeded from the slug so the same image is drawn on every run.
		$seed = crc32( $slug );
		$rand = static function ( $min, $max ) use ( &$seed ) {
			$seed = ( $seed * 1103515245 + 12345 ) & 0x7fffffff;
			return $min + $seed % ( $max - $min + 1 );
		};
		for ( $x = 0; $x < $w; ) {
			$bw = $rand( (int) ( $w * 0.05 ), (int) ( $w * 0.11 ) );
			$bh = $rand( (int) ( $h * 0.18 ), (int) ( $h * 0.42 ) );
			imagefilledrectangle( $img, $x, $h - $bh - (int) ( $h * 0.12 ), $x + $bw, $h, $far );
			$x += $bw + $rand( 4, 24 );
		}

		// The house: three floors, the highlighted floor brighter.
		$body   = imagecolorallocate( $img, $building[0], $building[1], $building[2] );
		$light  = imagecolorallocatealpha( $img, 255, 236, 186, 20 );
		$dark   = imagecolorallocatealpha( $img, 20, 24, 32, 70 );
		$hx     = (int) ( $w * 0.36 );
		$hw     = (int) ( $w * 0.36 );
		$floorh = (int) ( $h * 0.17 );
		$base   = $h - (int) ( $h * 0.12 );
		$roof   = $base - 3 * $floorh;
		imagefilledrectangle( $img, $hx, $roof, $hx + $hw, $base, $body );
		imagefilledpolygon(
			$img,
			[ $hx - (int) ( $w * 0.02 ), $roof, $hx + (int) ( $hw / 2 ), $roof - (int) ( $h * 0.12 ), $hx + $hw + (int) ( $w * 0.02 ), $roof ],
			$dark
		);
		$lit = ( ( $variant - 1 ) % 3 ) + 1;
		for ( $f = 1; $f <= 3; $f++ ) {
			$fy = $base - $f * $floorh;
			for ( $wi = 0; $wi < 4; $wi++ ) {
				$wx = $hx + (int) ( $hw * ( 0.08 + 0.23 * $wi ) );
				imagefilledrectangle( $img, $wx, $fy + (int) ( $floorh * 0.22 ), $wx + (int) ( $hw * 0.14 ), $fy + (int) ( $floorh * 0.78 ), $f === $lit ? $light : $dark );
			}
			imageline( $img, $hx, $fy, $hx + $hw, $fy, $dark );
		}

		// Ground.
		$ground = imagecolorallocatealpha( $img, 18, 22, 28, 30 );
		imagefilledrectangle( $img, 0, $base, $w, $h, $ground );

		$file = wp_tempnam( $slug . '.jpg' );
		imagejpeg( $img, $file, 82 );
		imagedestroy( $img );

		$id = media_handle_sideload(
			[
				'name'     => $slug . '.jpg',
				'tmp_name' => $file,
			],
			$post_parent,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			WP_CLI::warning( $slug . ': ' . $id->get_error_message() );
			return 0;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $title );
		update_post_meta( $id, self::MARK, 1 );
		return (int) $id;
	}

	/**
	 * Add a photo that already sits in wp-content/uploads to the media library.
	 *
	 * The file is copied, so the original stays where it is and WordPress makes
	 * its own resized versions. Returns 0 when the file is missing.
	 *
	 * @param string $relative    Path under the uploads folder, e.g. 2026/12/room.jpg.
	 * @param string $slug        File name for the copy, without extension.
	 * @param string $title       Attachment title and alt text.
	 * @param int    $post_parent Post the photo belongs to.
	 * @return int Attachment ID, 0 on failure.
	 */
	private function photo( $relative, $slug, $title, $post_parent ) {
		if ( ! $relative ) {
			return 0;
		}
		$uploads = wp_get_upload_dir();
		$source  = trailingslashit( $uploads['basedir'] ) . ltrim( $relative, '/' );
		if ( ! is_readable( $source ) ) {
			WP_CLI::log( sprintf( 'Photo %s not found; drawing a placeholder instead.', $relative ) );
			return 0;
		}

		$ext  = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
		$file = wp_tempnam( $slug . '.' . $ext );
		if ( ! copy( $source, $file ) ) {
			return 0;
		}

		$id = media_handle_sideload(
			[
				'name'     => $slug . '.' . $ext,
				'tmp_name' => $file,
			],
			$post_parent,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			WP_CLI::warning( $relative . ': ' . $id->get_error_message() );
			return 0;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $title );
		update_post_meta( $id, self::MARK, 1 );
		return (int) $id;
	}

	/**
	 * Hex colour to RGB.
	 *
	 * @param string $hex Colour such as #1d3557.
	 * @return int[]
	 */
	private function rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		return [ hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ];
	}

	/**
	 * The three demo flats, one per floor, each in a different availability state.
	 *
	 * `hero` and `gallery` photos are paths under wp-content/uploads; a missing photo
	 * is replaced by a drawn illustration in the flat's palette.
	 *
	 * @return array
	 */
	private function flat_data() {
		$common_rules = "No smoking inside the flat or on the stairs\nPets by arrangement with the owner\nQuiet hours 10 pm – 7 am\nMinimum lease 12 months; renewals by mutual agreement\nOne month’s written notice to move out\nNo subletting or short-term holiday lets\nBins out on Tuesday and Friday evenings";

		return [
			[
				'title'   => 'Garden Flat',
				'slug'    => 'garden-flat',
				'excerpt' => 'A calm two-bedroom on the ground floor, full of plants and morning light, with its own patio and the shared garden outside.',
				'palette' => [ '#a8dadc', '#f1faee', '#457b9d' ],
				'hero'    => '2026/12/flat-garden-flat-living-room.jpg',
				'gallery' => [
					'Living room'  => '2026/12/flat-garden-flat-living-room.jpg',
					'Sitting area' => '2026/12/flat-garden-flat-sitting-area.jpg',
					'Bathroom'     => '2026/12/flat-garden-flat-bathroom.jpg',
					'Lounge'       => '2026/04/desk-table-wood-white-floor-interior-722668-pxhere.com_.jpg',
				],
				'content' => [
					'The Garden Flat is the quietest home in the house. The living room has built-in shelves, warm oak floors and a tall window onto the garden, and it gets the best of the morning sun.',
					'A second sitting area by the front windows fits a sofa and reading chairs. The kitchen has a gas hob, an oven, a small dining table and a washing-machine connection.',
					'Both bedrooms fit a double bed and a wardrobe. The bright white bathroom, with its black-and-white chequered floor, was refitted last year.',
					'Step out of the back door onto your own paved patio and the shared lawn. It suits a couple or a small family who want outdoor space without the upkeep of a house.',
				],
				'meta'    => [
					'floor'          => 1,
					'status'         => 'available',
					'intro'          => 'Two bedrooms, plants in every window, a private patio and the garden right outside the door.',
					'rent'           => 32000,
					'deposit'        => 64000,
					'currency'       => 'NPR',
					'bedrooms'       => 2,
					'bathrooms'      => 1,
					'area'           => 850,
					'area_unit'      => 'sq ft',
					'kitchen_living' => 'Kitchen with a small dining table; living room with built-in shelves facing the garden',
					'furnishing'     => 'semi',
					'parking'        => 'One car space in the gated front courtyard',
					'water'          => '24-hour municipal supply with 2,000-litre rooftop tank backup',
					'electricity'    => 'Separate meter; inverter backup for lights and Wi-Fi',
					'internet'       => 'Fibre ready, up to 300 Mbps',
					'facilities'     => "Private patio\nShared garden\nWashing-machine connection\nBuilt-in shelving\nStorage room\nCCTV at the gate",
					'house_rules'    => $common_rules,
					'max_occupants'  => 4,
				],
			],
			[
				'title'   => 'Parlor Floor Flat',
				'slug'    => 'parlor-floor-flat',
				'excerpt' => 'High ceilings, tall windows and a white kitchen with a breakfast island: the brightest flat in the house, fully furnished.',
				'palette' => [ '#ffb4a2', '#ffe5d9', '#6d6875' ],
				'hero'    => '2026/12/flat-parlor-floor-flat-living-room.jpg',
				'gallery' => [
					'Living room'      => '2026/12/flat-parlor-floor-flat-living-room.jpg',
					'Kitchen'          => '2026/12/flat-parlor-floor-flat-kitchen.jpg',
					'Open-plan living' => '2026/12/flat-parlor-floor-flat-open-plan-living-and-kitchen.jpg',
				],
				'content' => [
					'The middle floor has the tallest ceilings in the house. A run of tall windows fills the living room with light from morning to evening, and the wide-plank floors run right through the flat.',
					'The white kitchen has a breakfast island with stools, a gas hob, an oven, a dishwasher and a full-height fridge. It opens onto a dining and lounge area, so cooking never cuts you off from guests.',
					'Two bedrooms sit at the back, away from the street, with a shared bathroom between them. The flat comes fully furnished: move in with a suitcase.',
					'The current tenants move out soon. Send an inquiry now to book a viewing for when it is free.',
				],
				'meta'    => [
					'floor'          => 2,
					'status'         => 'soon',
					'available_from' => gmdate( 'Y-m-d', strtotime( '+6 weeks' ) ),
					'intro'          => 'Tall windows, high ceilings and a white island kitchen. Fully furnished and free from early next year.',
					'rent'           => 36000,
					'deposit'        => 72000,
					'currency'       => 'NPR',
					'bedrooms'       => 2,
					'bathrooms'      => 1,
					'area'           => 920,
					'area_unit'      => 'sq ft',
					'kitchen_living' => 'Open-plan kitchen with breakfast island, dining area and lounge',
					'furnishing'     => 'furnished',
					'parking'        => 'Two-wheeler parking in the courtyard',
					'water'          => '24-hour municipal supply with 2,000-litre rooftop tank backup',
					'electricity'    => 'Separate meter; inverter backup for lights and Wi-Fi',
					'internet'       => 'Fibre installed, 200 Mbps plan included in the rent',
					'facilities'     => "Fully furnished\nBreakfast island\nDishwasher\nHigh ceilings\nTall street-facing windows\nCCTV at the gate",
					'house_rules'    => $common_rules,
					'max_occupants'  => 3,
				],
			],
			[
				'title'   => 'Top Floor Flat',
				'slug'    => 'top-floor-flat',
				'excerpt' => 'The largest flat: three bedrooms, two bathrooms and a wall of windows with views across the city skyline.',
				'palette' => [ '#264653', '#e9c46a', '#2a9d8f' ],
				'hero'    => '2026/12/flat-top-floor-flat-living-room-with-skyline-views.jpg',
				'gallery' => [
					'Living room with skyline views' => '2026/12/flat-top-floor-flat-living-room-with-skyline-views.jpg',
					'Reading corner'                 => '2026/12/flat-top-floor-flat-reading-corner.jpg',
				],
				'content' => [
					'The top floor is the largest flat in the house. The living room wraps around two sides of the building, with a wall of windows that looks out over the rooftops to the city skyline.',
					'Three bedrooms, two bathrooms and a quiet reading corner make it ideal for a family or for anyone who works from home. The kitchen and dining area run along the back of the flat, with windows on both sides for a cross-breeze in summer.',
					'A solar water heater on the roof keeps the showers hot year-round.',
					'The flat is currently let. Photos and details stay up so you can see what becomes available; ask us to add you to the waiting list.',
				],
				'meta'    => [
					'floor'          => 3,
					'status'         => 'occupied',
					'intro'          => 'Three bedrooms, two bathrooms and a wall of windows over the city skyline.',
					'rent'           => 45000,
					'deposit'        => 90000,
					'currency'       => 'NPR',
					'bedrooms'       => 3,
					'bathrooms'      => 2,
					'area'           => 1180,
					'area_unit'      => 'sq ft',
					'kitchen_living' => 'Corner living room with skyline views; kitchen and dining along the back',
					'furnishing'     => 'unfurnished',
					'parking'        => 'One car space in the gated front courtyard',
					'water'          => '24-hour municipal supply with 2,000-litre rooftop tank backup',
					'electricity'    => 'Separate meter; solar water heater',
					'internet'       => 'Fibre ready, up to 300 Mbps',
					'facilities'     => "Skyline views\nSolar water heater\nReading corner\nTwo bathrooms\nCross-ventilation\nCCTV at the gate",
					'house_rules'    => $common_rules,
					'max_occupants'  => 5,
				],
			],
		];
	}

	/**
	 * Demo blog posts. `photo` is a path under wp-content/uploads (drawn if missing).
	 *
	 * @return array
	 */
	private function post_data() {
		$p     = static function ( $text ) {
			return "<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->\n\n";
		};
		$h     = static function ( $text ) {
			return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $text . "</h2>\n<!-- /wp:heading -->\n\n";
		};
		$list  = static function ( $items, $ordered = false ) {
			$tag = $ordered ? 'ol' : 'ul';
			$out = '<!-- wp:list' . ( $ordered ? ' {"ordered":true}' : '' ) . " -->\n<{$tag} class=\"wp-block-list\">";
			foreach ( $items as $item ) {
				$out .= "<!-- wp:list-item -->\n<li>" . $item . "</li>\n<!-- /wp:list-item -->";
			}
			return $out . "</{$tag}>\n<!-- /wp:list -->\n\n";
		};
		$quote = static function ( $text, $cite = '' ) {
			return "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->" . ( $cite ? '<cite>' . $cite . '</cite>' : '' ) . "</blockquote>\n<!-- /wp:quote -->\n\n";
		};

		return [
			[
				'title'    => 'Welcome to the house',
				'slug'     => 'welcome-to-the-house',
				'category' => 'News',
				'tags'     => [ 'The house', 'Neighbourhood' ],
				'palette'  => [ '#1d3557', '#a8dadc', '#e63946' ],
				'photo'    => '2026/12/flat-garden-flat-sitting-area.jpg',
				'sticky'   => true,
				'excerpt'  => 'Three flats, one on each floor, in a quiet street close to everything. Here is what to expect, and how renting from us works.',
				'content'  => $p( 'After a year of careful restoration, the house is ready for its first tenants. There are three flats, one on each floor: the <strong>Garden Flat</strong> on the ground floor, the <strong>Parlor Floor Flat</strong> in the middle and the <strong>Top Floor Flat</strong> under the roof.' )
					. $p( 'Each flat is a complete home with its own front door off the shared stairwell. We kept what made the house special (the high ceilings, the tall windows, the old oak floors) and replaced everything you never want to think about: the wiring, the plumbing, the roof and the windows.' )
					. $h( 'What every flat has' )
					. $list( [ 'Its own electricity meter, so you only pay for what you use', '24-hour water with a rooftop tank for backup', 'Fibre internet ready to connect', 'A gated courtyard with CCTV at the entrance', 'Access to the shared garden at the back' ] )
					. $h( 'How availability works' )
					. $p( 'Each flat shows its live status on the home page: available now, available from a date, reservation pending, occupied or under maintenance. When a flat is free you can book a viewing straight away. When it is not, you can send an inquiry or join the waiting list, and we will let you know as soon as anything changes.' )
					. $quote( 'We wanted to make homes we would happily live in ourselves: bright, quiet and looked after.', 'The owners' )
					. $p( 'Questions? Use the contact form at the bottom of the home page and we will get back to you within a day.' ),
			],
			[
				'title'    => 'Five things to check before you sign a lease',
				'slug'     => 'five-things-to-check-before-you-sign-a-lease',
				'category' => 'Renting tips',
				'tags'     => [ 'Lease', 'Checklist' ],
				'palette'  => [ '#f4a261', '#fefae0', '#264653' ],
				'photo'    => '2026/11/photo-1521587760476-6c12a4b040da.jpg',
				'excerpt'  => 'A short checklist that saves arguments later: the deposit, the notice period, utilities, repairs and the inventory.',
				'content'  => $p( 'A lease is easier to live with when the details are clear from day one. Most disputes between tenants and landlords come down to something nobody wrote down. Before you sign anything, with us or anyone else, make sure you know these five things.' )
					. $list(
						[
							'<strong>The deposit.</strong> How much is it, where is it held, and exactly when and how does it come back? Ask what can be deducted, and get it in writing.',
							'<strong>The notice period.</strong> How much warning does each side have to give, and can either side end the lease early? Ours is one month’s written notice.',
							'<strong>Utilities.</strong> Which bills are yours, which are included, and are the meters separate? Shared meters are the most common cause of arguments.',
							'<strong>Repairs.</strong> Who do you call, and how quickly are urgent problems fixed? A leaking pipe at midnight should not be a negotiation.',
							'<strong>The inventory.</strong> A signed list, with dated photos, of everything in the flat and its condition on the day you move in.',
						],
						true
					)
					. $h( 'Our approach' )
					. $p( 'Every flat in the house comes with a plain-language agreement covering all five points, plus a photo inventory we walk through together on moving day. Ask for a copy before your viewing if you would like to read it in advance; there is no pressure to sign on the day.' ),
			],
			[
				'title'    => 'A walk around the neighbourhood',
				'slug'     => 'a-walk-around-the-neighbourhood',
				'category' => 'Neighbourhood',
				'tags'     => [ 'Neighbourhood', 'Local guide', 'Food' ],
				'palette'  => [ '#8ecae6', '#ffffff', '#219ebc' ],
				'photo'    => '2026/11/photo-1488459716781-31db52582fe9.jpg',
				'excerpt'  => 'Bakeries, a Saturday market, two parks and a bus stop at the corner: everything you need is within ten minutes on foot.',
				'content'  => $p( 'One of the best things about the house is what is around it. Turn left out of the gate and within five minutes you reach the main road, the bus stop and a row of small, family-run shops that have been there for decades.' )
					. $h( 'The Saturday market' )
					. $p( 'Every Saturday morning the square fills with stalls of seasonal vegetables, fruit, fresh herbs, spices and flowers, most of it grown within an hour of the city. Go early for the best choice, or late for the best prices.' )
					. $h( 'Within ten minutes on foot' )
					. $list( [ 'Two bakeries and a café that opens at 7 am', 'A pharmacy, a clinic and two grocery stores', 'A small park with a playground, and a larger one with a running track', 'A post office, two banks and an ATM', 'A hardware shop that will cut keys while you wait' ] )
					. $quote( 'We moved in for the light and stayed for the street. Everything we need is a short walk away.', 'A former tenant' )
					. $p( 'Schools, a gym and the city centre are a short ride away by bus, bike or scooter.' ),
			],
			[
				'title'    => 'Getting the house ready for the monsoon',
				'slug'     => 'getting-the-house-ready-for-the-monsoon',
				'category' => 'Maintenance',
				'tags'     => [ 'Maintenance', 'Seasonal' ],
				'palette'  => [ '#495867', '#bdd5ea', '#577399' ],
				'photo'    => '2026/11/photo-1504608524841-42fe6f032b4b.jpg',
				'excerpt'  => 'Gutters cleared, the roof resealed and a new pump for the water tank: this year’s pre-monsoon work, and what to tell us about.',
				'content'  => $p( 'Every year, before the rains arrive, we do a full round of maintenance so nobody has to think about leaks in July. Here is what we did this year.' )
					. $list( [ 'Cleared and re-fixed every gutter and downpipe', 'Resealed the roof and the top-floor window frames', 'Replaced the pump on the rooftop water tank and cleaned the tank', 'Checked the courtyard drains and cleared the garden soakaway', 'Trimmed the trees along the garden wall away from the cables' ] )
					. $h( 'What you can do' )
					. $p( 'Keep balcony and patio drains free of leaves, close windows when you go out on stormy afternoons, and run a dehumidifier or open windows on dry days to keep cupboards fresh.' )
					. $p( 'If you notice damp, a drip or a stain on a ceiling, tell us straight away using the contact form. Small problems are much easier and cheaper to fix early, and you will never be charged for wear and tear caused by the weather.' ),
			],
			[
				'title'    => 'Furnished, semi-furnished or unfurnished?',
				'slug'     => 'furnished-semi-furnished-or-unfurnished',
				'category' => 'Renting tips',
				'tags'     => [ 'Furnishing', 'Moving in' ],
				'palette'  => [ '#cdb4db', '#fff1e6', '#6d597a' ],
				'photo'    => '2026/04/desk-table-wood-white-floor-interior-722668-pxhere.com_.jpg',
				'excerpt'  => 'What each option includes in our flats, what it costs you up front, and how to choose the one that fits how long you plan to stay.',
				'content'  => $p( 'Our three flats are deliberately different, so you can choose the set-up that suits you rather than paying for furniture you do not need.' )
					. $h( 'What each option includes' )
					. $list(
						[
							'<strong>Furnished</strong> (Parlor Floor Flat): beds, mattresses, sofa, dining table and chairs, wardrobes, fridge, dishwasher and washing machine. Move in with a suitcase.',
							'<strong>Semi-furnished</strong> (Garden Flat): kitchen appliances, built-in shelves, wardrobes and curtains. Bring your own beds and sofa.',
							'<strong>Unfurnished</strong> (Top Floor Flat): a fitted kitchen with hob and oven; everything else is yours to choose.',
						]
					)
					. $h( 'How to choose' )
					. $p( 'As a rule of thumb, furnished suits stays of up to two years, people moving from abroad and anyone who does not want to buy furniture. Unfurnished suits people who plan to settle in and already have the things that make a place feel like home.' )
					. $p( 'Semi-furnished sits in between: the expensive, awkward items (appliances and storage) are there, and you bring the pieces you care about.' ),
			],
			[
				'title'    => 'How to book a viewing',
				'slug'     => 'how-to-book-a-viewing',
				'category' => 'News',
				'tags'     => [ 'Viewings', 'Moving in' ],
				'palette'  => [ '#2b2d42', '#edf2f4', '#ef233c' ],
				'photo'    => '2026/12/flat-parlor-floor-flat-open-plan-living-and-kitchen.jpg',
				'excerpt'  => 'Pick a flat, send the short form and we will reply with times. Here is exactly what happens next.',
				'content'  => $p( 'Booking a viewing takes about a minute. Open the flat you are interested in and use the button under its status. What the button does depends on whether the flat is free.' )
					. $list( [ '<strong>Available now</strong>: book a viewing and choose a preferred date and time.', '<strong>Available from a date</strong>: send an inquiry and we will hold a viewing slot close to that date.', '<strong>Reservation pending</strong>: join the waiting list in case the current booking falls through.', '<strong>Occupied</strong>: the flat is let. Send a general inquiry and we will tell you when it is coming up.' ] )
					. $h( 'After you send the form' )
					. $list( [ 'We reply within one working day with a few times to choose from.', 'Viewings take about twenty minutes, and you are welcome to bring someone along.', 'If you like the flat, we send you the agreement to read at home. There is no pressure to decide on the day.' ], true )
					. $p( 'Availability is checked again when you send a request, so you will never be offered a flat that has just been taken.' ),
			],
			[
				'title'    => 'Spring in the shared garden',
				'slug'     => 'spring-in-the-shared-garden',
				'category' => 'Garden',
				'tags'     => [ 'Garden', 'Seasonal' ],
				'palette'  => [ '#606c38', '#fefae0', '#283618' ],
				'photo'    => '2026/11/photo-1416879595882-3373a0480b5b.jpg',
				'excerpt'  => 'New beds for herbs and vegetables, a compost corner and a watering rota: what is happening in the garden this season.',
				'content'  => $p( 'The garden behind the house is shared by all three flats, and this spring it is getting some attention. We have dug two new raised beds along the sunny wall, one for herbs and one for vegetables, and anyone in the house is welcome to plant in them.' )
					. $h( 'What we have planted' )
					. $list( [ 'Mint, coriander, basil and chives by the kitchen door', 'Tomatoes, chillies and spinach in the vegetable bed', 'Marigolds along the edges to keep pests away', 'A climbing jasmine on the back fence' ] )
					. $h( 'Compost and watering' )
					. $p( 'There is now a compost bin in the far corner for vegetable peelings and garden waste (no cooked food, please). A tap and a hose are next to the patio, and a simple watering rota is pinned inside the stairwell for the dry weeks before the monsoon.' )
					. $p( 'If you would like to grow something in particular, tell us and we will pick up the seeds.' ),
			],
			[
				'title'    => 'Getting around without a car',
				'slug'     => 'getting-around-without-a-car',
				'category' => 'Neighbourhood',
				'tags'     => [ 'Neighbourhood', 'Transport' ],
				'palette'  => [ '#22223b', '#c9ada7', '#4a4e69' ],
				'photo'    => '2026/11/photo-1485965120184-e220f721d03e.jpg',
				'excerpt'  => 'Buses, bikes and the walk into town: how tenants get around, and where to keep your bicycle.',
				'content'  => $p( 'Most of our tenants do not own a car, and the house is well placed for it. The bus stop at the corner of the street has services into the city centre every ten minutes during the day, and the ride takes about twenty minutes.' )
					. $h( 'By bike' )
					. $p( 'The roads around the house are quiet and mostly flat, and a bike is the quickest way to the market, the parks and the shops on the main road. There is covered, lockable bike parking in the courtyard for every flat; ask us for a key when you move in.' )
					. $h( 'Taxis and ride-hailing' )
					. $p( 'Taxis wait at the main road, and ride-hailing drivers find the house easily. Use the gate on the street side as the pick-up point.' )
					. $quote( 'I sold my car six months after moving in. Between the bus and the bike I never missed it.', 'Top Floor Flat tenant' ),
			],
			[
				'title'    => 'Three easy weekend walks from the house',
				'slug'     => 'three-easy-weekend-walks-from-the-house',
				'category' => 'Neighbourhood',
				'tags'     => [ 'Neighbourhood', 'Local guide', 'Outdoors' ],
				'palette'  => [ '#2d6a4f', '#d8f3dc', '#1b4332' ],
				'photo'    => '2026/11/photo-1501854140801-50d01698950b.jpg',
				'excerpt'  => 'Green hills are closer than you think. Three walks you can start from the bus stop on a Saturday morning.',
				'content'  => $p( 'Living in the city does not mean giving up the outdoors. The hills around the valley are a short bus ride away, and on a clear morning you can see them from the top floor of the house.' )
					. $list(
						[
							'<strong>The ridge loop</strong> (2 hours, easy): a gentle path along the nearest ridge with views back over the city. Good for a first walk.',
							'<strong>The forest trail</strong> (3–4 hours, moderate): shaded paths through pine and rhododendron forest to a small temple at the top. Best in spring, when the rhododendrons flower.',
							'<strong>The terraces</strong> (half a day, moderate): down through terraced fields and villages to a tea house by the river, then the bus home.',
						],
						true
					)
					. $p( 'Take water, a light rain jacket from June to September, and leave early to beat the afternoon clouds. Ask us at the house for directions to the bus; we are always happy to share our favourite routes.' ),
			],
		];
	}
}

WP_CLI::add_command( 'rentnest-core demo', 'RentNest_Core_Demo_Command' );
