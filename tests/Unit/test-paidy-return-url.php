<?php
/**
 * Tests for the URLs Paidy Checkout sends the buyer back to.
 *
 * The order-pay page prints a script that sends the buyer to the thank-you page with the
 * Paidy payment ID, or back to the checkout with the status. The URLs were printed with
 * esc_url(), which turns "&" into a numeric character reference. The content of a script
 * element is not decoded as HTML, so with any other parameter in the return URL the browser
 * took everything after the "#" of the reference as the fragment, the payment ID never reached the server and the paid order
 * stayed pending (issue #441). The checkout URL got a second "?" with plain permalinks.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * WC_Paidy_Return_Url_Test
 */
class WC_Paidy_Return_Url_Test extends WP_UnitTestCase {

	/**
	 * Gateway under test.
	 *
	 * @var WC_Gateway_Paidy
	 */
	private $gateway;

	/**
	 * Logger that records the messages instead of writing them.
	 *
	 * @var WC_Logger
	 */
	private $logger;

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'WC_Gateway_Paidy' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/gateways/paidy/class-wc-gateway-paidy.php';
		}
		$this->assertTrue( class_exists( 'WC_Gateway_Paidy' ), 'WC_Gateway_Paidy should be loadable.' );

		// paidy_make_order() prints the script only for an enabled gateway with a public
		// key and a pending order.
		$this->gateway                      = new WC_Gateway_Paidy();
		$this->gateway->enabled             = 'yes';
		$this->gateway->environment         = 'sandbox';
		$this->gateway->test_api_public_key = 'pk_test_dummy';

		$this->logger = new class() extends WC_Logger {
			/**
			 * Recorded messages.
			 *
			 * @var string
			 */
			public $messages = '';

			/**
			 * Record a log entry.
			 *
			 * @param string $level   Log level.
			 * @param string $message Log message.
			 * @param array  $context Log context.
			 */
			public function log( $level, $message, $context = array() ) {
				$this->messages .= $message;
			}
		};
		add_filter( 'woocommerce_logging_class', array( $this, 'recording_logger' ) );

		wp_set_current_user( 0 );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'woocommerce_logging_class', array( $this, 'recording_logger' ) );
		// wc_get_logger() keeps the recording logger, which is a WC_Logger; put a plain one back.
		$fresh_logger = static function () {
			return new WC_Logger();
		};
		add_filter( 'woocommerce_logging_class', $fresh_logger );
		wc_get_logger();
		remove_filter( 'woocommerce_logging_class', $fresh_logger );
		parent::tearDown();
	}

	/**
	 * Give wc_get_logger() the recording logger.
	 *
	 * @return WC_Logger
	 */
	public function recording_logger() {
		return $this->logger;
	}

	/**
	 * Create a pending Paidy order.
	 *
	 * @return WC_Order
	 */
	private function create_order() {
		$order = wc_create_order();
		$order->set_payment_method( 'paidy' );
		$order->set_total( 1000 );
		$order->set_status( 'pending' );
		$order->save();

		return $order;
	}

	/**
	 * Render the script and decode the URLs it sends the buyer to. The script reads them
	 * only through paidyReturnUrl(), which adds the payment ID or the status.
	 *
	 * @param WC_Order $order Order.
	 * @return array{complete: string, checkout: string}
	 */
	private function return_urls( $order ) {
		ob_start();
		$this->gateway->paidy_make_order( $order->get_id() );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( '<script', $output );
		$this->assertStringNotContainsString( '&#038;', $output );
		$this->assertStringNotContainsString( '&#38;', $output );
		$this->assertStringNotContainsString( '&amp;', $output );
		$this->assertMatchesRegularExpression(
			'/if\(callbackData\.status === "authorized"\)\{\s*'
				. 'window\.location\.href = paidyReturnUrl\(paidyReturnUrls\.complete, "transaction_id", callbackData\.id\);\s*'
				. '\}else\{\s*(?:\/\/[^\n]*\s*)?'
				. 'window\.location\.href = paidyReturnUrl\(paidyReturnUrls\.checkout, "status", callbackData\.status\);\s*\}/',
			$output
		);
		// CI runs no browser, so pin what adds the parameter as well.
		$this->assertMatchesRegularExpression(
			'/function paidyReturnUrl\(base, name, value\) \{\s*(?:\/\/[^\n]*\s*)?'
				. 'var url = new URL\(base, window\.location\.href\);\s*'
				. 'url\.searchParams\.set\(name, value\);\s*'
				. 'return url\.href;\s*\}/',
			$output
		);
		$this->assertStringNotContainsString( 'window.location.href = "', $output );
		$this->assertSame( 1, preg_match( '/var paidyReturnUrls = (\{.*?\});/', $output, $matches ), 'The script should contain the return URLs.' );

		return json_decode( $matches[1], true, 512, JSON_THROW_ON_ERROR );
	}

	/**
	 * Parse the query string of a URL as the server would get it.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function query( $url ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query;
	}

	/**
	 * Another plugin's parameter in the return URL, as Google Analytics for WooCommerce
	 * adds it, stays a parameter.
	 */
	public function test_return_url_with_another_parameter_is_printed_as_it_is() {
		add_filter(
			'woocommerce_get_return_url',
			static function ( $url ) {
				return add_query_arg( 'utm_nooverride', '1', $url );
			}
		);
		$order    = $this->create_order();
		$expected = $this->gateway->get_return_url( $order );
		$this->assertStringContainsString( '&utm_nooverride=1', $expected );

		$urls = $this->return_urls( $order );

		$this->assertSame( $expected, $urls['complete'] );
		$this->assertSame( $order->get_order_key(), $this->query( $urls['complete'] )['key'] );
	}

	/**
	 * A checkout URL that already has a query string, as with plain permalinks, keeps it
	 * and gets the order ID as a parameter of its own.
	 */
	public function test_checkout_url_with_a_query_string_gets_the_order_id() {
		add_filter(
			'woocommerce_get_checkout_url',
			static function () {
				return 'https://example.com/?page_id=7&lang=ja';
			}
		);
		$order = $this->create_order();

		$urls = $this->return_urls( $order );

		$this->assertSame(
			array(
				'page_id'  => '7',
				'lang'     => 'ja',
				'order_id' => (string) $order->get_id(),
			),
			$this->query( $urls['checkout'] )
		);
	}

	/**
	 * The URLs are printed with the JSON_HEX_* flags, so a character of a URL that means
	 * something in HTML cannot end the script or its string. esc_url_raw() removes most of
	 * them, so they are added after it, as a clean_url filter can do.
	 */
	public function test_return_url_is_printed_with_hex_escapes() {
		add_filter(
			'clean_url',
			static function ( $url ) {
				return false !== strpos( $url, 'order-received' ) ? $url . '</script>"\'' : $url;
			}
		);
		$order = $this->create_order();

		ob_start();
		$this->gateway->paidy_make_order( $order->get_id() );
		$output = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $output, '</script>' ) );
		$this->assertSame( 1, preg_match( '/var paidyReturnUrls = (.*);\n/', $output, $matches ) );
		$this->assertStringContainsString( '\u0026key=', $matches[1] );
		$this->assertStringContainsString( '\u003C/script\u003E\u0022\u0027', str_replace( '\/', '/', $matches[1] ) );
		$this->assertDoesNotMatchRegularExpression( '/[&<>\']/', $matches[1] );
	}

	/**
	 * A logo URL with a query string, such as a signed one, reaches Paidy as it is.
	 */
	public function test_logo_url_is_printed_as_it_is() {
		$logo_url = 'https://example.com/logo.png?w=320&sig=abc';
		add_filter(
			'wp_get_attachment_url',
			static function () use ( $logo_url ) {
				return $logo_url;
			}
		);
		$this->gateway->logo_image_url = self::factory()->attachment->create();

		ob_start();
		$this->gateway->paidy_make_order( $this->create_order()->get_id() );
		$output = (string) ob_get_clean();

		$this->assertSame( 1, preg_match( '/"logo_url": (".*?"),\n/', $output, $matches ) );
		$this->assertSame( $logo_url, json_decode( $matches[1], true, 512, JSON_THROW_ON_ERROR ) );
	}

	/**
	 * A buyer who reaches the thank-you page without a payment ID leaves the reason in the
	 * debug log, and the order is not completed.
	 */
	public function test_missing_payment_id_is_logged() {
		$this->gateway->debug = 'yes';
		$order                = $this->create_order();

		unset( $_GET['transaction_id'] );
		$this->gateway->thankyou_completed( $order->get_id() );

		$this->assertSame( 'pending', wc_get_order( $order->get_id() )->get_status() );
		$this->assertStringContainsString( 'Paidy payment verification failed: no payment ID was given for order ' . $order->get_id(), $this->logger->messages );
	}

	/**
	 * A missing order is logged too.
	 */
	public function test_missing_order_is_logged() {
		$this->gateway->debug = 'yes';

		$this->assertFalse( $this->gateway->paidy_verify_payment_for_order( false, 'pay_WD1KIj4AALQAIMtZ' ) );
		$this->assertStringContainsString( 'Paidy payment verification failed: the order was not found', $this->logger->messages );
	}
}
