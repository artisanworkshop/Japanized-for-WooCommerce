<?php
/**
 * Tests for the "Apply for Paidy" card of the Payment tab (issue #350).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Paidy_Card_Test
 */
class JP4WC_Paidy_Card_Test extends WP_UnitTestCase {

	/**
	 * Seconds in 180 days, written out rather than read from the class.
	 */
	const HALF_YEAR = 15552000;

	/**
	 * A store manager.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Current time of the tests.
	 *
	 * @var int
	 */
	private $now;

	/**
	 * URLs requested over HTTP during a test.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! class_exists( 'JP4WC_Paidy_Card' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-paidy-card.php';
		}
		if ( ! class_exists( 'JP4WC_Install' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-jp4wc-install.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Paidy_Card' ) );
		$this->assertTrue( class_exists( 'JP4WC_Install' ) );

		$this->now     = time();
		$this->user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $this->user_id )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $this->user_id );

		delete_option( JP4WC_Paidy_Card::OPTION );
		delete_option( 'woocommerce_paidy_settings' );
		delete_option( 'woocommerce_paidy_on_boarding_settings' );
		delete_option( 'wc-paygent-paidy' );
		update_option( 'woocommerce_currency', 'JPY' );
		delete_transient( JP4WC_Recommendations::ORDERS_CACHE );
		delete_transient( 'jp4wc_installing' );

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
		// Paused by default (#454); test-paidy-application-paused.php covers the pause.
		add_filter( 'wc4jp_paidy_application_enabled', '__return_true' );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		delete_transient( JP4WC_Recommendations::ORDERS_CACHE );
		update_option( 'jp4wc_version', JP4WC_VERSION );
		parent::tearDown();
	}

	/**
	 * Records an HTTP request and refuses it.
	 *
	 * @param false|array|WP_Error $response Response.
	 * @param array                $args     Request arguments.
	 * @param string               $url      URL.
	 * @return WP_Error
	 */
	public function record_request( $response, $args, $url ) {
		$this->requests[] = $url;
		return new WP_Error( 'http_request_not_allowed', 'No HTTP request in these tests.' );
	}

	/**
	 * Creates an order.
	 *
	 * @param string $status Status.
	 */
	private function create_order( $status ) {
		$order = wc_create_order();
		$order->set_status( $status );
		$order->save();
		// The order check is cached for an hour.
		delete_transient( JP4WC_Recommendations::ORDERS_CACHE );
	}

	/**
	 * Order storages: HPOS and the posts table.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function storage_provider() {
		return array(
			'HPOS'  => array( 'yes' ),
			'posts' => array( 'no' ),
		);
	}

	/**
	 * Stores orders in HPOS or in the posts table (the bootstrap creates the HPOS tables).
	 *
	 * @param string $hpos Value of woocommerce_custom_orders_table_enabled.
	 */
	private function use_order_storage( $hpos ) {
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		$this->assertSame( 'yes' === $hpos, Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	/**
	 * Stores the card as closed with "Later" some time ago.
	 *
	 * @param int $ago Seconds since it was closed.
	 */
	private function closed_later( $ago ) {
		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now - $ago ) );
		$this->assertSame( 'later', JP4WC_Paidy_Card::state()['state'] );
	}

