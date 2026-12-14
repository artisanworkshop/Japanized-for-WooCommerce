/**
 * E2E tests: empty required items of the Specified Commercial Transaction Law (#375, #376)
 *
 * The Commercial Law tab lists the required items left empty in the form, and
 * the [jp4wc_law] page shows visitors the items entered, while only users who
 * can manage WooCommerce see the empty ones above the table.
 */
import { test, expect } from '@playwright/test';
import {
	login,
	wpFetch,
	getJp4wcSettings,
	setJp4wcSettings,
} from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=law`;

// Every item entered except Location and Payment method, which are required.
// Location holds ideographic spaces only, which both the tab and the page count as empty.
const VALUES: Record< string, string > = {
	'law-shop-name': 'Sample Shop',
	'law-company-name': 'Sample Company',
	'law-owner-name': 'Taro Yamada',
	'law-manager-name': 'Hanako Yamada',
	'law-location': '\u3000\u3000',
	'law-contact': 'info@example.com',
	'law-tel': '03-0000-0000',
	'law-price': 'Shown on each product page',
	'law-payment': '',
	'law-purchase': 'From the cart page',
	'law-delivery': 'Within 3 days',
	'law-cost': 'Shipping 600 yen',
	'law-return': 'Within 8 days of delivery',
	'law-special': 'None',
};

let saved: Record< string, unknown > = {};
let pageId = 0;
let pageLink = '';

test.beforeAll( async ( { request } ) => {
	const current = await getJp4wcSettings( request, BASE_URL );
	saved = Object.fromEntries(
		Object.keys( VALUES ).map( ( key ) => [ key, current[ key ] ?? '' ] )
	);
	await setJp4wcSettings( request, BASE_URL, VALUES );

	const created = await wpFetch( request, BASE_URL, 'pages', 'POST', {
		title: 'JP4WC law notation E2E',
		content: '[jp4wc_law]',
		status: 'publish',
	} );
	pageId = created.id;
	pageLink = created.link;
} );

test.afterAll( async ( { request } ) => {
	await setJp4wcSettings( request, BASE_URL, saved );
	if ( pageId ) {
		await wpFetch(
			request,
			BASE_URL,
			`pages/${ pageId }?force=true`,
			'DELETE'
		);
	}
} );

test( 'the Commercial Law tab lists the required items left empty', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( SETTINGS );

	const items = page.locator( '.jp4wc-law-missing-notice li' );
	await expect( items ).toHaveText( [ 'Location', 'Payment method' ], {
		timeout: 15_000,
	} );

	// The list follows the form, before it is saved.
	await page.getByLabel( 'Location', { exact: true } ).fill( 'Tokyo' );
	await expect( items ).toHaveText( [ 'Payment method' ] );
	await page
		.getByLabel( 'Payment method', { exact: true } )
		.fill( ' \u3000' );
	await expect( items ).toHaveText( [ 'Payment method' ] );
	await page
		.getByLabel( 'Payment method', { exact: true } )
		.fill( 'Credit card' );
	await expect( page.locator( '.jp4wc-law-missing-notice' ) ).toHaveCount(
		0
	);
} );

test( 'the Telephone field explains that the law asks for it', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( SETTINGS );

	await expect(
		page.getByText(
			'Mail-order sellers are asked by law to show a telephone number.',
			{ exact: false }
		)
	).toBeVisible( { timeout: 15_000 } );
} );

test( 'visitors see the items entered and no notice', async ( { page } ) => {
	await page.goto( pageLink );

	const table = page.locator( '.jp4wc-law table' );
	await expect( table ).toBeVisible();
	await expect( table.locator( 'th' ) ).toContainText( [
		'Shop Name',
		'Contact',
	] );
	await expect( table.locator( 'th', { hasText: 'Location' } ) ).toHaveCount(
		0
	);
	await expect( page.locator( '.jp4wc-law-notice' ) ).toHaveCount( 0 );
} );

test( 'a store manager sees the empty items above the table', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( pageLink );

	const notice = page.locator( '.jp4wc-law-notice' );
	await expect( notice.locator( 'li' ) ).toHaveText( [
		'Location',
		'Payment method',
	] );
	await expect( notice.locator( 'a' ) ).toHaveAttribute(
		'href',
		`${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=law`
	);
	await expect( page.locator( '.jp4wc-law table' ) ).toBeVisible();
} );
