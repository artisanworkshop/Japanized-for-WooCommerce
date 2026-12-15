/**
 * E2E tests: the Shipment tab says when customers have no delivery time zone to choose (#380)
 *
 * With "Delivery time zone" on, the Checkout block shows its field only when
 * there is an option, which is "Morning" when it is on and one per row of
 * "Delivery time zone management". The tab warns, from the values being
 * edited, when there is no row and "Morning" is off, and also when every row
 * has neither a start nor an end time (both checkouts offer such a row as an
 * option without times). Saving is not stopped.
 *
 * The settings GET is the site's answer with the delivery time settings
 * replaced, and the POST answers what was posted, so the tests site keeps its
 * settings.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SHIPMENT_TAB = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=shipment`;
const SETTINGS_ROUTE = '/jp4wc/v1/settings';

const NO_TIME_ZONE = 'There is no delivery time zone, and "Morning" is off.';
const NO_ORDER =
	'As "Delivery time zone required" is also on, no order that needs shipping can be placed at the classic checkout.';
const EMPTY_ROWS =
	'The time zone rows have neither a start time nor an end time.';

// "Delivery time zone" on, nothing to choose.
const NOTHING_TO_CHOOSE = {
	'delivery-time-zone': '1',
	'delivery-time-zone-required': '',
	'delivery-time-morning': '',
	timeZones: [],
};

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
 * Answers the settings GET with the site's settings and the given ones, and
 * the POST with what was posted.
 *
 * @param page  Page.
 * @param saved Settings the GET answers in place of the site's.
 * @return The bodies posted, and the page errors.
 */
const answerWith = async ( page: Page, saved: Record< string, unknown > ) => {
	const errors: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	const posts: Record< string, unknown >[] = [];
	await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
		if ( route.request().method() === 'POST' ) {
			const body = route.request().postDataJSON();
			posts.push( body );
			await route.fulfill( { json: body } );
			return;
		}
		const response = await route.fetch();
		const settings = await response.json();
		await route.fulfill( { response, json: { ...settings, ...saved } } );
	} );
	return { posts, errors };
};

/**
 * Opens the Shipment tab and waits until the loaded settings are shown.
 *
 * @param page Page.
 */
const openShipmentTab = async ( page: Page ) => {
	const loaded = page.waitForResponse(
		( response ) =>
			isRoute( SETTINGS_ROUTE )( new URL( response.url() ) ) &&
			response.request().method() === 'GET'
	);
	await page.goto( SHIPMENT_TAB );
	await loaded;
	await expect(
		page.getByLabel( 'Delivery time zone', { exact: true } )
	).toBeVisible();
	// The answer has been rendered.
	await page.evaluate(
		() =>
			new Promise( ( resolve ) =>
				requestAnimationFrame( () => requestAnimationFrame( resolve ) )
			)
	);
};

// The notice itself: its text is also in the a11y-speak region.
const notice = ( page: Page ) =>
	page.locator(
		'.jp4wc-time-zone-missing-notice .components-notice__content'
	);

const paragraphs = ( page: Page ) => notice( page ).locator( 'p' );

const morning = ( page: Page ) =>
	page.getByLabel( 'Show "Morning" as the first time zone' );

