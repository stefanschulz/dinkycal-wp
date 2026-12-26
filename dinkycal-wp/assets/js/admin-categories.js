/* DinkyCal WP - category screen: "Add New Category" button on the list, the add form as a page of its own. */
( function ( $ ) {
	'use strict';

	var config = window.dinkycalCategories;

	if ( ! config ) {
		return;
	}

	$( function () {
		var heading = $( '.wp-heading-inline' ).first();

		if ( 'add' === config.mode ) {
			// A normal request (then WordPress returns to the list) instead of the inline Ajax add of the list screen.
			$( '#submit' ).off( 'click' );
			// WordPress returns to the referer after saving: that is the list, not this page.
			$( '#addtag input[name="_wp_http_referer"]' ).val( config.listUrl.replace( window.location.origin, '' ) );
			heading.text( config.title );
			$( '<a class="dinkycal-cat-back"></a>' ).attr( 'href', config.listUrl ).text( config.back ).insertAfter( $( '.wp-header-end' ).first() );
			return;
		}

		$( '<a class="page-title-action"></a>' ).attr( 'href', config.addUrl ).text( config.title ).insertAfter( heading );

		// WordPress deletes a term in the background: reload, so that a warning about it is seen right away.
		$( document ).on( 'ajaxSuccess', function ( event, request, settings ) {
			if ( /(^|&)action=delete-tag(&|$)/.test( String( settings.data ) ) && '1' === $.trim( request.responseText ) ) {
				window.location.reload();
			}
		} );
	} );
}( jQuery ) );
