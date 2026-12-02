<?php
/**
 * The public endpoint visitors' browsers send beacons to:
 *
 *   POST /wp-json/whip/v1/collect   (sent with navigator.sendBeacon, so the body is text/plain JSON)
 *
 * It has to be public (visitors aren't logged in and pages are cached, so no
 * nonce), so everything in it is treated as hostile:
 * - Only same-site requests: the Origin (or, without one, the Referer) must be this site.
 * - Only tracked pages: published, public, not password-protected, content type switched on.
 * - Strict shapes and caps: body size, clicks and elements per beacon, coordinates clamped
 *   and rounded, CSS paths reduced to a safe character set, labels to plain text.
 * - Daily caps per page and per site, so a flood can only use up a day's quota and the
 *   tables stay a bounded size.
 * - Bots are ignored.
 * Nothing about the visitor is stored or even looked at: no IP address, cookie or ID.
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Collect endpoint.
 */
final class WHIP_Collect {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'whip/v1';

	/**
	 * Largest beacon body, in bytes.
	 */
	const MAX_BYTES = 16384;

	/**
	 * Most clicks and elements in one beacon (the tracker sends sooner than this).
	 */
	const MAX_CLICKS   = 50;
	const MAX_ELEMENTS = 10;

	/**
	 * Default daily caps on beacons, per page and per site (filterable).
	 */
	const PAGE_CAP = 100000;
	const SITE_CAP = 1000000;

	/**
	 * Clamp ranges for click spots, in px (x from the page's centre).
	 */
	const MAX_X = 2000;
	const MAX_Y = 30000;

