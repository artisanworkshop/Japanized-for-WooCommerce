( function ( $ ) {
	'use strict';

	$( 'body' ).on( 'change', 'input[name="payment_method"]', function () {
		$( 'body' ).trigger( 'update_checkout' );
	} );

	// A method that WooCommerce selects itself, in place of one that is no longer
	// offered, comes without a change event: the totals still belong to the old
	// one. Update them again, twice at most in a row: the fee of a method can take
	// the total past the limit of that method, whose removal brings it back.
	let selected = false;
	let updates = 0;

	$( document.body )
		.on( 'payment_method_selected', function () {
			selected = true;
		} )
		.on( 'update_checkout', function () {
			selected = false;
		} )
		.on( 'updated_checkout', function () {
			if ( ! selected || updates >= 2 ) {
				selected = false;
				updates = 0;
				return;
			}
			updates++;
			// WooCommerce gives the focus back to this element after the update.
			$( document.body ).trigger( 'update_checkout', {
				update_shipping_method: true,
				current_target: $(
					'input[name^="shipping_method"]:focus'
				)[ 0 ],
			} );
		} );
} )( jQuery );
