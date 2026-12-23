<?php
/**
 * Plugin Name:       RentNest Core
 * Plugin URI:        https://wpwheels.com/plugins/rentnest-core/
 * Description:       Flat post type, availability fields, booking inquiries and dynamic blocks for the RentNest block theme.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            wpwheels
 * Author URI:        https://wpwheels.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rentnest-core
 * Domain Path:       /languages
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

define( 'RENTNEST_CORE_VERSION', '1.0.0' );
define( 'RENTNEST_CORE_FILE', __FILE__ );
define( 'RENTNEST_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'RENTNEST_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once RENTNEST_CORE_DIR . 'includes/fields.php';
require_once RENTNEST_CORE_DIR . 'includes/floors.php';
require_once RENTNEST_CORE_DIR . 'includes/status.php';
require_once RENTNEST_CORE_DIR . 'includes/post-type.php';
require_once RENTNEST_CORE_DIR . 'includes/metabox.php';
require_once RENTNEST_CORE_DIR . 'includes/inquiries.php';
require_once RENTNEST_CORE_DIR . 'includes/privacy.php';
require_once RENTNEST_CORE_DIR . 'includes/blocks.php';
require_once RENTNEST_CORE_DIR . 'includes/theme-notice.php';

register_activation_hook(
	__FILE__,
	static function () {
		rentnest_core_register_post_types();
		flush_rewrite_rules();
	}
);

register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
