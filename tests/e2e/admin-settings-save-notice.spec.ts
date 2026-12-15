/**
 * E2E tests: where the settings screen shows the result of a save (#378)
 *
 * The Save Settings button is at the bottom of every tab, so the result shows
 * at the bottom of the screen whatever the scroll position: a success goes
 * away by itself, a failure stays until it is closed. A failure to load the
 * settings stays above the tabs.
 *
 * The settings POST (and the GET, where it fails) is answered by
 * page.route(), so the tests site keeps its settings.
 */
import {
	test,
	expect,
	type Locator,
	type Page,
	type Route,
} from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings`;
const LAW_TAB = `${ SETTINGS }&tab=law`;
const SETTINGS_ROUTE = '/jp4wc/v1/settings';
const SAVED = 'Settings saved successfully.';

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
 * Answers the settings POST with what was posted, or with an error; the GET
 * goes to the site unless it is to fail.
 *
 * @param page Page.
 * @param post Status the POST answers with (200 answers what was posted).
 * @param get  Status the GET answers with (200 lets it through).
 * @return The number of POSTs, and the page errors.
 */
const answerWith = async (
	page: Page,
	post: number = 200,
	get: number = 200
) => {
	const errors: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	const posts = { count: 0 };
	await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
		if ( route.request().method() !== 'POST' ) {
			await ( 200 === get
				? route.fallback()
				: route.fulfill( {
						status: get,
						json: { code: 'jp4wc_e2e', message: 'Could not load.' },
				  } ) );
			return;
		}
		posts.count++;
		await ( 200 === post
			? route.fulfill( { json: route.request().postDataJSON() } )
			: route.fulfill( {
					status: post,
					json: { code: 'jp4wc_e2e', message: 'Could not save.' },
			  } ) );
	} );
	return { posts, errors };
};

const saveButton = ( page: Page ) =>
	page.getByRole( 'button', { name: 'Save Settings' } );

// The snackbar itself: its text is also in the a11y-speak region.
const snackbars = ( page: Page ) =>
	page.locator( '.jp4wc-settings-snackbars .components-snackbar' );

const snackbar = ( page: Page, text: string ) =>
	snackbars( page ).filter( { hasText: text } );

/**
 * Tells whether two elements' boxes overlap.
 *
 * @param a An element.
 * @param b Another element.
 * @return Whether they overlap.
 */
const overlap = async ( a: Locator, b: Locator ) => {
	const boxA = await a.boundingBox();
	const boxB = await b.boundingBox();
	expect( boxA ).not.toBeNull();
	expect( boxB ).not.toBeNull();
	return (
		boxA!.x < boxB!.x + boxB!.width &&
		boxB!.x < boxA!.x + boxA!.width &&
		boxA!.y < boxB!.y + boxB!.height &&
		boxB!.y < boxA!.y + boxA!.height
	);
};

/**
 * Opens the Commercial Law tab, long enough to scroll, with the Save Settings
 * button at the bottom edge of the screen, level with where the result shows.
 *
 * @param page Page.
 */
const openLawTabAtButton = async ( page: Page ) => {
	await page.goto( LAW_TAB );
	await saveButton( page ).evaluate( ( button ) =>
		button.scrollIntoView( { block: 'end' } )
	);
	// The top of the screen, where the result used to show, is out of view.
	await expect(
		page.locator( '.jp4wc-settings-header' )
	).not.toBeInViewport();
	await expect( saveButton( page ) ).toBeInViewport();
};

test.describe( 'Settings save result (#378)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	test( 'a save shows its result at the bottom of the screen, then it goes', async ( {
		page,
	} ) => {
		const { posts, errors } = await answerWith( page );
		await openLawTabAtButton( page );

		await saveButton( page ).click();

		await expect( snackbar( page, SAVED ) ).toBeInViewport();
		expect( posts.count ).toBe( 1 );
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText(
			SAVED
		);
		// Nothing above the tabs.
		await expect(
			page.locator( '.components-notice' ).filter( { hasText: SAVED } )
		).toHaveCount( 0 );
		// Level with the button, it covers neither the button nor the admin
		// menu.
		expect(
			await overlap( snackbar( page, SAVED ), saveButton( page ) )
		).toBe( false );
		expect(
			await overlap(
				snackbar( page, SAVED ),
				page.locator( '#adminmenuwrap' )
			)
		).toBe( false );

		// Still there after the 3 seconds the old notice lasted.
		await page.waitForTimeout( 3_500 );
		await expect( snackbar( page, SAVED ) ).toBeInViewport();

		// Then it goes by itself (WordPress: 6 seconds from 7.0, 10 before).
		await expect( snackbars( page ) ).toHaveCount( 0, { timeout: 15_000 } );
		expect( errors ).toEqual( [] );
	} );

	test( 'a second save replaces the result and starts its time again', async ( {
		page,
	} ) => {
		const { posts, errors } = await answerWith( page );
		await openLawTabAtButton( page );

		await saveButton( page ).click();
		await expect( snackbar( page, SAVED ) ).toBeInViewport();
		await page.waitForTimeout( 4_000 );
		await saveButton( page ).click();
		await expect.poll( () => posts.count ).toBe( 2 );
		await expect( snackbars( page ) ).toHaveCount( 1 );

		// Past the first save's 6 seconds (WordPress 7.0 and later), the
		// second one's result is there.
		await page.waitForTimeout( 3_000 );
		await expect( snackbar( page, SAVED ) ).toBeInViewport();
		await expect( snackbars( page ) ).toHaveCount( 1 );
		expect( errors ).toEqual( [] );
	} );

	test( 'a failed save shows at the bottom of the screen until it is closed', async ( {
		page,
	} ) => {
		const { errors } = await answerWith( page, 500 );
		await openLawTabAtButton( page );

		await saveButton( page ).click();

		const failure = snackbar( page, 'Could not save.' );
		await expect( failure ).toBeInViewport();
		await expect( failure ).toHaveClass(
			/components-snackbar-explicit-dismiss/
		);
		// Read out at once, as an error notice is.
		await expect( page.locator( '#a11y-speak-assertive' ) ).toContainText(
			'Could not save.'
		);
		// Nothing above the tabs (the tab's own notice of empty items aside).
		await expect(
			page
				.locator( '.components-notice' )
				.filter( { hasText: 'Could not save.' } )
		).toHaveCount( 0 );
		expect( await overlap( failure, saveButton( page ) ) ).toBe( false );

		// It stays past the time a success goes away in (WordPress: 6 seconds
		// from 7.0, 10 before).
		await page.waitForTimeout( 11_000 );
		await expect( failure ).toBeInViewport();
		// A click on the message does not close it (a closing one would be
		// gone after its exit animation); the close button does.
		await failure.locator( '.components-snackbar__content' ).click();
		await page.waitForTimeout( 1_000 );
		await expect( failure ).toHaveCount( 1 );
		await failure
			.getByRole( 'button', { name: 'Dismiss this notice' } )
			.click();
		await expect( snackbars( page ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	test( 'a successful save replaces a failure', async ( { page } ) => {
		let fail = true;
		await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
			if ( route.request().method() !== 'POST' ) {
				await route.fallback();
				return;
			}
			await ( fail
				? route.fulfill( {
						status: 500,
						json: {
							code: 'jp4wc_e2e',
							message: 'Could not save.',
						},
				  } )
				: route.fulfill( {
						json: route.request().postDataJSON(),
				  } ) );
		} );
		await openLawTabAtButton( page );

		await saveButton( page ).click();
		await expect( snackbar( page, 'Could not save.' ) ).toBeVisible();

		fail = false;
		await saveButton( page ).click();
		await expect( snackbar( page, SAVED ) ).toBeInViewport();
		await expect( snackbars( page ) ).toHaveCount( 1 );
	} );

	test( 'a failure to load the settings stays above the tabs', async ( {
		page,
	} ) => {
		await answerWith( page, 200, 500 );
		await page.goto( SETTINGS );

		await expect(
			page
				.locator( '.components-notice.is-error' )
				.filter( { hasText: 'Could not load.' } )
		).toBeVisible();
		await expect( snackbars( page ) ).toHaveCount( 0 );
	} );

	// The admin menu is 160px wide, folded to 36px up to 960px and hidden up
	// to 782px: the result starts 16px right of it.
	for ( const width of [ 1280, 900, 700 ] ) {
		test( `the result starts right of the admin menu at ${ width }px`, async ( {
			page,
		} ) => {
			await page.setViewportSize( { width, height: 720 } );
			await answerWith( page );
			await page.goto( SETTINGS );
			await saveButton( page ).click();
			await expect( snackbar( page, SAVED ) ).toBeInViewport();

			const menu = await page.locator( '#adminmenuwrap' ).boundingBox();
			const edge = menu ? menu.x + menu.width : 0;
			const box = await snackbar( page, SAVED ).boundingBox();
			expect( box ).not.toBeNull();
			expect( box!.x ).toBeGreaterThanOrEqual( edge );
			expect( box!.x ).toBeLessThanOrEqual( edge + 17 );
			// At the bottom of the screen.
			expect( 720 - ( box!.y + box!.height ) ).toBeLessThanOrEqual( 30 );
		} );
	}
} );
