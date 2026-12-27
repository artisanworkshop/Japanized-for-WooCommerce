<?php
/**
 * Tests for the redirect to the Paidy wizard (issue #350).
 *
 * Until 3.2.1 `paidy_do_activation_redirect` was set on activation, on
 * deactivation and on every install and update, and stayed until the store
 * had an order in the last 5 days with Paidy off, so the wizard could open
 * days after an update. Since 3.3.0 only the first install sets it, and the
 * first admin page a store manager opens removes it, whether it opens the
 * wizard or not.
 *
 * @package Japanized_For_WooCommerce
 */

use Automattic\Jetpack\Constants;

/**
 * JP4WC_Paidy_Wizard_Redirect_Test
 */
class JP4WC_Paidy_Wizard_Redirect_Test extends WP_UnitTestCase {

	/**
	 * The flag, written out rather than read from the code.
	 */
	const FLAG = 'paidy_do_activation_redirect';

	/**
	 * Transient of jp4wc_has_orders_in_last_5_days().
	 */
	const ORDERS_CACHE = 'jp4wc_has_orders_in_last_5_days';

	/**
	 * URLs requested over HTTP during a test.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * $_SERVER['REQUEST_METHOD'] before the test, null when it was not set.
	 *
	 * @var string|null
	 */
	private $request_method;

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! class_exists( 'JP4WC_Install' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-jp4wc-install.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Install' ) );
		$this->assertTrue( function_exists( 'paidy_redirect_to_wizard' ) );
		$this->assertTrue( class_exists( 'WC_Gateway_Paidy' ) );
		// The function reads WP_CLI through it, so a test can set WP-CLI (#417).
		$this->assertTrue( class_exists( 'Automattic\Jetpack\Constants' ) );

		// An update runs on an admin request, where get_plugins() and get_dropins() are loaded.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
		// Paused by default (#454); test-paidy-application-paused.php covers the pause.
		add_filter( 'wc4jp_paidy_application_enabled', '__return_true' );
		delete_transient( 'jp4wc_installing' );
		delete_option( self::FLAG );
		delete_option( 'woocommerce_paidy_settings' );
		delete_transient( self::ORDERS_CACHE );
		// An admin page a browser opens.
		$this->request_method      = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Kept to restore it.
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		Constants::clear_single_constant( 'WP_CLI' );
		delete_transient( self::ORDERS_CACHE );
		if ( null === $this->request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->request_method;
		}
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
	 * Logs in a user who can manage WooCommerce.
	 */
	private function log_in_store_manager() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
	}

	/**
	 * Makes the redirect due: Paidy off and an order in the last 5 days.
	 */
	private function make_redirect_due() {
		update_option( 'woocommerce_paidy_settings', array( 'enabled' => 'no' ) );
		set_transient( self::ORDERS_CACHE, '1', HOUR_IN_SECONDS );
	}

