<?php
/**
 * Tests for leaving out Pay at store for deliveries
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * While "Hide pay at store for delivery orders" is on, an order shipped to the
 * customer does not offer Pay at store; one with a shipment picked up at the
 * store, or without shipping, does (#436). The counterpart of
 * JP4WC_COD_Hide_For_Pickup_Test, on the same kind of cart.
 */
class JP4WC_AtStore_Hide_For_Delivery_Test extends WP_UnitTestCase {

	/**
	 * Setting under test.
	 */
	const OPTION = 'wc4jp-atstore-hide-for-delivery';

	/**
	 * Rate ID of the flat rate.
	 *
	 * @var string
	 */
	private $delivery;

	/**
	 * Rate ID of the local pickup.
	 *
	 * @var string
	 */
	private $pickup;

	/**
	 * ID of the zone.
	 *
	 * @var int
	 */
	private $zone_id;

	/**
	 * ID of the product to ship.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Address every order uses.
	 *
	 * @var array<string, string>
	 */
	private $address = array(
		'first_name' => 'Taro',
		'last_name'  => 'Yamada',
		'company'    => '',
		'address_1'  => '1-1 Chiyoda',
		'address_2'  => '',
		'city'       => 'Chiyoda',
		'state'      => 'JP13',
		'postcode'   => '100-0001',
		'country'    => 'JP',
		'email'      => 'taro@example.com',
		'phone'      => '0312345678',
	);

	/**
	 * A cart with a product to ship to Tokyo, and Pay at store beside COD and a
	 * bank transfer.
	 */
	public function setUp(): void {
		parent::setUp();

		add_filter( 'woocommerce_payment_gateways', array( 'WC_Gateway_AtStore_JP', 'add_gateway' ) );
		update_option( 'woocommerce_atstore_settings', array( 'enabled' => 'yes' ) );
		update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes' ) );
		update_option(
			'woocommerce_cod_settings',
			array(
				'enabled'             => 'yes',
				'extra_charge_name'   => 'COD fee',
				'extra_charge_amount' => '330',
			)
		);
		update_option( 'woocommerce_enable_guest_checkout', 'yes' );
		update_option( self::OPTION, '1' );
		WC()->payment_gateways()->init();

		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		add_filter( 'woocommerce_is_checkout', '__return_true' );

		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'Japan' );
		$zone->add_location( 'JP', 'country' );
		$zone->save();
		$this->zone_id  = $zone->get_id();
		$this->delivery = 'flat_rate:' . $zone->add_shipping_method( 'flat_rate' );
		$this->pickup   = 'local_pickup:' . $zone->add_shipping_method( 'local_pickup' );
		WC_Cache_Helper::get_transient_version( 'shipping', true );

		$this->product_id = $this->create_product( false );

