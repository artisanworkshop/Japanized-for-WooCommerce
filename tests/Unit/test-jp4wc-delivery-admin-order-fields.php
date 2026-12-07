<?php
/**
 * Tests for the delivery fields on the order edit screen
 *
 * @package Japanized_For_WooCommerce
 */

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsAdmin;
use Automattic\WooCommerce\Blocks\Package;

/**
 * WooCommerce puts the Checkout block's delivery fields on the order edit
 * form as selects of the dates and time zones that can be chosen now. A
 * saved date that had left that list was not selected, the browser posted
 * the first option, and updating the order replaced the customer's date
 * with it (#368). The saved value is now one of the options.
 */
class JP4WC_Delivery_Admin_Order_Fields_Test extends WP_UnitTestCase {

	/**
	 * A date before every date the field offers.
	 */
	private const PAST_DATE = '2020-01-01';

	/**
	 * A time zone the settings do not offer.
	 */
	private const REMOVED_TIME = '18:00-20:00';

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
		'wc4jp-delivery-time-morning',
		'wc4jp_time_zone_details',
	);

	/**
	 * WooCommerce's service that adds the fields to the order edit screen.
	 *
	 * @var CheckoutFieldsAdmin|null
	 */
	private $checkout_fields_admin = null;

	/**
	 * Load the integration and the admin code, and start from the default
	 * options.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'JP4WC_Delivery_Blocks_Integration' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/blocks/class-jp4wc-delivery-blocks-integration.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Delivery_Blocks_Integration' ) );

		require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		require_once WC_ABSPATH . 'includes/admin/meta-boxes/class-wc-meta-box-order-data.php';

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Undo what the tests registered and changed.
	 */
	public function tearDown(): void {
		foreach ( array( 'jp4wc/delivery-date', 'jp4wc/delivery-time' ) as $field_id ) {
			__internal_woocommerce_blocks_deregister_checkout_field( $field_id );
		}
		if ( null !== $this->checkout_fields_admin ) {
			remove_filter( 'woocommerce_admin_shipping_fields', array( $this->checkout_fields_admin, 'admin_order_fields' ), 10 );
			$this->checkout_fields_admin = null;
		}
		$_POST = array();

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		parent::tearDown();
	}

	/**
	 * Turn on both delivery fields with one time zone, and register them.
	 */
	private function register_fields() {
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-time-zone', '1' );
		update_option(
			'wc4jp_time_zone_details',
			array(
				array(
					'start_time' => '14:00',
					'end_time'   => '16:00',
				),
			)
		);

		jp4wc_tests_without_known_php85_notices( array( new JP4WC_Delivery_Blocks_Integration(), 'register_checkout_fields' ) );
	}

	/**
	 * Add WooCommerce's fields to the order edit screen, as it does in the
	 * admin (CheckoutFieldsAdmin::init() runs only when is_admin()).
	 */
	private function add_woocommerce_admin_fields() {
		$this->checkout_fields_admin = Package::container()->get( CheckoutFieldsAdmin::class );
		add_filter( 'woocommerce_admin_shipping_fields', array( $this->checkout_fields_admin, 'admin_order_fields' ), 10, 3 );
	}

	/**
	 * The first delivery date the field offers.
	 *
	 * @return string
	 */
	private function first_delivery_date() {
		$fields = Package::container()->get( CheckoutFields::class )->get_additional_fields();
		return $fields['jp4wc/delivery-date']['options'][0]['value'];
	}

	/**
	 * A Checkout block order with delivery values saved.
	 *
	 * @param string $date The saved delivery date.
	 * @param string $time The saved delivery time.
	 * @return WC_Order
	 */
	private function block_order( $date, $time ) {
		$order = wc_create_order( array( 'created_via' => 'store-api' ) );
		$order->set_payment_method( 'bacs' );
		$order->update_meta_data( '_wc_other/jp4wc/delivery-date', $date );
		$order->update_meta_data( '_wc_other/jp4wc/delivery-time', $time );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/**
	 * The order edit screen's shipping fields, keyed by their id.
	 *
	 * @param WC_Order $order   The order.
	 * @param string   $context The context of the fields (view or edit).
	 * @return array
	 */
	private function admin_shipping_fields( $order, $context = 'edit' ) {
		$fields = array();
		foreach ( apply_filters( 'woocommerce_admin_shipping_fields', array(), $order, $context ) as $field ) {
			if ( isset( $field['id'] ) ) {
				$fields[ $field['id'] ] = $field;
			}
		}
		return $fields;
	}

	/**
	 * The value a browser posts for a select the order edit screen prints:
	 * the selected option, or the first one when none is selected.
	 *
	 * @param array    $field The field.
	 * @param WC_Order $order The order.
	 * @return array The posted value and the number of options.
	 */
	private function posted_value( array $field, $order ) {
		ob_start();
		woocommerce_wp_select( $field, $order );
		$html = ob_get_clean();

		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$options = $document->getElementsByTagName( 'option' );
		$this->assertGreaterThan( 0, $options->length, 'The select has no options.' );
		$posted = $options->item( 0 )->getAttribute( 'value' );
		foreach ( $options as $option ) {
			if ( $option->hasAttribute( 'selected' ) ) {
				$posted = $option->getAttribute( 'value' );
				break;
			}
		}

		return array( $posted, $options->length );
	}

	/**
	 * Update the order from the edit screen, posting what a browser posts
	 * for the delivery fields.
	 *
	 * @param WC_Order $order  The order.
	 * @param array    $posted The values posted, by field id.
	 */
	private function update_order( $order, array $posted ) {
		$_POST = array_merge(
			array(
				'order_status'    => 'wc-' . $order->get_status(),
				'_payment_method' => $order->get_payment_method(),
				'customer_user'   => (string) $order->get_customer_id(),
			),
			$posted
		);
		WC_Meta_Box_Order_Data::save( $order->get_id() );
	}

	// ------------------------------------------------------------------
	// Registration
	// ------------------------------------------------------------------

	/**
	 * The filter is added after WooCommerce's, once a field is registered.
	 */
	public function test_the_filter_is_added_with_the_fields() {
		$this->register_fields();

		$this->assertSame(
			20,
			has_filter( 'woocommerce_admin_shipping_fields', array( 'JP4WC_Delivery_Blocks_Integration', 'keep_saved_value_in_admin_options' ) )
		);
	}

	/**
	 * Nothing is added while both fields are off.
	 */
	public function test_the_filter_is_not_added_without_the_fields() {
		( new JP4WC_Delivery_Blocks_Integration() )->register_checkout_fields();

		$this->assertFalse(
			has_filter( 'woocommerce_admin_shipping_fields', array( 'JP4WC_Delivery_Blocks_Integration', 'keep_saved_value_in_admin_options' ) )
		);
	}

	// ------------------------------------------------------------------
	// The order edit screen
	// ------------------------------------------------------------------

	/**
	 * Updating an order whose saved date and time are no longer offered
	 * keeps them.
	 */
	public function test_updating_the_order_keeps_values_that_are_no_longer_offered() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( self::PAST_DATE, self::REMOVED_TIME );

		$fields = $this->admin_shipping_fields( $order );
		$this->assertArrayHasKey( '_wc_other/jp4wc/delivery-date', $fields );
		$this->assertArrayHasKey( '_wc_other/jp4wc/delivery-time', $fields );

		$posted = array();
		foreach ( array( '_wc_other/jp4wc/delivery-date', '_wc_other/jp4wc/delivery-time' ) as $id ) {
			list( $posted[ $id ] ) = $this->posted_value( $fields[ $id ], $order );
		}
		$this->assertSame( self::PAST_DATE, $posted['_wc_other/jp4wc/delivery-date'] );
		$this->assertSame( self::REMOVED_TIME, $posted['_wc_other/jp4wc/delivery-time'] );

		$this->update_order( $order, $posted );

		$order = wc_get_order( $order->get_id() );
		$this->assertSame( self::PAST_DATE, $order->get_meta( '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::REMOVED_TIME, $order->get_meta( '_wc_other/jp4wc/delivery-time' ) );
	}

	/**
	 * A date and time the admin chooses on the edit form are saved, so the
	 * update above saves what is posted.
	 */
	public function test_the_admin_can_still_choose_another_value() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order      = $this->block_order( self::PAST_DATE, self::REMOVED_TIME );
		$first_date = $this->first_delivery_date();

		$this->update_order(
			$order,
			array(
				'_wc_other/jp4wc/delivery-date' => $first_date,
				'_wc_other/jp4wc/delivery-time' => '14:00-16:00',
			)
		);

		$order = wc_get_order( $order->get_id() );
		$this->assertSame( $first_date, $order->get_meta( '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( '14:00-16:00', $order->get_meta( '_wc_other/jp4wc/delivery-time' ) );
	}

	/**
	 * The saved value comes first, labelled as it is saved, ahead of the
	 * dates offered now.
	 */
	public function test_the_saved_value_is_the_first_option() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( self::PAST_DATE, self::REMOVED_TIME );

		$fields = $this->admin_shipping_fields( $order );
		$dates  = $fields['_wc_other/jp4wc/delivery-date']['options'];

		$this->assertSame( self::PAST_DATE, array_key_first( $dates ) );
		$this->assertSame( self::PAST_DATE, $dates[ self::PAST_DATE ] );
		$this->assertArrayHasKey( $this->first_delivery_date(), $dates );
	}

	/**
	 * A value still offered adds no option and stays selected.
	 */
	public function test_a_value_still_offered_adds_no_option() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$first_date = $this->first_delivery_date();
		$order      = $this->block_order( $first_date, '14:00-16:00' );

		remove_filter( 'woocommerce_admin_shipping_fields', array( 'JP4WC_Delivery_Blocks_Integration', 'keep_saved_value_in_admin_options' ), 20 );
		$without = $this->admin_shipping_fields( $order );
		add_filter( 'woocommerce_admin_shipping_fields', array( 'JP4WC_Delivery_Blocks_Integration', 'keep_saved_value_in_admin_options' ), 20, 3 );
		$with = $this->admin_shipping_fields( $order );

		foreach ( array( '_wc_other/jp4wc/delivery-date', '_wc_other/jp4wc/delivery-time' ) as $id ) {
			$this->assertSame( $without[ $id ]['options'], $with[ $id ]['options'] );
		}
		$this->assertSame( array( $first_date, count( $with['_wc_other/jp4wc/delivery-date']['options'] ) ), $this->posted_value( $with['_wc_other/jp4wc/delivery-date'], $order ) );
		$this->assertSame( '14:00-16:00', $this->posted_value( $with['_wc_other/jp4wc/delivery-time'], $order )[0] );
	}

	// ------------------------------------------------------------------
	// The filter alone
	// ------------------------------------------------------------------

	/**
	 * Only the edit form's delivery selects with a value outside their
	 * options change.
	 */
	public function test_other_fields_and_contexts_are_left_alone() {
		$options = array( '2026-12-17' => '2026/12/17' );
		$fields  = array(
			'jp4wc/delivery-date' => array(
				'id'      => '_wc_other/jp4wc/delivery-date',
				'type'    => 'select',
				'value'   => self::PAST_DATE,
				'options' => $options,
			),
			0                     => array(
				'id'      => '_wc_other/other-plugin/date',
				'type'    => 'select',
				'value'   => self::PAST_DATE,
				'options' => $options,
			),
			1                     => array(
				'id'      => '_wc_other/jp4wc/delivery-time',
				'type'    => 'text',
				'value'   => self::REMOVED_TIME,
				'options' => array(),
			),
			'first_name'          => array( 'label' => 'First name' ),
		);

		$this->assertSame( $fields, JP4WC_Delivery_Blocks_Integration::keep_saved_value_in_admin_options( $fields, false, 'view' ) );

		$filtered = JP4WC_Delivery_Blocks_Integration::keep_saved_value_in_admin_options( $fields, false, 'edit' );
		$this->assertSame( array( self::PAST_DATE => self::PAST_DATE ) + $options, $filtered['jp4wc/delivery-date']['options'] );
		unset( $filtered['jp4wc/delivery-date'], $fields['jp4wc/delivery-date'] );
		$this->assertSame( $fields, $filtered );
	}

	/**
	 * Fields are found by their id, whatever their key: WooCommerce may
	 * renumber the keys (array_splice() in admin_address_fields()).
	 */
	public function test_fields_are_found_by_id_whatever_their_key() {
		$fields = array(
			'first_name'          => array( 'label' => 'First name' ),
			5                     => array(
				'id'      => '_wc_other/jp4wc/delivery-time',
				'type'    => 'select',
				'value'   => self::REMOVED_TIME,
				'options' => array( '14:00-16:00' => '14:00-16:00' ),
			),
			'jp4wc/delivery-date' => array(
				'id'      => '_wc_other/other-plugin/date',
				'type'    => 'select',
				'value'   => self::PAST_DATE,
				'options' => array( '2026-12-17' => '2026/12/17' ),
			),
		);

		$filtered = JP4WC_Delivery_Blocks_Integration::keep_saved_value_in_admin_options( $fields, false, 'edit' );

		$this->assertSame(
			array(
				self::REMOVED_TIME => self::REMOVED_TIME,
				'14:00-16:00'      => '14:00-16:00',
			),
			$filtered[5]['options']
		);
		$this->assertSame( $fields['jp4wc/delivery-date'], $filtered['jp4wc/delivery-date'] );
	}

	/**
	 * A value that is not a string, or options that are not an array, are
	 * left alone.
	 */
	public function test_values_and_options_of_other_types_are_left_alone() {
		$fields = array(
			array(
				'id'      => '_wc_other/jp4wc/delivery-date',
				'type'    => 'select',
				'value'   => array( self::PAST_DATE ),
				'options' => array( '2026-12-17' => '2026/12/17' ),
			),
			array(
				'id'      => '_wc_other/jp4wc/delivery-time',
				'type'    => 'select',
				'value'   => self::REMOVED_TIME,
				'options' => '14:00-16:00',
			),
		);

		$this->assertSame( $fields, JP4WC_Delivery_Blocks_Integration::keep_saved_value_in_admin_options( $fields, false, 'edit' ) );
	}

	/**
	 * An empty value adds no option.
	 */
	public function test_an_empty_value_adds_no_option() {
		$fields = array(
			array(
				'id'      => '_wc_other/jp4wc/delivery-date',
				'type'    => 'select',
				'value'   => '',
				'options' => array( '2026-12-17' => '2026/12/17' ),
			),
		);

		$this->assertSame( $fields, JP4WC_Delivery_Blocks_Integration::keep_saved_value_in_admin_options( $fields, false, 'edit' ) );
	}
}