	/**
	 * Calls paidy_redirect_to_wizard() and returns where it redirected, or null when it returned.
	 *
	 * The wp_redirect filter throws, so exit is never reached. The hooks the
	 * exception left are taken off the stack of running hooks again.
	 *
	 * @return string|null
	 * @throws RuntimeException An exception the function threw for another reason.
	 */
	private function redirect_to_wizard() {
		global $wp_current_filter;
		$running = $wp_current_filter;
		$throw   = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The test's own marker, never printed.
		};
		add_filter( 'wp_redirect', $throw );
		try {
			paidy_redirect_to_wizard();
			return null;
		} catch ( RuntimeException $e ) {
			if ( 0 !== strpos( $e->getMessage(), 'redirect:' ) ) {
				throw $e;
			}
			return substr( $e->getMessage(), strlen( 'redirect:' ) );
		} finally {
			remove_filter( 'wp_redirect', $throw );
			$wp_current_filter = $running; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Undoes what the exception left.
		}
	}

	/**
	 * The first install sets the flag.
	 */
	public function test_first_install_sets_the_flag() {
		delete_option( 'jp4wc_version' );
		$installs = did_action( 'jp4wc_installed' );

		JP4WC_Install::check_version();

		$this->assertSame( $installs + 1, did_action( 'jp4wc_installed' ), 'The first install must have run.' );
		$this->assertNotFalse( get_option( self::FLAG, false ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * An update does not set the flag.
	 */
	public function test_update_does_not_set_the_flag() {
		update_option( 'jp4wc_version', '3.2.0' );
		$updates = did_action( 'jp4wc_updated' );

		JP4WC_Install::check_version();

		$this->assertSame( $updates + 1, did_action( 'jp4wc_updated' ), 'The update must have run.' );
		$this->assertFalse( get_option( self::FLAG, false ) );
	}

	/**
	 * An update removes the flag an earlier version set on its own update.
	 */
	public function test_update_removes_a_flag_left_by_an_earlier_version() {
		update_option( self::FLAG, true );
		update_option( 'jp4wc_version', '3.2.0' );
		$updates = did_action( 'jp4wc_updated' );

		JP4WC_Install::check_version();

		$this->assertSame( $updates + 1, did_action( 'jp4wc_updated' ), 'The update must have run.' );
		$this->assertFalse( get_option( self::FLAG, false ) );
	}

	/**
	 * Neither activation nor deactivation sets the flag.
	 */
	public function test_activation_and_deactivation_do_not_set_the_flag() {
		$main_file = dirname( JP4WC_PLUGIN_FILE ) . '/woocommerce-for-japan.php';
		$this->assertFileExists( $main_file );
		$this->assertNotFalse( has_action( 'deactivate_' . plugin_basename( $main_file ), 'jp4wc_on_deactivation' ), 'The hook name must be the one register_deactivation_hook() used.' );
		$this->assertFalse( has_action( 'activate_' . plugin_basename( $main_file ) ) );
		$this->assertFalse( function_exists( 'jp4wc_activation_redirect' ) );

		jp4wc_on_deactivation();

		$this->assertFalse( get_option( self::FLAG, false ) );
	}

	/**
	 * A store manager's admin page opens the wizard when it is due, and removes the flag.
	 */
	public function test_due_redirect_opens_the_wizard_once() {
		$this->log_in_store_manager();
		$this->make_redirect_due();
		update_option( self::FLAG, true );

		$location = $this->redirect_to_wizard();

		$this->assertSame( admin_url( 'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding' ), $location );
		$this->assertFalse( get_option( self::FLAG, false ) );
		$this->assertNull( $this->redirect_to_wizard(), 'The next admin page does not open the wizard.' );
	}

	/**
	 * The first check removes the flag when Paidy is on, so the wizard never opens later.
	 */
	public function test_check_removes_the_flag_when_paidy_is_on() {
		$this->log_in_store_manager();
		$this->make_redirect_due();
		update_option( 'woocommerce_paidy_settings', array( 'enabled' => 'yes' ) );
		update_option( self::FLAG, true );

		$this->assertNull( $this->redirect_to_wizard() );
		$this->assertFalse( get_option( self::FLAG, false ) );

		// Paidy turned off with orders: still no redirect.
		$this->make_redirect_due();
		$this->assertNull( $this->redirect_to_wizard() );
	}

	/**
	 * The first check removes the flag when the store had no order in the last 5 days.
	 */
	public function test_check_removes_the_flag_without_recent_orders() {
		$this->log_in_store_manager();
		$this->make_redirect_due();
		set_transient( self::ORDERS_CACHE, '0', HOUR_IN_SECONDS );
		update_option( self::FLAG, true );

		$this->assertNull( $this->redirect_to_wizard() );
		$this->assertFalse( get_option( self::FLAG, false ) );

		// An order later: still no redirect.
		set_transient( self::ORDERS_CACHE, '1', HOUR_IN_SECONDS );
		$this->assertNull( $this->redirect_to_wizard() );
	}

	/**
	 * Requests that are not an admin page a store manager opens keep the flag.
	 */
	public function test_other_requests_keep_the_flag() {
		$this->make_redirect_due();
		update_option( self::FLAG, true );

		// A visitor, a customer or another user without the capability.
		wp_set_current_user( 0 );
		$this->assertNull( $this->redirect_to_wizard() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNull( $this->redirect_to_wizard() );
		$this->assertNotFalse( get_option( self::FLAG, false ) );

		$this->log_in_store_manager();

		// A form post, whose work the redirect would drop: the plugins screen's bulk
		// actions after a bulk activation, a meta box save of the block editor.
		foreach ( array( 'POST', 'HEAD', '' ) as $method ) {
			$_SERVER['REQUEST_METHOD'] = $method;
			$this->assertNull( $this->redirect_to_wizard(), $method );
		}
		unset( $_SERVER['REQUEST_METHOD'] );
		$this->assertNull( $this->redirect_to_wizard() );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		// AJAX, a shopper's included.
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertNull( $this->redirect_to_wizard() );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		// admin-post.php.
		$pagenow            = $GLOBALS['pagenow'];
		$GLOBALS['pagenow'] = 'admin-post.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.
		try {
			$this->assertNull( $this->redirect_to_wizard() );
		} finally {
			$GLOBALS['pagenow'] = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the value.
		}

		// The page a bulk activation returns to.
		$_GET['activate-multi'] = 'true';
		try {
			$this->assertNull( $this->redirect_to_wizard() );
		} finally {
			unset( $_GET['activate-multi'] );
		}

		$this->assertNotFalse( get_option( self::FLAG, false ) );

		// The admin page a store manager opens next decides.
		$this->assertNotNull( $this->redirect_to_wizard() );
		$this->assertFalse( get_option( self::FLAG, false ) );
	}

	/**
	 * WP-CLI keeps the flag (#417).
	 *
	 * From 3.0, WP-CLI runs `wp plugin` and `wp theme` in the admin context,
	 * as an administrator's GET of an admin page: everything else here is
	 * what a browser sends. It cancels the redirect, and the exit after it
	 * ended the command unrun with status 0.
	 */
	public function test_wp_cli_keeps_the_flag() {
		$this->log_in_store_manager();
		$this->make_redirect_due();
		update_option( self::FLAG, true );

		Constants::set_constant( 'WP_CLI', true );
		$this->assertNull( $this->redirect_to_wizard() );
		$this->assertNotFalse( get_option( self::FLAG, false ) );

		// The admin page a store manager opens next decides.
		Constants::clear_single_constant( 'WP_CLI' );
		$this->assertSame( admin_url( 'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding' ), $this->redirect_to_wizard() );
		$this->assertFalse( get_option( self::FLAG, false ) );
	}
}
