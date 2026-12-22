/**
 * E2E tests: "Hide cash on delivery for local pickup" (#425)
 *
 * With the setting on, a switch to local pickup takes COD, COD for
 * Subscriptions and the COD fee off the checkout, and a switch back to
 * delivery brings them back, on the Checkout block and the classic checkout.
 * The Checkout block has no code of this plugin for it: it offers the methods
 * in the `payment_methods` of each cart response.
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
	getCheckoutPageId,
	setCheckoutPageId,
	addProductToCart,
	wpFetch,
} from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';

/** Settings of this plugin the spec changes. */
const SETTING_KEYS = [
	'cod2',
	'cod-hide-for-pickup',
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
		cod2: '1',
		'cod-hide-for-pickup': '1',
		extra_charge_name: FEE_NAME,
		extra_charge_amount: '330',
		extra_charge_max_cart_value: '0',
	} );
	for ( const id of [ 'cod', 'cod2', 'bacs' ] ) {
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
		title: 'Classic Checkout (pickup)',
		slug: 'classic-checkout-pickup',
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
const blockFee = ( page: Page ) =>
	page.locator( '.wc-block-components-totals-fees' );
const blockTab = ( page: Page, name: RegExp ) =>
	page
		.locator( '.wc-block-checkout__shipping-method' )
		.getByRole( 'radio', { name } );

for ( const gateway of [ 'cod', 'cod2' ] ) {
	test( `Checkout block: ${ gateway } and its fee follow the switch between Ship and Pickup`, async ( {
		page,
	} ) => {
		await openBlockCheckout( page );
		await blockTab( page, /Ship/ ).click();
		await blockMethod( page, gateway ).check();
		if ( gateway === 'cod' ) {
			await expect( blockFee( page ) ).toContainText( FEE_NAME );
		}
		// Let the answers to these two pass, so that the next one is the pickup's.
		await page.waitForTimeout( 2_500 );
		await page.waitForLoadState( 'networkidle' );

		// The answer to the switch itself has no fee, before another method is sent.
		const answer = page.waitForResponse(
			( res ) =>
				res.url().includes( 'select-shipping-rate' ) ||
				( res.url().includes( '/batch' ) &&
					( res.request().postData() ?? '' ).includes(
						'select-shipping-rate'
					) )
		);
		await blockTab( page, /Pickup/ ).click();
		const body = await ( await answer ).json();
		const cart = body.responses ? body.responses[ 0 ].body : body;
		expect( cart.fees ).toEqual( [] );
		expect( cart.payment_methods ).not.toContain( gateway );

		await expect( blockMethod( page, 'cod' ) ).toHaveCount( 0 );
		await expect( blockMethod( page, 'cod2' ) ).toHaveCount( 0 );
		await expect( blockMethod( page, 'bacs' ) ).toBeChecked();
		await expect( blockFee( page ) ).toHaveCount( 0 );

		// Opened with pickup selected, the page still offers both after a switch.
		await page.waitForLoadState( 'networkidle' );
		await page.reload();
		await expect( blockTab( page, /Pickup/ ) ).toBeChecked();
		await expect( blockMethod( page, 'bacs' ) ).toBeVisible();
		await expect( blockMethod( page, 'cod' ) ).toHaveCount( 0 );
		await expect( blockMethod( page, 'cod2' ) ).toHaveCount( 0 );

		await blockTab( page, /Ship/ ).click();
		await expect( blockMethod( page, 'cod' ) ).toBeVisible();
		await expect( blockMethod( page, 'cod2' ) ).toBeVisible();
		await blockMethod( page, gateway ).check();
		if ( gateway === 'cod' ) {
			await expect( blockFee( page ) ).toContainText( FEE_NAME );
		}
	} );
}

/**
 * Switch the shipping on the classic checkout and check what it offers.
 *
 * @param page Page on the store.
 */
async function switchOnClassicCheckout( page: Page ): Promise< void > {
	await addProductToCart( page, BASE_URL, productId );
	await page.goto( classicPage.link );
	await page.waitForLoadState( 'networkidle' );

	const rate = ( method: string ) =>
		page.locator( `input[name^="shipping_method"][value^="${ method }:"]` );
	const method = ( id: string ) =>
		page.locator( `input[name="payment_method"][value="${ id }"]` );
	const fee = page.locator( 'tr.fee', { hasText: FEE_NAME } );

	await rate( 'free_shipping' ).check();
	await page.waitForLoadState( 'networkidle' );
	await page.locator( 'label[for="payment_method_cod"]' ).click();
	await expect( fee ).toHaveCount( 1 );

	await rate( 'local_pickup' ).check();
	await expect( method( 'cod' ) ).toHaveCount( 0 );
	await expect( method( 'cod2' ) ).toHaveCount( 0 );
	await expect( method( 'bacs' ) ).toHaveCount( 1 );
	await expect( fee ).toHaveCount( 0 );

	await rate( 'free_shipping' ).check();
	await expect( method( 'cod' ) ).toHaveCount( 1 );
	await expect( method( 'cod2' ) ).toHaveCount( 1 );
	await page.waitForLoadState( 'networkidle' );
	await page.locator( 'label[for="payment_method_cod"]' ).click();
	await expect( fee ).toHaveCount( 1 );
}

test( 'classic checkout: COD and its fee follow the switch between delivery and local pickup', async ( {
	page,
	request,
} ) => {
	// The script that recalculates the fee for the chosen method loads only
	// when the store's checkout page has no Checkout block.
	const checkoutPageId = await getCheckoutPageId( request, BASE_URL );
	await setCheckoutPageId( request, BASE_URL, classicPage.id );
	try {
		await switchOnClassicCheckout( page );
	} finally {
		await setCheckoutPageId( request, BASE_URL, checkoutPageId );
	}
} );

test( 'the setting on the Payment tab is saved and read back', async ( {
	page,
	request,
} ) => {
	await setJp4wcSettings( request, BASE_URL, { 'cod-hide-for-pickup': '' } );
	await login( page, BASE_URL );
	await page.goto(
		`${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=payment`
	);
	const toggle = page.getByLabel( 'Hide cash on delivery for local pickup', {
		exact: true,
	} );
	await expect( toggle ).not.toBeChecked( { timeout: 15_000 } );
	await toggle.click();
	await page.getByRole( 'button', { name: 'Save Settings' } ).click();
	await expect( page.locator( '.jp4wc-settings-snackbars' ) ).toContainText(
		'Settings saved successfully'
	);
	expect(
		( await getJp4wcSettings( request, BASE_URL ) )[ 'cod-hide-for-pickup' ]
	).toBe( '1' );

	await page.reload();
	await expect( toggle ).toBeChecked( { timeout: 15_000 } );
} );
