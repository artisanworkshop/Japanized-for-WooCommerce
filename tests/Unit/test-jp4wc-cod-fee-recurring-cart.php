<?php
/**
 * Tests for the COD fee of a cart during whose calculation another is calculated
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * WooCommerce Subscriptions calculates each recurring cart, a clone, while the
 * main cart's total is filtered. The main cart's fees are in its total by then,
 * so a recurring cart without a fee must leave them alone (#435).
 */
class JP4WC_COD_Fee_Recurring_Cart_Test extends WP_UnitTestCase {

	/**
	 * ID of a product of 1,000 yen.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * A main cart of 1,000 yen; the fee of 330 yen is free above 1,500 yen.
	 */
	public function setUp(): void {
		parent::setUp();

		add_filter( 'woocommerce_payment_gateways', array( 'WC_Gateway_COD2', 'add_gateway' ) );
		$settings = array(
			'enabled'                     => 'yes',
			'extra_charge_name'           => 'COD fee',
			'extra_charge_amount'         => '330',
			'extra_charge_max_cart_value' => '1500',
		);
		update_option( 'woocommerce_cod_settings', $settings );
		update_option( 'woocommerce_cod2_settings', $settings );
		WC()->payment_gateways()->init();
		add_filter( 'woocommerce_is_checkout', '__return_true' );

		$product = new WC_Product_Simple();
		$product->set_name( 'Subscription' );
		$product->set_regular_price( '1000' );
		$product->set_virtual( true );
		$product->save();
		$this->product_id = $product->get_id();

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $this->product_id );
	}

	/**
	 * Put back what outlives a test.
	 */
	public function tearDown(): void {
		WC()->cart->empty_cart();
		WC()->session->set( 'chosen_payment_method', null );
		remove_filter( 'woocommerce_payment_gateways', array( 'WC_Gateway_COD2', 'add_gateway' ) );
		remove_filter( 'woocommerce_is_checkout', '__return_true' );
		delete_option( 'woocommerce_cod_settings' );
		delete_option( 'woocommerce_cod2_settings' );
		WC()->payment_gateways()->init();

		parent::tearDown();
	}

	/**
	 * Calculate the main cart, and a clone of it while its total is filtered,
	 * as WC_Subscriptions_Cart::calculate_subscription_totals() does.
	 *
	 * @param int $quantity Quantity of the product in the clone.
	 * @return WC_Cart The clone.
	 */
	private function calculate_with_recurring_cart( $quantity ) {
		$recurring = null;
		$calculate = function ( $total ) use ( &$recurring, &$calculate, $quantity ) {
			remove_filter( 'woocommerce_calculated_total', $calculate );
			$recurring = clone WC()->cart;
			$contents  = $recurring->get_cart_contents();
			foreach ( $contents as $key => $item ) {
				$contents[ $key ]['quantity'] = $quantity;
			}
			$recurring->set_cart_contents( $contents );
			$recurring->calculate_totals();
			return $total;
		};
		add_filter( 'woocommerce_calculated_total', $calculate );
		try {
			WC()->cart->calculate_totals();
		} finally {
			remove_filter( 'woocommerce_calculated_total', $calculate );
		}

		return $recurring;
	}

	/**
	 * The main cart has the fee in its lines and its total alike, and so has an
	 * order made from it, also after its totals are calculated again.
	 */
	private function assert_main_cart_has_the_fee() {
		$this->assertSame( array( 'COD fee' ), array_values( wp_list_pluck( WC()->cart->get_fees(), 'name' ) ) );
		$this->assertSame( 330.0, (float) WC()->cart->get_fee_total() );
		$this->assertSame( 1330.0, (float) WC()->cart->get_total( 'edit' ) );

		$order = new WC_Order();
		WC()->checkout()->set_data_from_cart( $order );
		$this->assertSame( 1330.0, (float) $order->get_total() );
		$this->assertSame( array( 'COD fee' ), array_values( array_map( fn( $fee ) => $fee->get_name(), $order->get_fees() ) ) );
		$order->calculate_totals();
		$this->assertSame( 1330.0, (float) $order->get_total() );
	}

	/**
	 * Both gateways this plugin charges a fee for.
	 *
	 * @return array<string, array{string}>
	 */
	public function gateways() {
		return array(
			'cod'  => array( 'cod' ),
			'cod2' => array( 'cod2' ),
		);
	}

	/**
	 * A recurring cart above the amount the fee is free from has no fee.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Chosen payment method.
	 */
	public function test_a_recurring_cart_above_the_maximum_keeps_the_fee_of_the_main_cart( $gateway_id ) {
		WC()->session->set( 'chosen_payment_method', $gateway_id );

		$recurring = $this->calculate_with_recurring_cart( 2 );

		$this->assertCount( 0, $recurring->get_fees() );
		$this->assertSame( 2000.0, (float) $recurring->get_total( 'edit' ) );
		$this->assert_main_cart_has_the_fee();
	}

	/**
	 * So does one a filter says the fee does not apply to.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Chosen payment method.
	 */
	public function test_a_recurring_cart_the_fee_does_not_apply_to_keeps_the_fee_of_the_main_cart( $gateway_id ) {
		WC()->session->set( 'chosen_payment_method', $gateway_id );
		add_filter( 'jp4wc_cod_fee_is_applicable', fn( $apply, $amount, $subtotal, $gateway, $cart ) => WC()->cart === $cart, 10, 5 );

		$recurring = $this->calculate_with_recurring_cart( 1 );

		$this->assertCount( 0, $recurring->get_fees() );
		$this->assertSame( 1000.0, (float) $recurring->get_total( 'edit' ) );
		$this->assert_main_cart_has_the_fee();
	}

	/**
	 * A cart calculated again without the fee does not keep the one it had.
	 */
	public function test_the_fee_goes_when_the_cart_is_calculated_again() {
		WC()->session->set( 'chosen_payment_method', 'cod' );
		WC()->cart->calculate_totals();
		$this->assert_main_cart_has_the_fee();

		// Above the maximum.
		WC()->cart->set_quantity( array_key_first( WC()->cart->get_cart() ), 2 );
		$this->assertCount( 0, WC()->cart->get_fees() );
		$this->assertSame( 2000.0, (float) WC()->cart->get_total( 'edit' ) );

		// Below it again.
		WC()->cart->set_quantity( array_key_first( WC()->cart->get_cart() ), 1 );
		$this->assert_main_cart_has_the_fee();

		// The fee no longer applies.
		add_filter( 'jp4wc_cod_fee_is_applicable', '__return_false' );
		WC()->cart->calculate_totals();
		$this->assertCount( 0, WC()->cart->get_fees() );
		$this->assertSame( 1000.0, (float) WC()->cart->get_total( 'edit' ) );
		remove_filter( 'jp4wc_cod_fee_is_applicable', '__return_false' );

		// Another payment method.
		WC()->cart->calculate_totals();
		$this->assert_main_cart_has_the_fee();
		WC()->session->set( 'chosen_payment_method', 'bacs' );
		WC()->cart->calculate_totals();
		$this->assertCount( 0, WC()->cart->get_fees() );
		$this->assertSame( 1000.0, (float) WC()->cart->get_total( 'edit' ) );
	}
}
