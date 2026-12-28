<?php
/**
 * Tests for sending the Paidy onboarding application (#404).
 *
 * Up to 3.4.2 the wizard added its send hooks only when the Paidy gateway
 * settings had the API key fields. A store that had never saved the gateway
 * applied, the wizard showed "Under review" and nothing reached the
 * intermediary. A failed send showed the same screen. These tests apply the
 * way the wizard does, through POST /wp/v2/settings on a site without those
 * settings, and cover the one-time send of an application that was saved
 * as submitted but never sent.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * WC_Paidy_Onboarding_Send_Test
 */
class WC_Paidy_Onboarding_Send_Test extends WP_UnitTestCase {

	/**
	 * Onboarding settings option saved by the wizard.
	 */
	const ONBOARDING_OPTION = 'woocommerce_paidy_on_boarding_settings';

	/**
	 * Intermediary endpoint that receives the application.
	 */
	const APPLICATIONS_URL = 'https://paidy.artws.info/api/applications/';

	/**
	 * Application ID the mocked intermediary returns.
	 */
	const APPLICATION_ID = 'WC000000731';

	/**
	 * Requests sent to the intermediary during a test.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * How the mocked intermediary answers: ok, unreachable, server-error or no-id.
	 *
	 * @var string
	 */
	private $answer = 'ok';

	/**
	 * Run while the mocked intermediary handles a request, before it answers.
	 *
	 * @var callable|null
	 */
	private $during_send = null;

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

		if ( ! class_exists( 'WC_Paidy_Admin_Wizard' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/gateways/paidy/class-wc-paidy-admin-wizard.php';
		}
		if ( ! class_exists( 'WC_Paidy_Apply_Receiver' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/gateways/paidy/class-wc-paidy-apply-receiver.php';
		}
		$this->assertTrue( class_exists( 'WC_Paidy_Admin_Wizard' ) );
		$this->assertTrue( class_exists( 'WC_Paidy_Apply_Receiver' ) );

		$this->requests    = array();
		$this->answer      = 'ok';
		$this->during_send = null;
		add_filter( 'pre_http_request', array( $this, 'mock_intermediary' ), 10, 3 );
		// Paused by default (#454); test-paidy-application-paused.php covers the pause.
		add_filter( 'wc4jp_paidy_application_enabled', '__return_true' );

		delete_option( self::ONBOARDING_OPTION );
		delete_option( 'woocommerce_paidy_settings' );
		delete_option( 'paidy_site_hash' );
		delete_option( 'paidy_application_id' );
		delete_option( 'wc-paygent-paidy' );
		// A host may set WP_ENVIRONMENT_TYPE; these tests are about a live store.
		$this->set_environment_type( 'production' );
		delete_option( WC_Paidy_Admin_Wizard::RESEND_OPTION );
		wp_clear_scheduled_hook( WC_Paidy_Admin_Wizard::RESEND_HOOK );

		// An admin page a browser opens.
		$this->request_method      = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Kept to restore it.
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_intermediary' ), 10 );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->set_environment_type( null );
		$this->set_woocommerce_loaded( null );
		wp_clear_scheduled_hook( WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$this->delete_state_tokens();
		if ( null === $this->request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->request_method;
		}
		unset( $_REQUEST['_wpnonce'] );
		parent::tearDown();
	}

	/**
	 * Answer every HTTP request as the intermediary does, recording it.
	 *
	 * @param false|array|WP_Error $preempt     Whether to preempt the request.
	 * @param array                $parsed_args Request arguments.
	 * @param string               $url         Request URL.
	 * @return array|WP_Error Mocked HTTP response.
	 */
	public function mock_intermediary( $preempt, $parsed_args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'body' => $parsed_args['body'],
		);
		if ( null !== $this->during_send ) {
			call_user_func( $this->during_send );
		}

		if ( 'unreachable' === $this->answer ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		$code = 'server-error' === $this->answer ? 500 : 200;
		$body = 'ok' === $this->answer ? array( 'application_id' => self::APPLICATION_ID ) : array();

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 500 === $code ? 'Internal Server Error' : 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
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
	 * Logs in an administrator who can manage WooCommerce.
	 */
	private function log_in_administrator() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
	}

	/**
	 * Submits the application as the wizard does, collecting warnings instead of failing on them.
	 *
	 * PHPUnit turns a warning into an exception, which would stand in for a
	 * failed send; a live site only logs it.
	 *
	 * @param int $step Step the wizard saves.
	 * @return array The settings in the response, with the warnings under `warnings`.
	 */
	private function submit( $step = 2 ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( self::ONBOARDING_OPTION => $this->application( $step ) ) ) );

		$warnings = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Mimics production warning handling for this one call.
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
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
		$data             = $response->get_data();
		$data['warnings'] = $warnings;
		return $data;
	}

