<?php
/**
 * Adds to and reads the daily totals. Every write is an upsert that adds to a
 * counter, so the tables only ever hold totals, never individual visits.
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Totals tables access.
 */
final class WHIP_Store {

	/**
	 * Most click spots and elements returned for one heatmap.
	 */
	const MAX_SPOTS    = 20000;
	const MAX_ELEMENTS = 15;

	/**
	 * Add one beacon's worth of data.
	 *
	 * @param int   $post_id Page.
	 * @param int   $device  0 desktop, 1 tablet, 2 mobile.
	 * @param array $data    Checked data from WHIP_Collect: view (bool), depth (int|null),
	 *                       clicks ([x, y] pairs), elements ([selector, label, interactive, clicks, rage]).
	 * @return void
	 */
	public static function record( $post_id, $device, array $data ) {
		global $wpdb;

		$day = wp_date( 'Y-m-d' );

		// Every beacon counts as a hit (for the daily caps); the first one from a page view also counts the view.
		$view  = empty( $data['view'] ) ? 0 : 1;
		$table = WHIP_Install::table( 'views' );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (post_id, day, device, views, hits) VALUES (%d, %s, %d, %d, 1) ON DUPLICATE KEY UPDATE views = views + %d, hits = hits + 1", $post_id, $day, $device, $view, $view ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( isset( $data['depth'] ) && null !== $data['depth'] ) {
			$table = WHIP_Install::table( 'scroll' );
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (post_id, day, device, depth, views) VALUES (%d, %s, %d, %d, 1) ON DUPLICATE KEY UPDATE views = views + 1", $post_id, $day, $device, $data['depth'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		if ( ! empty( $data['clicks'] ) ) {
			$spots = array();

			foreach ( $data['clicks'] as $click ) {
				$key           = $click[0] . ':' . $click[1];
				$spots[ $key ] = isset( $spots[ $key ] ) ? array( $click[0], $click[1], $spots[ $key ][2] + 1 ) : array( $click[0], $click[1], 1 );
			}

			$rows = array();
			$args = array();

			foreach ( $spots as $spot ) {
				$rows[] = '(%d, %s, %d, %d, %d, %d)';
				array_push( $args, $post_id, $day, $device, $spot[0], $spot[1], $spot[2] );
			}

			$table = WHIP_Install::table( 'clicks' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- $rows holds only fixed placeholder groups built above; every value goes through prepare().
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (post_id, day, device, x, y, clicks) VALUES " . implode( ', ', $rows ) . ' ON DUPLICATE KEY UPDATE clicks = clicks + VALUES(clicks)', $args ) );
		}

		if ( ! empty( $data['elements'] ) ) {
			$rows = array();
			$args = array();

			foreach ( $data['elements'] as $element ) {
				$rows[] = '(%d, %s, %d, %s, %s, %s, %d, %d, %d)';
				array_push( $args, $post_id, $day, $device, md5( $element[0] ), $element[0], $element[1], $element[2], $element[3], $element[4] );
			}

			$table = WHIP_Install::table( 'elements' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- $rows holds only fixed placeholder groups built above; every value goes through prepare().
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (post_id, day, device, hash, selector, label, interactive, clicks, rage) VALUES " . implode( ', ', $rows ) . ' ON DUPLICATE KEY UPDATE clicks = clicks + VALUES(clicks), rage = rage + VALUES(rage), label = VALUES(label), interactive = VALUES(interactive)', $args ) );
		}
	}

	/**
	 * Beacons received today for one page, and for the whole site.
	 *
	 * @param int $post_id Page.
	 * @return array{0:int,1:int}
	 */
	public static function hits_today( $post_id ) {
		global $wpdb;

		$table = WHIP_Install::table( 'views' );
		$day   = wp_date( 'Y-m-d' );

		return array(
			(int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(hits) FROM {$table} WHERE post_id = %d AND day = %s", $post_id, $day ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			(int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(hits) FROM {$table} WHERE day = %s", $day ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * First day of a period ending today.
	 *
	 * @param int $days Days.
	 * @return string Y-m-d.
	 */
	public static function since( $days ) {
		return wp_date( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * One page's heatmap data for a device and period.
	 *
	 * @param int $post_id Page.
	 * @param int $device  0, 1 or 2.
	 * @param int $days    Days back from today.
	 * @return array{views:int,clicks:int,spots:array,scroll:array,elements:array,devices:array}
	 */
	public static function report( $post_id, $device, $days ) {
		global $wpdb;

		$since    = self::since( $days );
		$views    = WHIP_Install::table( 'views' );
		$clicks   = WHIP_Install::table( 'clicks' );
		$scroll   = WHIP_Install::table( 'scroll' );
		$elements = WHIP_Install::table( 'elements' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from WHIP_Install::table().
		$spots = $wpdb->get_results( $wpdb->prepare( "SELECT x, y, SUM(clicks) AS n FROM {$clicks} WHERE post_id = %d AND device = %d AND day >= %s GROUP BY x, y ORDER BY n DESC LIMIT %d", $post_id, $device, $since, self::MAX_SPOTS ), ARRAY_N );
		$depth = $wpdb->get_results( $wpdb->prepare( "SELECT depth, SUM(views) AS n FROM {$scroll} WHERE post_id = %d AND device = %d AND day >= %s GROUP BY depth", $post_id, $device, $since ), ARRAY_N );
		$top   = $wpdb->get_results( $wpdb->prepare( "SELECT MAX(selector) AS selector, MAX(label) AS label, MAX(interactive) AS interactive, SUM(clicks) AS clicks, SUM(rage) AS rage FROM {$elements} WHERE post_id = %d AND device = %d AND day >= %s GROUP BY hash ORDER BY clicks DESC LIMIT %d", $post_id, $device, $since, self::MAX_ELEMENTS ), ARRAY_A );
		$per   = $wpdb->get_results( $wpdb->prepare( "SELECT device, SUM(views) AS n FROM {$views} WHERE post_id = %d AND day >= %s GROUP BY device", $post_id, $since ), ARRAY_A );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(clicks) FROM {$clicks} WHERE post_id = %d AND device = %d AND day >= %s", $post_id, $device, $since ) );
		// phpcs:enable

		$devices = array( 0, 0, 0 );

		foreach ( (array) $per as $row ) {
			$devices[ (int) $row['device'] ] = (int) $row['n'];
		}

		return array(
			'views'    => $devices[ $device ],
			'clicks'   => $total,
			'spots'    => array_map(
				function ( $row ) {
					return array( (int) $row[0], (int) $row[1], (int) $row[2] );
				},
				(array) $spots
			),
			'scroll'   => array_map(
				function ( $row ) {
					return array( (int) $row[0], (int) $row[1] );
				},
				(array) $depth
			),
			'elements' => array_map(
				function ( $row ) {
					return array(
						'selector'    => (string) $row['selector'],
						'label'       => (string) $row['label'],
						'interactive' => (bool) $row['interactive'],
						'clicks'      => (int) $row['clicks'],
						'rage'        => (int) $row['rage'],
					);
				},
				(array) $top
			),
			'devices'  => $devices,
		);
	}

	/**
	 * Pages with data in a period, busiest first: views, clicks, average depth.
	 *
	 * @param int $days  Days back from today.
	 * @param int $limit Most pages.
	 * @return array<int,array{post_id:int,views:int,clicks:int,depth:int}>
	 */
	public static function overview( $days, $limit = 100 ) {
		global $wpdb;

		$since  = self::since( $days );
		$views  = WHIP_Install::table( 'views' );
		$clicks = WHIP_Install::table( 'clicks' );
		$scroll = WHIP_Install::table( 'scroll' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from WHIP_Install::table().
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, SUM(views) AS views FROM {$views} WHERE day >= %s GROUP BY post_id ORDER BY views DESC LIMIT %d", $since, $limit ), ARRAY_A );
		$ids   = array_map( 'intval', wp_list_pluck( (array) $rows, 'post_id' ) );
		$extra = array();

		if ( $ids ) {
			$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %d per ID.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, SUM(clicks) AS n FROM {$clicks} WHERE day >= %s AND post_id IN ({$in}) GROUP BY post_id", array_merge( array( $since ), $ids ) ), ARRAY_A ) as $row ) {
				$extra[ (int) $row['post_id'] ]['clicks'] = (int) $row['n'];
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, SUM(depth * views) / SUM(views) AS d FROM {$scroll} WHERE day >= %s AND post_id IN ({$in}) GROUP BY post_id", array_merge( array( $since ), $ids ) ), ARRAY_A ) as $row ) {
				$extra[ (int) $row['post_id'] ]['depth'] = (int) round( (float) $row['d'] );
			}
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
		// phpcs:enable

		$out = array();

		foreach ( (array) $rows as $row ) {
			$id    = (int) $row['post_id'];
			$out[] = array(
				'post_id' => $id,
				'views'   => (int) $row['views'],
				'clicks'  => isset( $extra[ $id ]['clicks'] ) ? $extra[ $id ]['clicks'] : 0,
				'depth'   => isset( $extra[ $id ]['depth'] ) ? $extra[ $id ]['depth'] : 0,
			);
		}

		return $out;
	}
}
