/**
 * E2E tests: "Hide pay at store for delivery orders" (#436)
 *
 * With the setting on, Pay at store shows on the checkout only while local
 * pickup is selected, on the Checkout block and the classic checkout. The
 * Checkout block has no code of this plugin for it: it offers the methods in
 * the `payment_methods` of each cart response.
 */
import {
	test,
	expect,
	type Page,
	type APIRequestContext,
} from '@playwright/test';
import {
	login,
	getBasicAuth,
	createProduct,
	deleteProduct,
	getJp4wcSettings,
	setJp4wcSettings,
	addProductToCart,
	getCheckoutPageId,
	setCheckoutPageId,
	wpFetch,
} from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';

/** Settings of this plugin the spec changes. */
const SETTING_KEYS = [
	'atstore',
	'atstore-hide-for-delivery',
	'extra_charge_name',
	'extra_charge_amount',
	'extra_charge_max_cart_value',
];

const FEE_NAME = 'COD fee (e2e)';

const PICKUP_OPTIONS = [ 'pickup_location_settings', 'pickup_locations' ];

type Json = Record< string, any >; // eslint-disable-line @typescript-eslint/no-explicit-any

/**
 * Call a REST route as the admin and fail on an error answer.
 *
 * @param request Request context.
 * @param method  HTTP method.
 * @param path    Path under /wp-json/.
 * @param data    JSON body.
 */
async function rest(
	request: APIRequestContext,
	method: string,
	path: string,
	data?: object
): Promise< any > {
	// eslint-disable-line @typescript-eslint/no-explicit-any
	const res = await request.fetch( `${ BASE_URL }/wp-json/${ path }`, {
		method,
		headers: { Authorization: `Basic ${ getBasicAuth() }` },
		data,
	} );
	expect( res.ok(), `${ method } ${ path }: ${ res.status() }` ).toBe( true );
	return res.json();
}

let productId: number;
let classicPage: { id: number; link: string };
let pickupMethod: string;
let savedSettings: Json;
let savedPickup: Json;
const savedGateways: Json = {};

test.beforeAll( async ( { request } ) => {
	const settings = await getJp4wcSettings( request, BASE_URL );
	savedSettings = Object.fromEntries(
		SETTING_KEYS.map( ( key ) => [ key, settings[ key ] ] )
	);
	await setJp4wcSettings( request, BASE_URL, {
		atstore: '1',
		'atstore-hide-for-delivery': '1',
		extra_charge_name: FEE_NAME,
		extra_charge_amount: '330',
		extra_charge_max_cart_value: '0',
	} );
	for ( const id of [ 'atstore', 'bacs', 'cod' ] ) {
		savedGateways[ id ] = (
			await rest( request, 'GET', `wc/v3/payment_gateways/${ id }` )
		 ).enabled;
		await rest( request, 'PUT', `wc/v3/payment_gateways/${ id }`, {
			enabled: true,
		} );
	}

	// The Checkout block's own pickup locations.
	const site = await rest( request, 'GET', 'wp/v2/settings' );
	savedPickup = Object.fromEntries(
		PICKUP_OPTIONS.map( ( key ) => [ key, site[ key ] ] )
	);
	await rest( request, 'POST', 'wp/v2/settings', {
		pickup_location_settings: {
			enabled: 'yes',
			title: 'Pickup',
			tax_status: 'none',
			cost: '',
		},
		pickup_locations: [
			{
				name: 'Main store',
				enabled: true,
				details: '',
				address: {
					address_1: '1-1 Chiyoda',
					city: 'Chiyoda',
					state: 'JP13',
					postcode: '100-0001',
					country: 'JP',
				},
			},
		],
	} );

	// A local pickup beside the free shipping of the zone that matches first.
	const zones: Json[] = await rest( request, 'GET', 'wc/v3/shipping/zones' );
	const [ zone ] = zones
		.filter( ( { id } ) => id !== 0 )
		.sort( ( a, b ) => a.order - b.order || a.id - b.id );
	const methods = `wc/v3/shipping/zones/${ zone.id }/methods`;
	const method = await rest( request, 'POST', methods, {
		method_id: 'local_pickup',
	} );
	pickupMethod = `${ methods }/${ method.instance_id }`;

	productId = await createProduct( request, BASE_URL );
	classicPage = ( await wpFetch( request, BASE_URL, 'pages', 'POST', {
		title: 'Classic Checkout (pay at store)',
		slug: 'classic-checkout-atstore',
		status: 'publish',
		content:
			'<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->',
	} ) ) as { id: number; link: string };
} );

