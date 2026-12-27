<?php
/**
 * Tests for the pause of the Paidy application wizard (#454).
 *
 * The intermediary that takes the applications is not available, so since
 * 3.6.1 nothing is sent to it unless wc4jp_paidy_application_enabled returns
 * true. Each test sets the switch itself and checks the same store with the
 * switch on, so it cannot pass for another reason. Only
 * test_applications_are_paused_by_default() reads the default: it is the one
 * test to change when applications resume.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * WC_Paidy_Application_Paused_Test
 */
class WC_Paidy_Application_Paused_Test extends WP_UnitTestCase {

	/**
	 * Onboarding settings option saved by the wizard.
	 */
	const ONBOARDING_OPTION = 'woocommerce_paidy_on_boarding_settings';

	/**
	 * Application ID the mocked intermediary returns.
	 */
	const APPLICATION_ID = 'WC000000731';

	/**
	 * Class of the element with the gateway fields while they are not hidden.
	 */
	const SHOWN = 'class="paidy-application-paused"';

	/**
	 * What the filter answers.
	 *
	 * @var bool
	 */
	private $enabled = false;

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
	 * Set up a live store that has never applied, opened by its administrator.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once dirname( __DIR__, 2 ) . '/includes/gateways/paidy/class-wc-paidy-settings-controller.php';
		foreach ( array( 'WC_Gateway_Paidy', 'WC_Paidy_Admin_Wizard', 'WC_Paidy_Apply_Receiver', 'WC_Paidy_Settings_Controller', 'JP4WC_Paidy_Card' ) as $class_name ) {
			$this->assertTrue( class_exists( $class_name ), "$class_name should be loadable." );
		}
		$this->assertTrue( function_exists( 'jp4wc_is_paidy_application_enabled' ) );

