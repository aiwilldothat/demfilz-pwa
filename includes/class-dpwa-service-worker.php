<?php
/**
 * Service worker endpoint: builds the runtime configuration and serves the worker script.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Service worker configuration and serving.
 */
class DPWA_Service_Worker {

	/**
	 * URL fragments the worker never touches (the browser handles them directly).
	 * Matched case-insensitively against path + query.
	 *
	 * @return string[]
	 */
	public static function bypass_patterns() {
		$patterns = array(
			'/wp-admin',
			'/wp-login.php',
			'/wp-json',
			'rest_route=',
			'/xmlrpc.php',
			'/wp-cron.php',
			'/wp-comments-post.php',
			'admin-ajax.php',
			'unapproved=',
			'moderation-hash=',
			'wc-ajax=',
			'wc-api=',
			'add-to-cart=',
			'download_file=',
			'preview=',
			'preview_id=',
			'customize_changeset_uuid=',
			'customize_theme=',
			'customize_messenger_channel=',
			'_wpnonce=',
			'elementor-preview=',
			'et_fb=',
			'fl_builder',
			'vc_editable=',
			'brizy-edit',
			'ct_builder=',
			'bricks=run',
			'tve=true',
			'siteorigin_panels_live_editor',
		);

		$patterns = self::prefix_paths( $patterns );

		$settings = dpwa_get_option();
		foreach ( preg_split( '/[\r\n]+/', (string) $settings['never_cache'] ) as $line ) {
			$line = trim( $line );
			// Same rules as the settings screen, applied again here in case the option was written directly.
			if ( mb_strlen( $line ) < 3 || preg_match( '#^[\s/._\-]+$#', $line ) ) {
				continue;
			}
			$patterns[] = '/' === $line[0] ? self::prefix_path( $line ) : $line;
		}

		/**
		 * Filter the URL fragments the service worker leaves entirely to the browser.
		 *
		 * @param string[] $patterns Fragments matched against path + query.
		 */
		$patterns = apply_filters( 'dpwa_bypass_patterns', $patterns );

		return array_values( array_unique( array_map( 'strval', (array) $patterns ) ) );
	}

	/**
	 * Prefix a site-relative path pattern with the home path on subdirectory installs
	 * ("/wp-admin" becomes "/blog/wp-admin" when the site lives at /blog/).
	 *
	 * @param string $pattern Pattern starting with "/".
	 * @return string
	 */
	private static function prefix_path( $pattern ) {
		$home = untrailingslashit( dpwa_home_path() );
		if ( '' === $home || 0 === strpos( $pattern, $home . '/' ) ) {
			return $pattern;
		}
		return $home . $pattern;
	}

	/**
	 * Apply prefix_path() to every path-like pattern in a list.
	 *
	 * @param string[] $patterns Patterns.
	 * @return string[]
	 */
	private static function prefix_paths( $patterns ) {
		foreach ( $patterns as $i => $pattern ) {
			if ( '' !== $pattern && '/' === $pattern[0] ) {
				$patterns[ $i ] = self::prefix_path( $pattern );
			}
		}
		return $patterns;
	}

