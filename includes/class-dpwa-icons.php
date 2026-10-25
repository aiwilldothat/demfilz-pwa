<?php
/**
 * App icons: resolution order (custom, Site Icon, bundled) and generation of the
 * 512 / 192 / 180 sizes plus maskable variants from a media library image.
 *
 * Two generated sets can exist in uploads/dpwa/: "icon-*" for the icon chosen on the
 * settings screen and "site-icon-*" for the Site Icon fallback (so Android gets maskable
 * variants even when the owner never opened the settings).
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Icon resolution and generation.
 */
class DPWA_Icons {

	const DIR              = 'dpwa';
	const SITE_ICON_OPTION = 'dpwa_site_icon_files';

	/**
	 * File names of a generated set.
	 *
	 * @param string $prefix 'icon' or 'site-icon'.
	 * @return array {
	 *     @type array $icons    Size => file name.
	 *     @type array $maskable Size => file name.
	 * }
	 */
	public static function file_names( $prefix ) {
		return array(
			'icons'    => array(
				512 => $prefix . '-512.png',
				192 => $prefix . '-192.png',
				180 => $prefix . '-180.png',
			),
			'maskable' => array(
				512 => $prefix . '-maskable-512.png',
				192 => $prefix . '-maskable-192.png',
			),
		);
	}

	/**
	 * Resolve the icon set to use.
	 *
	 * @return array {
	 *     @type string $source   'custom', 'site_icon' or 'bundled'.
	 *     @type array  $icons    Size => URL for 512, 192 and 180 (any purpose).
	 *     @type array  $maskable Size => URL for 512 and 192 (maskable purpose), may be empty.
	 * }
	 */
	public static function resolve() {
		$settings = dpwa_get_option();

		$custom = self::files_to_urls( isset( $settings['icon_files'] ) ? $settings['icon_files'] : array() );
		if ( $custom ) {
			return array(
				'source'   => 'custom',
				'icons'    => $custom['icons'],
				'maskable' => $custom['maskable'],
			);
		}

		$site_icon_id = (int) get_option( 'site_icon', 0 );
		if ( $site_icon_id > 0 ) {
			$generated = self::files_to_urls( self::site_icon_files( $site_icon_id, (string) $settings['background_color'] ) );
			if ( $generated ) {
				return array(
					'source'   => 'site_icon',
					'icons'    => $generated['icons'],
					'maskable' => $generated['maskable'],
				);
			}
			// Generation is not possible on this server: use the sizes WordPress made for the Site Icon.
			$icons = array();
			foreach ( array( 512, 192, 180 ) as $size ) {
				$url = get_site_icon_url( $size );
				if ( $url ) {
					$icons[ $size ] = $url;
				}
			}
			if ( isset( $icons[512], $icons[192] ) ) {
				return array(
					'source'   => 'site_icon',
					'icons'    => $icons,
					'maskable' => array(),
				);
			}
		}

		$base = DPWA_URL . 'assets/icons/';
		return array(
			'source'   => 'bundled',
			'icons'    => array(
				512 => $base . 'icon-512.png',
				192 => $base . 'icon-192.png',
				180 => $base . 'icon-180.png',
			),
			'maskable' => array(
				512 => $base . 'maskable-512.png',
				192 => $base . 'maskable-192.png',
			),
		);
	}

	/**
	 * Turn a stored files array into URLs, keeping only files that still exist.
	 *
	 * @param array $files Stored files array (version, icons, maskable).
	 * @return array|false Icons + maskable URL maps, or false when the set is unusable.
	 */
	private static function files_to_urls( $files ) {
		if ( ! is_array( $files ) || empty( $files['icons'] ) || ! is_array( $files['icons'] ) ) {
			return false;
		}
		$upload   = wp_upload_dir();
		$version  = isset( $files['version'] ) ? (int) $files['version'] : 0;
		$icons    = array();
		$maskable = array();
		$allowed  = '#^' . self::DIR . '/(icon|site-icon)-(512|192|180|maskable-512|maskable-192)\.png$#D';
		foreach ( $files['icons'] as $size => $rel ) {
			if ( is_string( $rel ) && preg_match( $allowed, $rel ) && file_exists( trailingslashit( $upload['basedir'] ) . $rel ) ) {
				$icons[ (int) $size ] = add_query_arg( 'v', $version, trailingslashit( $upload['baseurl'] ) . $rel );
			}
		}
		if ( ! empty( $files['maskable'] ) && is_array( $files['maskable'] ) ) {
			foreach ( $files['maskable'] as $size => $rel ) {
				if ( is_string( $rel ) && preg_match( $allowed, $rel ) && file_exists( trailingslashit( $upload['basedir'] ) . $rel ) ) {
					$maskable[ (int) $size ] = add_query_arg( 'v', $version, trailingslashit( $upload['baseurl'] ) . $rel );
				}
			}
		}
		if ( ! isset( $icons[512], $icons[192] ) ) {
			return false;
		}
		return array(
			'icons'    => $icons,
			'maskable' => $maskable,
		);
	}

