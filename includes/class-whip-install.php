<?php
/**
 * Creates and upgrades the tables, and runs the daily clean-up.
 *
 * Everything is stored as daily totals per page and device. No visitor, IP
 * address, cookie or session ID is ever stored, so there's nothing to look up
 * about a person.
 *
 *   whip_views     page views per day and device (hits: every beacon received, for the daily caps)
 *   whip_clicks    clicks per day, device and 10px spot (x from the page's centre, y from its top)
 *   whip_scroll    page views per day, device and deepest 5% of the page reached
 *   whip_elements  clicks per day, device and element (CSS path, link text, rage clicks)
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tables and clean-up.
 */
final class WHIP_Install {

	/**
	 * Schema version. Bump it after changing {@see schema()}.
	 */
	const DB_VERSION = '1';

	/**
	 * Option holding the installed schema version.
	 */
	const OPTION = 'whip_db_version';

	/**
	 * Daily clean-up hook.
	 */
	const CRON = 'whip_daily_cleanup';

	/**
	 * Table name with the site's prefix.
	 *
	 * @param string $name views, clicks, scroll or elements.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'whip_' . $name;
	}

	/**
	 * Create or upgrade the tables when the stored schema version is behind
	 * (updates don't run the activation hook), and keep the clean-up scheduled.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::OPTION ) ) {
			self::install();
		}

		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Create or upgrade the tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::schema() );

		// Record the version only once the tables exist, so a failed attempt is retried.
		$table = self::table( 'elements' );

		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_option( self::OPTION, self::DB_VERSION, true );
		}

		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * The tables, in dbDelta's format.
	 *
	 * @return string
	 */
	private static function schema() {
		global $wpdb;

		$collate  = $wpdb->get_charset_collate();
		$views    = self::table( 'views' );
		$clicks   = self::table( 'clicks' );
		$scroll   = self::table( 'scroll' );
		$elements = self::table( 'elements' );

		return "CREATE TABLE {$views} (
  post_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  device tinyint(1) unsigned NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (post_id,day,device),
  KEY day (day)
) {$collate};
CREATE TABLE {$clicks} (
  post_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  device tinyint(1) unsigned NOT NULL,
  x smallint(6) NOT NULL,
  y mediumint(8) unsigned NOT NULL,
  clicks int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (post_id,day,device,x,y),
  KEY day (day)
) {$collate};
CREATE TABLE {$scroll} (
  post_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  device tinyint(1) unsigned NOT NULL,
  depth tinyint(3) unsigned NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (post_id,day,device,depth),
  KEY day (day)
) {$collate};
CREATE TABLE {$elements} (
  post_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  device tinyint(1) unsigned NOT NULL,
  hash char(32) NOT NULL,
  selector varchar(255) NOT NULL DEFAULT '',
  label varchar(80) NOT NULL DEFAULT '',
  interactive tinyint(1) unsigned NOT NULL DEFAULT 0,
  clicks int(10) unsigned NOT NULL DEFAULT 0,
  rage int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (post_id,day,device,hash),
  KEY day (day)
) {$collate};";
	}

	/**
	 * Daily: delete totals older than the retention setting.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;

		$days   = (int) WHIP_Plugin::instance()->get_setting( 'retention' );
		$cutoff = gmdate( 'Y-m-d', time() - max( 7, $days ) * DAY_IN_SECONDS );

		foreach ( array( 'views', 'clicks', 'scroll', 'elements' ) as $name ) {
			$table = self::table( $name );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Delete every recorded total (Settings > Delete all heatmap data), or one page's.
	 *
	 * @param int $post_id Page to clear, or 0 for all.
	 * @return void
	 */
	public static function clear( $post_id = 0 ) {
		global $wpdb;

		foreach ( array( 'views', 'clicks', 'scroll', 'elements' ) as $name ) {
			$table = self::table( $name );

			if ( $post_id ) {
				$wpdb->delete( $table, array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} else {
				$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
	}
}
