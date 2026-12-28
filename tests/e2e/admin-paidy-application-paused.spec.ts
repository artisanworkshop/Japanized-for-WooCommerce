/**
 * E2E tests: applying for Paidy is paused (#454)
 *
 * While the intermediary that takes the applications is not available, the
 * wizard and the Paidy settings screen say so instead of offering the
 * application, and a store that has not applied enters its API keys on the
 * settings screen. An application that was sent keeps its own display.
 *
 * The tests read the switch as the site has it (off by default) and are
 * skipped once applications resume. GET /wp/v2/settings is answered here and
 * every write of it is stopped: saving the onboarding settings can send an
 * application to the production intermediary.
 */
import { execSync } from 'child_process';
import { test, expect, type Page, type Route } from '@playwright/test';
import {
	ADMIN_USER,
	deletePaidyApplication,
	login,
	storePaidyApplication,
} from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const PAIDY_SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=wc-settings&tab=checkout&section=paidy`;
const MANUAL_ENTRY = `${ PAIDY_SETTINGS }&wizard=false`;
const WIZARD = `${ BASE_URL }/wp-admin/admin.php?page=wc-admin&path=%2Fpaidy-on-boarding`;
const SETTINGS = '/wp/v2/settings';
const GATEWAY = '/wc/v3/payment_gateways/paidy';
const PUBLIC_KEY = 'pk_live_e2e_0123456789';
const SECRET_KEY = 'sk_live_e2e_0123456789';

const SCREENS: [ string, string ][] = [
	[ 'the wizard', WIZARD ],
	[ 'the Paidy settings screen', PAIDY_SETTINGS ],
];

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
 * Answers the wizard's requests with a step and records every write.
 *
 * @param page         Page.
 * @param step         Wizard step, or null for a user who may not read the settings.
 * @param options      Options.
 * @param options.hold Hold the answer until `release()` is called.
 * @return The methods of the writes, a release for the held answer, and the page errors.
 */
const answerWith = async (
	page: Page,
	step: number | null,
	options: { hold?: boolean } = {}
) => {
	const writes: string[] = [];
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
				settings: { environment: { value: '' } },
			},
		} )
	);
	await page.route( isRoute( SETTINGS ), async ( route: Route ) => {
		const method =
			route.request().headers()[ 'x-http-method-override' ] ??
			route.request().method();
		if ( method !== 'GET' ) {
			// Never route.continue() / route.fetch() here: the save can send the application.
			writes.push( method );
			await route.abort();
			return;
		}
		if ( options.hold ) {
			await held;
		}
		await ( null === step
			? route.fulfill( {
					status: 403,
					json: { code: 'rest_forbidden', message: 'Sorry.' },
			  } )
			: route.fulfill( {
					json: {
						woocommerce_paidy_on_boarding_settings: {
							currentStep: step,
						},
						paidy_application_id: 2 === step ? 'WC000000731' : '',
					},
			  } ) );
	} );
	return { writes, release: () => release(), errors };
};

/**
 * Forgets that the admin asked for the key fields, which shows the plain settings for 15 minutes.
 */
const forgetManualEntry = () => {
	execSync(
		`npx wp-env run tests-cli wp eval 'delete_transient( "paidy_manual_settings_" . get_user_by( "login", "${ ADMIN_USER }" )->ID );'`,
		{ cwd: process.cwd(), encoding: 'utf8' }
	);
};

const paused = ( page: Page ) => page.locator( '.paidy-paused-message' );
const offers = ( page: Page ) =>
	page.locator(
		'button.paidy-go-apply, button.paidy-save, button.paidy-setting-step1'
	);
const publicKey = ( page: Page ) =>
	page.locator( '#woocommerce_paidy_api_public_key' );

test.describe( 'Paidy applications are paused', () => {
	test.beforeAll( forgetManualEntry );
	test.afterAll( forgetManualEntry );

	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
		await page.goto( PAIDY_SETTINGS );
		const enabled = await page.evaluate(
			() =>
				(
					window as unknown as {
						paidyForWcSettings: { applicationEnabled: string };
					}
				 ).paidyForWcSettings.applicationEnabled
		);
		test.skip( '' !== enabled, 'The site takes applications.' );
	} );

	for ( const [ screen, url ] of SCREENS ) {
		for ( const step of [ 0, 1 ] ) {
			test( `${ screen } says so on step ${ step }`, async ( {
				page,
			} ) => {
				const { writes, errors } = await answerWith( page, step );
				await page.goto( url );

				await expect( paused( page ) ).toBeVisible();
				await expect( paused( page ) ).toContainText(
					'Applying for Paidy from this plugin is paused for now.'
				);
				await expect( paused( page ) ).toContainText(
					'To apply for Paidy now, please use the Paidy merchant application page.'
				);
				await expect(
					paused( page ).locator( 'a.paidy-merchant-application' )
				).toHaveAttribute( 'href', 'https://paidy.com/merchant/' );
				await expect( offers( page ) ).toHaveCount( 0 );
				expect( writes ).toEqual( [] );
				expect( errors ).toEqual( [] );
			} );
		}

		test( `${ screen } says so before the settings are read`, async ( {
			page,
		} ) => {
			const { release, errors } = await answerWith( page, 0, {
				hold: true,
			} );
			await page.goto( url );

			await expect( paused( page ) ).toBeVisible();
			await expect( offers( page ) ).toHaveCount( 0 );
			release();
			expect( errors ).toEqual( [] );
		} );

		for ( const [ step, name, marker ] of [
			[ 2, 'under-review', '.paidy-completed-message' ],
			[ 3, 'approved', '.paidy-approved-message' ],
			[ 99, 'rejected', '.paidy-rejected-message' ],
		] as [ number, string, string ][] ) {
			test( `${ screen } keeps the ${ name } display`, async ( {
				page,
			} ) => {
				await answerWith( page, step );
				await page.goto( url );

				await expect( page.locator( marker ).first() ).toBeVisible();
				await expect( paused( page ) ).toHaveCount( 0 );
			} );
		}

		test( `${ screen } says so to a user who may not read the settings`, async ( {
			page,
		} ) => {
			await answerWith( page, null );
			await page.goto( url );

			await expect( paused( page ) ).toBeVisible();
			await expect( offers( page ) ).toHaveCount( 0 );
		} );
	}

	test( 'the wizard says so when the gateway settings cannot be read', async ( {
		page,
	} ) => {
		await answerWith( page, 0 );
		await page.route( isRoute( GATEWAY ), ( route: Route ) =>
			route.fulfill( {
				status: 500,
				json: { code: 'error', message: 'Error.' },
			} )
		);
		const failed = page.waitForResponse(
			( response ) =>
				isRoute( GATEWAY )( new URL( response.url() ) ) &&
				500 === response.status()
		);
		await page.goto( WIZARD );
		// The message can show before the answer: look once the screen has it.
		await failed;
		await page.evaluate(
			() =>
				new Promise( ( resolve ) =>
					window.requestAnimationFrame( () =>
						window.requestAnimationFrame( resolve )
					)
				)
		);

		await expect( paused( page ) ).toBeVisible();
	} );

	test( 'the wizard links to the API key entry', async ( { page } ) => {
		await answerWith( page, 0 );
		await page.goto( WIZARD );
		const link = paused( page ).locator( 'a.paidy-enter-api-keys' );
		await expect( link ).toHaveAttribute( 'href', MANUAL_ENTRY );

		await link.click();
		await page.waitForURL( PAIDY_SETTINGS );
		await expect( publicKey( page ) ).toBeVisible();
		forgetManualEntry();
	} );

	test( 'a store without keys enters and saves them under the message', async ( {
		page,
	} ) => {
		await answerWith( page, 0 );
		await page.goto( PAIDY_SETTINGS );
		await expect( paused( page ) ).toBeVisible();
		await expect(
			paused( page ).locator( 'a.paidy-enter-api-keys' )
		).toHaveCount( 0 );
		// The test deletes what it saves, so the site must have no row.
		expect(
			execSync(
				'npx wp-env run tests-cli wp eval \'echo false === get_option( "woocommerce_paidy_settings", false ) ? "no row" : "exists";\'',
				{ cwd: process.cwd(), encoding: 'utf8' }
			)
		).toContain( 'no row' );

		await publicKey( page ).fill( PUBLIC_KEY );
		// Without it the gateway answers the save with an error of its own.
		await page
			.locator( '#woocommerce_paidy_api_secret_key' )
			.fill( SECRET_KEY );
		try {
			await page.locator( 'button[name="save"]' ).click();
			await expect( page.locator( '#message.updated' ) ).toBeVisible();
			await page.goto( PAIDY_SETTINGS );
			await expect( publicKey( page ) ).toHaveValue( PUBLIC_KEY );
			await expect( publicKey( page ) ).toBeVisible();
			await expect( paused( page ) ).toHaveCount( 0 );
		} finally {
			execSync(
				'npx wp-env run tests-cli wp option delete woocommerce_paidy_settings',
				{ cwd: process.cwd(), encoding: 'utf8' }
			);
		}
	} );

	test.describe( 'on a store that has applied', () => {
		test.beforeAll( () => storePaidyApplication( 2, 'WC000000731' ) );
		test.afterAll( deletePaidyApplication );

		for ( const [ screen, url ] of [
			...SCREENS,
			[ 'the dashboard notice', `${ BASE_URL }/wp-admin/index.php` ],
		] ) {
			test( `${ screen } shows the review to a user who may not read the settings`, async ( {
				page,
			} ) => {
				await answerWith( page, null );
				// By its status: the page beforeEach() left can still be reading them.
				const refused = page.waitForResponse(
					( response ) =>
						isRoute( SETTINGS )( new URL( response.url() ) ) &&
						403 === response.status()
				);
				await page.goto( url );
				await refused;

				const review = page.locator( '.paidy-completed-message' );
				await expect( review ).toBeVisible();
				await expect(
					review.locator( 'a.paidy-enter-api-keys' )
				).toHaveAttribute( 'href', MANUAL_ENTRY );
				await expect( paused( page ) ).toHaveCount( 0 );
			} );
		}

		test( 'the Paidy settings screen does not say so while the settings are read', async ( {
			page,
		} ) => {
			const { release } = await answerWith( page, 2, { hold: true } );
			await page.goto( PAIDY_SETTINGS );

			await expect(
				page.locator( '.paidy-completed-message' )
			).toBeVisible();
			await expect( paused( page ) ).toHaveCount( 0 );
			await expect( publicKey( page ) ).toBeHidden();
			release();
		} );
	} );
} );
