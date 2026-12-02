/**
 * E2E tests: the one-line pointers to paid options on the Security tab (#352)
 *
 * The GET answer of the findings is the tests site's own, with the checks and
 * `suggestions` replaced by page.route(): the server decides who may see the
 * lines (JP4WC_Recommendations::security_tab(), covered by PHPUnit: the
 * capability, the admin in Japanese, "Hide recommendations", JP4WC PRO), so
 * the tests do not depend on the tests site's locale, settings or results.
 * Nothing is posted: the free check is never run here.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SECURITY_TAB = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=security`;
const FINDINGS = '/jp4wc/v1/security/findings';
const SETTINGS_ROUTE = '/jp4wc/v1/settings';
const SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings`;
const NOW = Math.floor( Date.now() / 1000 );

const PRO_URL =
	'https://wc4jp-pro.work/product/jp4wc-pro/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=pro&utm_content=security-v04-v1';
const SERVICE_URL =
	'https://wc4jp-pro.work/product/security-for-woocommerce/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=security&utm_content=security-bottom-v1';
const V04_TITLE =
	'Automatic updates of WordPress security releases and plugins';

type Suggestions = { pro: boolean; security: boolean } | undefined;

const CHECKS: Array< [ string, string, string ] > = [
	[ 'V-02', 'vuln', 'medium' ],
	[ 'V-04', 'vuln', 'medium' ],
	[ 'A-01', 'admin', 'medium' ],
	[ 'A-03', 'admin', 'low' ],
	[ 'D-03', 'data', 'medium' ],
	[ 'M-02', 'malware', 'medium' ],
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
 * Returns the part of the findings that says which checks failed.
 *
 * @param failed IDs of the checks that failed; the others passed.
 * @return Values of the findings.
 */
const findingsWith = ( failed: string[] ) => {
	const checks = CHECKS.map( ( [ id, requirement, severity ] ) => ( {
		check_id: id,
		requirement,
		severity,
		status: failed.includes( id ) ? 'fail' : 'pass',
	} ) );
	const requirements = Object.fromEntries(
		[ 'vuln', 'admin', 'data', 'malware' ].map( ( key ) => {
			const own = checks.filter( ( check ) => check.requirement === key );
			const fail = own.filter(
				( check ) => check.status === 'fail'
			).length;
			return [
				key,
				{
					score: fail > 0 ? 90 : 100,
					status: fail > 0 ? 'action' : 'pass',
					pass: own.length - fail,
					fail,
					unknown: 0,
				},
			];
		} )
	);
	return {
		enabled: true,
		checked_at: NOW - 3600,
		score: {
			total: failed.length > 0 ? 90 : 100,
			vuln: requirements.vuln.score,
			admin: requirements.admin.score,
			data: requirements.data.score,
			malware: requirements.malware.score,
		},
		requirements,
		checks,
		vulnerabilities: null,
	};
};

/**
 * Opens the Security tab with the checks that failed and the suggestions the
 * server allows, and waits until the answer is on screen.
 *
 * @param page        Page.
 * @param failed      IDs of the checks that failed; the others passed.
 * @param suggestions `suggestions` of the answer; undefined leaves the key
 *                    out, as an earlier version's server does.
 * @return The page errors and the hosts other than the site's that were asked.
 */
const openWith = async (
	page: Page,
	failed: string[],
	suggestions: Suggestions
) => {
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
	await page.route( isRoute( FINDINGS ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'GET' );
		const real = ( await ( await route.fetch() ).json() ) as Record<
			string,
			unknown
		>;
		delete real.suggestions;
		await route.fulfill( {
			json: {
				...real,
				...findingsWith( failed ),
				...( suggestions ? { suggestions } : {} ),
			},
		} );
	} );

	const answered = page.waitForResponse( ( response ) =>
		isRoute( FINDINGS )( new URL( response.url() ) )
	);
	await page.goto( SECURITY_TAB );
	await answered;
	await expect(
		page.getByRole( 'heading', { name: 'Items that need action' } )
	).toBeVisible();
	await settle( page );
	return { errors, otherHosts };
};

