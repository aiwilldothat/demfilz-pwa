<?php
/**
 * Uninstall: remove the options, transients and the generated icon files.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove everything the plugin stored for the current site.
 */
function dpwa_uninstall_site() {
	delete_option( 'dpwa_settings' );
	delete_option( 'dpwa_rewrite_version' );
	delete_option( 'dpwa_cache_bump' );
	delete_option( 'dpwa_site_icon_files' );
	delete_transient( 'dpwa_activation_notice' );

	$upload = wp_upload_dir();
	if ( ! empty( $upload['error'] ) ) {
		return;
	}
	$dir = trailingslashit( $upload['basedir'] ) . 'dpwa';
	if ( ! is_dir( $dir ) ) {
		return;
	}

	$names = array( 'maskable-512.png', 'maskable-192.png' );
	foreach ( array( 'icon', 'site-icon' ) as $prefix ) {
		foreach ( array( '512', '192', '180', 'maskable-512', 'maskable-192', 'source' ) as $suffix ) {
			$names[] = $prefix . '-' . $suffix . '.png';
		}
	}
	foreach ( $names as $name ) {
		if ( file_exists( $dir . '/' . $name ) ) {
			wp_delete_file( $dir . '/' . $name );
		}
	}

	// Remove the folder itself when it is empty and the filesystem is directly writable.
	global $wp_filesystem;
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( WP_Filesystem() && $wp_filesystem && $wp_filesystem->is_dir( $dir ) ) {
		$wp_filesystem->rmdir( $dir );
	}
}

if ( is_multisite() && function_exists( 'get_sites' ) ) {
	$dpwa_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $dpwa_sites as $dpwa_site_id ) {
		switch_to_blog( $dpwa_site_id );
		dpwa_uninstall_site();
		restore_current_blog();
	}
} else {
	dpwa_uninstall_site();
}
