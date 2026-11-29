<?php
/**
 * Tests for the removal of the promotional admin notice and the PayPal notice.
 *
 * Until 3.2.1 JP4WC_Admin_Notices showed a promotional notice on every admin
 * page, with content it fetched from wc.artws.info without consent, and a
 * notice about the removal of PayPal that ended on 2026-02-28. 3.3.0 removes
 * both (issue #348) and keeps the class only to remove what they stored, on
 * every install and update and when the plugin is deleted.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Promotion_Notice_Removal_Test
 */
class JP4WC_Promotion_Notice_Removal_Test extends WP_UnitTestCase {

	/**
	 * Options the removed notices stored, written out rather than read from the class.
	 *
	 * @var string[]
	 */
	private $leftover_options = array(
		'jp4wc_hide_ecbuddy_notice',
		'jp4wc_hide_paypal_deprecation_notice',
		'jp4wc_hide_security_check_notice',
		'jp4wc_2025031pr_hide_notice',
		'jp4wc_202502pr_hide_notice',
		'jp4wc_pr_hide_notice',
		'jp4wc_show_pr_notice',
	);

	/**
	 * Transient that cached the fetched promotional content.
	 */
	const LEFTOVER_TRANSIENT = 'jp4wc_promotion_content_raw';

	/**
	 * URLs requested through the WP HTTP API during a test.
	 *
	 * @var string[]
	 */
	private $requested_urls = array();

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'JP4WC_Admin_Notices' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-admin-notices.php';
		}
		if ( ! class_exists( 'JP4WC_Install' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-jp4wc-install.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Admin_Notices' ) );
		$this->assertTrue( class_exists( 'JP4WC_Install' ) );

		// An update runs on an admin request, where get_plugins() and get_dropins() are loaded.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$this->requested_urls = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );

		delete_transient( 'jp4wc_installing' );
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		foreach ( $this->leftover_options as $option ) {
			delete_option( $option );
		}
		delete_transient( self::LEFTOVER_TRANSIENT );
		delete_transient( 'jp4wc_has_orders_in_last_5_days' );
		update_option( 'jp4wc_version', JP4WC_VERSION );
		$GLOBALS['current_screen'] = null;
		parent::tearDown();
	}

	/**
	 * Short-circuit every HTTP request and record its URL.
	 *
	 * @param false|array|WP_Error $preempt     Whether to preempt the request.
	 * @param array                $parsed_args Request arguments.
	 * @param string               $url         Request URL.
	 * @return array Mocked HTTP response.
	 */
	public function record_request( $preempt, $parsed_args, $url ) {
		$this->requested_urls[] = $url;

		return array(
			'headers'  => array(),
			'body'     => '[]',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Stores every option and the transient the removed notices left behind.
	 */
	private function store_leftovers() {
		foreach ( $this->leftover_options as $option ) {
			update_option( $option, '1' );
			$this->assertSame( '1', get_option( $option ), $option . ' must be stored before the clean-up.' );
		}
		set_transient( self::LEFTOVER_TRANSIENT, array( array( 'key' => 'ecbuddy' ) ), HOUR_IN_SECONDS );
		$this->assertNotFalse( get_transient( self::LEFTOVER_TRANSIENT ), 'The transient must be stored before the clean-up.' );
	}

	/**
	 * Asserts that every option and the transient are gone.
	 */
	private function assert_leftovers_removed() {
		foreach ( $this->leftover_options as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_transient( self::LEFTOVER_TRANSIENT ) );
	}

	/**
	 * No hook runs a callback of the class: no notice, no dismissal handler, no AJAX action.
	 */
	public function test_no_hook_runs_a_callback_of_the_class() {
		global $wp_filter;

		$found = array();
		foreach ( $wp_filter as $hook_name => $hook ) {
			foreach ( $hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'];
					if ( is_array( $function ) ) {
						$owner = is_object( $function[0] ) ? get_class( $function[0] ) : $function[0];
						if ( 'JP4WC_Admin_Notices' === $owner ) {
							$found[] = $hook_name . ' => ' . $function[1];
						}
					} elseif ( is_string( $function ) && 0 === strpos( $function, 'JP4WC_Admin_Notices::' ) ) {
						$found[] = $hook_name . ' => ' . $function;
					}
				}
			}
		}

		$this->assertSame( array(), $found );
	}

	/**
	 * An admin page fetches nothing from wc.artws.info and prints neither notice.
	 *
	 * The removed code fetched the content for a user who can manage WooCommerce
	 * on a store with an order in the last 5 days.
	 */
	public function test_admin_notices_fetch_nothing_and_print_no_promotion() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		set_transient( 'jp4wc_has_orders_in_last_5_days', '1', HOUR_IN_SECONDS );
		// WooCommerce's own notices read the current screen.
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'dashboard' );

		ob_start();
		do_action( 'admin_notices' );
		$output = ob_get_clean();

		$promotion_requests = array_filter(
			$this->requested_urls,
			static function ( $url ) {
				return false !== strpos( $url, 'jp4wc-promotion-notices.json' );
			}
		);
		$this->assertSame( array(), array_values( $promotion_requests ) );
		$this->assertStringNotContainsString( 'jp4wc-promotion-notice', $output );
		$this->assertStringNotContainsString( 'jp4wc-paypal-deprecation-notice', $output );
	}

	/**
	 * An update from an earlier version removes every option and the transient.
	 */
	public function test_update_removes_the_leftovers() {
		$this->store_leftovers();
		update_option( 'jp4wc_version', '3.2.0' );
		$updates = did_action( 'jp4wc_updated' );

		JP4WC_Install::check_version();

		$this->assertSame( $updates + 1, did_action( 'jp4wc_updated' ), 'The update must have run.' );
		$this->assert_leftovers_removed();
	}

	/**
	 * Deleting the plugin removes every option and the transient.
	 */
	public function test_uninstall_removes_the_leftovers() {
		$this->store_leftovers();

		JP4WC_Admin_Notices::uninstall();

		$this->assert_leftovers_removed();
	}
}
