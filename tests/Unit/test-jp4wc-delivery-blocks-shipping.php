<?php
/**
 * Tests for hiding the Checkout block's delivery fields when the cart needs no shipping
 *
 * @package Japanized_For_WooCommerce
 */

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;

/**
 * The Checkout block showed the delivery date and time to a cart of
 * downloads only, and refused the order when they were required (#370).
 * With WooCommerce 9.9 or later, both fields carry a `hidden` condition on
 * cart.needs_shipping, and a value posted for a hidden field is kept out of
 * the order.
 */
class JP4WC_Delivery_Blocks_Shipping_Test extends WP_UnitTestCase {

	/**
	 * Options the tests change.
	 *
	 * @var string[]
	 */
	private $options = array(
		'wc4jp-delivery-date',
		'wc4jp-delivery-date-required',
		'wc4jp-delivery-time-zone',
		'wc4jp-delivery-time-zone-required',
		'wc4jp-unspecified-date',
		'wc4jp-unspecified-time',
		'wc4jp_time_zone_details',
		'woocommerce_bacs_settings',
		'woocommerce_enable_guest_checkout',
	);

	/**
	 * IDs of the shipping zones a test created.
	 *
	 * @var int[]
	 */
	private $zone_ids = array();

	/**
	 * The billing address the orders are placed with.
	 *
	 * @var array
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
		'phone'      => '0312345678',
	);

	/**
	 * Load the integration and start from the default options.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'JP4WC_Delivery_Blocks_Integration' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/blocks/class-jp4wc-delivery-blocks-integration.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Delivery_Blocks_Integration' ) );

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Undo what the tests registered, created and changed.
	 */
	public function tearDown(): void {
		foreach ( array( 'jp4wc/delivery-date', 'jp4wc/delivery-time' ) as $field_id ) {
			__internal_woocommerce_blocks_deregister_checkout_field( $field_id );
		}
		$this->set_wc_version( null );

		remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		remove_filter( 'woocommerce_is_checkout', '__return_true' );
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		if ( WC()->session ) {
			WC()->session->__unset( 'store_api_draft_order' );
		}

		foreach ( $this->zone_ids as $zone_id ) {
			( new WC_Shipping_Zone( $zone_id ) )->delete();
		}
		$this->zone_ids = array();
		WC_Cache_Helper::get_transient_version( 'shipping', true );

		global $wp_rest_server;
		$wp_rest_server = null;

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
		WC()->payment_gateways()->init();

		parent::tearDown();
	}

	/**
	 * Set the WooCommerce version the integration sees.
	 *
	 * @param string|null $version A version, or null for WC_VERSION.
	 */
	private function set_wc_version( $version ) {
		$property = new ReflectionProperty( 'JP4WC_Delivery_Blocks_Integration', 'wc_version' );
		$property->setValue( null, $version );
	}

	/**
	 * Turn on both delivery fields, required.
	 */
	private function enable_required_fields() {
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-date-required', '1' );
		update_option( 'wc4jp-delivery-time-zone', '1' );
		update_option( 'wc4jp-delivery-time-zone-required', '1' );
		update_option(
			'wc4jp_time_zone_details',
			array(
				array(
					'start_time' => '14:00',
					'end_time'   => '16:00',
				),
			)
		);
	}

	/**
	 * The fields WooCommerce registered.
	 *
	 * @return array
	 */
	private function registered_fields() {
		return Package::container()->get( CheckoutFields::class )->get_additional_fields();
	}

