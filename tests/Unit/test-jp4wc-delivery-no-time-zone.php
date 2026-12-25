<?php
/**
 * Tests for a delivery time zone field with nothing to choose (#447).
 *
 * With "Delivery time zone" on, no row under "Delivery time zone management"
 * and "Morning" off, the Checkout block registers no field, but the classic
 * checkout showed a select without options and, with "Delivery time zone
 * required" on, refused every order that needs shipping. An order placed at
 * the block without a time zone was marked as failed once it was paid on the
 * order payment page.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Delivery_No_Time_Zone_Test
 */
class JP4WC_Delivery_No_Time_Zone_Test extends WP_UnitTestCase {

	/**
	 * Options this test touches.
	 *
	 * @var string[]
	 */
	private $options = array(
		'wc4jp-delivery-date',
		'wc4jp-delivery-date-required',
		'wc4jp-delivery-time-morning',
		'wc4jp-delivery-time-morning-label',
		'wc4jp-delivery-time-zone',
		'wc4jp-delivery-time-zone-required',
		'wc4jp-unspecified-time',
		'wc4jp_time_zone_details',
	);

	/**
	 * The class under test.
	 *
	 * @var JP4WC_Delivery
	 */
	private $delivery;

	/**
	 * The time zone field on and required, nothing to choose, and a cart that
	 * needs shipping.
	 */
	public function setUp(): void {
		parent::setUp();

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
		update_option( 'wc4jp-delivery-time-zone', '1' );
		update_option( 'wc4jp-delivery-time-zone-required', '1' );
		update_option( 'wc4jp-unspecified-time', 'Not specified' );

		$this->delivery = new JP4WC_Delivery();

		wp_set_current_user( 1 );
		$product = new WC_Product_Simple();
		$product->set_name( 'Physical product' );
		$product->set_regular_price( '1000' );
		$product->save();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id() );

