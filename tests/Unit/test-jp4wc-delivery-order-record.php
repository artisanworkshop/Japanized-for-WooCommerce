<?php
/**
 * Tests for reading an order's delivery date and time
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * A Checkout block order keeps its delivery date and time in its own fields
 * (`_wc_other/jp4wc/delivery-*`), which WooCommerce prints itself on the
 * order details page and in the emails. Up to 3.4.1, updating such an order
 * in the admin also copied them to `wc4jp-delivery-*`; the order then counted
 * as a classic one, the emails printed both, and a value changed in one place
 * only made the two differ. The order list printed nothing for an order that
 * was never updated (#369).
 *
 * The Checkout block's value now comes first, JP4WC prints on the order
 * details page and in the emails only what WooCommerce does not, and the
 * order list prints every value.
 */
class JP4WC_Delivery_Order_Record_Test extends WP_UnitTestCase {

	/**
	 * The plugin's delivery class.
	 *
	 * @var JP4WC_Delivery
	 */
	private $delivery;

	/**
	 * Create the delivery class.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->delivery = new JP4WC_Delivery();
	}

	/**
	 * An order with meta saved.
	 *
	 * @param array  $meta        The meta to save, by key.
	 * @param string $created_via Where the order was placed.
	 * @return WC_Order
	 */
	private function create_order( array $meta, $created_via = 'store-api' ) {
		$order = wc_create_order( array( 'created_via' => $created_via ) );
		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/**
	 * What a method of the delivery class prints.
	 *
	 * @param callable $callback The call.
	 * @return string
	 */
	private function output( callable $callback ) {
		ob_start();
		$callback();
		return ob_get_clean();
	}

	/**
	 * What the order details page and the emails get from JP4WC.
	 *
	 * @param WC_Order $order The order.
	 * @return string
	 */
	private function order_details( $order ) {
		return $this->output(
			function () use ( $order ) {
				$this->delivery->display_date_and_time_zone( $order, true );
			}
		);
	}

	/**
	 * What the delivery column of the HPOS order list prints.
	 *
	 * @param WC_Order $order The order.
	 * @return string
	 */
	private function order_list( $order ) {
		return $this->output(
			function () use ( $order ) {
				$this->delivery->render_hpos_shop_order_columns( 'wc4jp_delivery', $order );
			}
		);
	}

	// ------------------------------------------------------------------
	// has_date_or_time()
	// ------------------------------------------------------------------

	/**
	 * A Checkout block order's values are its own fields', which
	 * WooCommerce prints.
	 */
	public function test_a_block_order_reads_its_fields() {
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'_wc_other/jp4wc/delivery-time' => '19:00-21:00',
			)
		);

