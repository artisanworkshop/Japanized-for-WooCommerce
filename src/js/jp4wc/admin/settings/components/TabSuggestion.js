/**
 * One-line pointers to JP4WC PRO on the Payment and Shipment tabs (3.4.0, #353).
 *
 * They follow the settings of a feature the store uses: the tiered COD fees
 * after the COD fee settings, and the Yamato Transport B2 Cloud export and
 * the tracking numbers after the delivery date and time settings. The server
 * says which ones the user may see (GET /jp4wc/v1/recommendations/tabs,
 * JP4WC_Recommendations::settings_tabs()), from the saved settings, and the
 * settings screen reads it again after each save. The texts are fixed, with
 * nothing about the store in them. Showing one sends nothing; its link
 * carries only the campaign parameters of campaignUrl().
 */
import { __ } from '@wordpress/i18n';
import { campaignUrl } from './campaign-url';

const PRO_URL = 'https://wc4jp-pro.work/product/jp4wc-pro/';

/**
 * Returns the text and the `utm_content` of a line.
 *
 * @param {string} item Tab of the line.
 * @return {Object|null} Text and place, or null for a tab without a line.
 */
const lineTexts = ( item ) => {
	switch ( item ) {
		case 'payment':
			return {
				text: __(
					'To change the COD fee in tiers by order amount, you can use the tiered fees of Japanized for WooCommerce PRO.',
					'woocommerce-for-japan'
				),
				place: 'payment-cod-v1',
			};
		case 'shipment':
			return {
				text: __(
					'Japanized for WooCommerce PRO adds shipping data export for Yamato Transport B2 Cloud and tracking numbers for your customers.',
					'woocommerce-for-japan'
				),
				place: 'shipment-tab-v1',
			};
		default:
			return null;
	}
};

/**
 * A line: who offers it and that it is paid, one sentence and a link.
 *
 * @param {Object} props      Props.
 * @param {string} props.item Tab of the line: payment or shipment.
 * @return {Element|null} Element, or null for a tab without a line.
 */
const TabSuggestion = ( { item } ) => {
	const texts = lineTexts( item );
	if ( ! texts ) {
		return null;
	}
	return (
		<p className={ `jp4wc-tab-suggestion is-${ item }` }>
			<span className="jp4wc-tab-suggestion__provider">
				{ __(
					'Paid plugin by Artisan Workshop LLC',
					'woocommerce-for-japan'
				) }
			</span>{ ' ' }
			{ texts.text }{ ' ' }
			<a
				href={ campaignUrl( PRO_URL, 'pro', texts.place ) }
				target="_blank"
				rel="noopener noreferrer"
			>
				{ __( 'View the PRO version', 'woocommerce-for-japan' ) }
			</a>
		</p>
	);
};

export default TabSuggestion;
