<?php
/**
 * Virtual endpoints: the manifest, the service worker and the offline page are served
 * through WordPress at root-level URLs, so no physical files are written to the docroot
 * and the service worker gets the whole site as its scope.
 *
 * The service worker URL deliberately has no ".js" extension: many nginx configurations
 * serve "*.js" from a static-files location block that returns 404 for files that do not
 * exist on disk instead of falling through to index.php.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the query vars and rewrite rules and dispatches the virtual endpoints.
 */
class DPWA_Router {

	const PATH_SW       = 'dpwa-sw';
	const PATH_MANIFEST = 'dpwa-manifest.webmanifest';
	const PATH_OFFLINE  = 'dpwa-offline';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_action( 'init', array( $this, 'maybe_flush' ), 20 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'parse_request', array( $this, 'dispatch' ) );
	}

	/**
	 * Rewrite rule regexes for the three endpoints, keyed by the query var they map to.
	 *
	 * @return string[] Regex => query var.
	 */
	public static function rules() {
		$rules = array();

		$rules[ '^' . self::PATH_SW . '/?$' ]                                 = 'dpwa_sw';
		$rules[ '^' . str_replace( '.', '\.', self::PATH_MANIFEST ) . '/?$' ] = 'dpwa_manifest';
		$rules[ '^' . self::PATH_OFFLINE . '/?$' ]                            = 'dpwa_offline';

		return $rules;
	}

	/**
	 * The rewrite rule regexes (the keys stored in the rewrite_rules option).
	 *
	 * @return string[]
	 */
	public static function rule_keys() {
		return array_keys( self::rules() );
	}

	/**
	 * Rewrite rules for the three endpoints (pretty permalinks).
	 */
	public static function add_rewrite_rules() {
		foreach ( self::rules() as $regex => $query_var ) {
			add_rewrite_rule( $regex, 'index.php?' . $query_var . '=1', 'top' );
		}
	}

	/**
	 * "index.php/" when the site uses index permalinks (no rewrite support on the server), else "".
	 *
	 * @return string
	 */
	public static function index_prefix() {
		global $wp_rewrite;
		if ( is_object( $wp_rewrite ) && method_exists( $wp_rewrite, 'using_index_permalinks' ) && $wp_rewrite->using_index_permalinks() ) {
			return trailingslashit( $wp_rewrite->index );
		}
		return '';
	}

	/**
	 * Self-heal the rewrite rules after an update that changed them.
	 */
	public function maybe_flush() {
		if ( DPWA_REWRITE_VERSION !== (string) get_option( 'dpwa_rewrite_version', '' ) ) {
			flush_rewrite_rules( false );
			update_option( 'dpwa_rewrite_version', DPWA_REWRITE_VERSION );
		}
	}

	/**
	 * Register the public query vars (also the fallback URLs for plain permalinks).
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function query_vars( $vars ) {
		$vars[] = 'dpwa_sw';
		$vars[] = 'dpwa_manifest';
		$vars[] = 'dpwa_offline';
		return $vars;
	}

	/**
	 * Public URL of an endpoint.
	 *
	 * @param string $which One of 'sw', 'manifest', 'offline'.
	 * @return string
	 */
	public static function url( $which ) {
		$map = array(
			'sw'       => array( self::PATH_SW, 'dpwa_sw' ),
			'manifest' => array( self::PATH_MANIFEST, 'dpwa_manifest' ),
			'offline'  => array( self::PATH_OFFLINE, 'dpwa_offline' ),
		);
		if ( ! isset( $map[ $which ] ) ) {
			return home_url( '/' );
		}
		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			return home_url( '/' . self::index_prefix() . $map[ $which ][0] );
		}
		return add_query_arg( $map[ $which ][1], '1', home_url( '/' ) );
	}

	/**
	 * Serve an endpoint when the request matches, then stop WordPress.
	 *
	 * @param WP $wp The WordPress request object.
	 */
	public function dispatch( $wp ) {
		$request = isset( $wp->request ) ? trim( (string) $wp->request, '/' ) : '';
		$vars    = isset( $wp->query_vars ) && is_array( $wp->query_vars ) ? $wp->query_vars : array();

		// The query-var form (plain permalinks) is only honoured on the home path, so a shared
		// cache that ignores query strings can never store an endpoint under another page's URL.
		$home_only = '' === $request;

		$which = '';
		if ( self::PATH_SW === $request || ( $home_only && ! empty( $vars['dpwa_sw'] ) ) ) {
			$which = 'sw';
		} elseif ( self::PATH_MANIFEST === $request || ( $home_only && ! empty( $vars['dpwa_manifest'] ) ) ) {
			$which = 'manifest';
		} elseif ( self::PATH_OFFLINE === $request || ( $home_only && ! empty( $vars['dpwa_offline'] ) ) ) {
			$which = 'offline';
		}

		if ( '' === $which ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			status_header( 405 );
			header( 'Allow: GET, HEAD' );
			exit;
		}

		if ( 'sw' === $which ) {
			DPWA_Service_Worker::serve();
		} elseif ( 'manifest' === $which ) {
			DPWA_Manifest::serve();
		} else {
			$this->serve_offline();
		}
		exit;
	}

	/**
	 * Common headers for the virtual endpoints. Never page-cached, never indexed.
	 *
	 * @param string $content_type Content-Type header value.
	 * @param int    $max_age      Seconds the response may be cached; 0 = no-cache.
	 */
	public static function send_headers( $content_type, $max_age = 0 ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// This is the constant page-cache plugins (W3TC, WP Super Cache, LiteSpeed, WP Rocket) read; it cannot carry our prefix.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
		status_header( 200 );
		if ( $max_age > 0 ) {
			header( 'Cache-Control: public, max-age=' . (int) $max_age );
		} else {
			nocache_headers();
		}
		header( 'Content-Type: ' . $content_type );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	/**
	 * Render the self-contained offline page.
	 *
	 * The page must render with no network at all, so its stylesheet and script are inline. They are
	 * registered and printed through the WP_Styles / WP_Scripts API as src-less handles carrying
	 * inline data. The object methods are used rather than the wp_register_* wrappers because this
	 * virtual endpoint is served at parse_request, before the enqueue hooks exist on the request.
	 */
	private function serve_offline() {
		self::send_headers( 'text/html; charset=' . get_option( 'blog_charset', 'UTF-8' ) );
		$settings = dpwa_get_option();
		$icons    = DPWA_Icons::resolve();
		$icon_url = isset( $icons['icons'][192] ) ? $icons['icons'][192] : '';
		$home_url = home_url( '/' );
		$palette  = self::offline_palette( $settings );

		$styles = wp_styles();
		$styles->add( 'dpwa-offline', false, array(), DPWA_VERSION );
		$styles->add_inline_style( 'dpwa-offline', self::offline_css( $palette ) );

		$scripts = wp_scripts();
		$scripts->add( 'dpwa-offline', false, array(), DPWA_VERSION );
		$scripts->add_inline_script( 'dpwa-offline', self::offline_js() );

		include DPWA_PATH . 'templates/offline.php';
	}

	/**
	 * Colours for the offline page, derived from the theme and background colours with enough contrast.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function offline_palette( $settings ) {
		$bg    = dpwa_sanitize_hex_color( $settings['background_color'] );
		$theme = dpwa_sanitize_hex_color( $settings['theme_color'] );
		$bg    = '' !== $bg ? $bg : '#ffffff';
		$theme = '' !== $theme ? $theme : '#ffffff';

		$bg_dark    = dpwa_color_is_dark( $bg );
		$theme_dark = dpwa_color_is_dark( $theme );
		$accent     = ( $bg_dark === $theme_dark ) ? ( $bg_dark ? '#f8fafc' : '#0f172a' ) : $theme;

		return array(
			'bg'          => $bg,
			'theme'       => $theme,
			'scheme'      => $bg_dark ? 'dark' : 'light',
			'text'        => $bg_dark ? '#f1f5f9' : '#0f172a',
			'muted'       => $bg_dark ? '#cbd5e1' : '#475569',
			'accent'      => $accent,
			'accent_text' => dpwa_color_is_dark( $accent ) ? '#ffffff' : '#0f172a',
			'align'       => is_rtl() ? 'right' : 'left',
		);
	}

	/**
	 * The offline page stylesheet (every value is a validated hex colour or a keyword).
	 *
	 * @param array $palette Palette from offline_palette().
	 * @return string
	 */
	public static function offline_css( $palette ) {
		$css = ':root { color-scheme: %1$s; }
* { box-sizing: border-box; }
html, body { margin: 0; min-height: 100%%; }
body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background: %2$s; color: %3$s; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; text-align: center; -webkit-font-smoothing: antialiased; }
main { max-width: 440px; width: 100%%; }
.dpwa-offline-icon { width: 96px; height: 96px; border-radius: 22px; margin: 0 auto 20px; display: block; }
.dpwa-offline-glyph { width: 56px; height: 56px; margin: 0 auto 16px; display: block; color: %4$s; }
h1 { font-size: 1.6rem; line-height: 1.2; margin: 0 0 10px; font-weight: 700; }
p { margin: 0 0 24px; font-size: 1.05rem; line-height: 1.5; color: %4$s; }
.dpwa-offline-actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
.dpwa-offline-actions form { margin: 0; }
.dpwa-offline-btn { font: inherit; font-weight: 600; font-size: 1rem; padding: 12px 22px; border-radius: 999px; border: 2px solid %5$s; background: %5$s; color: %6$s; cursor: pointer; text-decoration: none; display: inline-block; min-width: 140px; }
.dpwa-offline-btn--ghost { background: transparent; color: %5$s; }
.dpwa-offline-btn:focus-visible { outline: 3px solid %5$s; outline-offset: 3px; }
.dpwa-offline-status { margin-top: 28px; font-size: 0.9rem; color: %4$s; }
.dpwa-offline-saved { margin-top: 36px; text-align: %7$s; }
.dpwa-offline-saved h2 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; margin: 0 0 6px; color: %4$s; }
.dpwa-offline-saved ul { list-style: none; margin: 0; padding: 0; }
.dpwa-offline-saved a { display: block; padding: 10px 0; border-top: 1px solid rgba(128, 128, 128, 0.25); color: %3$s; text-decoration: none; font-weight: 600; }
.dpwa-offline-saved a:hover, .dpwa-offline-saved a:focus-visible { text-decoration: underline; }
[hidden] { display: none !important; }
@media (max-width: 480px) { .dpwa-offline-btn, .dpwa-offline-actions form { width: 100%%; } }';

		return sprintf(
			$css,
			$palette['scheme'],
			$palette['bg'],
			$palette['text'],
			$palette['muted'],
			$palette['accent'],
			$palette['accent_text'],
			$palette['align']
		);
	}

	/**
	 * The offline page script: reveals the "back online" line and lists the pages the worker has stored.
	 *
	 * @return string
	 */
	public static function offline_js() {
		return <<<'JS'
( function () {
	window.addEventListener( 'online', function () {
		var status = document.getElementById( 'dpwa-offline-status' );
		if ( status ) {
			status.hidden = false;
		}
	} );
	if ( ! window.caches ) {
		return;
	}
	var list = document.getElementById( 'dpwa-offline-list' );
	var section = document.getElementById( 'dpwa-offline-saved' );
	if ( ! list || ! section ) {
		return;
	}
	var current = window.location.href.split( '#' )[ 0 ];
	var decoder = document.createElement( 'textarea' );
	function titleOf( html, fallback ) {
		var match = html.match( /<title[^>]*>([^<]*)<\/title>/i );
		if ( ! match ) {
			return fallback;
		}
		decoder.innerHTML = match[ 1 ];
		return decoder.value.replace( /\s+/g, ' ' ).trim() || fallback;
	}
	window.caches.keys().then( function ( keys ) {
		var pageCaches = keys.filter( function ( key ) {
			return key.indexOf( 'dpwa-pages-' ) === 0;
		} );
		return Promise.all( pageCaches.map( function ( key ) {
			return window.caches.open( key ).then( function ( cache ) {
				return cache.keys().then( function ( requests ) {
					return Promise.all( requests.slice( 0, 12 ).map( function ( request ) {
						return cache.match( request ).then( function ( response ) {
							return response ? response.text() : '';
						} ).then( function ( html ) {
							return { url: request.url, title: titleOf( html, request.url ) };
						} ).catch( function () {
							return null;
						} );
					} ) );
				} );
			} );
		} ) );
	} ).then( function ( groups ) {
		var seen = {};
		groups.forEach( function ( items ) {
			items.forEach( function ( item ) {
				if ( ! item || seen[ item.url ] || item.url === current ) {
					return;
				}
				seen[ item.url ] = true;
				var li = document.createElement( 'li' );
				var a = document.createElement( 'a' );
				a.href = item.url;
				a.textContent = item.title;
				li.appendChild( a );
				list.appendChild( li );
			} );
		} );
		if ( list.children.length ) {
			section.hidden = false;
		}
	} ).catch( function () {} );
} )();
JS;
	}
}
