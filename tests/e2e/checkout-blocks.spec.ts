/**
 * E2E tests: Block Checkout — yomigana and delivery fields
 *
 * Tests that yomigana fields appear correctly in the WooCommerce Checkout block,
 * are positioned after the name fields (via CSS order), and show validation errors
 * when required fields are empty; and that the delivery date and time show only
 * for a cart that needs shipping (#370).
 *
 * Prerequisite: a Checkout Block page must be accessible at /checkout-block-test/
 * (created in beforeAll via the WP REST API).
 */
import { test, expect, Page } from '@playwright/test';
import {
	createProduct,
	deleteProduct,
	enablePaymentGateway,
	setupFreeShippingZone,
	deleteAllOrders,
	setJp4wcSettings,
	addProductToCart,
	wpFetch,
} from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';

let productId: number;
let checkoutPageId: number;

/** Both delivery fields on and required, with one time zone. */
const DELIVERY_REQUIRED = {
	'delivery-date': '1',
	'delivery-date-required': '1',
	'delivery-time-zone': '1',
	'delivery-time-zone-required': '1',
	timeZones: [ { start_time: '14:00', end_time: '16:00' } ],
};

/** The delivery settings of a fresh install. */
const DELIVERY_OFF = {
	'delivery-date': '',
	'delivery-date-required': '',
	'delivery-time-zone': '',
	'delivery-time-zone-required': '',
	timeZones: [],
};

/** A Japanese address the Store API accepts for billing and shipping. */
const ADDRESS = {
	first_name: 'Taro',
	last_name: 'Yamada',
	company: '',
	address_1: '1-1 Chiyoda',
	address_2: '',
	city: 'Chiyoda',
	state: 'JP13',
	postcode: '100-0001',
	country: 'JP',
	phone: '0312345678',
};

const DELIVERY_SELECTS =
	'select[id*="delivery-date"], select[id*="delivery-time"]';
const PLACE_ORDER_BUTTON = '.wc-block-components-checkout-place-order-button';

/**
 * Store the guest's addresses in the session through the Store API, then
 * reload so the Checkout block starts with a filled-in form.
 *
 * @param page Page showing the Checkout block.
 */
async function fillAddressesAndReload( page: Page ): Promise< void > {
	// Wait for the block's own requests first: WooCommerce 11.3 refuses a
	// checkout request when the session changed after it loaded it.
	await page.waitForLoadState( 'networkidle' );
	await page.evaluate( async ( address ) => {
		// The Checkout block's apiFetch carries the Store API nonce.
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		await ( window as any ).wp.apiFetch( {
			path: '/wc/store/v1/cart/update-customer',
			method: 'POST',
			data: {
				billing_address: { ...address, email: 'taro@example.com' },
				shipping_address: address,
			},
		} );
	}, ADDRESS );
	await page.reload();
	await page.waitForLoadState( 'networkidle' );
	await expect( page.locator( PLACE_ORDER_BUTTON ) ).toBeVisible( {
		timeout: 15_000,
	} );
}

/** Minimal WooCommerce Checkout block page content */
const CHECKOUT_BLOCK_CONTENT = `<!-- wp:woocommerce/checkout -->
<div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading">
<!-- wp:woocommerce/checkout-fields-block -->
<div class="wp-block-woocommerce-checkout-fields-block"></div>
<!-- /wp:woocommerce/checkout-fields-block -->
<!-- wp:woocommerce/checkout-totals-block -->
<div class="wp-block-woocommerce-checkout-totals-block"></div>
<!-- /wp:woocommerce/checkout-totals-block -->
</div>
<!-- /wp:woocommerce/checkout -->`;

test.beforeAll( async ( { request } ) => {
	await enablePaymentGateway( request, BASE_URL, 'cod' );
	await setupFreeShippingZone( request, BASE_URL );
	productId = await createProduct( request, BASE_URL );

	// Create a test page with the Checkout block.
	const page = await wpFetch( request, BASE_URL, 'pages', 'POST', {
		title: 'Block Checkout Test',
		slug: 'checkout-block-test',
		status: 'publish',
		content: CHECKOUT_BLOCK_CONTENT,
	} ) as { id: number };
	checkoutPageId = page.id;
} );

test.afterAll( async ( { request } ) => {
	await deleteProduct( request, BASE_URL, productId );
	await deleteAllOrders( request, BASE_URL );

	// Remove the test checkout page.
	if ( checkoutPageId ) {
		await wpFetch( request, BASE_URL, `pages/${ checkoutPageId }?force=true`, 'DELETE' );
	}

	// Restore yomigana and delivery settings.
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '',
		'yomigana-required': '',
		...DELIVERY_OFF,
	} );
} );

// ---------------------------------------------------------------------------
// Yomigana field visibility
// ---------------------------------------------------------------------------