test.describe( 'No delivery time zone to choose (#380)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	test( 'without a time zone or "Morning", the tab says the field does not show', async ( {
		page,
	} ) => {
		const { errors } = await answerWith( page, NOTHING_TO_CHOOSE );
		await openShipmentTab( page );

		await expect( paragraphs( page ) ).toHaveCount( 1 );
		await expect( paragraphs( page ).first() ).toContainText(
			NO_TIME_ZONE
		);
		await expect( paragraphs( page ).first() ).toContainText(
			'the Checkout block does not show the delivery time zone field'
		);
		// Right under the switch that turns the field on.
		const toggle = await page
			.getByLabel( 'Delivery time zone', { exact: true } )
			.boundingBox();
		const box = await notice( page ).boundingBox();
		expect( box!.y ).toBeGreaterThan( toggle!.y );
		await expect(
			page.locator( '.jp4wc-time-zone-missing-notice' )
		).toBeVisible();
		expect( errors ).toEqual( [] );
	} );

	test( 'with the time zone required, it also says the classic checkout takes no order', async ( {
		page,
	} ) => {
		await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			'delivery-time-zone-required': '1',
		} );
		await openShipmentTab( page );

		await expect( paragraphs( page ) ).toHaveCount( 2 );
		await expect( paragraphs( page ).nth( 1 ) ).toHaveText( NO_ORDER );

		// It follows the values being edited.
		await page.getByLabel( 'Delivery time zone required' ).click();
		await expect( paragraphs( page ) ).toHaveCount( 1 );
		await expect( notice( page ) ).not.toContainText( NO_ORDER );
	} );

	test( '"Morning" gives customers a time zone to choose', async ( {
		page,
	} ) => {
		await answerWith( page, NOTHING_TO_CHOOSE );
		await openShipmentTab( page );
		await expect( notice( page ) ).toContainText( NO_TIME_ZONE );

		await morning( page ).click();
		await expect( notice( page ) ).toHaveCount( 0 );

		await morning( page ).click();
		await expect( notice( page ) ).toContainText( NO_TIME_ZONE );
	} );

	test( 'a row without times is not a time zone', async ( { page } ) => {
		await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			'delivery-time-zone-required': '1',
		} );
		await openShipmentTab( page );
		await expect( notice( page ) ).toContainText( NO_TIME_ZONE );

		await page.getByRole( 'button', { name: 'Add Time Zone' } ).click();
		// Customers can choose the empty row, so an order can be placed.
		await expect( paragraphs( page ) ).toHaveCount( 1 );
		await expect( paragraphs( page ).first() ).toContainText( EMPTY_ROWS );

		const start = page.getByLabel( 'Start Time' );
		await start.fill( '  ' );
		await expect( notice( page ) ).toContainText( EMPTY_ROWS );

		await start.fill( '09:00' );
		await expect( notice( page ) ).toHaveCount( 0 );

		await start.fill( '' );
		await page.getByLabel( 'End Time' ).fill( '12:00' );
		await expect( notice( page ) ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Remove' } ).click();
		await expect( paragraphs( page ) ).toHaveCount( 2 );
		await expect( paragraphs( page ).first() ).toContainText(
			NO_TIME_ZONE
		);
	} );

	// Only written through the REST API: the checkouts skip such a row or show
	// its number, so no text is pinned here, only that the tab still shows.
	test( 'a saved row whose times are not text does not break the tab', async ( {
		page,
	} ) => {
		const { errors } = await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			timeZones: [ { start_time: null, end_time: 9 } ],
		} );
		await openShipmentTab( page );

		await expect( page.getByLabel( 'Start Time' ) ).toBeVisible();
		await expect( page.getByLabel( 'End Time' ) ).toHaveValue( '9' );
		expect( errors ).toEqual( [] );
	} );

	for ( const [ name, saved ] of [
		[
			'the field is off',
			{ ...NOTHING_TO_CHOOSE, 'delivery-time-zone': '' },
		],
		[
			'a time zone is saved',
			{
				...NOTHING_TO_CHOOSE,
				timeZones: [ { start_time: '14:00', end_time: '16:00' } ],
			},
		],
		[
			'"Morning" is on',
			{ ...NOTHING_TO_CHOOSE, 'delivery-time-morning': '1' },
		],
	] as const ) {
		test( `nothing shows when ${ name }`, async ( { page } ) => {
			await answerWith( page, saved );
			await openShipmentTab( page );

			await expect(
				page.locator( '.jp4wc-time-zone-missing-notice' )
			).toHaveCount( 0 );
		} );
	}

	test( 'turning the field on brings the notice', async ( { page } ) => {
		await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			'delivery-time-zone': '',
		} );
		await openShipmentTab( page );
		await expect( notice( page ) ).toHaveCount( 0 );

		await page.getByLabel( 'Delivery time zone', { exact: true } ).click();
		await expect( notice( page ) ).toContainText( NO_TIME_ZONE );
	} );

	test( 'saving is not stopped, and the notice stays while nothing can be chosen', async ( {
		page,
	} ) => {
		const { posts } = await answerWith( page, NOTHING_TO_CHOOSE );
		await openShipmentTab( page );
		await expect( notice( page ) ).toContainText( NO_TIME_ZONE );

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect(
			page
				.locator( '.jp4wc-settings-snackbars .components-snackbar' )
				.filter( { hasText: 'Settings saved successfully.' } )
		).toBeVisible();
		expect( posts ).toHaveLength( 1 );
		expect( posts[ 0 ][ 'delivery-time-zone' ] ).toBe( '1' );
		expect( posts[ 0 ].timeZones ).toEqual( [] );

		await expect( notice( page ) ).toContainText( NO_TIME_ZONE );
	} );
} );