	/**
	 * Ship to Japan for free, so that a physical product needs shipping.
	 */
	private function add_shipping_zone() {
		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'Japan (JP4WC test)' );
		$zone->add_location( 'JP', 'country' );
		$zone->save();
		$zone->add_shipping_method( 'free_shipping' );
		$this->zone_ids[] = $zone->get_id();
		WC_Cache_Helper::get_transient_version( 'shipping', true );
	}

	/**
	 * Register the delivery fields from the current options and put a
	 * product in the cart.
	 *
	 * @param bool $needs_shipping Whether the product is a physical one
	 *                             with a shipping zone, or a virtual one.
	 */
	private function prepare_block_checkout( $needs_shipping ) {
		update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes' ) );
		update_option( 'woocommerce_enable_guest_checkout', 'yes' );
		WC()->payment_gateways()->init();

		// A dispatched request has no nonce and is not a "real" checkout page request.
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		add_filter( 'woocommerce_is_checkout', '__return_true' );

		jp4wc_tests_without_known_php85_notices( array( new JP4WC_Delivery_Blocks_Integration(), 'register_checkout_fields' ) );

		if ( $needs_shipping ) {
			$this->add_shipping_zone();
		}

		$product = new WC_Product_Simple();
		$product->set_name( $needs_shipping ? 'Book' : 'PDF guide' );
		$product->set_regular_price( '500' );
		$product->set_virtual( ! $needs_shipping );
		$product->save();

		WC()->cart->empty_cart();
		WC()->session->set( 'store_api_draft_order', null );
		WC()->cart->add_to_cart( $product->get_id() );

		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();
	}

	/**
	 * Place a Checkout block order.
	 *
	 * @param array $additional_fields Values sent for the additional fields.
	 * @return WP_REST_Response
	 */
	private function place_block_order( array $additional_fields ) {
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'billing_address'   => array_merge( $this->address, array( 'email' => 'taro@example.com' ) ),
					'shipping_address'  => $this->address,
					'payment_method'    => 'bacs',
					'additional_fields' => (object) $additional_fields,
				)
			)
		);

		return jp4wc_tests_dispatch_rest_request( $request );
	}

	/**
	 * The first delivery date the field offers.
	 *
	 * @return string
	 */
	private function first_delivery_date() {
		return $this->registered_fields()['jp4wc/delivery-date']['options'][0]['value'];
	}

	/**
	 * An order with both delivery fields saved, and a request for a route.
	 *
	 * @param string $route The request's route.
	 * @return array The order and the request.
	 */
	private function order_and_request( $route ) {
		$order = wc_create_order();
		$order->update_meta_data( '_wc_other/jp4wc/delivery-date', '2026-12-10' );
		$order->update_meta_data( '_wc_other/jp4wc/delivery-time', '14:00-16:00' );
		$order->save();

		return array( $order, new WP_REST_Request( 'POST', $route ) );
	}

	// ------------------------------------------------------------------
	// Registration
	// ------------------------------------------------------------------

	/**
	 * Both fields are hidden when the cart needs no shipping, stay required
	 * otherwise, and the clean-up is hooked.
	 */
	public function test_both_fields_are_hidden_when_the_cart_needs_no_shipping() {
		$this->enable_required_fields();

		jp4wc_tests_without_known_php85_notices( array( new JP4WC_Delivery_Blocks_Integration(), 'register_checkout_fields' ) );

		$fields   = $this->registered_fields();
		$expected = array(
			'cart' => array(
				'type'       => 'object',
				'required'   => array( 'needs_shipping' ),
				'properties' => array(
					'needs_shipping' => array( 'const' => false ),
				),
			),
		);
		foreach ( array( 'jp4wc/delivery-date', 'jp4wc/delivery-time' ) as $field_id ) {
			$this->assertArrayHasKey( $field_id, $fields, $field_id . ' must be registered.' );
			$this->assertSame( $expected, $fields[ $field_id ]['hidden'] );
			$this->assertTrue( $fields[ $field_id ]['required'] );
		}
		$this->assertSame(
			10,
			has_action( 'woocommerce_store_api_checkout_update_order_from_request', array( 'JP4WC_Delivery_Blocks_Integration', 'clear_hidden_fields_from_order' ) )
		);
	}

	/**
	 * Before WooCommerce 9.9 the fields are registered as they always were:
	 * those versions do not check `hidden`, so a condition there could hide
	 * the field for every cart. The fields show, so a value the shopper
	 * chose there is kept, even for a cart that needs no shipping.
	 */
	public function test_fields_are_not_hidden_before_woocommerce_9_9() {
		$this->enable_required_fields();
		$this->set_wc_version( '9.8.5' );
		$this->prepare_block_checkout( false );
		$this->assertFalse( WC()->cart->needs_shipping() );

		$fields = $this->registered_fields();
		foreach ( array( 'jp4wc/delivery-date', 'jp4wc/delivery-time' ) as $field_id ) {
			$this->assertArrayHasKey( $field_id, $fields, $field_id . ' must be registered.' );
			$this->assertFalse( $fields[ $field_id ]['hidden'] );
			$this->assertTrue( $fields[ $field_id ]['required'] );
		}
		$this->assertFalse(
			has_action( 'woocommerce_store_api_checkout_update_order_from_request', array( 'JP4WC_Delivery_Blocks_Integration', 'clear_hidden_fields_from_order' ) )
		);

		$date     = $this->first_delivery_date();
		$response = $this->place_block_order(
			array(
				'jp4wc/delivery-date' => $date,
				'jp4wc/delivery-time' => '14:00-16:00',
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The order must be accepted: ' . wp_json_encode( $data ) );
		$order = wc_get_order( $data['order_id'] );
		$this->assertSame( $date, $order->get_meta( '_wc_other/jp4wc/delivery-date', true ) );
		$this->assertSame( '14:00-16:00', $order->get_meta( '_wc_other/jp4wc/delivery-time', true ) );
	}

	/**
	 * WooCommerce 9.9 evaluates a condition as the `properties` of the
	 * checkout document (10.0 does the same for one that starts at `cart`),
	 * and the PHPUnit WooCommerce is newer, so evaluate the registered
	 * condition the way 9.9's Validation::validate_document_object() does.
	 * A full schema with `type` at the top was invalid there, which showed
	 * the fields and still removed their values (#370 R1-1).
	 */
	public function test_woocommerce_9_9_evaluates_the_condition() {
		$this->enable_required_fields();
		$this->set_wc_version( '9.9.0' );

		jp4wc_tests_without_known_php85_notices( array( new JP4WC_Delivery_Blocks_Integration(), 'register_checkout_fields' ) );

		$fields = $this->registered_fields();
		foreach ( array( 'jp4wc/delivery-date', 'jp4wc/delivery-time' ) as $field_id ) {
			$rule = $fields[ $field_id ]['hidden'];
			$this->assertTrue( $this->hidden_by_woocommerce_9_9( $rule, array( 'needs_shipping' => false ) ), $field_id . ' is hidden without shipping.' );
			$this->assertFalse( $this->hidden_by_woocommerce_9_9( $rule, array( 'needs_shipping' => true ) ), $field_id . ' shows with shipping.' );
			$this->assertFalse( $this->hidden_by_woocommerce_9_9( $rule, array() ), $field_id . ' shows while the cart is still empty.' );
		}
		$this->assertSame(
			10,
			has_action( 'woocommerce_store_api_checkout_update_order_from_request', array( 'JP4WC_Delivery_Blocks_Integration', 'clear_hidden_fields_from_order' ) )
		);
	}

	/**
	 * Whether WooCommerce 9.9 hides a field with this condition for a cart.
	 *
	 * Validation::validate_document_object() of 9.9.0 to 9.9.5: the
	 * condition becomes the `properties` of the document schema, and an
	 * exception (an invalid schema) counts as not hidden.
	 *
	 * @param array $rule The field's `hidden` condition.
	 * @param array $cart The cart part of the checkout document.
	 * @return bool
	 */
	private function hidden_by_woocommerce_9_9( array $rule, array $cart ) {
		$document = array(
			'cart'     => (object) $cart,
			'customer' => (object) array(),
			'checkout' => (object) array(),
		);
		try {
			$result = jp4wc_tests_without_known_php85_notices(
				static function () use ( $document, $rule ) {
					return ( new \Opis\JsonSchema\Validator() )->validate(
						\Opis\JsonSchema\Helper::toJSON( $document ),
						\Opis\JsonSchema\Helper::toJSON(
							array(
								'$schema'    => 'http://json-schema.org/draft-07/schema#',
								'type'       => 'object',
								'properties' => $rule,
							)
						)
					);
				}
			);
		} catch ( \Exception $e ) {
			return false;
		}
		return ! $result->hasError();
	}

	/**
	 * Nothing is hooked while both fields are off.
	 */
	public function test_nothing_is_hooked_when_the_fields_are_off() {
		( new JP4WC_Delivery_Blocks_Integration() )->register_checkout_fields();

		$this->assertArrayNotHasKey( 'jp4wc/delivery-date', $this->registered_fields() );
		$this->assertFalse(
			has_action( 'woocommerce_store_api_checkout_update_order_from_request', array( 'JP4WC_Delivery_Blocks_Integration', 'clear_hidden_fields_from_order' ) )
		);
	}

	// ------------------------------------------------------------------
	// Checkout block, through the Store API
	// ------------------------------------------------------------------

	/**
	 * A cart of downloads only is ordered without the required fields.
	 */
	public function test_a_cart_without_shipping_is_ordered_without_the_required_fields() {
		$this->enable_required_fields();
		$this->prepare_block_checkout( false );
		$this->assertFalse( WC()->cart->needs_shipping() );

		$response = $this->place_block_order( array() );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The order must be accepted: ' . wp_json_encode( $data ) );
	}

	/**
	 * A cart that needs shipping still has to fill in the required fields.
	 */
	public function test_a_cart_with_shipping_still_requires_the_fields() {
		$this->enable_required_fields();
		$this->prepare_block_checkout( true );
		$this->assertTrue( WC()->cart->needs_shipping() );

		$response = $this->place_block_order( array() );

		$this->assertSame( 400, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	/**
	 * A cart that needs shipping saves the chosen date and time.
	 */
	public function test_a_cart_with_shipping_saves_the_fields() {
		$this->enable_required_fields();
		$this->prepare_block_checkout( true );
		$this->assertTrue( WC()->cart->needs_shipping() );
		$date = $this->first_delivery_date();

		$response = $this->place_block_order(
			array(
				'jp4wc/delivery-date' => $date,
				'jp4wc/delivery-time' => '14:00-16:00',
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The order must be accepted: ' . wp_json_encode( $data ) );
		$order = wc_get_order( $data['order_id'] );
		$this->assertSame( $date, $order->get_meta( '_wc_other/jp4wc/delivery-date', true ) );
		$this->assertSame( '14:00-16:00', $order->get_meta( '_wc_other/jp4wc/delivery-time', true ) );
	}

	/**
	 * The Checkout block posts a value chosen before the cart stopped
	 * needing shipping; the order of downloads does not keep it.
	 */
	public function test_a_cart_without_shipping_does_not_keep_the_values_of_hidden_fields() {
		$this->enable_required_fields();
		$this->prepare_block_checkout( false );
		$this->assertFalse( WC()->cart->needs_shipping() );

		$response = $this->place_block_order(
			array(
				'jp4wc/delivery-date' => $this->first_delivery_date(),
				'jp4wc/delivery-time' => '14:00-16:00',
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status(), 'The order must be accepted: ' . wp_json_encode( $data ) );
		$order = wc_get_order( $data['order_id'] );
		$this->assertSame( '', $order->get_meta( '_wc_other/jp4wc/delivery-date', true ) );
		$this->assertSame( '', $order->get_meta( '_wc_other/jp4wc/delivery-time', true ) );
	}

	// ------------------------------------------------------------------
	// The clean-up, called directly
	// ------------------------------------------------------------------

	/**
	 * Both Store API namespaces, in any case, are the checkout route.
	 */
	public function test_the_clean_up_runs_for_both_namespaces_in_any_case() {
		WC()->cart->empty_cart();
		$this->assertFalse( WC()->cart->needs_shipping() );

		foreach ( array( '/wc/store/v1/checkout', '/wc/store/checkout', '/WC/Store/V1/Checkout/' ) as $route ) {
			list( $order, $request ) = $this->order_and_request( $route );

			JP4WC_Delivery_Blocks_Integration::clear_hidden_fields_from_order( $order, $request );

			$this->assertSame( '', $order->get_meta( '_wc_other/jp4wc/delivery-date', true ), $route );
			$this->assertSame( '', $order->get_meta( '_wc_other/jp4wc/delivery-time', true ), $route );
		}
	}

	/**
	 * The order payment route fires the same action with a cart that has
	 * nothing to do with the order, so its fields stay.
	 */
	public function test_the_clean_up_leaves_the_order_payment_route_alone() {
		WC()->cart->empty_cart();
		$this->assertFalse( WC()->cart->needs_shipping() );

		foreach ( array( '/wc/store/v1/checkout/123', '/wc/store/checkout/123' ) as $route ) {
			list( $order, $request ) = $this->order_and_request( $route );

			JP4WC_Delivery_Blocks_Integration::clear_hidden_fields_from_order( $order, $request );

			$this->assertSame( '2026-12-10', $order->get_meta( '_wc_other/jp4wc/delivery-date', true ), $route );
			$this->assertSame( '14:00-16:00', $order->get_meta( '_wc_other/jp4wc/delivery-time', true ), $route );
		}
	}
}
