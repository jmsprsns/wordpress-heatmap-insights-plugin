<?php
/**
 * Plugin Name:       WHIP (WordPress Heatmap Insights Plugin)
 * Plugin URI:        https://www.contentpowered.com
 * Description:       Click heatmaps, scroll maps and most-clicked elements for your pages, with no cookies and no personal data.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Author:            Content Powered
 * Author URI:        https://www.contentpowered.com/wordpress-plugins/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wordpress-heatmap-insights-plugin
 * Update URI:        https://github.com/jmsprsns/wordpress-heatmap-insights-plugin
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

// Version and repo are read from the header above, so a release only needs
// "Version" bumped and the GitHub repo lives in one place ("Update URI").
// The Update URI header also stops WordPress.org offering a same-slug plugin
// as an "update" that would overwrite this one.
$whip_headers = get_file_data(
	__FILE__,
	array(
		'version' => 'Version',
		'repo'    => 'Update URI',
	)
);

define( 'WHIP_VERSION', $whip_headers['version'] );
define( 'WHIP_REPO', $whip_headers['repo'] );
define( 'WHIP_FILE', __FILE__ );
define( 'WHIP_DIR', plugin_dir_path( __FILE__ ) );
define( 'WHIP_URL', plugin_dir_url( __FILE__ ) );

unset( $whip_headers );

require_once WHIP_DIR . 'includes/class-whip-icons.php';
require_once WHIP_DIR . 'includes/class-whip-updater.php';
require_once WHIP_DIR . 'includes/class-whip-menu.php';
require_once WHIP_DIR . 'includes/class-whip-feedback.php';
require_once WHIP_DIR . 'includes/class-whip-install.php';
require_once WHIP_DIR . 'includes/class-whip-store.php';
require_once WHIP_DIR . 'includes/class-whip-collect.php';
require_once WHIP_DIR . 'includes/class-whip-reports.php';
require_once WHIP_DIR . 'includes/class-whip-tracker.php';
require_once WHIP_DIR . 'includes/class-whip-admin.php';
require_once WHIP_DIR . 'includes/class-whip-plugin.php';

// Built right away, outside any hook, so WP-Cron background updates and
// remote management tools see new releases too (not only logged-in admins).
WHIP_Updater::init();

/**
 * Boot the plugin once all other plugins have loaded.
 *
 * @return WHIP_Plugin
 */
function whip_plugin() {
	return WHIP_Plugin::instance();
}
add_action( 'plugins_loaded', 'whip_plugin' );

/**
 * Create the tables and schedule the daily clean-up on activation. Sites that
 * get the plugin through an update are covered by WHIP_Install::maybe_install().
 *
 * @return void
 */
function whip_activate() {
	WHIP_Install::install();
}
register_activation_hook( WHIP_FILE, 'whip_activate' );

/**
 * Stop the daily clean-up when the plugin is deactivated. The data stays
 * (uninstall.php removes it when the plugin is deleted).
 *
 * @return void
 */
function whip_deactivate() {
	wp_clear_scheduled_hook( WHIP_Install::CRON );
}
register_deactivation_hook( WHIP_FILE, 'whip_deactivate' );
