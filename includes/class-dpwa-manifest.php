<?php
/**
 * Web app manifest builder and endpoint.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the manifest array from the settings and serves it as JSON.
 */
class DPWA_Manifest {

	/**
	 * Absolute start URL (home + start path, optional install tracking parameter).
	 *
	 * @return string
	 */
	public static function start_url() {
		$settings = dpwa_get_option();
		$path     = '/' . ltrim( (string) $settings['start_path'], '/' );
		$url      = home_url( $path );
		if ( ! empty( $settings['utm_tracking'] ) ) {
			$url = add_query_arg( 'utm_source', 'pwa', $url );
		}
		return $url;
	}

	/**
	 * Build the manifest array.
	 *
	 * @return array
	 */
	public static function build() {
		$settings = dpwa_get_option();

		$manifest = array(
			'id'                          => dpwa_home_path(),
			'name'                        => (string) $settings['name'],
			'short_name'                  => (string) $settings['short_name'],
			'description'                 => (string) $settings['description'],
			'start_url'                   => self::start_url(),
			'scope'                       => home_url( '/' ),
			'display'                     => (string) $settings['display'],
			'orientation'                 => (string) $settings['orientation'],
			'lang'                        => str_replace( '_', '-', get_locale() ),
			'dir'                         => is_rtl() ? 'rtl' : 'ltr',
			'theme_color'                 => (string) $settings['theme_color'],
			'background_color'            => (string) $settings['background_color'],
			'icons'                       => DPWA_Icons::manifest_icons(),
			'prefer_related_applications' => false,
		);

		if ( '' === $manifest['description'] ) {
			unset( $manifest['description'] );
		}

		$shortcuts = self::shortcuts( $settings );
		if ( ! empty( $shortcuts ) ) {
			$manifest['shortcuts'] = $shortcuts;
		}

		$screenshots = self::screenshots( $settings );
		if ( ! empty( $screenshots ) ) {
			$manifest['screenshots'] = $screenshots;
		}

		$categories = self::categories( $settings );
		if ( ! empty( $categories ) ) {
			$manifest['categories'] = $categories;
		}

		/**
		 * Filter the web app manifest before it is served.
		 *
		 * @param array $manifest Manifest members.
		 */
		$manifest = apply_filters( 'dpwa_manifest', $manifest );

		return is_array( $manifest ) ? $manifest : array();
	}

	/**
	 * Manifest shortcuts from the settings (rows with both a label and a path).
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function shortcuts( $settings ) {
		$out   = array();
		$icons = DPWA_Icons::resolve();
		$rows  = isset( $settings['shortcuts'] ) && is_array( $settings['shortcuts'] ) ? $settings['shortcuts'] : array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['name'] ) || empty( $row['path'] ) || ! is_scalar( $row['name'] ) || ! is_scalar( $row['path'] ) ) {
				continue;
			}
			$shortcut = array(
				'name' => (string) $row['name'],
				'url'  => home_url( '/' . ltrim( (string) $row['path'], '/' ) ),
			);
			if ( isset( $icons['icons'][192] ) ) {
				$shortcut['icons'] = array(
					array(
						'src'   => $icons['icons'][192],
						'sizes' => '192x192',
						'type'  => 'image/png',
					),
				);
			}
			$out[] = $shortcut;
		}
		return $out;
	}

	/**
	 * Manifest screenshots (richer install dialogs) from the chosen media library images.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function screenshots( $settings ) {
		$out = array();
		$ids = isset( $settings['screenshots'] ) && is_array( $settings['screenshots'] ) ? $settings['screenshots'] : array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( ! $src || empty( $src[1] ) || empty( $src[2] ) ) {
				continue;
			}
			$mime  = (string) get_post_mime_type( $id );
			$out[] = array(
				'src'         => $src[0],
				'sizes'       => (int) $src[1] . 'x' . (int) $src[2],
				'type'        => '' !== $mime ? $mime : 'image/png',
				'form_factor' => (int) $src[1] > (int) $src[2] ? 'wide' : 'narrow',
			);
		}
		return $out;
	}

	/**
	 * Manifest categories from the comma-separated setting.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	private static function categories( $settings ) {
		$out = array();
		foreach ( explode( ',', (string) $settings['categories'] ) as $category ) {
			$category = trim( $category );
			if ( '' !== $category ) {
				$out[] = $category;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Absolute URLs of the pages to warm into the pages cache when the worker installs.
	 *
	 * @return string[]
	 */
	public static function warm_urls() {
		$settings = dpwa_get_option();
		$urls     = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $settings['precache_paths'] ) as $line ) {
			$line = trim( $line );
			// Plain same-site paths only (re-checked here in case the option was written directly).
			if ( '' === $line || false !== strpos( $line, '?' ) || false !== strpos( $line, '=' ) || false !== strpos( $line, '..' ) || preg_match( '#^([a-z]+:|//)#i', $line ) ) {
				continue;
			}
			$urls[] = home_url( '/' . ltrim( $line, '/' ) );
		}
		foreach ( self::shortcuts( $settings ) as $shortcut ) {
			$urls[] = $shortcut['url'];
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Serve the manifest.
	 */
	public static function serve() {
		DPWA_Router::send_headers( 'application/manifest+json; charset=utf-8', 5 * MINUTE_IN_SECONDS );
		echo wp_json_encode( self::build(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
