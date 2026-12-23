<?php
/**
 * Tests for the tax class of the COD fee.
 *
 * WooCommerce charges a fee at its tax class only when the class is one of
 * the store's, and the slugs of the classes it creates depend on the language
 * it was installed in: 「軽減税」 is `%e8%bb%bd%e6%b8%9b%e7%a8%8e`. The settings
 * screen offered the fixed English slugs, so a store installed in Japanese was
 * charged the standard rate for the reduced one; a tax-included fee had the
 * standard rate taken out whatever its class, so 330 yen at the reduced rate
 * came to 324; and the gateway pages saved the select through
 * sanitize_text_field(), which turned a Japanese slug into '' (#424).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_COD_Fee_Tax_Class_Test
 */
class JP4WC_COD_Fee_Tax_Class_Test extends WP_UnitTestCase {

	/**
	 * Slugs of the tax classes WooCommerce creates when installed in Japanese.
	 *
	 * @var array<string, string>
	 */
	private $slugs = array();

	/**
	 * Tax rate IDs by tax class.
	 *
	 * @var array<string, int>
	 */
	private $rate_ids = array();

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		foreach (
			array(
				'woocommerce_calc_taxes'         => 'yes',
				'woocommerce_prices_include_tax' => 'yes',
				'woocommerce_tax_display_cart'   => 'incl',
				'woocommerce_tax_based_on'       => 'base',
				'woocommerce_default_country'    => 'JP:JP13',
				'woocommerce_currency'           => 'JPY',
				'woocommerce_price_num_decimals' => '0',
			) as $option => $value
		) {
			update_option( $option, $value );
		}

		foreach (
			array(
				'reduced' => '軽減税',
				'zero'    => '免税',
			) as $key => $name
		) {
			$class = WC_Tax::create_tax_class( $name );
			$this->assertIsArray( $class );
			$this->slugs[ $key ] = $class['slug'];
		}
		$this->assertSame( '%e8%bb%bd%e6%b8%9b%e7%a8%8e', $this->slugs['reduced'] );
		if ( ! in_array( 'reduced-rate', WC_Tax::get_tax_class_slugs(), true ) ) {
			WC_Tax::create_tax_class( 'Reduced rate' );
		}

		$this->rate_ids = array(
			'standard'     => $this->insert_rate( '', '10.0000', '消費税' ),
			'reduced'      => $this->insert_rate( $this->slugs['reduced'], '8.0000', '消費税（軽減税率）' ),
			'zero'         => $this->insert_rate( $this->slugs['zero'], '0.0000', '免税' ),
			'reduced-rate' => $this->insert_rate( 'reduced-rate', '8.0000', 'Reduced rate' ),
		);

		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		WC()->payment_gateways()->init();

		update_option( 'wc4jp-extra_charge_name', 'COD fee' );
		update_option( 'wc4jp-extra_charge_amount', '330' );
		update_option( 'wc4jp-extra_charge_calc_taxes', 'tax-incl' );

		// The fee is calculated on the checkout only.
		add_filter( 'woocommerce_is_checkout', '__return_true' );

		$product = new WC_Product_Simple();
		$product->set_name( 'Product' );
		$product->set_regular_price( '1100' );
		$product->set_virtual( true );
		$product_id = $product->save();