		$this->assertSame(
			array(
				'date'         => '2027-03-31',
				'time'         => '19:00-21:00',
				'is_block'     => true,
				'block_fields' => array( 'date', 'time' ),
			),
			$this->delivery->has_date_or_time( $order )
		);
	}

	/**
	 * When an earlier version left two different records, the Checkout
	 * block's value is the one in force.
	 */
	public function test_the_block_field_comes_before_a_different_copy() {
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'_wc_other/jp4wc/delivery-time' => '19:00-21:00',
				'wc4jp-delivery-date'           => '2027-01-15',
				'wc4jp-delivery-time-zone'      => '20:00-21:00',
			)
		);

		$date_time = $this->delivery->has_date_or_time( $order );

		$this->assertSame( '2027-03-31', $date_time['date'] );
		$this->assertSame( '19:00-21:00', $date_time['time'] );
		$this->assertSame( array( 'date', 'time' ), $date_time['block_fields'] );
	}

	/**
	 * A value kept only under the classic key of a Checkout block order is
	 * used, and is not one WooCommerce prints.
	 */
	public function test_a_value_only_under_the_classic_key_is_used() {
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'_wc_other/jp4wc/delivery-time' => '',
				'wc4jp-delivery-time-zone'      => '19:00-21:00',
			)
		);

		$this->assertSame(
			array(
				'date'         => '2027-03-31',
				'time'         => '19:00-21:00',
				'is_block'     => true,
				'block_fields' => array( 'date' ),
			),
			$this->delivery->has_date_or_time( $order )
		);
	}

	/**
	 * A classic order reads the classic keys and is not a block order.
	 */
	public function test_a_classic_order_reads_the_classic_keys() {
		$order = $this->create_order(
			array(
				'wc4jp-delivery-date'      => '2027/03/31',
				'wc4jp-delivery-time-zone' => '19:00-21:00',
			),
			'checkout'
		);

		$this->assertSame(
			array(
				'date' => '2027/03/31',
				'time' => '19:00-21:00',
			),
			$this->delivery->has_date_or_time( $order )
		);
	}

	/**
	 * An order without a value has none, whichever keys it has.
	 */
	public function test_an_order_without_values_has_none() {
		$this->assertFalse( $this->delivery->has_date_or_time( $this->create_order( array() ) ) );
		$this->assertFalse(
			$this->delivery->has_date_or_time(
				$this->create_order(
					array(
						'_wc_other/jp4wc/delivery-date' => '',
						'_wc_other/jp4wc/delivery-time' => '',
					)
				)
			)
		);
	}

	// ------------------------------------------------------------------
	// The order details page and the emails
	// ------------------------------------------------------------------

	/**
	 * JP4WC prints nothing for a Checkout block order, also one with a
	 * copy left by an earlier version: WooCommerce prints its fields.
	 */
	public function test_order_details_leave_a_block_order_to_woocommerce() {
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'_wc_other/jp4wc/delivery-time' => '19:00-21:00',
				'wc4jp-delivery-date'           => '2027-03-31',
				'wc4jp-delivery-time-zone'      => '19:00-21:00',
			)
		);

		$this->assertSame( '', $this->order_details( $order ) );
		$this->assertSame(
			'',
			$this->output(
				function () use ( $order ) {
					$this->delivery->email_order_delivery_details( $order, false, false );
					$this->delivery->email_order_delivery_details( $order, false, true );
					$this->delivery->frontend_order_timedate( $order );
				}
			)
		);
	}

	/**
	 * JP4WC prints the value WooCommerce does not.
	 */
	public function test_order_details_print_a_value_woocommerce_does_not() {
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'wc4jp-delivery-time-zone'      => '19:00-21:00',
			)
		);

		$html = $this->order_details( $order );

		$this->assertStringContainsString( '19:00-21:00', $html );
		$this->assertStringNotContainsString( '2027-03-31', $html );
		$this->assertStringNotContainsString( 'jp4wc_date', $html );
	}

	/**
	 * A classic order's values are printed as before.
	 */
	public function test_order_details_print_a_classic_order() {
		$order = $this->create_order(
			array(
				'wc4jp-delivery-date'      => '2027/03/31',
				'wc4jp-delivery-time-zone' => '19:00-21:00',
			),
			'checkout'
		);

		$html = $this->order_details( $order );

		$this->assertStringContainsString( '<p class="jp4wc_date"><strong>Scheduled Delivery Date</strong> <br>2027/03/31</p>', $html );
		$this->assertStringContainsString( '<p class="jp4wc_time"><strong>Scheduled Time Zone</strong> <br>19:00-21:00</p>', $html );
		$this->assertStringContainsString( '2027/03/31', $this->output( fn() => $this->delivery->email_order_delivery_details( $order, false, true ) ) );
	}

	// ------------------------------------------------------------------
	// The order list
	// ------------------------------------------------------------------

	/**
	 * The order list prints a Checkout block order's values.
	 */
	public function test_the_order_list_prints_a_block_order() {
		$order = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'_wc_other/jp4wc/delivery-time' => '19:00-21:00',
			)
		);

		$html = $this->order_list( $order );

		$this->assertStringContainsString( '<p class="jp4wc_date"><strong>Scheduled Delivery Date</strong> <br>2027-03-31</p>', $html );
		$this->assertStringContainsString( '<p class="jp4wc_time"><strong>Scheduled Time Zone</strong> <br>19:00-21:00</p>', $html );
		$this->assertStringNotContainsString( '<h2>', $html );
	}

	/**
	 * The order list prints the value in force of an order with two
	 * records, and a classic order's values.
	 */
	public function test_the_order_list_prints_the_value_in_force() {
		$doubled = $this->create_order(
			array(
				'_wc_other/jp4wc/delivery-date' => '2027-03-31',
				'wc4jp-delivery-date'           => '2027-01-15',
			)
		);
		$classic = $this->create_order( array( 'wc4jp-delivery-time-zone' => '19:00-21:00' ), 'checkout' );

		$html = $this->order_list( $doubled );
		$this->assertStringContainsString( '2027-03-31', $html );
		$this->assertStringNotContainsString( '2027-01-15', $html );

		$this->assertStringContainsString( '19:00-21:00', $this->order_list( $classic ) );
	}

	/**
	 * The list of orders stored as posts prints a Checkout block order's
	 * values, and other columns nothing.
	 */
	public function test_the_posts_order_list_prints_a_block_order() {
		global $post, $the_order;
		$order = $this->create_order( array( '_wc_other/jp4wc/delivery-time' => '19:00-21:00' ) );

		$previous_post  = $post;
		$previous_order = $the_order;
		$post           = (object) array( 'ID' => $order->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The list table's own globals, restored below.
		$the_order      = $order; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- As above.
		try {
			$other = $this->output( fn() => $this->delivery->render_shop_order_columns( 'order_total' ) );
			$html  = $this->output( fn() => $this->delivery->render_shop_order_columns( 'wc4jp_delivery' ) );
		} finally {
			$post      = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
			$the_order = $previous_order; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- As above.
		}

		$this->assertSame( '', $other );
		$this->assertStringContainsString( '19:00-21:00', $html );
	}

	/**
	 * Other columns of the HPOS order list print nothing.
	 */
	public function test_other_hpos_columns_print_nothing() {
		$order = $this->create_order( array( '_wc_other/jp4wc/delivery-date' => '2027-03-31' ) );

		$this->assertSame( '', $this->output( fn() => $this->delivery->render_hpos_shop_order_columns( 'order_total', $order ) ) );
	}
}
