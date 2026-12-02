/**
 * One-line pointers to a paid plugin or service on the Security tab (3.4.0, #352).
 *
 * They follow the way to fix a failed check yourself: the scheduled updates
 * of JP4WC PRO beside the automatic updates check (V-04), and the maintenance
 * service at the bottom of the tab. The server says which ones the user may
 * see (`suggestions` of GET /jp4wc/v1/security/findings,
 * JP4WC_Recommendations::security_tab()); the tab shows them only while a
 * check run on this site failed. They never go into the free check of
 * wc.artws.info (SecurityScan), whose terms keep its data and reports out of
 * sales and advertising, and the texts are fixed, with nothing about the
 * store in them. Showing one sends nothing; its link carries only the
 * campaign parameters of campaignUrl().
 */
import { __ } from '@wordpress/i18n';
import { campaignUrl } from './campaign-url';

/**
 * Returns the texts and the link of a suggestion.
 *
 * @param {string} item Key of the suggestion, also its `utm_campaign`.
 * @return {Object|null} Texts and link, or null for a key this screen does not know.
 */
const suggestionTexts = ( item ) => {
	switch ( item ) {
		case 'pro':
			return {
				provider: __(
					'Paid plugin by Artisan Workshop LLC',
					'woocommerce-for-japan'
				),
				text: __(
					'To leave updates to a tool: the scheduled updates of Japanized for WooCommerce PRO update the plugins and themes you choose together on a set day and time.',
					'woocommerce-for-japan'
				),
				link: __( 'View the PRO version', 'woocommerce-for-japan' ),
				url: campaignUrl(
					'https://wc4jp-pro.work/product/jp4wc-pro/',
					'pro',
					'security-v04-v1'
				),
			};
		case 'security':
			return {
				provider: __(
					'Paid service by Artisan Workshop LLC',
					'woocommerce-for-japan'
				),
				text: __(
					'To leave these measures to someone: Security for WooCommerce is a maintenance service that takes care of updates, protection against login attacks and protection against malware for you.',
					'woocommerce-for-japan'
				),
				link: __( 'View the service', 'woocommerce-for-japan' ),
				url: campaignUrl(
					'https://wc4jp-pro.work/product/security-for-woocommerce/',
					'security',
					'security-bottom-v1'
				),
			};
		default:
			return null;
	}
};

/**
 * A suggestion: who offers it and that it is paid, one sentence and a link.
 *
 * @param {Object} props      Props.
 * @param {string} props.item Key of the suggestion.
 * @return {Element|null} Element, or null for an unknown key.
 */
const SecuritySuggestion = ( { item } ) => {
	const texts = suggestionTexts( item );
	if ( ! texts ) {
		return null;
	}
	return (
		<p className={ `jp4wc-security-suggestion is-${ item }` }>
			<span className="jp4wc-security-suggestion__provider">
				{ texts.provider }
			</span>{ ' ' }
			{ texts.text }{ ' ' }
			<a href={ texts.url } target="_blank" rel="noopener noreferrer">
				{ texts.link }
			</a>
		</p>
	);
};

export default SecuritySuggestion;