	/**
	 * The generated set for the Site Icon. Generation only happens from admin-side triggers
	 * (activation, Site Icon or background colour changes), never on a public request; a failed
	 * attempt is remembered so it is not retried.
	 *
	 * @param int    $site_icon_id Site Icon attachment ID.
	 * @param string $background   Background colour for the padding and maskable variants.
	 * @param bool   $generate     Whether a missing or stale set may be generated now.
	 * @return array Files array, empty when there is no usable set.
	 */
	public static function site_icon_files( $site_icon_id, $background, $generate = false ) {
		$key    = (int) $site_icon_id . '|' . $background;
		$stored = get_option( self::SITE_ICON_OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['key'] ) && $stored['key'] === $key ) {
			return isset( $stored['files'] ) && is_array( $stored['files'] ) ? $stored['files'] : array();
		}
		if ( ! $generate ) {
			return array();
		}
		$files = self::generate( $site_icon_id, $background, 'site-icon' );
		$store = array(
			'key'   => $key,
			'files' => is_wp_error( $files ) ? array() : $files,
		);
		update_option( self::SITE_ICON_OPTION, $store );
		return $store['files'];
	}

	/**
	 * Rebuild the Site Icon set (hooked to Site Icon changes and run on activation).
	 */
	public static function refresh_site_icon() {
		delete_option( self::SITE_ICON_OPTION );
		self::delete_generated( 'site-icon' );
		$site_icon_id = (int) get_option( 'site_icon', 0 );
		if ( $site_icon_id > 0 ) {
			$settings = dpwa_get_option();
			self::site_icon_files( $site_icon_id, (string) $settings['background_color'], true );
		}
	}

	/**
	 * The icons member of the manifest.
	 *
	 * @return array
	 */
	public static function manifest_icons() {
		$set = self::resolve();
		$out = array();
		foreach ( array( 512, 192 ) as $size ) {
			if ( isset( $set['icons'][ $size ] ) ) {
				$out[] = array(
					'src'     => $set['icons'][ $size ],
					'sizes'   => $size . 'x' . $size,
					'type'    => 'image/png',
					'purpose' => 'any',
				);
			}
		}
		foreach ( array( 512, 192 ) as $size ) {
			if ( isset( $set['maskable'][ $size ] ) ) {
				$out[] = array(
					'src'     => $set['maskable'][ $size ],
					'sizes'   => $size . 'x' . $size,
					'type'    => 'image/png',
					'purpose' => 'maskable',
				);
			}
		}
		return $out;
	}

	/**
	 * URL for the apple-touch-icon link (180, falling back to 192).
	 *
	 * @return string
	 */
	public static function apple_touch_icon() {
		$set = self::resolve();
		if ( isset( $set['icons'][180] ) ) {
			return $set['icons'][180];
		}
		return isset( $set['icons'][192] ) ? $set['icons'][192] : '';
	}

	/**
	 * Generate the icon sizes from a media library image into uploads/dpwa/.
	 *
	 * Every size is composed on a square canvas of the background colour: small images are
	 * enlarged, non-square images are centred, and the maskable variants sit inside the 80%
	 * safe zone. Without GD the sizes are crop-resized with the WordPress image editor.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $background    Background colour.
	 * @param string $prefix        File name prefix: 'icon' (custom) or 'site-icon'.
	 * @return array|WP_Error Files array (version, icons, maskable) or an error.
	 */
	public static function generate( $attachment_id, $background, $prefix = 'icon' ) {
		$attachment_id = (int) $attachment_id;
		$file          = $attachment_id > 0 ? get_attached_file( $attachment_id ) : '';
		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'dpwa_icon_missing', __( 'The selected image file could not be found.', 'demfilz-pwa' ) );
		}

		$mime = get_post_mime_type( $attachment_id );
		if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
			return new WP_Error( 'dpwa_icon_type', __( 'Choose a PNG, JPEG, GIF or WebP image for the app icon (SVG cannot be resized on the server).', 'demfilz-pwa' ) );
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'dpwa_uploads', (string) $upload['error'] );
		}
		$dir = trailingslashit( $upload['basedir'] ) . self::DIR;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'dpwa_mkdir', __( 'The uploads folder is not writable, so the app icons could not be created.', 'demfilz-pwa' ) );
		}

		$prefix = 'site-icon' === $prefix ? 'site-icon' : 'icon';
		$names  = self::file_names( $prefix );
		$files  = array(
			'version'  => time(),
			'icons'    => array(),
			'maskable' => array(),
		);

		// Normalise the source once (orientation, format) to a PNG of at most 1024 px.
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$dimensions = $editor->get_size();
		if ( ! empty( $dimensions['width'] ) && ( $dimensions['width'] > 1024 || $dimensions['height'] > 1024 ) ) {
			$resized = $editor->resize( 1024, 1024, false );
			if ( is_wp_error( $resized ) ) {
				return $resized;
			}
		}
		$saved = $editor->save( $dir . '/' . $prefix . '-source.png', 'image/png' );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$source_path = $saved['path'];

		$source = false;
		if ( function_exists( 'imagecreatefrompng' ) && function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagecopyresampled' ) && function_exists( 'imagepng' ) ) {
			$source = imagecreatefrompng( $source_path );
		}

		if ( $source ) {
			$rgb = dpwa_hex_to_rgb( $background );
			foreach ( $names['icons'] as $size => $name ) {
				if ( self::compose( $source, $size, 1.0, $rgb, $dir . '/' . $name ) ) {
					$files['icons'][ $size ] = self::DIR . '/' . $name;
				}
			}
			foreach ( $names['maskable'] as $size => $name ) {
				if ( self::compose( $source, $size, 0.8, $rgb, $dir . '/' . $name ) ) {
					$files['maskable'][ $size ] = self::DIR . '/' . $name;
				}
			}
			imagedestroy( $source );
		} else {
			foreach ( $names['icons'] as $size => $name ) {
				$editor = wp_get_image_editor( $source_path );
				if ( is_wp_error( $editor ) ) {
					break;
				}
				$resized = $editor->resize( $size, $size, true );
				if ( is_wp_error( $resized ) ) {
					break;
				}
				$saved = $editor->save( $dir . '/' . $name, 'image/png' );
				if ( ! is_wp_error( $saved ) ) {
					$files['icons'][ $size ] = self::DIR . '/' . basename( $saved['path'] );
				}
			}
		}

		wp_delete_file( $source_path );

		if ( ! isset( $files['icons'][512], $files['icons'][192] ) ) {
			return new WP_Error( 'dpwa_icon_failed', __( 'The app icon sizes could not be created on this server.', 'demfilz-pwa' ) );
		}

		return $files;
	}

	/**
	 * Draw the source image centred on a square canvas of the background colour, scaled to fit
	 * inside the given fraction of the canvas (1.0 = edge to edge, 0.8 = the maskable safe zone).
	 *
	 * @param resource|GdImage $source   Source image.
	 * @param int              $size     Canvas size in pixels.
	 * @param float            $fraction Fraction of the canvas the image may occupy.
	 * @param int[]            $rgb      Background colour.
	 * @param string           $path     Target PNG path.
	 * @return bool
	 */
	private static function compose( $source, $size, $fraction, $rgb, $path ) {
		$canvas = imagecreatetruecolor( $size, $size );
		if ( ! $canvas ) {
			return false;
		}
		$fill = imagecolorallocate( $canvas, $rgb[0], $rgb[1], $rgb[2] );
		imagefill( $canvas, 0, 0, $fill );
		imagealphablending( $canvas, true );

		$source_w = imagesx( $source );
		$source_h = imagesy( $source );
		$box      = $size * $fraction;
		$scale    = min( $box / max( 1, $source_w ), $box / max( 1, $source_h ) );
		$width    = max( 1, (int) round( $source_w * $scale ) );
		$height   = max( 1, (int) round( $source_h * $scale ) );
		$x        = (int) round( ( $size - $width ) / 2 );
		$y        = (int) round( ( $size - $height ) / 2 );

		imagecopyresampled( $canvas, $source, $x, $y, 0, 0, $width, $height, $source_w, $source_h );
		$ok = imagepng( $canvas, $path, 6 );
		imagedestroy( $canvas );

		return (bool) $ok;
	}

	/**
	 * Delete generated icon files.
	 *
	 * @param string|null $prefix 'icon', 'site-icon', or null for both sets.
	 */
	public static function delete_generated( $prefix = null ) {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return;
		}
		$dir = trailingslashit( $upload['basedir'] ) . self::DIR;
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$prefixes = null === $prefix ? array( 'icon', 'site-icon' ) : array( $prefix );
		foreach ( $prefixes as $set_prefix ) {
			$names = self::file_names( $set_prefix );
			foreach ( array_merge( $names['icons'], $names['maskable'], array( $set_prefix . '-source.png' ) ) as $name ) {
				$path = $dir . '/' . $name;
				if ( file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}
		}
	}
}