	/**
	 * Stores the application as it is, without the send a save makes.
	 *
	 * @param array $settings Onboarding settings.
	 */
	private function store_onboarding( $settings ) {
		$hook     = 'pre_update_option_' . self::ONBOARDING_OPTION;
		$callback = array( 'WC_Paidy_Admin_Wizard', 'send_on_apply' );
		$priority = has_filter( $hook, $callback );
		remove_filter( $hook, $callback, 10 );
		update_option( self::ONBOARDING_OPTION, $settings );
		// Only put back what was there, or a test would pass without the plugin's own hook.
		if ( false !== $priority ) {
			add_filter( $hook, $callback, $priority, 2 );
		}
	}

	/**
	 * A store whose application was saved as submitted (step 2) and never got an ID.
	 *
	 * @param bool $with_hash Whether a site hash is stored (it may have been sent).
	 */
	private function make_stuck_store( $with_hash = false ) {
		$this->store_onboarding( $this->application( 2 ) );
		if ( $with_hash ) {
			update_option( 'paidy_site_hash', 'aB3!cD4@eF5#gH6$' );
		}
	}

	/**
	 * The onboarding settings as stored in the database.
	 *
	 * @return mixed
	 */
	private function stored_onboarding() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the row past the cache.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::ONBOARDING_OPTION ) );
		return maybe_unserialize( $raw );
	}

	/**
	 * Number of onboarding state tokens stored.
	 *
	 * @return int
	 */
	private function count_state_tokens() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts rows with a prefix.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX ) . '%' ) );
	}

	/**
	 * Deletes the state tokens a send stored.
	 */
	private function delete_state_tokens() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deletes rows with a prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX ) . '%' ) );
		wp_cache_flush();
	}

	/**
	 * Sets whether the wizard sees WooCommerce as loaded; null checks the class.
	 *
	 * @param bool|null $loaded Whether WooCommerce is loaded.
	 */
	private function set_woocommerce_loaded( $loaded ) {
		$property = new ReflectionProperty( 'WC_Paidy_Admin_Wizard', 'woocommerce_loaded' );
		$property->setValue( null, $loaded );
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
	 * Runs an admin-post handler and returns where it redirected.
	 *
	 * The wp_redirect filter throws, so exit is never reached. The hooks the
	 * exception left are taken off the stack of running hooks again.
	 *
	 * @param callable $handler Handler to run.
	 * @return string The redirect location.
	 * @throws RuntimeException An exception the handler threw for another reason.
	 */
	private function run_handler( callable $handler ) {
		global $wp_current_filter;
		$running = $wp_current_filter;
		$throw   = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The test's own marker, never printed.
		};
		add_filter( 'wp_redirect', $throw );
		try {
			call_user_func( $handler );
		} catch ( RuntimeException $e ) {
			if ( 0 !== strpos( $e->getMessage(), 'redirect:' ) ) {
				throw $e;
			}
			return substr( $e->getMessage(), strlen( 'redirect:' ) );
		} finally {
			remove_filter( 'wp_redirect', $throw );
			$wp_current_filter = $running; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Undoes what the exception left.
		}
		$this->fail( 'The handler did not redirect.' );
	}

	/**
	 * The send hooks are added on a site without the Paidy gateway settings.
	 */
	public function test_send_hooks_are_registered_without_gateway_settings() {
		$this->assertFalse( get_option( 'woocommerce_paidy_settings' ) );
		$this->assertSame( 10, has_filter( 'pre_update_option_' . self::ONBOARDING_OPTION, array( 'WC_Paidy_Admin_Wizard', 'send_on_apply' ) ) );
		$this->assertSame( 10, has_action( 'admin_init', array( 'WC_Paidy_Admin_Wizard', 'maybe_schedule_resend' ) ) );
		$this->assertSame( 10, has_action( WC_Paidy_Admin_Wizard::RESEND_HOOK, array( 'WC_Paidy_Admin_Wizard', 'resend_stuck_application' ) ) );
		$this->assertSame( 10, has_action( 'admin_notices', array( 'WC_Paidy_Admin_Wizard', 'render_resend_notice' ) ) );
		$this->assertSame( 10, has_action( 'admin_post_' . WC_Paidy_Admin_Wizard::REOPEN_ACTION, array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) ) );
		$this->assertSame( 10, has_action( 'admin_post_' . WC_Paidy_Admin_Wizard::DISMISS_ACTION, array( 'WC_Paidy_Admin_Wizard', 'handle_dismiss_resend_notice' ) ) );
	}

	/**
	 * Applying on a store that never saved the gateway sends the application (#404).
	 */
	public function test_apply_without_gateway_settings_sends_the_application() {
		$this->log_in_administrator();

		$data = $this->submit();

		$this->assertCount( 1, $this->requests, 'The application should have been sent once.' );
		$this->assertSame( self::APPLICATIONS_URL, $this->requests[0]['url'] );
		$this->assertSame( 'Test Store', $this->requests[0]['body']['trade_name'] );
		$this->assertSame( get_option( 'paidy_site_hash' ), $this->requests[0]['body']['site_hash'] );
		$this->assertSame( 2, $data[ self::ONBOARDING_OPTION ]['currentStep'] );
		$this->assertSame( self::APPLICATION_ID, $data['paidy_application_id'] );
		$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( array(), $data['warnings'] );
	}

	/**
	 * How a send can fail.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function failure_provider() {
		return array(
			'unreachable'       => array( 'unreachable' ),
			'server error'      => array( 'server-error' ),
			'no application ID' => array( 'no-id' ),
			'ID not saved'      => array( 'id-not-saved' ),
		);
	}

	/**
	 * A failed send keeps the application on the form, and the response says so.
	 *
	 * @dataProvider failure_provider
	 *
	 * @param string $answer How the intermediary answers.
	 */
	public function test_failed_send_keeps_the_form( $answer ) {
		$this->log_in_administrator();
		$this->answer = $answer;
		if ( 'id-not-saved' === $answer ) {
			// The intermediary accepts it, but the ID is not written (a failed write leaves the row as it was).
			$this->answer = 'ok';
			add_filter(
				'pre_update_option_paidy_application_id',
				static function ( $value, $old_value ) {
					return $old_value;
				},
				10,
				2
			);
		}

		$data = $this->submit();

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 1, $data[ self::ONBOARDING_OPTION ]['currentStep'], 'The wizard must not show "Under review".' );
		$this->assertSame( '', $data['paidy_application_id'] );
		$stored = $this->stored_onboarding();
		$this->assertSame( 1, $stored['currentStep'] );
		$this->assertSame( 'Test Store', $stored['storeName'], 'The filled-in form must be kept.' );
		$this->assertSame( 0, $this->count_state_tokens(), 'The state token of a failed send must be removed.' );
		$this->assertSame( array(), $data['warnings'] );
	}

	/**
	 * Leaves paidy_site_hash as it was, as a failed write does.
	 */
	private function fail_site_hash_writes() {
		add_filter(
			'pre_update_option_paidy_site_hash',
			static function ( $value, $old_value ) {
				return $old_value;
			},
			10,
			2
		);
	}

	/**
	 * Nothing is sent with a site hash the site could not keep: the review result would be refused.
	 */
	public function test_site_hash_that_cannot_be_saved_sends_nothing() {
		$this->log_in_administrator();
		$this->fail_site_hash_writes();

		$data = $this->submit();

		$this->assertCount( 0, $this->requests );
		$this->assertSame( 1, $data[ self::ONBOARDING_OPTION ]['currentStep'] );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( 0, $this->count_state_tokens() );
		$this->assertSame( array(), $data['warnings'] );
	}

	/**
	 * The scheduled run sends nothing either, and asks the store manager to send it.
	 */
	public function test_scheduled_run_sends_nothing_without_a_kept_site_hash() {
		$this->log_in_administrator();
		$this->make_stuck_store();
		$this->fail_site_hash_writes();

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'failed', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $this->notice() );
	}

	/**
	 * Without WooCommerce, which the send logs through, nothing is sent and the application stays on the form.
	 */
	public function test_apply_without_woocommerce_sends_nothing() {
		$this->log_in_administrator();
		$this->set_woocommerce_loaded( false );

		$data = $this->submit();

		$this->assertCount( 0, $this->requests );
		$this->assertSame( 1, $data[ self::ONBOARDING_OPTION ]['currentStep'] );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( array(), $data['warnings'] );
	}

	/**
	 * After a failed send, submitting the form again sends it.
	 */
	public function test_submitting_again_after_a_failure_sends_it() {
		$this->log_in_administrator();
		$this->answer = 'unreachable';
		$this->submit();
		$this->answer = 'ok';

		$data = $this->submit();

		$this->assertCount( 2, $this->requests );
		$this->assertSame( 2, $data[ self::ONBOARDING_OPTION ]['currentStep'] );
		$this->assertSame( self::APPLICATION_ID, $data['paidy_application_id'] );
	}

	/**
	 * A row left at step 0 is sent too (up to 3.4.2 an update was sent only from step 1).
	 */
	public function test_apply_over_a_stored_step_zero_sends_it() {
		$this->log_in_administrator();
		$this->store_onboarding( $this->application( 0 ) );

		$data = $this->submit();

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 2, $data[ self::ONBOARDING_OPTION ]['currentStep'] );
	}

	/**
	 * Saving again while under review, or the approval, sends nothing.
	 */
	public function test_saving_after_applying_sends_nothing() {
		$this->log_in_administrator();
		$this->submit();

		$this->submit();
		$approved                = $this->application( 2 );
		$approved['currentStep'] = 3;
		update_option( self::ONBOARDING_OPTION, $approved );

		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Another instance of the wizard does not send the application twice.
	 */
	public function test_second_wizard_instance_sends_once() {
		$this->log_in_administrator();
		new WC_Paidy_Admin_Wizard();
		new WC_Paidy_Admin_Wizard();

		$this->submit();

		$this->assertCount( 1, $this->requests );
	}

	/**
	 * A store whose application was never sent gets it sent from WP-Cron, scheduled from the admin.
	 */
	public function test_unsent_application_is_scheduled() {
		$this->log_in_administrator();
		$this->make_stuck_store();

		WC_Paidy_Admin_Wizard::maybe_schedule_resend();

		$this->assertNotFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );
		$this->assertCount( 0, $this->requests, 'The admin page itself must not send it.' );
	}

	/**
	 * Stores and requests that get nothing scheduled.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function no_schedule_provider() {
		return array(
			'site hash stored'      => array( 'hash' ),
			'application ID stored' => array( 'id' ),
			'API keys set'          => array( 'keys' ),
			'form step'             => array( 'form' ),
			'approved'              => array( 'approved' ),
			'staging site'          => array( 'staging' ),
			'AJAX request'          => array( 'ajax' ),
			'form post'             => array( 'post' ),
			'no capability'         => array( 'no-cap' ),
			'already handled'       => array( 'record' ),
			'Paidy through Paygent' => array( 'paygent' ),
			'incomplete'            => array( 'incomplete' ),
			'another host'          => array( 'host' ),
			'no WooCommerce'        => array( 'no-wc' ),
		);
	}

	/**
	 * Nothing is scheduled unless the application was certainly never sent.
	 *
	 * @dataProvider no_schedule_provider
	 *
	 * @param string $condition What differs from a store that gets it.
	 */
	public function test_nothing_is_scheduled( $condition ) {
		$this->log_in_administrator();
		$this->make_stuck_store( 'hash' === $condition );
		switch ( $condition ) {
			case 'id':
				update_option( 'paidy_application_id', 'WC000000011' );
				break;
			case 'keys':
				update_option( 'woocommerce_paidy_settings', array( 'api_public_key' => 'pk_live_x' ) );
				break;
			case 'form':
				$this->store_onboarding( $this->application( 1 ) );
				break;
			case 'approved':
				$this->store_onboarding( $this->application( 3 ) );
				break;
			case 'staging':
				$this->set_environment_type( 'staging' );
				break;
			case 'ajax':
				add_filter( 'wp_doing_ajax', '__return_true' );
				break;
			case 'post':
				$_SERVER['REQUEST_METHOD'] = 'POST';
				break;
			case 'no-cap':
				wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
				break;
			case 'record':
				update_option( WC_Paidy_Admin_Wizard::RESEND_OPTION, array( 'status' => 'dismissed' ), false );
				break;
			case 'paygent':
				update_option( 'wc-paygent-paidy', 'yes' );
				break;
			case 'incomplete':
				$this->store_onboarding( array_merge( $this->application( 2 ), array( 'representativeDateOfBirth' => '' ) ) );
				break;
			case 'host':
				$this->store_onboarding( array_merge( $this->application( 2 ), array( 'storeUrl' => 'https://production.example.jp' ) ) );
				break;
			case 'no-wc':
				$this->set_woocommerce_loaded( false );
				break;
		}

		WC_Paidy_Admin_Wizard::maybe_schedule_resend();

		$this->assertFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );
	}

	/**
	 * The scheduled run sends the saved application once and tells the store manager.
	 */
	public function test_scheduled_run_sends_once() {
		$this->log_in_administrator();
		$this->make_stuck_store();

		WC_Paidy_Admin_Wizard::resend_stuck_application();
		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 1, $this->requests, 'The application must be sent once.' );
		$this->assertSame( 'Test Store', $this->requests[0]['body']['trade_name'] );
		$this->assertSame( get_option( 'paidy_site_hash' ), $this->requests[0]['body']['site_hash'] );
		$this->assertSame( self::APPLICATION_ID, get_option( 'paidy_application_id' ) );
		$record = get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION );
		$this->assertSame( 'sent', $record['status'] );
		$this->assertSame( self::APPLICATION_ID, $record['application_id'] );
		$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );

		$notice = $this->notice();
		$this->assertStringContainsString( 'notice-success', $notice );
		$this->assertStringContainsString( self::APPLICATION_ID, $notice );
		$this->assertStringNotContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $notice );
	}

	/**
	 * A run that loses the record to another run sends nothing.
	 */
	public function test_run_that_loses_the_claim_sends_nothing() {
		global $wpdb;
		$this->make_stuck_store();
		$name  = WC_Paidy_Admin_Wizard::RESEND_OPTION;
		$first = static function ( $query ) use ( &$first, $name, $wpdb ) {
			if ( 0 === strpos( $query, 'INSERT IGNORE' ) && false !== strpos( $query, $name ) ) {
				remove_filter( 'query', $first );
				// The other run creates the record just before this one.
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Another process's write.
					$wpdb->options,
					array(
						'option_name'  => $name,
						'option_value' => maybe_serialize( array( 'status' => 'sending' ) ),
						'autoload'     => 'off',
					)
				);
			}
			return $query;
		};
		add_filter( 'query', $first );

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		remove_filter( 'query', $first );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * A failed scheduled send brings the application back to the form and asks for it.
	 */
	public function test_failed_scheduled_run_reopens_the_form() {
		$this->log_in_administrator();
		$this->make_stuck_store();
		$this->answer = 'unreachable';

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( 1, get_option( self::ONBOARDING_OPTION )['currentStep'], 'The cached copy must follow the row.' );
		$this->assertSame( 'failed', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
		$notice = $this->notice();
		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $notice );
	}

	/**
	 * A failed scheduled send leaves a row another request changed meanwhile.
	 */
	public function test_failed_run_keeps_a_row_changed_during_the_send() {
		global $wpdb;
		$this->log_in_administrator();
		$this->make_stuck_store();
		$this->answer      = 'unreachable';
		$approved          = $this->application( 3 );
		$this->during_send = static function () use ( $wpdb, $approved ) {
			// The approval arrives while the send waits for an answer.
			$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $approved ) ), array( 'option_name' => self::ONBOARDING_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another process's write.
		};

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertSame( 3, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( '', $this->notice(), 'No notice for an approved application.' );
	}

	/**
	 * A run finds the application sent meanwhile and leaves it.
	 */
	public function test_run_skips_an_application_sent_meanwhile() {
		global $wpdb;
		$this->make_stuck_store();
		// This process has cached that there is no ID; another request then stores one.
		$this->assertEmpty( get_option( 'paidy_application_id' ) );
		$this->assertArrayHasKey( 'paidy_application_id', (array) wp_cache_get( 'notoptions', 'options' ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Another process's write.
			$wpdb->options,
			array(
				'option_name'  => 'paidy_application_id',
				'option_value' => 'WC000000011',
				'autoload'     => 'off',
			)
		);

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'skipped', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
	}

	/**
	 * An application that may have been sent is not sent; the store manager is asked.
	 */
	public function test_application_with_a_site_hash_is_asked_for() {
		$this->log_in_administrator();
		$this->make_stuck_store( true );

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 0, $this->requests );
		delete_option( WC_Paidy_Admin_Wizard::RESEND_OPTION );
		$notice = $this->notice();
		$this->assertStringContainsString( 'notice-warning', $notice );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $notice );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::DISMISS_ACTION, $notice );
	}

	/**
	 * The notice shows only to store managers.
	 */
	public function test_notice_needs_the_capability() {
		$this->make_stuck_store( true );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( '', $this->notice() );
	}

	/**
	 * A store manager who cannot save the wizard (no manage_options) gets no notice and cannot reopen it.
	 */
	public function test_store_manager_without_manage_options_changes_nothing() {
		$this->make_stuck_store( true );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		$this->assertFalse( current_user_can( 'manage_options' ) );

		$this->assertSame( '', $this->notice() );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::REOPEN_ACTION );
		try {
			$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );
			$this->fail( 'A user who cannot save the wizard must be refused.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );
			$this->assertFalse( get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION ) );
		}
	}

	/**
	 * Sends marked as sending: one that never finished shows as failed, one under way shows nothing.
	 */
	public function test_send_left_as_sending_shows_as_failed_after_an_hour() {
		$this->log_in_administrator();
		$this->make_stuck_store();

		update_option(
			WC_Paidy_Admin_Wizard::RESEND_OPTION,
			array(
				'status' => 'sending',
				'time'   => time() - 60,
			),
			false
		);
		$this->assertSame( '', $this->notice() );

		update_option(
			WC_Paidy_Admin_Wizard::RESEND_OPTION,
			array(
				'status' => 'sending',
				'time'   => time() - HOUR_IN_SECONDS - 60,
			),
			false
		);
		$notice = $this->notice();
		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $notice );
	}

	/**
	 * A send WP-Cron has not run for an hour shows as failed, so the store is not left stuck unseen.
	 */
	public function test_send_wp_cron_never_ran_shows_as_failed() {
		$this->log_in_administrator();
		$this->make_stuck_store();

		wp_schedule_single_event( time() - 60, WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$this->assertSame( '', $this->notice(), 'Not before WP-Cron had its chance.' );

		wp_clear_scheduled_hook( WC_Paidy_Admin_Wizard::RESEND_HOOK );
		wp_schedule_single_event( time() - HOUR_IN_SECONDS - 60, WC_Paidy_Admin_Wizard::RESEND_HOOK );
		$notice = $this->notice();
		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $notice );

		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::REOPEN_ACTION );
		$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );

		$this->assertFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ), 'The store manager sends it now.' );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * The button brings the application back to the form and opens the wizard.
	 */
	public function test_reopen_brings_back_the_form() {
		$this->log_in_administrator();
		$this->make_stuck_store( true );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::REOPEN_ACTION );

		$location = $this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );

		$this->assertStringContainsString( 'page=wc-admin&path=%2Fpaidy-on-boarding', $location );
		$this->assertSame( 1, $this->stored_onboarding()['currentStep'] );
		$this->assertSame( 'Test Store', $this->stored_onboarding()['storeName'] );
		$this->assertSame( 'reopened', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
		$this->assertSame( '', $this->notice() );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * The review result that arrives while the button is handled is kept.
	 */
	public function test_reopen_keeps_an_approval_that_arrives_meanwhile() {
		global $wpdb;
		$this->log_in_administrator();
		$this->make_stuck_store( true );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::REOPEN_ACTION );
		$approved             = maybe_serialize( $this->application( 3 ) );
		$arrived              = false;
		$approve              = static function ( $query ) use ( $wpdb, $approved, &$arrived ) {
			// The approval is written just before the button writes the row.
			if ( ! $arrived && 0 === strpos( ltrim( $query ), 'UPDATE' ) && false !== strpos( $query, self::ONBOARDING_OPTION ) ) {
				$arrived = true;
				$wpdb->update( $wpdb->options, array( 'option_value' => $approved ), array( 'option_name' => self::ONBOARDING_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another process's write.
			}
			return $query;
		};
		add_filter( 'query', $approve );

		$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );

		$this->assertTrue( $arrived );
		$this->assertSame( 3, $this->stored_onboarding()['currentStep'] );
	}

	/**
	 * The button needs the nonce and the capability.
	 */
	public function test_reopen_refuses_a_request_without_nonce_or_capability() {
		$this->log_in_administrator();
		$this->make_stuck_store( true );

		try {
			$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );
			$this->fail( 'A request without a nonce must be refused.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::REOPEN_ACTION );
		try {
			$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_reopen_application' ) );
			$this->fail( 'A user who cannot manage WooCommerce must be refused.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 2, $this->stored_onboarding()['currentStep'] );
		}
	}

	/**
	 * Applications that cannot be sent as they are: incomplete or naming another site.
	 *
	 * @return array<string, array{0: array}>
	 */
	public function ask_provider() {
		// What the standalone plugin's 1.4.8.1 stored: the survey under other names.
		$standalone                                 = array_diff_key(
			$this->application( 2 ),
			array_flip( array( 'securitySurvey01RadioControl', 'securitySurvey11CheckControl', 'securitySurvey12CheckControl', 'securitySurvey13CheckControl', 'securitySurvey14CheckControl' ) )
		);
		$standalone['securitySurvey01CheckControl'] = true;
		return array(
			'missing date of birth'       => array( array( 'representativeDateOfBirth' => '' ) ),
			'survey "no" without details' => array(
				array(
					'securitySurvey01RadioControl' => 'no',
					'securitySurvey01TextControl'  => ' ',
				),
			),
			'no measure and no details'   => array(
				array(
					'securitySurvey11CheckControl' => false,
					'securitySurvey12CheckControl' => false,
					'securitySurvey13CheckControl' => false,
					'securitySurvey14CheckControl' => false,
				),
			),
			'another host'                => array( array( 'storeUrl' => 'https://production.example.jp/shop/' ) ),
			'standalone 1.4.8.1 survey'   => array( $standalone ),
		);
	}

	/**
	 * Such an application is never sent automatically; the store manager is asked to check it.
	 *
	 * @dataProvider ask_provider
	 *
	 * @param array $change What differs from an application that is sent.
	 */
	public function test_application_that_cannot_be_sent_as_it_is_is_asked_for( $change ) {
		$this->log_in_administrator();
		$application = array_key_exists( 'securitySurvey01CheckControl', $change ) ? $change : array_merge( $this->application( 2 ), $change );
		$this->store_onboarding( $application );

		WC_Paidy_Admin_Wizard::maybe_schedule_resend();
		// A run scheduled by a request that saw it as sendable records a skip.
		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertFalse( wp_next_scheduled( WC_Paidy_Admin_Wizard::RESEND_HOOK ) );
		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'skipped', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
		$notice = $this->notice();
		$this->assertStringContainsString( 'notice-warning', $notice );
		$this->assertStringContainsString( WC_Paidy_Admin_Wizard::REOPEN_ACTION, $notice );
	}

	/**
	 * Fields the form does not require may be empty: the first survey answer
	 * is unchosen until the store chooses it.
	 */
	public function test_application_without_fields_the_form_does_not_require_is_sent() {
		$this->store_onboarding(
			array_merge(
				$this->application( 2 ),
				array(
					'annualGrossValue'             => '',
					'averagePurchaseAmount'        => '',
					'securitySurvey01RadioControl' => '',
					'securitySurvey08RadioControl' => '',
					'securitySurvey09RadioControl' => '',
				)
			)
		);

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 1, $this->requests );
	}

	/**
	 * The same host in another case or with a path is this site.
	 */
	public function test_application_naming_this_host_is_sent() {
		$this->store_onboarding( array_merge( $this->application( 2 ), array( 'storeUrl' => strtoupper( home_url( '/shop/' ) ) ) ) );

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Without WooCommerce the scheduled run sends and records nothing, and no notice shows.
	 */
	public function test_nothing_runs_without_woocommerce() {
		$this->log_in_administrator();
		$this->make_stuck_store();
		$this->set_woocommerce_loaded( false );

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 0, $this->requests );
		$this->assertFalse( get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION ) );

		// A store that would be asked is not either.
		update_option( 'paidy_site_hash', 'aB3!cD4@eF5#gH6$' );
		$this->assertSame( '', $this->notice() );
	}

	/**
	 * The scheduled run reads the Paygent setting again and sends nothing once Paidy runs through Paygent.
	 */
	public function test_scheduled_run_skips_a_store_with_paidy_through_paygent() {
		$this->log_in_administrator();
		$this->make_stuck_store();
		update_option( 'wc-paygent-paidy', 'yes' );

		WC_Paidy_Admin_Wizard::resend_stuck_application();

		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'skipped', get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION )['status'] );
		$this->assertSame( '', $this->notice() );
	}

	/**
	 * The notice reads in Japanese from the bundled translation before the language pack has its strings.
	 */
	public function test_notice_uses_the_bundled_translation() {
		$this->log_in_administrator();
		$this->make_stuck_store( true );
		$locale = static function () {
			return 'ja';
		};
		add_filter( 'pre_determine_locale', $locale );
		try {
			$notice = $this->notice();
		} finally {
			remove_filter( 'pre_determine_locale', $locale );
		}

		$this->assertStringContainsString( 'ペイディの申し込みIDが保存されていないため', $notice );
		$this->assertStringContainsString( '申し込み内容を確認して送り直す', $notice );
		$this->assertStringContainsString( '閉じる', $notice );
	}

	/**
	 * Closing the notice needs the nonce and the capability to send the application.
	 */
	public function test_dismiss_refuses_a_request_without_nonce_or_capability() {
		$this->log_in_administrator();
		$this->make_stuck_store( true );

		try {
			$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_dismiss_resend_notice' ) );
			$this->fail( 'A request without a nonce must be refused.' );
		} catch ( WPDieException $e ) {
			$this->assertFalse( get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::DISMISS_ACTION );
		try {
			$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_dismiss_resend_notice' ) );
			$this->fail( 'A user who cannot send the application must be refused.' );
		} catch ( WPDieException $e ) {
			$this->assertFalse( get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION ) );
		}
	}

	/**
	 * Closing the notice keeps the application ID and hides it.
	 */
	public function test_dismiss_hides_the_notice() {
		$this->log_in_administrator();
		$this->make_stuck_store();
		WC_Paidy_Admin_Wizard::resend_stuck_application();
		$_REQUEST['_wpnonce'] = wp_create_nonce( WC_Paidy_Admin_Wizard::DISMISS_ACTION );

		$this->run_handler( array( 'WC_Paidy_Admin_Wizard', 'handle_dismiss_resend_notice' ) );

		$record = get_option( WC_Paidy_Admin_Wizard::RESEND_OPTION );
		$this->assertSame( 'dismissed', $record['status'] );
		$this->assertSame( self::APPLICATION_ID, $record['application_id'] );
		$this->assertSame( '', $this->notice() );
	}
}
