<?php
/**
 * Tests for the COD fee settings the settings endpoint reports.
 *
 * The COD fee reads each setting from the `wc4jp-` option when it exists and
 * from the COD gateway's own settings page otherwise. The settings screen
 * saves back everything the endpoint reports, so the endpoint must report the
 * values in force: reporting a store's gateway-page settings as empty let one
 * click on "Save" wipe its COD fee (#218).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Settings_API_COD_Fee_Test
 */
class JP4WC_Settings_API_COD_Fee_Test extends WP_UnitTestCase {

	/**
	 * Settings endpoint controller.
	 *
	 * @var JP4WC_Settings_API
	 */
	private $api;

	/**
	 * Options this test touches.
	 *
	 * @var string[]
	 */
	private $options = array(
		'woocommerce_cod_settings',
		'jp4wc_tax_class_for_cod',
		'wc4jp-extra_charge_name',
		'wc4jp-extra_charge_amount',
		'wc4jp-extra_charge_max_cart_value',
		'wc4jp-extra_charge_calc_taxes',
		'wc4jp-extra_charge_tax_class',
	);

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'JP4WC_Settings_API' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-settings-api.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Settings_API' ) );
		$this->assertTrue( class_exists( 'JP4WC_COD_Fee' ), 'The plugin must be loaded so the fee settings can be resolved.' );

