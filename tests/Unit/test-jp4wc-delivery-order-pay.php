<?php
/**
 * Tests for paying an order without a required delivery date or time zone on
 * the order payment page (#448).
 *
 * That page (a payment link, or paying again) has no delivery fields, so an
 * order made in the admin without a date was marked as failed right after the
 * shopper paid it. WooCommerce's own handler of the page is run here
 * (WC_Form_Handler::pay_action()), up to its redirect.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Delivery_Order_Pay_Test
 */
class JP4WC_Delivery_Order_Pay_Test extends WP_UnitTestCase {

	/**
	 * Address the shop is told at.
	 */
	const SHOP = 'shop@example.com';

	/**
	 * What a notice says of the checkout only.
	 */
	const CHECKOUT_PARTS = array( 'Page Using Blocks', 'POST Data', 'Cart Information', 'jp4wc_delivery_validation' );

	/**
	 * The $_POST, $_GET and $_REQUEST of before the test.
	 *
	 * @var array[]
	 */
	private $request;

	/**
	 * Mails sent to the shop's notification address.
	 *
	 * @var array[]
	 */
	private $notices = array();

	/**
	 * Both fields on and required with a time zone to choose, COD enabled and
	 * a customer logged in.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->request = array( $_POST, $_GET, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification -- Kept to be put back.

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
		update_option( 'wc4jp-delivery-notification-email', self::SHOP );

		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		WC()->payment_gateways()->init();
		wc_clear_notices();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$this->notices = array();
		add_filter( 'pre_wp_mail', array( $this, 'keep_notice' ), 10, 2 );
	}

	/**
	 * Put back what outlives a test.
	 */
	public function tearDown(): void {
		global $wp;
		unset( $wp->query_vars['order-pay'] );
		list( $_POST, $_GET, $_REQUEST ) = $this->request;

		remove_filter( 'pre_wp_mail', array( $this, 'keep_notice' ), 10 );
		wc_clear_notices();
		WC()->cart->empty_cart();

		// Before the hooks are put back: the gateways made here add theirs again.
		delete_option( 'woocommerce_cod_settings' );
		WC()->payment_gateways()->init();

		parent::tearDown();
	}

	/**
	 * Send no mail, and keep the ones to the shop's notification address.
	 *
	 * @param null|bool $short_circuit Whether another callback handled the mail.
	 * @param array     $atts          The mail.
	 * @return bool
	 */
	public function keep_notice( $short_circuit, $atts ) {
		if ( self::SHOP === $atts['to'] ) {
			$this->notices[] = $atts;
		}
		return true;
	}

	/**
	 * A pending order to ship, of the customer logged in.
	 *
	 * @param array<string, string> $meta Order meta.
	 * @return WC_Order
	 */
	private function create_order( array $meta = array() ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'Tea' );
		$product->set_regular_price( '1000' );
		$product->save();

		$order = wc_create_order( array( 'customer_id' => get_current_user_id() ) );
		$order->add_product( $product );
		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_method_id( 'flat_rate' );
		$shipping->set_total( '500' );
		$order->add_item( $shipping );
		$order->set_billing_email( 'taro@example.com' );
		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		$order->calculate_totals();
		$order->save();

