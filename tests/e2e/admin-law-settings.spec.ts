/**
 * E2E tests: empty required items of the Specified Commercial Transaction Law (#375, #376),
 * the look of its table (#373) and how the tab says to show it (#377)
 *
 * The Commercial Law tab says how to show its items on a page, with a button
 * that copies the shortcode. It lists the required items left empty in the form, and
 * the [jp4wc_law] page shows visitors the items entered, while only users who
 * can manage WooCommerce see the empty ones above the table. The table brings
 * its own stylesheet, so it has stripes, borders and a label column on any
 * theme, and its labels sit above their values on narrow screens.
 */
import { test, expect, type Page } from '@playwright/test';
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
// Returns is one long line: without a width of its own, the label column would
// shrink to its longest word next to it (#373).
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
	'law-return':
		'Contact us by e-mail within 8 days of delivery. Unused and unopened items can be returned; defective or wrong items are exchanged or refunded at our expense, and the shipping cost of other returns and the transfer fee of the refund are borne by the customer.',
	'law-special': 'None',
};

// A core Table block with stripes loads the core table stylesheet on the page.
const CORE_TABLE = `<!-- wp:table {"className":"is-style-stripes"} -->
<figure class="wp-block-table is-style-stripes"><table><tbody><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr></tbody></table></figure>
<!-- /wp:table -->

<!-- wp:shortcode -->
[jp4wc_law]
<!-- /wp:shortcode -->`;

let saved: Record< string, unknown > = {};
let pageId = 0;
let pageLink = '';
let withTableId = 0;
let withTableLink = '';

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

	const withTable = await wpFetch( request, BASE_URL, 'pages', 'POST', {
		title: 'JP4WC law notation with a Table block E2E',
		content: CORE_TABLE,
		status: 'publish',
	} );
	withTableId = withTable.id;
	withTableLink = withTable.link;
} );

test.afterAll( async ( { request } ) => {
	await setJp4wcSettings( request, BASE_URL, saved );
	for ( const id of [ pageId, withTableId ] ) {
		if ( id ) {
			await wpFetch(
				request,
				BASE_URL,
				`pages/${ id }?force=true`,
				'DELETE'
			);
		}
	}
} );

/**
 * Reads the computed styles of the law table that the tests below check.
 *
 * @param page The page showing the table.
 */
function tableStyle( page: Page ) {
	return page.locator( '.jp4wc-law table' ).evaluate( ( table ) => {
		const style = ( el: Element ) => window.getComputedStyle( el );
		const th = table.querySelector( 'th' ) as HTMLElement;
		const td = table.querySelector( 'td' ) as HTMLElement;
		const rows = table.querySelectorAll( 'tr' );
		const border = ( el: Element ) => ( {
			width: style( el ).borderTopWidth,
			style: style( el ).borderTopStyle,
			color: style( el ).borderTopColor,
		} );
		return {
			thFontSize: parseFloat( style( th ).fontSize ),
			tableWidth: table.getBoundingClientRect().width,
			thWidth: th.getBoundingClientRect().width,
			thDisplay: style( th ).display,
			thAlign: style( th ).textAlign,
			thVerticalAlign: style( th ).verticalAlign,
			thBorder: border( th ),
			tdBorder: border( td ),
			rowBackgrounds: [
				style( rows[ 0 ] ).backgroundColor,
				style( rows[ 1 ] ).backgroundColor,
			],
			overflow: document.documentElement.scrollWidth - window.innerWidth,
		};
	} );
}

const TRANSPARENT = /^(?:transparent|rgba\(0, 0, 0, 0\)|.*\/ 0\))$/;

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

// The tab says how to show its items on a page (#377).
const LAW_GUIDE_URL = 'https://www.no-trouble.caa.go.jp/what/mailorder/';

test( 'the tab shows the shortcode and copies it (#377)', async ( {
	page,
	context,
} ) => {
	await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ], {
		origin: BASE_URL,
	} );
	await login( page, BASE_URL );
	await page.goto( SETTINGS );

	const intro = page.locator( '.jp4wc-law-intro' );
	await expect( intro.locator( 'code' ) ).toHaveText( '[jp4wc_law]', {
		timeout: 15_000,
	} );
	await expect(
		intro.getByText( 'put the shortcode below in a page', { exact: false } )
	).toBeVisible();

	// Start from something else on the clipboard, so a button that copies
	// nothing fails.
	await page.evaluate( () => navigator.clipboard.writeText( 'before' ) );
	await intro.getByRole( 'button', { name: 'Copy the shortcode' } ).click();

	await expect(
		intro.getByRole( 'button', { name: 'Shortcode copied' } )
	).toBeVisible();
	expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toBe(
		'[jp4wc_law]'
	);
} );

