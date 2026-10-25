<?php
/**
 * Front end: manifest link and PWA meta tags in the head, the front-end script and styles,
 * the install button shortcode and the minifier exclusions.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end output.
 */
class DPWA_Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'head' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'template_redirect', array( $this, 'protect_password_posts' ) );
		add_shortcode( 'dpwa_install_button', array( $this, 'shortcode' ) );
		$this->register_optimizer_exclusions();
	}

	/**
	 * Whether the PWA tags and script belong on the current request.
	 *
	 * @return bool
	 */
	private function should_output() {
		if ( is_admin() || is_feed() || is_customize_preview() ) {
			return false;
		}
		if ( function_exists( 'is_embed' ) && is_embed() ) {
			return false;
		}

		/**
		 * Filter whether the manifest link, meta tags and script are output on this request.
		 *
		 * @param bool $output Default true.
		 */
		return (bool) apply_filters( 'dpwa_should_output', true );
	}

	/**
	 * Password-protected posts must never be stored by the worker. WordPress 6.1+ already sends
	 * no-cache headers for them; this covers the older versions the plugin supports.
	 */
	public function protect_password_posts() {
		if ( is_singular() && post_password_required() ) {
			nocache_headers();
		}
	}

	/**
	 * Manifest link and the meta tags browsers use for installed apps.
	 */
	public function head() {
		if ( ! $this->should_output() ) {
			return;
		}
		$settings = dpwa_get_option();
		$short    = (string) $settings['short_name'];
		$apple    = DPWA_Icons::apple_touch_icon();

		echo "\n<!-- Demfilz PWA -->\n";
		echo '<link rel="manifest" href="' . esc_url( add_query_arg( 'v', dpwa_cache_version(), DPWA_Router::url( 'manifest' ) ) ) . '">' . "\n";
		if ( ! empty( $settings['theme_color_meta'] ) ) {
			echo '<meta name="theme-color" content="' . esc_attr( $settings['theme_color'] ) . '">' . "\n";
		}
		echo '<meta name="application-name" content="' . esc_attr( $short ) . '">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="' . esc_attr( $settings['status_bar'] ) . '">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( $short ) . '">' . "\n";
		if ( '' !== $apple ) {
			echo '<link rel="apple-touch-icon" sizes="180x180" href="' . esc_url( $apple ) . '">' . "\n";
		}
		echo "<!-- /Demfilz PWA -->\n";
	}

	/**
	 * Enqueue the front-end script and styles with their configuration.
	 */
	public function enqueue() {
		if ( ! $this->should_output() ) {
			return;
		}
		wp_enqueue_style( 'dpwa', DPWA_URL . 'assets/css/dpwa.css', array(), DPWA_VERSION );
		wp_enqueue_script( 'dpwa', DPWA_URL . 'assets/js/dpwa.js', array(), DPWA_VERSION, true );
		wp_add_inline_script(
			'dpwa',
			'window.DPWA = ' . wp_json_encode( $this->script_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Configuration handed to the front-end script.
	 *
	 * @return array
	 */
	private function script_config() {
		$settings = dpwa_get_option();
		$icons    = DPWA_Icons::resolve();

		$config = array(
			'sw'               => ! empty( $settings['sw_enabled'] ) ? DPWA_Router::url( 'sw' ) : '',
			'scope'            => dpwa_home_path(),
			'cachePrefix'      => 'dpwa',
			'manifest'         => DPWA_Router::url( 'manifest' ),
			'name'             => (string) $settings['name'],
			'shortName'        => (string) $settings['short_name'],
			'themeColor'       => (string) $settings['theme_color'],
			'icon'             => isset( $icons['icons'][192] ) ? $icons['icons'][192] : '',
			'banner'           => array(
				'enabled'     => ! empty( $settings['banner_enabled'] ),
				'delay'       => max( 0, (int) $settings['banner_delay'] ),
				'minVisits'   => max( 1, (int) $settings['banner_min_visits'] ),
				'dismissDays' => max( 1, (int) $settings['banner_dismiss_days'] ),
				'title'       => (string) $settings['banner_title'],
				'text'        => (string) $settings['banner_text'],
				'iosEnabled'  => ! empty( $settings['ios_enabled'] ),
			),
			'offlineIndicator' => ! empty( $settings['offline_indicator'] ),
			'updateToast'      => ! empty( $settings['update_toast'] ),
			'strings'          => array(
				'bannerLabel'  => __( 'Install this site as an app', 'demfilz-pwa' ),
				/* translators: %s: the app short name */
				'installTitle' => __( 'Install %s', 'demfilz-pwa' ),
				'install'      => __( 'Install', 'demfilz-pwa' ),
				'later'        => __( 'Not now', 'demfilz-pwa' ),
				'gotIt'        => __( 'Got it', 'demfilz-pwa' ),
				'iosText'      => __( 'Tap Share (the square with an arrow: at the bottom of Safari on iPhone, at the top on iPad), then choose "Add to Home Screen".', 'demfilz-pwa' ),
				'offline'      => __( 'You are offline', 'demfilz-pwa' ),
				'updated'      => __( 'This site has been updated.', 'demfilz-pwa' ),
				'reload'       => __( 'Reload', 'demfilz-pwa' ),
				'close'        => __( 'Close', 'demfilz-pwa' ),
			),
		);

		/**
		 * Filter the configuration handed to the front-end script.
		 *
		 * @param array $config Configuration.
		 */
		$filtered = apply_filters( 'dpwa_script_config', $config );

		return is_array( $filtered ) ? $filtered : $config;
	}

	/**
	 * [dpwa_install_button text="Install app" class=""] - hidden until the site is installable.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts  = shortcode_atts(
			array(
				'text'  => __( 'Install app', 'demfilz-pwa' ),
				'class' => '',
			),
			$atts,
			'dpwa_install_button'
		);
		$class = trim( 'dpwa-install-button ' . $atts['class'] );
		return '<button type="button" class="' . esc_attr( $class ) . '" data-dpwa-install hidden>' . esc_html( $atts['text'] ) . '</button>';
	}

	/**
	 * Keep the front-end script out of minify/combine bundles, which can serve stale copies
	 * for months after an update (the file carries its own version query string).
	 */
	private function register_optimizer_exclusions() {
		add_filter(
			'w3tc_minify_js_do_tag_minification',
			function ( $do_minify, $script_tag = '', $file = '' ) {
				if ( false !== strpos( (string) $file, 'demfilz-pwa' ) || false !== strpos( (string) $script_tag, 'demfilz-pwa' ) ) {
					return false;
				}
				return $do_minify;
			},
			10,
			3
		);

		add_filter(
			'autoptimize_filter_js_exclude',
			function ( $exclude ) {
				return rtrim( (string) $exclude, ', ' ) . ', demfilz-pwa';
			}
		);

		$list_exclude = function ( $excludes ) {
			$excludes   = is_array( $excludes ) ? $excludes : array();
			$excludes[] = 'demfilz-pwa';
			return $excludes;
		};
		add_filter( 'litespeed_optimize_js_excludes', $list_exclude );
		add_filter( 'litespeed_optm_js_defer_exc', $list_exclude );
		add_filter( 'rocket_delay_js_exclusions', $list_exclude );
		add_filter( 'sgo_js_minify_exclude', $list_exclude );
		add_filter( 'sgo_javascript_combine_exclude', $list_exclude );

		$rocket_exclude = function ( $excludes ) {
			$excludes   = is_array( $excludes ) ? $excludes : array();
			$excludes[] = '/wp-content/plugins/demfilz-pwa/(.*)\.js';
			return $excludes;
		};
		add_filter( 'rocket_exclude_js', $rocket_exclude );
		add_filter( 'rocket_minify_excluded_external_js', $rocket_exclude );
	}
}
