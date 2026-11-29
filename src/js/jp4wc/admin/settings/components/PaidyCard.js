/**
 * The "Apply for Paidy" card of the Payment tab (3.3.0, #350).
 *
 * The server tells whether it shows (JP4WC_Paidy_Card): Paidy is off, the
 * store sells in yen and has not applied, and the card was not closed for
 * good. Since 3.3.0 the Paidy wizard opens by itself only once, after the
 * first install; this card takes over from there.
 */
import { useState, useEffect } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

const PaidyCard = () => {
	const [ show, setShow ] = useState( false );

	useEffect( () => {
		let active = true;
		apiFetch( { path: '/jp4wc/v1/paidy-card' } )
			.then( ( response ) => {
				if ( active ) {
					setShow( response?.show === true );
				}
			} )
			// Nothing to show when it cannot be read.
			.catch( () => {} );
		return () => {
			active = false;
		};
	}, [] );

	if ( ! show ) {
		return null;
	}

	const dismiss = ( choice ) => {
		setShow( false );
		apiFetch( {
			path: '/jp4wc/v1/paidy-card/dismiss',
			method: 'POST',
			data: { choice },
		} )
			// The card comes back on the next visit when this fails.
			.catch( () => {} );
	};

	const wizardUrl =
		( window.jp4wcSettings?.adminUrl || '/wp-admin/' ) +
		'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding';
	const title = __( 'Offer Paidy at checkout', 'woocommerce-for-japan' );

	return (
		<section className="jp4wc-paidy-card" aria-label={ title }>
			<h2 className="jp4wc-paidy-card__title">{ title }</h2>
			<p className="jp4wc-paidy-card__text">
				{ __(
					'With Paidy, customers pay for their purchases together the following month, using only an email address and a mobile phone number. You can apply and set it up from this plugin.',
					'woocommerce-for-japan'
				) }
			</p>
			<div className="jp4wc-paidy-card__actions">
				<Button variant="primary" href={ wizardUrl }>
					{ __( 'Apply for Paidy', 'woocommerce-for-japan' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ () => dismiss( 'later' ) }
				>
					{ _x( 'Later', 'Paidy card', 'woocommerce-for-japan' ) }
				</Button>
				<Button variant="tertiary" onClick={ () => dismiss( 'never' ) }>
					{ _x(
						"Don't show again",
						'Paidy card',
						'woocommerce-for-japan'
					) }
				</Button>
			</div>
		</section>
	);
};

export default PaidyCard;
