<?php
/**
 * Tests for the delivery date and time on the order edit screen
 *
 * @package Japanized_For_WooCommerce
 */

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsAdmin;
use Automattic\WooCommerce\Blocks\Package;

/**
 * The order edit screen had two places to edit a Checkout block order's
 * delivery date and time: the "Shipping Detail" box, saved first, which
 * also copied them to `wc4jp-delivery-*`, and the selects WooCommerce adds
 * to its shipping form, saved last. A change in the box was replaced by the
 * form's value, the two records could differ, and the emails printed both
 * (#369). The form's selects had also replaced a date that had left the
 * list with the first option (#368).
 *
 * The box is now the one place to edit them: the selects are taken off the
 * form, and the box saves a Checkout block order's values in its own fields
 * and deletes the copies.
 * Each update here runs what WordPress runs: the box (priority 0) and then
 * WooCommerce's save (priority 40), with what a browser posts for the form.
 */
class JP4WC_Delivery_Admin_Order_Fields_Test extends WP_UnitTestCase {

	/**
	 * A date the field never offers (a past one), so WooCommerce prints it
	 * as it is.
	 */
	private const OTHER_DATE = '2020-03-31';

	/**
	 * Another past date.
	 */
	private const EARLIER_DATE = '2020-01-15';

	/**
	 * A time zone the settings do not offer, printed as it is.
	 */
	private const OTHER_TIME = '19:00-21:00';

	/**
	 * Another time zone the settings do not offer.
	 */
	private const LATER_TIME = '20:00-21:00';

	/**
	 * The time zone the tests set up.
	 */
	private const OFFERED_TIME = '14:00-16:00';

	/**
	 * The billing email of the test orders.
	 */
	private const CUSTOMER_EMAIL = 'customer@example.com';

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
	 * The mails sent during a test.
	 *
	 * @var array[]
	 */
	private $mails = array();

	/**
	 * WooCommerce's mailer before the test.
	 *
	 * @var WC_Emails|null
	 */
	private $mailer = null;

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

