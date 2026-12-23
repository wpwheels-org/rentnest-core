<?php
/**
 * Uninstall: remove applicants' personal data and the plugin's own settings.
 *
 * Flats, floors and their photos are site content, so they are kept: reinstalling
 * the plugin brings them back. Inquiries hold applicants' contact details and are
 * deleted.
 *
 * @package RentNestCore
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove inquiries and plugin options from the current site.
 *
 * @return void
 */
function rentnest_core_uninstall_site() {
	do {
		$ids = get_posts(
			[
				'post_type'        => 'flat_inquiry',
				'post_status'      => 'any',
				'fields'           => 'ids',
				'posts_per_page'   => 100,
				'no_found_rows'    => true,
				'suppress_filters' => false,
			]
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	} while ( $ids );

	delete_option( 'rentnest_core_floor_terms_version' );
	delete_option( 'rentnest_core_floors' );
}

// User meta is shared by every site of a network, so it is removed once.
delete_metadata( 'user', 0, 'rentnest_core_theme_notice_dismissed', '', true );

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids' ] ) as $rentnest_core_site ) {
		switch_to_blog( $rentnest_core_site ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- only the database is needed here.
		rentnest_core_uninstall_site();
		restore_current_blog();
	}
} else {
	rentnest_core_uninstall_site();
}