test( 'the tab names the HTML the fields take and links to the guide (#377)', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( SETTINGS );

	const intro = page.locator( '.jp4wc-law-intro' );
	await expect(
		intro.getByText(
			'You can also write links (a), line breaks (br) and bold text (strong, b) in HTML.',
			{ exact: false }
		)
	).toBeVisible( { timeout: 15_000 } );

	// ExternalLink adds "(opens in a new tab)" to the name.
	const guide = intro.getByRole( 'link', {
		name: 'Specified Commercial Transactions Act guide: mail order (Consumer Affairs Agency, in Japanese)',
	} );
	await expect( guide ).toHaveAttribute( 'href', LAW_GUIDE_URL );
	await expect( guide ).toHaveAttribute( 'target', '_blank' );
} );

// Each multi-line field gives an example, and all but Selling price and
// Product purchase method also say what to write (#379).
const HELP: Record< string, string > = {
	Location:
		'The address where the business actually operates, with the street number in full. Example: 1-1-1 Chiyoda, Chiyoda-ku, Tokyo 100-0001, Sample Building 3F',
	'Selling price': 'Example: Shown on each product page (tax included).',
	'Payment method':
		'Every way to pay that you accept, and when payment is due. Example: Credit card (when ordering), bank transfer (in advance, within 7 days of the order)',
	'Product purchase method':
		'Example: Add items to the cart, choose a payment method on the checkout page and place the order.',
	'Product delivery time':
		'The number of days until shipping, or the date by which you ship. Example: Shipped within 3 business days of the order (for bank transfer, after the payment is confirmed).',
	'Costs other than product charges':
		'Shipping, fees and any other costs besides the price, as amounts. Example: Shipping (600 yen anywhere in Japan), cash on delivery fee (330 yen)',
	'Returns / Cancellations':
		"Whether you accept returns and, if you do, the conditions such as the deadline, and who pays the shipping. Example: Contact us within 8 days of delivery. The shipping cost of a return for the customer's own reasons is paid by the customer.",
	'Special conditions':
		'Any other conditions of sale, such as a limit on quantities. Example: Up to 3 per customer',
};

test( 'each multi-line field gives an example, most also say what to write (#379)', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( SETTINGS );
	await page
		.getByLabel( 'Location', { exact: true } )
		.waitFor( { state: 'visible', timeout: 15_000 } );

	for ( const [ label, help ] of Object.entries( HELP ) ) {
		await expect(
			page.getByLabel( label, { exact: true } )
		).toHaveAccessibleDescription( help );
	}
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

test( 'the table has stripes, borders and a label column (#373)', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1280, height: 800 } );
	await page.goto( pageLink );

	const style = await tableStyle( page );
	expect( [ 'start', 'left' ] ).toContain( style.thAlign );
	expect( style.thVerticalAlign ).toBe( 'top' );
	for ( const border of [ style.thBorder, style.tdBorder ] ) {
		expect( border.style ).toBe( 'solid' );
		expect( border.width ).toBe( '1px' );
		expect( border.color ).not.toMatch( TRANSPARENT );
	}
	expect( style.rowBackgrounds[ 0 ] ).not.toMatch( TRANSPARENT );
	expect( style.rowBackgrounds[ 1 ] ).toMatch( TRANSPARENT );
	// 9em for the label plus its padding, whatever the theme's font size.
	expect( style.thWidth ).toBeGreaterThanOrEqual( style.thFontSize * 9 );
	expect( style.thWidth ).toBeLessThanOrEqual( style.thFontSize * 11 );
	expect( style.overflow ).toBeLessThanOrEqual( 0 );
} );

test( 'on a narrow screen each label sits above its value (#373)', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 390, height: 800 } );
	await page.goto( pageLink );

	const style = await tableStyle( page );
	expect( style.thDisplay ).toBe( 'block' );
	expect( Math.abs( style.thWidth - style.tableWidth ) ).toBeLessThanOrEqual(
		1
	);
	expect( style.overflow ).toBeLessThanOrEqual( 0 );
} );

test( 'only pages with the table load its stylesheet (#373)', async ( {
	page,
} ) => {
	const stylesheet = page.locator(
		'#jp4wc-law-inline-css, link#jp4wc-law-css'
	);

	await page.goto( pageLink );
	await expect( stylesheet ).toHaveCount( 1 );

	await page.goto( `${ BASE_URL }/` );
	await expect( page.locator( 'body' ) ).toBeVisible();
	await expect( stylesheet ).toHaveCount( 0 );
} );

test( 'a core Table block on the same page leaves the borders (#373)', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 1280, height: 800 } );
	await page.goto( withTableLink );

	// The core stylesheet is there, so the test shows that it does not apply.
	await expect(
		page.locator( '#wp-block-table-inline-css, link#wp-block-table-css' )
	).toHaveCount( 1 );
	const style = await tableStyle( page );
	expect( style.thBorder.color ).not.toMatch( TRANSPARENT );
	expect( style.tdBorder.color ).not.toMatch( TRANSPARENT );
	expect( style.rowBackgrounds[ 0 ] ).not.toMatch( TRANSPARENT );
} );
