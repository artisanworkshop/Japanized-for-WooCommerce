/**
 * E2E tests: the "Recommended" box of the settings screen (#349)
 *
 * The box's GET and POST are answered by page.route(), so the tests do not
 * depend on the tests site's locale, theme or orders and close nothing on
 * it. Saving the settings is answered the same way: the site keeps its
 * settings.
 */
import { test, expect, type Page, type Route } from '@playwright/test';
import { login } from './utils/helpers';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8891';
const SETTINGS = `${ BASE_URL }/wp-admin/admin.php?page=jp4wc-settings`;
const RECOMMENDATIONS = '/jp4wc/v1/recommendations';
const DISMISS = '/jp4wc/v1/recommendations/dismiss';
const SETTINGS_ROUTE = '/jp4wc/v1/settings';
const PRO_URL =
	'https://wc4jp-pro.work/product/jp4wc-pro/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=pro&utm_content=settings-top-v1';

type Recommendation = { key: string; url: string } | null;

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
 * Answers the box's requests: GET with the recommendations given in turn
 * (the last one from then on), POST dismiss with null.
 *
 * @param page     Page.
 * @param answers  What GET answers, in turn; a number answers with that status.
 * @param isHidden Whether "Hide recommendations" is saved as on: GET then
 *                 answers null, as the server does.
 * @return The keys posted to dismiss, and the page errors.
 */
const answerWith = async (
	page: Page,
	answers: Array< Recommendation | number >,
	isHidden: () => boolean = () => false
) => {
	const dismissed: unknown[] = [];
	const errors: string[] = [];
	page.on( 'pageerror', ( err ) => errors.push( err.message ) );
	let call = 0;
	await page.route( isRoute( RECOMMENDATIONS ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'GET' );
		if ( isHidden() ) {
			await route.fulfill( { json: { recommendation: null } } );
			return;
		}
		const answer = answers[ Math.min( call++, answers.length - 1 ) ];
		await ( typeof answer === 'number'
			? route.fulfill( { status: answer, json: { code: 'error' } } )
			: route.fulfill( { json: { recommendation: answer } } ) );
	} );
	await page.route( isRoute( DISMISS ), async ( route: Route ) => {
		expect( route.request().method() ).toBe( 'POST' );
		dismissed.push( route.request().postDataJSON()?.key );
		await route.fulfill( { json: { recommendation: null } } );
	} );
	return { dismissed, errors };
};

const box = ( page: Page ) => page.locator( '.jp4wc-recommendation' );

