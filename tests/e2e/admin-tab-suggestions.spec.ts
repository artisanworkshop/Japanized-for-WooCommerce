/**
 * E2E tests: the one-line pointers to JP4WC PRO on the Payment and Shipment
 * tabs and the postal code notice of the General tab (#353)
 *
 * The server decides which lines a user may see
 * (JP4WC_Recommendations::settings_tabs(), covered by PHPUnit: the
 * capability, the admin in Japanese, "Hide recommendations", JP4WC PRO, cash
 * on delivery and the delivery settings), so its answer is replaced by
 * page.route(). The settings route keeps what is "saved" in the test, so the
 * tests site's settings stay as they are, and the stub of the tabs route
 * applies the server's rule to those saved settings.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings`;
const SETTINGS_ROUTE = '/jp4wc/v1/settings';
const TABS_ROUTE = '/jp4wc/v1/recommendations/tabs';
const BOX_ROUTE = '/jp4wc/v1/recommendations';

const PRO = 'https://wc4jp-pro.work/product/jp4wc-pro/';
const proUrl = ( content: string ) =>
	`${ PRO }?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=pro&utm_content=${ content }`;

type Tabs = { general: boolean; shipment: boolean; payment: boolean };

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
 * Waits for two animation frames: React renders the answer by then.
 *
 * @param page Page.
 */
const settle = ( page: Page ) =>
	page.evaluate(
		() =>
			new Promise( ( resolve ) =>
				requestAnimationFrame( () => requestAnimationFrame( resolve ) )
			)
	);

/**
 * Stubs the settings screen's routes.
 *
 * The settings route answers the tests site's settings with `saved` on top
 * and keeps what is posted instead of saving it. The tabs route answers
 * `answer` when given; otherwise it applies the server's rule to the saved
 * settings: JP4WC PRO inactive (`pro`) for every line, and for the
 * Shipment and Payment lines also "Hide recommendations" off and the
 * delivery date or time zone on, or cash on delivery enabled (`cod`, which
 * is a setting of WooCommerce, not of this screen).
 *
 * @param page           Page.
 * @param options        Options.
 * @param options.saved  Saved settings at first.
 * @param options.pro    Whether JP4WC PRO is inactive.
 * @param options.cod    Whether cash on delivery is enabled.
 * @param options.answer Fixed answer of the tabs route, or a status to fail with.
 * @return The settings posted and the number of times the tabs were read.
 */
const stub = async (
	page: Page,
	{
		saved = {},
		pro = true,
		cod = false,
		answer,
	}: {
		saved?: Record< string, string >;
		pro?: boolean;
		cod?: boolean;
		answer?: Tabs | number;
	}
) => {
	const state: Record< string, unknown > = { ...saved };
	const posted: Record< string, unknown >[] = [];
	const reads = { tabs: 0 };

	await page.route( isRoute( BOX_ROUTE ), ( route: Route ) =>
		route.fulfill( { json: { recommendation: null } } )
	);
	await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
		if ( route.request().method() !== 'POST' ) {
			const real = ( await ( await route.fetch() ).json() ) as Record<
				string,
				unknown
			>;
			await route.fulfill( { json: { ...real, ...state } } );
			return;
		}
		const data = route.request().postDataJSON() as Record<
			string,
			unknown
		>;
		posted.push( data );
		Object.assign( state, data );
		await route.fulfill( { json: data } );
	} );
	await page.route( isRoute( TABS_ROUTE ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'GET' );
		reads.tabs++;
		if ( typeof answer === 'number' ) {
			await route.fulfill( {
				status: answer,
				json: { code: 'rest_no_route', message: 'No route' },
			} );
			return;
		}
		if ( answer ) {
			await route.fulfill( { json: answer } );
			return;
		}
		const allowed = pro && state[ 'hide-recommendations' ] !== '1';
		await route.fulfill( {
			json: {
				general: pro,
				shipment:
					allowed &&
					( state[ 'delivery-date' ] === '1' ||
						state[ 'delivery-time-zone' ] === '1' ),
				payment: allowed && cod,
			},
		} );
	} );
	return { posted, reads };
};

/**
 * Opens the settings screen and waits until the tabs' answer is on screen.
 *
 * @param page Page.
 * @param tab  Tab to open: general, shipment or payment.
 * @return The page errors and the hosts other than the site's that were asked.
 */
const open = async ( page: Page, tab: string ) => {
	const errors: string[] = [];
	const otherHosts: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	page.on( 'request', ( request ) => {
		const url = new URL( request.url() );
		if (
			url.protocol.startsWith( 'http' ) &&
			url.host !== new URL( BASE_URL ).host
		) {
			otherHosts.push( url.host );
		}
	} );
	const answered = page.waitForResponse( ( response ) =>
		isRoute( TABS_ROUTE )( new URL( response.url() ) )
	);
	await page.goto( `${ SETTINGS }&tab=${ tab }` );
	await answered;
	await expect( page.locator( '.jp4wc-settings-tabs' ) ).toBeVisible();
	await settle( page );
	return { errors, otherHosts };
};

