<?php
/**
 * Admin side: Content Powered > WHIP Heatmaps (Pages, the heatmap viewer and
 * Settings) and the Plugins-screen link.
 *
 * @package WHIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin pages controller.
 */
final class WHIP_Admin {

	/**
	 * Page slug, also used as the settings group.
	 */
	const PAGE = 'wordpress-heatmap-insights-plugin';

	/**
	 * Lucide icon beside the menu item and page title.
	 */
	const ICON = 'flame';

	/**
	 * Tabs: id => Lucide icon.
	 */
	const TABS = array(
		'pages'    => 'layout-list',
		'settings' => 'settings-2',
	);

	/**
	 * The admin-post.php action (and nonce action) that deletes recorded data.
	 */
	const CLEAR_ACTION = 'whip_clear';

	/**
	 * Width each device is shown at in the viewer, in px.
	 */
	const FRAME_WIDTHS = array(
		0 => 1366,
		1 => 820,
		2 => 390,
	);

	/**
	 * Plugin instance.
	 *
	 * @var WHIP_Plugin
	 */
	private $plugin;

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param WHIP_Plugin $plugin Plugin instance.
	 */
	public function __construct( WHIP_Plugin $plugin ) {
		$this->plugin = $plugin;

		WHIP_Menu::init();
		WHIP_Feedback::init();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_head', array( $this, 'print_menu_icon_style' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'clear' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( WHIP_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * "Heatmaps" and "Settings" links on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ), esc_html__( 'Heatmaps', 'wordpress-heatmap-insights-plugin' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::PAGE . '#settings' ) ), esc_html__( 'Settings', 'wordpress-heatmap-insights-plugin' ) )
		);