test.afterAll( async ( { request } ) => {
	await deleteProduct( request, BASE_URL, productId );
	await wpFetch(
		request,
		BASE_URL,
		`pages/${ classicPage.id }?force=true`,
		'DELETE'
	);
	await rest( request, 'DELETE', `${ pickupMethod }?force=true` );
	await rest( request, 'POST', 'wp/v2/settings', savedPickup );
	for ( const [ id, enabled ] of Object.entries( savedGateways ) ) {
		await rest( request, 'PUT', `wc/v3/payment_gateways/${ id }`, {
			enabled,
		} );
	}
	await setJp4wcSettings( request, BASE_URL, savedSettings );
} );

/**
 * Open the Checkout block with a filled-in address.
 *
 * @param page Page.
 */
async function openBlockCheckout( page: Page ): Promise< void > {
	await addProductToCart( page, BASE_URL, productId );
	await page.goto( `${ BASE_URL }/checkout/` );
	await page.waitForLoadState( 'networkidle' );
	await page.evaluate( async () => {
		const address = {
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
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		await ( window as any ).wp.apiFetch( {
			path: '/wc/store/v1/cart/update-customer',
			method: 'POST',
			data: {
				billing_address: { ...address, email: 'taro@example.com' },
				shipping_address: address,
			},
		} );
	} );
	await page.reload();
	await page.waitForLoadState( 'networkidle' );
}

const blockMethod = ( page: Page, id: string ) =>
	page.locator( `#radio-control-wc-payment-method-options-${ id }` );
const blockTab = ( page: Page, name: RegExp ) =>
	page
		.locator( '.wc-block-checkout__shipping-method' )
		.getByRole( 'radio', { name } );

// The block sends a newly chosen method about 1.5 s later. A switch between Ship
// and Pickup, or an order, sent before the answer is undone or refused, with any
// method and this setting off as well.
const chooseAtStore = async ( page: Page ) => {
	await blockMethod( page, 'atstore' ).check();
	await page.waitForTimeout( 2_500 );
	await page.waitForLoadState( 'networkidle' );
};

test( 'Checkout block: Pay at store follows the switch between Ship and Pickup, and a pickup is ordered with it', async ( {
	page,
	request,
} ) => {
	await openBlockCheckout( page );
	await blockTab( page, /Ship/ ).click();
	await expect( blockMethod( page, 'atstore' ) ).toHaveCount( 0 );
	await page.waitForLoadState( 'networkidle' );

	// Opened with a delivery selected, the page still offers it after a switch.
	await page.reload();
	await expect( blockTab( page, /Ship/ ) ).toBeChecked();
	await expect( blockMethod( page, 'bacs' ) ).toBeVisible();
	await expect( blockMethod( page, 'atstore' ) ).toHaveCount( 0 );
	await blockTab( page, /Pickup/ ).click();
	await chooseAtStore( page );

	// Back to a delivery, the selected method goes.
	await blockTab( page, /Ship/ ).click();
	await expect( blockMethod( page, 'atstore' ) ).toHaveCount( 0 );
	await expect( blockMethod( page, 'bacs' ) ).toBeChecked();

	await page.waitForLoadState( 'networkidle' );
	await blockTab( page, /Pickup/ ).click();
	await chooseAtStore( page );
	await page.getByRole( 'button', { name: 'Place Order' } ).click();
	await page.waitForURL( /order-received\/\d+/, { timeout: 30_000 } );

	const [ , orderId ] = page.url().match( /order-received\/(\d+)/ )!;
	const order = await rest( request, 'GET', `wc/v3/orders/${ orderId }` );
	await rest( request, 'DELETE', `wc/v3/orders/${ orderId }?force=true` );
	expect( order.payment_method ).toBe( 'atstore' );
	expect( order.status ).toBe( 'on-hold' );
	expect( order.shipping_lines[ 0 ].method_id ).toBe( 'local_pickup' );
} );

test( 'classic checkout: Pay at store follows the switch between delivery and local pickup', async ( {
	page,
} ) => {
	await addProductToCart( page, BASE_URL, productId );
	await page.goto( classicPage.link );
	await page.waitForLoadState( 'networkidle' );

	const rate = ( method: string ) =>
		page.locator( `input[name^="shipping_method"][value^="${ method }:"]` );
	const method = ( id: string ) =>
		page.locator( `input[name="payment_method"][value="${ id }"]` );

	await rate( 'local_pickup' ).check();
	await expect( method( 'atstore' ) ).toHaveCount( 1 );
	await page.waitForLoadState( 'networkidle' );

	await rate( 'free_shipping' ).check();
	await expect( method( 'atstore' ) ).toHaveCount( 0 );
	await expect( method( 'bacs' ) ).toHaveCount( 1 );
	await page.waitForLoadState( 'networkidle' );

	await rate( 'local_pickup' ).check();
	await expect( method( 'atstore' ) ).toHaveCount( 1 );
} );

test( 'classic checkout: the COD fee shows once COD takes the place of Pay at store', async ( {
	page,
	request,
} ) => {
	// The fee script loads only where the checkout page is not the block.
	const checkoutPageId = await getCheckoutPageId( request, BASE_URL );
	await setCheckoutPageId( request, BASE_URL, classicPage.id );
	// COD is then the first method left for a delivery.
	await rest( request, 'PUT', 'wc/v3/payment_gateways/bacs', {
		enabled: false,
	} );
	try {
		await addProductToCart( page, BASE_URL, productId );
		await page.goto( classicPage.link );
		await page.waitForLoadState( 'networkidle' );
		const fee = page.locator( '#order_review tr.fee' );

		await page
			.locator( 'input[name^="shipping_method"][value^="local_pickup:"]' )
			.check();
		await page.locator( '#payment_method_atstore' ).check();
		await page.waitForLoadState( 'networkidle' );
		await expect( fee ).toHaveCount( 0 );

		await page
			.locator(
				'input[name^="shipping_method"][value^="free_shipping:"]'
			)
			.check();
		await expect( page.locator( '#payment_method_atstore' ) ).toHaveCount(
			0
		);
		await expect( page.locator( '#payment_method_cod' ) ).toBeChecked();
		await expect( fee ).toContainText( FEE_NAME );
		await expect(
			page.locator(
				'input[name^="shipping_method"][value^="free_shipping:"]'
			)
		).toBeFocused();
	} finally {
		await rest( request, 'PUT', 'wc/v3/payment_gateways/bacs', {
			enabled: true,
		} );
		await setCheckoutPageId( request, BASE_URL, checkoutPageId );
	}
} );

test( 'classic checkout: methods that take turns do not update the checkout forever', async ( {
	page,
	request,
} ) => {
	const checkoutPageId = await getCheckoutPageId( request, BASE_URL );
	await setCheckoutPageId( request, BASE_URL, classicPage.id );
	try {
		// Each answer offers only the method the last one did not, as when the
		// fee of a method takes the total past the limit of that method.
		let updates = 0;
		await page.route( /wc-ajax=update_order_review/, ( route ) => {
			const id = updates++ % 2 ? 'cod' : 'atstore';
			return route.fulfill( {
				json: {
					result: 'success',
					messages: '',
					reload: false,
					fragments: {
						'.woocommerce-checkout-payment': `<div id="payment" class="woocommerce-checkout-payment"><ul class="wc_payment_methods payment_methods methods"><li><input id="payment_method_${ id }" type="radio" class="input-radio" name="payment_method" value="${ id }" checked></li></ul></div>`,
					},
				},
			} );
		} );
		await addProductToCart( page, BASE_URL, productId );
		await page.goto( classicPage.link );

		// The one of the page load, and two more.
		await expect.poll( () => updates ).toBe( 3 );
		await page.waitForTimeout( 1_500 );
		expect( updates ).toBe( 3 );
	} finally {
		await setCheckoutPageId( request, BASE_URL, checkoutPageId );
	}
} );

test( 'the setting on the Payment tab is saved and read back', async ( {
	page,
	request,
} ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'atstore-hide-for-delivery': '',
	} );
	await login( page, BASE_URL );
	await page.goto(
		`${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=payment`
	);
	const toggle = page.getByLabel( 'Hide pay at store for delivery orders', {
		exact: true,
	} );
	await expect( toggle ).not.toBeChecked( { timeout: 15_000 } );
	await toggle.click();
	await page.getByRole( 'button', { name: 'Save Settings' } ).click();
	await expect( page.locator( '.jp4wc-settings-snackbars' ) ).toContainText(
		'Settings saved successfully'
	);
	expect(
		( await getJp4wcSettings( request, BASE_URL ) )[
			'atstore-hide-for-delivery'
		]
	).toBe( '1' );

	await page.reload();
	await expect( toggle ).toBeChecked( { timeout: 15_000 } );
} );
