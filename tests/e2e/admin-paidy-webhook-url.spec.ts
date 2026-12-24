/**
 * E2E tests: the approved display shows the webhook URL of the store (#443)
 *
 * The Paidy settings screen and the wizard show the same display once Paidy
 * has approved the application (step 3). It asks the store to register the
 * webhook URL at Paidy, but joined two addresses into /wp-json//wp-json/…,
 * which is a 404.
 *
 * GET /wp/v2/settings is answered with step 3 here. Never let a write of it
 * through (route.continue() / route.fetch()): saving the onboarding settings
 * can send an application to the production intermediary. The buttons of this
 * display turn Paidy on, so writes of the gateway are stopped too.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const PAIDY_SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=wc-settings&tab=checkout&section=paidy`;
const WIZARD = `${ BASE_URL }/wp-admin/admin.php?page=wc-admin&path=%2Fpaidy-on-boarding`;
// The tests site uses pretty permalinks; the unit tests cover the other forms.
const WEBHOOK_URL = `${ BASE_URL }/wp-json/paidy/v1/order/`;
const SETTINGS = '/wp/v2/settings';
const GATEWAY = '/wc/v3/payment_gateways/paidy';

/**
 * Tells whether a request URL is for a REST route, with or without pretty permalinks.
 *
 * @param route REST route.
 * @return The matcher.
 */
const isRoute = ( route: string ) => ( url: URL ) =>
	( url.searchParams.get( 'rest_route' ) ??
		decodeURIComponent( url.pathname ).replace( /^.*\/wp-json/, '' ) ) ===
	route;

/**
 * Answers the reads of a route and stops every write.
 *
 * @param page  Page.
 * @param route REST route.
 * @param json  Answer to a GET.
 */
const answerReads = ( page: Page, route: string, json: object ) =>
	page.route( isRoute( route ), async ( request: Route ) => {
		const method =
			request.request().headers()[ 'x-http-method-override' ] ??
			request.request().method();
		if ( method !== 'GET' ) {
			await request.abort();
			return;
		}
		await request.fulfill( { json } );
	} );

test.describe( 'Paidy approved: webhook URL', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
		await answerReads( page, SETTINGS, {
			woocommerce_paidy_on_boarding_settings: { currentStep: 3 },
		} );
		// The approval leaves the environment empty until a button is clicked.
		await answerReads( page, GATEWAY, {
			id: 'paidy',
			enabled: false,
			settings: { environment: { value: '' } },
		} );
	} );

	for ( const [ screen, url ] of [
		[ 'the Paidy settings screen', PAIDY_SETTINGS ],
		[ 'the wizard', WIZARD ],
	] ) {
		test( `${ screen } shows the URL that reaches the webhook`, async ( {
			page,
		} ) => {
			await page.goto( url );
			const shown = page.locator(
				'.paidy-approved-message .paidy-webhook-url'
			);
			await expect( shown ).toHaveText( WEBHOOK_URL );

			// The webhook refuses a request that is not from Paidy; a wrong
			// address answers 404 rest_no_route.
			const response = await page.request.post(
				( await shown.innerText() ).trim(),
				{ data: {} }
			);
			expect( response.status() ).toBe( 403 );
			expect( ( await response.json() ).code ).toBe(
				'paidy_unauthorized'
			);
		} );
	}
} );