		$this->enabled = false;
		add_filter( 'wc4jp_paidy_application_enabled', array( $this, 'application_enabled' ) );
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'mock_intermediary' ), 10, 3 );

		foreach ( array( self::ONBOARDING_OPTION, 'woocommerce_paidy_settings', 'paidy_site_hash', 'paidy_application_id', 'wc-paygent-paidy', WC_Paidy_Admin_Wizard::RESEND_OPTION, JP4WC_Paidy_Card::OPTION ) as $name ) {
			delete_option( $name );
		}
		update_option( 'woocommerce_currency', 'JPY' );
		wp_clear_scheduled_hook( WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$this->set_environment_type( 'production' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );

		// An admin page a browser opens.
		$this->request_method      = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Kept to restore it.
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		$this->set_environment_type( null );
		wp_clear_scheduled_hook( WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$this->forget_scripts();
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Back to the front end.
		if ( null === $this->request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->request_method;
		}
		unset( $_REQUEST['_wpnonce'], $_GET['section'], $_GET['path'] );
		parent::tearDown();
	}

	/**
	 * The switch, as the test set it.
	 *
	 * @return bool
	 */
	public function application_enabled() {
		return $this->enabled;
	}

	/**
	 * Answer every HTTP request as the intermediary does, recording it.
	 *
	 * @param false|array|WP_Error $preempt     Whether to preempt the request.
	 * @param array                $parsed_args Request arguments.
	 * @param string               $url         Request URL.
	 * @return array Mocked HTTP response.
	 */
	public function mock_intermediary( $preempt, $parsed_args, $url ) {
		$this->requests[] = $url;
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'application_id' => self::APPLICATION_ID ) ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Sets the environment type the wizard reads; null reads WordPress's.
	 *
	 * @param string|null $type Environment type.
	 */
	private function set_environment_type( $type ) {
		$property = new ReflectionProperty( 'WC_Paidy_Admin_Wizard', 'environment_type' );
		$property->setValue( null, $type );
	}

	/**
	 * Onboarding settings as the wizard saves them.
	 *
	 * @param int $step Wizard step.
	 * @return array
	 */
	private function application( $step ) {
		return array(
			'currentStep'                     => $step,
			'storeName'                       => 'Test Store',
			'siteName'                        => 'Test Site',
			'storeUrl'                        => home_url(),
			'registEmail'                     => 'owner@example.com',
			'contactPhone'                    => '0312345678',
			'representativeLastName'          => 'Yamada',
			'representativeFirstName'         => 'Taro',
			'representativeLastNameKana'      => 'ヤマダ',
			'representativeFirstNameKana'     => 'タロウ',
			'representativeDateOfBirth'       => '1980-01-01',
			'annualGrossValue'                => 'less-than-10-million-yen',
			'averagePurchaseAmount'           => 'less-than-50000-yen',
			'securitySurvey01RadioControl'    => 'yes',
			'securitySurvey01TextControl'     => '',
			'securitySurvey11CheckControl'    => true,
			'securitySurvey12CheckControl'    => true,
			'securitySurvey13CheckControl'    => true,
			'securitySurvey14CheckControl'    => true,
			'securitySurvey10TextAreaControl' => '',
			'securitySurvey08RadioControl'    => 'yes',
			'securitySurvey09RadioControl'    => 'yes',
		);
	}

	/**
	 * Submits the application as the wizard does, through POST /wp/v2/settings.
	 *
	 * @param int $step Step the wizard saves.
	 * @return array The onboarding settings in the response.
	 */
	private function submit( $step = 2 ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( self::ONBOARDING_OPTION => $this->application( $step ) ) ) );
		// A live site only logs warnings; PHPUnit's exception would stand in for a failed send.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Mimics production warning handling for this one call.
			static function () {
				return true;
			},
			E_WARNING
		);
		try {
			$response = rest_get_server()->dispatch( $request );
		} finally {
			restore_error_handler();
		}
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return $response->get_data()[ self::ONBOARDING_OPTION ];
	}

	/**
	 * Stores the onboarding settings as they are, without the send a save makes.
	 *
	 * @param array $settings Onboarding settings.
	 */
	private function store_onboarding( $settings ) {
		$hook     = 'pre_update_option_' . self::ONBOARDING_OPTION;
		$callback = array( 'WC_Paidy_Admin_Wizard', 'send_on_apply' );
		$priority = has_filter( $hook, $callback );
		$this->assertNotFalse( $priority, 'The plugin must hook the send.' );
		remove_filter( $hook, $callback, $priority );
		update_option( self::ONBOARDING_OPTION, $settings );
		add_filter( $hook, $callback, $priority, 2 );
	}

	/**
	 * Every row the application writes, read from the database.
	 *
	 * The state tokens were transients up to 2.9.14, so the names of a
	 * transient's rows are listed as well.
	 *
	 * @return array Option name => value.
	 */
	private function application_rows() {
		global $wpdb;
		$token = WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX;
		$rows  = array();
		foreach ( array( 'paidy_site_hash', 'paidy_application_id', WC_Paidy_Admin_Wizard::RESEND_OPTION, JP4WC_Paidy_Card::OPTION, $token, '_transient_' . $token, '_transient_timeout_' . $token ) as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The rows as stored, not as cached.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
			foreach ( $found as $row ) {
				$rows[ $row->option_name ] = $row->option_value;
			}
		}
		ksort( $rows );
		return $rows;
	}

	/**
	 * The onboarding settings as stored in the database.
	 *
	 * @return mixed
	 */
	private function stored_onboarding() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the row past the cache.
		return maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::ONBOARDING_OPTION ) ) );
	}

	/**
	 * Output of the notice about the application.
	 *
	 * @return string
	 */
	private function notice() {
		ob_start();
		WC_Paidy_Admin_Wizard::render_resend_notice();
		return (string) ob_get_clean();
	}

	/**
	 * Runs a callback and returns where it redirected, or null when it returned.
	 *
	 * The wp_redirect filter throws, so exit is never reached. The hooks the
	 * exception left are taken off the stack of running hooks again.
	 *
	 * @param callable $callback Callback to run.
	 * @return string|null
	 * @throws RuntimeException An exception the callback threw for another reason.
	 */
	private function redirect_of( callable $callback ) {
		global $wp_current_filter;
		$running = $wp_current_filter;
		$throw   = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The test's own marker, never printed.
		};
		add_filter( 'wp_redirect', $throw );
		try {
			call_user_func( $callback );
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
	 * Runs the due event as WP-Cron does: it is taken off the schedule first.
	 */
	private function run_cron_event() {
		$time = wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$this->assertNotFalse( $time, 'The send must be scheduled.' );
		wp_unschedule_event( $time, WC_Paidy_Admin_Wizard::RESEND_HOOK );
		do_action( WC_Paidy_Admin_Wizard::RESEND_HOOK ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The plugin's own hook.
	}

	/**
	 * Forget the scripts and styles of the two screens.
	 */
	private function forget_scripts() {
		foreach ( array( 'paidy-admin-setting-script', 'paidy-on-boarding-script' ) as $handle ) {
			wp_dequeue_script( $handle );
			wp_deregister_script( $handle );
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}
	}

	/**
	 * Applications are paused until the default changes.
	 */
	public function test_applications_are_paused_by_default() {
		remove_all_filters( 'wc4jp_paidy_application_enabled' );

		$this->assertFalse( jp4wc_is_paidy_application_enabled() );
	}

	/**
	 * Only true resumes applications, as for the receiver of the results.
	 */
	public function test_only_true_resumes_applications() {
		foreach ( array( 'yes', '1', 1, null, array( true ) ) as $value ) {
			$this->enabled = $value;
			$this->assertFalse( jp4wc_is_paidy_application_enabled(), wp_json_encode( $value ) );
		}
		$this->enabled = true;
		$this->assertTrue( jp4wc_is_paidy_application_enabled() );
	}

	/**
	 * The card asks the switch while the standalone Paidy plugin is active, and a file of includes/ can meet an earlier main file.
	 */
	public function test_switch_is_reachable_from_every_caller() {
		$root = dirname( __DIR__, 2 );
		$main = file_get_contents( $root . '/woocommerce-for-japan.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertLessThan(
			strpos( $main, "if ( ! class_exists( 'WC_Paidy' ) ) :" ),
			strpos( $main, 'function jp4wc_is_paidy_application_enabled()' ),
			'Not in the block that is skipped while the standalone plugin is active.'
		);

		$callers = 0;
		$files   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			foreach ( file( $file->getPathname() ) as $line ) {
				if ( false === strpos( $line, 'jp4wc_is_paidy_application_enabled()' ) ) {
					continue;
				}
				++$callers;
				$this->assertMatchesRegularExpression( "/function_exists\( 'jp4wc_is_paidy_application_enabled' \).*jp4wc_is_paidy_application_enabled\(\)/", $line, $file->getPathname() );
			}
		}
		$this->assertSame( 3, $callers, 'The wizard, the settings screen and the card.' );
	}

	/**
	 * Submitting the form keeps it filled in and sends and stores nothing else.
	 */
	public function test_submitting_keeps_the_form_and_sends_nothing() {
		$before = $this->application_rows();

		$saved = $this->submit();

		$this->assertSame( 1, $saved['currentStep'], 'The wizard goes by the step in the answer.' );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( 'Test Store', $this->stored_onboarding()['storeName'] );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before, $this->application_rows() );

		// The kept form is sent once applications resume.
		$this->enabled = true;
		$this->assertSame( 2, $this->submit()['currentStep'] );
		$this->assertCount( 1, $this->requests );
		$this->assertNotSame( $before, $this->application_rows() );
	}

	/**
	 * The send itself refuses, whoever calls it, and leaves no state token.
	 */
	public function test_calling_the_send_sends_nothing() {
		$before = $this->application_rows();

		$this->assertFalse( WC_Paidy_Admin_Wizard::send_apply_data_to_wcartws( $this->application( 2 ), 'aB3!cD4@eF5#gH6$' ) );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before, $this->application_rows() );

		$this->enabled = true;
		$this->assertTrue( WC_Paidy_Admin_Wizard::send_apply_data_to_wcartws( $this->application( 2 ), 'aB3!cD4@eF5#gH6$' ) );
		$this->assertCount( 1, $this->requests );
		$this->assertNotSame( $before, $this->application_rows() );
	}

	/**
	 * Steps of an application that was sent.
	 *
	 * @return array<string, array{0: int}>
	 */
	public function sent_steps() {
		return array(
			'under review' => array( 2 ),
			'approved'     => array( 3 ),
		);
	}

	/**
	 * An application that was sent is not brought back to the form when it is saved again.
	 *
	 * @dataProvider sent_steps
	 *
	 * @param int $step Stored step.
	 */
	public function test_sent_application_stays_as_it_is( $step ) {
		$this->store_onboarding( $this->application( $step ) );

		$this->assertSame( 2, $this->submit()['currentStep'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * An application that was never sent waits, and is sent once applications resume.
	 */
	public function test_unsent_application_is_scheduled_once_applications_resume() {
		$this->store_onboarding( $this->application( 2 ) );

		WC_Paidy_Admin_Wizard::maybe_schedule_resend();
		$this->assertFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );

		$this->enabled = true;
		WC_Paidy_Admin_Wizard::maybe_schedule_resend();
		$this->assertNotFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );
	}

	/**
	 * A send scheduled before the pause runs into it, records nothing and is made once after it.
	 */
	public function test_event_that_runs_during_the_pause_is_made_up_for() {
		$this->store_onboarding( $this->application( 2 ) );
		$this->enabled = true;
		WC_Paidy_Admin_Wizard::maybe_schedule_resend();
		$before = $this->application_rows();

		$this->enabled = false;
		$this->run_cron_event();
		WC_Paidy_Admin_Wizard::maybe_schedule_resend();

		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before, $this->application_rows(), 'A record would mean that it is never sent.' );
		$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );
		$this->assertFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );

		$this->enabled = true;
		WC_Paidy_Admin_Wizard::maybe_schedule_resend();
		$this->run_cron_event();
		WC_Paidy_Admin_Wizard::maybe_schedule_resend();

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'sent', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
		$this->assertSame( self::APPLICATION_ID, get_option( 'paidy_application_id' ) );
		$this->assertFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );
	}

	/**
	 * Stores that are asked to send the application again.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string}>
	 */
	public function asked_stores() {
		return array(
			'may have been sent'   => array( 2, 'aB3!cD4@eF5#gH6$', '' ),
			'skipped'              => array( 2, 'aB3!cD4@eF5#gH6$', 'skipped' ),
			'failed'               => array( 1, '', 'failed' ),
			'left as sending'      => array( 2, '', 'sending' ),
			'WP-Cron never ran it' => array( 2, '', 'unrun' ),
		);
	}

	/**
	 * Nobody is asked to send an application during the pause; the same notice is back after it.
	 *
	 * @dataProvider asked_stores
	 *
	 * @param int    $step      Stored step.
	 * @param string $site_hash Stored site hash, '' for none.
	 * @param string $status    Status of the send record, '' for none, 'unrun' for an overdue event.
	 */
	public function test_store_is_not_asked_to_send_it_again( $step, $site_hash, $status ) {
		$this->store_onboarding( $this->application( $step ) );
		if ( '' !== $site_hash ) {
			update_option( 'paidy_site_hash', $site_hash );
		}
		$long_ago = time() - DAY_IN_SECONDS;
		if ( 'unrun' === $status ) {
			wp_schedule_single_event( $long_ago, WC_Paidy_Admin_Wizard::RESEND_HOOK );
		} elseif ( '' !== $status ) {
			update_option(
				WC_Paidy_Admin_Wizard::RESEND_OPTION,
				array(
					'status' => $status,
					'time'   => $long_ago,
				),
				false
			);
		}

		$this->assertSame( '', $this->notice() );

		$this->enabled = true;
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $this->notice() );
	}

	/**
	 * The notice of a send that succeeded still shows, with its application ID.
	 */
	public function test_notice_of_a_successful_send_shows() {
		$this->store_onboarding( $this->application( 2 ) );
		update_option( 'paidy_application_id', self::APPLICATION_ID );
		update_option(
			WC_Paidy_Admin_Wizard::RESEND_OPTION,
			array(
				'status'         => 'sent',
				'application_id' => self::APPLICATION_ID,
				'time'           => time(),
			),
			false
		);

		$notice = $this->notice();

		$this->assertStringContainsString( 'notice-success', $notice );
		$this->assertStringContainsString( self::APPLICATION_ID, $notice );
	}

	/**
	 * A button shown before the pause only opens the wizard: the automatic send stays due.
	 */
	public function test_reopen_link_only_opens_the_wizard() {
		$this->store_onboarding( $this->application( 2 ) );
		wp_schedule_single_event( time() - DAY_IN_SECONDS, WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::REOPEN_ACTION );
		$before               = $this->application_rows();
		$reopen               = array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' );
		$wizard               = admin_url( 'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding' );

		$this->assertSame( $wizard, $this->redirect_of( $reopen ) );
		$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( $before, $this->application_rows() );
		$this->assertNotFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );

		$this->enabled = true;
		$this->assertSame( $wizard, $this->redirect_of( $reopen ) );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( 'reopened', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
	}

	/**
	 * The button needs its nonce during the pause as well.
	 */
	public function test_reopen_link_needs_the_nonce() {
		$this->expectException( 'WPDieException' );

		$this->redirect_of( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );
	}

	/**
	 * The wizard does not open after the first install, and the flag is used up.
	 */
	public function test_wizard_does_not_open_after_the_first_install() {
		$due = static function () {
			update_option( 'paidy_do_activation_redirect', true );
			set_transient( 'jp4wc_has_orders_in_last_5_days', '1', HOUR_IN_SECONDS );
		};

		$due();
		$this->assertNull( $this->redirect_of( 'paidy_redirect_to_wizard' ) );
		$this->assertFalse( get_option( 'paidy_do_activation_redirect', false ) );

		$this->enabled = true;
		$due();
		$this->assertSame( admin_url( 'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding' ), $this->redirect_of( 'paidy_redirect_to_wizard' ) );
	}

	/**
	 * States in which the card of the Payment tab shows.
	 *
	 * @return array<string, array{0: array|null}>
	 */
	public function shown_card_states() {
		return array(
			'nothing done yet' => array( null ),
			'shown again'      => array(
				array(
					'state' => 'again',
					'time'  => 1700000000,
				),
			),
		);
	}

	/**
	 * The card does not show during the pause and comes back as it was.
	 *
	 * @dataProvider shown_card_states
	 *
	 * @param array|null $state Stored state, null for none.
	 */
	public function test_card_does_not_show_and_keeps_its_state( $state ) {
		if ( null !== $state ) {
			update_option( JP4WC_Paidy_Card::OPTION, $state, false );
		}
		$before = $this->application_rows();
		$shown  = static function () {
			$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/jp4wc/v1/paidy-card' ) );
			return $response->get_data()['show'];
		};

		$this->assertFalse( JP4WC_Paidy_Card::should_show() );
		$this->assertFalse( $shown() );
		$this->assertSame( $before, $this->application_rows() );

		$this->enabled = true;
		$this->assertTrue( JP4WC_Paidy_Card::should_show() );
		$this->assertTrue( $shown() );
	}

	/**
	 * Closing a notice shown before the pause does not use up the automatic send; closing the result of a send does close it.
	 */
	public function test_closing_a_notice_keeps_the_automatic_send() {
		$this->store_onboarding( $this->application( 2 ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::DISMISS_ACTION );
		$close                = array( 'WC_Paidy_Admin_Wizard', 'handle_dismiss_resend_notice' );
		$before               = $this->application_rows();

		$this->assertSame( admin_url(), $this->redirect_of( $close ) );
		$this->assertSame( $before, $this->application_rows() );

		$this->enabled = true;
		$this->redirect_of( $close );
		$this->assertSame( 'dismissed', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );

		$this->enabled = false;
		foreach ( array(
			'failed'  => 'failed',
			'skipped' => 'skipped',
			'sent'    => 'dismissed',
		) as $status => $after ) {
			update_option( WC_Paidy_Admin_Wizard::RESEND_OPTION, array( 'status' => $status ), false );
			$this->redirect_of( $close );
			$this->assertSame( $after, get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'], $status );
		}
	}

	/**
	 * Both screens are told whether applications are paused, and the stored step they start from meanwhile.
	 */
	public function test_screens_get_the_switch() {
		$this->store_onboarding( $this->application( 2 ) );
		foreach ( array( '' => false, '1' => true ) as $expected => $enabled ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One pair per state.
			$this->enabled = $enabled;
			$this->forget_scripts();
			set_current_screen( 'woocommerce_page_wc-settings' );
			$_GET['section'] = 'paidy';
			( new WC_Paidy_Settings_Controller() )->paidy_admin_settings_scripts( 'woocommerce_page_wc-settings' );
			$wizard       = ( new ReflectionClass( 'WC_Paidy_Admin_Wizard' ) )->newInstanceWithoutConstructor();
			$_GET['path'] = $wizard->get_screen_id();
			$wizard->wc_admin_paidy_on_boarding_scripts();

			foreach ( array( 'paidy-admin-setting-script', 'paidy-on-boarding-script' ) as $handle ) {
				$data = (string) wp_scripts()->get_data( $handle, 'data' );
				$this->assertSame( 1, preg_match( '#var paidyForWcSettings = (\{.*\});#', $data, $matches ), $handle );
				$settings = json_decode( $matches[1], true );
				$this->assertSame( (string) $expected, $settings['applicationEnabled'], $handle );
				$this->assertSame( '2', $settings['storedStep'], $handle );
			}
		}
	}

	/**
	 * Stored onboarding settings, and whether the store applied.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public function onboarding_rows() {
		return array(
			'no row'       => array( null, false ),
			'not an array' => array( 'broken', false ),
			'step 0'       => array( array( 'currentStep' => 0 ), false ),
			'step 1'       => array( array( 'currentStep' => 1 ), false ),
			'step 1 text'  => array( array( 'currentStep' => '1' ), false ),
			'under review' => array( array( 'currentStep' => 2 ), true ),
			'approved'     => array( array( 'currentStep' => 3 ), true ),
			'rejected'     => array( array( 'currentStep' => 99 ), true ),
			'as text'      => array( array( 'currentStep' => '2' ), true ),
		);
	}

	/**
	 * A store that has not applied sees the API key fields under the message.
	 *
	 * @dataProvider onboarding_rows
	 *
	 * @param mixed $row     Stored onboarding settings, null for none.
	 * @param bool  $applied Whether the store applied.
	 */
	public function test_key_fields_show_until_the_store_applies( $row, $applied ) {
		if ( null !== $row ) {
			$this->store_onboarding( $row );
		}
		$gateway = (object) array( 'id' => 'paidy' );
		$wizard  = ( new ReflectionClass( 'WC_Paidy_Admin_Wizard' ) )->newInstanceWithoutConstructor();
		$no_keys = array(
			'environment'         => 'live',
			'api_public_key'      => '',
			'test_api_public_key' => '',
		);
		// A gateway that was never saved, and one saved without keys.
		foreach ( array( false, $no_keys ) as $settings ) {
			$wizard->paidy_settings = $settings;

			$this->enabled = true;
			$usual         = $wizard->paidy_method_description( 'desc', $gateway );
			$this->assertStringContainsString( '<div id="paidy-payment-settings">', $usual );
			$this->assertStringNotContainsString( self::SHOWN, $usual );

			$this->enabled = false;
			$paused        = $wizard->paidy_method_description( 'desc', $gateway );
			$this->assertSame( $applied ? 0 : 1, substr_count( $paused, self::SHOWN ) );
			$this->assertSame( $usual, str_replace( ' ' . self::SHOWN, '', $paused ), 'The same elements either way.' );
			if ( ! $applied ) {
				// As WC_Payment_Gateway::admin_options() prints it.
				$this->assertStringContainsString( self::SHOWN, wp_kses_post( wpautop( $paused ) ) );
			}
		}

		// Saved keys: the plain settings, as before the pause.
		$wizard->paidy_settings = array_merge( $no_keys, array( 'api_public_key' => 'pk_live_0123' ) );
		$this->assertSame( 'desc', $wizard->paidy_method_description( 'desc', $gateway ) );
	}

	/**
	 * The stylesheet of the settings screen shows the element with that class.
	 */
	public function test_stylesheet_shows_the_key_fields() {
		foreach ( array( 'paidy.css', 'paidy-rtl.css' ) as $file ) {
			$css = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/build/paidy/admin/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$this->assertStringContainsString( '#paidy-payment-settings.paidy-application-paused{display:block}', $css, $file );
		}
	}
}
