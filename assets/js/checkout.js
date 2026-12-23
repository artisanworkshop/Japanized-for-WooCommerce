( function ( $ ) {
	'use strict';

	$( 'body' ).on( 'change', 'input[name="payment_method"]', function () {
		$( 'body' ).trigger( 'update_checkout' );
	} );

	// A method that WooCommerce selects itself, in place of one that is no longer
	// offered, comes without a change event: the totals still belong to the old one.
	$( document.body ).on( 'payment_method_selected', function () {
		$( document.body ).trigger( 'update_checkout' );
	} );
} )( jQuery );