test( 'yomigana fields are visible in Block Checkout when option is enabled', async ( { page, request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '1',
		'yomigana-required': '',
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( `${ BASE_URL }/checkout-block-test/` );

	await expect(
		page.locator( 'input[id*="yomigana_last_name"], input[id*="yomigana_first_name"]' ).first(),
	).toBeVisible( { timeout: 15_000 } );
} );

test( 'yomigana fields are NOT rendered when option is disabled', async ( { page, request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '',
		'yomigana-required': '',
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( `${ BASE_URL }/checkout-block-test/` );
	await page.waitForLoadState( 'networkidle' );

	await expect(
		page.locator( 'input[id*="yomigana_last_name"]' ),
	).toHaveCount( 0 );
} );

// ---------------------------------------------------------------------------
// Yomigana CSS order (field position)
// ---------------------------------------------------------------------------

test( 'yomigana fields appear after the name fields in the address form', async ( { page, request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '1',
		'yomigana-required': '',
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( `${ BASE_URL }/checkout-block-test/` );

	// Standard last-name field: WC Blocks uses id like "billing-last-name" or
	// "shipping-last-name"; fall back to autocomplete attribute if needed.
	const lastNameInput = page.locator(
		'input[id*="last-name"]:not([id*="yomigana"]), input[id*="last_name"]:not([id*="yomigana"]), input[autocomplete*="family-name"]',
	).first();
	const yomiganaInput = page.locator( 'input[id*="yomigana_last_name"]' ).first();

	await expect( lastNameInput ).toBeVisible( { timeout: 15_000 } );
	await expect( yomiganaInput ).toBeVisible();

	// Yomigana should appear below (higher Y position) than the name field.
	const nameBox     = await lastNameInput.boundingBox();
	const yomiganaBox = await yomiganaInput.boundingBox();

	expect( nameBox ).not.toBeNull();
	expect( yomiganaBox ).not.toBeNull();
	expect( yomiganaBox!.y ).toBeGreaterThan( nameBox!.y );
} );

// ---------------------------------------------------------------------------
// Yomigana validation (Block Checkout)
// ---------------------------------------------------------------------------

test( 'required yomigana shows validation error when submitted empty', async ( { page, request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '1',
		'yomigana-required': '1',
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( `${ BASE_URL }/checkout-block-test/` );

	// Wait for block checkout to render.
	await page.waitForLoadState( 'networkidle' );

	// Fill required standard fields but intentionally leave yomigana empty.
	await page.locator( 'input[id*="last-name"]:not([id*="yomigana"]), input[id*="last_name"]:not([id*="yomigana"]), input[autocomplete*="family-name"]' )
		.first().fill( 'Tanaka' ).catch( () => {} );
	await page.locator( 'input[id*="first-name"]:not([id*="yomigana"]), input[id*="first_name"]:not([id*="yomigana"]), input[autocomplete*="given-name"]' )
		.first().fill( 'Shohei' ).catch( () => {} );
	await page.locator( 'input[type="email"], input[autocomplete*="email"]' )
		.first().fill( 'test@example.com' ).catch( () => {} );

	// Attempt to place the order.
	await page.locator(
		'button[type="submit"].wc-block-components-checkout-place-order-button, ' +
		'button.wc-block-checkout__submit-button, ' +
		'button:has-text("Place Order")',
	).first().click( { timeout: 15_000 } ).catch( () => {} );

	// Should show error (required yomigana not filled) and stay on checkout.
	await expect( page ).not.toHaveURL( /order-received/, { timeout: 8_000 } );
	await expect(
		page.locator( '.wc-block-components-validation-error, [role="alert"], .wc-block-store-notice' ).first(),
	).toBeVisible( { timeout: 10_000 } );
} );

// ---------------------------------------------------------------------------
// Delivery fields and carts that need no shipping (#370)
// ---------------------------------------------------------------------------

test( 'required delivery fields are hidden for a cart that needs no shipping, and the order goes through', async ( {
	page,
	request,
} ) => {
	await setJp4wcSettings( request, BASE_URL, {
		yomigana: '',
		'yomigana-required': '',
		...DELIVERY_REQUIRED,
	} );
	const downloadId = await createProduct( request, BASE_URL, {
		name: 'PDF guide',
		price: '500',
		virtual: true,
	} );

	try {
		await addProductToCart( page, BASE_URL, downloadId );
		await page.goto( `${ BASE_URL }/checkout-block-test/` );
		await expect( page.locator( PLACE_ORDER_BUTTON ) ).toBeVisible( {
			timeout: 15_000,
		} );
		await fillAddressesAndReload( page );

		// The order fields render with the block, so they would be here by now.
		await expect( page.locator( DELIVERY_SELECTS ) ).toHaveCount( 0 );

		await page.locator( PLACE_ORDER_BUTTON ).click();
		await expect( page ).toHaveURL( /order-received/, { timeout: 20_000 } );
	} finally {
		await deleteProduct( request, BASE_URL, downloadId );
	}
} );

test( 'required delivery fields are shown and enforced for a cart that needs shipping', async ( {
	page,
	request,
} ) => {
	await setJp4wcSettings( request, BASE_URL, {
		yomigana: '',
		'yomigana-required': '',
		...DELIVERY_REQUIRED,
	} );

	await addProductToCart( page, BASE_URL, productId );
	await page.goto( `${ BASE_URL }/checkout-block-test/` );
	await expect( page.locator( PLACE_ORDER_BUTTON ) ).toBeVisible( {
		timeout: 15_000,
	} );
	await fillAddressesAndReload( page );

	await expect( page.locator( DELIVERY_SELECTS ) ).toHaveCount( 2 );

	await page.locator( PLACE_ORDER_BUTTON ).click();
	await expect(
		page.locator( '.wc-block-components-validation-error' ).first()
	).toBeVisible( { timeout: 10_000 } );
	await expect( page ).not.toHaveURL( /order-received/ );
} );
