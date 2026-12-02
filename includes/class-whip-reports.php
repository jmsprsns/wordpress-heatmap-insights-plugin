<?php
/**
 * The heatmap data the viewer draws:
 *
 *   GET /wp-json/whip/v1/report/<post>?device=0|1|2&days=7|30|90|365
 *
 * Administrators only (and, with cookie logins, WordPress's REST nonce).
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Report endpoint.
 */
final class WHIP_Reports {

	/**
	 * Periods the viewer offers, in days.
	 */
	const PERIODS = array( 7, 30, 90, 365 );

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
			WHIP_Collect::REST_NAMESPACE,
			'/report/(?P<post>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'report' ),
				'permission_callback' => array( $this, 'can_view' ),
				'args'                => array(
					'post'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'device' => array(
						'type'    => 'integer',
						'enum'    => array_keys( WHIP_Plugin::DEVICES ),
						'default' => 0,
					),
					'days'   => array(
						'type'    => 'integer',
						'enum'    => self::PERIODS,
						'default' => 30,
					),
				),
			)
		);
	}

	/**
	 * Administrators only.
	 *
	 * @return bool
	 */
	public function can_view() {
		return current_user_can( WHIP_Plugin::CAPABILITY );
	}

	/**
	 * One page's heatmap data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function report( $request ) {
		$post = get_post( absint( $request['post'] ) );

		if ( ! $post ) {
			return new WP_Error( 'whip_no_post', __( 'That page doesn\'t exist.', 'wordpress-heatmap-insights-plugin' ), array( 'status' => 404 ) );
		}

		$response = rest_ensure_response( WHIP_Store::report( $post->ID, (int) $request['device'], (int) $request['days'] ) );
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}
}
