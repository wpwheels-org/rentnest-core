<?php
/**
 * Demo content for local development and theme previews: `wp rentnest-core demo`.
 *
 * Creates one flat per floor (all fields, photos, gallery) and a set of blog posts with
 * categories, tags and featured images. Everything it creates is marked with the
 * `_rentnest_demo` meta key so it can be removed again with `--reset`.
 * Images are drawn locally with GD; nothing is downloaded.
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
				'post_type'      => 'any',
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
				update_post_meta( $id, rentnest_core_meta_key( $key ), $value );
			}

			$palette = $flat['palette'];
			set_post_thumbnail( $id, $this->image( $flat['slug'] . '-hero', $flat['title'], $palette, $floor, 1920, 1200, $id ) );

			$gallery = [];
			foreach ( $flat['gallery'] as $i => $room ) {
				$gallery[] = $this->image( $flat['slug'] . '-' . sanitize_title( $room ), $flat['title'] . ' – ' . $room, $this->shift( $palette, $i + 1 ), $i + 2, 1600, 1066, $id );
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

			set_post_thumbnail( $id, $this->image( $post['slug'], $post['title'], $post['palette'], $i + 1, 1600, 1066, $id ) );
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
	 * @return array
	 */
	private function flat_data() {
		$common_rules = "No smoking inside the flat\nPets by arrangement with the owner\nQuiet hours 10 pm – 7 am\nMinimum lease 12 months\nOne month’s notice to move out";

		return [
			[
				'title'   => 'Garden Flat',
				'slug'    => 'garden-flat',
				'excerpt' => 'Ground-floor two-bedroom with its own patio and direct access to the shared garden.',
				'palette' => [ '#a8dadc', '#f1faee', '#457b9d' ],
				'gallery' => [ 'Living room', 'Kitchen', 'Main bedroom', 'Patio' ],
				'content' => [
					'The Garden Flat opens straight onto a private paved patio and the shared lawn behind the house. Morning light comes through the kitchen; the living room faces the garden for quiet afternoons.',
					'Both bedrooms fit a double bed and a wardrobe. The bathroom was refitted last year with a walk-in shower, and there is a separate laundry corner with a washing-machine connection.',
					'It suits a couple or a small family who want outdoor space without the upkeep of a house.',
				],
				'meta'    => [
					'floor'          => 1,
					'status'         => 'available',
					'intro'          => 'Two bedrooms, a private patio and the garden right outside the door.',
					'rent'           => 32000,
					'deposit'        => 64000,
					'currency'       => 'NPR',
					'bedrooms'       => 2,
					'bathrooms'      => 1,
					'area'           => 850,
					'area_unit'      => 'sq ft',
					'kitchen_living' => 'Open kitchen with dining corner; separate living room facing the garden',
					'furnishing'     => 'semi',
					'parking'        => 'One car space in the front courtyard',
					'water'          => '24-hour municipal supply with rooftop tank backup',
					'electricity'    => 'Separate meter; inverter backup for lights',
					'internet'       => 'Fibre ready, up to 300 Mbps',
					'facilities'     => "Private patio\nGarden access\nWasher connection\nStorage room\nCCTV at the gate",
					'house_rules'    => $common_rules,
					'max_occupants'  => 4,
				],
			],
			[
				'title'   => 'Parlor Floor Flat',
				'slug'    => 'parlor-floor-flat',
				'excerpt' => 'High ceilings, a bay window and a balcony over the quiet street.',
				'palette' => [ '#ffb4a2', '#ffe5d9', '#6d6875' ],
				'gallery' => [ 'Bay window', 'Kitchen', 'Bedroom', 'Balcony' ],
				'content' => [
					'The middle floor has the tallest ceilings in the house and a wide bay window that fills the living room with light all day. A narrow balcony looks over the tree-lined street.',
					'The kitchen has a gas hob, oven and plenty of cupboard space. Two bedrooms sit at the back of the flat, away from the street, with a shared bathroom between them.',
					'The current tenant moves out soon; register now to be first in line.',
				],
				'meta'    => [
					'floor'          => 2,
					'status'         => 'soon',
					'available_from' => gmdate( 'Y-m-d', strtotime( '+6 weeks' ) ),
					'intro'          => 'The brightest rooms in the house, with a bay window and a street-side balcony.',
					'rent'           => 36000,
					'deposit'        => 72000,
					'currency'       => 'NPR',
					'bedrooms'       => 2,
					'bathrooms'      => 1,
					'area'           => 920,
					'area_unit'      => 'sq ft',
					'kitchen_living' => 'Separate kitchen; living room with bay window',
					'furnishing'     => 'furnished',
					'parking'        => 'Two-wheeler parking',
					'water'          => '24-hour municipal supply with rooftop tank backup',
					'electricity'    => 'Separate meter; inverter backup for lights',
					'internet'       => 'Fibre installed, 200 Mbps plan included',
					'facilities'     => "Balcony\nBay window\nFully furnished\nGas hob and oven\nCCTV at the gate",
					'house_rules'    => $common_rules,
					'max_occupants'  => 3,
				],
			],
			[
				'title'   => 'Top Floor Flat',
				'slug'    => 'top-floor-flat',
				'excerpt' => 'Three bedrooms under the roof with private access to the terrace and city views.',
				'palette' => [ '#264653', '#e9c46a', '#2a9d8f' ],
				'gallery' => [ 'Living room', 'Terrace', 'Kitchen', 'Study' ],
				'content' => [
					'The top floor is the largest flat in the house: three bedrooms, two bathrooms and a study nook under the sloping roof. Stairs lead up to a private terrace with views across the city to the hills.',
					'The open-plan kitchen and living room run the full width of the house, with windows on both sides for a cross-breeze in summer.',
					'The flat is currently let. Photos and details stay up so you can see what becomes available.',
				],
				'meta'    => [
					'floor'          => 3,
					'status'         => 'occupied',
					'intro'          => 'Three bedrooms, a private roof terrace and views to the hills.',
					'rent'           => 45000,
					'deposit'        => 90000,
					'currency'       => 'NPR',
					'bedrooms'       => 3,
					'bathrooms'      => 2,
					'area'           => 1180,
					'area_unit'      => 'sq ft',
					'kitchen_living' => 'Open-plan kitchen and living room across the full width',
					'furnishing'     => 'unfurnished',
					'parking'        => 'One car space in the front courtyard',
					'water'          => '24-hour municipal supply with rooftop tank backup',
					'electricity'    => 'Separate meter; solar water heater',
					'internet'       => 'Fibre ready, up to 300 Mbps',
					'facilities'     => "Private roof terrace\nSolar water heater\nStudy nook\nTwo bathrooms\nCity views",
					'house_rules'    => $common_rules,
					'max_occupants'  => 5,
				],
			],
		];
	}

	/**
	 * Demo blog posts.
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
		$list  = static function ( $items ) {
			$out = "<!-- wp:list -->\n<ul class=\"wp-block-list\">";
			foreach ( $items as $item ) {
				$out .= "<!-- wp:list-item -->\n<li>" . $item . "</li>\n<!-- /wp:list-item -->";
			}
			return $out . "</ul>\n<!-- /wp:list -->\n\n";
		};
		$quote = static function ( $text ) {
			return "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->\n\n";
		};

		return [
			[
				'title'    => 'Welcome to the house',
				'slug'     => 'welcome-to-the-house',
				'category' => 'News',
				'tags'     => [ 'The house', 'Neighbourhood' ],
				'palette'  => [ '#1d3557', '#a8dadc', '#e63946' ],
				'sticky'   => true,
				'excerpt'  => 'Three flats, one on each floor, in a quiet street close to everything. Here is what to expect.',
				'content'  => $p( 'We have finished restoring the house and the three flats are ready to let: the Garden Flat on the ground floor, the Parlor Floor Flat in the middle and the Top Floor Flat under the roof.' )
					. $p( 'Each floor is one self-contained flat with its own entrance from the shared stairwell. The building has a gated courtyard, CCTV at the entrance and a shared garden at the back.' )
					. $h( 'How availability works' )
					. $p( 'Every flat shows its live status on the home page: available now, available from a date, reservation pending, occupied or under maintenance. When a flat is free you can book a viewing straight away; when it is not, you can join the waiting list.' )
					. $p( 'Questions? Use the contact form at the bottom of the home page and we will get back to you within a day.' ),
			],
			[
				'title'    => 'Five things to check before you sign a lease',
				'slug'     => 'five-things-to-check-before-you-sign-a-lease',
				'category' => 'Renting tips',
				'tags'     => [ 'Lease', 'Checklist' ],
				'palette'  => [ '#f4a261', '#fefae0', '#264653' ],
				'excerpt'  => 'A short checklist that saves arguments later: deposit, notice period, utilities, repairs and inventory.',
				'content'  => $p( 'A lease is easier to live with when the details are clear from day one. Before you sign, make sure you know:' )
					. $list(
						[
							'<strong>The deposit</strong>: how much, where it is held and when it comes back.',
							'<strong>The notice period</strong>: how much warning each side must give.',
							'<strong>Utilities</strong>: which bills are yours and whether meters are separate.',
							'<strong>Repairs</strong>: who to call, and how quickly urgent problems are fixed.',
							'<strong>The inventory</strong>: a signed list, with photos, of what is in the flat.',
						]
					)
					. $p( 'All of our flats come with a written agreement covering each of these points. Ask for a copy before your viewing if you want to read it in advance.' ),
			],
			[
				'title'    => 'A walk around the neighbourhood',
				'slug'     => 'a-walk-around-the-neighbourhood',
				'category' => 'Neighbourhood',
				'tags'     => [ 'Neighbourhood', 'Local guide' ],
				'palette'  => [ '#8ecae6', '#ffffff', '#219ebc' ],
				'excerpt'  => 'Bakeries, a Saturday market, two parks and a bus stop at the corner: everything within ten minutes on foot.',
				'content'  => $p( 'One of the best things about the house is what is around it. Turn left at the gate and in five minutes you reach the main road, the bus stop and a row of small shops.' )
					. $h( 'Within ten minutes on foot' )
					. $list( [ 'Two bakeries and a café that opens at 7 am', 'A Saturday morning fresh-produce market', 'A pharmacy, a clinic and two grocery stores', 'A small park with a playground, and a larger one with a running track' ] )
					. $quote( 'We moved in for the light and stayed for the street. Everything we need is a short walk away.' )
					. $p( 'Schools, a gym and the city centre are a short ride away by bus or scooter.' ),
			],
			[
				'title'    => 'Getting the house ready for the monsoon',
				'slug'     => 'getting-the-house-ready-for-the-monsoon',
				'category' => 'Maintenance',
				'tags'     => [ 'Maintenance', 'Seasonal' ],
				'palette'  => [ '#495867', '#bdd5ea', '#577399' ],
				'excerpt'  => 'Gutters cleared, the roof terrace resealed and a new pump for the water tank: this year’s pre-monsoon work.',
				'content'  => $p( 'Every year before the rains we do a round of maintenance so nobody has to think about leaks in July. This year’s list:' )
					. $list( [ 'Cleared and re-fixed all gutters and downpipes', 'Resealed the roof terrace and the top-floor window frames', 'Replaced the pump on the rooftop water tank', 'Trimmed the trees along the garden wall' ] )
					. $p( 'If you notice damp or a drip anywhere, tell us straight away using the contact form; small problems are much easier to fix early.' ),
			],
			[
				'title'    => 'Furnished, semi-furnished or unfurnished?',
				'slug'     => 'furnished-semi-furnished-or-unfurnished',
				'category' => 'Renting tips',
				'tags'     => [ 'Furnishing', 'Moving in' ],
				'palette'  => [ '#cdb4db', '#fff1e6', '#6d597a' ],
				'excerpt'  => 'What each option includes in our flats, and how to choose the one that fits how long you plan to stay.',
				'content'  => $p( 'Our three flats are deliberately different, so you can choose the set-up that suits you.' )
					. $h( 'What each option includes' )
					. $list(
						[
							'<strong>Furnished</strong> (Parlor Floor Flat): beds, sofa, dining table, wardrobes, fridge and washing machine. Move in with a suitcase.',
							'<strong>Semi-furnished</strong> (Garden Flat): kitchen appliances, wardrobes and curtains. Bring your own beds and sofa.',
							'<strong>Unfurnished</strong> (Top Floor Flat): kitchen fitted, everything else is yours to choose.',
						]
					)
					. $p( 'As a rule of thumb, furnished suits stays under two years; unfurnished suits people who plan to settle in.' ),
			],
			[
				'title'    => 'How to book a viewing',
				'slug'     => 'how-to-book-a-viewing',
				'category' => 'News',
				'tags'     => [ 'Viewings', 'Moving in' ],
				'palette'  => [ '#2b2d42', '#edf2f4', '#ef233c' ],
				'excerpt'  => 'Pick a flat, send the short form and we will reply with times. Here is what happens next.',
				'content'  => $p( 'Booking a viewing takes a minute. Open the flat you are interested in and use the button under its status.' )
					. $list( [ '<strong>Available now</strong>: book a viewing and choose a preferred date.', '<strong>Available from a date</strong>: send an inquiry and we will hold a viewing slot near that date.', '<strong>Reservation pending</strong>: join the waiting list in case the booking falls through.' ] )
					. $p( 'We reply to every request within one working day with a few times to choose from. Viewings take about twenty minutes and you are welcome to bring someone along.' ),
			],
		];
	}
}

WP_CLI::add_command( 'rentnest-core demo', 'RentNest_Core_Demo_Command' );
