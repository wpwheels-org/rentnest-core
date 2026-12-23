<?php
/**
 * Admin notice recommending the RentNest theme by wpwheels.
 *
 * The plugin's blocks are styled by the theme. The notice offers to activate the theme when
 * it is installed, and otherwise links to its page and to the Add Themes screen.
 *
 * The theme is matched by text domain, so it is recognised whatever its folder is called.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

const RENTNEST_CORE_THEME_NOTICE_META = 'rentnest_core_theme_notice_dismissed';

add_action( 'admin_notices', 'rentnest_core_theme_notice' );
add_action( 'admin_post_rentnest_core_dismiss_theme_notice', 'rentnest_core_dismiss_theme_notice' );

/**
 * Whether this is the RentNest theme.
 *
 * @param WP_Theme $theme Theme.
 * @return bool
 */
function rentnest_core_is_rentnest_theme( $theme ) {
	return $theme->exists() && 'rentnest' === $theme->get( 'TextDomain' );
}

/**
 * Find the installed RentNest theme that this site may use.
 *
 * @return WP_Theme|null
 */
function rentnest_core_installed_theme() {
	foreach ( wp_get_themes( [ 'allowed' => is_multisite() ? true : null ] ) as $theme ) {
		// Skip child themes; one may reuse the parent's text domain.
		if ( ! $theme->parent() && rentnest_core_is_rentnest_theme( $theme ) ) {
			return $theme;
		}
	}
	return null;
}

/**
 * Whether the notice belongs on the current screen: Dashboard, Plugins, Themes and the flat screens.
 *
 * @return bool
 */
function rentnest_core_theme_notice_screen() {
	$screen = get_current_screen();
	return $screen && (
		in_array( $screen->id, [ 'dashboard', 'plugins', 'themes' ], true )
		|| in_array( $screen->post_type, [ 'flat', 'flat_inquiry' ], true )
	);
}

/**
 * Show the notice until the theme (or a child of it) is active or the user dismisses it.
 *
 * @return void
 */
function rentnest_core_theme_notice() {
	if ( ! current_user_can( 'switch_themes' ) || ! rentnest_core_theme_notice_screen() ) {
		return;
	}
	if ( rentnest_core_is_rentnest_theme( wp_get_theme( get_template() ) ) || get_user_meta( get_current_user_id(), RENTNEST_CORE_THEME_NOTICE_META, true ) ) {
		return;
	}

	$theme = rentnest_core_installed_theme();
	if ( ! $theme && ! current_user_can( 'install_themes' ) ) {
		return;
	}

	$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=rentnest_core_dismiss_theme_notice' ), 'rentnest_core_dismiss_theme_notice' );
	?>
	<div class="notice notice-info">
		<p><strong><?php esc_html_e( 'RentNest Core works best with the official RentNest theme by wpwheels.', 'rentnest-core' ); ?></strong></p>
		<?php if ( $theme ) : ?>
			<p><?php esc_html_e( 'The theme is installed but not active. Activate it to get the full-screen, floor-by-floor design for your flats.', 'rentnest-core' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'themes.php?action=activate&stylesheet=' . rawurlencode( $theme->get_stylesheet() ) ), 'switch-theme_' . $theme->get_stylesheet() ) ); ?>"><?php esc_html_e( 'Activate RentNest', 'rentnest-core' ); ?></a>
		<?php else : ?>
			<?php
			/**
			 * Filter the address of the RentNest theme's page.
			 *
			 * @param string $url Theme page URL.
			 */
			$theme_url = apply_filters( 'rentnest_core_theme_url', 'https://wpwheels.com/themes/rentnest/' );
			?>
			<p><?php esc_html_e( 'Download the theme from wpwheels, then go to Add Themes, click “Upload Theme” and choose the ZIP file to get the full-screen, floor-by-floor design for your flats.', 'rentnest-core' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $theme_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get the RentNest theme', 'rentnest-core' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'rentnest-core' ); ?></span></a>
				<a class="button" href="<?php echo esc_url( is_multisite() ? network_admin_url( 'theme-install.php' ) : admin_url( 'theme-install.php' ) ); ?>"><?php esc_html_e( 'Go to Add Themes', 'rentnest-core' ); ?></a>
		<?php endif; ?>
				<a class="button button-link" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Don’t show again', 'rentnest-core' ); ?></a>
			</p>
	</div>
	<?php
}

/**
 * Remember that the current user dismissed the notice, then go back.
 *
 * @return void
 */
function rentnest_core_dismiss_theme_notice() {
	check_admin_referer( 'rentnest_core_dismiss_theme_notice' );
	if ( ! current_user_can( 'switch_themes' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'rentnest-core' ), 403 );
	}
	update_user_meta( get_current_user_id(), RENTNEST_CORE_THEME_NOTICE_META, 1 );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
