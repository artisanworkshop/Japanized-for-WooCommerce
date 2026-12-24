<?php
/**
 * Tests for the webhook URL the Paidy screens tell the store to register at Paidy.
 *
 * Paidy completes an order through the webhook when the buyer closes the browser before the
 * thank-you page. The settings screen always showed /wp-json/paidy/v1/order/, which does not
 * reach the webhook with plain permalinks (a 404, or the home page with a 200 that Paidy takes
 * as delivered), and the approved screen added /wp-json/ to an address that already ended in
 * it, a 404 with pretty permalinks (issue #443).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * WC_Paidy_Webhook_Url_Test
 */
class WC_Paidy_Webhook_Url_Test extends WP_UnitTestCase {

	/**
	 * Script handles of the two screens that get the URL.
	 */
	const HANDLES = array( 'paidy-admin-setting-script', 'paidy-on-boarding-script' );

	/**
	 * Load the classes the plugin loads only in the admin.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once dirname( __DIR__, 2 ) . '/includes/gateways/paidy/class-wc-paidy-settings-controller.php';
		foreach ( array( 'WC_Gateway_Paidy', 'WC_Paidy_Admin_Wizard', 'WC_Paidy_Settings_Controller', 'WC_Paidy_Endpoint' ) as $class_name ) {
			$this->assertTrue( class_exists( $class_name ), "$class_name should be loadable." );
		}
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		unset( $_GET['section'], $_GET['path'] );
		$this->forget_scripts();
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Back to the front end.
		$this->set_permalink_structure( '' );
		parent::tearDown();
	}

	/**
	 * Forget the scripts and styles of the two screens.
	 */
	private function forget_scripts() {
		foreach ( self::HANDLES as $handle ) {
			wp_dequeue_script( $handle );
			wp_deregister_script( $handle );
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}
	}

	/**
	 * The description of "About Webhook" on the gateway's settings screen.
	 *
	 * @return string
	 */
	private function description() {
		$gateway = new WC_Gateway_Paidy();

		return $gateway->form_fields['webhook']['description'];
	}

	/**
	 * The URL each screen shows, by screen.
	 *
	 * @return array<string, string>
	 */
	private function shown_urls() {
		$this->assertSame( 1, preg_match( '#<strong>(.*)</strong>#', $this->description(), $matches ) );
		$urls = array( 'settings' => html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' ) );

		$this->forget_scripts();
		set_current_screen( 'woocommerce_page_wc-settings' );
		$_GET['section'] = 'paidy';
		( new WC_Paidy_Settings_Controller() )->paidy_admin_settings_scripts( 'woocommerce_page_wc-settings' );

		$wizard       = ( new ReflectionClass( 'WC_Paidy_Admin_Wizard' ) )->newInstanceWithoutConstructor();
		$_GET['path'] = $wizard->get_screen_id();
		$wizard->wc_admin_paidy_on_boarding_scripts();

		foreach ( self::HANDLES as $handle ) {
			$data = (string) wp_scripts()->get_data( $handle, 'data' );
			$this->assertSame( 1, preg_match( '#var paidyForWcSettings = (\{.*\});#', $data, $matches ), $handle );
			$settings = json_decode( $matches[1], true );
			$this->assertArrayHasKey( 'webhookUrl', $settings, $handle );
			$urls[ $handle ] = $settings['webhookUrl'];
		}

		return $urls;
	}

	/**
	 * Permalink structures and the URL each one needs, after the home URL.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function permalink_structures() {
		return array(
			// Stores that registered the URL shown up to 3.5.1 see the same one.
			'pretty' => array( '/%postname%/', '/wp-json/paidy/v1/order/' ),
			'plain'  => array( '', '/index.php?rest_route=/paidy/v1/order/' ),
			'index'  => array( '/index.php/%postname%/', '/index.php/wp-json/paidy/v1/order/' ),
		);
	}

	/**
	 * Every screen shows the URL that reaches the webhook with the permalinks of the store.
	 *
	 * @dataProvider permalink_structures
	 *
	 * @param string $structure Permalink structure.
	 * @param string $expected  Expected URL, after the home URL.
	 */
	public function test_the_screens_show_the_url_of_the_webhook( $structure, $expected ) {
		$this->set_permalink_structure( $structure );

		$urls = $this->shown_urls();

		$this->assertCount( 3, $urls );
		foreach ( $urls as $screen => $url ) {
			$this->assertSame( home_url() . $expected, $url, $screen );
		}

		// The URL reaches the webhook: its permission check refuses this unsigned request.
		$request = WP_REST_Request::from_url( $urls['settings'] );
		$this->assertInstanceOf( WP_REST_Request::class, $request );
		$request->set_method( 'POST' );
		// WordPress takes the trailing slash off (rest_api_loaded()).
		$request->set_route( untrailingslashit( $request->get_route() ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'paidy_unauthorized', $response->get_data()['code'] );
	}

	/**
	 * Permalink structures and the URL shown when the gateway is created before $wp_rewrite.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function early_permalink_structures() {
		$structures = $this->permalink_structures();
		// The address without index.php is wrong here, but no worse than up to 3.5.1.
		$structures['index'][1] = '/wp-json/paidy/v1/order/';

		return $structures;
	}

	/**
	 * Code that loads the gateways at plugins_loaded, before WordPress creates $wp_rewrite,
	 * gets no fatal error from rest_url().
	 *
	 * @dataProvider early_permalink_structures
	 *
	 * @param string $structure Permalink structure.
	 * @param string $expected  Expected URL, after the home URL.
	 */
	public function test_the_gateway_can_be_created_before_wp_rewrite( $structure, $expected ) {
		$this->set_permalink_structure( $structure );
		$wp_rewrite = $GLOBALS['wp_rewrite'];

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back in finally.
		try {
			$GLOBALS['wp_rewrite'] = null;
			$description           = $this->description();
		} finally {
			$GLOBALS['wp_rewrite'] = $wp_rewrite;
		}
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertStringContainsString( '<strong>' . esc_html( home_url( $expected ) ) . '</strong>', $description );
	}

	/**
	 * A plugin can add to the URL (rest_url filter): the settings screen prints it escaped.
	 */
	public function test_the_settings_screen_escapes_the_url() {
		$add_markup = static function ( $url ) {
			return $url . '?a=1&b=<i>2</i>';
		};
		add_filter( 'rest_url', $add_markup );
		$description = $this->description();
		remove_filter( 'rest_url', $add_markup );

		$this->assertStringContainsString( '?a=1&amp;b=&lt;i&gt;2&lt;/i&gt;</strong>', $description );
		$this->assertStringNotContainsString( '<i>', $description );
	}

	/**
	 * The scripts show the URL from the server and build none: the approved screen joined two.
	 */
	public function test_the_scripts_build_no_url() {
		$root = dirname( __DIR__, 2 );
		foreach ( array( 'admin', 'wizard' ) as $script ) {
			$source = (string) file_get_contents( "$root/assets/js/build/paidy/$script/paidy.js" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this plugin.
			$this->assertStringContainsString( 'webhookUrl', $source, $script );
			$this->assertStringNotContainsString( 'paidy/v1/order', $source, $script );
		}
	}
}
