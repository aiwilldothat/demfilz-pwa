<?php
/**
 * The offline fallback page. Self-contained (inline stylesheet and script printed from the
 * 'dpwa-offline' style and script handles, no theme assets) so it renders with no network at all.
 * Included by DPWA_Router::serve_offline() with $settings, $icon_url, $home_url and $palette in scope.
 *
 * @package Demfilz_PWA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
<head>
	<meta charset="<?php echo esc_attr( get_option( 'blog_charset', 'UTF-8' ) ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="theme-color" content="<?php echo esc_attr( $palette['theme'] ); ?>">
	<title><?php echo esc_html( $settings['offline_heading'] ); ?> - <?php echo esc_html( $settings['name'] ); ?></title>
	<?php wp_styles()->do_items( 'dpwa-offline' ); ?>
</head>
<body>
	<main>
		<?php if ( '' !== $icon_url ) : ?>
			<img class="dpwa-offline-icon" src="<?php echo esc_url( $icon_url ); ?>" alt="" width="96" height="96">
		<?php else : ?>
			<svg class="dpwa-offline-glyph" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 1l22 22"/><path d="M16.72 11.06A10.94 10.94 0 0 1 19 12.55"/><path d="M5 12.55a10.94 10.94 0 0 1 5.17-2.39"/><path d="M10.71 5.05A16 16 0 0 1 22.58 9"/><path d="M1.42 9a15.91 15.91 0 0 1 4.7-2.88"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>
		<?php endif; ?>
		<h1><?php echo esc_html( $settings['offline_heading'] ); ?></h1>
		<p><?php echo esc_html( $settings['offline_message'] ); ?></p>
		<div class="dpwa-offline-actions">
			<form method="get"><button type="submit" class="dpwa-offline-btn"><?php esc_html_e( 'Retry', 'demfilz-pwa' ); ?></button></form>
			<a class="dpwa-offline-btn dpwa-offline-btn--ghost" href="<?php echo esc_url( $home_url ); ?>"><?php esc_html_e( 'Go to the home page', 'demfilz-pwa' ); ?></a>
		</div>
		<p class="dpwa-offline-status" id="dpwa-offline-status" hidden><?php esc_html_e( 'You are back online. Tap Retry to load the page.', 'demfilz-pwa' ); ?></p>
		<section class="dpwa-offline-saved" id="dpwa-offline-saved" hidden>
			<h2><?php esc_html_e( 'Available offline', 'demfilz-pwa' ); ?></h2>
			<ul id="dpwa-offline-list"></ul>
		</section>
	</main>
	<?php wp_scripts()->do_items( 'dpwa-offline' ); ?>
</body>
</html>
