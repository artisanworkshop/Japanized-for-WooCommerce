/**
 * E2E tests: JP4WC Admin Settings (React UI)
 *
 * Verifies that the settings page loads, toggles persist after save,
 * and the REST API reflects the saved values.
 */
import { test, expect, type Locator } from '@playwright/test';
import { login, getJp4wcSettings, setJp4wcSettings } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';

test.beforeAll( async ( { request } ) => {
	// Start from a known state: everything disabled.
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '',
		'yomigana-required': '',
		'delivery-date': '',
		'delivery-date-required': '',
		'delivery-time-zone': '',
		'delivery-time-zone-required': '',
	} );
} );

test.afterAll( async ( { request } ) => {
	await setJp4wcSettings( request, BASE_URL, {
		'yomigana': '',
		'yomigana-required': '',
		'delivery-date': '',
		'delivery-date-required': '',
	} );
} );

// ---------------------------------------------------------------------------
// Page load
// ---------------------------------------------------------------------------

test( 'settings page loads without JS errors', async ( { page } ) => {
	const jsErrors: string[] = [];
	page.on( 'pageerror', ( err ) => jsErrors.push( err.message ) );

	await login( page, BASE_URL );
	await page.goto( `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings` );

	// React mounts into #jp4wc-admin-settings-root.
	await expect( page.locator( '#jp4wc-admin-settings-root' ) )
		.toBeVisible( { timeout: 15_000 } );

	expect( jsErrors.filter( ( e ) => ! e.includes( 'deprecated' ) ) ).toHaveLength( 0 );
} );

// ---------------------------------------------------------------------------
// Link to JP4WC PRO in the General tab (#351)
// ---------------------------------------------------------------------------

