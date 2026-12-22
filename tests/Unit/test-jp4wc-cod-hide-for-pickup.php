<?php
/**
 * Tests for leaving out cash on delivery and its fee for local pickup
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * While "Hide cash on delivery for local pickup" is on, an order picked up at
 * the store offers neither COD nor COD2 and has no COD fee (#425). The cart is
 * a real one in a shipping zone with a flat rate and a local pickup, and the
 * Store API is reached through dispatched requests.
 */
class JP4WC_COD_Hide_For_Pickup_Test extends WP_UnitTestCase {

	/**
	 * Setting under test.
	 */
	const OPTION = 'wc4jp-cod-hide-for-pickup';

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
	 * A cart with a product to ship to Tokyo, and both COD gateways on.
	 */
	public function setUp(): void {
		parent::setUp();

		add_filter( 'woocommerce_payment_gateways', array( 'WC_Gateway_COD2', 'add_gateway' ) );
		$fee = array(
			'enabled'             => 'yes',
			'extra_charge_name'   => 'COD fee',
			'extra_charge_amount' => '330',
		);
		update_option( 'woocommerce_cod_settings', $fee );
		update_option( 'woocommerce_cod2_settings', $fee );
		update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes' ) );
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
		set_query_var( 'wc-ajax', '' );

		WC()->cart->empty_cart();
		$this->reset_session();
		$this->reset_handler_state();
		( new WC_Shipping_Zone( $this->zone_id ) )->delete();

		remove_filter( 'woocommerce_payment_gateways', array( 'WC_Gateway_COD2', 'add_gateway' ) );
		remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		remove_filter( 'woocommerce_is_checkout', '__return_true' );
		foreach ( array( 'cod', 'cod2', 'bacs' ) as $gateway_id ) {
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
	 * The COD gateways in a list of gateway IDs.
	 *
	 * @param string[] $ids Gateway IDs.
	 * @return string[]
	 */
	private function cod_in( array $ids ) {
		return array_values( array_intersect( array( 'cod', 'cod2' ), $ids ) );
	}

	/**
	 * The COD gateways on offer now.
	 *
	 * @return string[]
	 */
	private function offered() {
		$ids = array_keys( WC()->payment_gateways()->get_available_payment_gateways() );
		$this->assertContains( 'bacs', $ids, 'Other methods stay.' );
		return $this->cod_in( $ids );
	}

	/**
	 * Both COD gateways.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function gateways() {
		return array(
			'cod'  => array( 'cod' ),
			'cod2' => array( 'cod2' ),
		);
	}

	// ---------------------------------------------------------------------
	// Cart and Checkout block.
	// ---------------------------------------------------------------------

	/**
	 * The answer to the switch itself drops the methods and the fee, though the
	 * session still has COD chosen, and the switch back restores both.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Gateway.
	 */
	public function test_switching_to_pickup_and_back( $gateway_id ) {
		WC()->session->set( 'chosen_payment_method', $gateway_id );

		$cart = $this->select_rate( $this->delivery );
		$this->assertSame( array( 'cod', 'cod2' ), $this->cod_in( $cart['payment_methods'] ) );
		$this->assertSame( array( 'COD fee' ), wp_list_pluck( $cart['fees'], 'name' ) );

		$cart = $this->select_rate( $this->pickup );
		$this->assertSame( $gateway_id, WC()->session->get( 'chosen_payment_method' ), 'The session still has COD.' );
		$this->assertSame( array(), $this->cod_in( $cart['payment_methods'] ) );
		$this->assertContains( 'bacs', $cart['payment_methods'] );
		$this->assertSame( array(), $cart['fees'] );

		$cart = $this->select_rate( $this->delivery );
		$this->assertSame( array( 'cod', 'cod2' ), $this->cod_in( $cart['payment_methods'] ) );
		$this->assertSame( array( 'COD fee' ), wp_list_pluck( $cart['fees'], 'name' ) );
	}

	/**
	 * With the setting off, or never saved, nothing changes for pickup.
	 */
	public function test_pickup_offers_cod_while_the_setting_is_off() {
		WC()->session->set( 'chosen_payment_method', 'cod' );

		update_option( self::OPTION, '' );
		$cart = $this->select_rate( $this->pickup );
		$this->assertSame( array( 'cod', 'cod2' ), $this->cod_in( $cart['payment_methods'] ) );
		$this->assertSame( array( 'COD fee' ), wp_list_pluck( $cart['fees'], 'name' ) );

		delete_option( self::OPTION );
		$cart = $this->select_rate( $this->pickup );
		$this->assertSame( array( 'cod', 'cod2' ), $this->cod_in( $cart['payment_methods'] ) );
	}

	/**
	 * The order of a pickup cannot be placed with COD.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Gateway.
	 */
	public function test_a_pickup_order_is_refused_with_cod( $gateway_id ) {
		$this->select_rate( $this->pickup );

		$response = $this->place_order( $gateway_id );

		$this->assertSame( 400, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( 'woocommerce_rest_checkout_payment_method_disabled', $response['data']['code'] );
	}

	/**
	 * A pickup order paid another way has no COD fee, whatever was chosen before.
	 */
	public function test_a_pickup_order_paid_another_way_has_no_fee() {
		WC()->session->set( 'chosen_payment_method', 'cod' );
		$this->select_rate( $this->pickup );

		$response = $this->place_order( 'bacs' );

		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( array(), wc_get_order( $response['data']['order_id'] )->get_fees() );
	}

	/**
	 * A delivery is still ordered with COD and its fee.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Gateway.
	 */
	public function test_a_delivery_order_is_placed_with_cod_and_its_fee( $gateway_id ) {
		$this->select_rate( $this->delivery );

		$response = $this->place_order( $gateway_id );

		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		$order = wc_get_order( $response['data']['order_id'] );
		$this->assertSame( $gateway_id, $order->get_payment_method() );
		$this->assertSame( 1330.0, (float) $order->get_total() );
	}

	/**
	 * One shipment picked up is enough: COD pays for the whole order.
	 */
	public function test_one_pickup_among_several_shipments_hides_cod() {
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
		WC()->session->set( 'chosen_payment_method', 'cod' );

		try {
			WC()->session->set( 'chosen_shipping_methods', array( $this->delivery, $this->delivery ) );
			WC()->cart->calculate_totals();
			$this->assertCount( 2, WC()->cart->get_shipping_methods() );
			$this->assertSame( array( 'cod', 'cod2' ), $this->offered() );
			$this->assertCount( 1, WC()->cart->get_fees() );

			WC()->session->set( 'chosen_shipping_methods', array( $this->delivery, $this->pickup ) );
			WC()->cart->calculate_totals();
			$this->assertSame( array(), $this->offered() );
			$this->assertCount( 0, WC()->cart->get_fees() );
		} finally {
			remove_filter( 'woocommerce_cart_shipping_packages', $split );
		}
	}

	/**
	 * Another cart picked up at the store, calculated while the main one is, has
	 * no fee and leaves the main cart's. WooCommerce Subscriptions calculates its
	 * recurring carts this way.
	 */
	public function test_a_pickup_cart_calculated_inside_a_delivery_keeps_the_fee_of_the_delivery() {
		WC()->session->set( 'chosen_payment_method', 'cod' );
		WC()->session->set( 'chosen_shipping_methods', array( $this->delivery ) );

		$inner     = null;
		$calculate = function ( $total ) use ( &$inner, &$calculate ) {
			remove_filter( 'woocommerce_calculated_total', $calculate );
			$inner = clone WC()->cart;
			WC()->session->set( 'chosen_shipping_methods', array( $this->pickup ) );
			$inner->calculate_totals();
			WC()->session->set( 'chosen_shipping_methods', array( $this->delivery ) );
			return $total;
		};
		add_filter( 'woocommerce_calculated_total', $calculate );
		try {
			WC()->cart->calculate_totals();
		} finally {
			remove_filter( 'woocommerce_calculated_total', $calculate );
		}

		$this->assertSame( array( 'local_pickup' ), array_values( wp_list_pluck( $inner->get_shipping_methods(), 'method_id' ) ) );
		$this->assertCount( 0, $inner->get_fees() );
		$this->assertSame( 1000.0, (float) $inner->get_total( 'edit' ) );
		$this->assertSame( array( 'COD fee' ), array_values( wp_list_pluck( WC()->cart->get_fees(), 'name' ) ) );
		$this->assertSame( 330.0, (float) WC()->cart->get_fee_total() );
		$this->assertSame( 1330.0, (float) WC()->cart->get_total( 'edit' ) );
	}

	/**
	 * A cart that needs no shipping ignores a pickup chosen before.
	 */
	public function test_a_cart_without_shipping_offers_cod_after_a_pickup() {
		WC()->session->set( 'chosen_payment_method', 'cod' );
		$this->select_rate( $this->pickup );

		foreach ( array_keys( WC()->cart->get_cart() ) as $key ) {
			WC()->cart->remove_cart_item( $key );
		}
		WC()->cart->add_to_cart( $this->create_product( true ) );
		WC()->session->set( 'chosen_shipping_methods', array( $this->pickup ) );
		WC()->cart->calculate_totals();

		$this->assertSame( array( 'cod', 'cod2' ), $this->offered() );
		$this->assertCount( 1, WC()->cart->get_fees() );
	}

	/**
	 * Without a cart, as in the admin, the list stays as it is.
	 */
	public function test_gateways_stay_without_a_cart() {
		$this->select_rate( $this->pickup );
		$cart = WC()->cart;

		WC()->cart = null;

		try {
			$this->assertSame( array( 'cod', 'cod2' ), $this->offered() );
		} finally {
			WC()->cart = $cart;
		}
	}

	// ---------------------------------------------------------------------
	// Which shipping methods are a pickup.
	// ---------------------------------------------------------------------

	/**
	 * Offer one more rate in the zone and select it.
	 *
	 * @param string $method_id Shipping method ID.
	 * @return string[] The COD gateways of the answer.
	 */
	private function cod_with_rate_of( $method_id ) {
		$add_rate = static function ( $rates ) use ( $method_id ) {
			$rates[ $method_id . ':0' ] = new WC_Shipping_Rate( $method_id . ':0', 'Rate', 0, array(), $method_id );
			return $rates;
		};
		add_filter( 'woocommerce_package_rates', $add_rate );
		$this->reset_session();
		// WooCommerce picks the default rate while the rates differ from the last ones.
		WC()->cart->calculate_totals();

		try {
			return $this->cod_in( $this->select_rate( $method_id . ':0' )['payment_methods'] );
		} finally {
			remove_filter( 'woocommerce_package_rates', $add_rate );
		}
	}

	/**
	 * The Checkout block's own pickup locations.
	 */
	public function test_a_pickup_location_hides_cod() {
		$this->assertSame( array(), $this->cod_with_rate_of( 'pickup_location' ) );
	}

	/**
	 * A plugin's method counts once it is in WooCommerce's list, and not before.
	 */
	public function test_a_method_in_the_filter_of_woocommerce_hides_cod() {
		$this->assertSame( array( 'cod', 'cod2' ), $this->cod_with_rate_of( 'acme_counter' ) );

		$add_method = static function ( $method_ids ) {
			$method_ids[] = 'acme_counter';
			return $method_ids;
		};
		add_filter( 'woocommerce_local_pickup_methods', $add_method );
		try {
			$this->assertSame( array(), $this->cod_with_rate_of( 'acme_counter' ) );
		} finally {
			remove_filter( 'woocommerce_local_pickup_methods', $add_method );
		}
	}

	/**
	 * A plugin's method that declares support for `local-pickup` counts too.
	 */
	public function test_a_method_that_supports_local_pickup_hides_cod() {
		$method           = new WC_Shipping_Flat_Rate();
		$method->id       = 'acme_locker';
		$method->supports = array( 'local-pickup' );

		$add_method = static function ( $methods ) use ( $method ) {
			$methods['acme_locker'] = $method;
			return $methods;
		};
		add_filter( 'woocommerce_shipping_methods', $add_method );
		WC()->shipping()->load_shipping_methods();
		try {
			$this->assertSame( array(), $this->cod_with_rate_of( 'acme_locker' ) );
		} finally {
			remove_filter( 'woocommerce_shipping_methods', $add_method );
			WC()->shipping()->unregister_shipping_methods();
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
	 * The order-pay page of a pickup, with a delivery in the cart.
	 */
	public function test_the_order_pay_page_of_a_pickup_hides_cod() {
		$this->select_rate( $this->delivery );
		$this->open_order_pay_page( $this->create_order( 'local_pickup' ) );
		$this->assertSame( array(), $this->offered() );
	}

	/**
	 * The order-pay page of a delivery, with a pickup in the cart.
	 */
	public function test_the_order_pay_page_of_a_delivery_offers_cod() {
		$this->select_rate( $this->pickup );
		$this->open_order_pay_page( $this->create_order( 'flat_rate' ) );
		$this->assertSame( array( 'cod', 'cod2' ), $this->offered() );
	}

	/**
	 * A wc-ajax request works on the cart, whatever order-pay it carries.
	 */
	public function test_a_wc_ajax_request_ignores_the_order_pay_query_var() {
		$this->select_rate( $this->pickup );
		$this->open_order_pay_page( $this->create_order( 'flat_rate' ) );
		set_query_var( 'wc-ajax', 'jp4wc_test' );

		$offered = null;
		$check   = function () use ( &$offered ) {
			$offered = $this->offered();
		};
		add_action( 'wc_ajax_jp4wc_test', $check );
		do_action( 'wc_ajax_jp4wc_test' );

		$this->assertSame( array(), $offered );
	}

	/**
	 * The Store API refuses COD for a pickup order, with a delivery in the cart.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Gateway.
	 */
	public function test_the_store_api_refuses_cod_for_an_existing_pickup_order( $gateway_id ) {
		$this->select_rate( $this->delivery );
		$order = $this->create_order( 'local_pickup' );

		$response = $this->pay_for_order( $order, $gateway_id );

		$this->assertSame( 400, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( 'woocommerce_rest_checkout_payment_method_disabled', $response['data']['code'] );
		$this->assertSame( 'pending', wc_get_order( $order->get_id() )->get_status() );
	}

	/**
	 * The Store API takes COD for a delivery order, with a pickup in the cart,
	 * and the cart is what counts again afterwards.
	 *
	 * @dataProvider gateways
	 *
	 * @param string $gateway_id Gateway.
	 */
	public function test_the_store_api_takes_cod_for_an_existing_delivery_order( $gateway_id ) {
		$this->select_rate( $this->pickup );
		$order = $this->create_order( 'flat_rate' );

		// COD2 empties the cart once the order is paid; keep it to look at it below.
		$offered = null;
		$release = function ( $response, $handler, $request ) use ( &$offered ) {
			if ( false !== strpos( $request->get_route(), '/checkout/' ) ) {
				$offered = JP4WC_COD_Fee_Handler::jp4wc_hide_cod_for_local_pickup( WC()->payment_gateways()->payment_gateways() );
			}
			return $response;
		};
		add_filter( 'rest_request_after_callbacks', $release, 9, 3 );
		try {
			$response = $this->pay_for_order( $order, $gateway_id );
		} finally {
			remove_filter( 'rest_request_after_callbacks', $release, 9 );
		}

		$this->assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		$this->assertSame( $gateway_id, wc_get_order( $order->get_id() )->get_payment_method() );
		$this->assertArrayHasKey( 'cod', $offered, 'The order counts until the request is over.' );
		$property = new ReflectionProperty( 'JP4WC_COD_Fee_Handler', 'request_order_id' );
		$this->assertNull( $property->getValue(), 'The next request does not see the order.' );
	}

	/**
	 * During a plugin update this version's fee class can run with an earlier
	 * version's handler, so it calls the new method only when it is there. The
	 * loaded class cannot be swapped here, hence the look at the source.
	 */
	public function test_the_fee_class_checks_that_the_handler_has_the_method() {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-jp4wc-cod-fee.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		$this->assertSame( 1, substr_count( $source, 'JP4WC_COD_Fee_Handler::is_hidden_for_local_pickup(' ) );
		$this->assertMatchesRegularExpression(
			"/&& method_exists\( 'JP4WC_COD_Fee_Handler', 'is_hidden_for_local_pickup' \)\s+&& JP4WC_COD_Fee_Handler::is_hidden_for_local_pickup\( /",
			$source
		);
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

		$this->assertSame( '', $api->get_settings( new WP_REST_Request() )->get_data()['cod-hide-for-pickup'] );

		foreach ( array(
			array( '1', '1' ),
			array( '', '' ),
			array( true, '1' ),
			array( 'yes', '' ),
			array( array( '1' ), '' ),
		) as list( $posted, $saved ) ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_param( 'cod-hide-for-pickup', $posted );
			$data = $api->update_settings( $request )->get_data();

			$this->assertSame( $saved, get_option( self::OPTION ) );
			$this->assertSame( $saved, $data['cod-hide-for-pickup'] );
		}
	}
}