/**
 * Opens a tab of the settings screen that is already loaded.
 *
 * @param page  Page.
 * @param title Title of the tab.
 */
const openTab = async ( page: Page, title: string ) => {
	await page.getByRole( 'tab', { name: title } ).click();
	await settle( page );
};

/**
 * Returns the top of the first element a selector matches, or -1.
 *
 * @param page     Page.
 * @param selector Selector.
 * @return Top, in pixels.
 */
const top = ( page: Page, selector: string ) =>
	page.evaluate(
		( sel ) =>
			document.querySelector( sel )?.getBoundingClientRect().top ?? -1,
		selector
	);

/**
 * Returns the top of the panel with a title, or -1.
 *
 * @param page  Page.
 * @param title Title of the panel.
 * @return Top, in pixels.
 */
const panelTop = ( page: Page, title: string ) =>
	page.evaluate( ( name ) => {
		const panel = Array.from(
			document.querySelectorAll( '.components-panel__body' )
		).find( ( element ) =>
			element
				.querySelector( '.components-panel__body-title' )
				?.textContent?.includes( name )
		);
		return panel?.getBoundingClientRect().top ?? -1;
	}, title );

const lines = ( page: Page ) => page.locator( '.jp4wc-tab-suggestion' );
const postcodeNotice = ( page: Page ) => page.locator( '.jp4wc-pro-notice' );