test.describe( 'Recommended box (#349)', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page, BASE_URL );
	} );

	test( 'one box above the tabs, with its provider and a link to a new tab', async ( {
		page,
	} ) => {
		const { errors } = await answerWith( page, [
			{ key: 'pro', url: PRO_URL },
		] );
		await page.goto( SETTINGS );

		await expect( box( page ) ).toHaveCount( 1 );
		await expect( box( page ) ).toContainText(
			'Paid plugin by Artisan Workshop LLC'
		);
		await expect(
			box( page ).getByRole( 'heading', {
				name: 'Japanized for WooCommerce PRO',
			} )
		).toBeVisible();
		const link = box( page ).getByRole( 'link', {
			name: 'View the PRO version',
		} );
		await expect( link ).toHaveAttribute( 'href', PRO_URL );
		await expect( link ).toHaveAttribute( 'target', '_blank' );
		await expect( link ).toHaveAttribute( 'rel', 'noopener noreferrer' );

		// Above the tabs.
		const boxTop = ( await box( page ).boundingBox() )?.y ?? 0;
		const tabsTop =
			( await page.locator( '.jp4wc-settings-tabs' ).boundingBox() )?.y ??
			0;
		expect( boxTop ).toBeLessThan( tabsTop );

		// The paid consultation box under the tabs is gone.
		await expect( page.getByText( 'Woo Agency' ) ).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	test( 'the items added in 3.4.0 show their provider, name and link (#354)', async ( {
		page,
	} ) => {
		const items = [
			{
				key: 'ten',
				url: 'https://shinobiashi.ai/plugins/token-expiry-notifier/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=ten&utm_content=settings-top-v1',
				provider: 'Paid plugin by Shinobiashi Inc.',
				title: 'Token Expiry Notifier',
				button: 'View details',
			},
			{
				key: 'docs',
				url: 'https://wc4jp-pro.work/product/wcpdf-jp-v2/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=docs&utm_content=settings-top-v1',
				provider: 'Paid plugin by Artisan Workshop LLC',
				title: 'Japanized Documents for PDF Invoices & Packing Slips',
				button: 'View details',
			},
			{
				key: 'consult',
				url: 'https://shinobiashi.ai/services/development/?utm_source=jp4wc&utm_medium=plugin-admin&utm_campaign=consult&utm_content=settings-top-v1',
				provider: 'Paid service by Shinobiashi Inc.',
				title: 'Help with building, customizing and maintaining your store',
				button: 'Consult us',
			},
		];
		for ( const item of items ) {
			await page.unrouteAll( { behavior: 'wait' } );
			const { errors } = await answerWith( page, [
				{ key: item.key, url: item.url },
			] );
			await page.goto( SETTINGS );

			await expect( box( page ) ).toHaveCount( 1 );
			await expect( box( page ) ).toContainText( item.provider );
			await expect(
				box( page ).getByRole( 'heading', { name: item.title } )
			).toBeVisible();
			const link = box( page ).getByRole( 'link', {
				name: item.button,
			} );
			await expect( link ).toHaveAttribute( 'href', item.url );
			await expect( link ).toHaveAttribute( 'target', '_blank' );
			expect( errors ).toEqual( [] );
		}
	} );

	test( 'closing it posts its key, and it stays closed after a reload', async ( {
		page,
	} ) => {
		const { dismissed } = await answerWith( page, [
			{ key: 'omotegae', url: 'https://shinobiashi.ai/omotegae/' },
			null,
		] );
		await page.goto( SETTINGS );
		await expect( box( page ) ).toContainText( 'omotegae' );

		await box( page )
			.getByRole( 'button', { name: 'Dismiss this recommendation' } )
			.click();

		await expect( box( page ) ).toHaveCount( 0 );
		await expect.poll( () => dismissed ).toEqual( [ 'omotegae' ] );

		await page.reload();
		await expect(
			page.getByRole( 'button', { name: 'Save Settings' } )
		).toBeVisible();
		await expect( box( page ) ).toHaveCount( 0 );
	} );

	test( 'nothing, and no error, for no item, an unknown key or a failed request', async ( {
		page,
	} ) => {
		for ( const answer of [
			null,
			{ key: 'unknown', url: 'https://wc4jp-pro.work/' },
			{ key: 'pro', url: 'javascript:alert(1)' },
			500,
		] ) {
			await page.unrouteAll( { behavior: 'wait' } );
			const { errors } = await answerWith( page, [ answer ] );
			await page.goto( SETTINGS );
			await expect(
				page.getByRole( 'button', { name: 'Save Settings' } )
			).toBeVisible();
			await expect( box( page ) ).toHaveCount( 0 );
			await expect( page.locator( '.components-notice' ) ).toHaveCount(
				0
			);
			expect( errors ).toEqual( [] );
		}
	} );

	/**
	 * Answers the settings screen's own GET with the hide setting kept here, and
	 * its POST with what was posted, keeping the hide setting posted.
	 *
	 * @param page Page.
	 * @param hide "Hide recommendations" saved at first.
	 * @return The settings posted, and whether the hide setting is saved as on.
	 */
	const settingsWith = async ( page: Page, hide: string ) => {
		const saved: Record< string, unknown >[] = [];
		let current = hide;
		await page.route( isRoute( SETTINGS_ROUTE ), async ( route: Route ) => {
			if ( route.request().method() !== 'POST' ) {
				const real = ( await ( await route.fetch() ).json() ) as Record<
					string,
					unknown
				>;
				await route.fulfill( {
					json: { ...real, 'hide-recommendations': current },
				} );
				return;
			}
			const posted = route.request().postDataJSON() as Record<
				string,
				unknown
			>;
			saved.push( posted );
			current = String( posted[ 'hide-recommendations' ] ?? current );
			await route.fulfill( { json: posted } );
		} );
		return { saved, isHidden: () => current === '1' };
	};

	test( '"Hide recommendations" removes the box once it is saved', async ( {
		page,
	} ) => {
		const { saved, isHidden } = await settingsWith( page, '' );
		await answerWith( page, [ { key: 'pro', url: PRO_URL } ], isHidden );
		await page.goto( SETTINGS );
		await expect( box( page ) ).toHaveCount( 1 );

		await page
			.getByRole( 'checkbox', { name: 'Hide recommendations' } )
			.check();
		// Not saved yet: the server still shows the box.
		await expect( box( page ) ).toHaveCount( 1 );

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();

		await expect.poll( () => saved.length ).toBe( 1 );
		expect( saved[ 0 ][ 'hide-recommendations' ] ).toBe( '1' );
		await expect( box( page ) ).toHaveCount( 0 );
	} );

	test( 'turning "Hide recommendations" off and saving brings the box back', async ( {
		page,
	} ) => {
		const { saved, isHidden } = await settingsWith( page, '1' );
		await answerWith( page, [ { key: 'pro', url: PRO_URL } ], isHidden );
		await page.goto( SETTINGS );
		const toggle = page.getByRole( 'checkbox', {
			name: 'Hide recommendations',
		} );
		await expect( toggle ).toBeChecked();
		await expect( box( page ) ).toHaveCount( 0 );

		await toggle.uncheck();
		await expect( box( page ) ).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();

		await expect.poll( () => saved.length ).toBe( 1 );
		expect( saved[ 0 ][ 'hide-recommendations' ] ).toBe( '' );
		await expect( box( page ) ).toHaveCount( 1 );
	} );
} );
