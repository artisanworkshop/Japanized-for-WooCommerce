/**
 * E2E tests: the edition of an affected copy on the Security tab (#395)
 *
 * The GET answer of the findings is the tests site's own, with V-01 failed
 * and `vulnerabilities` replaced by page.route(): no sync runs and nothing
 * is downloaded. The tab sends no other request in these tests.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SECURITY_TAB = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=security`;
const FINDINGS = '/jp4wc/v1/security/findings';
const NOW = Math.floor( Date.now() / 1000 );

type Check = {
	check_id: string;
	requirement: string;
	severity: string;
	status: string;
};

/**
 * Returns an affected copy with one High record.
 *
 * @param slug   Slug.
 * @param name   Name.
 * @param change Values to add (an edition label).
 * @return The copy, as the findings GET gives it.
 */
const item = ( slug: string, name: string, change: object = {} ) => ( {
	type: 'plugin',
	slug,
	name,
	version: '2.4.2.26',
	manage_url: `${ BASE_URL }/wp-admin/plugins.php`,
	vulnerabilities: [
		{
			id: `00000000-0000-4000-8000-${ slug.length
				.toString()
				.padStart( 12, '0' ) }`,
			title: `${ name } <= 2.4.2 - Cross-Site Scripting`,
			reference:
				'https://www.wordfence.com/threat-intel/vulnerabilities/',
			rating: 'High',
			score: 7.2,
			patched: true,
			patched_versions: [ '2.4.3' ],
		},
	],
	...change,
} );

/**
 * Opens the Security tab with the copies given as the affected software.
 *
 * @param page  Page.
 * @param items Affected copies.
 * @return The page errors.
 */
const openWith = async (
	page: Page,
	items: ReturnType< typeof item >[]
): Promise< string[] > => {
	const errors: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	await page.route(
		( url ) =>
			( url.searchParams.get( 'rest_route' ) ??
				decodeURIComponent( url.pathname ).replace(
					/^.*\/wp-json/,
					''
				) ) === FINDINGS,
		async ( route: Route ) => {
			expect( route.request().method() ).toBe( 'GET' );
			const real = ( await ( await route.fetch() ).json() ) as {
				checks?: Check[];
			} & Record< string, unknown >;
			// The tab lists the records only while V-01 failed.
			const checks = ( real.checks ?? [] ).filter(
				( check ) => check.check_id !== 'V-01'
			);
			checks.push( {
				check_id: 'V-01',
				requirement: 'vuln',
				severity: 'high',
				status: 'fail',
			} );
			await route.fulfill( {
				json: {
					...real,
					enabled: true,
					checks,
					vulnerabilities: {
						version: '2026-12-11.1',
						generated_at: new Date( NOW * 1000 ).toISOString(),
						stale: false,
						copyrights: [],
						attribution: '',
						count: items.length,
						max_severity: 'High',
						items,
					},
				},
			} );
		}
	);
	await login( page, BASE_URL );
	await page.goto( SECURITY_TAB );
	await expect(
		page.getByRole( 'button', { name: 'Re-check now' } )
	).toBeVisible();
	return errors;
};

/**
 * Returns the table cell of an affected copy.
 *
 * @param page Page.
 * @param name Name of the copy.
 * @return The cell.
 */
const cellOf = ( page: Page, name: string ) =>
	page.locator( 'td', { has: page.getByRole( 'link', { name } ) } );

test.describe( 'edition of an affected copy (#395)', () => {
	test( 'the label follows the version, as text; copies without one show none', async ( {
		page,
	} ) => {
		const errors = await openWith( page, [
			item( 'labeled', 'Labeled Plugin', {
				edition_label: 'Labeled (vendor / <b>Pro</b>)',
			} ),
			item( 'unknown', 'Unknown Edition', { edition_label: '' } ),
			// Findings saved by 3.4.1 have no edition_label.
			item( 'saved', 'Saved By 3.4.1' ),
		] );

		const labeled = cellOf( page, 'Labeled Plugin' );
		await expect( labeled ).toContainText(
			'2.4.2.26Edition: Labeled (vendor / <b>Pro</b>)Labeled Plugin <= 2.4.2'
		);
		await expect( labeled.locator( 'b' ) ).toHaveCount( 0 );

		await expect( cellOf( page, 'Unknown Edition' ) ).toBeVisible();
		await expect( cellOf( page, 'Saved By 3.4.1' ) ).toBeVisible();
		await expect(
			page.locator( 'td' ).filter( { hasText: 'Edition:' } )
		).toHaveCount( 1 );
		expect( errors ).toEqual( [] );
	} );
} );