	/**
	 * URL fragments that are handled (offline fallback works) but never stored.
	 *
	 * @return string[]
	 */
	public static function no_store_patterns() {
		$patterns = self::prefix_paths(
			array(
				'?s=',
				'&s=',
				'/feed',
				'feed=',
				'.xml',
				'/' . DPWA_Router::PATH_OFFLINE,
				'dpwa_offline=',
				'/' . DPWA_Router::PATH_MANIFEST,
				'dpwa_manifest=',
			)
		);

		// WooCommerce cart, checkout and account pages are personal: never store them.
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$page_id = (int) wc_get_page_id( $page );
				if ( $page_id > 0 ) {
					$path = (string) wp_parse_url( get_permalink( $page_id ), PHP_URL_PATH );
					$path = untrailingslashit( $path );
					if ( '' !== $path && dpwa_home_path() !== $path . '/' ) {
						$patterns[] = $path;
					}
				}
			}
		}

		/**
		 * Filter the URL fragments the service worker serves but never stores.
		 *
		 * @param string[] $patterns Fragments matched against path + query.
		 */
		$patterns = apply_filters( 'dpwa_no_store_patterns', $patterns );

		return array_values( array_unique( array_map( 'strval', (array) $patterns ) ) );
	}

	/**
	 * Additional origins whose assets may be cached (a CDN host, for example).
	 *
	 * @return string[]
	 */
	public static function extra_origins() {
		$settings = dpwa_get_option();
		$origins  = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $settings['extra_origins'] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = wp_parse_url( $line );
			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				continue;
			}
			$origin  = strtolower( $parts['scheme'] . '://' . $parts['host'] );
			$default = 'https' === strtolower( $parts['scheme'] ) ? 443 : 80;
			if ( ! empty( $parts['port'] ) && (int) $parts['port'] !== $default ) {
				$origin .= ':' . (int) $parts['port'];
			}
			$origins[] = $origin;
		}
		return array_values( array_unique( $origins ) );
	}

	/**
	 * Runtime configuration embedded in the worker script.
	 *
	 * @return array
	 */
	public static function config() {
		$settings = dpwa_get_option();
		$icons    = DPWA_Icons::resolve();

		$precache = array( DPWA_Router::url( 'offline' ) );
		foreach ( array( 192, 512, 180 ) as $size ) {
			if ( isset( $icons['icons'][ $size ] ) ) {
				$precache[] = $icons['icons'][ $size ];
			}
		}

		$config = array(
			'version'        => dpwa_cache_version(),
			'cachePrefix'    => 'dpwa',
			'scope'          => dpwa_home_path(),
			'offlineUrl'     => DPWA_Router::url( 'offline' ),
			'startUrl'       => DPWA_Manifest::start_url(),
			'warmPages'      => DPWA_Manifest::warm_urls(),
			'precache'       => array_values( array_unique( $precache ) ),
			'cachePages'     => ! empty( $settings['cache_pages'] ),
			'pageTimeout'    => max( 2, (int) $settings['page_timeout'] ) * 1000,
			'maxPages'       => max( 5, (int) $settings['max_pages'] ),
			'maxAssets'      => max( 5, (int) $settings['max_assets'] ),
			'maxImages'      => max( 5, (int) $settings['max_images'] ),
			'maxFonts'       => max( 5, (int) $settings['max_fonts'] ),
			'bypass'         => self::bypass_patterns(),
			'noStore'        => self::no_store_patterns(),
			'extraOrigins'   => self::extra_origins(),
			'offlineHeading' => (string) $settings['offline_heading'],
			'offlineMessage' => (string) $settings['offline_message'],
			'retryLabel'     => __( 'Retry', 'demfilz-pwa' ),
			'lang'           => str_replace( '_', '-', get_locale() ),
			'dir'            => is_rtl() ? 'rtl' : 'ltr',
		);

		/**
		 * Filter the service worker runtime configuration.
		 *
		 * @param array $config Configuration embedded in the worker.
		 */
		$filtered = apply_filters( 'dpwa_service_worker_config', $config );

		return is_array( $filtered ) ? $filtered : $config;
	}

	/**
	 * Serve the worker script.
	 */
	public static function serve() {
		// A short max-age (with updateViaCache "all" on the page) lets the browser satisfy its
		// per-navigation update check from its HTTP cache instead of booting WordPress every time.
		DPWA_Router::send_headers( 'text/javascript; charset=utf-8', MINUTE_IN_SECONDS );
		// Lets the page register the whole home path as scope even when the script URL sits deeper
		// (index.php permalinks serve it from /index.php/dpwa-sw).
		header( 'Service-Worker-Allowed: ' . dpwa_home_path() );
		$config = self::config();
		include DPWA_PATH . 'templates/service-worker.php';
	}
}