		$_POST['woocommerce-process-checkout-nonce'] = wp_create_nonce( 'woocommerce-process_checkout' );
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		$_POST = array();
		WC()->cart->empty_cart();
		parent::tearDown();
	}

	/**
	 * The settings that give customers a time zone to choose.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function settings_with_a_choice() {
		return array(
			'one time zone'     => array(
				array(
					'wc4jp_time_zone_details' => array(
						array(
							'start_time' => '14:00',
							'end_time'   => '16:00',
						),
					),
				),
			),
			'"Morning" alone'   => array(
				array(
					'wc4jp-delivery-time-morning'       => '1',
					'wc4jp-delivery-time-morning-label' => '午前中',
				),
			),
			// Offered as "-": the settings screen warns about it (#380).
			'an empty row only' => array(
				array(
					'wc4jp_time_zone_details' => array(
						array(
							'start_time' => '',
							'end_time'   => '',
						),
					),
				),
			),
		);
	}

	/**
	 * The saved rows that give customers nothing to choose.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function rows_without_a_choice() {
		return array(
			'no option'        => array( null ),
			'no row'           => array( array() ),
			'not a list'       => array( 'rows' ),
			'entries, no rows' => array( array( 'row', array( 'start_time' => '14:00' ) ) ),
		);
	}

	/**
	 * Save the rows of a data set.
	 *
	 * @param mixed $rows The rows, or null for no option.
	 */
	private function save_rows( $rows ) {
		if ( null !== $rows ) {
			update_option( 'wc4jp_time_zone_details', $rows );
		}
	}

	/**
	 * Save the settings of a data set.
	 *
	 * @param array<string, mixed> $settings Option values by name.
	 */
	private function save_settings( array $settings ) {
		foreach ( $settings as $name => $value ) {
			update_option( $name, $value );
		}
	}

	/**
	 * What the classic checkout prints for the time zone.
	 *
	 * @return string
	 */
	private function classic_field() {
		ob_start();
		$this->delivery->delivery_time_display( array( 'unspecified-time' => get_option( 'wc4jp-unspecified-time' ) ) );
		return ob_get_clean();
	}

	/**
	 * What the classic checkout prints before the order notes.
	 *
	 * @return string
	 */
	private function classic_section() {
		ob_start();
		$this->delivery->delivery_date_designation();
		return ob_get_clean();
	}

	/**
	 * The errors of a classic checkout without a delivery date or time zone.
	 *
	 * @return string[]
	 */
	private function classic_errors() {
		$errors = new WP_Error();
		$this->delivery->validate_date_time_checkout_field( array(), $errors );
		return $errors->get_error_codes();
	}

	/**
	 * Pay a pending order that is shipped and has no delivery date or time zone.
	 *
	 * @return array{result: array, status: string, notices: array} The filtered result, the order's status and the mails sent to the shop's notification address.
	 */
	private function pay_order() {
		update_option( 'wc4jp-delivery-notification-email', 'shop@example.com' );
		$notices = array();
		$capture = static function ( $short_circuit, $atts ) use ( &$notices ) {
			if ( 'shop@example.com' === $atts['to'] ) {
				$notices[] = $atts;
			}
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 10, 2 );

		$order    = wc_create_order();
		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_method_id( 'flat_rate' );
		$order->add_item( $shipping );
		$order->save();

		try {
			$result = $this->delivery->jp4wc_delivery_check_data( array( 'result' => 'success' ), $order->get_id() );
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}

		return array(
			'result'  => $result,
			'status'  => wc_get_order( $order->get_id() )->get_status(),
			'notices' => $notices,
		);
	}

	/**
	 * Nothing to choose: no field at the classic checkout, required or not.
	 *
	 * @dataProvider rows_without_a_choice
	 *
	 * @param mixed $rows The saved rows.
	 */
	public function test_the_classic_checkout_shows_no_field( $rows ) {
		$this->save_rows( $rows );
		$this->assertSame( '', $this->classic_field() );

		update_option( 'wc4jp-delivery-time-zone-required', '' );
		$this->assertSame( '', $this->classic_field() );
	}

	/**
	 * No heading over nothing, and the section with a delivery date alone.
	 *
	 * The section is printed once per process (a static variable of the
	 * method), so this is the only test that may print it, in its last step:
	 * after it every call returns nothing. That step also shows that the calls
	 * before it were not empty for that reason. The section with a time zone
	 * alone is checked by checkout-classic.spec.ts.
	 */
	public function test_the_classic_checkout_shows_no_heading_without_a_field() {
		$this->assertSame( '', $this->classic_section() );

		// A time zone to choose, but the field is off.
		$this->save_settings( $this->settings_with_a_choice()['one time zone'][0] );
		update_option( 'wc4jp-delivery-time-zone', '' );
		$this->assertSame( '', $this->classic_section() );

		update_option( 'wc4jp-delivery-date', '1' );
		$section = $this->classic_section();

		$this->assertStringContainsString( '<h3>', $section );
		$this->assertStringContainsString( 'name="wc4jp_delivery_date"', $section );
		$this->assertStringNotContainsString( 'name="wc4jp_delivery_time_zone"', $section );
	}

	/**
	 * With the time zone field off nothing is shown or required, whatever is
	 * left in the settings below it.
	 *
	 * @dataProvider settings_with_a_choice
	 *
	 * @param array<string, mixed> $settings Option values by name.
	 */
	public function test_a_time_zone_is_not_required_while_the_field_is_off( array $settings ) {
		$this->save_settings( $settings );
		update_option( 'wc4jp-delivery-time-zone', '' );

		$this->assertSame( '', $this->classic_field() );
		$this->assertSame( array(), $this->classic_errors() );

		$paid = $this->pay_order();
		$this->assertSame( array( 'result' => 'success' ), $paid['result'] );
		$this->assertSame( 'pending', $paid['status'] );
		$this->assertSame( array(), $paid['notices'] );
	}

	/**
	 * Nothing to choose: an order that needs shipping can be placed.
	 *
	 * @dataProvider rows_without_a_choice
	 *
	 * @param mixed $rows The saved rows.
	 */
	public function test_the_classic_checkout_does_not_require_a_time_zone( $rows ) {
		$this->save_rows( $rows );

		$this->assertSame( array(), $this->classic_errors() );
	}

	/**
	 * Nothing to choose: a paid order without a time zone is not marked as
	 * failed, and nobody is told.
	 *
	 * @dataProvider rows_without_a_choice
	 *
	 * @param mixed $rows The saved rows.
	 */
	public function test_a_paid_order_without_a_time_zone_stays_as_it_is( $rows ) {
		$this->save_rows( $rows );

		$paid = $this->pay_order();

		$this->assertSame( array( 'result' => 'success' ), $paid['result'] );
		$this->assertSame( 'pending', $paid['status'] );
		$this->assertSame( array(), $paid['notices'] );
	}

	/**
	 * With something to choose the time zone is required as before.
	 *
	 * @dataProvider settings_with_a_choice
	 *
	 * @param array<string, mixed> $settings Option values by name.
	 */
	public function test_a_time_zone_is_required_while_there_is_one( array $settings ) {
		$this->save_settings( $settings );

		$this->assertStringContainsString( '<option ', $this->classic_field() );
		$this->assertSame( array( 'wc4jp_delivery_time_zone_required' ), $this->classic_errors() );

		$paid = $this->pay_order();
		$this->assertSame( 'failure', $paid['result']['result'] );
		$this->assertSame( 'failed', $paid['status'] );
		$this->assertCount( 1, $paid['notices'] );
	}

	/**
	 * A required delivery date is still required without a time zone.
	 */
	public function test_a_delivery_date_is_still_required() {
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-date-required', '1' );

		$this->assertSame( array( 'wc4jp_delivery_date_required' ), $this->classic_errors() );

		$paid = $this->pay_order();
		$this->assertSame( 'failed', $paid['status'] );
		$this->assertCount( 1, $paid['notices'] );
	}

	/**
	 * Both checkouts offer the same time zones for the same settings.
	 */
	public function test_both_checkouts_offer_the_same_time_zones() {
		$this->save_settings(
			array(
				'wc4jp-delivery-time-morning'       => '1',
				'wc4jp-delivery-time-morning-label' => '午前 & 早朝',
				// Row 1 is missing, as after a row was removed by other code.
				'wc4jp_time_zone_details'           => array(
					0 => array(
						'start_time' => '14:00',
						'end_time'   => '16:00',
					),
					2 => array(
						'start_time' => '',
						'end_time'   => '',
					),
					3 => array( 'start_time' => '18:00' ),
					4 => 'row',
					5 => array(
						'start_time' => '夕方',
						'end_time'   => null,
					),
				),
			)
		);

		preg_match_all( '#<option value="([^"]*)">([^<]*)</option>#', $this->classic_field(), $matches, PREG_SET_ORDER );
		$classic = array();
		foreach ( $matches as $match ) {
			$classic[] = array(
				'value' => html_entity_decode( $match[1], ENT_QUOTES ),
				'label' => html_entity_decode( $match[2], ENT_QUOTES ),
			);
		}
		$method = new ReflectionMethod( 'JP4WC_Delivery_Blocks_Integration', 'get_time_zone_options' );
		$block  = $method->invoke( new JP4WC_Delivery_Blocks_Integration() );

		$this->assertSame( array( '午前 & 早朝', '14:00-16:00', '-' ), array_column( $block, 'value' ) );
		$this->assertSame( $block, $classic );
	}
}