	/**
	 * Plugin instance.
	 *
	 * @var WHIP_Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param WHIP_Plugin $plugin Plugin instance.
	 */
	public function __construct( WHIP_Plugin $plugin ) {
		$this->plugin = $plugin;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/collect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'collect' ),
				'permission_callback' => '__return_true', // Public by design: see the class comment.
			)
		);
	}

	/**
	 * Receive one beacon.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function collect( $request ) {
		if ( ! $this->same_site( $request ) ) {
			return self::reply( 403 );
		}

		$body = (string) $request->get_body();

		if ( strlen( $body ) > self::MAX_BYTES ) {
			return self::reply( 413 );
		}

		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return self::reply( 400 );
		}

		$beacon = self::check( $data );

		if ( ! $beacon ) {
			return self::reply( 400 );
		}

		// Quietly accepted but not recorded: tracking off, an untracked page, a bot, or over a cap.
		if ( ! $this->plugin->is_tracked( get_post( $beacon['post'] ) ) || self::is_bot( $request->get_header( 'user_agent' ) ) || $this->over_cap( $beacon['post'] ) ) {
			return self::reply( 204 );
		}

		WHIP_Store::record( $beacon['post'], $beacon['device'], $beacon );

		return self::reply( 204 );
	}

	/**
	 * A bodiless answer that no cache keeps.
	 *
	 * @param int $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function reply( $status ) {
		$response = new WP_REST_Response( null, $status );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Whether the beacon came from a page on this site: the Origin header (or
	 * the Referer when there's no Origin) has to name this site's host, and a
	 * browser's Sec-Fetch-Site mustn't say cross-site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function same_site( $request ) {
		$fetch_site = (string) $request->get_header( 'sec_fetch_site' );

		if ( '' !== $fetch_site && ! in_array( $fetch_site, array( 'same-origin', 'same-site' ), true ) ) {
			return false;
		}

		$source = (string) $request->get_header( 'origin' );

		if ( '' === $source || 'null' === $source ) {
			$source = (string) $request->get_header( 'referer' );
		}

		$host  = wp_parse_url( $source, PHP_URL_HOST );
		$hosts = array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ) );

		return is_string( $host ) && in_array( strtolower( $host ), array_map( 'strtolower', $hosts ), true );
	}

	/**
	 * Whether today's caps are used up for this page or the site.
	 *
	 * @param int $post_id Page.
	 * @return bool
	 */
	private function over_cap( $post_id ) {
		list( $page, $site ) = WHIP_Store::hits_today( $post_id );

		/**
		 * Most beacons WHIP records per page per day.
		 *
		 * @param int $cap     Cap.
		 * @param int $post_id Page.
		 */
		$page_cap = (int) apply_filters( 'whip_page_daily_cap', self::PAGE_CAP, $post_id );

		/**
		 * Most beacons WHIP records for the whole site per day.
		 *
		 * @param int $cap Cap.
		 */
		$site_cap = (int) apply_filters( 'whip_site_daily_cap', self::SITE_CAP );

		return $page >= $page_cap || $site >= $site_cap;
	}

	/**
	 * Crawlers and headless browsers, by user agent (an empty one counts as a bot).
	 *
	 * @param string|null $agent User agent.
	 * @return bool
	 */
	public static function is_bot( $agent ) {
		$agent = (string) $agent;

		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview|facebookexternalhit|bingpreview|python|curl|wget|httpclient|phantom|puppeteer|playwright/i', $agent );
	}

	/**
	 * Check and normalise a decoded beacon.
	 *
	 * @param array $data Decoded JSON.
	 * @return array|null post, device, view, depth, clicks, elements; null when malformed.
	 */
	public static function check( array $data ) {
		$post   = isset( $data['p'] ) && is_int( $data['p'] ) ? $data['p'] : 0;
		$device = isset( $data['d'] ) && is_int( $data['d'] ) ? $data['d'] : -1;

		if ( $post < 1 || ! array_key_exists( $device, WHIP_Plugin::DEVICES ) ) {
			return null;
		}

		$beacon = array(
			'post'     => $post,
			'device'   => $device,
			'view'     => ! empty( $data['v'] ),
			'depth'    => null,
			'clicks'   => array(),
			'elements' => array(),
		);

		if ( isset( $data['s'] ) && is_numeric( $data['s'] ) ) {
			$beacon['depth'] = (int) ( round( max( 0, min( 100, (float) $data['s'] ) ) / 5 ) * 5 );
		}

		if ( isset( $data['c'] ) && is_array( $data['c'] ) ) {
			foreach ( array_slice( $data['c'], 0, self::MAX_CLICKS ) as $click ) {
				if ( ! is_array( $click ) || ! isset( $click[0], $click[1] ) || ! is_numeric( $click[0] ) || ! is_numeric( $click[1] ) ) {
					continue;
				}

				$beacon['clicks'][] = array(
					(int) ( round( max( -self::MAX_X, min( self::MAX_X, (float) $click[0] ) ) / 10 ) * 10 ),
					(int) ( round( max( 0, min( self::MAX_Y, (float) $click[1] ) ) / 10 ) * 10 ),
				);
			}
		}

		if ( isset( $data['e'] ) && is_array( $data['e'] ) ) {
			foreach ( array_slice( $data['e'], 0, self::MAX_ELEMENTS ) as $element ) {
				if ( ! is_array( $element ) || ! isset( $element[0] ) || ! is_string( $element[0] ) ) {
					continue;
				}

				$selector = self::clean_selector( $element[0] );
				$clicks   = isset( $element[3] ) && is_numeric( $element[3] ) ? (int) max( 1, min( self::MAX_CLICKS, $element[3] ) ) : 1;

				if ( '' === $selector ) {
					continue;
				}

				$beacon['elements'][] = array(
					$selector,
					isset( $element[1] ) && is_string( $element[1] ) ? self::clean_label( $element[1] ) : '',
					empty( $element[2] ) ? 0 : 1,
					$clicks,
					isset( $element[4] ) && is_numeric( $element[4] ) ? (int) max( 0, min( $clicks, $element[4] ) ) : 0,
				);
			}
		}

		return $beacon;
	}

	/**
	 * A CSS path reduced to the characters the tracker writes (tags, #ids,
	 * .classes, " > " and :nth-of-type(n)), at most 255 characters.
	 *
	 * @param string $selector Path from the browser.
	 * @return string
	 */
	public static function clean_selector( $selector ) {
		$selector = preg_replace( '/[^a-zA-Z0-9 #.\-_>:()]/', '', (string) $selector );
		$selector = trim( preg_replace( '/\s+/', ' ', (string) $selector ) );

		return substr( $selector, 0, 255 );
	}

	/**
	 * A link or button's text as plain, single-line text, at most 80 characters.
	 *
	 * @param string $label Text from the browser.
	 * @return string
	 */
	public static function clean_label( $label ) {
		$label = wp_check_invalid_utf8( (string) $label, true );
		$label = trim( preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', wp_strip_all_tags( $label ) ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80, 'UTF-8' ) : substr( $label, 0, 80 );
	}
}