		$this->api = new JP4WC_Settings_API();
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		// The tax classes WooCommerce creates when installed in English.
		foreach ( array( 'Reduced rate', 'Zero rate' ) as $name ) {
			if ( ! in_array( sanitize_title( $name ), WC_Tax::get_tax_class_slugs(), true ) ) {
				WC_Tax::create_tax_class( $name );
			}
		}
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
		parent::tearDown();
	}

	/**
	 * A store configured on the COD gateway's settings page.
	 */
	private function configure_on_gateway_page() {
		update_option(
			'woocommerce_cod_settings',
			array(
				'enabled'                     => 'yes',
				'extra_charge_name'           => 'COD fee',
				'extra_charge_amount'         => '550',
				'extra_charge_max_cart_value' => '50000',
				'extra_charge_calc_taxes'     => 'tax-incl',
			)
		);
		update_option( 'jp4wc_tax_class_for_cod', 'reduced-rate' );
	}

	/**
	 * What the settings screen receives.
	 *
	 * @return array<string, mixed>
	 */
	private function reported_settings() {
		$response = $this->api->get_settings( new WP_REST_Request( 'GET', '/jp4wc/v1/settings' ) );
		return $response->get_data();
	}

	/**
	 * What the COD fee calculates with.
	 *
	 * @return array<string, mixed>
	 */
	private function settings_in_force() {
		$method = new ReflectionMethod( 'JP4WC_COD_Fee', 'get_cod_fee_settings' );
		return $method->invoke( null );
	}

	public function test_gateway_page_settings_are_reported_when_the_screen_has_none() {
		$this->configure_on_gateway_page();

		$settings = $this->reported_settings();

		$this->assertSame( 'COD fee', $settings['extra_charge_name'] );
		$this->assertSame( '550', $settings['extra_charge_amount'] );
		$this->assertSame( '50000', $settings['extra_charge_max_cart_value'] );
		$this->assertSame( 'tax-incl', $settings['extra_charge_calc_taxes'] );
		$this->assertSame( 'reduced-rate', $settings['extra_charge_tax_class'] );
	}

	/**
	 * The settings screen posts back everything it received. That must keep
	 * the fee as it was, where it used to wipe it.
	 */
	public function test_saving_the_screen_keeps_the_fee_configured_on_the_gateway_page() {
		$this->configure_on_gateway_page();
		$before = $this->settings_in_force();
		$this->assertSame( '550', $before['extra_charge_amount'] );

		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
		$request->set_body_params( $this->reported_settings() );
		$this->api->update_settings( $request );

		$after = $this->settings_in_force();
		$this->assertSame( 'COD fee', $after['extra_charge_name'] );
		$this->assertSame( '550', $after['extra_charge_amount'] );
		$this->assertSame( '50000', $after['extra_charge_max_cart_value'] );
		$this->assertSame( 'tax-incl', $after['extra_charge_calc_taxes'] );
		$this->assertSame( '550', get_option( 'wc4jp-extra_charge_amount' ), 'The value in force is now saved on the screen as well.' );
	}

	/**
	 * A value saved on the screen wins over the gateway page even when it is
	 * empty — clearing the free-above amount on the screen is a choice.
	 */
	public function test_screen_values_win_over_the_gateway_page_even_when_empty() {
		$this->configure_on_gateway_page();
		update_option( 'wc4jp-extra_charge_amount', '330' );
		update_option( 'wc4jp-extra_charge_max_cart_value', '' );

		$settings = $this->reported_settings();

		$this->assertSame( '330', $settings['extra_charge_amount'] );
		$this->assertSame( '', $settings['extra_charge_max_cart_value'] );
		$this->assertSame( 'COD fee', $settings['extra_charge_name'], 'Keys the screen never saved still come from the gateway page.' );
	}

	public function test_nothing_is_reported_when_neither_place_has_a_value() {
		$settings = $this->reported_settings();

		foreach ( array( 'extra_charge_name', 'extra_charge_amount', 'extra_charge_max_cart_value', 'extra_charge_calc_taxes', 'extra_charge_tax_class' ) as $key ) {
			$this->assertSame( '', $settings[ $key ], $key );
		}
	}

	/**
	 * The fee reads the gateway page's tax class first, so the screen shows
	 * that one (#424).
	 */
	public function test_the_tax_class_reported_is_the_gateway_pages_when_it_has_one() {
		update_option( 'jp4wc_tax_class_for_cod', 'zero-rate' );
		update_option( 'wc4jp-extra_charge_tax_class', 'reduced-rate' );

		$this->assertSame( 'zero-rate', $this->reported_settings()['extra_charge_tax_class'] );
	}

	/**
	 * A tax class WooCommerce does not have is charged at the standard rate,
	 * and the screen shows the standard rate for it.
	 */
	public function test_a_tax_class_woocommerce_does_not_have_is_reported_as_the_standard_rate() {
		update_option( 'wc4jp-extra_charge_tax_class', 'no-such-class' );
		$this->assertSame( '', $this->reported_settings()['extra_charge_tax_class'] );

		update_option( 'jp4wc_tax_class_for_cod', 'standard' );
		$this->assertSame( '', $this->reported_settings()['extra_charge_tax_class'] );
	}

	/**
	 * Save the settings screen's tax class.
	 *
	 * @param mixed $tax_class Tax class the screen posts.
	 */
	private function save_tax_class( $tax_class ) {
		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
		$request->set_body_params( array( 'extra_charge_tax_class' => $tax_class ) );
		$this->api->update_settings( $request );
	}

	/**
	 * A class chosen on the screen is the one the fee is charged at, also
	 * where the gateway page has a tax class of its own.
	 */
	public function test_a_tax_class_saved_on_the_screen_is_saved_on_the_gateway_page_too() {
		update_option( 'jp4wc_tax_class_for_cod', 'zero-rate' );

		$this->save_tax_class( 'reduced-rate' );

		$this->assertSame( 'reduced-rate', get_option( 'wc4jp-extra_charge_tax_class' ) );
		$this->assertSame( 'reduced-rate', get_option( 'jp4wc_tax_class_for_cod' ) );
		$this->assertSame( 'reduced-rate', JP4WC_COD_Fee::get_tax_class_in_force( 'cod' ) );
		$this->assertSame( 'reduced-rate', $this->reported_settings()['extra_charge_tax_class'] );
	}

	/**
	 * A store that never saved the gateway page gets no tax class there.
	 */
	public function test_a_tax_class_saved_on_the_screen_adds_no_gateway_page_setting() {
		$this->save_tax_class( 'reduced-rate' );

		$this->assertSame( 'reduced-rate', get_option( 'wc4jp-extra_charge_tax_class' ) );
		$this->assertFalse( get_option( 'jp4wc_tax_class_for_cod' ) );
		$this->assertSame( 'reduced-rate', JP4WC_COD_Fee::get_tax_class_in_force( 'cod' ) );
	}

	/**
	 * The standard rate is saved as '' in both places.
	 */
	public function test_the_standard_rate_can_be_saved_on_the_screen() {
		update_option( 'jp4wc_tax_class_for_cod', 'zero-rate' );

		$this->save_tax_class( '' );

		$this->assertSame( '', get_option( 'wc4jp-extra_charge_tax_class' ) );
		$this->assertSame( '', get_option( 'jp4wc_tax_class_for_cod' ) );
	}

	/**
	 * Only one of WooCommerce's tax classes, by its slug, is saved.
	 */
	public function test_a_tax_class_woocommerce_does_not_have_is_not_saved() {
		update_option( 'wc4jp-extra_charge_tax_class', 'zero-rate' );
		update_option( 'jp4wc_tax_class_for_cod', 'zero-rate' );

		foreach ( array( 'no-such-class', 'Reduced rate', array( 'reduced-rate' ), 8 ) as $value ) {
			$this->save_tax_class( $value );

			$this->assertSame( 'zero-rate', get_option( 'wc4jp-extra_charge_tax_class' ), wp_json_encode( $value ) );
			$this->assertSame( 'zero-rate', get_option( 'jp4wc_tax_class_for_cod' ), wp_json_encode( $value ) );
		}
	}

	/**
	 * Post back everything the screen received, as each tab's Save does.
	 */
	private function save_reported_settings() {
		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
		$request->set_body_params( $this->reported_settings() );
		$this->api->update_settings( $request );
	}

	/**
	 * 「軽減税」, which WooCommerce creates when installed in Japanese, is
	 * reported and saved by its percent-encoded slug, on the gateway page
	 * too, and saving it again keeps it (#424).
	 */
	public function test_a_class_named_in_japanese_is_reported_and_saved_by_its_slug() {
		$class = WC_Tax::create_tax_class( '軽減税' );
		$this->assertIsArray( $class );
		$slug = $class['slug'];
		$this->assertSame( '%e8%bb%bd%e6%b8%9b%e7%a8%8e', $slug );
		// What the gateway page saved for it through sanitize_text_field().
		update_option( 'jp4wc_tax_class_for_cod', '' );

		$this->save_tax_class( $slug );

		$this->assertSame( $slug, get_option( 'wc4jp-extra_charge_tax_class' ) );
		$this->assertSame( $slug, get_option( 'jp4wc_tax_class_for_cod' ) );
		$this->assertSame( $slug, $this->reported_settings()['extra_charge_tax_class'] );

		$this->save_reported_settings();

		$this->assertSame( $slug, get_option( 'wc4jp-extra_charge_tax_class' ) );
		$this->assertSame( $slug, get_option( 'jp4wc_tax_class_for_cod' ) );
	}

	/**
	 * Each tab's Save posts the tax class as the screen showed it. A value it
	 * shows as the standard rate stays as saved: a class WooCommerce does not
	 * have, such as the `reduced-rate` an earlier screen saved where
	 * WooCommerce named its classes in Japanese.
	 */
	public function test_saving_any_tab_leaves_a_tax_class_shown_as_the_standard_rate_as_saved() {
		foreach (
			array(
				array( 'jp4wc_tax_class_for_cod' => 'no-such-class' ),
				array( 'wc4jp-extra_charge_tax_class' => 'no-such-class' ),
			) as $saved
		) {
			delete_option( 'jp4wc_tax_class_for_cod' );
			delete_option( 'wc4jp-extra_charge_tax_class' );
			foreach ( $saved as $option => $value ) {
				update_option( $option, $value );
			}
			$this->assertSame( '', $this->reported_settings()['extra_charge_tax_class'], wp_json_encode( $saved ) );

			$this->save_reported_settings();

			foreach ( array( 'jp4wc_tax_class_for_cod', 'wc4jp-extra_charge_tax_class' ) as $option ) {
				$this->assertSame( $saved[ $option ] ?? false, get_option( $option ), wp_json_encode( $saved ) . ' ' . $option );
			}
		}
	}

	/**
	 * `not-required` saved on the gateway page is reported as it is, and saving
	 * another tab keeps it (#430).
	 */
	public function test_not_required_is_reported_and_kept_by_saving_any_tab() {
		update_option( 'jp4wc_tax_class_for_cod', 'not-required' );
		$this->assertSame( 'not-required', $this->reported_settings()['extra_charge_tax_class'] );

		$this->save_reported_settings();

		$this->assertSame( 'not-required', get_option( 'jp4wc_tax_class_for_cod' ) );
		$this->assertFalse( get_option( 'wc4jp-extra_charge_tax_class' ) );
	}

	/**
	 * The screen changes `not-required` to the standard rate and back: the
	 * select still offers it until the page is loaded again (#430).
	 */
	public function test_not_required_can_be_changed_on_the_screen() {
		update_option( 'jp4wc_tax_class_for_cod', 'not-required' );

		foreach ( array( '', 'not-required', 'reduced-rate' ) as $value ) {
			$this->save_tax_class( $value );

			$this->assertSame( $value, get_option( 'wc4jp-extra_charge_tax_class' ) );
			$this->assertSame( $value, get_option( 'jp4wc_tax_class_for_cod' ) );
			$this->assertSame( $value, $this->reported_settings()['extra_charge_tax_class'] );
		}
	}

	public function test_malformed_gateway_settings_are_ignored() {
		update_option( 'woocommerce_cod_settings', 'not-an-array' );
		$this->assertSame( '', $this->reported_settings()['extra_charge_amount'] );

		update_option( 'woocommerce_cod_settings', array( 'extra_charge_amount' => array( '550' ) ) );
		$this->assertSame( '', $this->reported_settings()['extra_charge_amount'] );
	}
}
