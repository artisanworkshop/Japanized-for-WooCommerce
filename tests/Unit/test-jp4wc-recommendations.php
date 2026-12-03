<?php
/**
 * Tests for the "Recommended" box of the settings screen (issue #349).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Recommendations_Test
 */
class JP4WC_Recommendations_Test extends WP_UnitTestCase {

	/**
	 * A store manager who uses the admin in Japanese.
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
		if ( ! class_exists( 'JP4WC_Recommendations' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-recommendations.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Recommendations' ) );

		$this->now     = time();
		$this->user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $this->user_id )->add_cap( 'manage_woocommerce' );
		update_user_meta( $this->user_id, 'locale', 'ja' );

		delete_option( JP4WC_Recommendations::HIDE_OPTION );
		// Installed long ago: the tests run on a fresh install, which stored "now".
		update_option( JP4WC_Recommendations::INSTALLED_AT_OPTION, $this->now - YEAR_IN_SECONDS, false );
		delete_transient( JP4WC_Recommendations::ORDERS_CACHE );

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		$this->set_static( 'pro_active', null );
		$this->set_static( 'items', null );
		$this->set_static( 'environment', null );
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
	 * Sets a private static property of JP4WC_Recommendations.
	 *
	 * @param string $name  Property.
	 * @param mixed  $value Value.
	 */
	private function set_static( $name, $value ) {
		$property = new ReflectionProperty( 'JP4WC_Recommendations', $name );
		$property->setValue( null, $value );
	}