		return $order;
	}

	/**
	 * Pay an order with COD on its payment page.
	 *
	 * @param WC_Order $order Order.
	 * @return string Where the shopper is sent.
	 * @throws Error When the handler fails for another reason than its redirect.
	 */
	private function pay_on_order_pay_page( WC_Order $order ) {
		global $wp, $wp_current_filter;

		$nonce                       = wp_create_nonce( 'woocommerce-pay' );
		$wp->query_vars['order-pay'] = $order->get_id();
		$_GET['key']                 = $order->get_order_key();
		$_POST                       = array(
			'woocommerce_pay'       => '1',
			'woocommerce-pay-nonce' => $nonce,
			'payment_method'        => 'cod',
		);
		$_REQUEST                    = $_POST; // phpcs:ignore WordPress.Security.NonceVerification -- The nonce is in it.

		// The handler exits after its redirect. It catches an Exception, so stop it with an Error.
		$location = null;
		$stop     = static function ( $url ) use ( &$location ) {
			$location = $url;
			throw new Error( 'Redirected' );
		};
		add_filter( 'wp_redirect', $stop, PHP_INT_MIN );

		$running = $wp_current_filter;
		$level   = ob_get_level();
		try {
			WC_Form_Handler::pay_action();
		} catch ( Error $error ) {
			if ( 'Redirected' !== $error->getMessage() ) {
				throw $error;
			}
		} finally {
			remove_filter( 'wp_redirect', $stop, PHP_INT_MIN );
			$wp_current_filter = $running; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The Error left the running hooks there.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}

		$this->assertSame( array(), wc_get_notices( 'error' ) );
		$this->assertNotNull( $location, 'The order payment page redirects after the payment' );

		return $location;
	}

	/**
	 * What a missing item is called in the notices, whose subject and text
	 * name the same one (#451).
	 *
	 * @return string[]
	 */
	private function told_missing() {
		$missing = array();
		foreach ( $this->notices as $notice ) {
			foreach ( array( 'delivery date', 'delivery time zone' ) as $item ) {
				$in_subject = false !== strpos( $notice['subject'], 'no requested ' . $item . ' specified' );
				$in_text    = false !== strpos( $notice['message'], "\nThe requested " . $item . " is a required field but has not been entered.\n" );
				$this->assertSame( $in_subject, $in_text, 'The subject and the text of a notice name the same item: ' . $item );
				if ( $in_subject ) {
					$missing[] = $item;
				}
			}
		}
		$this->assertCount( count( $this->notices ), $missing, 'Every notice names a missing item' );

		return $missing;
	}

	/**
	 * Orders without one of the required items, or both.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string[]}>
	 */
	public function orders_missing_an_item() {
		return array(
			'no date, no time zone'         => array( array(), array( 'delivery date', 'delivery time zone' ) ),
			'no date'                       => array( array( 'wc4jp-delivery-time-zone' => '14:00-16:00' ), array( 'delivery date' ) ),
			'no time zone'                  => array( array( 'wc4jp-delivery-date' => '2027-01-20' ), array( 'delivery time zone' ) ),
			'no time zone, a block\'s date' => array( array( '_wc_other/jp4wc/delivery-date' => '2027-01-20' ), array( 'delivery time zone' ) ),
		);
	}

	/**
	 * The paid order goes on as any other, and the shop is told once per
	 * missing item.
	 *
	 * @dataProvider orders_missing_an_item
	 *
	 * @param array<string, string> $meta    Order meta.
	 * @param string[]              $missing The missing items.
	 */
	public function test_an_order_paid_on_the_order_pay_page_is_not_failed( $meta, $missing ) {
		$order = $this->create_order( $meta );

		$location = $this->pay_on_order_pay_page( $order );

		$paid = wc_get_order( $order->get_id() );
		$this->assertSame( 'processing', $paid->get_status() );
		$this->assertSame( $paid->get_checkout_order_received_url(), $location );
		$this->assertSame( $missing, $this->told_missing() );
	}

	/**
	 * The result of the payment reaches the callbacks after this one as the
	 * gateway returned it.
	 */
	public function test_the_payment_result_is_not_changed() {
		$order  = $this->create_order();
		$before = null;
		$after  = null;
		$first  = static function ( $result ) use ( &$before ) {
			$before = $result;
			return $result;
		};
		$last   = static function ( $result ) use ( &$after ) {
			$after = $result;
			return $result;
		};
		add_filter( 'woocommerce_payment_successful_result', $first, 1 );
		add_filter( 'woocommerce_payment_successful_result', $last, 99 );

		$this->pay_on_order_pay_page( $order );

		$this->assertSame( 'success', $before['result'] );
		$this->assertSame( $before, $after );
	}

	/**
	 * The notice says where the order was paid, and nothing of the checkout:
	 * its form, its page, the log of its check, or the cart the shopper has at
	 * the moment.
	 */
	public function test_the_notice_names_the_order_pay_page() {
		$order = $this->create_order( array( 'wc4jp-delivery-time-zone' => '14:00-16:00' ) );

		$this->pay_on_order_pay_page( $order );

		$this->assertCount( 1, $this->notices );
		$message = $this->notices[0]['message'];
		$this->assertStringContainsString( "Type: Order payment page\n", $message );
		$this->assertStringContainsString( 'Shortcode Time Meta (wc4jp-delivery-time-zone): 14:00-16:00', $message );
		foreach ( self::CHECKOUT_PARTS as $part ) {
			$this->assertStringNotContainsString( $part, $message );
		}
	}

	/**
	 * Notices in Japanese: with the bundled translation only, and with a
	 * language pack from before the text named the item.
	 *
	 * @return array<string, array{0: bool, 1: array<string, string>, 2: string}>
	 */
	public function japanese_notices() {
		$no_date = array( 'wc4jp-delivery-time-zone' => '14:00-16:00' );
		$no_time = array( 'wc4jp-delivery-date' => '2027-01-20' );
		return array(
			'no date'                           => array( false, $no_date, '配達希望日' ),
			'no time zone'                      => array( false, $no_time, '配達時間帯' ),
			'no date, older language pack'      => array( true, $no_date, '配送希望日' ),
			'no time zone, older language pack' => array( true, $no_time, '配達時間帯' ),
		);
	}

	/**
	 * A Japanese store reads the missing item in Japanese in the subject and
	 * in the text. A WordPress.org language pack wins over the bundled
	 * translation and lacks a new text until it is translated there.
	 *
	 * @dataProvider japanese_notices
	 *
	 * @param bool                  $has_pack Whether the store has the language pack.
	 * @param array<string, string> $meta     Order meta.
	 * @param string                $item     What the missing item is called.
	 */
	public function test_a_japanese_notice_names_the_missing_item( $has_pack, $meta, $item ) {
		$order      = $this->create_order( $meta );
		$controller = WP_Translation_Controller::get_instance();
		$previous   = $controller->get_locale();
		$file       = $has_pack ? $this->older_language_pack() : JP4WC_ABSPATH . 'i18n/woocommerce-for-japan-ja.mo';
		$japanese   = static function () {
			return 'ja';
		};

		// The language of the site: WooCommerce's mails switch to it while the order is paid.
		add_filter( 'locale', $japanese );
		unload_textdomain( 'woocommerce-for-japan', true );
		// That keeps what an earlier test loaded for ja.
		$controller->unload_textdomain( 'woocommerce-for-japan', 'ja' );
		try {
			$this->assertTrue( load_textdomain( 'woocommerce-for-japan', $file, 'ja' ) );
			$this->pay_on_order_pay_page( $order );
		} finally {
			unload_textdomain( 'woocommerce-for-japan', true );
			$controller->unload_textdomain( 'woocommerce-for-japan', 'ja' );
			remove_filter( 'locale', $japanese );
			$controller->set_locale( $previous );
			if ( $has_pack ) {
				wp_delete_file( $file );
			}
		}

		$this->assertCount( 1, $this->notices );
		$this->assertStringContainsString( '要求された ' . $item . ' が指定されていない注文があります', $this->notices[0]['subject'] );
		$this->assertStringContainsString( "\n" . $item . "は必須項目ですが、入力されていません。\n", $this->notices[0]['message'] );
		$this->assertStringContainsString( '注文番号: #' . $order->get_order_number() . "\n", $this->notices[0]['message'] );
	}

	/**
	 * A language pack with the notice's strings of 3.6.0.
	 *
	 * @return string Path of the file.
	 */
	private function older_language_pack() {
		$strings = array(
			'delivery date'      => '配送希望日',
			'delivery time zone' => '配達時間帯',
			'[%1$s] There are orders with no requested %2$s specified (Order number: #%3$s)' => '[%1$s] 要求された %2$s が指定されていない注文があります (注文番号: #%3$s)',
			"Order Number: #%1\$s\nOrder Date: %2\$s\nCustomer Name: %3\$s\nCustomer Email: %4\$s\n\nThe requested delivery date is a required field but has not been entered.\nPlease review the order details and contact the customer.\n\nOrder Details Page: %5\$s" => "注文番号: #%1\$s\n注文日: %2\$s\nお客様氏名: %3\$s\nお客様メールアドレス: %4\$s\n\nご希望の配達日は必須項目ですが、入力されていません。\nご注文の詳細をご確認の上、お客様にご連絡ください。\n\n注文詳細ページ: %5\$s",
		);

		$mo = new MO();
		foreach ( $strings as $text => $translation ) {
			$mo->add_entry(
				new Translation_Entry(
					array(
						'singular'     => $text,
						'translations' => array( $translation ),
					)
				)
			);
		}
		$file = trailingslashit( get_temp_dir() ) . 'woocommerce-for-japan-ja-' . wp_generate_password( 12, false ) . '.mo';
		$this->assertTrue( $mo->export_to_file( $file ) );

		return $file;
	}

	/**
	 * An order that has both items, or a store that requires none: no notice.
	 */
	public function test_nobody_is_told_when_nothing_required_is_missing() {
		$complete = $this->create_order(
			array(
				'wc4jp-delivery-date'      => '2027-01-20',
				'wc4jp-delivery-time-zone' => '14:00-16:00',
			)
		);
		$this->pay_on_order_pay_page( $complete );
		$this->assertSame( 'processing', wc_get_order( $complete->get_id() )->get_status() );
		$this->assertSame( array(), $this->notices );

		update_option( 'wc4jp-delivery-date-required', '' );
		update_option( 'wc4jp-delivery-time-zone-required', '' );
		$optional = $this->create_order();
		$this->pay_on_order_pay_page( $optional );
		$this->assertSame( 'processing', wc_get_order( $optional->get_id() )->get_status() );
		$this->assertSame( array(), $this->notices );
	}

	/**
	 * Requests that are not the payment of this order on its payment page.
	 *
	 * @return array<string, array{0: bool, 1: bool}>
	 */
	public function other_requests() {
		return array(
			'the checkout'                            => array( false, false ),
			'the checkout with the page\'s query var' => array( false, true ),
			'the handler of the page, for no order'   => array( true, false ),
		);
	}

	/**
	 * An order from the checkout is still checked, and the notice keeps the
	 * checkout's part.
	 *
	 * @dataProvider other_requests
	 *
	 * @param bool $handler   Whether the handler of the order payment page ran.
	 * @param bool $query_var Whether the request has the query var of the page.
	 */
	public function test_an_order_from_the_checkout_is_still_checked( $handler, $query_var ) {
		global $wp;
		$order = $this->create_order();
		if ( $handler ) {
			do_action( 'woocommerce_before_pay_action', $order );
		}
		if ( $query_var ) {
			$wp->query_vars['order-pay'] = $order->get_id();
		}
		$_POST['payment_method'] = 'cod';

		$result = apply_filters( 'woocommerce_payment_successful_result', array( 'result' => 'success' ), $order->get_id() );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertSame( 'failed', wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( array( 'delivery date', 'delivery time zone' ), $this->told_missing() );
		$this->assertStringContainsString( "Type: Shortcode Checkout\n", $this->notices[0]['message'] );
		foreach ( self::CHECKOUT_PARTS as $part ) {
			$this->assertStringContainsString( $part, $this->notices[0]['message'] );
		}
	}

	/**
	 * An order that is not the one of the payment page is still checked.
	 */
	public function test_another_order_is_still_checked() {
		$paid  = $this->create_order();
		$other = $this->create_order();
		$this->pay_on_order_pay_page( $paid );

		$result = apply_filters( 'woocommerce_payment_successful_result', array( 'result' => 'success' ), $other->get_id() );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertSame( 'failed', wc_get_order( $other->get_id() )->get_status() );
	}
}