/**
 * Answers the findings with failed checks and, as the server does, with
 * suggestions only while "Hide recommendations" is not saved as on; the
 * settings route keeps what is saved, so the site's settings stay as they are.
 *
 * @param page Page.
 * @return The settings posted.
 */
const withSavedSetting = async ( page: Page ) => {
	const saved: Record< string, unknown >[] = [];
	let hidden = '';
	await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
		if ( route.request().method() !== 'POST' ) {
			const real = ( await ( await route.fetch() ).json() ) as Record<
				string,
				unknown
			>;
			await route.fulfill( {
				json: { ...real, 'hide-recommendations': hidden },
			} );
			return;
		}
		const posted = route.request().postDataJSON() as Record<
			string,
			unknown
		>;
		saved.push( posted );
		hidden = String( posted[ 'hide-recommendations' ] ?? hidden );
		await route.fulfill( { json: posted } );
	} );
	await page.route( isRoute( FINDINGS ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'GET' );
		const real = ( await ( await route.fetch() ).json() ) as Record<
			string,
			unknown
		>;
		const shown = hidden !== '1';
		await route.fulfill( {
			json: {
				...real,
				...findingsWith( [ 'V-04', 'A-01' ] ),
				suggestions: { pro: shown, security: shown },
			},
		} );
	} );
	return saved;
};

const lines = ( page: Page ) => page.locator( '.jp4wc-security-suggestion' );
const proLine = ( page: Page ) =>
	page.locator( '.jp4wc-security-suggestion.is-pro' );
const serviceLine = ( page: Page ) =>
	page.locator( '.jp4wc-security-suggestion.is-security' );
const v04Row = ( page: Page ) =>
	page.locator( '.jp4wc-security-findings tbody tr', {
		hasText: V04_TITLE,
	} );

