/**
 * Campaign parameters for links to the plugin author's sites.
 *
 * The same as JP4WC_Recommendations::url() in PHP: only the place and the
 * item go into them, never the site's URL, a store, user or version.
 *
 * @since 3.3.0
 *
 * @param {string} url      Page.
 * @param {string} campaign `utm_campaign`: the key of the item.
 * @param {string} content  `utm_content`: the place and the version of its text.
 * @return {string} The URL with the parameters.
 */
export const campaignUrl = ( url, campaign, content ) => {
	const link = new URL( url );
	link.searchParams.set( 'utm_source', 'jp4wc' );
	link.searchParams.set( 'utm_medium', 'plugin-admin' );
	link.searchParams.set( 'utm_campaign', campaign );
	link.searchParams.set( 'utm_content', content );
	return link.toString();
};