		$this->reset_handler_state();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product_id );
		WC()->session->set( 'chosen_payment_method', 'cod' );
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'woocommerce_is_checkout', '__return_true' );
		$_POST = array();

		WC()->cart->empty_cart();
		WC()->session->__unset( 'chosen_payment_method' );
		$this->reset_handler_state();

		delete_option( 'woocommerce_cod_settings' );
		WC()->payment_gateways()->init();

		parent::tearDown();
	}

	/**
	 * Forget what the handler remembered about earlier requests.
	 */
	private function reset_handler_state() {
		foreach (
			array(
				'request_payment_method' => null,
				'fee_basis_gateway_id'   => null,
				'request_state_stack'    => array(),
			) as $name => $value
		) {
			$property = new ReflectionProperty( 'JP4WC_COD_Fee_Handler', $name );
			$property->setValue( null, $value );
		}
	}

	/**
	 * Add a Japanese tax rate.
	 *
	 * @param string $tax_class Tax class slug.
	 * @param string $rate      Rate in percent.
	 * @param string $name      Rate name.
	 * @param string $priority  Priority: WooCommerce charges one rate of each.
	 * @param string $compound  '1' for a rate charged on the tax of the rates before it.
	 * @return int
	 */
	private function insert_rate( $tax_class, $rate, $name, $priority = '1', $compound = '0' ) {
		return WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => 'JP',
				'tax_rate_state'    => '',
				'tax_rate'          => $rate,
				'tax_rate_name'     => $name,
				'tax_rate_priority' => $priority,
				'tax_rate_compound' => $compound,
				'tax_rate_shipping' => '1',
				'tax_rate_order'    => '0',
				'tax_rate_class'    => $tax_class,
			)
		);
	}

	/**
	 * Calculate the cart and return the COD fee in it.
	 *
	 * @return stdClass
	 */
	private function fee() {
		WC()->cart->calculate_totals();
		foreach ( WC()->cart->get_fees() as $fee ) {
			if ( 'jp4wc_gateway_fee' === $fee->id ) {
				return $fee;
			}
		}
		$this->fail( 'The COD fee is not in the cart.' );
	}

	/**
	 * The fee comes to the amount entered, with its tax at one rate only.
	 *
	 * @param stdClass $fee     The COD fee.
	 * @param string   $rate    Key of the rate in $this->rate_ids.
	 * @param int      $tax     Tax included in the fee.
	 * @param int      $charged What the customer pays for the fee.
	 */
	private function assert_fee( $fee, $rate, $tax, $charged = 330 ) {
		$this->assertEqualsWithDelta( 1100 + $charged, (float) WC()->cart->get_total( 'edit' ), 0.001, 'The customer pays the product and the fee.' );
		$this->assertEqualsWithDelta( $charged, $fee->total + $fee->tax, 0.5 );
		$this->assertSame( array( $this->rate_ids[ $rate ] ), array_keys( $fee->tax_data ), 'The fee is taxed at that rate only.' );
		$this->assertEqualsWithDelta( $tax, $fee->tax, 0.001 );
	}

	/**
	 * The fee below is calculated by the callback WooCommerce runs.
	 */
	public function test_the_fee_is_calculated_by_the_hooked_cod_gateway() {
		$hooked = false;
		foreach ( $GLOBALS['wp_filter']['woocommerce_cart_calculate_fees']->callbacks[1001] ?? array() as $callback ) {
			if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof JP4WC_COD_Fee && 'jp4wc_calculate_order_totals' === $callback['function'][1] ) {
				$hooked = true;
			}
		}
		$this->assertTrue( $hooked );
	}

	/**
	 * 330 yen, tax included, at 「軽減税」: the fee carries 24 yen of the 8%
	 * tax, which the order shows under 消費税（軽減税率）.
	 */
	public function test_a_tax_included_fee_at_a_class_named_in_japanese() {
		update_option( 'wc4jp-extra_charge_tax_class', $this->slugs['reduced'] );

		$this->assert_fee( $this->fee(), 'reduced', 24 );
	}

	/**
	 * Where the class is `reduced-rate`, the fee came to 324 yen: 30 yen of
	 * the standard rate was taken out and 24 yen were added.
	 */
	public function test_a_tax_included_fee_at_the_english_reduced_rate() {
		update_option( 'wc4jp-extra_charge_tax_class', 'reduced-rate' );

		$this->assert_fee( $this->fee(), 'reduced-rate', 24 );
	}

	/**
	 * 330 yen, tax included, at the standard rate: 30 yen of tax, as before.
	 */
	public function test_a_tax_included_fee_at_the_standard_rate() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );

		$this->assert_fee( $this->fee(), 'standard', 30 );
	}

	/**
	 * 330 yen, tax included, at 「免税」: no tax, and still 330 yen.
	 */
	public function test_a_tax_included_fee_at_a_zero_rate() {
		update_option( 'wc4jp-extra_charge_tax_class', $this->slugs['zero'] );

		$this->assert_fee( $this->fee(), 'zero', 0 );
	}

	/**
	 * 330 yen before tax at 8%: 356 yen.
	 */
	public function test_a_tax_excluded_fee_at_a_class_named_in_japanese() {
		update_option( 'wc4jp-extra_charge_tax_class', $this->slugs['reduced'] );
		update_option( 'wc4jp-extra_charge_calc_taxes', 'tax-excl' );

		$this->assert_fee( $this->fee(), 'reduced', 26, 356 );
	}

	/**
	 * A class WooCommerce does not have is charged at the standard rate, as
	 * WooCommerce charges it, and the fee still comes to the amount entered.
	 */
	public function test_a_class_the_store_does_not_have_is_the_standard_rate() {
		update_option( 'wc4jp-extra_charge_tax_class', 'no-such-class' );

		$this->assert_fee( $this->fee(), 'standard', 30 );
	}

	/**
	 * The COD gateway page's tax class comes first, as before.
	 */
	public function test_the_gateway_page_class_comes_first() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		update_option( 'jp4wc_tax_class_for_cod', $this->slugs['reduced'] );

		$this->assert_fee( $this->fee(), 'reduced', 24 );
	}

	/**
	 * COD2 reads its tax class from its own gateway page.
	 */
	public function test_a_tax_included_cod2_fee_at_a_class_named_in_japanese() {
		update_option(
			'woocommerce_cod2_settings',
			array(
				'extra_charge_name'       => 'COD fee',
				'extra_charge_amount'     => '330',
				'extra_charge_calc_taxes' => 'tax-incl',
			)
		);
		update_option( 'jp4wc_tax_class_for_cod2', $this->slugs['reduced'] );
		WC()->session->set( 'chosen_payment_method', 'cod2' );

		$this->assert_fee( $this->fee(), 'reduced', 24 );
	}

	/**
	 * A class chosen by the filter is the one whose tax the fee includes.
	 */
	public function test_a_class_chosen_by_the_filter_is_taken_out_of_the_fee() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		$reduced = $this->slugs['reduced'];
		$filter  = static function () use ( $reduced ) {
			return $reduced;
		};
		add_filter( 'jp4wc_cod_fee_tax_class', $filter );

		try {
			$this->assert_fee( $this->fee(), 'reduced', 24 );
		} finally {
			remove_filter( 'jp4wc_cod_fee_tax_class', $filter );
		}
	}

	/**
	 * The filter gets the tax class as saved, as before. A store installed in
	 * Japanese that worked around #424 with a filter charging the saved
	 * `reduced-rate` at 「軽減税」 keeps its fee, where WooCommerce has no
	 * `reduced-rate`.
	 */
	public function test_the_filter_gets_the_tax_class_as_saved() {
		$this->assertTrue( WC_Tax::delete_tax_class_by( 'slug', 'reduced-rate' ) );
		update_option( 'wc4jp-extra_charge_tax_class', 'reduced-rate' );
		$reduced  = $this->slugs['reduced'];
		$received = array();
		$filter   = static function ( $tax_class ) use ( $reduced, &$received ) {
			$received[] = $tax_class;
			return 'reduced-rate' === $tax_class ? $reduced : $tax_class;
		};
		add_filter( 'jp4wc_cod_fee_tax_class', $filter );

		try {
			$this->assert_fee( $this->fee(), 'reduced', 24 );
			$this->assertContains( 'reduced-rate', $received );
		} finally {
			remove_filter( 'jp4wc_cod_fee_tax_class', $filter );
		}
	}

	/**
	 * A class the filter gives by its name is charged at that class's rate,
	 * also where its slug is not the sanitized name: WooCommerce looks the
	 * rates of a name up by the sanitized name.
	 */
	public function test_a_class_the_filter_gives_by_its_name() {
		$class = WC_Tax::create_tax_class( 'Takeout', 'takeout-8' );
		$this->assertIsArray( $class );
		$this->rate_ids['takeout'] = $this->insert_rate( 'takeout-8', '8.0000', 'Takeout' );
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		$filter = static function () {
			return 'Takeout';
		};
		add_filter( 'jp4wc_cod_fee_tax_class', $filter );

		try {
			$this->assert_fee( $this->fee(), 'takeout', 24 );
		} finally {
			remove_filter( 'jp4wc_cod_fee_tax_class', $filter );
		}
	}

	/**
	 * Where the tax is based on the customer's address, the fee includes the
	 * tax of the rate WooCommerce charges that customer, not the store's.
	 */
	public function test_a_tax_included_fee_includes_the_customers_rate() {
		update_option( 'woocommerce_tax_based_on', 'billing' );
		update_option( 'wc4jp-extra_charge_tax_class', $this->slugs['reduced'] );
		$rate     = WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => 'US',
				'tax_rate_state'    => '',
				'tax_rate'          => '5.0000',
				'tax_rate_name'     => 'Sales tax',
				'tax_rate_priority' => '1',
				'tax_rate_compound' => '0',
				'tax_rate_shipping' => '1',
				'tax_rate_order'    => '0',
				'tax_rate_class'    => $this->slugs['reduced'],
			)
		);
		$customer = WC()->cart->get_customer();
		$country  = $customer->get_billing_country();
		$customer->set_billing_country( 'US' );

		try {
			$fee = $this->fee();
		} finally {
			$customer->set_billing_country( $country );
		}

		$this->assertSame( array( $rate ), array_keys( $fee->tax_data ), 'The fee is taxed at the customer\'s rate.' );
		$this->assertEqualsWithDelta( 330, $fee->total + $fee->tax, 0.5 );
	}

	/**
	 * The fee comes to the amount entered with no tax, as WooCommerce adds
	 * none while its taxes are disabled.
	 *
	 * @param stdClass $fee The COD fee.
	 */
	private function assert_untaxed_fee( $fee ) {
		$this->assertEqualsWithDelta( 1430, (float) WC()->cart->get_total( 'edit' ), 0.001, 'The customer pays the product and the fee as entered.' );
		$this->assertEqualsWithDelta( 330, $fee->total, 0.001 );
		$this->assertSame( array(), $fee->tax_data );
		$this->assertEqualsWithDelta( 0, $fee->tax, 0.001 );
	}

	/**
	 * Where WooCommerce's taxes are disabled, a tax-included fee of 330 yen
	 * comes to 330 yen, though the tax table keeps its rates. 30 yen of tax
	 * was taken out, which WooCommerce never added back, so the customer paid
	 * 300 yen (#429).
	 */
	public function test_a_tax_included_fee_while_taxes_are_disabled() {
		update_option( 'woocommerce_calc_taxes', 'no' );
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		$this->assertNotEmpty( WC_Tax::get_rates( '', WC()->cart->get_customer() ), 'The tax table still has the standard rate.' );

		$this->assert_untaxed_fee( $this->fee() );
	}

	/**
	 * Nor is the fee calculated again for a class the filter chooses while
	 * WooCommerce's taxes are disabled: that put the saved class's tax back
	 * and took the other class's out (#429).
	 */
	public function test_a_class_chosen_by_the_filter_while_taxes_are_disabled() {
		update_option( 'woocommerce_calc_taxes', 'no' );
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		$reduced = $this->slugs['reduced'];
		$filter  = static function () use ( $reduced ) {
			return $reduced;
		};
		add_filter( 'jp4wc_cod_fee_tax_class', $filter );

		try {
			$this->assert_untaxed_fee( $this->fee() );
		} finally {
			remove_filter( 'jp4wc_cod_fee_tax_class', $filter );
		}
	}

	/**
	 * A tax-excluded fee is not calculated again for a class the filter
	 * chooses: WooCommerce adds that class's tax to the amount entered.
	 */
	public function test_a_class_chosen_by_the_filter_for_a_tax_excluded_fee() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		update_option( 'wc4jp-extra_charge_calc_taxes', 'tax-excl' );
		$reduced = $this->slugs['reduced'];
		$filter  = static function () use ( $reduced ) {
			return $reduced;
		};
		add_filter( 'jp4wc_cod_fee_tax_class', $filter );

		try {
			$fee = $this->fee();
		} finally {
			remove_filter( 'jp4wc_cod_fee_tax_class', $filter );
		}

		$this->assertEqualsWithDelta( 330, $fee->total, 0.001, 'The fee is the amount entered, before tax.' );
		$this->assert_fee( $fee, 'reduced', 26, 356 );
	}

	/**
	 * A tax-included fee of a class with a compound rate has the tax taken
	 * out that WooCommerce adds: 1,155 yen at 10% and 5% compound is 1,000
	 * yen, 100 yen and 55 yen. Taking out 15% would give 1,004 yen, which
	 * would come to 1,160 yen.
	 */
	public function test_a_tax_included_fee_at_a_class_with_a_compound_rate() {
		$class = WC_Tax::create_tax_class( 'Compound' );
		$this->assertIsArray( $class );
		$first    = $this->insert_rate( $class['slug'], '10.0000', 'First' );
		$compound = $this->insert_rate( $class['slug'], '5.0000', 'Compound', '2', '1' );
		update_option( 'wc4jp-extra_charge_tax_class', $class['slug'] );
		update_option( 'wc4jp-extra_charge_amount', '1155' );

		$fee = $this->fee();

		$this->assertEqualsWithDelta( 1100 + 1155, (float) WC()->cart->get_total( 'edit' ), 0.001, 'The customer pays the product and the fee.' );
		$this->assertEqualsWithDelta( 1000, $fee->total, 0.001 );
		$this->assertEqualsCanonicalizing( array( $first, $compound ), array_keys( $fee->tax_data ), 'The fee is taxed at both rates.' );
		$this->assertEqualsWithDelta( 100, $fee->tax_data[ $first ], 0.001 );
		$this->assertEqualsWithDelta( 55, $fee->tax_data[ $compound ], 0.001 );
	}

	/**
	 * Where the tax is based on the store's address, a VAT-exempt customer
	 * pays a tax-included fee without its tax, as WooCommerce takes the
	 * store's tax out of a tax-included product price for that customer:
	 * 300 yen for 330, and 1,000 yen for 1,100 (#429).
	 */
	public function test_a_vat_exempt_customer_pays_a_tax_included_fee_without_its_tax() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		$customer = WC()->cart->get_customer();
		$exempt   = $customer->get_is_vat_exempt();
		$customer->set_is_vat_exempt( true );

		try {
			$fee = $this->fee();
		} finally {
			$customer->set_is_vat_exempt( $exempt );
		}

		$this->assertEqualsWithDelta( 1000 + 300, (float) WC()->cart->get_total( 'edit' ), 0.001, 'The customer pays the product and the fee without tax.' );
		$this->assertEqualsWithDelta( 300, $fee->total, 0.001 );
		$this->assertEqualsWithDelta( 0, $fee->tax, 0.001 );
	}

	/**
	 * Pay by a gateway whose fee has the tax class "Not Required" saved.
	 *
	 * @param string $gateway_id 'cod' or 'cod2'.
	 * @param string $amount     Fee amount.
	 * @param string $calc_taxes 'tax-incl' or 'tax-excl'.
	 */
	private function pay_with_a_fee_without_tax( $gateway_id, $amount, $calc_taxes ) {
		if ( 'cod2' === $gateway_id ) {
			update_option(
				'woocommerce_cod2_settings',
				array(
					'extra_charge_name'       => 'COD fee',
					'extra_charge_amount'     => $amount,
					'extra_charge_calc_taxes' => $calc_taxes,
				)
			);
		} else {
			update_option( 'wc4jp-extra_charge_amount', $amount );
			update_option( 'wc4jp-extra_charge_calc_taxes', $calc_taxes );
		}
		update_option( 'jp4wc_tax_class_for_' . $gateway_id, 'not-required' );
		WC()->session->set( 'chosen_payment_method', $gateway_id );
	}

	/**
	 * The customer pays the fee without any tax, and WooCommerce adds none
	 * when the order made from the cart is calculated again.
	 *
	 * @param stdClass $fee     The COD fee.
	 * @param int      $charged What the customer pays for the fee.
	 */
	private function assert_fee_without_tax( $fee, $charged ) {
		$this->assertEqualsWithDelta( 1100 + $charged, (float) WC()->cart->get_total( 'edit' ), 0.001, 'The customer pays the product and the fee.' );
		$this->assertEqualsWithDelta( $charged, $fee->total, 0.001 );
		$this->assertEqualsWithDelta( 0, $fee->tax, 0.001 );
		$this->assertSame( array(), $fee->tax_data );
		$this->assertFalse( $fee->taxable );
		$this->assertSame( '', $fee->tax_class );

		$order = new WC_Order();
		WC()->checkout()->create_order_fee_lines( $order, WC()->cart );
		$order->save();
		$order = wc_get_order( $order->get_id() );
		$order->calculate_totals();
		$this->assertCount( 1, $order->get_fees() );
		$this->assertEqualsWithDelta( $charged, (float) $order->get_total(), 0.001, 'Calculating the order again leaves the fee as it is.' );
		$this->assertEqualsWithDelta( 0, (float) $order->get_total_tax(), 0.001 );
	}

	/**
	 * The gateways with a COD fee.
	 *
	 * @return array<string, array{string}>
	 */
	public function gateway_ids() {
		return array(
			'cod'  => array( 'cod' ),
			'cod2' => array( 'cod2' ),
		);
	}

	/**
	 * "Not Required" charges no tax: 500 yen before tax came to 550 (#430).
	 *
	 * @dataProvider gateway_ids
	 *
	 * @param string $gateway_id Gateway ID.
	 */
	public function test_a_tax_excluded_fee_without_tax( $gateway_id ) {
		$this->pay_with_a_fee_without_tax( $gateway_id, '500', 'tax-excl' );

		$this->assert_fee_without_tax( $this->fee(), 500 );
	}

	/**
	 * A tax-included fee without tax is the amount entered: 330 yen carried
	 * 30 yen of the standard rate (#430).
	 *
	 * @dataProvider gateway_ids
	 *
	 * @param string $gateway_id Gateway ID.
	 */
	public function test_a_tax_included_fee_without_tax( $gateway_id ) {
		$this->pay_with_a_fee_without_tax( $gateway_id, '330', 'tax-incl' );

		$this->assert_fee_without_tax( $this->fee(), 330 );
	}

	/**
	 * Calculate the fee with the filter returning a tax class.
	 *
	 * @param string $tax_class Tax class the filter returns.
	 * @return stdClass
	 */
	private function fee_filtered_to( $tax_class ) {
		$filter = static function () use ( $tax_class ) {
			return $tax_class;
		};
		add_filter( 'jp4wc_cod_fee_tax_class', $filter );

		try {
			return $this->fee();
		} finally {
			remove_filter( 'jp4wc_cod_fee_tax_class', $filter );
		}
	}

	/**
	 * A filter that takes the tax off a tax-included fee leaves the amount
	 * entered, not the 300 yen left without the standard rate.
	 */
	public function test_a_filter_takes_the_tax_off_a_tax_included_fee() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );

		$this->assert_fee_without_tax( $this->fee_filtered_to( 'not-required' ), 330 );
	}

	/**
	 * The same for a tax-excluded fee: 330 yen, not 363.
	 */
	public function test_a_filter_takes_the_tax_off_a_tax_excluded_fee() {
		update_option( 'wc4jp-extra_charge_tax_class', '' );
		update_option( 'wc4jp-extra_charge_calc_taxes', 'tax-excl' );

		$this->assert_fee_without_tax( $this->fee_filtered_to( 'not-required' ), 330 );
	}

	/**
	 * A filter that charges a tax-included fee saved without tax at a class
	 * takes that class's tax out: 330 yen, not 363 or 356.
	 */
	public function test_a_filter_taxes_a_tax_included_fee_saved_without_tax() {
		$this->pay_with_a_fee_without_tax( 'cod', '330', 'tax-incl' );

		$this->assert_fee( $this->fee_filtered_to( 'standard' ), 'standard', 30 );
		$this->assert_fee( $this->fee_filtered_to( $this->slugs['reduced'] ), 'reduced', 24 );
	}

	/**
	 * A tax class of the store's own with that slug is charged at its rate.
	 */
	public function test_a_store_class_named_not_required_is_charged_at_its_rate() {
		$class = WC_Tax::create_tax_class( 'Not Required', 'not-required' );
		$this->assertIsArray( $class );
		$this->rate_ids['own'] = $this->insert_rate( 'not-required', '8.0000', 'Own' );
		update_option( 'jp4wc_tax_class_for_cod', 'not-required' );

		$this->assert_fee( $this->fee(), 'own', 24 );
		$this->assertCount( 1, array_keys( array_column( JP4WC_COD_Fee::get_tax_class_options(), 'value' ), 'not-required', true ) );
	}

	/**
	 * The settings screen offers "Not Required" only to a store whose COD fee
	 * is saved with it.
	 */
	public function test_the_settings_screen_offers_not_required_only_while_it_is_saved() {
		$this->assertNotContains( 'not-required', array_column( JP4WC_COD_Fee::get_tax_class_options(), 'value' ) );

		// COD2 has its own page, and the screen shows only COD's.
		update_option( 'jp4wc_tax_class_for_cod2', 'not-required' );
		$this->assertNotContains( 'not-required', array_column( JP4WC_COD_Fee::get_tax_class_options(), 'value' ) );

		update_option( 'jp4wc_tax_class_for_cod', 'not-required' );
		$this->assertSame(
			array(
				'value' => 'not-required',
				'label' => 'Not Required',
			),
			JP4WC_COD_Fee::get_tax_class_options()[0]
		);
	}

	/**
	 * The COD gateway as an admin page creates it.
	 *
	 * @return JP4WC_COD_Fee
	 */
	private function cod_gateway_in_the_admin() {
		set_current_screen( 'dashboard' );
		try {
			return new JP4WC_COD_Fee();
		} finally {
			$GLOBALS['current_screen'] = null;
		}
	}

	/**
	 * A gateway page's form, as the browser posts it.
	 *
	 * @param array<string, mixed> $fields Fields of the form.
	 */
	private function post_gateway_form( array $fields ) {
		$_POST = wp_slash( array_merge( array( '_wpnonce' => wp_create_nonce( 'woocommerce-settings' ) ), $fields ) );
	}

	/**
	 * Save a gateway page the way WooCommerce does, through the hook.
	 *
	 * @param WC_Payment_Gateway $gateway  Gateway.
	 * @param string             $callback Method that saves the page.
	 */
	private function save_gateway_page( $gateway, $callback ) {
		$hook = 'woocommerce_update_options_payment_gateways_' . $gateway->id;
		$this->assertNotFalse( has_action( $hook, array( $gateway, $callback ) ) );
		do_action( $hook );
	}

	/**
	 * Save the COD fee where the COD gateway page saved it until 3.5.1, and
	 * nowhere else: 330 yen, tax included, at 「軽減税」.
	 *
	 * @return array<string, mixed> What the page saved, by option.
	 */
	private function save_the_fee_as_the_gateway_page_did() {
		foreach ( array( 'name', 'amount', 'max_cart_value', 'calc_taxes', 'tax_class' ) as $key ) {
			delete_option( 'wc4jp-extra_charge_' . $key );
		}
		update_option(
			'woocommerce_cod_settings',
			array(
				'enabled'                     => 'yes',
				'title'                       => 'Before',
				'enable_for_virtual'          => 'yes',
				'extra_charge_name'           => '代引き手数料',
				'extra_charge_amount'         => '330',
				'extra_charge_max_cart_value' => '50000',
				'extra_charge_calc_taxes'     => 'tax-incl',
			)
		);
		update_option( 'jp4wc_tax_class_for_cod', $this->slugs['reduced'] );
		// The fee table, which JP4WC PRO offers to import.
		update_option(
			'woocommerce_cod_fees',
			array(
				array(
					'cod_fee' => '440',
					'cod_max' => '5000',
				),
			)
		);
		WC()->payment_gateways()->init();

		return $this->gateway_page_fee_settings();
	}

	/**
	 * The fee settings the COD gateway page saved.
	 *
	 * @return array<string, mixed>
	 */
	private function gateway_page_fee_settings() {
		$settings = get_option( 'woocommerce_cod_settings' );
		return array(
			'settings'  => array_filter(
				$settings,
				static function ( $key ) {
					return 0 === strpos( $key, 'extra_charge_' );
				},
				ARRAY_FILTER_USE_KEY
			),
			'tax_class' => get_option( 'jp4wc_tax_class_for_cod' ),
			'table'     => get_option( 'woocommerce_cod_fees' ),
		);
	}

	/**
	 * The fee saved on the COD gateway page is still charged, with its name.
	 */
	private function assert_the_gateway_page_fee_is_charged() {
		$fee = $this->fee();
		$this->assertSame( '代引き手数料', $fee->name );
		$this->assert_fee( $fee, 'reduced', 24 );
	}

	/**
	 * Saving the classic COD gateway page (WooCommerce 9.8 and earlier), which
	 * posts WooCommerce's own fields only since 3.6.0, keeps the fee saved
	 * there before and the fee table (#431).
	 */
	public function test_saving_the_classic_cod_gateway_page_keeps_the_fee_saved_there() {
		$saved = $this->save_the_fee_as_the_gateway_page_did();
		$this->assertCount( 4, $saved['settings'] );
		$this->assert_the_gateway_page_fee_is_charged();

		$this->post_gateway_form(
			array(
				'woocommerce_cod_enabled'            => '1',
				'woocommerce_cod_title'              => 'After',
				'woocommerce_cod_description'        => '',
				'woocommerce_cod_instructions'       => '',
				'woocommerce_cod_enable_for_virtual' => '1',
			)
		);
		// The page's own form, which has the pointer in the admin only.
		$gateway = $this->cod_gateway_in_the_admin();
		$this->assertArrayHasKey( 'extra_cod_title', $gateway->get_form_fields() );
		$this->save_gateway_page( $gateway, 'process_admin_options' );

		$this->assertSame( 'After', get_option( 'woocommerce_cod_settings' )['title'], 'The page was saved.' );
		$this->assertArrayNotHasKey( 'extra_cod_title', get_option( 'woocommerce_cod_settings' ), 'The pointer is not a setting.' );
		$this->assertSame( $saved, $this->gateway_page_fee_settings() );
		$this->assert_the_gateway_page_fee_is_charged();
	}

	/**
	 * So does saving the React COD page (WooCommerce 9.9 and later), which
	 * sends its fields to WooCommerce's REST API.
	 */
	public function test_saving_the_react_cod_gateway_page_keeps_the_fee_saved_there() {
		$saved = $this->save_the_fee_as_the_gateway_page_did();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );

		$request = new WP_REST_Request( 'PUT', '/wc/v3/payment_gateways/cod' );
		$request->set_body_params(
			array(
				'enabled'  => true,
				'title'    => 'After',
				'settings' => array( 'enable_for_virtual' => 'yes' ),
			)
		);
		$response = jp4wc_tests_dispatch_rest_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'After', get_option( 'woocommerce_cod_settings' )['title'], 'The page was saved.' );
		$this->assertSame( $saved, $this->gateway_page_fee_settings() );
		$this->assert_the_gateway_page_fee_is_charged();
	}

	/**
	 * The COD gateway page has no fee setting of this plugin's, only a
	 * pointer to the tab that has them.
	 */
	public function test_the_cod_gateway_page_points_to_the_settings_screen() {
		$gateway = $this->cod_gateway_in_the_admin();

		$own = array_diff( array_keys( $gateway->get_form_fields() ), array_keys( ( new WC_Gateway_COD() )->get_form_fields() ) );
		$this->assertSame( array( 'extra_cod_title' ), array_values( $own ) );

		$html = $gateway->generate_settings_html( $gateway->get_form_fields(), false );
		$this->assertStringNotContainsString( 'extra_charge', $html );
		$this->assertStringNotContainsString( 'jp4wc_tax_class_for_cod', $html );
		$this->assertSame( 1, preg_match( '#<h3[^>]*>Extra charge for COD method</h3>\s*<p>.*?<a href="([^"]*)">[^<]+</a>.*?</p>#s', $html, $link ) );
		$this->assertSame( admin_url( 'admin.php?page=jp4wc-settings&tab=payment' ), wp_specialchars_decode( $link[1] ) );
	}

	/**
	 * The pointer is in Japanese before the language pack has it.
	 */
	public function test_the_pointer_uses_the_bundled_translation() {
		$locale = static function () {
			return 'ja';
		};
		add_filter( 'pre_determine_locale', $locale );
		try {
			$fields = $this->cod_gateway_in_the_admin()->get_form_fields();
		} finally {
			remove_filter( 'pre_determine_locale', $locale );
		}

		$this->assertSame( '代引き手数料設定', $fields['extra_cod_title']['title'] );
		$this->assertStringContainsString( '「支払方法設定」タブ</a>で設定します。', $fields['extra_cod_title']['description'] );
	}

	/**
	 * Shoppers' requests, which load the gateways too, do not build the pointer.
	 */
	public function test_the_pointer_is_built_in_the_admin_only() {
		$this->assertFalse( is_admin() );
		$this->assertArrayNotHasKey( 'extra_cod_title', ( new JP4WC_COD_Fee() )->get_form_fields() );
	}

	/**
	 * The page saves 「軽減税」, which sanitize_text_field() saved as ''.
	 */
	public function test_the_cod2_gateway_page_saves_a_class_named_in_japanese() {
		$this->post_gateway_form( array( 'jp4wc_tax_class_for_cod2' => $this->slugs['reduced'] ) );
		$this->save_gateway_page( new WC_Gateway_COD2(), 'save_cod2_fee_details' );

		$this->assertSame( $this->slugs['reduced'], get_option( 'jp4wc_tax_class_for_cod2' ) );
	}

	/**
	 * A value the select does not offer leaves the saved class as it is.
	 */
	public function test_the_cod2_gateway_page_keeps_its_class_for_a_value_it_does_not_offer() {
		update_option( 'jp4wc_tax_class_for_cod2', $this->slugs['zero'] );
		$this->post_gateway_form( array( 'jp4wc_tax_class_for_cod2' => 'no-such-class' ) );
		$this->save_gateway_page( new WC_Gateway_COD2(), 'save_cod2_fee_details' );

		$this->assertSame( $this->slugs['zero'], get_option( 'jp4wc_tax_class_for_cod2' ) );
	}

	/**
	 * The value of the option the COD2 gateway page's tax class select selects.
	 *
	 * @return string|null Null when it selects none.
	 */
	private function cod2_gateway_page_selected_tax_class() {
		$html = ( new WC_Gateway_COD2() )->generate_cod2_fee_details_html();
		$this->assertSame( 1, preg_match( '#<select name="jp4wc_tax_class_for_cod2">(.*?)</select>#s', $html, $select ) );
		return preg_match( '#<option value="([^"]*)"\s+selected=[\'"]selected[\'"]#', $select[1], $option ) ? $option[1] : null;
	}

	/**
	 * The COD2 gateway page shows the class in force for a value it does not
	 * offer. It selected none, so the browser showed and posted the first
	 * option, "Not Required", which charges no tax since #430.
	 */
	public function test_the_cod2_gateway_page_selects_the_class_in_force() {
		$this->assertSame( 'standard', $this->cod2_gateway_page_selected_tax_class() );

		update_option( 'jp4wc_tax_class_for_cod2', 'no-such-class' );
		$this->assertSame( 'standard', $this->cod2_gateway_page_selected_tax_class() );

		update_option( 'jp4wc_tax_class_for_cod2', 'not-required' );
		$this->assertSame( 'not-required', $this->cod2_gateway_page_selected_tax_class() );

		update_option( 'jp4wc_tax_class_for_cod2', $this->slugs['reduced'] );
		$this->assertSame( $this->slugs['reduced'], $this->cod2_gateway_page_selected_tax_class() );
	}

	/**
	 * A jp4wc_tax_classes filter that returns no array leaves the COD2 gateway
	 * page the default list. Showing and saving it was a fatal error (#430).
	 */
	public function test_the_cod2_gateway_page_works_when_the_filter_returns_no_array() {
		add_filter( 'jp4wc_tax_classes', '__return_null' );

		$this->assertSame( 'standard', $this->cod2_gateway_page_selected_tax_class() );

		$this->post_gateway_form( array( 'jp4wc_tax_class_for_cod2' => $this->slugs['reduced'] ) );
		$this->save_gateway_page( new WC_Gateway_COD2(), 'save_cod2_fee_details' );

		$this->assertSame( $this->slugs['reduced'], get_option( 'jp4wc_tax_class_for_cod2' ) );
	}

	/**
	 * The COD2 gateway page offers each class by the slug WooCommerce keeps, which
	 * need not be its sanitized name.
	 */
	public function test_the_cod2_gateway_page_offers_the_slugs_woocommerce_keeps() {
		$class = WC_Tax::create_tax_class( 'Takeout', 'takeout-8' );
		$this->assertIsArray( $class );

		$classes = jp4wc_get_fee_tax_classes();

		$this->assertSame( 'Takeout', $classes['takeout-8'] );
		$this->assertSame( '軽減税', $classes[ $this->slugs['reduced'] ] );
		$this->assertArrayNotHasKey( 'takeout', $classes );
	}

	/**
	 * The settings screen lists WooCommerce's classes as WooCommerce keeps them.
	 */
	public function test_the_settings_screen_lists_the_classes_as_woocommerce_keeps_them() {
		$options = JP4WC_COD_Fee::get_tax_class_options();

		$this->assertContains(
			array(
				'value' => $this->slugs['reduced'],
				'label' => '軽減税',
			),
			$options
		);
		$this->assertContains(
			array(
				'value' => $this->slugs['zero'],
				'label' => '免税',
			),
			$options
		);
		$this->assertSame( WC_Tax::get_tax_class_slugs(), array_column( $options, 'value' ) );
	}

	/**
	 * "Not Required" is told apart from the standard rate.
	 */
	public function test_fee_tax_class() {
		$this->assertSame( 'not-required', JP4WC_COD_Fee::get_fee_tax_class( 'not-required' ) );
		$this->assertSame( $this->slugs['reduced'], JP4WC_COD_Fee::get_fee_tax_class( '軽減税' ) );
		foreach ( array( '', 'standard', 'no-such-class', null, false, array( 'not-required' ) ) as $value ) {
			$this->assertSame( '', JP4WC_COD_Fee::get_fee_tax_class( $value ), wp_json_encode( $value ) );
		}
	}

	/**
	 * A slug or a name of one of WooCommerce's classes is that class's slug;
	 * anything else is the standard rate.
	 */
	public function test_registered_tax_class() {
		$this->assertSame( $this->slugs['reduced'], JP4WC_COD_Fee::get_registered_tax_class( $this->slugs['reduced'] ) );
		$this->assertSame( $this->slugs['reduced'], JP4WC_COD_Fee::get_registered_tax_class( '軽減税' ) );
		foreach ( array( '', 'standard', 'not-required', 'no-such-class', null, false, array( 'reduced-rate' ) ) as $value ) {
			$this->assertSame( '', JP4WC_COD_Fee::get_registered_tax_class( $value ), wp_json_encode( $value ) );
		}
	}
}
