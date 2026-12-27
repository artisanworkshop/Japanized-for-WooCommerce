/**
 * E2E tests: Classic Checkout (shortcode) flow
 *
 * Covers the core bug regression (#166): after a successful payment,
 * the browser must redirect to the Thank You page — not spin forever.
 *
 * Payment method: COD (no external credentials required)
 */
import { test, expect } from '@playwright/test';
import {
	createPendingOrder,
	createProduct,
	deleteProduct,
	enablePaymentGateway,
	setupFreeShippingZone,
	deleteAllOrders,
	setJp4wcSettings,
	getCheckoutPageId,
	setCheckoutPageId,
	addProductToCart,
	fillClassicCheckoutBilling,
	placeClassicOrder,
	wcGet,
	wpFetch,
} from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';

/** Minimal Classic Checkout page content */
const CLASSIC_CHECKOUT_CONTENT = `<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->`;

let productId: number;
let classicCheckoutPageId: number;
let classicCheckoutUrl: string;

test.beforeAll( async ( { request } ) => {
	await enablePaymentGateway( request, BASE_URL, 'cod' );
	await setupFreeShippingZone( request, BASE_URL );
	productId = await createProduct( request, BASE_URL );

	// Create a test page with the Classic Checkout shortcode.
	const page = await wpFetch( request, BASE_URL, 'pages', 'POST', {
		title: 'Classic Checkout Test',
		slug: 'classic-checkout-test',
		status: 'publish',
		content: CLASSIC_CHECKOUT_CONTENT,
	} ) as { id: number; link: string };
	classicCheckoutPageId = page.id;
	classicCheckoutUrl    = page.link;

	// Ensure delivery date/time is disabled so it does not interfere.
	await setJp4wcSettings( request, BASE_URL, {
		'delivery-date': '',
		'delivery-date-required': '',
		'delivery-time-zone': '',
		'delivery-time-zone-required': '',
	} );
} );

test.afterAll( async ( { request } ) => {
	await deleteProduct( request, BASE_URL, productId );
	await deleteAllOrders( request, BASE_URL );

	if ( classicCheckoutPageId ) {
		await wpFetch( request, BASE_URL, `pages/${ classicCheckoutPageId }?force=true`, 'DELETE' );
	}
} );

// ---------------------------------------------------------------------------
// Bug regression: #166
// ---------------------------------------------------------------------------

test( 'COD payment redirects to Thank You page (regression #166)', async ( { page } ) => {
	await addProductToCart( page, BASE_URL, productId );
	await page.goto( classicCheckoutUrl );
	await page.waitForLoadState( 'domcontentloaded' );

	await page.selectOption( '#billing_country', 'JP' ).catch( () => {} );
	await page.waitForLoadState( 'networkidle' ); // Wait for AJAX to update JP address fields.
	await fillClassicCheckoutBilling( page );
	await page.check( 'input[name="payment_method"][value="cod"]' );

	const orderUrl = await placeClassicOrder( page );

	// placeClassicOrder already asserts redirect to order-received URL.
	expect( orderUrl ).toMatch( /order-received/ );
} );

test( 'Thank You page shows order number', async ( { page } ) => {
	await addProductToCart( page, BASE_URL, productId );
	await page.goto( classicCheckoutUrl );
	await page.waitForLoadState( 'domcontentloaded' );

	await page.selectOption( '#billing_country', 'JP' ).catch( () => {} );
	await page.waitForLoadState( 'networkidle' );
	await fillClassicCheckoutBilling( page );
	await page.check( 'input[name="payment_method"][value="cod"]' );

	await placeClassicOrder( page );

	await expect(
		page.locator( '.woocommerce-order-overview__order strong, .wc-bacs-bank-details-account-number' ).first(),
	).toBeTruthy();
} );

// ---------------------------------------------------------------------------
// Delivery date disabled — must not block checkout
// ---------------------------------------------------------------------------

