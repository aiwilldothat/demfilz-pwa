<?php
/**
 * Plugin Name:       Demfilz PWA
 * Plugin URI:        https://demfilz.com/pwa
 * Description:       Makes your site an installable Progressive Web App: web app manifest, service worker with an offline fallback page, app icons, install banner and caching that never stores logged-in, cart or checkout pages.
 * Version:           1.0.1
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            Demfilz
 * Author URI:        https://demfilz.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       demfilz-pwa
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DPWA_VERSION', '1.0.1' );
define( 'DPWA_FILE', __FILE__ );
define( 'DPWA_PATH', plugin_dir_path( __FILE__ ) );
define( 'DPWA_URL', plugin_dir_url( __FILE__ ) );
define( 'DPWA_OPTION_KEY', 'dpwa_settings' );
define( 'DPWA_REWRITE_VERSION', '1' );

require_once DPWA_PATH . 'includes/class-dpwa-icons.php';
require_once DPWA_PATH . 'includes/class-dpwa-router.php';
require_once DPWA_PATH . 'includes/class-dpwa-manifest.php';
require_once DPWA_PATH . 'includes/class-dpwa-service-worker.php';
require_once DPWA_PATH . 'includes/class-dpwa-frontend.php';
require_once DPWA_PATH . 'includes/class-dpwa-admin.php';
require_once DPWA_PATH . 'includes/class-dpwa-health.php';

/**
 * Default settings. Only call this after `init` (some defaults are translated).
 *
 * @return array
 */
function dpwa_default_settings() {
	$name    = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	$tagline = trim( wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES ) );
	if ( '' === $name ) {
		$name = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}
	$short = $name;
	if ( mb_strlen( $name ) > 12 ) {
		$words = preg_split( '/\s+/', $name );
		$short = ( mb_strlen( $words[0] ) >= 3 && mb_strlen( $words[0] ) <= 12 ) ? $words[0] : mb_substr( $name, 0, 12 );
	}

	return array(
		'name'                => $name,
		'short_name'          => $short,
		'description'         => $tagline,
		'icon_id'             => 0,
		'icon_files'          => array(),
		'theme_color'         => '#ffffff',
		'background_color'    => '#ffffff',
		'display'             => 'standalone',
		'orientation'         => 'any',
		'status_bar'          => 'default',
		'start_path'          => '/',
		'utm_tracking'        => 0,
		'shortcuts'           => array(
			array(
				'name' => '',
				'path' => '',
			),
			array(
				'name' => '',
				'path' => '',
			),
			array(
				'name' => '',
				'path' => '',
			),
		),
		'screenshots'         => array( 0, 0, 0 ),
		'categories'          => '',
		'precache_paths'      => '',
		'banner_enabled'      => 1,
		'banner_delay'        => 3,
		'banner_min_visits'   => 2,
		'banner_dismiss_days' => 14,
		'banner_title'        => '',
		'banner_text'         => __( 'Add it to your home screen for quick access. Pages you have visited keep working offline.', 'demfilz-pwa' ),
		'ios_enabled'         => 1,
		'offline_indicator'   => 1,
		'update_toast'        => 0,
		'offline_heading'     => __( 'You are offline', 'demfilz-pwa' ),
		'offline_message'     => __( 'It looks like you have lost your connection. Check your network and try again.', 'demfilz-pwa' ),
		'cache_pages'         => 1,
		'page_timeout'        => 8,
		'max_pages'           => 50,
		'max_assets'          => 100,
		'max_images'          => 100,
		'max_fonts'           => 30,
		'extra_origins'       => '',
		'never_cache'         => '',
		'sw_enabled'          => 1,
		'theme_color_meta'    => 1,
	);
}

/**
 * Get one setting, or the whole merged settings array when $key is null.
 *
 * @param string|null $key Setting key.
 * @return mixed
 */
function dpwa_get_option( $key = null ) {
	$defaults = dpwa_default_settings();
	$options  = get_option( DPWA_OPTION_KEY, array() );
	if ( ! is_array( $options ) ) {
		$options = array();
	}
	$options = array_merge( $defaults, $options );

	// Re-validate at read time (defence in depth against a value written outside the Settings API).
	foreach ( array( 'name', 'short_name', 'description', 'start_path', 'offline_heading', 'offline_message', 'banner_title', 'banner_text', 'never_cache', 'extra_origins', 'categories', 'precache_paths' ) as $text_key ) {
		if ( ! is_scalar( $options[ $text_key ] ) ) {
			$options[ $text_key ] = '';
		}
	}
	foreach ( array( 'theme_color', 'background_color' ) as $color_key ) {
		$options[ $color_key ] = dpwa_sanitize_hex_color( is_scalar( $options[ $color_key ] ) ? $options[ $color_key ] : '' );
	}
	$choices = array(
		'display'     => array( 'standalone', 'minimal-ui', 'fullscreen', 'browser' ),
		'orientation' => array( 'any', 'natural', 'portrait', 'landscape' ),
		'status_bar'  => array( 'default', 'black', 'black-translucent' ),
	);
	foreach ( $choices as $choice_key => $allowed ) {
		if ( ! in_array( $options[ $choice_key ], $allowed, true ) ) {
			$options[ $choice_key ] = $defaults[ $choice_key ];
		}
	}

	// Empty text fields fall back to their defaults so the manifest is never blank.
	foreach ( array( 'name', 'short_name', 'theme_color', 'background_color', 'start_path', 'offline_heading', 'offline_message' ) as $required ) {
		if ( '' === trim( (string) $options[ $required ] ) ) {
			$options[ $required ] = $defaults[ $required ];
		}
	}

	if ( null === $key ) {
		return $options;
	}
	return isset( $options[ $key ] ) ? $options[ $key ] : null;
}

