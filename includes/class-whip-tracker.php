<?php
/**
 * Front end: the tracker on tracked pages, the heatmap overlay when an
 * administrator views a page through the viewer, and a "Heatmap" link in the
 * admin bar and the post lists.
 *
 * The tracker is one small script with its settings printed inline, so it
 * works on cached pages. It isn't printed for logged-in users (unless that's
 * switched on), in previews, or inside the viewer.
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tracker and viewer overlay.
 */
final class WHIP_Tracker {

	/**
	 * Query arg that opens a page in viewer mode (inside the admin viewer's frame).
	 */
	const VIEW_ARG = 'whip_view';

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

		add_action( 'wp', array( $this, 'setup' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
	}

	/**
	 * The post being shown, when it's a single tracked post or page.
	 *
	 * @return WP_Post|null
	 */
	private function current_post() {
		if ( is_admin() || is_feed() || is_embed() || is_preview() || is_customize_preview() || ! is_singular() ) {
			return null;
		}

		$post = get_queried_object();

		return $post instanceof WP_Post && $this->plugin->is_tracked( $post ) ? $post : null;
	}

	/**
	 * Whether this request is the viewer showing a page.
	 *
	 * @return bool
	 */
	private function is_viewer() {
		return isset( $_GET[ self::VIEW_ARG ] ) && current_user_can( WHIP_Plugin::CAPABILITY ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view.
	}

	/**
	 * Decide what this page load gets.
	 *
	 * @return void
	 */
	public function setup() {
		$post = $this->current_post();

		if ( ! $post ) {
			return;
		}

		if ( $this->is_viewer() ) {
			// The page is drawn exactly as visitors see it: no admin bar pushing it down.
			show_admin_bar( false );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_overlay' ) );
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
			return;
		}

		if ( is_user_logged_in() && ! $this->plugin->get_setting( 'logged_in' ) ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker' ) );
		add_filter( 'script_loader_tag', array( $this, 'tag' ), 10, 2 );
	}

	/**
	 * The tracker and its settings.
	 *
	 * @return void
	 */
	public function enqueue_tracker() {
		$post = $this->current_post();

		wp_enqueue_script( 'whip-tracker', WHIP_URL . 'assets/tracker.js', array(), WHIP_VERSION, true );
		wp_add_inline_script(
			'whip-tracker',
			'var whipConfig = ' . wp_json_encode(
				array(
					'u' => esc_url_raw( rest_url( WHIP_Collect::REST_NAMESPACE . '/collect' ) ),
					'p' => $post->ID,
					's' => (int) $this->plugin->get_setting( 'sample' ),
					'g' => (int) $this->plugin->get_setting( 'gpc' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * Keep "delay JavaScript" features from holding the tracker back until the
	 * first click (it would miss it): WP Rocket's nowprocket and Interaction-Delayed
	 * Scripts' data-no-delay.
	 *
	 * @param string $tag    Script tag(s).
	 * @param string $handle Handle.
	 * @return string
	 */
	public function tag( $tag, $handle ) {
		if ( 'whip-tracker' !== $handle ) {
			return $tag;
		}

		return str_replace( '<script ', '<script nowprocket data-no-delay="1" ', $tag );
	}

	/**
	 * The heatmap overlay, inside the admin viewer's frame.
	 *
	 * @return void
	 */
	public function enqueue_overlay() {
		$post = $this->current_post();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view settings, each checked against a fixed list.
		$device = isset( $_GET['device'] ) ? absint( $_GET['device'] ) : 0;
		$days   = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$mode   = isset( $_GET['mode'] ) && 'scroll' === $_GET['mode'] ? 'scroll' : 'clicks';
		// phpcs:enable

		wp_enqueue_style( 'whip-overlay', WHIP_URL . 'assets/overlay.css', array(), WHIP_VERSION );
		wp_enqueue_script( 'whip-overlay', WHIP_URL . 'assets/overlay.js', array(), WHIP_VERSION, true );
		wp_add_inline_script(
			'whip-overlay',
			'var whipOverlay = ' . wp_json_encode(
				array(
					'url'    => esc_url_raw( rest_url( WHIP_Collect::REST_NAMESPACE . '/report/' . $post->ID ) ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'device' => array_key_exists( $device, WHIP_Plugin::DEVICES ) ? $device : 0,
					'days'   => in_array( $days, WHIP_Reports::PERIODS, true ) ? $days : 30,
					'mode'   => $mode,
					'i18n'   => array(
						'clicks'  => __( 'Clicks', 'wordpress-heatmap-insights-plugin' ),
						'scroll'  => __( 'Scroll reach', 'wordpress-heatmap-insights-plugin' ),
						'few'     => __( 'Fewer', 'wordpress-heatmap-insights-plugin' ),
						'many'    => __( 'More', 'wordpress-heatmap-insights-plugin' ),
						/* translators: %s: share of visitors, e.g. "75%". */
						'reached' => __( '%s of visitors scrolled this far', 'wordpress-heatmap-insights-plugin' ),
						'none'    => __( 'No data for this device and period yet.', 'wordpress-heatmap-insights-plugin' ),
						'paused'  => __( 'Links are paused while you view a heatmap.', 'wordpress-heatmap-insights-plugin' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * "Heatmap" in the admin bar on tracked pages.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public function admin_bar( $bar ) {
		$post = $this->current_post();

		if ( ! $post || ! current_user_can( WHIP_Plugin::CAPABILITY ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'whip-heatmap',
				'title' => '<span class="ab-icon dashicons dashicons-chart-area" aria-hidden="true" style="margin-top:2px"></span>' . esc_html__( 'Heatmap', 'wordpress-heatmap-insights-plugin' ),
				'href'  => WHIP_Plugin::viewer_url( $post->ID ),
			)
		);
	}

	/**
	 * "Heatmap" under each tracked post in the post and page lists.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public function row_action( $actions, $post ) {
		if ( is_array( $actions ) && $post instanceof WP_Post && current_user_can( WHIP_Plugin::CAPABILITY ) && $this->plugin->is_tracked( $post ) ) {
			$actions['whip_heatmap'] = '<a href="' . esc_url( WHIP_Plugin::viewer_url( $post->ID ) ) . '">' . esc_html__( 'Heatmap', 'wordpress-heatmap-insights-plugin' ) . '</a>';
		}

		return $actions;
	}
}
