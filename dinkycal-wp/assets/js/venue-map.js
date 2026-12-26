/*
 * DinkyCal WP: map of the venue form (ported from DinkyCal J!).
 *
 * Nothing is requested before the editor asks for it: the address is looked up only by the search button (or Enter),
 * never while typing, and tiles are only loaded once the map is opened. A click into the map sets the marker.
 * "Use as map picture" builds a JPEG from the tiles on screen; it is saved together with the venue.
 */
( function () {
	'use strict';

	var WIDE_VIEW = [ 51, 10 ];
	var WIDE_ZOOM = 5;
	var CLOSE_ZOOM = 15;

	function init( box, config ) {
		var texts = config.texts;
		var address = document.getElementById( 'dinkycal-venue-address' );
		var mapEl = box.querySelector( '[data-dinkycal-venue-map]' );
		var status = box.querySelector( '[data-dinkycal-venue-map-status]' );
		var results = box.querySelector( '[data-dinkycal-venue-map-results]' );
		var search = box.querySelector( '[data-dinkycal-venue-search-address]' );
		var open = box.querySelector( '[data-dinkycal-venue-open-map]' );
		var take = box.querySelector( '[data-dinkycal-venue-take]' );
		var preview = box.querySelector( '[data-dinkycal-venue-preview]' );
		var fields = {
			lat: box.querySelector( '[data-dinkycal-venue-lat]' ),
			lon: box.querySelector( '[data-dinkycal-venue-lon]' ),
			zoom: box.querySelector( '[data-dinkycal-venue-zoom]' ),
			picture: box.querySelector( '[data-dinkycal-venue-picture]' )
		};
		var map = null;
		var marker = null;

		if ( ! address || ! mapEl || ! window.L ) {
			return;
		}

		box.querySelector( '[data-dinkycal-venue-map-tools]' ).hidden = false;
		search.hidden = ! config.searchUrl;

		function say( message ) {
			status.textContent = message || '';
		}

		function position() {
			var lat = parseFloat( fields.lat.value || box.getAttribute( 'data-lat' ) );
			var lon = parseFloat( fields.lon.value || box.getAttribute( 'data-lon' ) );

			return isNaN( lat ) || isNaN( lon ) ? null : [ lat, lon ];
		}

		function store() {
			var point = marker.getLatLng();

			fields.lat.value = point.lat.toFixed( 6 );
			fields.lon.value = point.lng.toFixed( 6 );
			fields.zoom.value = map.getZoom();
			// A picture taken before no longer shows this position.
			fields.picture.value = '';
			take.disabled = false;
		}

		function place( point ) {
			if ( marker ) {
				marker.setLatLng( point );
				return;
			}

			marker = window.L.circleMarker( point, { radius: 9, weight: 3 } ).addTo( map );
		}

		function createMap() {
			var start = position();
			var zoom = parseInt( fields.zoom.value || box.getAttribute( 'data-zoom' ), 10 ) || CLOSE_ZOOM;

			if ( map ) {
				return;
			}

			mapEl.hidden = false;
			take.hidden = false;
			map = window.L.map( mapEl ).setView( start || WIDE_VIEW, start ? zoom : WIDE_ZOOM );
			window.L.tileLayer( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
				// Needed from the start: tiles loaded without it cannot be turned into a picture.
				crossOrigin: 'anonymous',
				attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
				maxZoom: 19
			} ).addTo( map );

			if ( start ) {
				place( start );
			}

			take.disabled = ! start;
			map.on( 'click', function ( event ) {
				// A marker set from the wide view would be too coarse: zoom in on it first.
				if ( map.getZoom() < 10 ) {
					map.setView( event.latlng, map.getZoom() + 4 );
					return;
				}

				place( event.latlng );
				store();
				say( '' );
			} );
		}

		function choose( result ) {
			var point = [ parseFloat( result.lat ), parseFloat( result.lon ) ];

			results.textContent = '';
			createMap();
			map.setView( point, CLOSE_ZOOM );
			place( point );
			store();
			say( texts.click );
		}

		function find() {
			var query = address.value.trim();

			if ( ! config.searchUrl || search.disabled || query.length < 3 ) {
				return;
			}

			// One request per second at most.
			search.disabled = true;
			window.setTimeout( function () {
				search.disabled = false;
			}, 1000 );
			results.textContent = '';
			say( '' );

			window.fetch( config.searchUrl + ( config.searchUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'format=json&limit=5&q=' + encodeURIComponent( query ) )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( found ) {
					if ( ! found.length ) {
						createMap();
						say( texts.notFound );
						return;
					}

					if ( 1 === found.length ) {
						choose( found[ 0 ] );
						return;
					}

					found.forEach( function ( result ) {
						var item = document.createElement( 'button' );

						item.type = 'button';
						item.className = 'button-link';
						// OpenStreetMap data anyone can edit: as text, never as HTML.
						item.textContent = result.display_name;
						item.addEventListener( 'click', function () {
							choose( result );
						} );
						results.appendChild( document.createElement( 'li' ) ).appendChild( item );
					} );
				} )
				.catch( function () {
					say( texts.failed );
				} );
		}

		// The view as it is on screen, with marker and credit, built from the tiles the browser is showing.
		function picture() {
			var canvas = document.createElement( 'canvas' );
			var context = canvas.getContext( '2d' );
			var frame = mapEl.getBoundingClientRect();
			var credit = '\u00a9 OpenStreetMap';
			var point;
			var width;

			if ( ! marker || ! map.getBounds().contains( marker.getLatLng() ) || mapEl.querySelector( 'img.leaflet-tile:not(.leaflet-tile-loaded)' ) ) {
				return null;
			}

			canvas.width = mapEl.clientWidth;
			canvas.height = mapEl.clientHeight;
			mapEl.querySelectorAll( 'img.leaflet-tile' ).forEach( function ( tile ) {
				var rect = tile.getBoundingClientRect();

				context.drawImage( tile, rect.left - frame.left - mapEl.clientLeft, rect.top - frame.top - mapEl.clientTop, rect.width, rect.height );
			} );

			point = map.latLngToContainerPoint( marker.getLatLng() );
			context.fillStyle = '#c0261f';
			context.strokeStyle = '#ffffff';
			context.lineWidth = 2;
			context.beginPath();
			context.moveTo( point.x, point.y );
			context.bezierCurveTo( point.x - 4, point.y - 12, point.x - 12, point.y - 18, point.x - 12, point.y - 26 );
			context.arc( point.x, point.y - 26, 12, Math.PI, 0 );
			context.bezierCurveTo( point.x + 12, point.y - 18, point.x + 4, point.y - 12, point.x, point.y );
			context.fill();
			context.stroke();
			context.fillStyle = '#ffffff';
			context.beginPath();
			context.arc( point.x, point.y - 26, 4, 0, 2 * Math.PI );
			context.fill();

			context.font = '12px sans-serif';
			width = context.measureText( credit ).width + 10;
			context.fillStyle = 'rgba(255, 255, 255, 0.85)';
			context.fillRect( canvas.width - width, canvas.height - 18, width, 18 );
			context.fillStyle = '#222222';
			context.fillText( credit, canvas.width - width + 5, canvas.height - 5 );

			return canvas.toDataURL( 'image/jpeg', 0.85 );
		}

		search.addEventListener( 'click', find );
		open.addEventListener( 'click', function () {
			createMap();
			say( texts.click );
		} );
		take.addEventListener( 'click', function () {
			var data = picture();

			if ( ! data ) {
				say( texts.notReady );
				return;
			}

			store();
			fields.picture.value = data;
			preview.src = data;
			preview.hidden = false;
			say( texts.taken );
		} );
		address.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key && config.searchUrl ) {
				event.preventDefault();
				find();
			}
		} );
		address.addEventListener( 'change', function () {
			if ( '' !== fields.lat.value ) {
				say( texts.check );
			} else if ( position() ) {
				say( texts.dropped );
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var box = document.querySelector( '[data-dinkycal-venue-mapbox]' );

		if ( box && window.dinkycalVenueMap ) {
			init( box, window.dinkycalVenueMap );
		}
	} );
}() );