/**
 * Validate a hex colour (#rgb or #rrggbb). Returns '' when invalid.
 *
 * @param string $color Candidate colour.
 * @return string
 */
function dpwa_sanitize_hex_color( $color ) {
	if ( ! is_scalar( $color ) ) {
		return '';
	}
	$color = strtolower( trim( (string) $color ) );
	if ( preg_match( '/^#[a-f0-9]{6}$/', $color ) ) {
		return $color;
	}
	if ( preg_match( '/^#([a-f0-9])([a-f0-9])([a-f0-9])$/', $color, $m ) ) {
		return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
	}
	return '';
}

/**
 * Hex colour to an RGB triple (white when invalid).
 *
 * @param string $hex Hex colour.
 * @return int[]
 */
function dpwa_hex_to_rgb( $hex ) {
	$hex = ltrim( dpwa_sanitize_hex_color( $hex ), '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) ) {
		return array( 255, 255, 255 );
	}
	return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

/**
 * Whether a colour is dark enough to need light text on top of it.
 *
 * @param string $hex Hex colour.
 * @return bool
 */
function dpwa_color_is_dark( $hex ) {
	$rgb       = dpwa_hex_to_rgb( $hex );
	$luminance = ( 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] ) / 255;
	return $luminance < 0.6;
}

/**
 * The path part of the home URL with a trailing slash ("/" or "/blog/").
 *
 * @return string
 */
function dpwa_home_path() {
	$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( '' === $path ) {
		return '/';
	}
	return trailingslashit( $path );
}

/**
 * True when the home URL is served over HTTPS or from a local development host.
 *
 * @return bool
 */
function dpwa_is_secure_origin() {
	$scheme = (string) wp_parse_url( home_url(), PHP_URL_SCHEME );
	$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( 'https' === $scheme ) {
		return true;
	}
	return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) || '.localhost' === substr( $host, -10 );
}

/**
 * Cache version string: changes whenever the settings, icons or plugin version change,
 * so browsers install a fresh service worker and drop old caches.
 *
 * @return string
 */
function dpwa_cache_version() {
	$settings = dpwa_get_option();
	$bump     = (int) get_option( 'dpwa_cache_bump', 0 );
	return substr( md5( DPWA_VERSION . '|' . $bump . '|' . wp_json_encode( $settings ) ), 0, 10 );
}

/**
 * Boot the plugin.
 */
function dpwa_init() {
	new DPWA_Router();
	new DPWA_Frontend();
	new DPWA_Admin();
	new DPWA_Health();

	// Keep the Site Icon fallback set (with maskable variants) in step with Settings > General.
	add_action( 'update_option_site_icon', array( 'DPWA_Icons', 'refresh_site_icon' ) );
	add_action( 'add_option_site_icon', array( 'DPWA_Icons', 'refresh_site_icon' ) );
	add_action( 'delete_option_site_icon', array( 'DPWA_Icons', 'refresh_site_icon' ) );
}
add_action( 'plugins_loaded', 'dpwa_init' );

/**
 * Activation: register the virtual endpoints, flush rewrite rules, build the Site Icon set.
 */
function dpwa_activate() {
	DPWA_Router::add_rewrite_rules();
	flush_rewrite_rules();
	update_option( 'dpwa_rewrite_version', DPWA_REWRITE_VERSION );
	set_transient( 'dpwa_activation_notice', 1, WEEK_IN_SECONDS );
	DPWA_Icons::refresh_site_icon();
}
register_activation_hook( __FILE__, 'dpwa_activate' );

/**
 * Deactivation: remove the rewrite rules. The plugin's own init hook has already registered
 * them in memory for this request, so they must be dropped before the flush or they would be
 * written straight back (and the worker URL would keep answering instead of returning 404,
 * which is what makes browsers unregister the worker).
 */
function dpwa_deactivate() {
	global $wp_rewrite;
	if ( is_object( $wp_rewrite ) && isset( $wp_rewrite->extra_rules_top ) && is_array( $wp_rewrite->extra_rules_top ) ) {
		foreach ( DPWA_Router::rule_keys() as $key ) {
			unset( $wp_rewrite->extra_rules_top[ $key ] );
		}
	}
	flush_rewrite_rules();
	delete_option( 'dpwa_rewrite_version' );
}
register_deactivation_hook( __FILE__, 'dpwa_deactivate' );

/**
 * "Settings" link on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function dpwa_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=demfilz-pwa' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'demfilz-pwa' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'dpwa_action_links' );