test( 'the General tab links to JP4WC PRO with the campaign parameters only', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings` );

	const link = page.locator( '.jp4wc-pro-notice a' );
	await expect( link ).toHaveAttribute(
		'href',
		'https://wc4jp-pro.work/product/jp4wc-pro/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=pro&utm_content=general-postcode-v1',
		{ timeout: 15_000 }
	);
	await expect( link ).toHaveAttribute( 'target', '_blank' );
} );

// ---------------------------------------------------------------------------
// Field widths (#392)
// ---------------------------------------------------------------------------

/**
 * Returns the rendered width of an element.
 *
 * @param locator Element.
 * @return Width in CSS pixels.
 */
const widthOf = ( locator: Locator ) =>
	locator.evaluate( ( el ) => el.getBoundingClientRect().width );

/**
 * Returns the width of the control that holds a field and the width of the
 * content box of its row.
 *
 * @param field Field.
 * @return Both widths in CSS pixels.
 */
const controlAndRow = ( field: Locator ) =>
	field.evaluate( ( el ) => {
		const control = el.closest( '.components-base-control' ) as HTMLElement;
		const row = control.parentElement as HTMLElement;
		const style = getComputedStyle( row );
		return {
			control: control.getBoundingClientRect().width,
			row:
				row.clientWidth -
				parseFloat( style.paddingLeft ) -
				parseFloat( style.paddingRight ),
		};
	} );

test( 'fields of the same kind have the same width, whatever their help text', async ( {
	page,
} ) => {
	await login( page, BASE_URL );

	// Shipment tab: the help text of "Delivery Term" is much longer than the one of "Start Date".
	await page.goto(
		`${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=shipment`
	);
	const startDate = page.getByLabel( 'Start Date', { exact: true } );
	await startDate.waitFor( { state: 'visible', timeout: 15_000 } );
	expect(
		await widthOf( page.getByLabel( 'Delivery Term', { exact: true } ) )
	).toBe( await widthOf( startDate ) );

	const unspecifiedDate = await widthOf(
		page.getByLabel( 'Unspecified date description', { exact: true } )
	);
	expect(
		await widthOf( page.getByLabel( 'Delivery deadline', { exact: true } ) )
	).toBe( unspecifiedDate );
	expect(
		await widthOf( page.getByLabel( 'Date format', { exact: true } ) )
	).toBe( unspecifiedDate );

	// The control takes its row, so its label is not squeezed to the width of the select.
	const dateFormat = await controlAndRow(
		page.getByLabel( 'Date format', { exact: true } )
	);
	expect( dateFormat.control ).toBe( dateFormat.row );

	// Payment tab: the options of "Includes taxes" are longer than the ones of "Tax Class".
	await page.goto(
		`${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=payment`
	);
	const feeName = page.getByLabel( 'Fee name', { exact: true } );
	await feeName.waitFor( { state: 'visible', timeout: 15_000 } );
	const feeNameWidth = await widthOf( feeName );
	expect(
		await widthOf( page.getByLabel( 'Includes taxes', { exact: true } ) )
	).toBe( feeNameWidth );
	expect(
		await widthOf( page.getByLabel( 'Tax Class', { exact: true } ) )
	).toBe( feeNameWidth );
	expect(
		await widthOf(
			page.getByLabel( 'Maximum cart value to which adding fee', {
				exact: true,
			} )
		)
	).toBe(
		await widthOf(
			page.getByLabel( 'Extra charge amount', { exact: true } )
		)
	);
} );

// The fields of the Commercial Law tab shrank to about 170px before #392 (#379).
const LAW_SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings&tab=law`;

test( 'one-line fields of the Commercial Law tab are 400px wide (#379)', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( LAW_SETTINGS );
	await page
		.getByLabel( 'Shop Name', { exact: true } )
		.waitFor( { state: 'visible', timeout: 15_000 } );

	for ( const label of [
		'Shop Name',
		'Sales company name (company name)',
		'Owner Name',
		'Manager Name',
		'Contact',
		'Telephone',
	] ) {
		const field = page.getByLabel( label, { exact: true } );
		const { control, row } = await controlAndRow( field );
		expect( control, label ).toBe( row );
		expect( await widthOf( field ), label ).toBe( 400 );
	}
} );

test( 'multi-line fields of the Commercial Law tab take the row (#379)', async ( {
	page,
} ) => {
	await login( page, BASE_URL );
	await page.goto( LAW_SETTINGS );
	await page
		.getByLabel( 'Location', { exact: true } )
		.waitFor( { state: 'visible', timeout: 15_000 } );

	for ( const label of [
		'Location',
		'Selling price',
		'Payment method',
		'Product purchase method',
		'Product delivery time',
		'Costs other than product charges',
		'Returns / Cancellations',
		'Special conditions',
	] ) {
		const field = page.getByLabel( label, { exact: true } );
		const { control, row } = await controlAndRow( field );
		expect( control, label ).toBe( row );
		expect( await widthOf( field ), label ).toBe( control );
	}
} );

// ---------------------------------------------------------------------------
// Yomigana setting
// ---------------------------------------------------------------------------

test( 'enabling yomigana in admin persists after page reload', async ( { page, request } ) => {
	await login( page, BASE_URL );
	await page.goto( `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings` );

	// Wait for React to mount.
	await page.locator( '#jp4wc-admin-settings-root' ).waitFor( { state: 'visible', timeout: 15_000 } );

	// The yomigana setting uses ToggleControl with label "Name Yomigana".
	// ToggleControl renders an input[type="checkbox"] inside the toggle wrapper.
	const yomiganaToggle = page
		.locator( '[class*="toggle-control"], [class*="checkbox-control"]' )
		.filter( { hasText: /Name Yomigana/i } )
		.locator( 'input[type="checkbox"]' )
		.first();

	await yomiganaToggle.waitFor( { state: 'attached', timeout: 15_000 } );
	const wasChecked = await yomiganaToggle.isChecked();

	if ( ! wasChecked ) {
		await yomiganaToggle.click();
	}

	// Save the settings via the footer save button.
	await page.locator( '.jp4wc-settings-footer button, button:has-text("Save Settings")' )
		.first()
		.click();
	await page.waitForLoadState( 'networkidle' );

	// Reload and verify the toggle is still on.
	await page.goto( `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings` );
	await page.locator( '#jp4wc-admin-settings-root' ).waitFor( { state: 'visible', timeout: 15_000 } );
	await yomiganaToggle.waitFor( { state: 'attached', timeout: 15_000 } );
	await expect( yomiganaToggle ).toBeChecked();

	// Also verify via REST API — keys are returned without wc4jp- prefix.
	const settings = await getJp4wcSettings( request, BASE_URL );
	expect( settings[ 'yomigana' ] ).toBeTruthy();
} );

// ---------------------------------------------------------------------------
// Delivery date setting
// ---------------------------------------------------------------------------

test( 'REST API reflects delivery date setting saved from admin', async ( { request } ) => {
	// Set via API first, then verify via API.
	await setJp4wcSettings( request, BASE_URL, { 'delivery-date': '1' } );

	const settings = await getJp4wcSettings( request, BASE_URL );
	expect( settings[ 'delivery-date' ] ).toBeTruthy();

	// Disable via API and verify.
	await setJp4wcSettings( request, BASE_URL, { 'delivery-date': '' } );
	const updated = await getJp4wcSettings( request, BASE_URL );
	expect( updated[ 'delivery-date' ] ).toBeFalsy();
} );

// ---------------------------------------------------------------------------
// Settings persistence via REST API round-trip
// ---------------------------------------------------------------------------

test( 'GET /jp4wc/v1/settings returns expected structure', async ( { request } ) => {
	const settings = await getJp4wcSettings( request, BASE_URL );

	// Must be an object with known JP4WC option keys (without wc4jp- prefix).
	expect( typeof settings ).toBe( 'object' );
	expect( settings ).toHaveProperty( 'yomigana' );
	expect( settings ).toHaveProperty( 'delivery-date' );
} );