		// WooCommerce's mailer adds the hooks that send its mails when it is
		// created, and WP_UnitTestCase removes them after the test that
		// created it: start from a new one, so the status change sends them.
		$this->mailer = $this->mailer_instance()->getValue();
		$this->mailer_instance()->setValue( null, null );

		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
	}

	/**
	 * Undo what the tests registered and changed.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		$this->mailer_instance()->setValue( null, $this->mailer );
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
	 * The property that holds WooCommerce's mailer (`$_instance` before
	 * WooCommerce 10.3 or so, `$instance` since).
	 *
	 * @return ReflectionProperty
	 */
	private function mailer_instance() {
		return new ReflectionProperty( 'WC_Emails', property_exists( 'WC_Emails', 'instance' ) ? 'instance' : '_instance' );
	}

	/**
	 * Keep a mail instead of sending it.
	 *
	 * @param null|bool $short_circuit Whether to skip sending.
	 * @param array     $atts          The mail.
	 * @return bool
	 */
	public function capture_mail( $short_circuit, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	/**
	 * Turn on the delivery fields with one time zone, and register them.
	 *
	 * @param bool $time Whether to turn on the time field too.
	 */
	private function register_fields( $time = true ) {
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-time-zone', $time ? '1' : '' );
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
	 * An order with meta saved, pending payment by bank transfer.
	 *
	 * @param array  $meta        The meta to save, by key.
	 * @param string $created_via Where the order was placed.
	 * @return WC_Order
	 */
	private function create_order( array $meta, $created_via = 'store-api' ) {
		$order = wc_create_order( array( 'created_via' => $created_via ) );
		$order->set_payment_method( 'bacs' );
		$order->set_billing_email( self::CUSTOMER_EMAIL );
		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/**
	 * A Checkout block order with delivery values saved.
	 *
	 * @param string $date The saved delivery date.
	 * @param string $time The saved delivery time.
	 * @return WC_Order
	 */
	private function block_order( $date, $time ) {
		return $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => $date,
				'_wc_other/jp4wc/delivery-time' => $time,
			)
		);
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
	 * @return string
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

		return $posted;
	}

	/**
	 * The JP4WC_Delivery instance the plugin created, found through its save
	 * hook. A test creates no other: each instance adds all of its hooks,
	 * and the mails would print its part twice.
	 *
	 * @return JP4WC_Delivery
	 */
	private function delivery() {
		global $wp_filter;
		$hook = $wp_filter['woocommerce_process_shop_order_meta'] ?? null;
		foreach ( $hook ? $hook->callbacks : array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof JP4WC_Delivery ) {
					return $callback['function'][0];
				}
			}
		}
		$this->fail( 'JP4WC_Delivery::save_meta_box() is not hooked.' );
	}

	/**
	 * What the "Shipping Detail" box shows for an order, by input id.
	 *
	 * @param WC_Order $order The order.
	 * @return array
	 */
	private function box_values( $order ) {
		$values = array();
		foreach ( $this->delivery()->shipping_fields( $order ) as $field ) {
			$values[ $field['id'] ] = $field['value'];
		}
		return $values;
	}

	/**
	 * Update the order from the edit screen, as WordPress does: the box
	 * posts what it shows unless the test changes it, WooCommerce's
	 * shipping form posts what a browser posts for its delivery fields, and
	 * the box (priority 0) saves before WooCommerce (priority 40).
	 *
	 * @param WC_Order $order  The order.
	 * @param array    $box    The values typed in the box, by input id.
	 * @param string   $status The status to set, without `wc-`.
	 */
	private function update_order( $order, array $box = array(), $status = '' ) {
		$posted = array();
		foreach ( $this->box_values( $order ) as $id => $value ) {
			$posted[ $id ] = $value;
		}
		$posted = array_merge( $posted, $box );

		foreach ( $this->admin_shipping_fields( $order ) as $id => $field ) {
			if ( 0 === strpos( $id, '_wc_other/jp4wc/' ) ) {
				$posted[ $id ] = 'select' === $field['type'] ? $this->posted_value( $field, $order ) : $field['value'];
			}
		}

		$_POST = array_merge(
			array(
				'order_status'           => 'wc-' . ( '' !== $status ? $status : $order->get_status() ),
				'_payment_method'        => $order->get_payment_method(),
				'customer_user'          => (string) $order->get_customer_id(),
				'woocommerce_meta_nonce' => wp_create_nonce( 'woocommerce_save_data' ),
			),
			$posted
		);

		if ( false === has_action( 'woocommerce_process_shop_order_meta', 'WC_Meta_Box_Order_Data::save' ) ) {
			add_action( 'woocommerce_process_shop_order_meta', 'WC_Meta_Box_Order_Data::save', 40 );
		}
		do_action( 'woocommerce_process_shop_order_meta', $order->get_id(), $order );
		$_POST = array();
	}

	/**
	 * The body of the processing order mail the customer got.
	 *
	 * @return string
	 */
	private function customer_processing_mail() {
		$bodies = array();
		foreach ( $this->mails as $mail ) {
			$to = (array) $mail['to'];
			if ( in_array( self::CUSTOMER_EMAIL, $to, true ) ) {
				$bodies[] = $mail['message'];
			}
		}
		$this->assertCount( 1, $bodies, 'The customer must get one mail.' );

		return $bodies[0];
	}

	/**
	 * The meta of an order read again from the database.
	 *
	 * @param WC_Order $order The order.
	 * @param string   $key   The meta key.
	 * @return bool|string False when the order has no such meta.
	 */
	private function stored( $order, $key ) {
		$order = wc_get_order( $order->get_id() );
		return $order->meta_exists( $key ) ? $order->get_meta( $key ) : false;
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
			has_filter( 'woocommerce_admin_shipping_fields', array( 'JP4WC_Delivery_Blocks_Integration', 'remove_fields_from_admin_edit_form' ) )
		);
	}

	/**
	 * Nothing is added while both fields are off.
	 */
	public function test_the_filter_is_not_added_without_the_fields() {
		( new JP4WC_Delivery_Blocks_Integration() )->register_checkout_fields();

		$this->assertFalse(
			has_filter( 'woocommerce_admin_shipping_fields', array( 'JP4WC_Delivery_Blocks_Integration', 'remove_fields_from_admin_edit_form' ) )
		);
	}

	// ------------------------------------------------------------------
	// WooCommerce's shipping form
	// ------------------------------------------------------------------

	/**
	 * The shipping form lists neither field, and the shipping section still
	 * shows both values.
	 */
	public function test_the_shipping_form_has_no_delivery_field() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( $this->first_delivery_date(), self::OFFERED_TIME );

		$edit = $this->admin_shipping_fields( $order, 'edit' );
		$this->assertArrayNotHasKey( '_wc_other/jp4wc/delivery-date', $edit );
		$this->assertArrayNotHasKey( '_wc_other/jp4wc/delivery-time', $edit );

		$view = $this->admin_shipping_fields( $order, 'view' );
		$this->assertArrayHasKey( '_wc_other/jp4wc/delivery-date', $view );
		$this->assertSame( self::OFFERED_TIME, $view['_wc_other/jp4wc/delivery-time']['value'] );
	}

	/**
	 * Only the delivery fields of the edit context are taken off.
	 */
	public function test_other_fields_and_contexts_are_left_alone() {
		$fields = array(
			'jp4wc/delivery-date' => array(
				'id'    => '_wc_other/jp4wc/delivery-date',
				'type'  => 'select',
				'value' => self::OTHER_DATE,
			),
			0                     => array(
				'id'    => '_wc_other/other-plugin/date',
				'type'  => 'select',
				'value' => self::OTHER_DATE,
			),
			1                     => array(
				'id'    => '_wc_other/jp4wc/delivery-time',
				'type'  => 'text',
				'value' => self::OTHER_TIME,
			),
			'first_name'          => array( 'label' => 'First name' ),
		);

		$this->assertSame( $fields, JP4WC_Delivery_Blocks_Integration::remove_fields_from_admin_edit_form( $fields, false, 'view' ) );

		$expected = $fields;
		unset( $expected['jp4wc/delivery-date'], $expected[1] );
		$this->assertSame( $expected, JP4WC_Delivery_Blocks_Integration::remove_fields_from_admin_edit_form( $fields, false, 'edit' ) );
	}

	/**
	 * Fields are found by their id, whatever their key: WooCommerce may
	 * renumber the keys (array_splice() in admin_address_fields()).
	 */
	public function test_fields_are_found_by_id_whatever_their_key() {
		$fields = array(
			'first_name'          => array( 'label' => 'First name' ),
			5                     => array(
				'id'    => '_wc_other/jp4wc/delivery-time',
				'type'  => 'select',
				'value' => self::OTHER_TIME,
			),
			'jp4wc/delivery-date' => array(
				'id'    => '_wc_other/other-plugin/date',
				'type'  => 'select',
				'value' => self::OTHER_DATE,
			),
		);

		$filtered = JP4WC_Delivery_Blocks_Integration::remove_fields_from_admin_edit_form( $fields, false, 'edit' );

		$this->assertArrayNotHasKey( 5, $filtered );
		$this->assertSame( $fields['jp4wc/delivery-date'], $filtered['jp4wc/delivery-date'] );
		$this->assertSame( $fields['first_name'], $filtered['first_name'] );
	}

	// ------------------------------------------------------------------
	// Updating a Checkout block order
	// ------------------------------------------------------------------

	/**
	 * Marking the order processing leaves the values as they are, makes no
	 * copy of them, and the mail prints each once.
	 */
	public function test_a_status_change_keeps_one_record() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( self::OTHER_DATE, self::OTHER_TIME );

		$this->update_order( $order, array(), 'processing' );

		$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::OTHER_TIME, $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-time-zone' ) );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::OTHER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::OTHER_TIME ), $mail );
	}

	/**
	 * A value of a field the request does not register, which WooCommerce
	 * does not print, is printed once by JP4WC.
	 */
	public function test_a_value_of_a_field_not_registered_is_printed_once() {
		$this->register_fields( false );
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( self::OTHER_DATE, self::OTHER_TIME );

		$this->update_order( $order, array(), 'processing' );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::OTHER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::OTHER_TIME ), $mail );
	}

	/**
	 * Marking the order processing keeps a date still offered and the time
	 * zone set up, as chosen.
	 */
	public function test_a_status_change_keeps_offered_values() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$first_date = $this->first_delivery_date();
		$order      = $this->block_order( $first_date, self::OFFERED_TIME );

		$this->update_order( $order, array(), 'processing' );

		$this->assertSame( $first_date, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::OFFERED_TIME, $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertSame( 1, substr_count( $this->customer_processing_mail(), self::OFFERED_TIME ) );
	}

	/**
	 * A date and time changed in the box are saved in the order's own
	 * fields, and the mail of the same update prints the new values once.
	 */
	public function test_a_change_in_the_box_is_saved() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( $this->first_delivery_date(), self::OFFERED_TIME );

		$this->update_order(
			$order,
			array(
				'wc4jp-delivery-date'      => self::OTHER_DATE,
				'wc4jp-delivery-time-zone' => self::OTHER_TIME,
			),
			'processing'
		);

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::OTHER_TIME, $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-time-zone' ) );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::OTHER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::OTHER_TIME ), $mail );
		$this->assertStringNotContainsString( self::OFFERED_TIME, $mail );
	}

	/**
	 * A value cleared in the box stays cleared, and one typed again later
	 * goes back to the order's own field, also once both were cleared.
	 */
	public function test_a_value_cleared_and_entered_again() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( self::OTHER_DATE, self::OTHER_TIME );

		$this->update_order(
			$order,
			array(
				'wc4jp-delivery-date'      => '',
				'wc4jp-delivery-time-zone' => '',
			)
		);
		$this->assertSame( '', $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( '', $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->delivery()->has_date_or_time( wc_get_order( $order->get_id() ) ) );

		$this->update_order( wc_get_order( $order->get_id() ), array( 'wc4jp-delivery-time-zone' => self::LATER_TIME ) );

		$this->assertSame( '', $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::LATER_TIME, $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-time-zone' ) );
	}

	/**
	 * A Checkout block order whose customer chose neither value gets the
	 * ones typed in the box in its own fields.
	 */
	public function test_values_typed_for_an_order_without_them_go_to_its_fields() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( '', '' );

		$this->update_order( $order, array( 'wc4jp-delivery-date' => self::OTHER_DATE ), 'processing' );

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertSame( 1, substr_count( $this->customer_processing_mail(), self::OTHER_DATE ) );
	}

	/**
	 * An order an earlier version left with two different records shows
	 * and keeps the value under the classic key, which the store set and
	 * saw (#368, or a change in the box), and the update deletes the copy.
	 */
	public function test_two_different_records_become_the_classic_value() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => self::OTHER_DATE,
				'_wc_other/jp4wc/delivery-time' => self::OTHER_TIME,
				'wc4jp-delivery-date'           => self::EARLIER_DATE,
				'wc4jp-delivery-time-zone'      => self::LATER_TIME,
			)
		);

		$box = $this->delivery()->shipping_fields( $order );
		$this->assertSame( self::EARLIER_DATE, $box['wc4jp-delivery-date']['value'] );
		$this->assertSame( self::LATER_TIME, $box['wc4jp-delivery-time-zone']['value'] );

		$this->update_order( $order, array(), 'processing' );

		$this->assertSame( self::EARLIER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::LATER_TIME, $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-time-zone' ) );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::EARLIER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::LATER_TIME ), $mail );
		$this->assertStringNotContainsString( self::OTHER_DATE, $mail );
		$this->assertStringNotContainsString( self::OTHER_TIME, $mail );
	}

	/**
	 * A copy is deleted only for an input the box saved: a site that took
	 * the time input off the box (`wc4jp_shipping_fields`) keeps the time.
	 */
	public function test_a_copy_of_an_input_not_in_the_box_is_kept() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		add_filter(
			'wc4jp_shipping_fields',
			static function ( $fields ) {
				unset( $fields['wc4jp-delivery-time-zone'] );
				return $fields;
			}
		);
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => self::OTHER_DATE,
				'_wc_other/jp4wc/delivery-time' => '',
				'wc4jp-delivery-date'           => self::OTHER_DATE,
				'wc4jp-delivery-time-zone'      => self::OTHER_TIME,
			)
		);

		$this->update_order( $order );

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertSame( self::OTHER_TIME, $this->stored( $order, 'wc4jp-delivery-time-zone' ) );
	}

	/**
	 * A time an earlier version kept only under the classic key (typed in
	 * the box where the customer chose none) is shown, and the update moves
	 * it to the order's own field.
	 */
	public function test_a_value_kept_only_under_the_classic_key_moves_to_the_block_field() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => self::OTHER_DATE,
				'_wc_other/jp4wc/delivery-time' => '',
				'wc4jp-delivery-date'           => self::OTHER_DATE,
				'wc4jp-delivery-time-zone'      => self::OTHER_TIME,
			)
		);

		$box = $this->delivery()->shipping_fields( $order );
		$this->assertSame( self::OTHER_TIME, $box['wc4jp-delivery-time-zone']['value'] );

		$this->update_order( $order, array(), 'processing' );

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( self::OTHER_TIME, $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );
		$this->assertFalse( $this->stored( $order, 'wc4jp-delivery-time-zone' ) );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::OTHER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::OTHER_TIME ), $mail );
	}

	/**
	 * The ship date is saved under its own key, as before.
	 */
	public function test_the_ship_date_is_saved() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->block_order( self::OTHER_DATE, self::OTHER_TIME );

		$this->update_order( $order, array( 'wc4jp-tracking-ship-date' => '2027-03-29' ) );

		$this->assertSame( '2027-03-29', $this->stored( $order, 'wc4jp-tracking-ship-date' ) );
		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
	}

	// ------------------------------------------------------------------
	// Updating any other order
	// ------------------------------------------------------------------

	/**
	 * An order of the classic checkout keeps its values under the classic
	 * keys and gets no Checkout block field.
	 */
	public function test_a_classic_order_keeps_the_classic_keys() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->create_order(
			array(
				'wc4jp-delivery-date'      => self::OTHER_DATE,
				'wc4jp-delivery-time-zone' => self::OTHER_TIME,
			),
			'checkout'
		);

		$this->update_order( $order, array( 'wc4jp-delivery-time-zone' => self::LATER_TIME ), 'processing' );

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertSame( self::LATER_TIME, $this->stored( $order, 'wc4jp-delivery-time-zone' ) );
		$this->assertFalse( $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertFalse( $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::OTHER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::LATER_TIME ), $mail );
	}

	/**
	 * An order placed with the Checkout block's fields left empty, whose
	 * values an earlier version's box kept only under the classic keys,
	 * keeps them there.
	 */
	public function test_values_only_under_the_classic_keys_stay_there() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '',
				'_wc_other/jp4wc/delivery-time' => '',
				'wc4jp-delivery-date'           => self::OTHER_DATE,
				'wc4jp-delivery-time-zone'      => self::OTHER_TIME,
			)
		);

		$this->update_order( $order, array( 'wc4jp-delivery-time-zone' => self::LATER_TIME ), 'processing' );

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, 'wc4jp-delivery-date' ) );
		$this->assertSame( self::LATER_TIME, $this->stored( $order, 'wc4jp-delivery-time-zone' ) );
		$this->assertSame( '', $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
		$this->assertSame( '', $this->stored( $order, '_wc_other/jp4wc/delivery-time' ) );

		$mail = $this->customer_processing_mail();
		$this->assertSame( 1, substr_count( $mail, self::OTHER_DATE ), $mail );
		$this->assertSame( 1, substr_count( $mail, self::LATER_TIME ), $mail );
	}

	/**
	 * An update that changes nothing in the box writes no empty value.
	 */
	public function test_an_untouched_box_writes_nothing() {
		$this->register_fields();
		$this->add_woocommerce_admin_fields();
		$order = $this->create_order( array(), 'checkout' );

		$this->update_order( $order );

		foreach ( array( 'wc4jp-delivery-date', 'wc4jp-delivery-time-zone', 'wc4jp-tracking-ship-date', '_wc_other/jp4wc/delivery-date', '_wc_other/jp4wc/delivery-time' ) as $key ) {
			$this->assertFalse( $this->stored( $order, $key ), $key );
		}
	}

	/**
	 * Without a valid nonce the box saves nothing.
	 */
	public function test_the_box_needs_the_nonce() {
		$order = $this->block_order( self::OTHER_DATE, self::OTHER_TIME );

		$_POST = array(
			'woocommerce_meta_nonce' => 'invalid',
			'wc4jp-delivery-date'    => self::EARLIER_DATE,
		);
		$this->delivery()->save_meta_box( $order->get_id() );
		$_POST = array();

		$this->assertSame( self::OTHER_DATE, $this->stored( $order, '_wc_other/jp4wc/delivery-date' ) );
	}
}
