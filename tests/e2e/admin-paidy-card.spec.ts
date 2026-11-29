/**
 * E2E tests: the "Apply for Paidy" card of the Payment tab (#350)
 *
 * The card's GET and POST are answered by page.route(), so the tests do not
 * depend on the tests site's Paidy settings, currency or orders and close
 * nothing on it.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const PAYMENT_TAB = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=payment`;
const CARD = '/jp4wc/v1/paidy-card';
const DISMISS = '/jp4wc/v1/paidy-card/dismiss';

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
 * Answers the card's requests: GET with what is given, POST dismiss with
 * `show: false`.
 *
 * @param page   Page.
 * @param answer What GET answers; a number answers with that status.
 * @return The GETs answered, the choices posted to dismiss, and the page errors.
 */
const answerWith = async ( page: Page, answer: unknown ) => {
	const gets: string[] = [];
	const choices: unknown[] = [];
	const errors: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	await page.route( isRoute( CARD ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'GET' );
		gets.push( route.request().url() );
		await ( typeof answer === 'number'
			? route.fulfill( { status: answer, json: { code: 'error' } } )
			: route.fulfill( { json: answer } ) );
	} );
	await page.route( isRoute( DISMISS ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'POST' );
		choices.push( route.request().postDataJSON()?.choice );
		await route.fulfill( { json: { show: false } } );
	} );
	return { gets, choices, errors };
};

const card = ( page: Page ) => page.locator( '.jp4wc-paidy-card' );

/**
 * Opens a page and waits until it has handled the card's GET answer, so that
 * "no card" is checked after the card had its chance to render.
 *
 * @param page Page.
 * @param url  URL.
 */
const openAfterCardAnswer = async ( page: Page, url: string ) => {
	const answered = page.waitForResponse( ( response ) =>
		isRoute( CARD )( new URL( response.url() ) )
	);
	await page.goto( url );
	await answered;
	await settle( page );
};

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

test.describe( 'Apply for Paidy card (#350)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	test( 'the card sits at the top of the Payment tab and links to the wizard', async ( {
		page,
	} ) => {
		const { errors } = await answerWith( page, { show: true } );
		await page.goto( PAYMENT_TAB );

		await expect( card( page ) ).toHaveCount( 1 );
		await expect(
			card( page ).getByRole( 'heading', {
				name: 'Offer Paidy at checkout',
			} )
		).toBeVisible();
		const apply = card( page ).getByRole( 'link', {
			name: 'Apply for Paidy',
		} );
		await expect( apply ).toHaveAttribute(
			'href',
			/\/wp-admin\/admin\.php\?page=wc-admin&path=%2Fpaidy-on-boarding$/
		);
		await expect( apply ).not.toHaveAttribute( 'target', /.+/ );
		await expect(
			card( page ).getByRole( 'button', { name: 'Later' } )
		).toBeVisible();
		await expect(
			card( page ).getByRole( 'button', { name: "Don't show again" } )
		).toBeVisible();

		// Above the payment method settings.
		const cardTop = ( await card( page ).boundingBox() )?.y ?? 0;
		const panel = page.getByRole( 'button', { name: 'Payment Method' } );
		const panelTop = ( await panel.boundingBox() )?.y ?? 0;
		expect( cardTop ).toBeLessThan( panelTop );
		expect( errors ).toEqual( [] );
	} );

	for ( const [ name, choice ] of [
		[ 'Later', 'later' ],
		[ "Don't show again", 'never' ],
	] ) {
		test( `"${ name }" posts "${ choice }" and hides the card`, async ( {
			page,
		} ) => {
			const { choices, errors } = await answerWith( page, {
				show: true,
			} );
			await page.goto( PAYMENT_TAB );
			await expect( card( page ) ).toHaveCount( 1 );

			await card( page ).getByRole( 'button', { name } ).click();

			await expect( card( page ) ).toHaveCount( 0 );
			await expect.poll( () => choices ).toEqual( [ choice ] );
			// The settings are still there to edit.
			await expect(
				page.getByRole( 'button', { name: 'Save Settings' } )
			).toBeVisible();
			expect( errors ).toEqual( [] );
		} );
	}

	test( 'nothing, and no error, when the card does not show or the request fails', async ( {
		page,
	} ) => {
		for ( const answer of [ { show: false }, { show: 'yes' }, {}, 500 ] ) {
			await page.unrouteAll( { behavior: 'wait' } );
			const { errors } = await answerWith( page, answer );
			await openAfterCardAnswer( page, PAYMENT_TAB );
			await expect(
				page.getByRole( 'button', { name: 'Save Settings' } )
			).toBeVisible();
			expect( await card( page ).count() ).toBe( 0 );
			await expect(
				page.locator( '.components-notice.is-error' )
			).toHaveCount( 0 );
			expect( errors ).toEqual( [] );
		}
	} );

	test( 'the card is only on the Payment tab', async ( { page } ) => {
		const { gets } = await answerWith( page, { show: true } );
		await page.goto(
			`${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=general`
		);
		await expect(
			page.getByRole( 'button', { name: 'Save Settings' } )
		).toBeVisible();
		await page.waitForLoadState( 'networkidle' );
		await settle( page );
		expect( gets ).toEqual( [] );
		expect( await card( page ).count() ).toBe( 0 );

		// The Payment tab asks for it.
		await page.getByRole( 'tab', { name: 'Payment Settings' } ).click();
		await expect( card( page ) ).toHaveCount( 1 );
		expect( gets ).toHaveLength( 1 );
	} );
} );
