/**
 * E2E tests: applying from the Paidy wizard (#404)
 *
 * The server sends the application while it saves it and stores step 2 only
 * when the intermediary accepted it, so the wizard takes the outcome from
 * the step in the answer. Every POST of /wp/v2/settings is answered here
 * with route.fulfill(): never let one through (route.continue() /
 * route.fetch()), or the tests site sends an application to the production
 * intermediary. Applications are paused by default (#454), so the form is
 * shown by showPaidyApplication(), in the page only.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login, showPaidyApplication } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const WIZARD = `${ BASE_URL }/wp-admin/admin.php?page=wc-admin&path=%2Fpaidy-on-boarding`;
const SETTINGS = '/wp/v2/settings';
const GATEWAY = '/wc/v3/payment_gateways/paidy';
const APPLICATION_ID = 'WC000000731';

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
 * A filled-in application, as the wizard saves it.
 *
 * @param step Wizard step.
 * @return The onboarding settings.
 */
const application = ( step: number ) => ( {
	currentStep: step,
	storeName: 'Test Store',
	siteName: 'Test Site',
	storeUrl: BASE_URL,
	registEmail: 'owner@example.com',
	contactPhone: '0312345678',
	representativeLastName: 'Yamada',
	representativeFirstName: 'Taro',
	representativeLastNameKana: 'ヤマダ',
	representativeFirstNameKana: 'タロウ',
	representativeDateOfBirth: '1980-01-01',
	annualGrossValue: 'less-than-10-million-yen',
	averagePurchaseAmount: 'less-than-50000-yen',
	securitySurvey01RadioControl: 'yes',
	securitySurvey01TextControl: '',
	securitySurvey11CheckControl: true,
	securitySurvey12CheckControl: true,
	securitySurvey13CheckControl: true,
	securitySurvey14CheckControl: true,
	securitySurvey10TextAreaControl: '',
	securitySurvey08RadioControl: 'yes',
	securitySurvey09RadioControl: 'yes',
} );

/**
 * Answers the wizard's requests. GET opens the filled-in form; POST answers
 * with what the server stored. A POST is held until `release()` is called.
 *
 * @param page                 Page.
 * @param stored               What the server stored.
 * @param stored.step          Step the POST answers with.
 * @param stored.applicationId Application ID the POST answers with.
 * @return The bodies posted, a release for held POSTs, and the page errors.
 */
const answerWith = async (
	page: Page,
	stored: { step: number; applicationId: string }
) => {
	const posts: Record< string, unknown >[] = [];
	const errors: string[] = [];
	let release: () => void = () => {};
	const held = new Promise< void >( ( resolve ) => {
		release = resolve;
	} );
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	await page.route( isRoute( GATEWAY ), ( route: Route ) =>
		route.fulfill( {
			json: {
				id: 'paidy',
				enabled: false,
				settings: { environment: { value: 'sandbox' } },
			},
		} )
	);
	await page.route( isRoute( SETTINGS ), async ( route: Route ) => {
		const method =
			route.request().headers()[ 'x-http-method-override' ] ??
			route.request().method();
		if ( method === 'GET' ) {
			await route.fulfill( {
				json: {
					woocommerce_paidy_on_boarding_settings: application( 1 ),
					paidy_application_id: '',
				},
			} );
			return;
		}
		// Never route.continue() / route.fetch() here: the save sends the application.
		posts.push( route.request().postDataJSON() ?? {} );
		await held;
		await route.fulfill( {
			json: {
				woocommerce_paidy_on_boarding_settings: {
					...application( 1 ),
					currentStep: stored.step,
				},
				paidy_application_id: stored.applicationId,
			},
		} );
	} );
	return { posts, release: () => release(), errors };
};

const applyButton = ( page: Page ) => page.locator( 'button.paidy-save' );

/**
 * Opens the wizard on the filled-in form.
 *
 * @param page Page.
 */
const openForm = async ( page: Page ) => {
	await page.goto( WIZARD );
	await expect( applyButton( page ) ).toBeVisible();
};

test.describe( 'Paidy wizard: applying', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
		await showPaidyApplication( page );
	} );

	test( 'shows "Under review" with the application ID once the server stored step 2', async ( {
		page,
	} ) => {
		const { posts, release, errors } = await answerWith( page, {
			step: 2,
			applicationId: APPLICATION_ID,
		} );
		await openForm( page );

		await applyButton( page ).click();
		await expect( applyButton( page ) ).toBeDisabled();
		release();

		await expect(
			page.locator( '.paidy-completed-message' )
		).toBeVisible();
		await expect(
			page.locator( '.paidy-completed-message code' )
		).toHaveText( APPLICATION_ID );
		expect( posts ).toHaveLength( 1 );
		expect(
			(
				posts[ 0 ].woocommerce_paidy_on_boarding_settings as {
					currentStep: number;
				}
			 ).currentStep
		).toBe( 2 );
		expect( errors ).toEqual( [] );
	} );

	test( 'keeps the form and shows an error when the server could not send it', async ( {
		page,
	} ) => {
		const { posts, release, errors } = await answerWith( page, {
			step: 1,
			applicationId: '',
		} );
		await openForm( page );

		await applyButton( page ).click();
		// A second click while the first is pending sends nothing.
		await applyButton( page ).click( { force: true } );
		release();

		await expect(
			page.locator( '.components-snackbar' ).filter( {
				hasText: /could not be sent|送信できませんでした/,
			} )
		).toBeVisible();
		await expect( page.locator( '.paidy-completed-message' ) ).toHaveCount(
			0
		);
		await expect( applyButton( page ) ).toBeEnabled();
		expect( posts ).toHaveLength( 1 );
		expect( errors ).toEqual( [] );
	} );

	test( 'keeps the form and shows an error when the save request fails', async ( {
		page,
	} ) => {
		const errors: string[] = [];
		page.on( 'pageerror', ( err ) => errors.push( err.message ) );
		await page.route( isRoute( GATEWAY ), ( route: Route ) =>
			route.fulfill( { json: { id: 'paidy', enabled: false } } )
		);
		await page.route( isRoute( SETTINGS ), async ( route: Route ) => {
			const method =
				route.request().headers()[ 'x-http-method-override' ] ??
				route.request().method();
			await ( method === 'GET'
				? route.fulfill( {
						json: {
							woocommerce_paidy_on_boarding_settings:
								application( 1 ),
							paidy_application_id: '',
						},
				  } )
				: route.fulfill( {
						status: 500,
						json: { code: 'internal_server_error' },
				  } ) );
		} );
		await openForm( page );

		await applyButton( page ).click();

		await expect(
			page.locator( '.components-snackbar' ).filter( {
				hasText: /could not be sent|送信できませんでした/,
			} )
		).toBeVisible();
		await expect( page.locator( '.paidy-completed-message' ) ).toHaveCount(
			0
		);
		await expect( applyButton( page ) ).toBeEnabled();
		expect( errors ).toEqual( [] );
	} );
} );