		return $links;
	}

	/**
	 * Add the page under the shared Content Powered menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		$icon  = WHIP_Icons::get( self::ICON, 17, 'whip-menu-icon' );
		$title = $icon . '<span class="whip-menu-label">' . esc_html__( 'WHIP Heatmaps', 'wordpress-heatmap-insights-plugin' ) . '</span>';

		$this->hook_suffix = add_submenu_page(
			WHIP_Menu::SLUG,
			__( 'WHIP Heatmaps', 'wordpress-heatmap-insights-plugin' ),
			$title,
			WHIP_Plugin::CAPABILITY,
			self::PAGE,
			array( $this, 'render_page' )
		);

		if ( $this->hook_suffix ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		}
	}

	/**
	 * Mark the page's <body>, so its header can run edge to edge.
	 *
	 * @param string $classes Body classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && $screen->id === $this->hook_suffix ? $classes . ' whip-settings-page' : $classes;
	}

	/**
	 * Register the setting.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::PAGE,
			WHIP_Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => WHIP_Plugin::defaults(),
			)
		);
	}

	/**
	 * Clean the submitted settings.
	 *
	 * @param mixed $input Raw form values.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ) {
		$in        = is_array( $input ) ? $input : array();
		$available = array_keys( $this->plugin->available_types() );
		$types     = array();

		foreach ( isset( $in['post_types'] ) && is_array( $in['post_types'] ) ? $in['post_types'] : array() as $type ) {
			if ( is_string( $type ) && in_array( $type, $available, true ) ) {
				$types[] = $type;
			}
		}

		$sample    = isset( $in['sample'] ) && is_numeric( $in['sample'] ) ? (int) $in['sample'] : 100;
		$retention = isset( $in['retention'] ) ? (int) $in['retention'] : 90;

		return array(
			'enabled'    => empty( $in['enabled'] ) ? 0 : 1,
			'post_types' => array_values( array_unique( $types ) ),
			'home'       => empty( $in['home'] ) ? 0 : 1,
			'sample'     => max( 1, min( 100, $sample ) ),
			'logged_in'  => empty( $in['logged_in'] ) ? 0 : 1,
			'gpc'        => empty( $in['gpc'] ) ? 0 : 1,
			'retention'  => in_array( $retention, WHIP_Plugin::RETENTION, true ) ? $retention : 90,
		);
	}

	/**
	 * Menu icon beside its label.
	 *
	 * @return void
	 */
	public function print_menu_icon_style() {
		echo '<style id="whip-menu-icon-style">'
			. '#adminmenu a:has(>.whip-menu-icon){display:flex;align-items:flex-start;gap:7px}'
			. '#adminmenu .whip-menu-icon{flex:none;margin-top:1px;opacity:.7}'
			. '#adminmenu li.current .whip-menu-icon,#adminmenu a:hover .whip-menu-icon,#adminmenu a:focus .whip-menu-icon{opacity:1}'
			. '</style>';
	}

	/**
	 * Styles and scripts for the page.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'whip-admin', WHIP_URL . 'assets/admin.css', array(), WHIP_VERSION );
		wp_enqueue_script( 'whip-admin', WHIP_URL . 'assets/admin.js', array(), WHIP_VERSION, true );
		wp_add_inline_script(
			'whip-admin',
			'var whipAdmin = ' . wp_json_encode(
				array(
					'clearConfirm' => __( 'Delete all recorded heatmap data for every page? This can\'t be undone.', 'wordpress-heatmap-insights-plugin' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * Inline icon.
	 *
	 * @param string $name Lucide icon.
	 * @param int    $size Size in px.
	 * @return string
	 */
	private static function icon( $name, $size = 18 ) {
		return WHIP_Icons::get( $name, $size );
	}

	/**
	 * A setting's form field name.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return WHIP_Plugin::OPTION . '[' . $key . ']';
	}

	/**
	 * A query arg from the address, as a whole number from a fixed list.
	 *
	 * @param string $key      Arg.
	 * @param array  $allowed  Allowed values.
	 * @param int    $fallback Default.
	 * @return int
	 */
	private static function arg( $key, array $allowed, $fallback ) {
		$value = isset( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : $fallback; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view settings.

		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Number formatted for the site's language.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function n( $n ) {
		return number_format_i18n( (int) $n );
	}

	/**
	 * Render the page: the viewer for one page, or the tabs.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( WHIP_Plugin::CAPABILITY ) ) {
			return;
		}

		$view = isset( $_GET['view'] ) ? get_post( absint( $_GET['view'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view.
		?>
		<div class="whip-header">
			<div class="whip-header-title">
				<span class="whip-header-icon"><?php echo self::icon( self::ICON, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?></span>
				<h1><?php esc_html_e( 'WHIP Heatmaps', 'wordpress-heatmap-insights-plugin' ); ?></h1>
				<span class="whip-version"><?php echo esc_html( 'v' . WHIP_VERSION ); ?></span>
			</div>
			<?php if ( ! $view ) : ?>
				<nav class="whip-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Sections', 'wordpress-heatmap-insights-plugin' ); ?>">
					<?php foreach ( self::TABS as $id => $icon ) : ?>
						<a href="#<?php echo esc_attr( $id ); ?>" class="whip-tab" role="tab" data-whip-tab="<?php echo esc_attr( $id ); ?>">
							<?php echo self::icon( $icon, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?>
							<?php echo esc_html( 'pages' === $id ? __( 'Pages', 'wordpress-heatmap-insights-plugin' ) : __( 'Settings', 'wordpress-heatmap-insights-plugin' ) ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		</div>

		<div class="wrap whip-wrap">
			<hr class="wp-header-end">
			<?php
			settings_errors();

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			if ( isset( $_GET['whip-cleared'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Heatmap data deleted.', 'wordpress-heatmap-insights-plugin' ) . '</p></div>';
			}

			if ( $view ) {
				$this->render_viewer( $view );
			} else {
				$this->render_tabs();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Pages and Settings tabs, with the sidebar.
	 *
	 * @return void
	 */
	private function render_tabs() {
		?>
		<form action="options.php" method="post" class="whip-form">
			<?php settings_fields( self::PAGE ); ?>
			<div id="poststuff">
				<div id="post-body" class="metabox-holder columns-2">
					<div id="post-body-content">
						<?php
						$this->box( 'pages', 'glance', 'gauge', __( 'At a glance', 'wordpress-heatmap-insights-plugin' ), array( $this, 'render_glance' ) );
						$this->box( 'pages', 'list', 'flame', __( 'Pages with heatmaps', 'wordpress-heatmap-insights-plugin' ), array( $this, 'render_list' ) );
						$this->box( 'settings', 'tracking', 'mouse-pointer-click', __( 'Tracking', 'wordpress-heatmap-insights-plugin' ), array( $this, 'render_tracking' ) );
						$this->box( 'settings', 'where', 'files', __( 'Which pages', 'wordpress-heatmap-insights-plugin' ), array( $this, 'render_where' ) );
						$this->box( 'settings', 'visitors', 'users', __( 'Which visitors', 'wordpress-heatmap-insights-plugin' ), array( $this, 'render_visitors' ) );
						$this->box( 'settings', 'data', 'database', __( 'Keeping data', 'wordpress-heatmap-insights-plugin' ), array( $this, 'render_data' ) );
						?>
					</div>
					<div id="postbox-container-1" class="postbox-container">
						<div class="whip-sidebar"><?php $this->render_sidebar(); ?></div>
					</div>
				</div>
				<br class="clear">
			</div>
		</form>
		<?php
	}

	/**
	 * One box.
	 *
	 * @param string   $panel  Tab.
	 * @param string   $id     Box id.
	 * @param string   $icon   Lucide icon.
	 * @param string   $title  Title.
	 * @param callable $render Draws the contents.
	 * @return void
	 */
	private function box( $panel, $id, $icon, $title, $render ) {
		?>
		<div class="postbox whip-box" id="whip-<?php echo esc_attr( $id ); ?>" data-whip-panel="<?php echo esc_attr( $panel ); ?>">
			<div class="postbox-header">
				<h2 class="hndle"><?php echo self::icon( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php echo esc_html( $title ); ?></h2>
			</div>
			<div class="inside"><?php call_user_func( $render ); ?></div>
		</div>
		<?php
	}

	/**
	 * Period links (7, 30, 90, 365 days).
	 *
	 * @param int   $days Current period.
	 * @param array $args Other args to keep.
	 * @return void
	 */
	private function render_periods( $days, array $args = array() ) {
		echo '<span class="whip-periods" role="group" aria-label="' . esc_attr__( 'Period', 'wordpress-heatmap-insights-plugin' ) . '">';

		foreach ( WHIP_Reports::PERIODS as $period ) {
			$url = add_query_arg( array_merge( array( 'page' => self::PAGE ), $args, array( 'days' => $period ) ), admin_url( 'admin.php' ) );
			/* translators: %s: number of days. */
			$label = 365 === $period ? __( '1 year', 'wordpress-heatmap-insights-plugin' ) : sprintf( __( '%s days', 'wordpress-heatmap-insights-plugin' ), self::n( $period ) );

			printf( '<a href="%1$s" class="%2$s"%3$s>%4$s</a>', esc_url( $url ), $period === $days ? 'is-active' : '', $period === $days ? ' aria-current="true"' : '', esc_html( $label ) );
		}

		echo '</span>';
	}

	/**
	 * Totals for the period.
	 *
	 * @return void
	 */
	public function render_glance() {
		$days  = self::arg( 'days', WHIP_Reports::PERIODS, 30 );
		$rows  = WHIP_Store::overview( $days, 500 );
		$views = array_sum( wp_list_pluck( $rows, 'views' ) );
		$depth = 0;

		foreach ( $rows as $row ) {
			$depth += $row['depth'] * $row['views'];
		}

		$stats = array(
			array( 'eye', self::n( $views ), __( 'Page views recorded', 'wordpress-heatmap-insights-plugin' ) ),
			array( 'mouse-pointer-click', self::n( array_sum( wp_list_pluck( $rows, 'clicks' ) ) ), __( 'Clicks', 'wordpress-heatmap-insights-plugin' ) ),
			array( 'files', self::n( count( $rows ) ), __( 'Pages with data', 'wordpress-heatmap-insights-plugin' ) ),
			/* translators: %s: percentage. */
			array( 'arrow-down-to-line', $views ? sprintf( __( '%s%%', 'wordpress-heatmap-insights-plugin' ), self::n( round( $depth / $views ) ) ) : '–', __( 'Average scroll depth', 'wordpress-heatmap-insights-plugin' ) ),
		);
		?>
		<div class="whip-toolbar">
			<span class="whip-muted"><?php esc_html_e( 'Totals for the period, across desktop, tablet and mobile.', 'wordpress-heatmap-insights-plugin' ); ?></span>
			<?php $this->render_periods( $days ); ?>
		</div>
		<div class="whip-stats">
			<?php foreach ( $stats as $stat ) : ?>
				<div class="whip-stat">
					<span class="whip-stat-icon"><?php echo self::icon( $stat[0], 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?></span>
					<span class="whip-stat-num"><?php echo esc_html( $stat[1] ); ?></span>
					<span class="whip-stat-label"><?php echo esc_html( $stat[2] ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Pages with data, busiest first.
	 *
	 * @return void
	 */
	public function render_list() {
		$days = self::arg( 'days', WHIP_Reports::PERIODS, 30 );
		$rows = WHIP_Store::overview( $days, 100 );

		if ( ! $rows ) {
			?>
			<p class="whip-empty">
				<?php echo self::icon( 'hourglass', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?>
				<span>
					<?php
					echo esc_html(
						$this->plugin->get_setting( 'enabled' )
							? __( 'No visits recorded in this period yet. Heatmaps fill in as visitors browse your site (your own visits while logged in aren\'t counted).', 'wordpress-heatmap-insights-plugin' )
							: __( 'Tracking is switched off under Settings.', 'wordpress-heatmap-insights-plugin' )
					);
					?>
				</span>
			</p>
			<?php
			return;
		}
		?>
		<table class="widefat striped whip-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Page', 'wordpress-heatmap-insights-plugin' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Views', 'wordpress-heatmap-insights-plugin' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Clicks', 'wordpress-heatmap-insights-plugin' ); ?></th>
					<th scope="col" class="whip-depth-col"><?php esc_html_e( 'Avg. scroll depth', 'wordpress-heatmap-insights-plugin' ); ?></th>
					<th scope="col" class="whip-action-col"><span class="screen-reader-text"><?php esc_html_e( 'Heatmap', 'wordpress-heatmap-insights-plugin' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$post = get_post( $row['post_id'] );

					if ( ! $post ) {
						continue;
					}

					$type  = get_post_type_object( $post->post_type );
					$title = '' !== trim( get_the_title( $post ) ) ? wp_strip_all_tags( get_the_title( $post ) ) : __( '(no title)', 'wordpress-heatmap-insights-plugin' );
					$url   = WHIP_Plugin::viewer_url( $post->ID, array( 'days' => $days ) );
					?>
					<tr>
						<td>
							<a class="row-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a>
							<span class="whip-sub"><?php echo esc_html( $type ? $type->labels->singular_name : $post->post_type ); ?> &middot; <?php echo esc_html( wp_make_link_relative( get_permalink( $post ) ) ); ?></span>
						</td>
						<td class="num"><?php echo esc_html( self::n( $row['views'] ) ); ?></td>
						<td class="num"><?php echo esc_html( self::n( $row['clicks'] ) ); ?></td>
						<td>
							<span class="whip-depth">
								<span class="whip-depth-bar"><span style="width:<?php echo esc_attr( (int) $row['depth'] ); ?>%"></span></span>
								<span><?php echo esc_html( (int) $row['depth'] . '%' ); ?></span>
							</span>
						</td>
						<td class="whip-action-col">
							<a class="button" href="<?php echo esc_url( $url ); ?>"><span class="whip-btn-icon"><?php echo self::icon( 'flame', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?></span><?php esc_html_e( 'View heatmap', 'wordpress-heatmap-insights-plugin' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Master switch.
	 *
	 * @return void
	 */
	public function render_tracking() {
		?>
		<label class="whip-master">
			<input type="checkbox" name="<?php echo esc_attr( self::name( 'enabled' ) ); ?>" value="1" <?php checked( 1, (int) $this->plugin->get_setting( 'enabled' ) ); ?>>
			<span><?php esc_html_e( 'Record clicks and scrolling on your pages', 'wordpress-heatmap-insights-plugin' ); ?></span>
		</label>
		<p class="whip-intro"><?php esc_html_e( 'A small script (about 3 KB) on each tracked page notes where visitors click and how far they scroll, and sends it to your own site when they leave. No cookies, no third-party service, nothing stored in their browser.', 'wordpress-heatmap-insights-plugin' ); ?></p>
		<?php
	}

	/**
	 * Content types and the home page.
	 *
	 * @return void
	 */
	public function render_where() {
		$on = (array) $this->plugin->get_setting( 'post_types' );
		?>
		<p class="whip-intro"><?php esc_html_e( 'Published, public pages of these types are tracked. Password-protected pages never are.', 'wordpress-heatmap-insights-plugin' ); ?></p>
		<div class="whip-options">
			<?php foreach ( $this->plugin->available_types() as $type => $object ) : ?>
				<label class="whip-option">
					<input type="checkbox" name="<?php echo esc_attr( self::name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $on, true ) ); ?>>
					<span class="whip-option-icon"><?php echo self::icon( 'post' === $type ? 'file-text' : ( 'page' === $type ? 'file' : ( 'product' === $type ? 'shopping-bag' : 'files' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?></span>
					<span class="whip-option-text"><strong><?php echo esc_html( $object->labels->name ); ?></strong></span>
				</label>
			<?php endforeach; ?>
			<label class="whip-option">
				<input type="checkbox" name="<?php echo esc_attr( self::name( 'home' ) ); ?>" value="1" <?php checked( 1, (int) $this->plugin->get_setting( 'home' ) ); ?>>
				<span class="whip-option-icon"><?php echo self::icon( 'house' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?></span>
				<span class="whip-option-text"><strong><?php esc_html_e( 'Home page', 'wordpress-heatmap-insights-plugin' ); ?></strong><span><?php esc_html_e( 'When it\'s a static page', 'wordpress-heatmap-insights-plugin' ); ?></span></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Sampling, logged-in users and privacy signals.
	 *
	 * @return void
	 */
	public function render_visitors() {
		?>
		<div class="whip-field">
			<label for="whip-sample"><?php esc_html_e( 'Record', 'wordpress-heatmap-insights-plugin' ); ?></label>
			<input id="whip-sample" class="small-text" type="number" min="1" max="100" step="1" name="<?php echo esc_attr( self::name( 'sample' ) ); ?>" value="<?php echo esc_attr( (int) $this->plugin->get_setting( 'sample' ) ); ?>">
			<span><?php esc_html_e( '% of page views', 'wordpress-heatmap-insights-plugin' ); ?></span>
		</div>
		<p class="description"><?php esc_html_e( 'On busy sites, a sample (say 25%) gives the same picture with less work for your server.', 'wordpress-heatmap-insights-plugin' ); ?></p>
		<div class="whip-setting">
			<label class="whip-check"><input type="checkbox" name="<?php echo esc_attr( self::name( 'gpc' ) ); ?>" value="1" <?php checked( 1, (int) $this->plugin->get_setting( 'gpc' ) ); ?>> <span><?php esc_html_e( 'Skip visitors whose browser asks not to be tracked', 'wordpress-heatmap-insights-plugin' ); ?></span></label>
			<p class="description"><?php esc_html_e( 'Global Privacy Control and Do Not Track.', 'wordpress-heatmap-insights-plugin' ); ?></p>
		</div>
		<div class="whip-setting">
			<label class="whip-check"><input type="checkbox" name="<?php echo esc_attr( self::name( 'logged_in' ) ); ?>" value="1" <?php checked( 1, (int) $this->plugin->get_setting( 'logged_in' ) ); ?>> <span><?php esc_html_e( 'Also record logged-in users', 'wordpress-heatmap-insights-plugin' ); ?></span></label>
			<p class="description"><?php esc_html_e( 'Off by default, so you and your team don\'t skew the heatmaps.', 'wordpress-heatmap-insights-plugin' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Retention and deleting data.
	 *
	 * @return void
	 */
	public function render_data() {
		$current = (int) $this->plugin->get_setting( 'retention' );
		?>
		<div class="whip-field">
			<label for="whip-retention"><?php esc_html_e( 'Keep data for', 'wordpress-heatmap-insights-plugin' ); ?></label>
			<select id="whip-retention" name="<?php echo esc_attr( self::name( 'retention' ) ); ?>">
				<?php foreach ( WHIP_Plugin::RETENTION as $days ) : ?>
					<option value="<?php echo esc_attr( $days ); ?>" <?php selected( $current, $days ); ?>>
						<?php
						/* translators: %s: number of days. */
						echo esc_html( 365 === $days ? __( '1 year', 'wordpress-heatmap-insights-plugin' ) : sprintf( __( '%s days', 'wordpress-heatmap-insights-plugin' ), self::n( $days ) ) );
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<p class="description"><?php esc_html_e( 'Older days are deleted automatically once a day.', 'wordpress-heatmap-insights-plugin' ); ?></p>
		<div class="whip-danger">
			<p><?php esc_html_e( 'Start over: delete every recorded click and scroll for every page.', 'wordpress-heatmap-insights-plugin' ); ?></p>
			<a class="button whip-button-danger" data-whip-clear href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CLEAR_ACTION ), self::CLEAR_ACTION ) ); ?>"><?php esc_html_e( 'Delete all heatmap data', 'wordpress-heatmap-insights-plugin' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Admin-post handler: delete all recorded data.
	 *
	 * @return void
	 */
	public function clear() {
		if ( ! current_user_can( WHIP_Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'wordpress-heatmap-insights-plugin' ), 403 );
		}

		check_admin_referer( self::CLEAR_ACTION );
		WHIP_Install::clear();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&whip-cleared=1#settings' ) );
		exit;
	}

	/**
	 * Save, status, privacy, how it works, updates.
	 *
	 * @return void
	 */
	private function render_sidebar() {
		$types = array();

		foreach ( (array) $this->plugin->get_setting( 'post_types' ) as $type ) {
			$object = get_post_type_object( $type );

			if ( $object ) {
				$types[] = $object->labels->name;
			}
		}

		$on     = (bool) $this->plugin->get_setting( 'enabled' );
		$status = array(
			array( $on, $on ? __( 'Recording clicks and scrolling', 'wordpress-heatmap-insights-plugin' ) : __( 'Recording is off', 'wordpress-heatmap-insights-plugin' ) ),
			/* translators: %s: list of content types. */
			array( $on && $types, $types ? sprintf( __( 'Tracked: %s', 'wordpress-heatmap-insights-plugin' ), implode( ', ', $types ) ) : __( 'No content types tracked', 'wordpress-heatmap-insights-plugin' ) ),
			/* translators: %s: percentage. */
			array( true, sprintf( __( 'Sample: %s%% of page views', 'wordpress-heatmap-insights-plugin' ), self::n( $this->plugin->get_setting( 'sample' ) ) ) ),
			/* translators: %s: number of days. */
			array( true, sprintf( __( 'Data kept for %s days', 'wordpress-heatmap-insights-plugin' ), self::n( $this->plugin->get_setting( 'retention' ) ) ) ),
		);
		$stored = array(
			array( 'check', __( 'Click spots and scroll depth, added up per page and day', 'wordpress-heatmap-insights-plugin' ) ),
			array( 'check', __( 'Which elements were clicked, with their short visible text', 'wordpress-heatmap-insights-plugin' ) ),
			array( 'x', __( 'No cookies, IP addresses or visitor IDs', 'wordpress-heatmap-insights-plugin' ) ),
			array( 'x', __( 'Nothing typed into forms', 'wordpress-heatmap-insights-plugin' ) ),
			array( 'x', __( 'No third-party service: it all stays on your site', 'wordpress-heatmap-insights-plugin' ) ),
		);
		?>
		<div class="postbox whip-save-box" data-whip-panel="settings">
			<div class="postbox-header"><h2 class="hndle"><?php echo self::icon( 'save' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php esc_html_e( 'Save', 'wordpress-heatmap-insights-plugin' ); ?></h2></div>
			<div class="inside">
				<p><?php esc_html_e( 'Changes apply to new visits. Recorded data isn\'t changed.', 'wordpress-heatmap-insights-plugin' ); ?></p>
				<?php submit_button( __( 'Save Changes', 'wordpress-heatmap-insights-plugin' ), 'primary large', 'submit', false ); ?>
			</div>
		</div>

		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle"><?php echo self::icon( 'activity' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php esc_html_e( 'Status', 'wordpress-heatmap-insights-plugin' ); ?></h2></div>
			<div class="inside">
				<ul class="whip-checklist">
					<?php foreach ( $status as $item ) : ?>
						<li class="<?php echo $item[0] ? 'is-ok' : 'is-off'; ?>"><?php echo self::icon( $item[0] ? 'circle-check' : 'circle-dot', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><span><?php echo esc_html( $item[1] ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>

		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle"><?php echo self::icon( 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php esc_html_e( 'What\'s stored', 'wordpress-heatmap-insights-plugin' ); ?></h2></div>
			<div class="inside">
				<ul class="whip-checklist">
					<?php foreach ( $stored as $item ) : ?>
						<li class="<?php echo 'check' === $item[0] ? 'is-ok' : 'is-off'; ?>"><?php echo self::icon( 'check' === $item[0] ? 'circle-check' : 'circle-x', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><span><?php echo esc_html( $item[1] ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>

		<?php
		$this->render_updates_box();
	}

	/**
	 * Where updates come from.
	 *
	 * @return void
	 */
	private function render_updates_box() {
		$repo_label = preg_replace( '#^https?://[^/]+/#', '', untrailingslashit( WHIP_REPO ) );
		$check_url  = WHIP_Updater::check_now_url();
		?>
		<div class="postbox whip-updates-box">
			<div class="postbox-header"><h2 class="hndle"><?php echo self::icon( 'refresh-cw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php esc_html_e( 'Updates', 'wordpress-heatmap-insights-plugin' ); ?></h2></div>
			<div class="inside">
				<p>
					<?php
					/* translators: %s: installed plugin version. */
					printf( esc_html__( 'Installed version: %s', 'wordpress-heatmap-insights-plugin' ), '<strong>' . esc_html( WHIP_VERSION ) . '</strong>' );
					?>
				</p>
				<?php if ( WHIP_Updater::is_dev_copy() ) : ?>
					<p>
						<?php
						printf(
							/* translators: 1: repo, 2: constant name. */
							esc_html__( 'Releases come from %1$s, but update checks are off on this development copy so an update can\'t overwrite your work. Define %2$s as false in wp-config.php to test updates here.', 'wordpress-heatmap-insights-plugin' ),
							'<a href="' . esc_url( WHIP_REPO ) . '" target="_blank" rel="noopener">' . esc_html( $repo_label ) . '</a>',
							'<code>WHIP_DEV_MODE</code>'
						);
						?>
					</p>
				<?php else : ?>
					<p>
						<?php
						printf(
							/* translators: %s: repo. */
							esc_html__( 'Updates come from the latest release of %s.', 'wordpress-heatmap-insights-plugin' ),
							'<a href="' . esc_url( WHIP_REPO ) . '" target="_blank" rel="noopener">' . esc_html( $repo_label ) . '</a>'
						);
						?>
					</p>
					<?php if ( $check_url ) : ?>
						<p><a class="button" href="<?php echo esc_url( $check_url ); ?>"><?php esc_html_e( 'Check for updates', 'wordpress-heatmap-insights-plugin' ); ?></a></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * One page's heatmap: the page in a frame with the overlay, controls, and
	 * the most-clicked elements.
	 *
	 * @param WP_Post $post Page.
	 * @return void
	 */
	private function render_viewer( WP_Post $post ) {
		$device = self::arg( 'device', array_keys( WHIP_Plugin::DEVICES ), 0 );
		$days   = self::arg( 'days', WHIP_Reports::PERIODS, 30 );
		$mode   = isset( $_GET['mode'] ) && 'scroll' === $_GET['mode'] ? 'scroll' : 'clicks'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view.
		$report = WHIP_Store::report( $post->ID, $device, $days );
		$title  = '' !== trim( get_the_title( $post ) ) ? wp_strip_all_tags( get_the_title( $post ) ) : __( '(no title)', 'wordpress-heatmap-insights-plugin' );
		$link   = get_permalink( $post );
		$frame  = add_query_arg(
			array(
				WHIP_Tracker::VIEW_ARG => 1,
				'device'               => $device,
				'days'                 => $days,
				'mode'                 => $mode,
			),
			$link
		);
		$keep   = array(
			'view'   => $post->ID,
			'device' => $device,
			'days'   => $days,
			'mode'   => $mode,
		);
		$depth  = 0;
		$scroll = 0;

		foreach ( $report['scroll'] as $row ) {
			$depth  += $row[0] * $row[1];
			$scroll += $row[1];
		}

		$top_clicks = $report['elements'] ? max( 1, $report['elements'][0]['clicks'] ) : 1;
		$icons      = array( 'monitor', 'tablet', 'smartphone' );
		?>
		<div class="whip-viewer-head">
			<div class="whip-viewer-title">
				<a class="whip-back" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&days=' . $days ) ); ?>"><?php echo self::icon( 'arrow-left', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php esc_html_e( 'All pages', 'wordpress-heatmap-insights-plugin' ); ?></a>
				<h2><?php echo esc_html( $title ); ?></h2>
				<a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener" class="whip-muted"><?php echo esc_html( wp_make_link_relative( $link ) ); ?></a>
			</div>
			<div class="whip-controls">
				<span class="whip-seg" role="group" aria-label="<?php esc_attr_e( 'Map', 'wordpress-heatmap-insights-plugin' ); ?>">
					<?php
					foreach ( array(
						'clicks' => array( 'mouse-pointer-click', __( 'Clicks', 'wordpress-heatmap-insights-plugin' ) ),
						'scroll' => array( 'arrow-down-to-line', __( 'Scroll', 'wordpress-heatmap-insights-plugin' ) ),
					) as $id => $item ) :
						?>
						<a href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => self::PAGE ), $keep, array( 'mode' => $id ) ), admin_url( 'admin.php' ) ) ); ?>" class="<?php echo $mode === $id ? 'is-active' : ''; ?>"><?php echo self::icon( $item[0], 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php echo esc_html( $item[1] ); ?></a>
					<?php endforeach; ?>
				</span>
				<span class="whip-seg" role="group" aria-label="<?php esc_attr_e( 'Device', 'wordpress-heatmap-insights-plugin' ); ?>">
					<?php foreach ( WHIP_Plugin::DEVICES as $id => $unused ) : ?>
						<a href="<?php echo esc_url( add_query_arg( array_merge( array( 'page' => self::PAGE ), $keep, array( 'device' => $id ) ), admin_url( 'admin.php' ) ) ); ?>" class="<?php echo $device === $id ? 'is-active' : ''; ?>"><?php echo self::icon( $icons[ $id ], 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php echo esc_html( WHIP_Plugin::device_label( $id ) ); ?> <span class="whip-count"><?php echo esc_html( self::n( $report['devices'][ $id ] ) ); ?></span></a>
					<?php endforeach; ?>
				</span>
				<?php $this->render_periods( $days, $keep ); ?>
			</div>
		</div>

		<div class="whip-viewer">
			<div class="whip-stage">
				<div class="whip-stage-bar"><i></i><i></i><i></i><span class="whip-stage-url"><?php echo esc_html( $link ); ?></span></div>
				<div class="whip-frame-box" data-whip-frame-box data-width="<?php echo esc_attr( self::FRAME_WIDTHS[ $device ] ); ?>">
					<iframe src="<?php echo esc_url( $frame ); ?>" title="<?php esc_attr_e( 'Page with its heatmap', 'wordpress-heatmap-insights-plugin' ); ?>" data-whip-frame width="<?php echo esc_attr( self::FRAME_WIDTHS[ $device ] ); ?>"></iframe>
				</div>
			</div>

			<div class="whip-panel">
				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle"><?php echo self::icon( 'gauge' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php echo esc_html( WHIP_Plugin::device_label( $device ) ); ?></h2></div>
					<div class="inside">
						<div class="whip-mini-stats">
							<div><strong><?php echo esc_html( self::n( $report['views'] ) ); ?></strong><span><?php esc_html_e( 'Views', 'wordpress-heatmap-insights-plugin' ); ?></span></div>
							<div><strong><?php echo esc_html( self::n( $report['clicks'] ) ); ?></strong><span><?php esc_html_e( 'Clicks', 'wordpress-heatmap-insights-plugin' ); ?></span></div>
							<div><strong><?php echo esc_html( $scroll ? self::n( round( $depth / $scroll ) ) . '%' : '–' ); ?></strong><span><?php esc_html_e( 'Avg. depth', 'wordpress-heatmap-insights-plugin' ); ?></span></div>
						</div>
					</div>
				</div>

				<div class="postbox">
					<div class="postbox-header"><h2 class="hndle"><?php echo self::icon( 'list-ordered' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled SVG. ?><?php esc_html_e( 'Most clicked', 'wordpress-heatmap-insights-plugin' ); ?></h2></div>
					<div class="inside">
						<?php if ( ! $report['elements'] ) : ?>
							<p class="whip-muted"><?php esc_html_e( 'No clicks recorded on this device in this period.', 'wordpress-heatmap-insights-plugin' ); ?></p>
						<?php else : ?>
							<ol class="whip-top">
								<?php foreach ( $report['elements'] as $element ) : ?>
									<?php $share = $report['clicks'] ? round( 100 * $element['clicks'] / $report['clicks'] ) : 0; ?>
									<li tabindex="0" data-whip-path="<?php echo esc_attr( $element['selector'] ); ?>" title="<?php esc_attr_e( 'Show on the page', 'wordpress-heatmap-insights-plugin' ); ?>">
										<span class="whip-top-row">
											<span class="whip-top-name"><?php echo esc_html( '' !== $element['label'] ? $element['label'] : $element['selector'] ); ?></span>
											<span class="whip-top-n">
												<?php
												/* translators: 1: number of clicks, 2: share of all clicks. */
												echo esc_html( sprintf( __( '%1$s · %2$s%%', 'wordpress-heatmap-insights-plugin' ), self::n( $element['clicks'] ), self::n( $share ) ) );
												?>
											</span>
										</span>
										<?php if ( '' !== $element['label'] ) : ?>
											<span class="whip-top-path"><?php echo esc_html( $element['selector'] ); ?></span>
										<?php endif; ?>
										<span class="whip-top-bar"><span style="width:<?php echo esc_attr( round( 100 * $element['clicks'] / $top_clicks ) ); ?>%"></span></span>
										<?php if ( $element['rage'] || ! $element['interactive'] ) : ?>
											<span class="whip-badges">
												<?php if ( $element['rage'] ) : ?>
													<span class="whip-badge is-rage">
														<?php
														/* translators: %s: number of rage clicks. */
														echo esc_html( sprintf( _n( '%s rage click', '%s rage clicks', $element['rage'], 'wordpress-heatmap-insights-plugin' ), self::n( $element['rage'] ) ) );
														?>
													</span>
												<?php endif; ?>
												<?php if ( ! $element['interactive'] ) : ?>
													<span class="whip-badge is-dead"><?php esc_html_e( 'Not a link', 'wordpress-heatmap-insights-plugin' ); ?></span>
												<?php endif; ?>
											</span>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ol>
							<p class="description"><?php esc_html_e( '"Rage clicks" are quick repeated clicks in one spot, a sign of frustration. "Not a link" means people click something that doesn\'t do anything.', 'wordpress-heatmap-insights-plugin' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
