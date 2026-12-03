/**
 * The "Recommended" box at the top of the settings screen (3.3.0, #349).
 *
 * The server chooses the one item to show (JP4WC_Recommendations): a paid
 * plugin or service of the plugin's author that suits the store, chosen from
 * data on the site only. The texts are here, where the bundled translation is
 * used before a WordPress.org language pack.
 */
import { useState, useEffect } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

/**
 * Returns the texts of an item.
 *
 * @param {string} key Key of the item.
 * @return {Object|null} Texts, or null for a key this screen does not know.
 */
const itemTexts = ( key ) => {
	switch ( key ) {
		case 'pro':
			return {
				provider: __(
					'Paid plugin by Artisan Workshop LLC',
					'woocommerce-for-japan'
				),
				title: 'Japanized for WooCommerce PRO',
				text: __(
					'Add tiered cash on delivery fees, shipping data export for Yamato Transport B2, shipment tracking, postcode autofill in the Checkout block, scheduled plugin updates and more.',
					'woocommerce-for-japan'
				),
				button: __( 'View the PRO version', 'woocommerce-for-japan' ),
			};
		case 'omotegae':
			return {
				provider: __(
					'Paid service by Shinobiashi Inc.',
					'woocommerce-for-japan'
				),
				title: _x(
					'omotegae',
					'service name',
					'woocommerce-for-japan'
				),
				text: __(
					'Gives your store a new look while its products and orders stay as they are. Three design proposals are free.',
					'woocommerce-for-japan'
				),
				button: __( 'View omotegae', 'woocommerce-for-japan' ),
			};
		case 'ten':
			return {
				provider: __(
					'Paid plugin by Shinobiashi Inc.',
					'woocommerce-for-japan'
				),
				title: 'Token Expiry Notifier',
				text: __(
					'Emails customers before the credit cards they saved expire, so that fewer subscription renewal payments fail.',
					'woocommerce-for-japan'
				),
				button: _x(
					'View details',
					'recommended item button',
					'woocommerce-for-japan'
				),
			};
		case 'docs':
			return {
				provider: __(
					'Paid plugin by Artisan Workshop LLC',
					'woocommerce-for-japan'
				),
				title: 'Japanized Documents for PDF Invoices & Packing Slips',
				text: __(
					'Puts the invoices and packing slips of PDF Invoices & Packing Slips in Japanese formats, and adds what the qualified invoice system requires (registration number, consumption tax by rate) and receipts.',
					'woocommerce-for-japan'
				),
				button: _x(
					'View details',
					'recommended item button',
					'woocommerce-for-japan'
				),
			};
		case 'consult':
			return {
				provider: __(
					'Paid service by Shinobiashi Inc.',
					'woocommerce-for-japan'
				),
				title: __(
					'Help with building, customizing and maintaining your store',
					'woocommerce-for-japan'
				),
				text: __(
					'Talk to us about custom features, moving from another cart, a review of speed and security, and maintenance after launch.',
					'woocommerce-for-japan'
				),
				button: _x(
					'Consult us',
					'recommended item button',
					'woocommerce-for-japan'
				),
			};
		default:
			return null;
	}
};

const Recommendation = () => {
	const [ recommendation, setRecommendation ] = useState( null );

	useEffect( () => {
		let active = true;
		apiFetch( { path: '/jp4wc/v1/recommendations' } )
			.then( ( response ) => {
				if ( active ) {
					setRecommendation( response?.recommendation ?? null );
				}
			} )
			// Nothing to show when it cannot be read.
			.catch( () => {} );
		return () => {
			active = false;
		};
	}, [] );

	const texts = recommendation ? itemTexts( recommendation.key ) : null;
	if (
		! texts ||
		typeof recommendation.url !== 'string' ||
		! recommendation.url.startsWith( 'https://' )
	) {
		return null;
	}

	const dismiss = () => {
		setRecommendation( null );
		apiFetch( {
			path: '/jp4wc/v1/recommendations/dismiss',
			method: 'POST',
			data: { key: recommendation.key },
		} )
			// The box comes back on the next visit when this fails.
			.catch( () => {} );
	};

	const label = _x(
		'Recommended',
		'settings screen box',
		'woocommerce-for-japan'
	);

	return (
		<section className="jp4wc-recommendation" aria-label={ label }>
			<div className="jp4wc-recommendation__content">
				<p className="jp4wc-recommendation__meta">
					<span className="jp4wc-recommendation__label">
						{ label }
					</span>
					<span className="jp4wc-recommendation__provider">
						{ texts.provider }
					</span>
				</p>
				<h2 className="jp4wc-recommendation__title">{ texts.title }</h2>
				<p className="jp4wc-recommendation__text">{ texts.text }</p>
				<Button
					variant="secondary"
					href={ recommendation.url }
					target="_blank"
					rel="noopener noreferrer"
				>
					{ texts.button }
				</Button>
			</div>
			<Button
				className="jp4wc-recommendation__dismiss"
				icon="no-alt"
				label={ __(
					'Dismiss this recommendation',
					'woocommerce-for-japan'
				) }
				onClick={ dismiss }
			/>
		</section>
	);
};

export default Recommendation;
