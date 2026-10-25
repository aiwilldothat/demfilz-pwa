<?php
/**
 * Admin: the Settings > PWA screen, sanitisation, diagnostics, notices and the clear-caches action.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings screen.
 */
class DPWA_Admin {

	const PAGE  = 'demfilz-pwa';
	const GROUP = 'dpwa_settings_group';

	/**
	 * Labels of fields whose invalid entries were left out during the current save.
	 *
	 * @var string[]
	 */
	private $dropped = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'current_screen', array( $this, 'maybe_build_site_icon_set' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'admin_post_dpwa_clear_caches', array( $this, 'handle_clear_caches' ) );
	}

	/**
	 * Settings > PWA.
	 */
	public function add_menu() {
		add_options_page(
			__( 'PWA Settings', 'demfilz-pwa' ),
			__( 'PWA', 'demfilz-pwa' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Build the Site Icon fallback set when an administrator loads an admin screen and it is
	 * missing or stale (covers upgrades from builds without it and network-activated sites).
	 * Runs only on real admin screens: never from admin-ajax, cron or front-end requests.
	 */
	public function maybe_build_site_icon_set() {
		if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() || get_current_user_id() <= 0 || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$site_icon_id = (int) get_option( 'site_icon', 0 );
		if ( $site_icon_id <= 0 ) {
			return;
		}
		$settings = dpwa_get_option();
		if ( ! empty( $settings['icon_files'] ) ) {
			return;
		}
		$key    = $site_icon_id . '|' . $settings['background_color'];
		$stored = get_option( DPWA_Icons::SITE_ICON_OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['key'] ) && $stored['key'] === $key ) {
			return;
		}
		DPWA_Icons::site_icon_files( $site_icon_id, (string) $settings['background_color'], true );
	}

	/**
	 * Remember that a field had invalid entries left out (reported once after the save).
	 *
	 * @param string $label Field label.
	 */
	private function drop( $label ) {
		if ( '' !== $label && ! in_array( $label, $this->dropped, true ) ) {
			$this->dropped[] = $label;
		}
	}

	/**
	 * Register the single settings option.
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			DPWA_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
	}

	/**
	 * Admin assets, only on our screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'dpwa-admin', DPWA_URL . 'assets/css/dpwa-admin.css', array(), DPWA_VERSION );
		wp_enqueue_script( 'dpwa-admin', DPWA_URL . 'assets/js/dpwa-admin.js', array( 'jquery' ), DPWA_VERSION, true );

		$settings = dpwa_get_option();
		$icons    = DPWA_Icons::resolve();
		$config   = array(
			'homeUrl'      => home_url( '/' ),
			'homeOrigin'   => $this->origin( home_url( '/' ) ),
			'scope'        => dpwa_home_path(),
			'manifestUrl'  => DPWA_Router::url( 'manifest' ),
			'swUrl'        => DPWA_Router::url( 'sw' ),
			'offlineUrl'   => DPWA_Router::url( 'offline' ),
			'secure'       => dpwa_is_secure_origin(),
			'swEnabled'    => ! empty( $settings['sw_enabled'] ),
			'iconSource'   => $icons['source'],
			'fallbackIcon' => DPWA_URL . 'assets/icons/icon-192.png',
			'strings'      => array(
				'chooseTitle'      => __( 'Choose an app icon', 'demfilz-pwa' ),
				'chooseButton'     => __( 'Use this icon', 'demfilz-pwa' ),
				'iconSmall'        => __( 'This image is smaller than 512 x 512 pixels, so it will be enlarged and may look soft on the home screen.', 'demfilz-pwa' ),
				'iconNotSquare'    => __( 'This image is not square, so it will be centred on the background colour.', 'demfilz-pwa' ),
				'running'          => __( 'Running checks...', 'demfilz-pwa' ),
				'https'            => __( 'Secure origin (HTTPS)', 'demfilz-pwa' ),
				'httpsFail'        => __( 'The site is not served over HTTPS. Browsers only register service workers and offer installation on secure origins.', 'demfilz-pwa' ),
				'manifest'         => __( 'Web app manifest', 'demfilz-pwa' ),
				'manifestFail'     => __( 'The manifest could not be loaded. If you use a caching plugin, purge it; if you use nginx, make sure unknown URLs fall through to index.php.', 'demfilz-pwa' ),
				'manifestInvalid'  => __( 'The manifest loaded but is not valid JSON.', 'demfilz-pwa' ),
				'manifestMissing'  => __( 'Missing members:', 'demfilz-pwa' ),
				'icons'            => __( 'App icons (192 and 512 pixels)', 'demfilz-pwa' ),
				'iconsFail'        => __( 'The manifest does not list both a 192 and a 512 pixel PNG icon.', 'demfilz-pwa' ),
				'iconsBundled'     => __( 'Using the bundled placeholder icon. Choose your own icon below so the installed app carries your brand.', 'demfilz-pwa' ),
				'iconsSiteIcon'    => __( 'Using the Site Icon from Settings > General.', 'demfilz-pwa' ),
				'iconsCustom'      => __( 'Using the icon chosen below.', 'demfilz-pwa' ),
				'sw'               => __( 'Service worker script', 'demfilz-pwa' ),
				'swOff'            => __( 'The service worker is switched off in Advanced. The site is not installable by most browsers without it.', 'demfilz-pwa' ),
				'swFail'           => __( 'The service worker script could not be loaded, or is not served as JavaScript.', 'demfilz-pwa' ),
				'offline'          => __( 'Offline page', 'demfilz-pwa' ),
				'offlineFail'      => __( 'The offline page could not be loaded.', 'demfilz-pwa' ),
				'homeTags'         => __( 'Home page tags (manifest link, theme-color, viewport)', 'demfilz-pwa' ),
				'homeTagsFail'     => __( 'The home page could not be fetched.', 'demfilz-pwa' ),
				'homeNoManifest'   => __( 'The home page does not carry the manifest link. Another plugin or a cache may be stripping the head output; purge caches and check for a second PWA plugin.', 'demfilz-pwa' ),
				'homeNoViewport'   => __( 'The theme has no viewport meta tag, so the site is not mobile-friendly. Installability checks require it.', 'demfilz-pwa' ),
				'homeNoThemeColor' => __( 'No theme-color meta tag on the home page (switch it on under Appearance).', 'demfilz-pwa' ),
				'registration'     => __( 'Service worker registered in this browser', 'demfilz-pwa' ),
				'registrationNo'   => __( 'Not registered here yet. Open the front end of the site once in this browser and re-run the checks.', 'demfilz-pwa' ),
				'registrationNa'   => __( 'Cannot be checked from the admin area because the site address and the WordPress address are on different origins.', 'demfilz-pwa' ),
				'unsupported'      => __( 'This browser does not support service workers.', 'demfilz-pwa' ),
				'iconsNoMaskable'  => __( 'No maskable variants are listed, so Android shows the icon shrunk inside a white circle; choose an icon below or set a Site Icon so they can be generated.', 'demfilz-pwa' ),
				'anon'             => __( 'What anonymous visitors receive (storable pages, one manifest link)', 'demfilz-pwa' ),
				'anonNoStore'      => __( 'Pages sent to visitors carry a Cache-Control header that forbids storing them, so visited pages will not open offline; check your host or caching plugin settings. Header:', 'demfilz-pwa' ),
				/* translators: %d: number of manifest links found on the home page */
				'anonManifests'    => __( 'The home page contains %d manifest links and browsers use the first one; remove the other PWA plugin or the theme manifest.', 'demfilz-pwa' ),
				'pass'             => __( 'Pass', 'demfilz-pwa' ),
				'fail'             => __( 'Fail', 'demfilz-pwa' ),
				'warn'             => __( 'Review', 'demfilz-pwa' ),
			),
		);
		wp_add_inline_script( 'dpwa-admin', 'window.DPWA_ADMIN = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Origin (scheme://host[:port]) of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function origin( $url ) {
		$parts   = wp_parse_url( $url );
		$scheme  = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http';
		$origin  = $scheme . '://' . ( isset( $parts['host'] ) ? $parts['host'] : '' );
		$default = 'https' === $scheme ? 443 : 80;
		if ( ! empty( $parts['port'] ) && (int) $parts['port'] !== $default ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return strtolower( $origin );
	}

	/**
	 * Sanitize the settings on save.
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public function sanitize( $input ) {
		$defaults = dpwa_default_settings();
		$old      = get_option( DPWA_OPTION_KEY, array() );
		$old      = is_array( $old ) ? array_merge( $defaults, $old ) : $defaults;
		$input    = is_array( $input ) ? $input : array();
		$clean    = array();

		$clean['name']        = $this->text( $input, 'name', 60 );
		$clean['short_name']  = $this->text( $input, 'short_name', 30 );
		$clean['description'] = isset( $input['description'] ) ? mb_substr( sanitize_textarea_field( $input['description'] ), 0, 300 ) : '';

		$clean['theme_color']      = dpwa_sanitize_hex_color( isset( $input['theme_color'] ) ? $input['theme_color'] : '' );
		$clean['background_color'] = dpwa_sanitize_hex_color( isset( $input['background_color'] ) ? $input['background_color'] : '' );
		if ( '' === $clean['theme_color'] ) {
			$clean['theme_color'] = $defaults['theme_color'];
		}
		if ( '' === $clean['background_color'] ) {
			$clean['background_color'] = $defaults['background_color'];
		}

		$clean['display']     = $this->choice( $input, 'display', array( 'standalone', 'minimal-ui', 'fullscreen', 'browser' ), $defaults['display'] );
		$clean['orientation'] = $this->choice( $input, 'orientation', array( 'any', 'natural', 'portrait', 'landscape' ), $defaults['orientation'] );
		$clean['status_bar']  = $this->choice( $input, 'status_bar', array( 'default', 'black', 'black-translucent' ), $defaults['status_bar'] );
		$raw_start            = isset( $input['start_path'] ) && is_scalar( $input['start_path'] ) ? trim( (string) $input['start_path'] ) : '';
		$clean['start_path']  = $this->path( $raw_start, '' );
		if ( '' === $clean['start_path'] ) {
			if ( '' !== $raw_start ) {
				$this->drop( __( 'Start path', 'demfilz-pwa' ) );
			}
			$clean['start_path'] = '/';
		}

		$clean['utm_tracking']      = empty( $input['utm_tracking'] ) ? 0 : 1;
		$clean['theme_color_meta']  = empty( $input['theme_color_meta'] ) ? 0 : 1;
		$clean['banner_enabled']    = empty( $input['banner_enabled'] ) ? 0 : 1;
		$clean['ios_enabled']       = empty( $input['ios_enabled'] ) ? 0 : 1;
		$clean['offline_indicator'] = empty( $input['offline_indicator'] ) ? 0 : 1;
		$clean['update_toast']      = empty( $input['update_toast'] ) ? 0 : 1;
		$clean['cache_pages']       = empty( $input['cache_pages'] ) ? 0 : 1;
		$clean['sw_enabled']        = empty( $input['sw_enabled'] ) ? 0 : 1;

		$clean['banner_delay']        = $this->number( $input, 'banner_delay', 0, 120, $defaults['banner_delay'] );
		$clean['banner_min_visits']   = $this->number( $input, 'banner_min_visits', 1, 20, $defaults['banner_min_visits'] );
		$clean['banner_dismiss_days'] = $this->number( $input, 'banner_dismiss_days', 1, 365, $defaults['banner_dismiss_days'] );
		$clean['page_timeout']        = $this->number( $input, 'page_timeout', 2, 30, $defaults['page_timeout'] );
		$clean['max_pages']           = $this->number( $input, 'max_pages', 5, 500, $defaults['max_pages'] );
		$clean['max_assets']          = $this->number( $input, 'max_assets', 5, 500, $defaults['max_assets'] );
		$clean['max_images']          = $this->number( $input, 'max_images', 5, 500, $defaults['max_images'] );
		$clean['max_fonts']           = $this->number( $input, 'max_fonts', 5, 200, $defaults['max_fonts'] );

		$clean['banner_title']    = $this->text( $input, 'banner_title', 80 );
		$clean['banner_text']     = $this->text( $input, 'banner_text', 200 );
		$clean['offline_heading'] = $this->text( $input, 'offline_heading', 80 );
		$clean['offline_message'] = isset( $input['offline_message'] ) ? mb_substr( sanitize_textarea_field( $input['offline_message'] ), 0, 400 ) : '';

		$clean['shortcuts'] = $this->shortcuts( isset( $input['shortcuts'] ) ? $input['shortcuts'] : array() );

		$clean['never_cache']   = $this->lines( isset( $input['never_cache'] ) ? $input['never_cache'] : '', 50, '/^[\p{L}\p{N} _\-.\/?=&%:~+]{3,200}$/u', __( 'Never cache', 'demfilz-pwa' ) );
		$clean['extra_origins'] = $this->origins( isset( $input['extra_origins'] ) ? $input['extra_origins'] : '' );

		$clean['categories']     = $this->categories( isset( $input['categories'] ) ? $input['categories'] : '' );
		$clean['precache_paths'] = $this->paths_list( isset( $input['precache_paths'] ) ? $input['precache_paths'] : '' );
		$clean['screenshots']    = $this->screenshots( isset( $input['screenshots'] ) ? $input['screenshots'] : array() );

		// Icon: keep the generated files unless the icon or the background colour changed.
		$clean['icon_id']    = isset( $input['icon_id'] ) ? absint( $input['icon_id'] ) : 0;
		$clean['icon_files'] = isset( $old['icon_files'] ) && is_array( $old['icon_files'] ) ? $old['icon_files'] : array();

		$regenerated = false;
		$icon_error  = null;

		if ( 0 === $clean['icon_id'] ) {
			if ( ! empty( $clean['icon_files'] ) ) {
				DPWA_Icons::delete_generated( 'icon' );
			}
			$clean['icon_files'] = array();
		} elseif ( $clean['icon_id'] !== (int) $old['icon_id'] || $clean['background_color'] !== (string) $old['background_color'] || empty( $clean['icon_files'] ) ) {
			$generated = $this->generate_icons( $clean['icon_id'], $clean['background_color'] );
			if ( is_wp_error( $generated ) ) {
				$icon_error          = $generated;
				$clean['icon_files'] = array();
			} else {
				$regenerated         = true;
				$clean['icon_files'] = $generated;
			}
		}

		// The Site Icon fallback set is padded on the background colour: rebuild it here (admin side) when that changes.
		if ( $clean['background_color'] !== (string) $old['background_color'] ) {
			delete_option( DPWA_Icons::SITE_ICON_OPTION );
			DPWA_Icons::delete_generated( 'site-icon' );
			$site_icon_id = (int) get_option( 'site_icon', 0 );
			if ( $site_icon_id > 0 ) {
				DPWA_Icons::site_icon_files( $site_icon_id, $clean['background_color'], true );
			}
		}

		$this->save_notice( $regenerated, $icon_error );

		return $clean;
	}

	/**
	 * Replace the generic "Settings saved." with what actually happened. Runs once per request
	 * because the Settings API can call the sanitizer twice on the first save.
	 *
	 * @param bool          $regenerated Whether the icon set was regenerated.
	 * @param WP_Error|null $icon_error  Icon generation error, if any.
	 */
	private function save_notice( $regenerated, $icon_error ) {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		if ( $icon_error instanceof WP_Error ) {
			add_settings_error(
				DPWA_OPTION_KEY,
				'dpwa_icon',
				$icon_error->get_error_message() . ' ' . __( 'The other settings were saved; the Site Icon or the placeholder icon is used until this is fixed.', 'demfilz-pwa' ),
				'error'
			);
			return;
		}

		$message = __( 'Settings saved. A new app version is published; visitors and installed apps pick it up on their next visit.', 'demfilz-pwa' );
		if ( $regenerated ) {
			$message .= ' ' . __( 'App icons were regenerated in the 512, 192 and 180 pixel sizes plus maskable variants.', 'demfilz-pwa' );
		}
		add_settings_error( DPWA_OPTION_KEY, 'dpwa_saved', $message, 'success' );

		if ( ! empty( $this->dropped ) ) {
			add_settings_error(
				DPWA_OPTION_KEY,
				'dpwa_dropped',
				sprintf(
					/* translators: %s: comma-separated list of field labels */
					__( 'Some entries were not valid and were left out of: %s.', 'demfilz-pwa' ),
					implode( ', ', $this->dropped )
				),
				'warning'
			);
		}
	}

	/**
	 * Generate icons once per request (the Settings API can call the sanitizer twice on first save).
	 *
	 * @param int    $icon_id    Attachment ID.
	 * @param string $background Background colour.
	 * @return array|WP_Error
	 */
	private function generate_icons( $icon_id, $background ) {
		static $results = array();
		$key            = $icon_id . '|' . $background;
		if ( ! isset( $results[ $key ] ) ) {
			$results[ $key ] = DPWA_Icons::generate( $icon_id, $background );
		}
		return $results[ $key ];
	}

	/**
	 * Sanitize a single-line text field with a length cap.
	 *
	 * @param array  $input Raw input.
	 * @param string $key   Field key.
	 * @param int    $max   Maximum length.
	 * @return string
	 */
	private function text( $input, $key, $max ) {
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
			return '';
		}
		return mb_substr( sanitize_text_field( $input[ $key ] ), 0, $max );
	}

	/**
	 * Sanitize a bounded integer.
	 *
	 * @param array  $input    Raw input.
	 * @param string $key      Field key.
	 * @param int    $min      Minimum.
	 * @param int    $max      Maximum.
	 * @param int    $fallback Default when missing.
	 * @return int
	 */
	private function number( $input, $key, $min, $max, $fallback ) {
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) || '' === $input[ $key ] ) {
			return (int) $fallback;
		}
		return max( $min, min( $max, (int) $input[ $key ] ) );
	}

	/**
	 * Sanitize a value that must be one of the allowed choices.
	 *
	 * @param array    $input    Raw input.
	 * @param string   $key      Field key.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Default.
	 * @return string
	 */
	private function choice( $input, $key, $allowed, $fallback ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Sanitize a path relative to the home URL ("/", "/shop/", "/?utm_source=pwa").
	 *
	 * @param string $value    Raw value.
	 * @param string $fallback Returned when the value is empty or not a same-site path.
	 * @return string
	 */
	private function path( $value, $fallback = '/' ) {
		if ( ! is_scalar( $value ) ) {
			return $fallback;
		}
		// Accept percent-encoded and non-ASCII slugs (typed either way) and keep them as UTF-8.
		$value = rawurldecode( trim( (string) $value ) );
		$value = wp_check_invalid_utf8( $value );
		$value = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value ) );
		$home  = untrailingslashit( home_url() );
		if ( 0 === strpos( $value, $home ) ) {
			$value = substr( $value, strlen( $home ) );
		}
		if ( '' === $value ) {
			return $fallback;
		}
		if ( preg_match( '#^[a-z]+:#i', $value ) || 0 === strpos( $value, '//' ) || false !== strpos( $value, '..' ) ) {
			return $fallback;
		}
		if ( ! preg_match( '#^[\p{L}\p{N}/_\-.?=&%+~]+$#u', $value ) ) {
			return $fallback;
		}
		return '/' . ltrim( $value, '/' );
	}

	/**
	 * Sanitize the shortcut rows (always three rows).
	 *
	 * @param mixed $rows Raw rows.
	 * @return array
	 */
	private function shortcuts( $rows ) {
		$out  = array();
		$rows = is_array( $rows ) ? array_values( $rows ) : array();
		for ( $i = 0; $i < 3; $i++ ) {
			$row  = isset( $rows[ $i ] ) && is_array( $rows[ $i ] ) ? $rows[ $i ] : array();
			$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? mb_substr( sanitize_text_field( $row['name'] ), 0, 40 ) : '';
			$path = isset( $row['path'] ) ? $this->path( $row['path'], '' ) : '';
			if ( '' === $name || '' === $path ) {
				$raw_path = isset( $row['path'] ) && is_scalar( $row['path'] ) ? trim( (string) $row['path'] ) : '';
				if ( '' !== $name || '' !== $raw_path ) {
					$this->drop( __( 'App shortcuts', 'demfilz-pwa' ) );
				}
				$name = '';
				$path = '';
			}
			$out[] = array(
				'name' => $name,
				'path' => $path,
			);
		}
		return $out;
	}

	/**
	 * Sanitize the manifest categories (comma separated, lowercase words).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function categories( $value ) {
		$out = array();
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		foreach ( explode( ',', sanitize_text_field( $value ) ) as $category ) {
			$category = strtolower( trim( $category ) );
			if ( '' === $category ) {
				continue;
			}
			if ( ! preg_match( '/^[a-z][a-z0-9 \-]{0,30}$/', $category ) ) {
				$this->drop( __( 'Categories', 'demfilz-pwa' ) );
				continue;
			}
			$out[] = $category;
		}
		return implode( ', ', array_slice( array_values( array_unique( $out ) ), 0, 6 ) );
	}

	/**
	 * Sanitize a one-per-line list of same-site paths.
	 *
	 * @param string $value Raw textarea value.
	 * @return string
	 */
	private function paths_list( $value ) {
		$out = array();
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		foreach ( preg_split( '/[\r\n]+/', (string) $value ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$path = $this->path( $line, '' );
			// Plain pages only: no query strings (cart actions, previews) are ever stored in advance.
			if ( '' === $path || false !== strpos( $path, '?' ) || false !== strpos( $path, '=' ) ) {
				$this->drop( __( 'Store in advance', 'demfilz-pwa' ) );
				continue;
			}
			$out[] = $path;
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/**
	 * Sanitize the screenshot attachment IDs (always three slots, images only).
	 *
	 * @param mixed $ids Raw IDs.
	 * @return int[]
	 */
	private function screenshots( $ids ) {
		$out = array();
		$ids = is_array( $ids ) ? array_values( $ids ) : array();
		for ( $i = 0; $i < 3; $i++ ) {
			$id    = isset( $ids[ $i ] ) && is_scalar( $ids[ $i ] ) ? absint( $ids[ $i ] ) : 0;
			$valid = $id > 0 && wp_attachment_is_image( $id );
			if ( $id > 0 && ! $valid ) {
				$this->drop( __( 'Screenshots', 'demfilz-pwa' ) );
			}
			$out[] = $valid ? $id : 0;
		}
		return $out;
	}

	/**
	 * Sanitize a one-per-line list against a pattern.
	 *
	 * @param string $value   Raw textarea value.
	 * @param int    $max     Maximum lines.
	 * @param string $pattern Regex each line must match.
	 * @param string $label   Field label for the "entries left out" notice.
	 * @return string
	 */
	private function lines( $value, $max, $pattern, $label = '' ) {
		$out = array();
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		foreach ( preg_split( '/[\r\n]+/', (string) $value ) as $line ) {
			$line = trim( sanitize_text_field( rawurldecode( trim( $line ) ) ) );
			if ( '' === $line ) {
				continue;
			}
			// A fragment made only of slashes, dots or dashes would match every URL and switch the worker off.
			if ( ! preg_match( $pattern, $line ) || preg_match( '#^[\s/._\-]+$#', $line ) ) {
				$this->drop( $label );
				continue;
			}
			$out[] = $line;
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/**
	 * Sanitize the extra origins list (scheme + host, http(s) only, never the site itself).
	 *
	 * @param string $value Raw textarea value.
	 * @return string
	 */
	private function origins( $value ) {
		$out  = array();
		$self = $this->origin( home_url( '/' ) );
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		foreach ( preg_split( '/[\r\n]+/', (string) $value ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( false !== strpos( $line, '://' ) && ! preg_match( '#^https?://#i', $line ) ) {
				$this->drop( __( 'Extra origins', 'demfilz-pwa' ) );
				continue;
			}
			if ( ! preg_match( '#^https?://#i', $line ) ) {
				$line = 'https://' . $line;
			}
			$parts = wp_parse_url( esc_url_raw( $line ) );
			if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! preg_match( '/^[a-z0-9.-]+$/i', $parts['host'] ) ) {
				$this->drop( __( 'Extra origins', 'demfilz-pwa' ) );
				continue;
			}
			$origin = $this->origin( $parts['scheme'] . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) );
			if ( $origin === $self ) {
				continue;
			}
			$out[] = $origin;
			if ( count( $out ) >= 10 ) {
				break;
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/**
	 * Clear caches: bump the cache version (nonce + capability protected POST).
	 */
	public function handle_clear_caches() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'demfilz-pwa' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Use the Clear caches button on the PWA settings screen.', 'demfilz-pwa' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'dpwa_clear_caches' );
		update_option( 'dpwa_cache_bump', (int) get_option( 'dpwa_cache_bump', 0 ) + 1 );
		set_transient( 'dpwa_cleared_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Whether another PWA plugin is active.
	 *
	 * @return bool
	 */
	private function conflicting_plugin() {
		return defined( 'PWA_VERSION' ) || defined( 'SUPERPWA_VERSION' ) || defined( 'PWAFORWP_PLUGIN_VERSION' );
	}

	/**
	 * Admin notices: activation pointer, caches cleared, conflicting plugin.
	 */
	public function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen  = get_current_screen();
		$id      = $screen ? $screen->id : '';
		$on_page = 'settings_page_' . self::PAGE === $id;
		$url     = admin_url( 'options-general.php?page=' . self::PAGE );

		// Shown on the Dashboard and Plugins screens until the settings screen is opened (which clears it), for at most a week.
		if ( in_array( $id, array( 'dashboard', 'dashboard-network', 'plugins', 'plugins-network' ), true ) && get_transient( 'dpwa_activation_notice' ) ) {
			echo '<div class="notice notice-info"><p>';
			printf(
				/* translators: %s: link to the settings screen */
				esc_html__( 'Demfilz PWA is active. Your site is already installable with the default settings; set your app name, icon and colours under %s.', 'demfilz-pwa' ),
				'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings > PWA', 'demfilz-pwa' ) . '</a>'
			);
			echo '</p></div>';
		}

		if ( $on_page && get_transient( 'dpwa_cleared_' . get_current_user_id() ) ) {
			delete_transient( 'dpwa_cleared_' . get_current_user_id() );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cache version bumped. Visitors will receive a fresh service worker and empty caches on their next visit.', 'demfilz-pwa' ) . '</p></div>';
		}

		if ( ( $on_page || 'plugins' === $id ) && $this->conflicting_plugin() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another PWA plugin is active. Two plugins registering service workers and manifests will conflict; keep only one of them.', 'demfilz-pwa' ) . '</p></div>';
		}
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function name( $key ) {
		return DPWA_OPTION_KEY . '[' . $key . ']';
	}

	/**
	 * A text / number input row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param mixed  $value       Current value.
	 * @param string $description Description under the field.
	 * @param string $type        Input type.
	 * @param array  $attrs       Extra attributes (min, max, maxlength, placeholder, class).
	 */
	private function input_row( $key, $label, $value, $description = '', $type = 'text', $attrs = array() ) {
		?>
		<tr>
			<th scope="row"><label for="dpwa-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="<?php echo esc_attr( $type ); ?>" id="dpwa-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $this->name( $key ) ); ?>" value="<?php echo esc_attr( $value ); ?>"
					<?php foreach ( $attrs as $attr => $attr_value ) : ?>
						<?php echo esc_attr( $attr ); ?>="<?php echo esc_attr( $attr_value ); ?>"
					<?php endforeach; ?>
				/>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * A checkbox row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param mixed  $checked     Current value.
	 * @param string $text        Checkbox text.
	 * @param string $description Description under the field.
	 */
	private function checkbox_row( $key, $label, $checked, $text, $description = '' ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label for="dpwa-<?php echo esc_attr( $key ); ?>">
					<input type="checkbox" id="dpwa-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $this->name( $key ) ); ?>" value="1" <?php checked( ! empty( $checked ) ); ?> />
					<?php echo esc_html( $text ); ?>
				</label>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * A select row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param string $value       Current value.
	 * @param array  $options     Value => label.
	 * @param string $description Description under the field.
	 */
	private function select_row( $key, $label, $value, $options, $description = '' ) {
		?>
		<tr>
			<th scope="row"><label for="dpwa-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="dpwa-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $this->name( $key ) ); ?>">
					<?php foreach ( $options as $option_value => $option_label ) : ?>
						<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>><?php echo esc_html( $option_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * A textarea row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param string $value       Current value.
	 * @param string $description Description under the field.
	 * @param int    $rows        Rows.
	 * @param string $placeholder Placeholder.
	 */
	private function textarea_row( $key, $label, $value, $description = '', $rows = 3, $placeholder = '' ) {
		?>
		<tr>
			<th scope="row"><label for="dpwa-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<textarea id="dpwa-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $this->name( $key ) ); ?>" rows="<?php echo (int) $rows; ?>" class="large-text code" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the settings screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( 'dpwa_activation_notice' );
		$s         = dpwa_get_option();
		$icons     = DPWA_Icons::resolve();
		$preview   = isset( $icons['icons'][192] ) ? $icons['icons'][192] : '';
		$sources   = array(
			'custom'    => __( 'your chosen icon', 'demfilz-pwa' ),
			'site_icon' => __( 'the Site Icon from Settings > General', 'demfilz-pwa' ),
			'bundled'   => __( 'the bundled placeholder icon', 'demfilz-pwa' ),
		);
		$shortcuts = isset( $s['shortcuts'] ) && is_array( $s['shortcuts'] ) ? $s['shortcuts'] : array();
		$shots     = isset( $s['screenshots'] ) && is_array( $s['screenshots'] ) ? array_values( $s['screenshots'] ) : array();
		?>
		<div class="wrap dpwa-wrap">
			<h1><?php esc_html_e( 'Progressive Web App', 'demfilz-pwa' ); ?></h1>
			<p class="dpwa-intro"><?php esc_html_e( 'Your site is served with a web app manifest, a service worker and an offline page. Use the checks below to confirm everything is in place, then brand the app.', 'demfilz-pwa' ); ?></p>

			<div class="dpwa-card" id="dpwa-diagnostics">
				<div class="dpwa-card__head">
					<h2><?php esc_html_e( 'Status', 'demfilz-pwa' ); ?></h2>
					<button type="button" class="button" id="dpwa-recheck"><?php esc_html_e( 'Re-run checks', 'demfilz-pwa' ); ?></button>
				</div>
				<ul class="dpwa-checks" id="dpwa-checks">
					<li class="dpwa-check dpwa-check--pending"><?php esc_html_e( 'Running checks...', 'demfilz-pwa' ); ?></li>
				</ul>
				<p class="description"><?php esc_html_e( 'The checks run in your browser. If they do not finish, reload the page or open the three links below: each should load without an error.', 'demfilz-pwa' ); ?></p>
				<p class="dpwa-endpoints">
					<a href="<?php echo esc_url( DPWA_Router::url( 'manifest' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manifest', 'demfilz-pwa' ); ?></a>
					<span aria-hidden="true">&middot;</span>
					<a href="<?php echo esc_url( DPWA_Router::url( 'sw' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Service worker', 'demfilz-pwa' ); ?></a>
					<span aria-hidden="true">&middot;</span>
					<a href="<?php echo esc_url( DPWA_Router::url( 'offline' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Offline page', 'demfilz-pwa' ); ?></a>
				</p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2 class="title"><?php esc_html_e( 'App', 'demfilz-pwa' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->input_row(
						'name',
						__( 'App name', 'demfilz-pwa' ),
						$s['name'],
						__( 'Shown on the install prompt and the splash screen.', 'demfilz-pwa' ),
						'text',
						array(
							'class'     => 'regular-text',
							'maxlength' => 60,
						)
					);
					?>
					<?php
					$this->input_row(
						'short_name',
						__( 'Short name', 'demfilz-pwa' ),
						$s['short_name'],
						__( 'Shown under the home screen icon. Keep it to 12 characters or fewer so it is not truncated.', 'demfilz-pwa' ),
						'text',
						array(
							'class'     => 'regular-text',
							'maxlength' => 30,
						)
					);
					?>
					<?php $this->textarea_row( 'description', __( 'Description', 'demfilz-pwa' ), $s['description'], __( 'A sentence about the app, shown in richer install dialogs.', 'demfilz-pwa' ), 2 ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'App icon', 'demfilz-pwa' ); ?></th>
						<td>
							<div class="dpwa-media-slot dpwa-media-slot--icon" data-dpwa-min="512" data-dpwa-title="<?php esc_attr_e( 'Choose an app icon', 'demfilz-pwa' ); ?>" data-dpwa-fallback="<?php echo esc_url( DPWA_URL . 'assets/icons/icon-192.png' ); ?>">
								<img src="<?php echo esc_url( $preview ); ?>" alt="" width="96" height="96" id="dpwa-icon-preview" class="dpwa-media-preview" />
								<div>
									<input type="hidden" name="<?php echo esc_attr( $this->name( 'icon_id' ) ); ?>" id="dpwa-icon-id" class="dpwa-media-id" value="<?php echo esc_attr( (int) $s['icon_id'] ); ?>" />
									<button type="button" class="button dpwa-media-choose" id="dpwa-icon-choose"><?php esc_html_e( 'Choose icon', 'demfilz-pwa' ); ?></button>
									<button type="button" class="button-link button-link-delete dpwa-media-remove" id="dpwa-icon-remove" <?php echo (int) $s['icon_id'] > 0 ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'demfilz-pwa' ); ?></button>
									<p class="description">
										<?php esc_html_e( 'A square PNG or JPEG of at least 512 x 512 pixels. The 512, 192 and 180 pixel sizes and the maskable variants are generated for you, padded on the background colour when the image is not square.', 'demfilz-pwa' ); ?>
										<br />
										<?php
										printf(
											/* translators: %s: which icon source is in use */
											esc_html__( 'Currently using %s.', 'demfilz-pwa' ),
											esc_html( $sources[ $icons['source'] ] )
										);
										?>
									</p>
									<p class="description dpwa-media-warning" id="dpwa-icon-warning" hidden></p>
								</div>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Screenshots', 'demfilz-pwa' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Up to three screenshots for the richer install dialog and app-store packaging. Use at least one wide (desktop) and one tall (phone) image between 320 and 3840 pixels on each side.', 'demfilz-pwa' ); ?></p>
							<div class="dpwa-media-slots">
								<?php for ( $i = 0; $i < 3; $i++ ) : ?>
									<?php
									$shot_id  = isset( $shots[ $i ] ) ? (int) $shots[ $i ] : 0;
									$shot_url = $shot_id > 0 ? wp_get_attachment_image_url( $shot_id, 'medium' ) : '';
									$shot_url = $shot_url ? $shot_url : '';
									?>
									<div class="dpwa-media-slot dpwa-media-slot--shot" data-dpwa-title="<?php esc_attr_e( 'Choose a screenshot', 'demfilz-pwa' ); ?>" data-dpwa-fallback="">
										<img src="<?php echo esc_url( $shot_url ); ?>" alt="" class="dpwa-media-preview" <?php echo '' === $shot_url ? 'hidden' : ''; ?> />
										<input type="hidden" name="<?php echo esc_attr( DPWA_OPTION_KEY . '[screenshots][' . $i . ']' ); ?>" class="dpwa-media-id" value="<?php echo esc_attr( $shot_id ); ?>" />
										<button type="button" class="button dpwa-media-choose"><?php esc_html_e( 'Choose', 'demfilz-pwa' ); ?></button>
										<button type="button" class="button-link button-link-delete dpwa-media-remove" <?php echo $shot_id > 0 ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'demfilz-pwa' ); ?></button>
									</div>
								<?php endfor; ?>
							</div>
						</td>
					</tr>
					<?php
					$this->input_row(
						'categories',
						__( 'Categories', 'demfilz-pwa' ),
						$s['categories'],
						__( 'Comma separated, used by app stores and the install dialog: for example "shopping, business" or "news, education".', 'demfilz-pwa' ),
						'text',
						array(
							'class'     => 'regular-text',
							'maxlength' => 200,
						)
					);
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Appearance', 'demfilz-pwa' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php $this->input_row( 'theme_color', __( 'Theme colour', 'demfilz-pwa' ), $s['theme_color'], __( 'Colours the browser toolbar and the status bar of the installed app.', 'demfilz-pwa' ), 'color' ); ?>
					<?php $this->input_row( 'background_color', __( 'Background colour', 'demfilz-pwa' ), $s['background_color'], __( 'Splash screen background while the app loads, and behind the maskable icon.', 'demfilz-pwa' ), 'color' ); ?>
					<?php $this->checkbox_row( 'theme_color_meta', __( 'Theme colour meta tag', 'demfilz-pwa' ), $s['theme_color_meta'], __( 'Output the theme-color meta tag on every page', 'demfilz-pwa' ), __( 'Switch off only if your theme already prints its own theme-color tag.', 'demfilz-pwa' ) ); ?>
					<?php
					$this->select_row(
						'display',
						__( 'Display mode', 'demfilz-pwa' ),
						$s['display'],
						array(
							'standalone' => __( 'Standalone (looks like a native app)', 'demfilz-pwa' ),
							'minimal-ui' => __( 'Minimal UI (small navigation controls)', 'demfilz-pwa' ),
							'fullscreen' => __( 'Fullscreen', 'demfilz-pwa' ),
							'browser'    => __( 'Browser (a normal tab, not installable in most browsers)', 'demfilz-pwa' ),
						)
					);
					$this->select_row(
						'orientation',
						__( 'Orientation', 'demfilz-pwa' ),
						$s['orientation'],
						array(
							'any'       => __( 'Any', 'demfilz-pwa' ),
							'natural'   => __( 'Natural', 'demfilz-pwa' ),
							'portrait'  => __( 'Portrait', 'demfilz-pwa' ),
							'landscape' => __( 'Landscape', 'demfilz-pwa' ),
						)
					);
					$this->select_row(
						'status_bar',
						__( 'iOS status bar', 'demfilz-pwa' ),
						$s['status_bar'],
						array(
							'default'           => __( 'Default (white)', 'demfilz-pwa' ),
							'black'             => __( 'Black', 'demfilz-pwa' ),
							'black-translucent' => __( 'Black translucent (content runs under the status bar)', 'demfilz-pwa' ),
						)
					);
					?>
					<?php $this->input_row( 'start_path', __( 'Start path', 'demfilz-pwa' ), $s['start_path'], __( 'The page the installed app opens, relative to the home URL. Usually "/".', 'demfilz-pwa' ), 'text', array( 'class' => 'regular-text code' ) ); ?>
					<?php $this->checkbox_row( 'utm_tracking', __( 'Install tracking', 'demfilz-pwa' ), $s['utm_tracking'], __( 'Append ?utm_source=pwa to the start URL', 'demfilz-pwa' ), __( 'Lets your analytics tell app launches apart from browser visits. Some page caches bypass the cache for URLs with query strings.', 'demfilz-pwa' ) ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'App shortcuts', 'demfilz-pwa' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Up to three shortcuts shown when the app icon is long-pressed or right-clicked. Leave rows empty to skip them.', 'demfilz-pwa' ); ?></p>
							<table class="dpwa-shortcuts">
								<thead>
									<tr>
										<th scope="col"><?php esc_html_e( 'Label', 'demfilz-pwa' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Path', 'demfilz-pwa' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php for ( $i = 0; $i < 3; $i++ ) : ?>
										<?php
										$row_name = isset( $shortcuts[ $i ]['name'] ) ? $shortcuts[ $i ]['name'] : '';
										$row_path = isset( $shortcuts[ $i ]['path'] ) ? $shortcuts[ $i ]['path'] : '';
										?>
										<tr>
											<td><input type="text" name="<?php echo esc_attr( DPWA_OPTION_KEY . '[shortcuts][' . $i . '][name]' ); ?>" value="<?php echo esc_attr( $row_name ); ?>" maxlength="40" placeholder="<?php esc_attr_e( 'Shop', 'demfilz-pwa' ); ?>" /></td>
											<td><input type="text" name="<?php echo esc_attr( DPWA_OPTION_KEY . '[shortcuts][' . $i . '][path]' ); ?>" value="<?php echo esc_attr( $row_path ); ?>" class="code" placeholder="/shop/" /></td>
										</tr>
									<?php endfor; ?>
								</tbody>
							</table>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Install prompt', 'demfilz-pwa' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php $this->checkbox_row( 'banner_enabled', __( 'Install banner', 'demfilz-pwa' ), $s['banner_enabled'], __( 'Show an "Install" banner when the browser reports the site is installable', 'demfilz-pwa' ), __( 'Shown at the bottom of the page. Visitors who choose "Not now" are not asked again for the number of days below.', 'demfilz-pwa' ) ); ?>
					<?php
					$this->input_row(
						'banner_min_visits',
						__( 'Show after page views', 'demfilz-pwa' ),
						$s['banner_min_visits'],
						__( 'Number of page views before the banner is offered (1 = the first page view).', 'demfilz-pwa' ),
						'number',
						array(
							'min'   => 1,
							'max'   => 20,
							'class' => 'small-text',
						)
					);
					?>
					<?php
					$this->input_row(
						'banner_delay',
						__( 'Delay (seconds)', 'demfilz-pwa' ),
						$s['banner_delay'],
						__( 'Seconds after the page loads before the banner slides in.', 'demfilz-pwa' ),
						'number',
						array(
							'min'   => 0,
							'max'   => 120,
							'class' => 'small-text',
						)
					);
					?>
					<?php
					$this->input_row(
						'banner_dismiss_days',
						__( 'Snooze (days)', 'demfilz-pwa' ),
						$s['banner_dismiss_days'],
						__( 'How long the banner stays hidden after a visitor dismisses it.', 'demfilz-pwa' ),
						'number',
						array(
							'min'   => 1,
							'max'   => 365,
							'class' => 'small-text',
						)
					);
					?>
					<?php
					$this->input_row(
						'banner_title',
						__( 'Banner title', 'demfilz-pwa' ),
						$s['banner_title'],
						__( 'Leave empty for "Install {short name}".', 'demfilz-pwa' ),
						'text',
						array(
							'class'     => 'regular-text',
							'maxlength' => 80,
						)
					);
					?>
					<?php
					$this->input_row(
						'banner_text',
						__( 'Banner text', 'demfilz-pwa' ),
						$s['banner_text'],
						'',
						'text',
						array(
							'class'     => 'large-text',
							'maxlength' => 200,
						)
					);
					?>
					<?php $this->checkbox_row( 'ios_enabled', __( 'iPhone and iPad', 'demfilz-pwa' ), $s['ios_enabled'], __( 'Show "Add to Home Screen" instructions on iOS, which has no install prompt', 'demfilz-pwa' ) ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Install button', 'demfilz-pwa' ); ?></th>
						<td>
							<p class="description">
								<?php esc_html_e( 'Place an install button anywhere with the shortcode below, add data-dpwa-install to any element, or give a menu item the CSS class dpwa-install. It stays hidden until the browser can install the site.', 'demfilz-pwa' ); ?>
								<br /><code>[dpwa_install_button text="Install app"]</code>
							</p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Offline and caching', 'demfilz-pwa' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->input_row(
						'offline_heading',
						__( 'Offline page heading', 'demfilz-pwa' ),
						$s['offline_heading'],
						'',
						'text',
						array(
							'class'     => 'regular-text',
							'maxlength' => 80,
						)
					);
					?>
					<?php $this->textarea_row( 'offline_message', __( 'Offline page message', 'demfilz-pwa' ), $s['offline_message'], __( 'Shown when a visitor opens a page that is not cached while offline. The page uses your theme and background colours.', 'demfilz-pwa' ), 2 ); ?>
					<?php $this->checkbox_row( 'offline_indicator', __( 'Offline indicator', 'demfilz-pwa' ), $s['offline_indicator'], __( 'Show a small "You are offline" notice while the connection is down', 'demfilz-pwa' ) ); ?>
					<?php $this->checkbox_row( 'cache_pages', __( 'Cache pages', 'demfilz-pwa' ), $s['cache_pages'], __( 'Keep copies of visited pages so they open offline', 'demfilz-pwa' ), __( 'Pages are always fetched from the network first; the copy is only used when the network fails. Pages served to logged-in users, the cart, checkout, account pages and search results are never stored, so test offline mode logged out or in a private window.', 'demfilz-pwa' ) ); ?>
					<?php
					$this->input_row(
						'page_timeout',
						__( 'Network timeout (seconds)', 'demfilz-pwa' ),
						$s['page_timeout'],
						__( 'On a slow connection, fall back to the cached copy of a page after this many seconds.', 'demfilz-pwa' ),
						'number',
						array(
							'min'   => 2,
							'max'   => 30,
							'class' => 'small-text',
						)
					);
					?>
					<?php $this->textarea_row( 'precache_paths', __( 'Store in advance', 'demfilz-pwa' ), $s['precache_paths'], __( 'One path per line, relative to the home URL. These pages are stored when the service worker installs, so they open offline even if the visitor never opened them. The home page and the shortcut targets are always included.', 'demfilz-pwa' ), 3, "/about/\n/contact/" ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cache limits', 'demfilz-pwa' ); ?></th>
						<td>
							<fieldset class="dpwa-limits">
								<label><?php esc_html_e( 'Pages', 'demfilz-pwa' ); ?> <input type="number" class="small-text" min="5" max="500" name="<?php echo esc_attr( $this->name( 'max_pages' ) ); ?>" value="<?php echo esc_attr( $s['max_pages'] ); ?>" /></label>
								<label><?php esc_html_e( 'Scripts and styles', 'demfilz-pwa' ); ?> <input type="number" class="small-text" min="5" max="500" name="<?php echo esc_attr( $this->name( 'max_assets' ) ); ?>" value="<?php echo esc_attr( $s['max_assets'] ); ?>" /></label>
								<label><?php esc_html_e( 'Images', 'demfilz-pwa' ); ?> <input type="number" class="small-text" min="5" max="500" name="<?php echo esc_attr( $this->name( 'max_images' ) ); ?>" value="<?php echo esc_attr( $s['max_images'] ); ?>" /></label>
								<label><?php esc_html_e( 'Fonts', 'demfilz-pwa' ); ?> <input type="number" class="small-text" min="5" max="200" name="<?php echo esc_attr( $this->name( 'max_fonts' ) ); ?>" value="<?php echo esc_attr( $s['max_fonts'] ); ?>" /></label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Maximum entries kept per cache; the oldest are dropped first.', 'demfilz-pwa' ); ?></p>
						</td>
					</tr>
					<?php $this->textarea_row( 'never_cache', __( 'Never cache', 'demfilz-pwa' ), $s['never_cache'], __( 'One entry per line (at least three characters). An entry that starts with a slash matches that path and everything under it (/members/ covers /members/gold/ but not /premium-members/); any other entry matches anywhere in the path or query. Matching requests are left entirely to the browser. Admin, login, REST, AJAX, previews and cart actions are always excluded. The list is published inside the public service worker script, so never put anything secret here.', 'demfilz-pwa' ), 3, "/members/\nsession=" ); ?>
					<?php $this->textarea_row( 'extra_origins', __( 'Extra origins', 'demfilz-pwa' ), $s['extra_origins'], __( 'One per line. Images, fonts, scripts and styles from these origins (a CDN, for example) may be cached for offline use. Google Fonts is always included.', 'demfilz-pwa' ), 2, 'https://cdn.example.com' ); ?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Advanced', 'demfilz-pwa' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php $this->checkbox_row( 'sw_enabled', __( 'Service worker', 'demfilz-pwa' ), $s['sw_enabled'], __( 'Register the service worker (offline page, caching, installability)', 'demfilz-pwa' ), __( 'Switching it off keeps the manifest and meta tags, unregisters the worker in visitors\' browsers and clears its caches.', 'demfilz-pwa' ) ); ?>
					<?php $this->checkbox_row( 'update_toast', __( 'Update notice', 'demfilz-pwa' ), $s['update_toast'], __( 'Show a "This site has been updated" notice with a Reload button when a new service worker takes over', 'demfilz-pwa' ) ); ?>
				</table>

				<?php submit_button(); ?>
			</form>

			<div class="dpwa-card dpwa-card--muted">
				<h2><?php esc_html_e( 'Clear caches', 'demfilz-pwa' ); ?></h2>
				<p><?php esc_html_e( 'Publishes a new service worker version. Every visitor\'s browser drops the old caches on its next visit. Saving the settings does this automatically; use this after changing your theme or content that visitors may have cached.', 'demfilz-pwa' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'dpwa_clear_caches' ); ?>
					<input type="hidden" name="action" value="dpwa_clear_caches" />
					<?php submit_button( __( 'Clear caches', 'demfilz-pwa' ), 'secondary', 'dpwa-clear-caches', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}
}
