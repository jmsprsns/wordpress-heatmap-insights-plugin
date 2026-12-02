/**
 * Content Powered > Post and Page Notes page behaviour. Only loaded on that page.
 *
 * Tabs (the page comes back to the same tab after saving) and the reply
 * email switch, which shows or hides who gets emails and the example.
 */

( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.querySelector( '.whip-form' );

		initViewer();
		initClear();

		if ( ! form ) {
			return;
		}

		initTabs( form );
		initMasters();
	} );

	// The device's width, scaled down to fit the box when it's wider.
	function initViewer() {
		var box = document.querySelector( '[data-whip-frame-box]' );
		var frame = document.querySelector( '[data-whip-frame]' );

		if ( ! box || ! frame ) {
			return;
		}

		var width = parseInt( box.getAttribute( 'data-width' ), 10 ) || 1366;

		function fit() {
			var room = box.parentElement.clientWidth;
			var scale = Math.min( 1, room / width );

			box.style.width = Math.min( room, width ) + 'px';
			frame.style.width = width + 'px';
			frame.style.height = box.clientHeight / scale + 'px';
			frame.style.transform = 'scale(' + scale + ')';
		}

		fit();
		window.addEventListener( 'resize', fit );

		document.querySelectorAll( '[data-whip-path]' ).forEach( function ( row ) {
			function show() {
				var win = frame.contentWindow;

				document.querySelectorAll( '[data-whip-path].is-active' ).forEach( function ( other ) {
					other.classList.remove( 'is-active' );
				} );
				row.classList.add( 'is-active' );

				if ( win && typeof win.whipHighlight === 'function' ) {
					win.whipHighlight( row.getAttribute( 'data-whip-path' ) );
				}
			}

			row.addEventListener( 'click', show );
			row.addEventListener( 'keydown', function ( event ) {
				if ( event.key === 'Enter' || event.key === ' ' ) {
					event.preventDefault();
					show();
				}
			} );
		} );
	}

	function initClear() {
		var link = document.querySelector( '[data-whip-clear]' );

		if ( link && window.whipAdmin ) {
			link.addEventListener( 'click', function ( event ) {
				if ( ! window.confirm( window.whipAdmin.clearConfirm ) ) {
					event.preventDefault();
				}
			} );
		}
	}

	function initTabs( form ) {
		var tabs = document.querySelectorAll( '[data-whip-tab]' );
		var panels = document.querySelectorAll( '[data-whip-panel]' );
		var referer = form.querySelector( 'input[name="_wp_http_referer"]' );
		var refererBase = referer ? referer.value.split( '#' )[ 0 ] : '';

		function show( id ) {
			var found = false;

			tabs.forEach( function ( tab ) {
				var active = tab.getAttribute( 'data-whip-tab' ) === id;

				found = found || active;
				tab.classList.toggle( 'is-active', active );
				tab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			} );

			if ( ! found && tabs.length ) {
				show( tabs[ 0 ].getAttribute( 'data-whip-tab' ) );
				return;
			}

			panels.forEach( function ( panel ) {
				panel.hidden = panel.getAttribute( 'data-whip-panel' ) !== id;
			} );

			// Come back to this tab after saving.
			if ( referer ) {
				referer.value = refererBase + '#' + id;
			}
		}

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function ( event ) {
				var id = tab.getAttribute( 'data-whip-tab' );

				event.preventDefault();
				show( id );
				history.replaceState( null, '', '#' + id );
			} );
		} );

		window.addEventListener( 'hashchange', function () {
			show( window.location.hash.replace( '#', '' ) );
		} );

		show( window.location.hash.replace( '#', '' ) );
	}

	function initMasters() {
		document.querySelectorAll( '[data-whip-master]' ).forEach( function ( input ) {
			var box = input.closest( '.inside' );
			var body = box ? box.querySelector( '[data-whip-body]' ) : null;
			var off = box ? box.querySelector( '[data-whip-off]' ) : null;

			function sync() {
				if ( body ) {
					body.hidden = ! input.checked;
				}

				if ( off ) {
					off.hidden = input.checked;
				}
			}

			input.addEventListener( 'change', sync );
			sync();
		} );
	}
} )();
