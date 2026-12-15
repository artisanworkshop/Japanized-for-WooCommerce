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
 * the POST with what was posted, or with the given ones put over it.
 *
 * @param page   Page.
 * @param saved  Settings the GET answers in place of the site's.
 * @param answer Settings the POST answers in place of the posted ones.
 * @return The bodies posted, and the page errors.
 */
const answerWith = async (
	page: Page,
	saved: Record< string, unknown >,
	answer: Record< string, unknown > = {}
) => {
	const errors: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	const posts: Record< string, unknown >[] = [];
	await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
		if ( route.request().method() === 'POST' ) {
			const body = route.request().postDataJSON();
			posts.push( body );
			await route.fulfill( { json: { ...body, ...answer } } );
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

// The rows of "Delivery time zone management".
const rows = ( page: Page ) => page.locator( '.jp4wc-time-zone-row' );

// The warning of a row (#382).
const rowNotice = ( page: Page, index: number ) =>
	rows( page )
		.nth( index )
		.locator( '.jp4wc-time-zone-row-notice .components-notice__content' );

const NO_START =
	'There is no start time, so customers see a time zone with the end time only.';
const NO_END =
	'There is no end time, so customers see a time zone with the start time only.';
const NOT_BEFORE =
	'The start time is not earlier than the end time. Check the times.';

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

		// The time fields take no spaces since #382.
		const start = page.getByLabel( 'Start Time' );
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

	// Only written through the REST API. The GET answers such times as text
	// since #382, and this stub answers them as saved, as earlier versions
	// did: a number is a time that does not read as one, not no time.
	test( 'a saved row whose times are not text does not break the tab', async ( {
		page,
	} ) => {
		const { errors } = await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			timeZones: [ { start_time: null, end_time: 9 } ],
		} );
		await openShipmentTab( page );

		await expect( page.getByLabel( 'Start Time' ) ).toHaveValue( '' );
		await expect( page.getByLabel( 'End Time' ) ).toHaveValue( '' );
		await expect( rowNotice( page, 0 ) ).toContainText(
			'The end time "9" does not read as a time in 24-hour form.'
		);
		await expect( rowNotice( page, 0 ) ).toContainText( NO_START );
		await expect( notice( page ) ).toHaveCount( 0 );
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

/*
 * #382: the start and end times are time fields, the tab warns about a row
 * customers see wrong (a time that is not HH:MM, one time only, a start not
 * before the end) without stopping the save, and "Date format" says what it
 * is used for.
 */
test.describe( 'The times of the time zones (#382)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	const WITH_ROWS = {
		...NOTHING_TO_CHOOSE,
		timeZones: [
			{ start_time: '14時', end_time: '16:00' },
			{ start_time: '20:00', end_time: '' },
			{ start_time: '18:00', end_time: '16:00' },
			{ start_time: '08:00', end_time: '12:00' },
		],
	};

	test( 'the start and end times are time fields in 24-hour form', async ( {
		page,
	} ) => {
		await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			timeZones: [ { start_time: '09:00', end_time: '12:00' } ],
		} );
		await openShipmentTab( page );

		const start = page.getByLabel( 'Start Time' );
		const end = page.getByLabel( 'End Time' );
		await expect( start ).toHaveAttribute( 'type', 'time' );
		await expect( end ).toHaveAttribute( 'type', 'time' );
		await expect( start ).toHaveValue( '09:00' );
		await expect( end ).toHaveValue( '12:00' );
		await expect(
			page.getByText( 'Customers see the times in 24-hour form.' )
		).toBeVisible();
		await expect(
			page.locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 0 );
	} );

	test( 'a row customers see wrong gets a warning, and the save keeps it', async ( {
		page,
	} ) => {
		const { posts } = await answerWith( page, WITH_ROWS );
		await openShipmentTab( page );

		await expect( rows( page ) ).toHaveCount( 4 );
		// The time field cannot show 14時, so the warning names it.
		await expect(
			rows( page ).nth( 0 ).getByLabel( 'Start Time' )
		).toHaveValue( '' );
		await expect( rowNotice( page, 0 ) ).toHaveText(
			'The start time "14時" does not read as a time in 24-hour form. Customers see it as it is. Enter the time again.'
		);
		await expect( rowNotice( page, 1 ) ).toHaveText( NO_END );
		await expect( rowNotice( page, 2 ) ).toHaveText( NOT_BEFORE );
		await expect(
			rows( page ).nth( 3 ).locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect(
			page
				.locator( '.jp4wc-settings-snackbars .components-snackbar' )
				.filter( { hasText: 'Settings saved successfully.' } )
		).toBeVisible();
		expect( posts ).toHaveLength( 1 );
		// Nothing is lost: the value the field cannot show is posted as saved.
		expect( posts[ 0 ].timeZones ).toEqual( WITH_ROWS.timeZones );
	} );

	test( 'a warning goes when the times are entered', async ( { page } ) => {
		await answerWith( page, WITH_ROWS );
		await openShipmentTab( page );
		await expect(
			page.locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 3 );

		await rows( page ).nth( 0 ).getByLabel( 'Start Time' ).fill( '14:00' );
		await expect(
			rows( page ).nth( 0 ).locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 0 );

		await rows( page ).nth( 1 ).getByLabel( 'End Time' ).fill( '21:00' );
		await expect(
			rows( page ).nth( 1 ).locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 0 );

		await rows( page ).nth( 2 ).getByLabel( 'Start Time' ).fill( '16:00' );
		// 16:00 to 16:00 is still not a time zone.
		await expect( rowNotice( page, 2 ) ).toHaveText( NOT_BEFORE );
		await rows( page ).nth( 2 ).getByLabel( 'End Time' ).fill( '18:00' );
		await expect(
			page.locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 0 );

		// A row with the start time only.
		await rows( page ).nth( 3 ).getByLabel( 'Start Time' ).fill( '' );
		await expect( rowNotice( page, 3 ) ).toHaveText( NO_START );
	} );

	test( 'rows edited on the Shipment tab are saved from another tab', async ( {
		page,
	} ) => {
		const { posts } = await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			timeZones: [ { start_time: '14:00', end_time: '16:00' } ],
		} );
		await openShipmentTab( page );

		await page.getByLabel( 'End Time' ).fill( '17:00' );
		await page.getByRole( 'button', { name: 'Add Time Zone' } ).click();
		await rows( page ).nth( 1 ).getByLabel( 'Start Time' ).fill( '18:00' );
		await rows( page ).nth( 1 ).getByLabel( 'End Time' ).fill( '20:00' );

		await page.getByRole( 'tab', { name: 'General Settings' } ).click();
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect(
			page
				.locator( '.jp4wc-settings-snackbars .components-snackbar' )
				.filter( { hasText: 'Settings saved successfully.' } )
		).toBeVisible();

		expect( posts ).toHaveLength( 1 );
		expect( posts[ 0 ].timeZones ).toEqual( [
			{ start_time: '14:00', end_time: '17:00' },
			{ start_time: '18:00', end_time: '20:00' },
		] );

		// Back on the Shipment tab, the rows are the edited ones.
		await page.getByRole( 'tab', { name: 'Shipment Settings' } ).click();
		await expect( rows( page ) ).toHaveCount( 2 );
		await expect(
			rows( page ).nth( 1 ).getByLabel( 'End Time' )
		).toHaveValue( '20:00' );
	} );

	test( 'the rows the save answers with are shown', async ( { page } ) => {
		// The answer stands in for the rows as the server wrote them.
		await answerWith(
			page,
			{
				...NOTHING_TO_CHOOSE,
				timeZones: [ { start_time: '14時', end_time: '16:00' } ],
			},
			{ timeZones: [ { start_time: '14:00', end_time: '16:00' } ] }
		);
		await openShipmentTab( page );
		const start = page.getByLabel( 'Start Time' );
		await expect( start ).toHaveValue( '' );
		await expect( rowNotice( page, 0 ) ).toHaveCount( 1 );

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect(
			page
				.locator( '.jp4wc-settings-snackbars .components-snackbar' )
				.filter( { hasText: 'Settings saved successfully.' } )
		).toBeVisible();
		await expect( start ).toHaveValue( '14:00' );
		await expect(
			page.locator( '.jp4wc-time-zone-row-notice' )
		).toHaveCount( 0 );
	} );

	test( 'a time field shows only HH:MM, and keeps a time being typed', async ( {
		page,
	} ) => {
		await answerWith( page, {
			...NOTHING_TO_CHOOSE,
			timeZones: [
				{ start_time: '09:00:00', end_time: '16:00' },
				{ start_time: '14時', end_time: '16:00' },
			],
		} );
		await openShipmentTab( page );

		// The browser would show 09:00:00 as 09:00, which the warning says
		// customers do not see.
		await expect(
			rows( page ).nth( 0 ).getByLabel( 'Start Time' )
		).toHaveValue( '' );
		await expect( rowNotice( page, 0 ) ).toHaveText(
			'The start time "09:00:00" does not read as a time in 24-hour form. Customers see it as it is. Enter the time again.'
		);

		// The hours alone are not a time yet. Given 14時 again on each render,
		// the browser emptied the field and dropped them.
		const start = rows( page ).nth( 1 ).getByLabel( 'Start Time' );
		await start.click();
		await page.keyboard.type( '15' );
		const typing = () =>
			start.evaluate(
				( input: HTMLInputElement ) => input.validity.badInput
			);
		expect( await typing() ).toBe( true );
		await rows( page ).nth( 1 ).getByLabel( 'End Time' ).fill( '' );
		// Shown only once the tab has rendered again.
		await expect( rowNotice( page, 1 ) ).toContainText( NO_END );
		expect( await typing() ).toBe( true );
	} );

	test( '"Date format" says what it is used for and shows the saved format', async ( {
		page,
	} ) => {
		// The settings screen of earlier versions filled in Y/m/d.
		await answerWith( page, { 'date-format': 'Y/m/d' } );
		await openShipmentTab( page );

		const format = page.getByLabel( 'Date format' );
		await expect( format ).toHaveValue( 'Y/m/d' );
		await expect(
			page.getByText(
				'The format of the preferred delivery date saved to orders placed at the classic checkout.'
			)
		).toBeVisible();

		await expect( format.locator( 'option' ) ).toHaveCount( 5 );

		// A format of its own is offered only while it is the one chosen.
		await format.selectOption( 'Y年m月d日' );
		await expect( format ).toHaveValue( 'Y年m月d日' );
		await expect( format.locator( 'option' ) ).toHaveCount( 4 );
	} );

	test( '"Date format" shows Y-m-d when none is saved', async ( {
		page,
	} ) => {
		await answerWith( page, { 'date-format': '' } );
		await openShipmentTab( page );

		const format = page.getByLabel( 'Date format' );
		await expect( format ).toHaveValue( 'Y-m-d' );
		await expect( format.locator( 'option' ) ).toHaveCount( 4 );
	} );
} );
