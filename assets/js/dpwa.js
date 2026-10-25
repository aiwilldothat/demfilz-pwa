/**
 * Demfilz PWA front-end script: service worker registration, install banner,
 * install buttons, offline indicator and the optional update toast.
 *
 * Public API: window.dpwa.canInstall(), .promptInstall(), .showBanner(), .hideBanner(), .isStandalone()
 * Events on document: dpwa:installable, dpwa:installed, dpwa:dismissed
 */
( function () {
	'use strict';

	var cfg = window.DPWA;
	if ( ! cfg ) {
		return;
	}

	var doc = document;
	var root = doc.documentElement;
	var deferredPrompt = null;
	var banner = null;
	var toast = null;
	var pill = null;
	var ua = navigator.userAgent || '';
	var isIOS = /iPhone|iPad|iPod/i.test( ua ) || ( navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1 );
	var isStandalone = ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || window.navigator.standalone === true;
	var strings = cfg.strings || {};
	var bannerCfg = cfg.banner || {};
	var INSTALL_SELECTOR = '[data-dpwa-install], .dpwa-install';

	function read( key ) {
		try {
			return window.localStorage.getItem( 'dpwa:' + key );
		} catch ( e ) {
			return null;
		}
	}

	function store( key, value ) {
		try {
			window.localStorage.setItem( 'dpwa:' + key, String( value ) );
		} catch ( e ) {
			/* Storage unavailable (private mode); features degrade to per-page-load behaviour. */
		}
	}

	function emit( name, detail ) {
		try {
			doc.dispatchEvent( new CustomEvent( 'dpwa:' + name, { detail: detail || {} } ) );
		} catch ( e ) {
			/* Very old browsers without CustomEvent. */
		}
		if ( window.dataLayer && typeof window.dataLayer.push === 'function' ) {
			window.dataLayer.push( { event: 'dpwa_' + name } );
		}
	}

	function el( tag, className, text ) {
		var node = doc.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function setAccent() {
		var hex = String( cfg.themeColor || '' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
		}
		if ( hex.length !== 6 ) {
			return;
		}
		var r = parseInt( hex.substr( 0, 2 ), 16 );
		var g = parseInt( hex.substr( 2, 2 ), 16 );
		var b = parseInt( hex.substr( 4, 2 ), 16 );
		var luminance = ( 0.2126 * r + 0.7152 * g + 0.0722 * b ) / 255;
		if ( luminance > 0.72 ) {
			return; /* Too light for a button: keep the default accent. */
		}
		root.style.setProperty( '--dpwa-accent', '#' + hex );
		root.style.setProperty( '--dpwa-accent-text', luminance > 0.55 ? '#0f172a' : '#ffffff' );
	}

	/* ---- Service worker ---- */

	function isOurRegistration( registration ) {
		var workers = [ registration.active, registration.waiting, registration.installing ];
		for ( var i = 0; i < workers.length; i++ ) {
			var url = workers[ i ] && workers[ i ].scriptURL ? workers[ i ].scriptURL : '';
			if ( url.indexOf( 'dpwa-sw' ) !== -1 || url.indexOf( 'dpwa_sw=' ) !== -1 ) {
				return true;
			}
		}
		return false;
	}

	function registerServiceWorker() {
		if ( ! ( 'serviceWorker' in navigator ) ) {
			return;
		}
		if ( ! cfg.sw ) {
			navigator.serviceWorker.getRegistrations().then( function ( registrations ) {
				registrations.forEach( function ( registration ) {
					if ( isOurRegistration( registration ) ) {
						registration.unregister();
					}
				} );
			} ).catch( function () {} );
			if ( window.caches ) {
				window.caches.keys().then( function ( keys ) {
					keys.forEach( function ( key ) {
						if ( key.indexOf( ( cfg.cachePrefix || 'dpwa' ) + '-' ) === 0 ) {
							window.caches.delete( key );
						}
					} );
				} ).catch( function () {} );
			}
			return;
		}
		if ( window.isSecureContext === false ) {
			return;
		}
		navigator.serviceWorker.register( cfg.sw, { scope: cfg.scope || '/', updateViaCache: 'all' } ).then( function ( registration ) {
			if ( ! cfg.updateToast ) {
				return;
			}
			var hadController = !! navigator.serviceWorker.controller;
			registration.addEventListener( 'updatefound', function () {
				var worker = registration.installing;
				if ( ! worker ) {
					return;
				}
				worker.addEventListener( 'statechange', function () {
					if ( worker.state === 'activated' && hadController ) {
						showToast();
					}
				} );
			} );
		} ).catch( function () {} );
	}

	/* ---- Install banner ---- */

	function countVisit() {
		var visits = parseInt( read( 'visits' ) || '0', 10 ) + 1;
		store( 'visits', visits );
		return visits;
	}

	function dismissedRecently() {
		var at = parseInt( read( 'dismissed' ) || '0', 10 );
		return at > 0 && ( Date.now() - at ) < ( bannerCfg.dismissDays || 14 ) * 86400000;
	}

	function isInstalled() {
		return isStandalone || read( 'installed' ) === '1';
	}

	function markInstalled() {
		store( 'installed', '1' );
		root.classList.remove( 'dpwa-can-install' );
		hideBanner();
		toggleButtons( false );
		emit( 'installed' );
	}

	function buildBanner( ios ) {
		var node = el( 'div', 'dpwa-banner' + ( ios ? ' dpwa-banner--ios' : '' ) );
		node.setAttribute( 'role', 'region' );
		node.setAttribute( 'aria-label', strings.bannerLabel || 'Install this site as an app' );

		var iconWrap = el( 'div', 'dpwa-banner__icon' );
		if ( cfg.icon ) {
			var img = doc.createElement( 'img' );
			img.src = cfg.icon;
			img.alt = '';
			img.width = 48;
			img.height = 48;
			iconWrap.appendChild( img );
		}
		node.appendChild( iconWrap );

		var body = el( 'div', 'dpwa-banner__body' );
		var title = bannerCfg.title || String( strings.installTitle || 'Install %s' ).replace( '%s', cfg.shortName || cfg.name || '' );
		body.appendChild( el( 'strong', 'dpwa-banner__title', title ) );
		body.appendChild( el( 'p', 'dpwa-banner__text', ios ? ( strings.iosText || '' ) : ( bannerCfg.text || '' ) ) );
		node.appendChild( body );

		var actions = el( 'div', 'dpwa-banner__actions' );
		if ( ! ios ) {
			var installBtn = el( 'button', 'dpwa-btn dpwa-btn--primary', strings.install || 'Install' );
			installBtn.type = 'button';
			installBtn.addEventListener( 'click', function () {
				promptInstall();
			} );
			actions.appendChild( installBtn );
		}
		var laterBtn = el( 'button', 'dpwa-btn dpwa-btn--ghost', ios ? ( strings.gotIt || 'Got it' ) : ( strings.later || 'Not now' ) );
		laterBtn.type = 'button';
		laterBtn.addEventListener( 'click', function () {
			dismissBanner( 'banner' );
		} );
		actions.appendChild( laterBtn );
		node.appendChild( actions );

		return node;
	}

	function showBanner( ios ) {
		if ( banner ) {
			banner.hidden = false;
			return;
		}
		banner = buildBanner( !! ios );
		doc.body.appendChild( banner );
	}

	function hideBanner() {
		if ( banner ) {
			banner.hidden = true;
		}
	}

	function dismissBanner( source ) {
		store( 'dismissed', Date.now() );
		hideBanner();
		emit( 'dismissed', { source: source } );
	}

	function scheduleBanner( ios, visits ) {
		if ( ! bannerCfg.enabled || isInstalled() || dismissedRecently() ) {
			return;
		}
		if ( visits < ( bannerCfg.minVisits || 1 ) ) {
			return;
		}
		window.setTimeout( function () {
			if ( ! isInstalled() && ! dismissedRecently() ) {
				showBanner( ios );
			}
		}, ( bannerCfg.delay || 0 ) * 1000 );
	}

	/* ---- Install buttons ([dpwa_install_button] and data-dpwa-install) ---- */

	function toggleButtons( show ) {
		var buttons = doc.querySelectorAll( INSTALL_SELECTOR );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].hidden = ! show;
		}
	}

	function promptInstall() {
		if ( ! deferredPrompt ) {
			if ( isIOS && ! isStandalone ) {
				showBanner( true );
			}
			return Promise.resolve( false );
		}
		var prompt = deferredPrompt;
		deferredPrompt = null;
		prompt.prompt();
		return Promise.resolve( prompt.userChoice ).then( function ( choice ) {
			var accepted = !! choice && choice.outcome === 'accepted';
			if ( accepted ) {
				markInstalled();
			} else {
				/* A dismissed prompt event cannot be reused; the browser fires a new one when it is ready. */
				deferredPrompt = null;
				root.classList.remove( 'dpwa-can-install' );
				toggleButtons( false );
				dismissBanner( 'prompt' );
			}
			return accepted;
		} ).catch( function () {
			return false;
		} );
	}

	/* ---- Offline indicator ---- */

	function setOffline( offline ) {
		if ( ! offline ) {
			if ( pill ) {
				pill.hidden = true;
			}
			return;
		}
		if ( ! pill ) {
			pill = el( 'div', 'dpwa-pill', strings.offline || 'You are offline' );
			pill.setAttribute( 'role', 'status' );
			doc.body.appendChild( pill );
		}
		pill.hidden = false;
	}

	/* ---- Update toast ---- */

	function showToast() {
		if ( toast ) {
			toast.hidden = false;
			return;
		}
		toast = el( 'div', 'dpwa-toast' );
		toast.setAttribute( 'role', 'status' );
		toast.setAttribute( 'aria-live', 'polite' );
		toast.appendChild( el( 'span', 'dpwa-toast__text', strings.updated || 'This site has been updated.' ) );
		var reload = el( 'button', 'dpwa-btn dpwa-btn--primary', strings.reload || 'Reload' );
		reload.type = 'button';
		reload.addEventListener( 'click', function () {
			window.location.reload();
		} );
		toast.appendChild( reload );
		var close = el( 'button', 'dpwa-btn dpwa-btn--ghost', strings.close || 'Close' );
		close.type = 'button';
		close.addEventListener( 'click', function () {
			toast.hidden = true;
		} );
		toast.appendChild( close );
		doc.body.appendChild( toast );
	}

	/* ---- Boot ---- */

	function init() {
		setAccent();
		registerServiceWorker();

		var visits = countVisit();

		doc.addEventListener( 'click', function ( event ) {
			var target = event.target && event.target.closest ? event.target.closest( INSTALL_SELECTOR ) : null;
			if ( target ) {
				event.preventDefault();
				promptInstall();
			}
		} );

		window.addEventListener( 'beforeinstallprompt', function ( event ) {
			event.preventDefault();
			deferredPrompt = event;
			root.classList.add( 'dpwa-can-install' );
			toggleButtons( true );
			emit( 'installable' );
			scheduleBanner( false, visits );
		} );

		window.addEventListener( 'appinstalled', function () {
			markInstalled();
		} );

		if ( isIOS && ! isStandalone && bannerCfg.iosEnabled ) {
			toggleButtons( true );
			scheduleBanner( true, visits );
		}

		if ( cfg.offlineIndicator ) {
			window.addEventListener( 'online', function () {
				setOffline( false );
			} );
			window.addEventListener( 'offline', function () {
				setOffline( true );
			} );
			if ( navigator.onLine === false ) {
				setOffline( true );
			}
		}
	}

	window.dpwa = {
		canInstall: function () {
			return !! deferredPrompt;
		},
		promptInstall: promptInstall,
		showBanner: function () {
			showBanner( isIOS && ! deferredPrompt );
		},
		hideBanner: hideBanner,
		isStandalone: function () {
			return isStandalone;
		}
	};

	if ( doc.readyState === 'loading' ) {
		doc.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
