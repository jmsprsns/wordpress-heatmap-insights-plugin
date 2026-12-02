/**
 * WHIP viewer overlay: draws one page's heatmap over the page itself, inside
 * the admin viewer's frame (Content Powered > WHIP Heatmaps > View heatmap).
 *
 * Clicks: each spot is a soft blob whose strength follows its click count,
 * coloured blue (few) to red (many), over a light wash so the colours read.
 * Scroll: horizontal bands coloured by the share of visitors who scrolled at
 * least that far, with lines at 75%, 50% and 25%.
 *
 * Links on the page are paused, so a click doesn't leave the heatmap.
 * window.whipHighlight( path ) outlines an element (the viewer's "Most
 * clicked" list calls it). whipOverlay comes from PHP (WHIP_Tracker).
 */
( function ( w, d ) {
	'use strict';

	var cfg = w.whipOverlay;

	if ( ! cfg || ! w.fetch ) {
		return;
	}

	var MAX_HEIGHT = 30000;
	var MAX_PIXELS = 14000000;
	var RADIUS = 24;
	var data = null;
	var layer = null;
	var legend = null;
	var marker = null;
	var timer = 0;

	function el( tag, className, text ) {
		var node = d.createElement( tag );

		node.className = className;
		if ( text ) {
			node.textContent = text;
		}

		return node;
	}

	function pageSize() {
		var root = d.documentElement;

		return {
			width: root.clientWidth,
			height: Math.min( MAX_HEIGHT, Math.max( root.scrollHeight, d.body.scrollHeight ) ),
		};
	}

	// 256 colours from blue (cold) through cyan, green and yellow to red (hot).
	function palette() {
		var canvas = d.createElement( 'canvas' );
		var ctx = canvas.getContext( '2d' );
		var grad = ctx.createLinearGradient( 0, 0, 256, 0 );

		canvas.width = 256;
		canvas.height = 1;
		grad.addColorStop( 0, '#2563eb' );
		grad.addColorStop( 0.3, '#06b6d4' );
		grad.addColorStop( 0.5, '#22c55e' );
		grad.addColorStop( 0.7, '#facc15' );
		grad.addColorStop( 1, '#dc2626' );
		ctx.fillStyle = grad;
		ctx.fillRect( 0, 0, 256, 1 );

		return ctx.getImageData( 0, 0, 256, 1 ).data;
	}

	function drawClicks( ctx, size, scale ) {
		var spots = data.spots;
		var max = 1;
		var i;

		for ( i = 0; i < spots.length; i++ ) {
			max = Math.max( max, spots[ i ][ 2 ] );
		}

		// Strength per spot: square root, so one busy button doesn't wash out the rest.
		var r = RADIUS * scale;
		var centre = size.width / 2;

		for ( i = 0; i < spots.length; i++ ) {
			var x = ( centre + spots[ i ][ 0 ] ) * scale;
			var y = spots[ i ][ 1 ] * scale;
			var g = ctx.createRadialGradient( x, y, 0, x, y, r );

			g.addColorStop( 0, 'rgba(0,0,0,' + Math.min( 1, 0.12 + 0.88 * Math.sqrt( spots[ i ][ 2 ] / max ) ) + ')' );
			g.addColorStop( 1, 'rgba(0,0,0,0)' );
			ctx.fillStyle = g;
			ctx.fillRect( x - r, y - r, r * 2, r * 2 );
		}

		// Colour the accumulated strength.
		var image = ctx.getImageData( 0, 0, ctx.canvas.width, ctx.canvas.height );
		var px = image.data;
		var colours = palette();

		for ( i = 3; i < px.length; i += 4 ) {
			var a = px[ i ];

			if ( ! a ) {
				continue;
			}

			px[ i - 3 ] = colours[ a * 4 ];
			px[ i - 2 ] = colours[ a * 4 + 1 ];
			px[ i - 1 ] = colours[ a * 4 + 2 ];
			px[ i ] = Math.min( 235, 60 + a );
		}

		ctx.putImageData( image, 0, 0 );
	}

	function drawScroll( ctx, size, scale ) {
		var total = 0;
		var reached = [];
		var i;

		for ( i = 0; i < data.scroll.length; i++ ) {
			total += data.scroll[ i ][ 1 ];
		}

		if ( ! total ) {
			return;
		}

		// Share of views whose deepest point was at least each 5% step.
		for ( var step = 0; step <= 100; step += 5 ) {
			var n = 0;

			for ( i = 0; i < data.scroll.length; i++ ) {
				if ( data.scroll[ i ][ 0 ] >= step ) {
					n += data.scroll[ i ][ 1 ];
				}
			}
			reached.push( n / total );
		}

		var colours = palette();

		for ( i = 1; i < reached.length; i++ ) {
			var top = ( ( i - 1 ) / 20 ) * size.height * scale;
			var bottom = ( i / 20 ) * size.height * scale;
			var c = Math.round( reached[ i ] * 255 ) * 4;

			ctx.fillStyle = 'rgba(' + colours[ c ] + ',' + colours[ c + 1 ] + ',' + colours[ c + 2 ] + ',0.42)';
			ctx.fillRect( 0, top, size.width * scale, bottom - top );
		}

		// Lines where 75%, 50% and 25% of visitors stopped scrolling.
		[ 0.75, 0.5, 0.25 ].forEach( function ( share ) {
			for ( var k = 1; k < reached.length; k++ ) {
				if ( reached[ k ] < share ) {
					var y = ( ( k - 1 ) / 20 ) * size.height;
					var line = el( 'div', 'whip-line' );
					var tag = el( 'span', 'whip-line-tag', cfg.i18n.reached.replace( '%s', Math.round( share * 100 ) + '%' ) );

					line.style.top = y + 'px';
					line.appendChild( tag );
					layer.appendChild( line );
					return;
				}
			}
		} );
	}

	function draw() {
		if ( ! data ) {
			return;
		}

		var size = pageSize();
		var scale = Math.min( 1, Math.sqrt( MAX_PIXELS / Math.max( 1, size.width * size.height ) ) );

		if ( layer ) {
			layer.remove();
		}

		layer = el( 'div', 'whip-layer' + ( cfg.mode === 'clicks' ? ' is-clicks' : '' ) );
		layer.style.width = size.width + 'px';
		layer.style.height = size.height + 'px';

		var canvas = d.createElement( 'canvas' );

		canvas.className = 'whip-canvas';
		canvas.width = Math.round( size.width * scale );
		canvas.height = Math.round( size.height * scale );
		layer.appendChild( canvas );
		d.body.appendChild( layer );

		var ctx = canvas.getContext( '2d' );

		if ( cfg.mode === 'scroll' ) {
			drawScroll( ctx, size, scale );
		} else {
			drawClicks( ctx, size, scale );
		}

		var empty = cfg.mode === 'scroll' ? ! data.scroll.length : ! data.spots.length;

		legend.querySelector( '.whip-legend-empty' ).hidden = ! empty;
	}

	function buildLegend() {
		legend = el( 'div', 'whip-legend' );

		var title = el( 'strong', '', cfg.mode === 'scroll' ? cfg.i18n.scroll : cfg.i18n.clicks );
		var scale = el( 'span', 'whip-legend-scale' );

		scale.appendChild( el( 'span', '', cfg.i18n.few ) );
		scale.appendChild( el( 'span', 'whip-legend-bar' ) );
		scale.appendChild( el( 'span', '', cfg.i18n.many ) );
		legend.appendChild( title );
		legend.appendChild( scale );

		var empty = el( 'span', 'whip-legend-empty', cfg.i18n.none );

		empty.hidden = true;
		legend.appendChild( empty );
		legend.appendChild( el( 'span', 'whip-legend-note', cfg.i18n.paused ) );
		d.body.appendChild( legend );
	}

	function redrawSoon() {
		w.clearTimeout( timer );
		timer = w.setTimeout( draw, 250 );
	}

	// Outline an element from the "Most clicked" list (CSS path), or clear with ''.
	w.whipHighlight = function ( selector ) {
		var target = null;

		if ( marker ) {
			marker.remove();
			marker = null;
		}

		try {
			target = selector ? d.querySelector( selector ) : null;
		} catch ( e ) {
			target = null;
		}

		if ( ! target ) {
			return false;
		}

		var r = target.getBoundingClientRect();

		marker = el( 'div', 'whip-marker' );
		marker.style.left = r.left + w.pageXOffset - 4 + 'px';
		marker.style.top = r.top + w.pageYOffset - 4 + 'px';
		marker.style.width = r.width + 8 + 'px';
		marker.style.height = r.height + 8 + 'px';
		d.body.appendChild( marker );

		// Scroll this page only (scrollIntoView would scroll the admin page around the frame too).
		w.scrollTo( { top: Math.max( 0, r.top + w.pageYOffset - ( w.innerHeight - r.height ) / 2 ), behavior: 'smooth' } );

		return true;
	};

	// Links and forms stay put, so a click doesn't leave the heatmap.
	d.addEventListener( 'click', function ( event ) {
		if ( event.target.closest && event.target.closest( 'a[href], button, input[type="submit"]' ) ) {
			event.preventDefault();
		}
	}, true );
	d.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
	}, true );

	buildLegend();

	var url = cfg.url + ( cfg.url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'device=' + cfg.device + '&days=' + cfg.days;

	w.fetch( url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
		.then( function ( response ) {
			return response.ok ? response.json() : null;
		} )
		.then( function ( json ) {
			data = json && json.spots ? json : { spots: [], scroll: [] };

			if ( d.readyState === 'complete' ) {
				draw();
			} else {
				w.addEventListener( 'load', draw );
			}
		} );

	w.addEventListener( 'resize', redrawSoon );
	w.setTimeout( redrawSoon, 1500 );
} )( window, document );