		$this->reset_handler_state();
		$this->reset_session();
		WC()->customer->set_billing_location( 'JP', 'JP13', '100-0001', 'Chiyoda' );
		WC()->customer->set_shipping_location( 'JP', 'JP13', '100-0001', 'Chiyoda' );
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $this->product_id );

		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();
	}

	/**
	 * Put back what outlives a test.
	 */
	public function tearDown(): void {
		global $wp_rest_server, $wp;
		$wp_rest_server = null;
		unset( $wp->query_vars['order-pay'] );
		set_query_var( 'order-pay', '' );

		WC()->cart->empty_cart();
		$this->reset_session();
		$this->reset_handler_state();
		( new WC_Shipping_Zone( $this->zone_id ) )->delete();

		remove_filter( 'woocommerce_payment_gateways', array( 'WC_Gateway_AtStore_JP', 'add_gateway' ) );
		remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		remove_filter( 'woocommerce_is_checkout', '__return_true' );
		foreach ( array( 'atstore', 'bacs', 'cod' ) as $gateway_id ) {
			delete_option( 'woocommerce_' . $gateway_id . '_settings' );
		}
		WC()->payment_gateways()->init();

		parent::tearDown();
	}

	/**
	 * Create a product of 1,000 yen.
	 *
	 * @param bool $is_virtual Whether it needs no shipping.
	 * @return int Product ID.
	 */
	private function create_product( $is_virtual ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'Product' );
		$product->set_regular_price( '1000' );
		$product->set_virtual( $is_virtual );
		return $product->save();
	}

	/**
	 * Forget the selections and the calculated rates of the session.
	 */
	private function reset_session() {
		foreach ( array( 'chosen_payment_method', 'chosen_shipping_methods', 'previous_shipping_methods', 'shipping_method_counts', 'store_api_draft_order', 'shipping_for_package_0', 'shipping_for_package_1' ) as $key ) {
			WC()->session->__unset( $key );
		}
		WC()->shipping()->reset_shipping();
	}

	/**
	 * Forget what the handler keeps in static properties.
	 */
	private function reset_handler_state() {
		foreach (
			array(
				'request_payment_method' => null,
				'fee_basis_gateway_id'   => null,
				'request_order_id'       => null,
				'request_state_stack'    => array(),
			) as $name => $value
		) {
			$property = new ReflectionProperty( 'JP4WC_COD_Fee_Handler', $name );
			$property->setValue( null, $value );
		}
	}

	/**
	 * Dispatch a JSON request through the REST server.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route under the Store API.
	 * @param array<string, mixed> $body   JSON body.
	 * @return array{status: int, data: array<string, mixed>}
	 */
	private function request( $method, $route, array $body = array() ) {
		$request = new WP_REST_Request( $method, '/wc/store/v1' . $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		$response = jp4wc_tests_dispatch_rest_request( $request );

		return array(
			'status' => $response->get_status(),
			'data'   => json_decode( wp_json_encode( $response->get_data() ), true ),
		);
	}

	/**
	 * Select a rate the way the Checkout block does.
	 *
	 * @param string $rate_id Rate ID.
	 * @return array<string, mixed> The cart of the answer.
	 */
	private function select_rate( $rate_id ) {
		$response = $this->request(
			'POST',
			'/cart/select-shipping-rate',
			array(
				'package_id' => 0,
				'rate_id'    => $rate_id,
			)
		);
		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		return $response['data'];
	}

	/**
	 * Place the order of the cart.
	 *
	 * @param string $payment_method Payment method.
	 * @return array{status: int, data: array<string, mixed>}
	 */
	private function place_order( $payment_method ) {
		return $this->request(
			'POST',
			'/checkout',
			array(
				'billing_address'  => $this->address,
				'shipping_address' => $this->address,
				'payment_method'   => $payment_method,
			)
		);
	}

	/**
	 * Create an order to pay for.
	 *
	 * @param string $method_id Shipping method ID.
	 * @return WC_Order
	 */
	private function create_order( $method_id ) {
		$order = wc_create_order();
		$order->add_product( wc_get_product( $this->product_id ) );
		$order->set_address( $this->address, 'billing' );
		$item = new WC_Order_Item_Shipping();
		$item->set_method_id( $method_id );
		$order->add_item( $item );
		$order->calculate_totals();
		$order->save();
		return $order;
	}

	/**
	 * Pay for an order through the Store API.
	 *
	 * @param WC_Order $order          Order.
	 * @param string   $payment_method Payment method.
	 * @return array{status: int, data: array<string, mixed>}
	 */
	private function pay_for_order( WC_Order $order, $payment_method ) {
		return $this->request(
			'POST',
			'/checkout/' . $order->get_id(),
			array(
				'key'              => $order->get_order_key(),
				'billing_email'    => 'taro@example.com',
				'billing_address'  => $this->address,
				'shipping_address' => $this->address,
				'payment_method'   => $payment_method,
			)
		);
	}

	/**
	 * Whether Pay at store is on offer now.
	 *
	 * @return bool
	 */
	private function is_offered() {
		$ids = array_keys( WC()->payment_gateways()->get_available_payment_gateways() );
		$this->assertContains( 'bacs', $ids, 'Other methods stay.' );
		$this->assertContains( 'cod', $ids, 'Other methods stay.' );
		return in_array( 'atstore', $ids, true );
	}

	/**
	 * Put the cart in the state a new request loads it in: its items and the
	 * selections of the session, with no shipping calculated.
	 */
	private function forget_calculated_shipping() {
		$property = new ReflectionProperty( 'WC_Cart', 'shipping_methods' );
		$property->setValue( WC()->cart, array() );
	}

	// ---------------------------------------------------------------------
	// Cart and Checkout block.
	// ---------------------------------------------------------------------

	/**
	 * The answer to each switch already has the right list.
	 */
	public function test_switching_to_delivery_and_back() {
		$this->assertContains( 'atstore', $this->select_rate( $this->pickup )['payment_methods'] );

		$cart = $this->select_rate( $this->delivery );
		$this->assertNotContains( 'atstore', $cart['payment_methods'] );
		$this->assertContains( 'bacs', $cart['payment_methods'] );
		$this->assertContains( 'cod', $cart['payment_methods'] );

		$this->assertContains( 'atstore', $this->select_rate( $this->pickup )['payment_methods'] );
	}

	/**
	 * With the setting off, or never saved, a delivery offers it as before.
	 */
	public function test_a_delivery_offers_it_while_the_setting_is_off() {
		update_option( self::OPTION, '' );
		$this->assertContains( 'atstore', $this->select_rate( $this->delivery )['payment_methods'] );

		delete_option( self::OPTION );
		$this->assertContains( 'atstore', $this->select_rate( $this->delivery )['payment_methods'] );
		$this->assertSame( 200, $this->place_order( 'atstore' )['status'] );
	}

	/**
	 * The order of a delivery cannot be placed with it, in a request that starts
	 * without calculated shipping, as a real one does.
	 */
	public function test_a_delivery_order_is_refused() {
		$this->select_rate( $this->delivery );
		$this->forget_calculated_shipping();

		$response = $this->place_order( 'atstore' );

		$this->assertSame( 400, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( 'woocommerce_rest_checkout_payment_method_disabled', $response['data']['code'] );
	}

	/**
	 * The order of a pickup is placed with it.
	 */
	public function test_a_pickup_order_is_placed() {
		$this->select_rate( $this->pickup );
		$this->forget_calculated_shipping();

		$response = $this->place_order( 'atstore' );

		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		$order = wc_get_order( $response['data']['order_id'] );
		$this->assertSame( 'atstore', $order->get_payment_method() );
		$this->assertSame( 'on-hold', $order->get_status() );
	}

	/**
	 * The Checkout block tells the server about a switch from COD to Pay at
	 * store in a request that reads the list before the shipping is calculated.
	 * The switch is stored, and the answer has no COD fee.
	 */
	public function test_a_switch_from_cod_is_stored_before_the_shipping_is_calculated() {
		WC()->session->set( 'chosen_payment_method', 'cod' );
		$this->assertSame( array( 'COD fee' ), wp_list_pluck( $this->select_rate( $this->pickup )['fees'], 'name' ) );
		$this->forget_calculated_shipping();

		$response = $this->request(
			'POST',
			'/cart/extensions',
			array(
				'namespace' => 'jp4wc-add-gateway-fee',
				'data'      => array(
					'action'     => 'add-fee',
					'gateway_id' => 'atstore',
				),
			)
		);

		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( 'atstore', WC()->session->get( 'chosen_payment_method' ) );
		$this->assertSame( array(), $response['data']['fees'] );
	}

	/**
	 * One shipment picked up is enough: the customer comes to the store.
	 */
	public function test_one_pickup_among_several_shipments_keeps_it() {
		WC()->cart->add_to_cart( $this->create_product( false ) );
		$split = static function ( $packages ) {
			$package  = reset( $packages );
			$packages = array();
			foreach ( $package['contents'] as $key => $item ) {
				$packages[] = array_merge( $package, array( 'contents' => array( $key => $item ) ) );
			}
			return $packages;
		};
		add_filter( 'woocommerce_cart_shipping_packages', $split );

		try {
			WC()->session->set( 'chosen_shipping_methods', array( $this->delivery, $this->delivery ) );
			WC()->cart->calculate_totals();
			$this->assertCount( 2, WC()->cart->get_shipping_methods() );
			$this->assertFalse( $this->is_offered() );

			WC()->session->set( 'chosen_shipping_methods', array( $this->delivery, $this->pickup ) );
			WC()->cart->calculate_totals();
			$this->assertTrue( $this->is_offered() );
		} finally {
			remove_filter( 'woocommerce_cart_shipping_packages', $split );
		}
	}

	/**
	 * A cart that needs no shipping offers it, whatever was chosen before.
	 */
	public function test_a_cart_without_shipping_offers_it_after_a_delivery() {
		$this->select_rate( $this->delivery );
		$this->assertFalse( $this->is_offered() );

		foreach ( array_keys( WC()->cart->get_cart() ) as $key ) {
			WC()->cart->remove_cart_item( $key );
		}
		WC()->cart->add_to_cart( $this->create_product( true ) );
		WC()->session->set( 'chosen_shipping_methods', array( $this->delivery ) );
		WC()->cart->calculate_totals();

		$this->assertTrue( $this->is_offered() );
	}

	/**
	 * Without a cart, as in the admin, the list stays as it is.
	 */
	public function test_it_stays_without_a_cart() {
		$this->select_rate( $this->delivery );
		$cart = WC()->cart;

		WC()->cart = null;

		try {
			$this->assertTrue( $this->is_offered() );
		} finally {
			WC()->cart = $cart;
		}
	}

	/**
	 * With "Hide cash on delivery for local pickup" on as well, a delivery offers
	 * COD only and a pickup Pay at store only.
	 */
	public function test_with_the_cod_setting_one_of_the_two_is_offered() {
		update_option( 'wc4jp-cod-hide-for-pickup', '1' );

		$both = array( 'atstore', 'cod' );
		$this->assertSame( array( 'cod' ), array_values( array_intersect( $both, $this->select_rate( $this->delivery )['payment_methods'] ) ) );
		$this->assertSame( array( 'atstore' ), array_values( array_intersect( $both, $this->select_rate( $this->pickup )['payment_methods'] ) ) );
	}

	/**
	 * The gateway itself stays available for a delivery: the Checkout block loads
	 * its script only when it is as the page loads, and the customer can still
	 * switch to a pickup there.
	 */
	public function test_the_gateway_itself_stays_available_for_a_delivery() {
		$this->select_rate( $this->delivery );

		$this->assertFalse( $this->is_offered() );
		$this->assertTrue( WC()->payment_gateways()->payment_gateways()['atstore']->is_available() );
	}

	/**
	 * The two copies of the classic checkout script are the same code: a store
	 * loads one or the other, and the E2E tests see only one.
	 */
	public function test_both_copies_of_the_classic_script_are_the_same_code() {
		$code = array();
		foreach ( array( 'checkout.js', 'checkout.min.js' ) as $file ) {
			$script = file_get_contents( JP4WC_ABSPATH . 'assets/js/' . $file );
			$script = preg_replace( '#/\*.*?\*/|^\s*//[^\n]*$#ms', '', $script );
			$script = substr( $script, strpos( $script, "'use strict'" ) );
			$code[] = preg_replace( '/\s+/', '', str_replace( '$(', 'a(', $script ) );
		}

		$this->assertStringContainsString( "on('payment_method_selected'", $code[0] );
		$this->assertSame( $code[0], $code[1] );
	}

	// ---------------------------------------------------------------------
	// Which shipping methods are a pickup.
	// ---------------------------------------------------------------------

	/**
	 * Offer one more rate in the zone and select it.
	 *
	 * @param string $method_id Shipping method ID.
	 * @return bool Whether the answer offers Pay at store.
	 */
	private function offered_with_rate_of( $method_id ) {
		$add_rate = static function ( $rates ) use ( $method_id ) {
			$rates[ $method_id . ':0' ] = new WC_Shipping_Rate( $method_id . ':0', 'Rate', 0, array(), $method_id );
			return $rates;
		};
		add_filter( 'woocommerce_package_rates', $add_rate );
		$this->reset_session();
		// WooCommerce picks the default rate while the rates differ from the last ones.
		WC()->cart->calculate_totals();

		try {
			return in_array( 'atstore', $this->select_rate( $method_id . ':0' )['payment_methods'], true );
		} finally {
			remove_filter( 'woocommerce_package_rates', $add_rate );
		}
	}

	/**
	 * The Checkout block's own pickup locations are a pickup, and a plugin's
	 * method is one once it is in WooCommerce's list.
	 */
	public function test_pickup_locations_and_methods_of_other_plugins() {
		$this->assertTrue( $this->offered_with_rate_of( 'pickup_location' ) );
		$this->assertFalse( $this->offered_with_rate_of( 'acme_counter' ) );

		$add_method = static function ( $method_ids ) {
			$method_ids[] = 'acme_counter';
			return $method_ids;
		};
		add_filter( 'woocommerce_local_pickup_methods', $add_method );
		try {
			$this->assertTrue( $this->offered_with_rate_of( 'acme_counter' ) );
		} finally {
			remove_filter( 'woocommerce_local_pickup_methods', $add_method );
		}
	}

	// ---------------------------------------------------------------------
	// Paying for an existing order: the order counts, not the cart.
	// ---------------------------------------------------------------------

	/**
	 * Open the order-pay page of an order.
	 *
	 * @param WC_Order $order Order.
	 */
	private function open_order_pay_page( WC_Order $order ) {
		global $wp;
		$wp->query_vars['order-pay'] = $order->get_id();
		set_query_var( 'order-pay', $order->get_id() );
	}

	/**
	 * The order-pay page of a delivery, with a pickup in the cart.
	 */
	public function test_the_order_pay_page_of_a_delivery_hides_it() {
		$this->select_rate( $this->pickup );
		$this->open_order_pay_page( $this->create_order( 'flat_rate' ) );
		$this->assertFalse( $this->is_offered() );
	}

	/**
	 * The order-pay page of a pickup, with a delivery in the cart.
	 */
	public function test_the_order_pay_page_of_a_pickup_offers_it() {
		$this->select_rate( $this->delivery );
		$this->open_order_pay_page( $this->create_order( 'local_pickup' ) );
		$this->assertTrue( $this->is_offered() );
	}

	/**
	 * The order-pay page of an order without a shipping line, such as one made
	 * in the admin, with a delivery in the cart.
	 */
	public function test_the_order_pay_page_of_an_order_without_shipping_offers_it() {
		$this->select_rate( $this->delivery );
		$order = $this->create_order( 'flat_rate' );
		$order->remove_order_items( 'shipping' );
		$order->save();
		$this->open_order_pay_page( $order );
		$this->assertTrue( $this->is_offered() );
	}

	/**
	 * The Store API refuses it for a delivery order, with a pickup in the cart.
	 */
	public function test_the_store_api_refuses_it_for_an_existing_delivery_order() {
		$this->select_rate( $this->pickup );
		$order = $this->create_order( 'flat_rate' );

		$response = $this->pay_for_order( $order, 'atstore' );

		$this->assertSame( 400, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( 'woocommerce_rest_checkout_payment_method_disabled', $response['data']['code'] );
		$this->assertSame( 'pending', wc_get_order( $order->get_id() )->get_status() );
	}

	/**
	 * The Store API takes it for a pickup order, with a delivery in the cart.
	 */
	public function test_the_store_api_takes_it_for_an_existing_pickup_order() {
		$this->select_rate( $this->delivery );
		$order = $this->create_order( 'local_pickup' );

		$response = $this->pay_for_order( $order, 'atstore' );

		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( 'atstore', wc_get_order( $order->get_id() )->get_payment_method() );
	}

	// ---------------------------------------------------------------------
	// Setting.
	// ---------------------------------------------------------------------

	/**
	 * The settings REST reports it off until it is saved, and stores '1' or ''.
	 */
	public function test_the_settings_rest_saves_it_as_a_checkbox() {
		delete_option( self::OPTION );
		$api = new JP4WC_Settings_API();

		$this->assertSame( '', $api->get_settings( new WP_REST_Request() )->get_data()['atstore-hide-for-delivery'] );

		foreach ( array(
			array( '1', '1' ),
			array( '', '' ),
			array( true, '1' ),
			array( 'yes', '' ),
			array( array( '1' ), '' ),
		) as list( $posted, $saved ) ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_param( 'atstore-hide-for-delivery', $posted );
			$data = $api->update_settings( $request )->get_data();

			$this->assertSame( $saved, get_option( self::OPTION ) );
			$this->assertSame( $saved, $data['atstore-hide-for-delivery'] );
		}
	}
}
