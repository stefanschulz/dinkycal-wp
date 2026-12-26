/*
 * DinkyCal WP: click-to-load venue map.
 *
 * Nothing is requested before the visitor clicks "Show map". Then the plugin's own copy of Leaflet is loaded and the
 * tiles come from tile.openstreetmap.org. Without a stored position of the venue, the address is looked up once at
 * Nominatim (OpenStreetMap).
 */
( function () {
	'use strict';

	function load( box ) {
		var button = box.querySelector( '[data-dinkycal-map-load]' );
		var canvas = box.querySelector( '[data-dinkycal-map-canvas]' );
		var status = box.querySelector( '[data-dinkycal-map-status]' );

		if ( ! button || ! canvas || ! status ) {
			return;
		}

		button.addEventListener( 'click', function () {
			button.disabled = true;
			status.textContent = box.getAttribute( 'data-loading' );

			var css = document.createElement( 'link' );
			css.rel = 'stylesheet';
			css.href = box.getAttribute( 'data-leaflet-css' );
			document.head.appendChild( css );

			var script = document.createElement( 'script' );
			script.src = box.getAttribute( 'data-leaflet-js' );
			script.onload = function () {
				locate( box, canvas, status, button );
			};
			script.onerror = function () {
				fail( box, status, button );
			};
			document.head.appendChild( script );
		} );
	}

	function fail( box, status, button ) {
		status.textContent = box.getAttribute( 'data-failed' );
		button.disabled = false;
	}

	function show( box, canvas, status, button, point, zoom ) {
		var map;

		canvas.hidden = false;
		status.textContent = '';
		button.hidden = true;
		map = window.L.map( canvas ).setView( point, zoom );
		window.L.tileLayer( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19,
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
		} ).addTo( map );
		window.L.circleMarker( point, { radius: 9, weight: 3 } ).addTo( map );
	}

	function locate( box, canvas, status, button ) {
		var lat = parseFloat( box.getAttribute( 'data-lat' ) );
		var lon = parseFloat( box.getAttribute( 'data-lon' ) );
		var zoom = parseInt( box.getAttribute( 'data-zoom' ), 10 );

		if ( ! isNaN( lat ) && ! isNaN( lon ) && window.L ) {
			show( box, canvas, status, button, [ lat, lon ], isNaN( zoom ) ? 15 : zoom );
			return;
		}

		var url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&q=' + encodeURIComponent( box.getAttribute( 'data-query' ) );
		var request = new XMLHttpRequest();

		request.open( 'GET', url );
		request.onload = function () {
			var results;

			try {
				results = JSON.parse( request.responseText );
			} catch ( e ) {
				results = [];
			}

			if ( ! results.length || ! window.L ) {
				fail( box, status, button );
				return;
			}

			show( box, canvas, status, button, [ parseFloat( results[ 0 ].lat ), parseFloat( results[ 0 ].lon ) ], 15 );
		};
		request.onerror = function () {
			fail( box, status, button );
		};
		request.send();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var boxes = document.querySelectorAll( '[data-dinkycal-map]' );

		for ( var i = 0; i < boxes.length; i++ ) {
			load( boxes[ i ] );
		}
	} );
}() );