test.describe( 'paid options on the Security tab (#352)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	test( 'V-04 failed: PRO after the way to fix it, the service at the bottom', async ( {
		page,
	} ) => {
		const { errors, otherHosts } = await openWith(
			page,
			[ 'V-04', 'A-01' ],
			{ pro: true, security: true }
		);

		await expect( lines( page ) ).toHaveCount( 2 );

		// In the "How to fix" cell of the V-04 row, after the way to fix it yourself.
		const cell = v04Row( page ).locator( 'td' ).nth( 3 );
		await expect(
			cell.locator( '.jp4wc-security-suggestion' )
		).toHaveCount( 1 );
		await expect( cell ).toContainText(
			/^Turn on automatic updates for every plugin.+Paid plugin by Artisan Workshop LLC/s
		);
		const proLink = proLine( page ).getByRole( 'link' );
		await expect( proLink ).toHaveAttribute( 'href', PRO_URL );
		await expect( proLink ).toHaveAttribute( 'target', '_blank' );
		await expect( proLink ).toHaveAttribute( 'rel', 'noopener noreferrer' );

		await expect( serviceLine( page ) ).toContainText(
			'Paid service by Artisan Workshop LLC'
		);
		const serviceLink = serviceLine( page ).getByRole( 'link' );
		await expect( serviceLink ).toHaveAttribute( 'href', SERVICE_URL );
		await expect( serviceLink ).toHaveAttribute( 'target', '_blank' );

		// Never inside the table of the checks, the free check's panel or "All checks".
		await expect(
			page.locator( '.jp4wc-security-findings .is-security' )
		).toHaveCount( 0 );
		await expect( page.locator( '.jp4wc-scan' ) ).toBeVisible();
		await expect(
			page.locator( '.jp4wc-scan .jp4wc-security-suggestion' )
		).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'All checks' } ).click();
		await expect(
			page.locator( '.jp4wc-security-checks' )
		).not.toHaveCount( 0 );
		await expect( lines( page ) ).toHaveCount( 2 );
		await expect(
			page.locator( '.jp4wc-security-checks .jp4wc-security-suggestion' )
		).toHaveCount( 0 );

		// The service line comes after the free check's panel and the Save button.
		const order = await page.evaluate( () => {
			const position = ( selector: string ) =>
				document.querySelector( selector )?.getBoundingClientRect()
					.top ?? -1;
			return {
				scan: position( '.jp4wc-scan' ),
				footer: position(
					'.jp4wc-security-settings .jp4wc-settings-footer'
				),
				service: position( '.jp4wc-security-suggestion.is-security' ),
				credits: position( '.jp4wc-security-credits' ),
			};
		} );
		expect( order.scan ).toBeGreaterThan( -1 );
		expect( order.footer ).toBeGreaterThan( order.scan );
		expect( order.service ).toBeGreaterThan( order.footer );
		expect( order.credits ).toBeGreaterThan( order.service );

		// Showing the lines asks nothing of the seller's site.
		expect( otherHosts ).not.toContain( 'wc4jp-pro.work' );
		expect( errors ).toEqual( [] );
	} );

	test( 'another check failed: only the service at the bottom', async ( {
		page,
	} ) => {
		const { errors } = await openWith( page, [ 'A-01', 'M-02' ], {
			pro: true,
			security: true,
		} );

		await expect( serviceLine( page ) ).toHaveCount( 1 );
		await expect( proLine( page ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	test( 'JP4WC PRO is active: V-04 gets no line', async ( { page } ) => {
		const { errors } = await openWith( page, [ 'V-04' ], {
			pro: false,
			security: true,
		} );

		await expect( v04Row( page ) ).toHaveCount( 1 );
		await expect( proLine( page ) ).toHaveCount( 0 );
		await expect( serviceLine( page ) ).toHaveCount( 1 );
		expect( errors ).toEqual( [] );
	} );

	test( 'no check failed: no line', async ( { page } ) => {
		const { errors } = await openWith( page, [], {
			pro: true,
			security: true,
		} );

		await expect( page.getByText( 'No items need action.' ) ).toBeVisible();
		await expect( lines( page ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	for ( const [ name, suggestions ] of [
		[
			'the server allows none (recommendations hidden, another admin language)',
			{ pro: false, security: false },
		],
		[ 'the server does not say (an earlier version)', undefined ],
	] as Array< [ string, Suggestions ] > ) {
		test( `${ name }: no line beside failed checks`, async ( { page } ) => {
			const { errors } = await openWith(
				page,
				[ 'V-04', 'A-01' ],
				suggestions
			);

			await expect( v04Row( page ) ).toHaveCount( 1 );
			await expect( lines( page ) ).toHaveCount( 0 );
			expect( errors ).toEqual( [] );
		} );
	}

	test( 'the lines follow "Hide recommendations" as saved, not as edited', async ( {
		page,
	} ) => {
		const saved = await withSavedSetting( page );
		await page.goto( SETTINGS );
		await page
			.getByRole( 'checkbox', { name: 'Hide recommendations' } )
			.check();

		// Edited but not saved: the server still allows the lines.
		await page.getByRole( 'tab', { name: 'Security' } ).click();
		await expect( lines( page ) ).toHaveCount( 2 );

		// Saved from this tab: the findings are read again, without the lines.
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect.poll( () => saved.length ).toBe( 1 );
		expect( saved[ 0 ][ 'hide-recommendations' ] ).toBe( '1' );
		await expect( lines( page ) ).toHaveCount( 0 );
		await expect( v04Row( page ) ).toHaveCount( 1 );

		// Turned off again but not saved: still hidden when the tab is opened again.
		await page.getByRole( 'tab', { name: 'General' } ).click();
		await page
			.getByRole( 'checkbox', { name: 'Hide recommendations' } )
			.uncheck();
		await page.getByRole( 'tab', { name: 'Security' } ).click();
		const answered = page.waitForResponse( ( response ) =>
			isRoute( FINDINGS )( new URL( response.url() ) )
		);
		await expect( v04Row( page ) ).toHaveCount( 1 );
		await answered.catch( () => {} );
		await settle( page );
		await expect( lines( page ) ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect.poll( () => saved.length ).toBe( 2 );
		await expect( lines( page ) ).toHaveCount( 2 );
	} );
} );
