<?php
/**
 * Main plugin orchestrator: owns the settings and the rules for what gets
 * tracked, and boots everything else.
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin singleton.
 */
final class WHIP_Plugin {

	/**
	 * Option key holding the plugin's settings array.
	 */
	const OPTION = 'whip_settings';

	/**
	 * Capability needed to see heatmaps and change settings.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Devices, by their stored number.
	 */
	const DEVICES = array(
		0 => 'desktop',
		1 => 'tablet',
		2 => 'mobile',
	);

	/**
	 * Allowed retention periods, in days.
	 */
	const RETENTION = array( 30, 90, 180, 365 );

	/**
	 * Single shared instance.
	 *
	 * @var WHIP_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings for this request.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Get (and lazily create) the shared instance.
	 *
	 * @return WHIP_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Wire everything up.
	 */
	private function __construct() {
		WHIP_Install::maybe_install();

		new WHIP_Collect( $this );
		new WHIP_Reports( $this );
		new WHIP_Tracker( $this );

		if ( is_admin() ) {
			new WHIP_Admin( $this );
		}

		add_action( WHIP_Install::CRON, array( 'WHIP_Install', 'cleanup' ) );
		add_action( 'deleted_post', array( 'WHIP_Install', 'clear' ) );
		add_action( 'update_option_' . self::OPTION, array( $this, 'forget_settings' ) );
	}

	/**
	 * Default value for every setting.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'    => 1,
			'post_types' => array( 'post', 'page' ),
			'home'       => 1,
			'sample'     => 100,
			'logged_in'  => 0,
			'gpc'        => 1,
			'retention'  => 90,
		);
	}

	/**
	 * All settings, with defaults filled in.
	 *
	 * @return array<string,mixed>
	 */
	public function get_settings() {
		if ( null === $this->settings ) {
			$saved          = get_option( self::OPTION, array() );
			$this->settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );

			if ( ! is_array( $this->settings['post_types'] ) ) {
				$this->settings['post_types'] = array();
			}
		}

		return $this->settings;
	}

	/**
	 * A single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null for an unknown key.
	 */
	public function get_setting( $key ) {
		$settings = $this->get_settings();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Drop the cached settings after they're saved.
	 *
	 * @return void
	 */
	public function forget_settings() {
		$this->settings = null;
	}

	/**
	 * Content types that can be tracked: public ones, not media.
	 *
	 * @return array<string,WP_Post_Type>
	 */
	public function available_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );

		unset( $types['attachment'] );

		return $types;
	}

	/**
	 * Whether a post is tracked: published, public, not password-protected,
	 * and of a content type that's switched on.
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public function is_tracked( $post ) {
		if ( ! $post instanceof WP_Post || ! $this->get_setting( 'enabled' ) ) {
			return false;
		}

		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}

		if ( $this->is_front_page( $post ) ) {
			return (bool) $this->get_setting( 'home' );
		}

		return in_array( $post->post_type, (array) $this->get_setting( 'post_types' ), true ) && is_post_type_viewable( $post->post_type );
	}

	/**
	 * Whether a post is the static front page.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function is_front_page( WP_Post $post ) {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
	}

	/**
	 * Device name for a stored device number.
	 *
	 * @param int $device 0, 1 or 2.
	 * @return string
	 */
	public static function device_label( $device ) {
		switch ( (int) $device ) {
			case 1:
				return __( 'Tablet', 'wordpress-heatmap-insights-plugin' );
			case 2:
				return __( 'Mobile', 'wordpress-heatmap-insights-plugin' );
		}

		return __( 'Desktop', 'wordpress-heatmap-insights-plugin' );
	}

	/**
	 * The admin page that shows one page's heatmap.
	 *
	 * @param int   $post_id Page.
	 * @param array $args    Optional device, days, mode.
	 * @return string
	 */
	public static function viewer_url( $post_id, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => WHIP_Admin::PAGE,
					'view' => absint( $post_id ),
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}
}