	/**
	 * Creates an order.
	 *
	 * @param string $status Status.
	 * @param int    $age    Seconds since it was created.
	 */
	private function create_order( $status, $age = 0 ) {
		$order = wc_create_order();
		$order->set_status( $status );
		$order->set_date_created( $this->now - $age );
		$order->save();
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
	 * Makes the store suit omotegae: JP4WC Pro is active and a paid order came in today.
	 */
	private function suit_omotegae() {
		$this->set_static( 'pro_active', true );
		$this->create_order( 'processing' );
	}

	/**
	 * Returns what the item conditions read about other plugins and the
	 * WordPress and WooCommerce versions, for a store where nothing of it is
	 * active (3.4.0): PHPUnit has none of these plugins, and CI runs WordPress
	 * versions before 7.0.
	 *
	 * @param array<string, mixed> $values Reads to change.
	 * @return array<string, mixed>
	 */
	private function environment( array $values = array() ) {
		return array_merge(
			array(
				'subscriptions' => false,
				'ten'           => false,
				'wcpdf_version' => null,
				'wcpdf_jp_v1'   => false,
				'wcpdf_jp_v2'   => false,
				'wp_7_0'        => true,
				'wc_version'    => '10.6.2',
			),
			$values
		);
	}

	/**
	 * Returns the reads of a store where Japanized Documents V2 would run and
	 * neither V1 nor V2 is active.
	 *
	 * @param array<string, mixed> $values Reads to change.
	 * @return array<string, mixed>
	 */
	private function docs_environment( array $values = array() ) {
		return $this->environment( array_merge( array( 'wcpdf_version' => '6.0.1' ), $values ) );
	}

	/**
	 * Makes the store suit every item: JP4WC Pro is inactive, the theme is a
	 * classic theme, a paid order came in today, WooCommerce Subscriptions is
	 * active without Token Expiry Notifier, and Japanized Documents V2 would run.
	 */
	private function suit_every_item() {
		$this->assertFalse( wp_is_block_theme() );
		$this->create_order( 'processing' );
		$this->set_static( 'environment', $this->docs_environment( array( 'subscriptions' => true ) ) );
	}

	/**
	 * Asserts that an item links to a page with the campaign parameters of the box.
	 *
	 * @param string $key  Key of the item.
	 * @param string $host Host of the page.
	 * @param string $path Path of the page.
	 */
	private function assert_link( $key, $host, $path ) {
		$selected = JP4WC_Recommendations::select( $this->user_id, $this->now );

		$this->assertSame( $key, $selected['key'] );
		$this->assertSame( 'https', wp_parse_url( $selected['url'], PHP_URL_SCHEME ) );
		$this->assertSame( $host, wp_parse_url( $selected['url'], PHP_URL_HOST ) );
		$this->assertSame( $path, wp_parse_url( $selected['url'], PHP_URL_PATH ) );
		parse_str( (string) wp_parse_url( $selected['url'], PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				'utm_source'   => 'jp4wc',
				'utm_medium'   => 'plugin-admin',
				'utm_campaign' => $key,
				'utm_content'  => 'settings-top-v1',
			),
			$query
		);
	}

	/**
	 * Returns the key of the item shown to the test user.
	 *
	 * @param int|null $now Time, the test's time by default.
	 * @return string|null
	 */
	private function selected_key( $now = null ) {
		$selected = JP4WC_Recommendations::select( $this->user_id, null === $now ? $this->now : $now );
		return null === $selected ? null : $selected['key'];
	}

	/**
	 * Turns the active theme into a block theme for a callback.
	 *
	 * @param callable $callback Callback.
	 * @return mixed What the callback returns.
	 */
	private function with_block_theme( callable $callback ) {
		$theme = static function () {
			return 'twentytwentyfive';
		};
		add_filter( 'stylesheet', $theme );
		add_filter( 'template', $theme );
		try {
			$this->assertTrue( wp_is_block_theme() );
			return $callback();
		} finally {
			remove_filter( 'stylesheet', $theme );
			remove_filter( 'template', $theme );
		}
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
	 * A store without JP4WC Pro is offered JP4WC Pro, with a link that carries
	 * only the campaign parameters.
	 */
	public function test_pro_is_suggested_when_pro_is_inactive() {
		$selected = JP4WC_Recommendations::select( $this->user_id, $this->now );

		$this->assertSame( 'pro', $selected['key'] );
		$this->assertSame( 'https', wp_parse_url( $selected['url'], PHP_URL_SCHEME ) );
		$this->assertSame( 'wc4jp-pro.work', wp_parse_url( $selected['url'], PHP_URL_HOST ) );
		$this->assertSame( '/product/jp4wc-pro/', wp_parse_url( $selected['url'], PHP_URL_PATH ) );
		parse_str( (string) wp_parse_url( $selected['url'], PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				'utm_source'   => 'jp4wc',
				'utm_medium'   => 'plugin-admin',
				'utm_campaign' => 'pro',
				'utm_content'  => 'settings-top-v1',
			),
			$query
		);
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A store with JP4WC Pro, a classic theme and a paid order is offered omotegae,
	 * in either order storage.
	 *
	 * @dataProvider storage_provider
	 *
	 * @param string $hpos Value of woocommerce_custom_orders_table_enabled.
	 */
	public function test_omotegae_is_suggested_to_a_selling_classic_theme_store_with_pro( $hpos ) {
		$this->use_order_storage( $hpos );
		$this->assertFalse( wp_is_block_theme() );
		$this->suit_omotegae();

		$selected = JP4WC_Recommendations::select( $this->user_id, $this->now );

		$this->assertSame( 'omotegae', $selected['key'] );
		$this->assertSame( 'shinobiashi.ai', wp_parse_url( $selected['url'], PHP_URL_HOST ) );
		$this->assertSame( '/omotegae/', wp_parse_url( $selected['url'], PHP_URL_PATH ) );
		parse_str( (string) wp_parse_url( $selected['url'], PHP_URL_QUERY ), $query );
		$this->assertSame( 'omotegae', $query['utm_campaign'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A block theme store is not offered omotegae: with its paid order, the
	 * consultation comes next (3.4.0).
	 */
	public function test_block_theme_store_is_not_offered_omotegae() {
		$this->suit_omotegae();

		$this->assertSame(
			'consult',
			$this->with_block_theme(
				function () {
					return $this->selected_key();
				}
			)
		);
	}

	/**
	 * A store with WooCommerce Subscriptions and without Token Expiry Notifier
	 * is offered Token Expiry Notifier (#354).
	 */
	public function test_ten_is_suggested_to_a_subscriptions_store_without_it() {
		$this->set_static( 'pro_active', true );
		$this->set_static( 'environment', $this->environment( array( 'subscriptions' => true ) ) );

		$this->assert_link( 'ten', 'shinobiashi.ai', '/plugins/token-expiry-notifier/' );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Token Expiry Notifier is not offered without WooCommerce Subscriptions,
	 * or to a store that has it.
	 */
	public function test_ten_needs_subscriptions_and_not_ten() {
		$this->set_static( 'pro_active', true );

		$this->set_static( 'environment', $this->environment() );
		$this->assertNull( $this->selected_key(), 'Without WooCommerce Subscriptions.' );

		$this->set_static(
			'environment',
			$this->environment(
				array(
					'subscriptions' => true,
					'ten'           => true,
				)
			)
		);
		$this->assertNull( $this->selected_key(), 'With Token Expiry Notifier.' );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Versions where Japanized Documents V2 runs: the parent's 6.x by its
	 * major version alone, WooCommerce 10.0 or later.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function docs_environments() {
		return array(
			'parent 6.0.1, WooCommerce 10.0.0'        => array(
				array(
					'wcpdf_version' => '6.0.1',
					'wc_version'    => '10.0.0',
				),
			),
			'parent 6.0.0-beta.1, WooCommerce 11.3.1' => array(
				array(
					'wcpdf_version' => '6.0.0-beta.1',
					'wc_version'    => '11.3.1',
				),
			),
			'parent 6.9, WooCommerce 10.0'            => array(
				array(
					'wcpdf_version' => '6.9',
					'wc_version'    => '10.0',
				),
			),
		);
	}

	/**
	 * A store where Japanized Documents V2 would run, without V1 or V2, is
	 * offered Japanized Documents (#354).
	 *
	 * @dataProvider docs_environments
	 *
	 * @param array<string, mixed> $values Reads.
	 */
	public function test_docs_is_suggested_where_v2_would_run( array $values ) {
		$this->set_static( 'pro_active', true );
		$this->set_static( 'environment', $this->docs_environment( $values ) );

		$this->assert_link( 'docs', 'wc4jp-pro.work', '/product/wcpdf-jp-v2/' );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Stores where Japanized Documents is not offered.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function stores_not_offered_docs() {
		return array(
			'without PDF Invoices & Packing Slips' => array( array( 'wcpdf_version' => null ) ),
			'parent 5.x'                           => array( array( 'wcpdf_version' => '5.16.6' ) ),
			'parent 7.x'                           => array( array( 'wcpdf_version' => '7.0.0' ) ),
			'parent with an empty version'         => array( array( 'wcpdf_version' => '' ) ),
			'WordPress before 7.0'                 => array( array( 'wp_7_0' => false ) ),
			'WooCommerce 9.x'                      => array( array( 'wc_version' => '9.9.1' ) ),
			'without the WooCommerce version'      => array( array( 'wc_version' => null ) ),
			'Japanized Documents V1 active'        => array( array( 'wcpdf_jp_v1' => true ) ),
			'Japanized Documents V2 active'        => array( array( 'wcpdf_jp_v2' => true ) ),
		);
	}

	/**
	 * Japanized Documents is not offered where V2 would not run or where V1 or
	 * V2 is active.
	 *
	 * @dataProvider stores_not_offered_docs
	 *
	 * @param array<string, mixed> $values Reads that differ from a store offered it.
	 */
	public function test_docs_is_not_suggested( array $values ) {
		$this->set_static( 'pro_active', true );
		$this->set_static( 'environment', $this->docs_environment( $values ) );

		$this->assertNull( $this->selected_key() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A store with a paid order in the last 30 days that no earlier item suits
	 * is offered the consultation (#354).
	 */
	public function test_consult_is_suggested_to_a_store_with_a_paid_order() {
		$this->set_static( 'pro_active', true );
		$this->set_static( 'environment', $this->environment() );

		$this->assertNull( $this->selected_key(), 'No paid order.' );

		$this->create_order( 'completed', 29 * DAY_IN_SECONDS );
		delete_transient( JP4WC_Recommendations::ORDERS_CACHE );
		$this->with_block_theme(
			function () {
				$this->assert_link( 'consult', 'shinobiashi.ai', '/services/development/' );
			}
		);
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * In a store that suits every item, closing one shows the next after the
	 * 30-day pause: pro, omotegae, ten, docs, consult, then nothing (#354).
	 */
	public function test_the_five_items_come_in_order() {
		$this->suit_every_item();
		$now = $this->now;

		foreach ( array( 'pro', 'omotegae', 'ten', 'docs', 'consult' ) as $key ) {
			$this->assertSame( $key, $this->selected_key( $now ) );
			$this->assertTrue( JP4WC_Recommendations::dismiss( $this->user_id, $key, $now ) );
			$now += 30 * DAY_IN_SECONDS;
		}
		$this->assertNull( $this->selected_key( $now ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * When an item stops suiting the store, the next one that suits shows.
	 */
	public function test_next_item_when_one_stops_suiting() {
		$this->suit_every_item();
		$this->assertSame( 'pro', $this->selected_key() );

		$this->set_static( 'pro_active', true );
		$this->assertSame( 'omotegae', $this->selected_key() );

		$this->with_block_theme(
			function () {
				$this->assertSame( 'ten', $this->selected_key() );

				$this->set_static( 'environment', $this->docs_environment() );
				$this->assertSame( 'docs', $this->selected_key() );

				$this->set_static( 'environment', $this->docs_environment( array( 'wcpdf_jp_v2' => true ) ) );
				$this->assertSame( 'consult', $this->selected_key() );
			}
		);
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A read the tests do not replace is the real one: here the WooCommerce
	 * version.
	 */
	public function test_reads_not_replaced_are_real() {
		$this->set_static( 'pro_active', true );
		$values = $this->docs_environment();
		unset( $values['wc_version'] );
		$this->set_static( 'environment', $values );

		$this->assertSame( version_compare( WC_VERSION, '10.0', '>=' ) ? 'docs' : null, $this->selected_key() );
	}

	/**
	 * Without the other plugins, as in PHPUnit, nothing reads as active; the
	 * versions are the real ones.
	 */
	public function test_real_reads_without_the_other_plugins() {
		$read = static function ( $name ) {
			return ( new ReflectionMethod( 'JP4WC_Recommendations', 'environment' ) )->invoke( null, $name );
		};

		$this->assertFalse( class_exists( 'WC_Subscriptions', false ) );
		$this->assertFalse( $read( 'subscriptions' ) );
		$this->assertFalse( $read( 'ten' ) );
		$this->assertNull( $read( 'wcpdf_version' ) );
		$this->assertFalse( $read( 'wcpdf_jp_v1' ) );
		$this->assertFalse( $read( 'wcpdf_jp_v2' ) );
		$this->assertSame( is_wp_version_compatible( '7.0' ), $read( 'wp_7_0' ) );
		$this->assertSame( WC_VERSION, $read( 'wc_version' ) );
		$this->assertNull( $read( 'unknown' ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Each read looks at the names the other plugins define, as checked in
	 * their code (saai-ten4wc 1.0.0, wcpdf-jp-v1 1.1.0, wcpdf-jp-v2 2.0.0, PDF
	 * Invoices & Packing Slips 6.0.1, WooCommerce Subscriptions 9.4.1).
	 *
	 * PHPUnit has none of these plugins, and a constant defined in a test
	 * lasts for the whole run, so the reads are pinned in the source: a
	 * misspelt name would read as inactive and the tests above would pass.
	 */
	public function test_reads_use_the_names_the_plugins_define() {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-recommendations.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file.

		$reads = array(
			'subscriptions' => "class_exists( 'WC_Subscriptions', false );",
			'ten'           => "defined( 'SAAI_TEN4WC_VERSION' );",
			'wcpdf_version' => "class_exists( 'WPO_WCPDF', false ) && defined( 'WPO_WCPDF_VERSION' ) ? (string) constant( 'WPO_WCPDF_VERSION' ) : null;",
			'wcpdf_jp_v1'   => "defined( 'WCPDF_JP_V1\\VERSION' );",
			'wcpdf_jp_v2'   => "defined( 'WCPDF_JP_V2\\VERSION' );",
			'wp_7_0'        => "is_wp_version_compatible( '7.0' );",
			'wc_version'    => "defined( 'WC_VERSION' ) ? (string) WC_VERSION : null;",
		);
		foreach ( $reads as $name => $read ) {
			$this->assertMatchesRegularExpression(
				'/case \'' . preg_quote( $name, '/' ) . '\':\s*return ' . preg_quote( $read, '/' ) . '/',
				$source,
				$name
			);
		}
	}

	/**
	 * Orders that do not count as paid in the last 30 days, in either order storage.
	 *
	 * @return array<string, array{0: string|null, 1: int, 2: string}>
	 */
	public function orders_that_do_not_count() {
		$orders = array(
			'no order'                => array( null, 0 ),
			'pending'                 => array( 'pending', 0 ),
			'on hold'                 => array( 'on-hold', 0 ),
			'cancelled'               => array( 'cancelled', 0 ),
			'completed 31 days ago'   => array( 'completed', 31 * DAY_IN_SECONDS ),
			'processing 31 days ago'  => array( 'processing', 31 * DAY_IN_SECONDS ),
			'refunded'                => array( 'refunded', 0 ),
			'failed'                  => array( 'failed', 0 ),
			'checkout draft (Blocks)' => array( 'checkout-draft', 0 ),
		);
		$cases  = array();
		foreach ( $this->storage_provider() as $storage => $hpos ) {
			foreach ( $orders as $name => $order ) {
				$cases[ $name . ', ' . $storage ] = array_merge( $order, $hpos );
			}
		}
		return $cases;
	}

	/**
	 * A store without a processing or completed order in the last 30 days is not offered omotegae.
	 *
	 * @dataProvider orders_that_do_not_count
	 *
	 * @param string|null $status Status of the order, null for none.
	 * @param int         $age    Seconds since the order was created.
	 * @param string      $hpos   Value of woocommerce_custom_orders_table_enabled.
	 */
	public function test_store_without_recent_paid_order_is_not_offered_omotegae( $status, $age, $hpos ) {
		$this->use_order_storage( $hpos );
		$this->set_static( 'pro_active', true );
		if ( null !== $status ) {
			$this->create_order( $status, $age );
		}

		$this->assertFalse( JP4WC_Recommendations::has_paid_orders_in_last_30_days() );
		$this->assertNull( $this->selected_key() );
	}

	/**
	 * A completed order of 29 days ago counts, in either order storage.
	 *
	 * @dataProvider storage_provider
	 *
	 * @param string $hpos Value of woocommerce_custom_orders_table_enabled.
	 */
	public function test_completed_order_of_29_days_ago_counts( $hpos ) {
		$this->use_order_storage( $hpos );
		$this->create_order( 'completed', 29 * DAY_IN_SECONDS );

		$this->assertTrue( JP4WC_Recommendations::has_paid_orders_in_last_30_days() );
	}

	/**
	 * The order check is kept for an hour, a "no" included.
	 */
	public function test_order_check_is_cached() {
		$this->assertFalse( JP4WC_Recommendations::has_paid_orders_in_last_30_days() );
		$this->assertSame( '0', get_transient( JP4WC_Recommendations::ORDERS_CACHE ) );

		$this->create_order( 'processing' );
		$this->assertFalse( JP4WC_Recommendations::has_paid_orders_in_last_30_days() );

		delete_transient( JP4WC_Recommendations::ORDERS_CACHE );
		$this->assertTrue( JP4WC_Recommendations::has_paid_orders_in_last_30_days() );
		$this->assertSame( '1', get_transient( JP4WC_Recommendations::ORDERS_CACHE ) );
	}

	/**
	 * Nothing shows to a user whose admin is not in Japanese.
	 */
	public function test_nothing_for_another_locale() {
		foreach ( array( 'en_US', 'ja_JP', '' ) as $locale ) {
			update_user_meta( $this->user_id, 'locale', $locale );
			$this->assertNull( $this->selected_key(), $locale );
		}
	}

	/**
	 * Nothing shows to a user who cannot manage WooCommerce.
	 */
	public function test_nothing_without_manage_woocommerce() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $editor, 'locale', 'ja' );

		$this->assertNull( JP4WC_Recommendations::select( $editor, $this->now ) );
		$this->assertNull( JP4WC_Recommendations::select( 0, $this->now ) );
	}

	/**
	 * Nothing shows when the store turned recommendations off.
	 */
	public function test_nothing_when_turned_off() {
		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		$this->assertNull( $this->selected_key() );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '' );
		$this->assertSame( 'pro', $this->selected_key() );
	}

	/**
	 * The Security tab may show both of its lines to a store manager whose
	 * admin is in Japanese, and the PRO one only while JP4WC PRO is inactive (#352).
	 */
	public function test_security_tab_lines_for_a_japanese_store_manager() {
		$both = array(
			'pro'      => true,
			'security' => true,
		);
		$this->assertSame( $both, JP4WC_Recommendations::security_tab( $this->user_id ) );

		$this->set_static( 'pro_active', true );
		$this->assertSame(
			array(
				'pro'      => false,
				'security' => true,
			),
			JP4WC_Recommendations::security_tab( $this->user_id )
		);
	}

	/**
	 * Unlike the box, the lines of the Security tab do not wait after the
	 * install or after the user closed a suggestion.
	 */
	public function test_security_tab_lines_do_not_wait() {
		update_option( JP4WC_Recommendations::INSTALLED_AT_OPTION, $this->now, false );
		$this->assertTrue( JP4WC_Recommendations::dismiss( $this->user_id, 'pro', $this->now ) );
		$this->assertNull( $this->selected_key(), 'The box waits.' );

		$this->assertSame(
			array(
				'pro'      => true,
				'security' => true,
			),
			JP4WC_Recommendations::security_tab( $this->user_id )
		);
	}

	/**
	 * The Security tab shows no line to another locale, without the
	 * capability, or when the store turned recommendations off.
	 */
	public function test_security_tab_lines_follow_the_conditions_of_the_box() {
		$none = array(
			'pro'      => false,
			'security' => false,
		);

		foreach ( array( 'en_US', 'ja_JP', '' ) as $locale ) {
			update_user_meta( $this->user_id, 'locale', $locale );
			$this->assertSame( $none, JP4WC_Recommendations::security_tab( $this->user_id ), $locale );
		}
		update_user_meta( $this->user_id, 'locale', 'ja' );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $editor, 'locale', 'ja' );
		$this->assertSame( $none, JP4WC_Recommendations::security_tab( $editor ) );
		$this->assertSame( $none, JP4WC_Recommendations::security_tab( 0 ) );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		$this->assertSame( $none, JP4WC_Recommendations::security_tab( $this->user_id ) );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '' );
		$this->assertTrue( JP4WC_Recommendations::security_tab( $this->user_id )['security'] );
		$this->assertSame( array(), $this->requests, 'Nothing is sent.' );
	}

	/**
	 * Turns off every setting the lines of the General, Shipment and Payment tabs read.
	 */
	private function turn_off_tab_features() {
		delete_option( 'woocommerce_cod_settings' );
		delete_option( 'woocommerce_cod2_settings' );
		delete_option( 'wc4jp-cod2' );
		delete_option( 'wc4jp-delivery-date' );
		delete_option( 'wc4jp-delivery-time-zone' );
	}

	/**
	 * Builds the answer for the tab lines.
	 *
	 * @param bool $general  General tab.
	 * @param bool $shipment Shipment tab.
	 * @param bool $payment  Payment tab.
	 * @return array{general: bool, shipment: bool, payment: bool}
	 */
	private function tabs( $general, $shipment, $payment ) {
		return array(
			'general'  => $general,
			'shipment' => $shipment,
			'payment'  => $payment,
		);
	}

	/**
	 * The Payment tab line shows while cash on delivery is enabled: WooCommerce's
	 * COD, or COD for Subscriptions with both its module and its own "Enable" (#353).
	 */
	public function test_payment_tab_line_follows_cash_on_delivery() {
		$this->turn_off_tab_features();
		$this->assertSame( $this->tabs( true, false, false ), JP4WC_Recommendations::settings_tabs( $this->user_id ) );

		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'no' ) );
		$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'COD disabled.' );
		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		$this->assertTrue( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'COD enabled.' );
		// A malformed value is read through a filter: writing it would run
		// WooCommerce's own listener on the option, which wants an array once
		// the gateways are loaded.
		$malformed = static function () {
			return 'yes';
		};
		add_filter( 'pre_option_woocommerce_cod_settings', $malformed );
		try {
			$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'Malformed COD settings.' );
		} finally {
			remove_filter( 'pre_option_woocommerce_cod_settings', $malformed );
		}

		delete_option( 'woocommerce_cod_settings' );
		update_option( 'woocommerce_cod2_settings', array( 'enabled' => 'yes' ) );
		$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'COD2 enabled without its module.' );
		update_option( 'wc4jp-cod2', '1' );
		$this->assertTrue( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'COD2 module and gateway enabled.' );
		update_option( 'woocommerce_cod2_settings', array( 'enabled' => 'no' ) );
		$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'COD2 module on, gateway disabled.' );
		delete_option( 'woocommerce_cod2_settings' );
		$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'], 'COD2 module on, gateway never saved.' );

		$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['shipment'] );
		$this->assertSame( array(), $this->requests, 'Nothing is sent.' );
	}

	/**
	 * The Shipment tab line shows while the delivery date or the delivery time zone is on (#353).
	 */
	public function test_shipment_tab_line_follows_the_delivery_settings() {
		$this->turn_off_tab_features();
		update_option( 'wc4jp-delivery-date', '' );
		update_option( 'wc4jp-delivery-time-zone', '' );
		$this->assertFalse( JP4WC_Recommendations::settings_tabs( $this->user_id )['shipment'] );

		update_option( 'wc4jp-delivery-date', '1' );
		$this->assertSame( $this->tabs( true, true, false ), JP4WC_Recommendations::settings_tabs( $this->user_id ), 'Delivery date.' );

		update_option( 'wc4jp-delivery-date', '' );
		update_option( 'wc4jp-delivery-time-zone', '1' );
		$this->assertTrue( JP4WC_Recommendations::settings_tabs( $this->user_id )['shipment'], 'Delivery time zone.' );

		update_option( 'wc4jp-delivery-date', '1' );
		$this->assertTrue( JP4WC_Recommendations::settings_tabs( $this->user_id )['shipment'], 'Both, still one line.' );
	}

	/**
	 * A store with JP4WC PRO active sees none of the tab lines, the General
	 * tab's postal code notice included (#353).
	 */
	public function test_tab_lines_hide_when_pro_is_active() {
		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		update_option( 'wc4jp-delivery-date', '1' );
		$this->assertSame( $this->tabs( true, true, true ), JP4WC_Recommendations::settings_tabs( $this->user_id ) );

		$this->set_static( 'pro_active', true );
		$this->assertSame( $this->tabs( false, false, false ), JP4WC_Recommendations::settings_tabs( $this->user_id ) );
	}

	/**
	 * The Shipment and Payment lines follow the conditions of the Security tab
	 * lines; the General tab's notice, which also explains a limit of this
	 * plugin, stays for another locale, without the capability and when
	 * recommendations are off (#353).
	 */
	public function test_tab_lines_follow_the_conditions_of_the_security_tab() {
		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		update_option( 'wc4jp-delivery-time-zone', '1' );
		$general_only = $this->tabs( true, false, false );

		foreach ( array( 'en_US', 'ja_JP', '' ) as $locale ) {
			update_user_meta( $this->user_id, 'locale', $locale );
			$this->assertSame( $general_only, JP4WC_Recommendations::settings_tabs( $this->user_id ), $locale );
		}
		update_user_meta( $this->user_id, 'locale', 'ja' );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $editor, 'locale', 'ja' );
		$this->assertSame( $general_only, JP4WC_Recommendations::settings_tabs( $editor ) );
		$this->assertSame( $general_only, JP4WC_Recommendations::settings_tabs( 0 ) );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		$this->assertSame( $general_only, JP4WC_Recommendations::settings_tabs( $this->user_id ) );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '' );
		$this->assertSame( $this->tabs( true, true, true ), JP4WC_Recommendations::settings_tabs( $this->user_id ) );
		$this->assertSame( array(), $this->requests, 'Nothing is sent.' );
	}

	/**
	 * Unlike the box, the tab lines do not wait after the install or after the
	 * user closed a suggestion (#353).
	 */
	public function test_tab_lines_do_not_wait() {
		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( JP4WC_Recommendations::INSTALLED_AT_OPTION, $this->now, false );
		$this->assertTrue( JP4WC_Recommendations::dismiss( $this->user_id, 'pro', $this->now ) );
		$this->assertNull( $this->selected_key(), 'The box waits.' );

		$this->assertSame( $this->tabs( true, true, true ), JP4WC_Recommendations::settings_tabs( $this->user_id ) );
	}

	/**
	 * Whether cash on delivery is enabled is read from the settings: the
	 * payment gateways are not loaded (WC()->payment_gateways can be null).
	 */
	public function test_tab_lines_do_not_load_the_payment_gateways() {
		update_option( 'wc4jp-cod2', '1' );
		update_option( 'woocommerce_cod2_settings', array( 'enabled' => 'yes' ) );

		$gateways = new ReflectionProperty( 'WC_Payment_Gateways', '_instance' );
		$paypal   = property_exists( 'WC_Gateway_Paypal', 'instance' ) ? new ReflectionProperty( 'WC_Gateway_Paypal', 'instance' ) : null;
		$saved    = $gateways->getValue();
		$saved_pp = $paypal ? $paypal->getValue() : null;
		$gateways->setValue( null, null );
		try {
			$this->assertTrue( JP4WC_Recommendations::settings_tabs( $this->user_id )['payment'] );
			$this->assertNull( $gateways->getValue(), 'The gateway list was not loaded.' );
		} finally {
			$gateways->setValue( null, $saved );
			if ( $paypal ) {
				$paypal->setValue( null, $saved_pp );
			}
		}
	}

	/**
	 * GET /jp4wc/v1/recommendations/tabs gives the three lines to a store
	 * manager, and only to one.
	 */
	public function test_rest_get_tabs() {
		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		update_option( 'wc4jp-delivery-date', '' );
		update_option( 'wc4jp-delivery-time-zone', '' );

		$response = $this->dispatch( 'GET', '/jp4wc/v1/recommendations/tabs' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $this->tabs( true, false, true ), $response->get_data() );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		$this->assertSame( $this->tabs( true, false, false ), $this->dispatch( 'GET', '/jp4wc/v1/recommendations/tabs' )->get_data() );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertSame( 403, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/recommendations/tabs' ) )->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Nothing shows during the first 7 days after the first install.
	 */
	public function test_waits_7_days_after_the_first_install() {
		update_option( JP4WC_Recommendations::INSTALLED_AT_OPTION, $this->now - 7 * DAY_IN_SECONDS + 1, false );
		$this->assertNull( $this->selected_key() );

		update_option( JP4WC_Recommendations::INSTALLED_AT_OPTION, $this->now - 7 * DAY_IN_SECONDS, false );
		$this->assertSame( 'pro', $this->selected_key() );
	}

	/**
	 * A site without the install time was installed before 3.3.0 and has waited.
	 */
	public function test_site_without_install_time_has_waited() {
		delete_option( JP4WC_Recommendations::INSTALLED_AT_OPTION );

		$this->assertSame( 'pro', $this->selected_key() );
	}

	/**
	 * The first install stores the time it ran, without autoloading it.
	 */
	public function test_first_install_records_its_time() {
		delete_option( 'jp4wc_version' );
		delete_option( JP4WC_Recommendations::INSTALLED_AT_OPTION );
		$installed = did_action( 'jp4wc_installed' );
		$before    = time();

		JP4WC_Install::check_version();

		$this->assertSame( $installed + 1, did_action( 'jp4wc_installed' ) );
		$installed_at = get_option( JP4WC_Recommendations::INSTALLED_AT_OPTION );
		$this->assertGreaterThanOrEqual( $before, $installed_at );
		$this->assertLessThanOrEqual( time(), $installed_at );
		$this->assertNull( JP4WC_Recommendations::select( $this->user_id, time() ) );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", JP4WC_Recommendations::INSTALLED_AT_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The autoload flag has no API.
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}

	/**
	 * An update stores no install time, so the store does not wait.
	 */
	public function test_update_stores_no_install_time() {
		update_option( 'jp4wc_version', '3.2.0' );
		delete_option( JP4WC_Recommendations::INSTALLED_AT_OPTION );
		$updated = did_action( 'jp4wc_updated' );

		JP4WC_Install::check_version();

		$this->assertSame( $updated + 1, did_action( 'jp4wc_updated' ) );
		$this->assertFalse( get_option( JP4WC_Recommendations::INSTALLED_AT_OPTION ) );
		$this->assertSame( 'pro', $this->selected_key() );
	}

	/**
	 * A closed item never comes back, and nothing shows for 30 days after it was closed.
	 */
	public function test_closed_item_never_comes_back_and_the_next_waits_30_days() {
		$this->create_order( 'processing' );
		$this->assertSame( 'pro', $this->selected_key() );

		$this->assertTrue( JP4WC_Recommendations::dismiss( $this->user_id, 'pro', $this->now ) );

		$this->assertNull( $this->selected_key() );
		$this->assertNull( $this->selected_key( $this->now + 30 * DAY_IN_SECONDS - 1 ) );
		$this->assertSame( 'omotegae', $this->selected_key( $this->now + 30 * DAY_IN_SECONDS ) );
		$this->assertSame( 'omotegae', $this->selected_key( $this->now + 3 * YEAR_IN_SECONDS ) );
	}

	/**
	 * Closing an item is per user.
	 */
	public function test_closing_is_per_user() {
		JP4WC_Recommendations::dismiss( $this->user_id, 'pro', $this->now - YEAR_IN_SECONDS );

		$other = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $other )->add_cap( 'manage_woocommerce' );
		update_user_meta( $other, 'locale', 'ja' );

		$this->assertNull( $this->selected_key() );
		$this->assertSame( 'pro', JP4WC_Recommendations::select( $other, $this->now )['key'] );
	}

	/**
	 * Only the key of a bundled item can be closed.
	 */
	public function test_dismiss_takes_only_a_bundled_key() {
		foreach ( array( 'unknown', 'PRO', '', array( 'pro' ), 1, null ) as $key ) {
			$this->assertFalse( JP4WC_Recommendations::dismiss( $this->user_id, $key, $this->now ) );
		}
		$this->assertSame( '', get_user_meta( $this->user_id, JP4WC_Recommendations::DISMISSED_META, true ) );
		$this->assertSame( 'pro', $this->selected_key() );
	}

	/**
	 * A stored value that is not a list of times is ignored.
	 */
	public function test_malformed_closed_items_are_ignored() {
		update_user_meta(
			$this->user_id,
			JP4WC_Recommendations::DISMISSED_META,
			array(
				'pro'      => 'yesterday',
				'omotegae' => array( 1 ),
			)
		);

		$this->assertSame( 'pro', $this->selected_key() );
	}

	/**
	 * An item with a period shows from its first day to its last day, in the
	 * site's time zone.
	 */
	public function test_period_of_an_item() {
		update_option( 'timezone_string', 'Asia/Tokyo' );
		$this->set_static(
			'items',
			array(
				array(
					'key'       => 'campaign',
					'url'       => 'https://wc4jp-pro.work/campaign/',
					'start'     => '2026-12-01',
					'end'       => '2026-12-24',
					'condition' => '__return_true',
				),
			)
		);
		$at = static function ( $time ) {
			return ( new DateTimeImmutable( $time, new DateTimeZone( 'Asia/Tokyo' ) ) )->getTimestamp();
		};

		$this->assertNull( $this->selected_key( $at( '2026-11-30 23:59:59' ) ) );
		$this->assertSame( 'campaign', $this->selected_key( $at( '2026-12-01 00:00:00' ) ) );
		$this->assertSame( 'campaign', $this->selected_key( $at( '2026-12-24 23:59:59' ) ) );
		$this->assertNull( $this->selected_key( $at( '2026-12-25 00:00:00' ) ) );
	}

	/**
	 * An item whose date is not a valid Y-m-d is not shown.
	 */
	public function test_item_with_invalid_date_is_not_shown() {
		foreach ( array( '2026-02-30', '2026/12/01', 'next week', '20261201' ) as $date ) {
			$this->set_static(
				'items',
				array(
					array(
						'key'       => 'campaign',
						'url'       => 'https://wc4jp-pro.work/campaign/',
						'start'     => $date,
						'condition' => '__return_true',
					),
				)
			);
			$this->assertNull( $this->selected_key(), $date );
		}
	}

	/**
	 * Only a store manager can read the recommendation or close it.
	 */
	public function test_rest_routes_require_manage_woocommerce() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$get = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/recommendations' ) );
		$this->assertSame( 403, $get->get_status() );

		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/recommendations/dismiss' );
		$request->set_body_params( array( 'key' => 'pro' ) );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertSame( '', get_user_meta( $editor, JP4WC_Recommendations::DISMISSED_META, true ) );

		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		$this->assertSame( 200, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/recommendations' ) )->get_status() );
	}

	/**
	 * GET gives the key and the link of the item, and nothing else.
	 */
	public function test_rest_get_gives_the_item() {
		$response = $this->dispatch( 'GET', '/jp4wc/v1/recommendations' );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 'recommendation' ), array_keys( $data ) );
		$this->assertSame( array( 'key', 'url' ), array_keys( $data['recommendation'] ) );
		$this->assertSame( 'pro', $data['recommendation']['key'] );

		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		$this->assertSame( array( 'recommendation' => null ), $this->dispatch( 'GET', '/jp4wc/v1/recommendations' )->get_data() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * POST dismiss closes the item and answers with what shows next: nothing for 30 days.
	 */
	public function test_rest_dismiss_closes_the_item() {
		$this->create_order( 'processing' );
		$response = $this->dispatch( 'POST', '/jp4wc/v1/recommendations/dismiss', array( 'key' => 'pro' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'recommendation' => null ), $response->get_data() );
		$dismissed = get_user_meta( $this->user_id, JP4WC_Recommendations::DISMISSED_META, true );
		$this->assertSame( array( 'pro' ), array_keys( $dismissed ) );
		$this->assertGreaterThanOrEqual( $this->now, $dismissed['pro'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * POST dismiss takes the keys of the items added in 3.4.0.
	 */
	public function test_rest_dismiss_takes_the_new_keys() {
		$this->assertSame( array( 'pro', 'omotegae', 'ten', 'docs', 'consult' ), JP4WC_Recommendations::keys() );

		foreach ( array( 'ten', 'docs', 'consult' ) as $key ) {
			$response = $this->dispatch( 'POST', '/jp4wc/v1/recommendations/dismiss', array( 'key' => $key ) );
			$this->assertSame( 200, $response->get_status(), $key );
		}
		$this->assertSame( array( 'ten', 'docs', 'consult' ), array_keys( get_user_meta( $this->user_id, JP4WC_Recommendations::DISMISSED_META, true ) ) );
	}

	/**
	 * POST dismiss refuses a key that is not bundled.
	 */
	public function test_rest_dismiss_refuses_an_unknown_key() {
		foreach ( array( array( 'key' => 'unknown' ), array( 'key' => array( 'pro' ) ), array() ) as $params ) {
			$response = $this->dispatch( 'POST', '/jp4wc/v1/recommendations/dismiss', $params );
			$this->assertSame( 400, $response->get_status(), wp_json_encode( $params ) );
		}
		$this->assertSame( '', get_user_meta( $this->user_id, JP4WC_Recommendations::DISMISSED_META, true ) );
	}

	/**
	 * The setting is saved from the settings screen as on ('1') or off ('').
	 */
	public function test_setting_is_saved_as_a_checkbox() {
		$api = new JP4WC_Settings_API();
		foreach ( array(
			array( '1', '1' ),
			array( true, '1' ),
			array( 'yes', '' ),
			array( '', '' ),
		) as $case ) {
			list( $value, $saved ) = $case;
			$request               = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
			$request->set_body_params( array( 'hide-recommendations' => $value ) );
			$reported = $api->update_settings( $request )->get_data();

			$this->assertSame( $saved, get_option( JP4WC_Recommendations::HIDE_OPTION ), wp_json_encode( $value ) );
			$this->assertSame( $saved, $reported['hide-recommendations'] );
		}
	}

	/**
	 * Deleting the plugin removes the setting, the install time, the cached
	 * order check and every user's closed items.
	 */
	public function test_uninstall_removes_everything() {
		update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
		JP4WC_Recommendations::has_paid_orders_in_last_30_days();
		JP4WC_Recommendations::dismiss( $this->user_id, 'pro', $this->now );
		$other = self::factory()->user->create();
		update_user_meta( $other, JP4WC_Recommendations::DISMISSED_META, array( 'omotegae' => $this->now ) );

		JP4WC_Recommendations::uninstall();

		$this->assertFalse( get_option( JP4WC_Recommendations::HIDE_OPTION ) );
		$this->assertFalse( get_option( JP4WC_Recommendations::INSTALLED_AT_OPTION ) );
		$this->assertFalse( get_transient( JP4WC_Recommendations::ORDERS_CACHE ) );
		$this->assertSame( '', get_user_meta( $this->user_id, JP4WC_Recommendations::DISMISSED_META, true ) );
		$this->assertSame( '', get_user_meta( $other, JP4WC_Recommendations::DISMISSED_META, true ) );
	}
}