test.describe( 'PRO pointers on the settings tabs (#353)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	test( 'Payment tab: one line after the COD fee settings', async ( {
		page,
	} ) => {
		await stub( page, {
			answer: { general: true, shipment: true, payment: true },
		} );
		const { errors, otherHosts } = await open( page, 'payment' );

		await expect( lines( page ) ).toHaveCount( 1 );
		const line = page.locator( '.jp4wc-tab-suggestion.is-payment' );
		await expect( line ).toContainText(
			'Paid plugin by Artisan Workshop LLC'
		);
		await expect( line ).toContainText( 'tiered fees' );
		const link = line.getByRole( 'link', { name: 'View the PRO version' } );
		await expect( link ).toHaveAttribute(
			'href',
			proUrl( 'payment-cod-v1' )
		);
		await expect( link ).toHaveAttribute( 'target', '_blank' );
		await expect( link ).toHaveAttribute( 'rel', 'noopener noreferrer' );

		// After the COD fee panel, before the Save button; outside the panels.
		const codPanel = await panelTop( page, 'Extra charge for COD method' );
		const at = await top( page, '.jp4wc-tab-suggestion' );
		const footer = await top(
			page,
			'.jp4wc-payment-settings .jp4wc-settings-footer'
		);
		expect( codPanel ).toBeGreaterThan( -1 );
		expect( at ).toBeGreaterThan( codPanel );
		expect( footer ).toBeGreaterThan( at );
		await expect(
			page.locator( '.components-panel__body .jp4wc-tab-suggestion' )
		).toHaveCount( 0 );

		// Showing the line asks nothing of the seller's site.
		expect( otherHosts ).not.toContain( 'wc4jp-pro.work' );
		expect( errors ).toEqual( [] );
	} );

	test( 'Shipment tab: one line after the delivery date and time settings', async ( {
		page,
	} ) => {
		await stub( page, {
			answer: { general: true, shipment: true, payment: true },
		} );
		const { errors } = await open( page, 'shipment' );

		await expect( lines( page ) ).toHaveCount( 1 );
		const line = page.locator( '.jp4wc-tab-suggestion.is-shipment' );
		await expect( line ).toContainText(
			'Paid plugin by Artisan Workshop LLC'
		);
		await expect( line ).toContainText( 'Yamato Transport B2 Cloud' );
		await expect( line.getByRole( 'link' ) ).toHaveAttribute(
			'href',
			proUrl( 'shipment-tab-v1' )
		);

		const time = await panelTop( page, 'Delivery Time designation' );
		const at = await top( page, '.jp4wc-tab-suggestion' );
		const notification = await panelTop(
			page,
			'Notification of missing required fields'
		);
		expect( time ).toBeGreaterThan( -1 );
		expect( at ).toBeGreaterThan( time );
		expect( notification ).toBeGreaterThan( at );
		expect( errors ).toEqual( [] );
	} );

	test( 'General tab: the postal code notice, and no line of the other tabs', async ( {
		page,
	} ) => {
		await stub( page, {
			answer: { general: true, shipment: true, payment: true },
		} );
		const { errors } = await open( page, 'general' );

		await expect( postcodeNotice( page ) ).toHaveCount( 1 );
		await expect(
			postcodeNotice( page ).getByRole( 'link', {
				name: 'Learn more about PRO',
			} )
		).toHaveAttribute( 'href', proUrl( 'general-postcode-v1' ) );
		await expect( lines( page ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	for ( const [ name, answer ] of [
		[
			'JP4WC PRO is active',
			{ general: false, shipment: false, payment: false },
		],
		[ 'the route is missing (an earlier version)', 404 ],
	] as Array< [ string, Tabs | number ] > ) {
		test( `${ name }: no line and no postal code notice`, async ( {
			page,
		} ) => {
			await stub( page, { answer } );
			const { errors } = await open( page, 'general' );

			await expect(
				page.getByRole( 'checkbox', { name: 'Hide recommendations' } )
			).toBeVisible();
			await expect( postcodeNotice( page ) ).toHaveCount( 0 );
			await openTab( page, 'Payment Settings' );
			await expect(
				page.locator( '.jp4wc-payment-settings' )
			).toBeVisible();
			await expect( lines( page ) ).toHaveCount( 0 );
			await openTab( page, 'Shipment Settings' );
			await expect(
				page.locator( '.jp4wc-shipment-settings' )
			).toBeVisible();
			await expect( lines( page ) ).toHaveCount( 0 );
			expect( errors ).toEqual( [] );
		} );
	}

	test( 'the Shipment line follows the delivery settings as saved, not as edited', async ( {
		page,
	} ) => {
		const { posted, reads } = await stub( page, {
			saved: { 'delivery-date': '', 'delivery-time-zone': '' },
		} );
		const { errors } = await open( page, 'shipment' );
		await expect( lines( page ) ).toHaveCount( 0 );
		expect( reads.tabs ).toBe( 1 );

		// Turned on but not saved: the server's answer has not changed.
		await page
			.getByRole( 'checkbox', {
				name: 'Preferred delivery date',
				exact: true,
			} )
			.check();
		await settle( page );
		await expect( lines( page ) ).toHaveCount( 0 );
		expect( reads.tabs ).toBe( 1 );

		// Saved: the tabs are read again, with the line.
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect.poll( () => posted.length ).toBe( 1 );
		expect( posted[ 0 ][ 'delivery-date' ] ).toBe( '1' );
		await expect( lines( page ) ).toHaveCount( 1 );
		expect( reads.tabs ).toBe( 2 );

		// The time zone on as well: still one line.
		await page
			.getByRole( 'checkbox', {
				name: 'Delivery time zone',
				exact: true,
			} )
			.check();
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect.poll( () => posted.length ).toBe( 2 );
		await expect.poll( () => reads.tabs ).toBe( 3 );
		await settle( page );
		await expect( lines( page ) ).toHaveCount( 1 );

		// Both off and saved: the line goes.
		await page
			.getByRole( 'checkbox', {
				name: 'Preferred delivery date',
				exact: true,
			} )
			.uncheck();
		await page
			.getByRole( 'checkbox', {
				name: 'Delivery time zone',
				exact: true,
			} )
			.uncheck();
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect.poll( () => posted.length ).toBe( 3 );
		await expect( lines( page ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	test( '"Hide recommendations" saved removes the Payment line, not the postal code notice', async ( {
		page,
	} ) => {
		const { posted, reads } = await stub( page, {
			saved: { 'hide-recommendations': '' },
			cod: true,
		} );
		const { errors } = await open( page, 'payment' );
		await expect( lines( page ) ).toHaveCount( 1 );

		// Turned on but not saved: the Payment line stays.
		await openTab( page, 'General Settings' );
		await page
			.getByRole( 'checkbox', { name: 'Hide recommendations' } )
			.check();
		await openTab( page, 'Payment Settings' );
		await expect( page.locator( '.jp4wc-payment-settings' ) ).toBeVisible();
		await expect( lines( page ) ).toHaveCount( 1 );
		expect( reads.tabs ).toBe( 1 );

		// Saved: once the tabs are read again, the postal code notice is still there.
		await openTab( page, 'General Settings' );
		const reread = page.waitForResponse( ( response ) =>
			isRoute( TABS_ROUTE )( new URL( response.url() ) )
		);
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await reread;
		await settle( page );
		expect( posted ).toHaveLength( 1 );
		expect( posted[ 0 ][ 'hide-recommendations' ] ).toBe( '1' );
		expect( reads.tabs ).toBe( 2 );
		await expect( postcodeNotice( page ) ).toHaveCount( 1 );

		// The Payment line is gone.
		await openTab( page, 'Payment Settings' );
		await expect( page.locator( '.jp4wc-payment-settings' ) ).toBeVisible();
		await expect( lines( page ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );
} );
