/**
 * E2E tests: the under-review display links to the API key entry (#423)
 *
 * Since 3.5.0 the review result does not reach the site (#412), so an
 * application stays under review (step 2) and the store enters the keys it
 * received from Paidy by hand. The Paidy settings screen and the wizard show
 * the same display, with a link to the screen that shows the key fields.
 *
 * GET /wp/v2/settings is answered with step 2 here. Never let a write of it
 * through (route.continue() / route.fetch()): saving the onboarding settings
 * sends an application to the production intermediary. The settings screen
 * hides the key fields by the stored step (#454), so step 2 is also written to
 * the database, past update_option() and its send.
 */
import { execSync } from 'child_process';
import { test, expect, type Page, type Route } from '@playwright/test';
import { ADMIN_USER, login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const PAIDY_SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=wc-settings&tab=checkout&section=paidy`;
const MANUAL_ENTRY = `${ PAIDY_SETTINGS }&wizard=false`;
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
 * Answers the onboarding settings with an application under review.
 *
 * @param page Page.
 */
const underReview = async ( page: Page ) => {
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
		if ( method !== 'GET' ) {
			// Never route.continue() / route.fetch() here: the save sends the application.
			await route.abort();
			return;
		}
		await route.fulfill( {
			json: {
				woocommerce_paidy_on_boarding_settings: { currentStep: 2 },
				paidy_application_id: APPLICATION_ID,
			},
		} );
	} );
};

/**
 * Forgets that the admin asked for the key fields: following the link keeps
 * the plain settings screen for 15 minutes, and the display is not shown then.
 */
const forgetManualEntry = () => {
	execSync(
		`npx wp-env run tests-cli wp eval 'delete_transient( "paidy_manual_settings_" . get_user_by( "login", "${ ADMIN_USER }" )->ID );'`,
		{ cwd: process.cwd(), encoding: 'utf8' }
	);
};

/**
 * Runs PHP on the tests site.
 *
 * @param php Code without single quotes.
 * @return What it printed.
 */
const wpEval = ( php: string ) =>
	execSync( `npx wp-env run tests-cli wp eval '${ php }'`, {
		cwd: process.cwd(),
		encoding: 'utf8',
	} );

/**
 * Rows of an application under review, which the tests site must not have.
 */
const ROWS = '"woocommerce_paidy_on_boarding_settings", "paidy_application_id"';

let applicationStored = false;

/**
 * Stores an application under review, straight into the database.
 */
const storeApplication = () => {
	const printed = wpEval(
		`global $wpdb; foreach ( array( ${ ROWS } ) as $name ) { if ( false !== get_option( $name, false ) ) { echo "exists:" . $name; return; } } ` +
			`$wpdb->insert( $wpdb->options, array( "option_name" => "woocommerce_paidy_on_boarding_settings", "option_value" => serialize( array( "currentStep" => 2 ) ), "autoload" => "on" ) ); ` +
			`$wpdb->insert( $wpdb->options, array( "option_name" => "paidy_application_id", "option_value" => "${ APPLICATION_ID }", "autoload" => "on" ) ); wp_cache_flush(); echo "stored";`
	);
	if ( ! printed.includes( 'stored' ) ) {
		throw new Error(
			`The tests site already has a Paidy application: ${ printed }`
		);
	}
	applicationStored = true;
};

/**
 * Deletes the rows storeApplication() stored, and only those.
 */
const deleteApplication = () => {
	if ( applicationStored ) {
		wpEval( `array_map( "delete_option", array( ${ ROWS } ) );` );
		applicationStored = false;
	}
};

/**
 * Checks the under-review display and its link.
 *
 * @param page Page.
 */
const expectKeyEntryLink = async ( page: Page ) => {
	const message = page.locator( '.paidy-completed-message' );
	await expect( message ).toBeVisible();
	await expect( message.locator( 'code' ) ).toHaveText( APPLICATION_ID );
	await expect( message ).toContainText(
		'We will notify you of the results by email.'
	);
	await expect( message ).toContainText(
		'You do not need to wait for this status to change.'
	);
	await expect( message ).not.toContainText( 'dashboard' );

	const link = message.locator( 'a.paidy-enter-api-keys' );
	await expect( link ).toHaveText( 'Enter the API keys' );
	// The address comes from the server: the script's fallback starts at
	// /wp-admin/, which a site in a subdirectory does not have.
	await expect( link ).toHaveAttribute( 'href', MANUAL_ENTRY );
};

test.describe( 'Paidy under review: API key entry', () => {
	test.beforeAll( storeApplication );
	test.afterAll( () => {
		deleteApplication();
		forgetManualEntry();
	} );

	test.beforeEach( async ( { page } ) => {
		// Before each test, so a retry of the last one starts from the display too.
		forgetManualEntry();
		await login( page, BASE_URL );
		await underReview( page );
	} );

	test( 'the Paidy settings screen links to the key entry', async ( {
		page,
	} ) => {
		await page.goto( PAIDY_SETTINGS );
		await expectKeyEntryLink( page );
		await expect(
			page.locator( '#woocommerce_paidy_api_public_key' )
		).toBeHidden();
	} );

	test( 'the wizard links to the key entry', async ( { page } ) => {
		await page.goto( WIZARD );
		await expectKeyEntryLink( page );
	} );

	test( 'the link opens the Paidy settings with the key fields', async ( {
		page,
	} ) => {
		await page.goto( PAIDY_SETTINGS );
		await page.locator( 'a.paidy-enter-api-keys' ).click();

		await page.waitForURL( PAIDY_SETTINGS );
		await expect(
			page.locator( '#woocommerce_paidy_api_public_key' )
		).toBeVisible();
		await expect( page.locator( '.paidy-completed-message' ) ).toHaveCount(
			0
		);
	} );
} );
