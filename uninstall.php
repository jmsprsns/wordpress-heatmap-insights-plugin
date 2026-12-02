<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: remove its data.
 *
 * Drops the four heatmap tables and the plugin's options and scheduled
 * clean-up, on every site of a network. (Deactivating keeps everything.)
 *
 * @package WHIP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove one site's data.
 *
 * @return void
 */
function whip_uninstall_site() {
	global $wpdb;

	foreach ( array( 'views', 'clicks', 'scroll', 'elements' ) as $name ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'whip_' . $name ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	delete_option( 'whip_settings' );
	delete_option( 'whip_db_version' );
	wp_clear_scheduled_hook( 'whip_daily_cleanup' );
}

if ( is_multisite() && function_exists( 'get_sites' ) ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $whip_site ) {
		switch_to_blog( $whip_site );
		whip_uninstall_site();
		restore_current_blog();
	}
} else {
	whip_uninstall_site();
}

// Plugin Update Checker's cached update state.
delete_site_option( 'external_updates-wordpress-heatmap-insights-plugin' );