	/**
	 * Dispatches a REST request as the test user.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $params Body parameters.
	 * @return WP_REST_Response
	 */
	private function dispatch( $method, $route, array $params = array() ) {
		wp_set_current_user( $this->user_id );
		$request = new WP_REST_Request( $method, $route );
		if ( $params ) {
			$request->set_body_params( $params );
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Nothing done yet: the card shows.
	 */
	public function test_card_shows_when_nothing_was_done() {
		$this->assertSame(
			array(
				'state' => '',
				'time'  => 0,
			),
			JP4WC_Paidy_Card::state()
		);
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * "Later" hides the card and stores the time, in a row that is not autoloaded.
	 */
	public function test_later_hides_the_card_and_stores_the_time() {
		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now ) );

		$this->assertSame(
			array(
				'state' => 'later',
				'time'  => $this->now,
			),
			JP4WC_Paidy_Card::state()
		);
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", JP4WC_Paidy_Card::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The autoload flag has no API.
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}

	/**
	 * An update less than 180 days after "Later" does not show the card, even with sales.
	 */
	public function test_update_within_180_days_does_not_show_the_card_again() {
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR - HOUR_IN_SECONDS );

		$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now ) );

		$this->assertSame( 'later', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * An update 180 days after "Later" with a paid order in the last 30 days
	 * shows the card once more, in either order storage.
	 *
	 * @dataProvider storage_provider
	 *
	 * @param string $hpos Value of woocommerce_custom_orders_table_enabled.
	 */
	public function test_update_after_180_days_with_sales_shows_the_card_once_more( $hpos ) {
		$this->use_order_storage( $hpos );
		$this->create_order( 'completed' );
		$this->closed_later( self::HALF_YEAR );

		$this->assertTrue( JP4WC_Paidy_Card::reconsider( $this->now ) );

		$this->assertSame( 'again', JP4WC_Paidy_Card::state()['state'] );
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
		// The next update does not show it once more: it shows already.
		$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now + DAY_IN_SECONDS ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Without a paid order in the last 30 days, the update does not show the
	 * card; the next update looks again, in either order storage.
	 *
	 * @dataProvider storage_provider
	 *
	 * @param string $hpos Value of woocommerce_custom_orders_table_enabled.
	 */
	public function test_update_after_180_days_without_sales_waits_for_the_next_update( $hpos ) {
		$this->use_order_storage( $hpos );
		// Orders that are not paid do not count.
		$this->create_order( 'pending' );
		$this->create_order( 'cancelled' );
		$this->closed_later( self::HALF_YEAR + DAY_IN_SECONDS );

		$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now ) );
		$this->assertSame( 'later', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );

		$this->create_order( 'processing' );
		$this->assertTrue( JP4WC_Paidy_Card::reconsider( $this->now + DAY_IN_SECONDS ) );
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * A card closed for good by another request while the update checks the
	 * orders stays closed: the state is read from the database again.
	 */
	public function test_update_keeps_a_card_closed_during_the_order_check() {
		global $wpdb;
		$this->closed_later( self::HALF_YEAR + DAY_IN_SECONDS );
		$this->assertSame( 'later', get_option( JP4WC_Paidy_Card::OPTION )['state'], 'The state must be in the cache.' );
		$closed = static function () use ( $wpdb ) {
			// Another request saves "Don't show again"; this process keeps its cached value.
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another process's write, which this process's cache does not see.
				$wpdb->options,
				array(
					'option_value' => maybe_serialize(
						array(
							'state' => 'never',
							'time'  => time(),
						)
					),
				),
				array( 'option_name' => JP4WC_Paidy_Card::OPTION )
			);
			return '1';
		};
		add_filter( 'pre_transient_' . JP4WC_Recommendations::ORDERS_CACHE, $closed );
		try {
			$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now ) );
		} finally {
			remove_filter( 'pre_transient_' . JP4WC_Recommendations::ORDERS_CACHE, $closed );
		}

		wp_cache_delete( JP4WC_Paidy_Card::OPTION, 'options' );
		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * Runs a callback once, just before the first write of the card's state,
	 * as if another request wrote it between this request's read and write.
	 *
	 * @param callable $callback Callback.
	 * @param callable $write    What this request does.
	 * @return int How many times the callback ran.
	 */
	private function write_first( callable $callback, callable $write ) {
		$ran   = 0;
		$query = static function ( $sql ) use ( $callback, &$ran ) {
			if ( 0 === $ran && preg_match( '/^(?:INSERT IGNORE INTO|UPDATE) \S+ (?:\(option_name|SET option_value).*jp4wc_paidy_card/s', $sql ) ) {
				++$ran;
				$callback();
			}
			return $sql;
		};
		add_filter( 'query', $query );
		try {
			$write();
		} finally {
			remove_filter( 'query', $query );
		}
		return $ran;
	}

	/**
	 * Stores "Don't show again" as another request would, without this process's cache.
	 */
	private function another_request_closes_for_good() {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another process's write, which this process's cache does not see.
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
				JP4WC_Paidy_Card::OPTION,
				maybe_serialize(
					array(
						'state' => 'never',
						'time'  => time(),
					)
				)
			)
		);
	}

	/**
	 * "Later" does not overwrite a "Don't show again" that another request
	 * saved after this one read the state, whether the row existed or not.
	 */
	public function test_later_does_not_overwrite_a_concurrent_dont_show_again() {
		// No row yet: both requests read "nothing done".
		$this->assertSame( '', JP4WC_Paidy_Card::state()['state'] );
		$ran = $this->write_first(
			array( $this, 'another_request_closes_for_good' ),
			function () {
				$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now ) );
			}
		);
		$this->assertSame( 1, $ran, 'The other request must have written in between.' );
		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'], 'Read through the cache, which the write must have cleared.' );

		// A row that counts as nothing done (a value the class did not write): the write
		// is a compare-and-swap of the row instead of an insert.
		update_option( JP4WC_Paidy_Card::OPTION, 'unknown', false );
		$this->assertSame( '', JP4WC_Paidy_Card::state()['state'] );
		$ran = $this->write_first(
			array( $this, 'another_request_closes_for_good' ),
			function () {
				$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now ) );
			}
		);
		$this->assertSame( 1, $ran );
		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
	}

	/**
	 * The update does not overwrite a "Don't show again" saved between its
	 * last read and its write.
	 */
	public function test_update_does_not_overwrite_a_concurrent_dont_show_again() {
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR + DAY_IN_SECONDS );

		$ran = $this->write_first(
			array( $this, 'another_request_closes_for_good' ),
			function () {
				$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now ) );
			}
		);

		$this->assertSame( 1, $ran, 'The other request must have written in between.' );
		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * The card shown again never comes back once closed, with "Later" too.
	 */
	public function test_card_shown_again_closed_with_later_never_comes_back() {
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR );
		$this->assertTrue( JP4WC_Paidy_Card::reconsider( $this->now ) );

		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now ) );

		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
		$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now + 10 * self::HALF_YEAR ) );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * The card shown again closed with "Don't show again" never comes back.
	 */
	public function test_card_shown_again_closed_for_good_never_comes_back() {
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR );
		$this->assertTrue( JP4WC_Paidy_Card::reconsider( $this->now ) );

		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'never', $this->now ) );

		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now + 10 * self::HALF_YEAR ) );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * "Don't show again" hides the card for good, and nothing brings it back.
	 */
	public function test_dont_show_again_hides_the_card_for_good() {
		$this->create_order( 'processing' );

		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'never', $this->now ) );

		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
		$this->assertFalse( JP4WC_Paidy_Card::reconsider( $this->now + 10 * self::HALF_YEAR ) );
		// "Later" from a tab opened before.
		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now ) );
		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
	}

	/**
	 * "Later" from a tab opened before the first "Later" keeps the time of the first.
	 */
	public function test_second_later_keeps_the_first_time() {
		$this->closed_later( DAY_IN_SECONDS );

		$this->assertTrue( JP4WC_Paidy_Card::dismiss( 'later', $this->now ) );

		$this->assertSame(
			array(
				'state' => 'later',
				'time'  => $this->now - DAY_IN_SECONDS,
			),
			JP4WC_Paidy_Card::state()
		);
	}

	/**
	 * Only "later" and "never" close the card.
	 */
	public function test_dismiss_refuses_other_choices() {
		foreach ( array( 'again', '', 'LATER', array( 'later' ), null, 1 ) as $choice ) {
			$this->assertFalse( JP4WC_Paidy_Card::dismiss( $choice, $this->now ), wp_json_encode( $choice ) );
		}
		$this->assertFalse( get_option( JP4WC_Paidy_Card::OPTION ) );
	}

	/**
	 * A stored value the class did not write counts as nothing done.
	 */
	public function test_unknown_stored_value_counts_as_nothing_done() {
		foreach ( array( 'later', array( 'state' => 'other' ), array( 'time' => 1 ) ) as $value ) {
			update_option( JP4WC_Paidy_Card::OPTION, $value, false );
			$this->assertSame( '', JP4WC_Paidy_Card::state()['state'], wp_json_encode( $value ) );
			$this->assertTrue( JP4WC_Paidy_Card::should_show(), wp_json_encode( $value ) );
		}
	}

	/**
	 * The card does not show while Paidy is enabled, and shows again when it is turned off.
	 */
	public function test_card_does_not_show_while_paidy_is_enabled() {
		update_option( 'woocommerce_paidy_settings', array( 'enabled' => 'yes' ) );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );

		update_option( 'woocommerce_paidy_settings', array( 'enabled' => 'no' ) );
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * The card does not show in a store that does not sell in yen.
	 */
	public function test_card_does_not_show_without_yen() {
		update_option( 'woocommerce_currency', 'USD' );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * Steps of the Paidy wizard and whether the card shows.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public function wizard_step_provider() {
		return array(
			'not started'  => array( 0, true ),
			'form'         => array( 1, true ),
			'applied'      => array( 2, false ),
			'approved'     => array( 3, false ),
			'rejected'     => array( 99, false ),
			'as a string'  => array( '2', false ),
			'not a number' => array( 'x', true ),
		);
	}

	/**
	 * The card does not show once the store applied for Paidy through the wizard.
	 *
	 * @dataProvider wizard_step_provider
	 *
	 * @param mixed $step  currentStep of woocommerce_paidy_on_boarding_settings.
	 * @param bool  $shown Whether the card shows.
	 */
	public function test_card_does_not_show_after_applying( $step, $shown ) {
		// Only the step is stored here: saving step 2 would send it as an
		// application (WC_Paidy_Admin_Wizard::send_on_apply()). The test case
		// restores the hooks afterwards.
		remove_filter( 'pre_update_option_woocommerce_paidy_on_boarding_settings', array( 'WC_Paidy_Admin_Wizard', 'send_on_apply' ), 10 );
		update_option( 'woocommerce_paidy_on_boarding_settings', array( 'currentStep' => $step ) );
		$this->assertSame( $shown, JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * The card does not show to a store that takes Paidy through Paygent.
	 */
	public function test_card_does_not_show_with_paidy_through_paygent() {
		update_option( 'wc-paygent-paidy', '1' );
		$this->assertFalse( JP4WC_Paidy_Card::should_show() );

		update_option( 'wc-paygent-paidy', '' );
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * The card is not a recommendation: "Hide recommendations", a recent
	 * install and an English admin do not hide it (R4).
	 */
	public function test_card_ignores_the_conditions_of_the_recommendations() {
		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		update_option( JP4WC_Recommendations::INSTALLED_AT_OPTION, $this->now, false );
		update_user_meta( $this->user_id, 'locale', 'en_US' );

		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
		$this->assertSame( array( 'show' => true ), $this->dispatch( 'GET', '/jp4wc/v1/paidy-card' )->get_data() );
	}

	/**
	 * An update through JP4WC_Install shows the card closed with "Later" 180
	 * days ago once more when the store sells.
	 */
	public function test_update_shows_the_card_again() {
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR + DAY_IN_SECONDS );
		update_option( 'jp4wc_version', '3.2.0' );
		$updates = did_action( 'jp4wc_updated' );

		JP4WC_Install::check_version();

		$this->assertSame( $updates + 1, did_action( 'jp4wc_updated' ), 'The update must have run.' );
		$this->assertSame( 'again', JP4WC_Paidy_Card::state()['state'] );
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
	}

	/**
	 * The first install does not look at the card.
	 */
	public function test_first_install_leaves_the_card_alone() {
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR + DAY_IN_SECONDS );
		delete_option( 'jp4wc_version' );

		JP4WC_Install::check_version();

		$this->assertSame( 'later', JP4WC_Paidy_Card::state()['state'] );
	}

	/**
	 * Before wp_loaded, as on init 5 where JP4WC_Install runs, the order check
	 * waits for wp_loaded: WooCommerce registers the order statuses on init 9.
	 */
	public function test_update_before_wp_loaded_looks_on_wp_loaded() {
		global $wp_actions;
		$this->create_order( 'processing' );
		$this->closed_later( self::HALF_YEAR + DAY_IN_SECONDS );
		// WP_UnitTestCase restores the action counts and the hooks after the test.
		unset( $wp_actions['wp_loaded'] );

		JP4WC_Paidy_Card::after_update();

		$this->assertSame( 10, has_action( 'wp_loaded', array( 'JP4WC_Paidy_Card', 'reconsider_now' ) ) );
		$this->assertSame( 'later', JP4WC_Paidy_Card::state()['state'] );

		JP4WC_Paidy_Card::reconsider_now();

		$this->assertSame( 'again', JP4WC_Paidy_Card::state()['state'] );
	}

	/**
	 * The REST routes require manage_woocommerce.
	 */
	public function test_rest_routes_require_manage_woocommerce() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$get = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/paidy-card' ) );
		$this->assertSame( 403, $get->get_status() );

		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/paidy-card/dismiss' );
		$request->set_body_params( array( 'choice' => 'never' ) );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertFalse( get_option( JP4WC_Paidy_Card::OPTION ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/paidy-card' ) )->get_status() );

		wp_set_current_user( $editor );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		$this->assertSame( 200, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/paidy-card' ) )->get_status() );
	}

	/**
	 * GET tells whether the card shows, and nothing else.
	 */
	public function test_rest_get_tells_whether_the_card_shows() {
		$response = $this->dispatch( 'GET', '/jp4wc/v1/paidy-card' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'show' => true ), $response->get_data() );

		update_option( 'woocommerce_paidy_settings', array( 'enabled' => 'yes' ) );
		$this->assertSame( array( 'show' => false ), $this->dispatch( 'GET', '/jp4wc/v1/paidy-card' )->get_data() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * POST dismiss closes the card and answers that it no longer shows.
	 */
	public function test_rest_dismiss_closes_the_card() {
		$response = $this->dispatch( 'POST', '/jp4wc/v1/paidy-card/dismiss', array( 'choice' => 'later' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'show' => false ), $response->get_data() );
		$state = JP4WC_Paidy_Card::state();
		$this->assertSame( 'later', $state['state'] );
		$this->assertGreaterThanOrEqual( $this->now, $state['time'] );

		$response = $this->dispatch( 'POST', '/jp4wc/v1/paidy-card/dismiss', array( 'choice' => 'never' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
	}

	/**
	 * POST dismiss refuses any other choice.
	 */
	public function test_rest_dismiss_refuses_other_choices() {
		foreach ( array( array( 'choice' => 'again' ), array( 'choice' => array( 'later' ) ), array() ) as $params ) {
			$response = $this->dispatch( 'POST', '/jp4wc/v1/paidy-card/dismiss', $params );
			$this->assertSame( 400, $response->get_status(), wp_json_encode( $params ) );
		}
		$this->assertFalse( get_option( JP4WC_Paidy_Card::OPTION ) );
	}

	/**
	 * Saving the settings screen leaves the card's state alone.
	 */
	public function test_settings_save_leaves_the_state_alone() {
		JP4WC_Paidy_Card::dismiss( 'never', $this->now );
		$api     = new JP4WC_Settings_API();
		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
		$request->set_body_params( array( 'paidy-card' => '' ) );

		$reported = $api->update_settings( $request )->get_data();

		$this->assertSame( 'never', JP4WC_Paidy_Card::state()['state'] );
		$this->assertArrayNotHasKey( 'paidy-card', $reported );
	}

	/**
	 * Deleting the plugin removes the state.
	 */
	public function test_uninstall_removes_the_state() {
		JP4WC_Paidy_Card::dismiss( 'later', $this->now );

		JP4WC_Paidy_Card::uninstall();

		$this->assertFalse( get_option( JP4WC_Paidy_Card::OPTION ) );
	}
}