test( 'checkout succeeds when delivery date option is disabled', async ( { page, request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'delivery-date': '',
		'delivery-date-required': '1',
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( classicCheckoutUrl );
	await page.waitForLoadState( 'domcontentloaded' );

	await page.selectOption( '#billing_country', 'JP' ).catch( () => {} );
	await page.waitForLoadState( 'networkidle' );
	await fillClassicCheckoutBilling( page );
	await page.check( 'input[name="payment_method"][value="cod"]' );

	// Even though required flag is set, the option is disabled → should pass.
	const url = await placeClassicOrder( page );
	expect( url ).toMatch( /order-received/ );
} );

// ---------------------------------------------------------------------------
// Delivery date required — validation must block submission
// ---------------------------------------------------------------------------

test( 'checkout shows error when required delivery date is missing', async ( { page, request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'delivery-date': '1',
		'delivery-date-required': '1',
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( classicCheckoutUrl );
	await page.waitForLoadState( 'domcontentloaded' );

	await page.selectOption( '#billing_country', 'JP' ).catch( () => {} );
	await page.waitForLoadState( 'networkidle' );
	await fillClassicCheckoutBilling( page );
	await page.check( 'input[name="payment_method"][value="cod"]' );

	// Select the "unspecified" placeholder (value "0").
	const dateSelect = page.locator( 'select[name="wc4jp_delivery_date"]' );
	if ( await dateSelect.isVisible() ) {
		await dateSelect.selectOption( '0' );
	}

	await page.click( '#place_order' );

	// Should stay on checkout and show validation error.
	await expect( page ).not.toHaveURL( /order-received/, { timeout: 8_000 } );
	await expect(
		page.locator( '.woocommerce-error, .woocommerce-NoticeGroup-checkout' ),
	).toBeVisible();

	// Restore setting.
	await setJp4wcSettings( request, BASE_URL, {
		'delivery-date': '',
		'delivery-date-required': '',
	} );
} );

// ---------------------------------------------------------------------------
// Delivery time zone required, none to choose — must not block checkout (#447)
// ---------------------------------------------------------------------------

test( 'checkout succeeds without a field when the delivery time zone is required but there is none to choose', async ( {
	page,
	request,
} ) => {
	const time = {
		'delivery-time-zone': '1',
		'delivery-time-zone-required': '1',
		'delivery-time-morning': '',
	};
	const timeZone = page.locator( 'select[name="wc4jp_delivery_time_zone"]' );
	const heading = page.getByRole( 'heading', {
		name: 'Delivery request date and time',
	} );

	// The classic fields show only while the checkout page is not the block.
	const checkoutPageId = await getCheckoutPageId( request, BASE_URL );
	await setCheckoutPageId( request, BASE_URL, classicCheckoutPageId );

	try {
		// With a time zone the field shows, so its absence below means something.
		await setJp4wcSettings( request, BASE_URL, {
			...time,
			timeZones: [ { start_time: '14:00', end_time: '16:00' } ],
		} );
		await addProductToCart( page, BASE_URL, productId );
		await page.goto( classicCheckoutUrl );
		await expect( heading ).toBeVisible();
		await expect( timeZone.locator( 'option' ) ).toHaveCount( 1 );

		await setJp4wcSettings( request, BASE_URL, { ...time, timeZones: [] } );
		await page.goto( classicCheckoutUrl );
		await page.waitForLoadState( 'domcontentloaded' );
		await expect( page.locator( '#place_order' ) ).toBeVisible();
		await expect( heading ).toHaveCount( 0 );
		await expect( timeZone ).toHaveCount( 0 );

		await page.selectOption( '#billing_country', 'JP' ).catch( () => {} );
		await page.waitForLoadState( 'networkidle' );
		await fillClassicCheckoutBilling( page );
		await page.check( 'input[name="payment_method"][value="cod"]' );

		const url = await placeClassicOrder( page );
		expect( url ).toMatch( /order-received/ );
	} finally {
		await setCheckoutPageId( request, BASE_URL, checkoutPageId );
		await setJp4wcSettings( request, BASE_URL, {
			'delivery-time-zone': '',
			'delivery-time-zone-required': '',
			timeZones: [],
		} );
	}
} );

// ---------------------------------------------------------------------------
// Payment link of an order without the required date and time — must not fail (#448)
// ---------------------------------------------------------------------------

test( 'an order without the required delivery date and time is not failed when its payment link is paid', async ( {
	page,
	request,
} ) => {
	const order = await createPendingOrder( request, BASE_URL, productId );
	const status = async () =>
		(
			( await wcGet( request, BASE_URL, `orders/${ order.id }` ) ) as {
				status: string;
			}
		 ).status;

	try {
		await setJp4wcSettings( request, BASE_URL, {
			'delivery-date': '1',
			'delivery-date-required': '1',
			'delivery-time-zone': '1',
			'delivery-time-zone-required': '1',
			timeZones: [ { start_time: '14:00', end_time: '16:00' } ],
		} );
		expect( await status() ).toBe( 'pending' );

		await page.goto( order.paymentUrl );
		await page.check( 'input[name="payment_method"][value="cod"]' );
		await page.click( '#place_order' );

		await expect( page ).toHaveURL(
			new RegExp( `order-received/${ order.id }/` )
		);
		// It was "Order failed" with a "Try again" link, for an order just paid.
		await expect(
			page.getByRole( 'heading', { name: 'Order received' } )
		).toBeVisible();
		expect( await status() ).toBe( 'processing' );
	} finally {
		await setJp4wcSettings( request, BASE_URL, {
			'delivery-date': '',
			'delivery-date-required': '',
			'delivery-time-zone': '',
			'delivery-time-zone-required': '',
			timeZones: [],
		} );
	}
} );
