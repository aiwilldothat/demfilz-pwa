/**
 * Demfilz PWA admin: media pickers (app icon, screenshots) and the browser-side diagnostics.
 * Every check runs from this browser, never from the server, so a single-worker host is never deadlocked.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.DPWA_ADMIN || {};
	var strings = cfg.strings || {};

	/* ---- Media pickers: any .dpwa-media-slot with .dpwa-media-id / .dpwa-media-preview / buttons ---- */

	$( document ).on( 'click', '.dpwa-media-choose', function ( event ) {
		event.preventDefault();
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		var slot = $( this ).closest( '.dpwa-media-slot' );
		var frame = wp.media( {
			title: slot.attr( 'data-dpwa-title' ) || strings.chooseTitle || 'Choose an image',
			button: { text: strings.chooseButton || 'Use this image' },
			library: { type: [ 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ] },
			multiple: false
		} );
		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var preview = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
			slot.find( '.dpwa-media-id' ).val( attachment.id );
			slot.find( '.dpwa-media-preview' ).attr( 'src', preview ).prop( 'hidden', false );
			slot.find( '.dpwa-media-remove' ).prop( 'hidden', false );
			var min = parseInt( slot.attr( 'data-dpwa-min' ) || '0', 10 );
			var warning = slot.find( '.dpwa-media-warning' );
			var notes = [];
			if ( min && attachment.width && attachment.height ) {
				if ( attachment.width < min || attachment.height < min ) {
					notes.push( strings.iconSmall || '' );
				}
				if ( attachment.width !== attachment.height ) {
					notes.push( strings.iconNotSquare || '' );
				}
			}
			warning.text( notes.join( ' ' ) ).prop( 'hidden', ! notes.length );
		} );
		frame.open();
	} );

	$( document ).on( 'click', '.dpwa-media-remove', function ( event ) {
		event.preventDefault();
		var slot = $( this ).closest( '.dpwa-media-slot' );
		var fallback = slot.attr( 'data-dpwa-fallback' ) || '';
		slot.find( '.dpwa-media-id' ).val( '0' );
		slot.find( '.dpwa-media-preview' ).attr( 'src', fallback ).prop( 'hidden', '' === fallback );
		slot.find( '.dpwa-media-warning' ).text( '' ).prop( 'hidden', true );
		$( this ).prop( 'hidden', true );
	} );

	/* ---- Diagnostics ---- */

	function result( label, status, detail ) {
		return { label: label, status: status, detail: detail || '' };
	}

	function fetchText( url, credentials ) {
		return window.fetch( url, { credentials: credentials || 'same-origin', cache: 'no-store' } ).then( function ( response ) {
			return response.text().then( function ( text ) {
				return {
					ok: response.ok,
					status: response.status,
					type: response.headers.get( 'Content-Type' ) || '',
					cacheControl: response.headers.get( 'Cache-Control' ) || '',
					text: text
				};
			} );
		} );
	}

	function checkHttps() {
		return Promise.resolve( cfg.secure ? result( strings.https, 'ok' ) : result( strings.https, 'fail', strings.httpsFail ) );
	}

	function checkManifest() {
		return fetchText( cfg.manifestUrl ).then( function ( response ) {
			if ( ! response.ok ) {
				return [ result( strings.manifest, 'fail', strings.manifestFail + ' (HTTP ' + response.status + ')' ), result( strings.icons, 'fail', strings.iconsFail ) ];
			}
			var manifest;
			try {
				manifest = JSON.parse( response.text );
			} catch ( e ) {
				return [ result( strings.manifest, 'fail', strings.manifestInvalid ), result( strings.icons, 'fail', strings.iconsFail ) ];
			}
			var missing = [];
			[ 'name', 'short_name', 'start_url', 'display', 'icons' ].forEach( function ( key ) {
				if ( ! manifest[ key ] ) {
					missing.push( key );
				}
			} );
			var manifestResult = missing.length ? result( strings.manifest, 'fail', strings.manifestMissing + ' ' + missing.join( ', ' ) ) : result( strings.manifest, 'ok' );

			var sizes = {};
			var maskable = false;
			( manifest.icons || [] ).forEach( function ( icon ) {
				if ( ! icon || ! icon.sizes ) {
					return;
				}
				if ( ! icon.purpose || icon.purpose.indexOf( 'any' ) !== -1 ) {
					sizes[ icon.sizes ] = true;
				}
				if ( icon.purpose && icon.purpose.indexOf( 'maskable' ) !== -1 ) {
					maskable = true;
				}
			} );
			var iconsOk = sizes[ '192x192' ] && sizes[ '512x512' ];
			var sourceText = strings.iconsCustom;
			var sourceStatus = 'ok';
			if ( cfg.iconSource === 'bundled' ) {
				sourceText = strings.iconsBundled;
				sourceStatus = 'warn';
			} else if ( cfg.iconSource === 'site_icon' ) {
				sourceText = strings.iconsSiteIcon;
			}
			if ( iconsOk && ! maskable ) {
				sourceText += ' ' + strings.iconsNoMaskable;
				sourceStatus = 'warn';
			}
			var iconsResult = iconsOk ? result( strings.icons, sourceStatus, sourceText ) : result( strings.icons, 'fail', strings.iconsFail );
			return [ manifestResult, iconsResult ];
		} ).catch( function () {
			return [ result( strings.manifest, 'fail', strings.manifestFail ), result( strings.icons, 'fail', strings.iconsFail ) ];
		} );
	}

	function checkServiceWorker() {
		if ( ! cfg.swEnabled ) {
			return Promise.resolve( result( strings.sw, 'warn', strings.swOff ) );
		}
		return fetchText( cfg.swUrl ).then( function ( response ) {
			var isJs = /javascript|ecmascript/i.test( response.type );
			var hasFetch = response.text.indexOf( 'addEventListener' ) !== -1 && response.text.indexOf( "'fetch'" ) !== -1;
			if ( response.ok && isJs && hasFetch ) {
				return result( strings.sw, 'ok' );
			}
			return result( strings.sw, 'fail', strings.swFail + ' (HTTP ' + response.status + ', ' + ( response.type || 'no content type' ) + ')' );
		} ).catch( function () {
			return result( strings.sw, 'fail', strings.swFail );
		} );
	}

	function checkOffline() {
		return fetchText( cfg.offlineUrl ).then( function ( response ) {
			if ( response.ok && /html/i.test( response.type ) ) {
				return result( strings.offline, 'ok' );
			}
			return result( strings.offline, 'fail', strings.offlineFail + ' (HTTP ' + response.status + ')' );
		} ).catch( function () {
			return result( strings.offline, 'fail', strings.offlineFail );
		} );
	}

	function checkHomeTags() {
		return fetchText( cfg.homeUrl ).then( function ( response ) {
			if ( ! response.ok ) {
				return result( strings.homeTags, 'fail', strings.homeTagsFail + ' (HTTP ' + response.status + ')' );
			}
			var html = response.text;
			var problems = [];
			if ( ! /rel=["']manifest["']/i.test( html ) ) {
				problems.push( strings.homeNoManifest );
			}
			if ( ! /name=["']viewport["']/i.test( html ) ) {
				problems.push( strings.homeNoViewport );
			}
			if ( ! /name=["']theme-color["']/i.test( html ) ) {
				return result( strings.homeTags, problems.length ? 'fail' : 'warn', problems.concat( [ strings.homeNoThemeColor ] ).join( ' ' ) );
			}
			return problems.length ? result( strings.homeTags, 'fail', problems.join( ' ' ) ) : result( strings.homeTags, 'ok' );
		} ).catch( function () {
			return result( strings.homeTags, 'fail', strings.homeTagsFail );
		} );
	}

	/* What an anonymous visitor receives: pages must be storable and carry exactly one manifest link. */
	function checkAnonymous() {
		return fetchText( cfg.homeUrl, 'omit' ).then( function ( response ) {
			if ( ! response.ok ) {
				return result( strings.anon, 'warn', strings.homeTagsFail + ' (HTTP ' + response.status + ')' );
			}
			var problems = [];
			var cacheControl = response.cacheControl.toLowerCase();
			if ( /no-store|private|no-cache/.test( cacheControl ) ) {
				problems.push( strings.anonNoStore + ' "' + response.cacheControl + '"' );
			}
			var manifests = ( response.text.match( /rel=["']manifest["']/gi ) || [] ).length;
			if ( manifests > 1 ) {
				problems.push( strings.anonManifests.replace( '%d', String( manifests ) ) );
			}
			return problems.length ? result( strings.anon, 'warn', problems.join( ' ' ) ) : result( strings.anon, 'ok' );
		} ).catch( function () {
			return result( strings.anon, 'warn', strings.homeTagsFail );
		} );
	}

	function checkRegistration() {
		if ( ! ( 'serviceWorker' in navigator ) ) {
			return Promise.resolve( result( strings.registration, 'warn', strings.unsupported ) );
		}
		if ( cfg.homeOrigin && cfg.homeOrigin !== window.location.origin.toLowerCase() ) {
			return Promise.resolve( result( strings.registration, 'warn', strings.registrationNa ) );
		}
		if ( ! cfg.swEnabled ) {
			return Promise.resolve( result( strings.registration, 'warn', strings.swOff ) );
		}
		return navigator.serviceWorker.getRegistration( cfg.scope ).then( function ( registration ) {
			var worker = registration && ( registration.active || registration.waiting || registration.installing );
			var url = worker && worker.scriptURL ? worker.scriptURL : '';
			if ( url.indexOf( 'dpwa-sw' ) !== -1 || url.indexOf( 'dpwa_sw=' ) !== -1 ) {
				return result( strings.registration, 'ok' );
			}
			return result( strings.registration, 'warn', strings.registrationNo );
		} ).catch( function () {
			return result( strings.registration, 'warn', strings.registrationNo );
		} );
	}

	function render( results ) {
		var list = $( '#dpwa-checks' ).empty();
		results.forEach( function ( item ) {
			var li = $( '<li/>' ).addClass( 'dpwa-check dpwa-check--' + item.status );
			var badge = $( '<span/>' ).addClass( 'dpwa-check__badge' ).text( item.status === 'ok' ? strings.pass : ( item.status === 'fail' ? strings.fail : strings.warn ) );
			var label = $( '<strong/>' ).addClass( 'dpwa-check__label' ).text( item.label );
			li.append( badge ).append( label );
			if ( item.detail ) {
				li.append( $( '<span/>' ).addClass( 'dpwa-check__detail' ).text( item.detail ) );
			}
			list.append( li );
		} );
	}

	function run() {
		var pending = $( '<li/>' ).addClass( 'dpwa-check dpwa-check--pending' ).text( strings.running || 'Running checks...' );
		$( '#dpwa-checks' ).empty().append( pending );
		if ( ! window.fetch ) {
			render( [ result( strings.manifest, 'warn', strings.unsupported ) ] );
			return;
		}
		/* Sequential, not parallel: keeps single-worker development servers responsive. */
		var results = [];
		var steps = [ checkHttps, checkManifest, checkServiceWorker, checkOffline, checkHomeTags, checkAnonymous, checkRegistration ];
		steps.reduce( function ( chain, step ) {
			return chain.then( step ).then( function ( item ) {
				results = results.concat( Array.isArray( item ) ? item : [ item ] );
			} );
		}, Promise.resolve() ).then( function () {
			render( results );
		} );
	}

	$( '#dpwa-recheck' ).on( 'click', function ( event ) {
		event.preventDefault();
		run();
	} );

	if ( $( '#dpwa-checks' ).length ) {
		run();
	}
} )( jQuery );
