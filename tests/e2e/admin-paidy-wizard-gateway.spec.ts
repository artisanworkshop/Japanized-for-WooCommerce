/**
 * E2E tests: the Paidy wizard reads the gateway settings once (#405)
 *
 * The wizard fetched /wc/v3/payment_gateways/paidy on every render and each
 * answer rendered it again, so the request was sent for as long as the page
 * was open. Step 3 also read the gateway settings before they arrived when
 * /wp/v2/settings answered first, and WooCommerce's error boundary replaced
 * the page ("Oops, something went wrong").
 *
 * Both routes are answered here with route.fulfill(). Never let a write
 * through (route.continue() / route.fetch()): saving the onboarding settings
 * sends an application to the production intermediary. Applications are paused
 * by default (#454), so steps 0 and 1 are shown by showPaidyApplication(), in
 * the page only.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login, showPaidyApplication } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const WIZARD = `${ BASE_URL }/wp-admin/admin.php?page=wc-admin&path=%2Fpaidy-on-boarding`;
const SETTINGS = '/wp/v2/settings';
const GATEWAY = '/wc/v3/payment_gateways/paidy';

/**
 * How long a test waits for requests that should not come. The loop sent
 * one request per answer, so stubbed answers bring many more within this.
 */
const SETTLE_MS = 2_000;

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
 * The method of a request, as apiFetch sends a PUT or DELETE as a POST with a header.
 *
 * @param route Route.
 * @return The method.
 */
const methodOf = ( route: Route ) =>
	route.request().headers()[ 'x-http-method-override' ] ??
	route.request().method();

type Gateway = { enabled: boolean; environment: string };

/**
 * Answers the wizard's requests and counts the GETs of the gateway settings.
 *
 * @param page         Page.
 * @param step         Wizard step the onboarding settings answer with.
 * @param gateway      Gateway settings.
 * @param options      Options.
 * @param options.hold Hold the gateway GETs until `release()` is called.
 * @return The GET count, a release for held GETs, and the page errors.
 */
const answerWith = async (
	page: Page,
	step: number,
	gateway: Gateway,
	options: { hold?: boolean } = {}
) => {
	const counts = { gateway: 0 };
	const errors: string[] = [];
	let release: () => void = () => {};
	const held = new Promise< void >( ( resolve ) => {
		release = resolve;
	} );
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	await page.route( isRoute( GATEWAY ), async ( route: Route ) => {
		if ( methodOf( route ) !== 'GET' ) {
			await route.fulfill( {
				status: 500,
				json: { code: 'unexpected' },
			} );
			return;
		}
		counts.gateway++;
		if ( options.hold ) {
			await held;
		}
		await route.fulfill( {
			json: {
				id: 'paidy',
				enabled: gateway.enabled,
				settings: { environment: { value: gateway.environment } },
			},
		} );
	} );
	await page.route( isRoute( SETTINGS ), async ( route: Route ) => {
		if ( methodOf( route ) !== 'GET' ) {
			// Never route.continue() / route.fetch() here: the save sends the application.
			await route.fulfill( {
				status: 500,
				json: { code: 'unexpected' },
			} );
			return;
		}
		await route.fulfill( {
			json: {
				woocommerce_paidy_on_boarding_settings: { currentStep: step },
				paidy_application_id: 2 === step ? 'WC000000731' : '',
			},
		} );
	} );
	return { counts, release: () => release(), errors };
};

/**
 * Opens the wizard and waits until the onboarding settings were answered,
 * since every step shows step 0 until then.
 *
 * @param page Page.
 */
const openWizard = async ( page: Page ) => {
	const settingsAnswered = page.waitForResponse(
		( response ) =>
			isRoute( SETTINGS )( new URL( response.url() ) ) &&
			'GET' === response.request().method()
	);
	await page.goto( WIZARD );
	await settingsAnswered;
};

/**
 * Waits for requests that should not come.
 *
 * @param page Page.
 */
const settle = async ( page: Page ) => {
	// Nothing to wait for: the test checks that no more requests are sent.
	await page.waitForTimeout( SETTLE_MS );
};

const notEnabled: Gateway = { enabled: false, environment: '' };

const screens: {
	name: string;
	step: number;
	gateway: Gateway;
	marker: string;
	gets: number;
}[] = [
	{
		name: 'the introduction (step 0)',
		step: 0,
		gateway: notEnabled,
		marker: 'button.paidy-go-apply',
		gets: 1,
	},
	{
		name: 'the form (step 1)',
		step: 1,
		gateway: notEnabled,
		marker: 'button.paidy-save',
		gets: 1,
	},
	{
		name: 'under review (step 2)',
		step: 2,
		gateway: notEnabled,
		marker: '.paidy-completed-message',
		gets: 1,
	},
	{
		name: 'test payments enabled (step 3)',
		step: 3,
		gateway: { enabled: true, environment: 'sandbox' },
		marker: '.paidy-setting-sandbox-message',
		gets: 1,
	},
	{
		name: 'live (step 3)',
		step: 3,
		gateway: { enabled: true, environment: 'live' },
		marker: '.paidy-setting-completed-message',
		gets: 1,
	},
	{
		// The approved message and its test mode button read the gateway
		// settings once each, besides the page.
		name: 'approved, not enabled yet (step 3)',
		step: 3,
		gateway: notEnabled,
		marker: '.paidy-approved-message',
		gets: 3,
	},
	{
		name: 'rejected (step 99)',
		step: 99,
		gateway: notEnabled,
		marker: '.paidy-rejected-message',
		gets: 1,
	},
];

test.describe( 'Paidy wizard: gateway settings', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
		await showPaidyApplication( page );
	} );

	for ( const screen of screens ) {
		test( `reads them a fixed number of times on ${ screen.name }`, async ( {
			page,
		} ) => {
			const { counts, errors } = await answerWith(
				page,
				screen.step,
				screen.gateway
			);
			await openWizard( page );
			await expect( page.locator( screen.marker ).first() ).toBeVisible();

			await settle( page );

			expect( counts.gateway ).toBe( screen.gets );
			expect( errors ).toEqual( [] );
		} );
	}

	test( 'waits for them on step 3 when the onboarding settings answer first', async ( {
		page,
	} ) => {
		const { counts, release, errors } = await answerWith(
			page,
			3,
			{ enabled: true, environment: 'sandbox' },
			{ hold: true }
		);
		await openWizard( page );

		await expect( page.locator( '.components-spinner' ) ).toBeVisible();
		await expect( page.locator( '.paidy-approved-message' ) ).toHaveCount(
			0
		);
		release();

		await expect(
			page.locator( '.paidy-setting-sandbox-message' )
		).toBeVisible();
		await expect( page.locator( '.paidy-approved-message' ) ).toHaveCount(
			0
		);
		await settle( page );
		expect( counts.gateway ).toBe( 1 );
		expect( errors ).toEqual( [] );
	} );
} );
