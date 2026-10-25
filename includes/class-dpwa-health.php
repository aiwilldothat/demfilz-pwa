<?php
/**
 * Site Health: a direct "PWA readiness" test (no HTTP requests).
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Site Health test.
 */
class DPWA_Health {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'site_status_tests', array( $this, 'register_test' ) );
	}

	/**
	 * Add the test to the direct tests.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public function register_test( $tests ) {
		if ( ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			$tests['direct'] = array();
		}
		$tests['direct']['dpwa_readiness'] = array(
			'label' => __( 'PWA readiness', 'demfilz-pwa' ),
			'test'  => array( $this, 'run_test' ),
		);
		return $tests;
	}

	/**
	 * Run the readiness checks.
	 *
	 * @return array
	 */
	public function run_test() {
		$settings = dpwa_get_option();
		$icons    = DPWA_Icons::resolve();
		$issues   = array();
		$status   = 'good';

		if ( ! dpwa_is_secure_origin() ) {
			$issues[] = __( 'The site is not served over HTTPS. Browsers only register service workers and offer installation on secure origins.', 'demfilz-pwa' );
			$status   = 'critical';
		}

		if ( 'bundled' === $icons['source'] ) {
			$issues[] = __( 'No app icon has been chosen, so the placeholder icon is used. Choose your own icon (or set a Site Icon) so the installed app carries your brand.', 'demfilz-pwa' );
			if ( 'critical' !== $status ) {
				$status = 'recommended';
			}
		}

		if ( empty( $settings['sw_enabled'] ) ) {
			$issues[] = __( 'The service worker is switched off, so the site has no offline page and cannot be installed by most browsers.', 'demfilz-pwa' );
			if ( 'critical' !== $status ) {
				$status = 'recommended';
			}
		}

		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			$rules = get_option( 'rewrite_rules' );
			if ( ! is_array( $rules ) || ! isset( $rules[ '^' . DPWA_Router::PATH_SW . '/?$' ] ) ) {
				$issues[] = __( 'The rewrite rules for the manifest and service worker are missing. Open Settings > Permalinks and click Save Changes to rebuild them.', 'demfilz-pwa' );
				if ( 'critical' !== $status ) {
					$status = 'recommended';
				}
			}
		}

		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/png' ) ) ) {
			$issues[] = __( 'This server has no image library that can resize PNG files (GD or Imagick), so app icon sizes cannot be generated from your own image. Ask your host to enable the GD extension.', 'demfilz-pwa' );
			if ( 'critical' !== $status ) {
				$status = 'recommended';
			}
		}

		$settings_url = admin_url( 'options-general.php?page=demfilz-pwa' );

		if ( empty( $issues ) ) {
			$description = '<p>' . esc_html__( 'The manifest, service worker, app icons and offline page are configured. Use the Status panel on the PWA settings screen to verify them from a browser.', 'demfilz-pwa' ) . '</p>';
		} else {
			$description = '<ul>';
			foreach ( $issues as $issue ) {
				$description .= '<li>' . esc_html( $issue ) . '</li>';
			}
			$description .= '</ul>';
		}

		return array(
			'label'       => 'good' === $status ? __( 'Your site is ready to be installed as an app', 'demfilz-pwa' ) : __( 'Your Progressive Web App setup needs attention', 'demfilz-pwa' ),
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'PWA', 'demfilz-pwa' ),
				'color' => 'blue',
			),
			'description' => $description,
			'actions'     => '<p><a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Open the PWA settings', 'demfilz-pwa' ) . '</a></p>',
			'test'        => 'dpwa_readiness',
		);
	}
}
