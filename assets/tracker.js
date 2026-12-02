/**
 * WHIP tracker: where visitors click and how far they scroll on this page.
 *
 * Records, for this page view only: click spots (x from the centre of the
 * page, y from its top), the clicked element's CSS path and a short name for
 * it (a link's text, an image's alt text, a heading); rage clicks (3 fast clicks in one spot); and the
 * deepest point scrolled to. Nothing is stored in the browser (no cookies or
 * localStorage) and nothing typed into forms is ever read.
 *
 * Data goes to the site's own /wp-json/whip/v1/collect with sendBeacon when
 * the page is hidden or left (sooner when a lot of clicks pile up).
 * Skipped for Global Privacy Control / Do Not Track (unless switched off) and
 * outside the sample rate. whipConfig comes from PHP (WHIP_Tracker).
 */
( function ( w, d ) {
	'use strict';

	var c = w.whipConfig;
	var nav = w.navigator;

	if ( ! c || ! w.JSON || ! d.addEventListener ) {
		return;
	}

	if ( c.g && ( nav.globalPrivacyControl === true || nav.doNotTrack === '1' || w.doNotTrack === '1' ) ) {
		return;
	}

	if ( Math.random() * 100 >= c.s ) {
		return;
	}

	var root = d.documentElement;
	var width = root.clientWidth || w.innerWidth;
	var device = width < 768 ? 2 : width < 1024 ? 1 : 0;
	var clicks = [];
	var elements = {};
	var elementCount = 0;
	var recent = [];
	var viewSent = false;
	var maxDepth = 0;
	var ticking = false;
	var INTERACTIVE = 'a[href],button,input,select,textarea,label,summary,[role="button"],[role="link"],[role="tab"],[onclick]';
	var STATE = /^(is-|has-)?(active|hover|focus|focused|open|opened|current|selected|visible|hidden|show|loaded|lazyloaded|animated)$/;

	function depth() {
		var height = Math.max( root.scrollHeight, d.body ? d.body.scrollHeight : 0 );
		var bottom = ( w.pageYOffset || root.scrollTop || 0 ) + w.innerHeight;

		return height > 0 ? Math.min( 100, Math.round( ( bottom / height ) * 100 ) ) : 100;
	}

	function onScroll() {
		if ( ticking ) {
			return;
		}

		ticking = true;
		( w.requestAnimationFrame || w.setTimeout )( function () {
			ticking = false;
			maxDepth = Math.max( maxDepth, depth() );
		} );
	}

	// Stable, readable path: up to 4 levels, stopping at an id; state classes and
	// generated-looking names (3+ digits) left out; a position where siblings share a tag.
	function path( el ) {
		var parts = [];

		while ( el && el.nodeType === 1 && el !== d.body && el !== root && parts.length < 4 ) {
			var part = el.tagName.toLowerCase();
			var id = el.getAttribute( 'id' ) || '';

			if ( /^[A-Za-z][\w-]{0,40}$/.test( id ) && ! /\d{3,}/.test( id ) ) {
				parts.unshift( part + '#' + id );
				break;
			}

			var classes = ( typeof el.className === 'string' ? el.className : '' ).split( /\s+/ ).filter( function ( name ) {
				return /^[A-Za-z][\w-]{1,40}$/.test( name ) && ! /\d{3,}/.test( name ) && ! STATE.test( name );
			} ).slice( 0, 2 );

			if ( classes.length ) {
				part += '.' + classes.join( '.' );
			}

			// Siblings of the same tag (three product columns, three "Order" buttons)
			// get their position, so each is its own element and can be found again.
			if ( el.parentElement ) {
				var same = 0;
				var index = 0;

				for ( var sibling = el.parentElement.firstElementChild; sibling; sibling = sibling.nextElementSibling ) {
					if ( sibling.tagName === el.tagName ) {
						same++;
						if ( sibling === el ) {
							index = same;
						}
					}
				}

				if ( same > 1 ) {
					part += ':nth-of-type(' + index + ')';
				}
			}

			parts.unshift( part );
			el = el.parentElement;
		}

		return parts.join( ' > ' ).slice( 0, 255 );
	}

	// A short name for the clicked element: a link's or button's text, an image's
	// alt text, or a small element's own text (a heading, a price). Never a form
	// field's typed value, and nothing from big blocks of text.
	function label( el, interactive ) {
		var tag = el.tagName.toLowerCase();
		var text = '';

		if ( tag === 'input' ) {
			text = /^(submit|button|reset)$/i.test( el.type ) ? el.value : '';
		} else if ( tag === 'img' ) {
			text = el.getAttribute( 'alt' ) || '';
		} else if ( tag !== 'select' && tag !== 'textarea' && ! el.isContentEditable ) {
			text = ( interactive && el.getAttribute( 'aria-label' ) ) || el.innerText || el.textContent || el.getAttribute( 'title' ) || '';
		}

		text = String( text ).replace( /\s+/g, ' ' ).trim();

		if ( ! interactive && text.length > 120 ) {
			return '';
		}

		return text.length > 80 ? text.slice( 0, 79 ) + '\u2026' : text;
	}

	function onClick( event ) {
		if ( ! event.isTrusted || typeof event.pageX !== 'number' ) {
			return;
		}

		var target = event.target && event.target.nodeType === 1 ? event.target : event.target && event.target.parentElement;

		if ( ! target ) {
			return;
		}

		var hit = target.closest ? target.closest( INTERACTIVE ) : null;
		var el = hit || target;
		var key = path( el );
		var now = Date.now();
		var x = Math.round( event.pageX - width / 2 );
		var y = Math.round( event.pageY );

		clicks.push( [ x, y ] );

		if ( key ) {
			if ( ! elements[ key ] ) {
				elements[ key ] = [ key, label( el, !! hit ), hit ? 1 : 0, 0, 0 ];
				elementCount++;
			}
			elements[ key ][ 3 ]++;

			// Rage click: a third click within 0.7 s and 30px of the last two (counted once per burst).
			recent = recent.filter( function ( r ) {
				return now - r[ 0 ] < 700 && Math.abs( r[ 1 ] - x ) < 30 && Math.abs( r[ 2 ] - y ) < 30;
			} );
			recent.push( [ now, x, y ] );
			if ( recent.length === 3 ) {
				elements[ key ][ 4 ]++;
			}
		}

		if ( clicks.length >= 40 || elementCount >= 10 ) {
			send( false );
		}
	}

	function send( final ) {
		var data = { p: c.p, d: device };
		var list = [];

		for ( var key in elements ) {
			if ( Object.prototype.hasOwnProperty.call( elements, key ) ) {
				list.push( elements[ key ] );
			}
		}

		if ( clicks.length ) {
			data.c = clicks.slice( 0, 50 );
		}
		if ( list.length ) {
			data.e = list.slice( 0, 10 );
		}
		if ( final && ! viewSent ) {
			viewSent = true;
			data.v = 1;
			data.s = Math.max( maxDepth, depth() );
		}

		clicks = [];
		elements = {};
		elementCount = 0;

		if ( ! data.c && ! data.e && ! data.v ) {
			return;
		}

		var body = JSON.stringify( data );

		if ( nav.sendBeacon && nav.sendBeacon( c.u, body ) ) {
			return;
		}

		if ( w.fetch ) {
			w.fetch( c.u, { method: 'POST', body: body, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } } ).catch( function () {} );
		}
	}

	maxDepth = depth();
	w.addEventListener( 'scroll', onScroll, { passive: true } );
	d.addEventListener( 'click', onClick, { capture: true, passive: true } );
	d.addEventListener( 'visibilitychange', function () {
		if ( d.visibilityState === 'hidden' ) {
			send( true );
		}
	} );
	w.addEventListener( 'pagehide', function () {
		send( true );
	} );
} )( window, document );
