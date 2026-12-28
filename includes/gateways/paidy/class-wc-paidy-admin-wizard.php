<?php
/**
 * WC_Paidy_Admin_Wizard class file.
 *
 * Handles the admin wizard for Paidy onboarding.
 *
 * @package Paidy_WC
 */

use Automattic\WooCommerce\Utilities\ArrayUtil;

/**
 * Class WC_Paidy_Admin_Wizard
 *
 * Handles the admin wizard for Paidy onboarding.
 */
class WC_Paidy_Admin_Wizard {

	/**
	 * Payment gateway ID.
	 *
	 * @var string
	 */
	public $id = 'paidy';

	/**
	 * Paidy gateway settings.
	 *
	 * @var array
	 */
	public $paidy_settings;

	/**
	 * Paidy onboarding settings.
	 *
	 * @var array
	 */
	public $paidy_on_boarding_settings;

	/**
	 * Option that holds the wizard's application.
	 *
	 * @since 3.4.3
	 */
	const ONBOARDING_OPTION = 'woocommerce_paidy_on_boarding_settings';

	/**
	 * Wizard step of the filled-in application form.
	 *
	 * @since 3.4.3
	 */
	const STEP_FORM = 1;

	/**
	 * Wizard step of an application the intermediary accepted (under review).
	 *
	 * @since 3.4.3
	 */
	const STEP_APPLIED = 2;

	/**
	 * Wizard step of an approved application.
	 *
	 * @since 3.4.3
	 */
	const STEP_APPROVED = 3;

	/**
	 * Wizard step of a rejected application.
	 *
	 * @since 3.6.1
	 */
	const STEP_REJECTED = 99;

	/**
	 * Record of the one-time send of an application that was never sent (issue #404).
	 *
	 * Holds `status` (sending, sent, failed, skipped, reopened or dismissed),
	 * `time` and, once sent, `application_id`. While it exists the store is
	 * never sent again.
	 *
	 * @since 3.4.3
	 */
	const RESEND_OPTION = 'jp4wc_paidy_application_resend';

	/**
	 * WP-Cron hook of that send. Its own hook, so WordPress never drops it as
	 * a duplicate of another event.
	 *
	 * @since 3.4.3
	 */
	const RESEND_HOOK = 'jp4wc_paidy_resend_application';

	/**
	 * A send still marked as sending after this long, or still scheduled this
	 * long after its time (WP-Cron not running), is shown as failed.
	 *
	 * @since 3.4.3
	 */
	const RESEND_STALE_AFTER = HOUR_IN_SECONDS;

	/**
	 * Admin-post action that brings an unsent application back to the form.
	 *
	 * @since 3.4.3
	 */
	const REOPEN_ACTION = 'jp4wc_paidy_reopen_application';

	/**
	 * Admin-post action that closes the notice about the application.
	 *
	 * @since 3.4.3
	 */
	const DISMISS_ACTION = 'jp4wc_paidy_dismiss_resend_notice';

	/**
	 * Environment type set by the tests; null reads wp_get_environment_type(),
	 * which keeps the first value it finds for the rest of the process.
	 *
	 * @var string|null
	 */
	private static $environment_type = null;

	/**
	 * Whether WooCommerce is loaded, set by the tests; null checks the class.
	 *
	 * @var bool|null
	 */
	private static $woocommerce_loaded = null;

	/**
	 * Fields the wizard's form requires before it sends an application
	 * (requiredFields in on-boarding-settings.js, the same since 2.7.0). The
	 * form requires no other field, so neither does the automatic send: the
	 * first survey answer, for one, may be left unchosen.
	 *
	 * @since 3.4.3
	 */
	const REQUIRED_FIELDS = array(
		'storeName',
		'siteName',
		'storeUrl',
		'registEmail',
		'contactPhone',
		'representativeLastName',
		'representativeFirstName',
		'representativeLastNameKana',
		'representativeFirstNameKana',
		'representativeDateOfBirth',
	);

	/**
	 * Constructor for the WC_Paidy_Admin_Wizard class.
	 */
	public function __construct() {
		$this->paidy_settings             = get_option( 'woocommerce_' . $this->id . '_settings' );
		$this->paidy_on_boarding_settings = get_option( self::ONBOARDING_OPTION );
		add_action( 'admin_menu', array( $this, 'paidy_on_boarding_add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'wc_admin_paidy_on_boarding_scripts' ) );
		add_action( 'init', array( $this, 'paidy_on_boarding_settings' ) );
		add_filter( 'woocommerce_gateway_method_description', array( $this, 'paidy_method_description' ), 20, 2 );
		add_action( 'woocommerce_settings_tabs_checkout', array( $this, 'paidy_after_settings_checkout' ) );
		add_action( 'admin_init', array( $this, 'paidy_handle_wizard_false_redirect' ) );
		self::register_application_hooks();
	}

	/**
	 * Registers the hooks that send the application and look after one that was never sent.
	 *
	 * They do not depend on the Paidy gateway settings. Up to 3.4.2 the send
	 * hooks were added only when those settings had the API key fields, so a
	 * store that had never saved the gateway saw "Under review" while nothing
	 * was sent (issue #404). The callbacks are static, so a second instance of
	 * this class adds nothing and an application is sent once.
	 *
	 * @since 3.4.3
	 */
	public static function register_application_hooks() {
		add_filter( 'pre_update_option_' . self::ONBOARDING_OPTION, array( __CLASS__, 'send_on_apply' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule_resend' ) );
		add_action( self::RESEND_HOOK, array( __CLASS__, 'resend_stuck_application' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_resend_notice' ) );
		add_action( 'admin_post_' . self::REOPEN_ACTION, array( __CLASS__, 'handle_reopen_application' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'handle_dismiss_resend_notice' ) );
	}

	/**
	 * Get screen id.
	 *
	 * @since 1.0.0
	 */
	public function get_screen_id() {
		return '/paidy-on-boarding';
	}

	/**
	 * Adds the Paidy On Boarding page to the WooCommerce admin menu.
	 */
	public function paidy_on_boarding_add_menu() {
		if ( ! function_exists( 'wc_admin_register_page' ) ) {
			return;
		}
		wc_admin_register_page(
			array(
				'id'         => 'paidy-on-boarding',
				'title'      => __( 'Paidy On Boarding', 'woocommerce-for-japan' ),
				'parent'     => '',
				'path'       => '/paidy-on-boarding',
				'capability' => 'manage_woocommerce',
			),
		);
	}

	/**
	 * Enqueues the scripts and styles for the Paidy onboarding wizard.
	 */
	public function wc_admin_paidy_on_boarding_scripts() {
		$screen = get_current_screen();
		if ( ! isset( $_GET['path'] ) || ( isset( $_GET['path'] ) && $this->get_screen_id() !== $_GET['path'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$asset_file = WC_PAIDY_ASSETS_ABSPATH . 'wizard/paidy.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset  = include $asset_file;
		$handle = 'paidy-on-boarding-script';

		wp_enqueue_script(
			$handle,
			WC_PAIDY_BLOCKS_URL . 'wizard/paidy.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_enqueue_style(
			$handle,
			WC_PAIDY_BLOCKS_URL . 'wizard/paidy.css',
			array_filter(
				$asset['dependencies'],
				function ( $style ) {
					return wp_style_is( $style, 'registered' );
				}
			),
			$asset['version'],
		);

		// Set translations.
		wp_set_script_translations(
			$handle,
			'woocommerce-for-japan', // Load translations from the plugin's i18n directory.
			WC_PAIDY_ABSPATH . 'i18n'
		);

		// Setting data.
		$rest_url     = get_rest_url();
		$paidy_ad_url = 'https://paidy.com/campaign/merchant/202404_WW';
		$plugin_name  = 'Japanized for WooCommerce'; // Translated plugin name.
		$has_api_keys = isset( $this->paidy_settings['api_public_key'] )
			&& ! empty( $this->paidy_settings['api_public_key'] )
			&& isset( $this->paidy_settings['api_secret_key'] )
			&& ! empty( $this->paidy_settings['api_secret_key'] )
			&& isset( $this->paidy_settings['test_api_public_key'] )
			&& ! empty( $this->paidy_settings['test_api_public_key'] )
			&& isset( $this->paidy_settings['test_api_secret_key'] )
			&& ! empty( $this->paidy_settings['test_api_secret_key'] );
		wp_localize_script(
			$handle,
			'paidyForWcSettings',
			array(
				'restUrl'            => $rest_url,
				// The URL to register at Paidy, shown as it is (#443).
				'webhookUrl'         => rest_url( 'paidy/v1/order/' ),
				'paidyAdUrl'         => $paidy_ad_url,
				'nonWizardUrl'       => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=paidy&wizard=false' ),
				'pluginName'         => $plugin_name,
				'hasApiKeys'         => $has_api_keys,
				// Reads '1' or '' in the script; '' shows that applications are paused (#454).
				'applicationEnabled' => self::application_enabled(),
				// Where the screen starts while they are.
				'storedStep'         => self::stored_step(),
			)
		);
	}

	/**
	 * Registers the setting and defines its type and default value.
	 */
	public function paidy_on_boarding_settings() {
		$default = array(
			'currentStep'                     => 0,
			'storeName'                       => '',
			'siteName'                        => get_bloginfo( 'name' ),
			'storeUrl'                        => get_bloginfo( 'url' ),
			'registEmail'                     => get_bloginfo( 'admin_email' ),
			'annualGrossValue'                => 'less-than-10-million-yen',
			'averagePurchaseAmount'           => 'less-than-50000-yen',
			'securitySurvey01RadioControl'    => '',
			'securitySurvey01TextControl'     => '',
			'securitySurvey11CheckControl'    => false,
			'securitySurvey12CheckControl'    => false,
			'securitySurvey13CheckControl'    => false,
			'securitySurvey14CheckControl'    => false,
			'securitySurvey10TextAreaControl' => '',
			'securitySurvey08RadioControl'    => 'yes',
			'securitySurvey09RadioControl'    => 'yes',
		);
		$schema  = array(
			'type'       => 'object',
			'properties' => array(
				'currentStep'                     => array(
					'type' => 'integer',
				),
				'storeName'                       => array(
					'type' => 'string',
				),
				'siteName'                        => array(
					'type' => 'string',
				),
				'storeUrl'                        => array(
					'type' => 'string',
				),
				'registEmail'                     => array(
					'type' => 'string',
				),
				'contactPhone'                    => array(
					'type' => 'string',
				),
				'representativeLastName'          => array(
					'type' => 'string',
				),
				'representativeFirstName'         => array(
					'type' => 'string',
				),
				'representativeLastNameKana'      => array(
					'type' => 'string',
				),
				'representativeFirstNameKana'     => array(
					'type' => 'string',
				),
				// A date as the input sends it (Y-m-d). Up to 3.4.2 the type was
				// 'date', which REST schemas do not have (#404).
				'representativeDateOfBirth'       => array(
					'type' => 'string',
				),
				'annualGrossValue'                => array(
					'type' => 'string',
				),
				'averagePurchaseAmount'           => array(
					'type' => 'string',
				),
				'securitySurvey01RadioControl'    => array(
					'type' => 'string',
				),
				'securitySurvey01TextControl'     => array(
					'type' => 'string',
				),
				'securitySurvey11CheckControl'    => array(
					'type' => 'boolean',
				),
				'securitySurvey12CheckControl'    => array(
					'type' => 'boolean',
				),
				'securitySurvey13CheckControl'    => array(
					'type' => 'boolean',
				),
				'securitySurvey14CheckControl'    => array(
					'type' => 'boolean',
				),
				'securitySurvey10TextAreaControl' => array(
					'type' => 'string',
				),
				'securitySurvey08RadioControl'    => array(
					'type' => 'string',
				),
				'securitySurvey09RadioControl'    => array(
					'type' => 'string',
				),
			),
		);

		register_setting(
			'options',
			'woocommerce_paidy_on_boarding_settings',
			array(
				'type'              => 'object',
				'default'           => $default,
				'show_in_rest'      => array(
					'schema'           => $schema,
					'prepare_callback' => function ( $value ) {
						if ( empty( $value ) || ! is_array( $value ) ) {
							return $this->paidy_on_boarding_settings();
						}
						return $value;
					},
				),
				'sanitize_callback' => array( $this, 'paidy_sanitize_on_boarding_settings' ),
			)
		);

		// Application ID assigned by the intermediary, read by the wizard UI so
		// the merchant can see it on the "under review" screen. Kept outside
		// woocommerce_paidy_on_boarding_settings because that option's sanitizer
		// whitelists form fields and would strip it on the next save.
		register_setting(
			'options',
			'paidy_application_id',
			array(
				'type'              => 'string',
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_application_id' ),
			)
		);
	}

	/**
	 * Sanitize Paidy on boarding settings.
	 *
	 * @param mixed $input The input to sanitize.
	 * @return string Sanitized input.
	 */
	public static function paidy_sanitize_on_boarding_settings( $input ) {
		if ( is_object( $input ) ) {
			$input = (array) $input;
		} elseif ( ! is_array( $input ) ) {
			return array();
		}
		$sanitized                = array();
		$sanitized['currentStep'] = isset( $input['currentStep'] ) ? absint( $input['currentStep'] ) : 0;

		$text_fields = array(
			'storeName',
			'siteName',
			'storeUrl',
			'registEmail',
			'contactPhone',
			'representativeLastName',
			'representativeFirstName',
			'representativeLastNameKana',
			'representativeFirstNameKana',
			'representativeDateOfBirth',
			'securitySurvey01TextControl',
			'securitySurvey10TextAreaControl',
		);

		foreach ( $text_fields as $field ) {
			$sanitized[ $field ] = isset( $input[ $field ] ) ? sanitize_text_field( $input[ $field ] ) : '';
		}

		$select_fields = array(
			'annualGrossValue',
			'averagePurchaseAmount',
			'securitySurvey01RadioControl',
			'securitySurvey08RadioControl',
			'securitySurvey09RadioControl',
		);
		foreach ( $select_fields as $field ) {
			$sanitized[ $field ] = isset( $input[ $field ] ) ? sanitize_text_field( $input[ $field ] ) : '';
		}

		$checkbox_fields = array(
			'securitySurvey11CheckControl',
			'securitySurvey12CheckControl',
			'securitySurvey13CheckControl',
			'securitySurvey14CheckControl',
		);

		foreach ( $checkbox_fields as $field ) {
			$sanitized[ $field ] = isset( $input[ $field ] ) && rest_sanitize_boolean( $input[ $field ] );
		}

		return $sanitized;
	}

	/**
	 * Sends the application when the wizard saves it as submitted, and keeps
	 * it on the form when the send fails.
	 *
	 * Runs before the row is written, so the step saved is the outcome: 2
	 * only when the intermediary accepted the application and returned its
	 * ID, 1 (the filled-in form) otherwise. The REST settings response then
	 * tells the wizard what happened; up to 3.4.2 a failed send still saved
	 * step 2 and showed "Under review". update_option() passes a missing row
	 * through here too, with the registered default (step 0) as the old value,
	 * so a first application and a later one are decided in one place.
	 *
	 * @since 3.4.3
	 *
	 * @param mixed $value     New value, after the setting's sanitize callback.
	 * @param mixed $old_value Stored value, or the registered default.
	 * @return mixed The value to store.
	 */
	public static function send_on_apply( $value, $old_value ) {
		if ( ! is_array( $value ) || ! isset( $value['currentStep'] ) || self::STEP_APPLIED !== absint( $value['currentStep'] ) ) {
			return $value;
		}
		$old_step = is_array( $old_value ) && isset( $old_value['currentStep'] ) ? absint( $old_value['currentStep'] ) : 0;
		// Saved again while under review or after approval: nothing to send.
		if ( self::STEP_APPLIED === $old_step || self::STEP_APPROVED === $old_step ) {
			return $value;
		}
		// The send logs through WooCommerce, without which this plugin still
		// loads and registers the setting: keep it on the form then.
		if ( ! self::woocommerce_loaded() ) {
			$value['currentStep'] = self::STEP_FORM;
			return $value;
		}
		// Paused (#454): keep what was entered on the form, as for a failed
		// send, and create no site hash, whose absence tells that nothing was
		// ever sent. A tab opened before the pause can still post this.
		if ( ! self::application_enabled() ) {
			$value['currentStep'] = self::STEP_FORM;
			return $value;
		}
		// Sanitized again so a value saved before the setting is registered
		// still has every field the send reads.
		$site_hash = self::get_or_create_site_hash();
		if ( '' === $site_hash || ! self::send_apply_data_to_wcartws( self::paidy_sanitize_on_boarding_settings( $value ), $site_hash ) ) {
			$value['currentStep'] = self::STEP_FORM;
		}
		return $value;
	}

	/**
	 * Return the stored site hash, creating and storing one on the first application.
	 *
	 * The paidy_site_hash option outlives the onboarding settings (a canceled
	 * review deletes only those) and reinstalls (see uninstall.php), so a new
	 * application must reuse it rather than be sent without one. Stored with
	 * update_option() so an option row left with an empty value is replaced:
	 * add_option() would fail on it and the application would carry a hash
	 * the site never kept.
	 *
	 * @since 2.9.17
	 *
	 * @return string The hash, or '' when a new one could not be stored
	 *                (since 3.4.3): the site would refuse the review result
	 *                signed with a hash it does not keep, so nothing is sent.
	 */
	private static function get_or_create_site_hash() {
		$site_hash = get_option( 'paidy_site_hash' );
		if ( ! $site_hash ) {
			$site_hash = self::generate_random_string( 16 );
			if ( ! update_option( 'paidy_site_hash', $site_hash ) && get_option( 'paidy_site_hash' ) !== $site_hash ) {
				wc_get_logger()->error(
					'Paidy onboarding site hash could not be saved, so the application was not sent.',
					array( 'source' => 'paidy-wc' )
				);
				return '';
			}
		}
		return $site_hash;
	}

	/**
	 * Sends application data to WCART web service.
	 *
	 * Succeeds only when the intermediary answered 2xx with an application ID,
	 * which is then stored: the ID is what marks an application as received
	 * (since 3.4.3; a 2xx without one used to count as sent). Sends nothing
	 * while applications are paused, whoever calls it (#454).
	 *
	 * @param array  $value The application data to be sent.
	 * @param string $site_hash The site hash.
	 * @return bool Returns true if data was sent successfully, false otherwise.
	 */
	public static function send_apply_data_to_wcartws( $value, $site_hash ) {
		// Before the state token, which would wait for a result that never comes.
		if ( ! self::application_enabled() ) {
			return false;
		}

		$wcartws_api_url = 'https://paidy.artws.info/api/applications/';

		if ( 'less-than-10-million-yen' === $value['annualGrossValue'] ) {
			$gmv_flag = 0;
		} else {
			$gmv_flag = 1;
		}

		if ( 'less-than-50000-yen' === $value['averagePurchaseAmount'] ) {
			$average_flag = 0;
		} else {
			$average_flag = 1;
		}

		// Generate a one-time state token so the receiver endpoint can verify the
		// callback originates from an active onboarding session (not a forged request).
		// Tokens are stored keyed by their own value so parallel or retried
		// onboarding sessions do not overwrite each other's tokens. Storage is a
		// non-autoloaded option (not a transient) because the Paidy review can take
		// weeks and the callback must still verify when it finally arrives.
		$state_token = wp_generate_password( 32, false );
		$state_saved = WC_Paidy_Apply_Receiver::store_state_token( $state_token );
		if ( ! $state_saved ) {
			wc_get_logger()->error(
				'Paidy onboarding: failed to store state token option. The onboarding callback will be rejected. Check your DB.',
				array( 'source' => 'paidy-wc' )
			);
			return false;
		}

		$data_array = array(
			'site_name'      => $value['siteName'],
			'site_url'       => $value['storeUrl'],
			'trade_name'     => $value['storeName'],
			'site_hash'      => $site_hash,
			'email'          => $value['registEmail'],
			'phone'          => $value['contactPhone'],
			'ceo'            => $value['representativeLastName'] . ' ' . $value['representativeFirstName'],
			'ceo_kana'       => $value['representativeLastNameKana'] . ' ' . $value['representativeFirstNameKana'],
			'ceo_birthday'   => $value['representativeDateOfBirth'],
			'gmv_flag'       => $gmv_flag,
			'average_flag'   => $average_flag,
			'survey01'       => $value['securitySurvey01RadioControl'],
			'survey02'       => $value['securitySurvey01TextControl'],
			'survey03'       => $value['securitySurvey11CheckControl'],
			'survey04'       => $value['securitySurvey12CheckControl'],
			'survey05'       => $value['securitySurvey13CheckControl'],
			'survey06'       => $value['securitySurvey14CheckControl'],
			'survey07'       => $value['securitySurvey10TextAreaControl'],
			'survey08'       => $value['securitySurvey08RadioControl'],
			'survey09'       => $value['securitySurvey09RadioControl'],
			'state'          => $state_token,
			// Sent for support diagnostics only: the intermediary records which
			// plugin version submitted the application (state-token handling
			// differs by version, see WC_Paidy_Apply_Receiver::SIGNATURE_HEADER).
			'plugin_version' => defined( 'JP4WC_VERSION' ) ? JP4WC_VERSION : '',
		);
		$args       = array(
			'method'      => 'POST',
			'timeout'     => 15,
			'redirection' => 5,
			'httpversion' => '1.1',
			'blocking'    => true,
			'body'        => $data_array,
		);
		$response   = wp_remote_post( $wcartws_api_url, $args );

		if ( is_wp_error( $response ) ) {
			$error_message = $response->get_error_message();
			wc_get_logger()->error(
				'Paidy On Boarding API Error: ' . $error_message,
				array( 'source' => 'paidy-wc' )
			);
			// Clean up the state token: the POST never reached the intermediary,
			// so the receiver callback will never arrive to consume it.
			WC_Paidy_Apply_Receiver::consume_state_token( $state_token );
			return false;
		}

		// wp_remote_retrieve_response_code() returns '' for a WP_Error, which the
		// case above already returned on — a raw response array is guaranteed here.
		$result        = true;
		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 403 === $response_code || $response_code < 200 || $response_code >= 300 ) {
			wc_get_logger()->error(
				'Paidy On Boarding API Response Code: ' . $response_code,
				array(
					'source'   => 'paidy-wc',
					'response' => $response,
				)
			);
			// Clean up the orphaned state token on HTTP-level failures as well.
			WC_Paidy_Apply_Receiver::consume_state_token( $state_token );
			$result = false;
		}

		if ( $result && ! self::store_application_id( wp_remote_retrieve_body( $response ) ) ) {
			wc_get_logger()->error(
				'Paidy On Boarding API Response carried no application ID, or it could not be saved.',
				array( 'source' => 'paidy-wc' )
			);
			WC_Paidy_Apply_Receiver::consume_state_token( $state_token );
			$result = false;
		}

		return $result;
	}

	/**
	 * Persist the application ID returned by the intermediary.
	 *
	 * The ID is shown on the "under review" screen so a merchant can quote it
	 * to support, and logged so the site's own WooCommerce log ties the wizard
	 * submission to the intermediary's record.
	 *
	 * @since 2.9.16
	 *
	 * @param string $response_body Raw JSON body of the application POST response.
	 * @return bool Whether a valid ID was stored (since 3.4.3). A failed
	 *              write is no success: the application then stays on the
	 *              form, and sending it again gets the same ID back.
	 */
	private static function store_application_id( $response_body ) {
		$body = json_decode( (string) $response_body, true );
		if ( ! is_array( $body ) || empty( $body['application_id'] ) ) {
			return false;
		}

		$application_id = self::sanitize_application_id( $body['application_id'] );
		if ( '' === $application_id ) {
			return false;
		}

		// update_option() is false both when the write fails and when the
		// row already holds the value.
		if ( ! update_option( 'paidy_application_id', $application_id, false ) && get_option( 'paidy_application_id' ) !== $application_id ) {
			return false;
		}
		wc_get_logger()->info(
			'Paidy onboarding application accepted by the intermediary. Application ID: ' . $application_id,
			array( 'source' => 'paidy-wc' )
		);
		return true;
	}

	/**
	 * Sanitize an application ID (e.g. WC000000571).
	 *
	 * Used both for the intermediary response and as the REST sanitize
	 * callback of the `paidy_application_id` setting.
	 *
	 * @since 2.9.16
	 *
	 * @param mixed $value Raw value.
	 * @return string Sanitized ID, or empty string if invalid.
	 */
	public static function sanitize_application_id( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		// Strict allow-list on the raw (trimmed) value: reject rather than
		// strip, so markup or separators never collapse into a "valid" ID.
		$value = trim( $value );
		return 1 === preg_match( '/^[A-Za-z0-9_\-]{1,32}$/', $value ) ? $value : '';
	}

	/**
	 * Generates a random string with specified length.
	 *
	 * @param int $length The length of the string to generate (minimum 6).
	 * @return string Random string containing numbers, letters and symbols.
	 * @throws Exception If length is less than 6.
	 */
	public static function generate_random_string( $length = 12 ) {
		if ( $length < 6 ) {
			throw new Exception( 'Length must be at least 6.' );
		}

		$digits  = '0123456789';
		$letters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$symbols = '!@#$%&*()-_=+';

		$all_chars = $digits . $letters . $symbols;

		$random_string = '';

		// At least two characters each of numbers, letters, and symbols.
		for ( $i = 0; $i < 2; $i++ ) {
			$random_string .= $digits[ random_int( 0, strlen( $digits ) - 1 ) ];
			$random_string .= $letters[ random_int( 0, strlen( $letters ) - 1 ) ];
			$random_string .= $symbols[ random_int( 0, strlen( $symbols ) - 1 ) ];
		}

		// Get the remaining characters (e.g. 6 characters for length=12) from all character sets.
		for ( $i = 6; $i < $length; $i++ ) {
			$random_string .= $all_chars[ random_int( 0, strlen( $all_chars ) - 1 ) ];
		}

		// Shuffle to randomize the order of letters.
		$random_string = str_shuffle( $random_string );

		return $random_string;
	}

	/**
	 * Filter to customize the payment method description.
	 *
	 * @param string             $description    The payment method description.
	 * @param WC_Payment_Gateway $payment_object The payment gateway object.
	 * @return string Modified payment method description.
	 */
	public function paidy_method_description( $description, $payment_object ) {
		if ( $payment_object->id === $this->id ) {
			// Manual entry requested via wizard=false: render the gateway
			// fields as-is instead of the onboarding UI that hides them.
			if ( $this->is_manual_settings_requested() ) {
				return $description;
			}
			if ( isset( $this->paidy_settings['api_public_key'] )
			&& isset( $this->paidy_settings['test_api_public_key'] )
			&& ( ! empty( $this->paidy_settings['api_public_key'] ) || ! empty( $this->paidy_settings['test_api_public_key'] ) )
			&& isset( $this->paidy_settings['environment'] )
			) {
				return $description;
			}
			$description .= '<div id="paidy-admin-settings"></div>';
			// The stylesheet hides the gateway fields in this element. While
			// applications are paused, a store that has not applied enters its
			// API keys here, so they show (#454).
			$description .= $this->is_paused_before_applying()
				? '<div id="paidy-payment-settings" class="paidy-application-paused">'
				: '<div id="paidy-payment-settings">';
		}
		return $description;
	}

	/**
	 * Outputs the closing div tag for the payment settings section.
	 */
	public function paidy_after_settings_checkout() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['section'] ) && $_GET['section'] === $this->id ) {
			// No wrapper was opened in paidy_method_description() for manual entry.
			if ( $this->is_manual_settings_requested() ) {
				return;
			}
			if ( isset( $this->paidy_settings['api_public_key'] ) && isset( $this->paidy_settings['test_api_public_key'] ) ) {
				return;
			} else {
				echo '</div>';
			}
		}
	}

	/**
	 * Whether applications are paused and this store has not applied yet.
	 *
	 * The screens say so then; an application under review, approved or
	 * rejected keeps its own display (isApplicationPaused in
	 * on-boarding-settings.js decides the same way).
	 *
	 * @since 3.6.1
	 *
	 * @return bool
	 */
	private function is_paused_before_applying() {
		if ( self::application_enabled() ) {
			return false;
		}
		return ! in_array( self::stored_step(), array( self::STEP_APPLIED, self::STEP_APPROVED, self::STEP_REJECTED ), true );
	}

	/**
	 * Wizard step stored for this store, 0 when there is none.
	 *
	 * @since 3.6.1
	 *
	 * @return int
	 */
	public static function stored_step() {
		$onboarding = get_option( self::ONBOARDING_OPTION );
		return is_array( $onboarding ) && isset( $onboarding['currentStep'] ) ? absint( $onboarding['currentStep'] ) : 0;
	}

	/**
	 * Whether applications are sent from this plugin.
	 *
	 * The function is in the main file, which can be an earlier version's
	 * during an update; without it nothing is sent.
	 *
	 * @since 3.6.1
	 *
	 * @return bool
	 */
	private static function application_enabled() {
		return function_exists( 'jp4wc_is_paidy_application_enabled' ) && jp4wc_is_paidy_application_enabled();
	}

	/**
	 * Lifetime of the per-user "show manual settings" flag, in seconds.
	 *
	 * @since 2.9.16
	 */
	const MANUAL_SETTINGS_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Transient key of the per-user "show manual settings" flag.
	 *
	 * @since 2.9.16
	 *
	 * @return string
	 */
	public static function manual_settings_transient_key() {
		return 'paidy_manual_settings_' . get_current_user_id();
	}

	/**
	 * Whether the current user asked for the plain gateway fields (wizard=false).
	 *
	 * @since 2.9.16
	 *
	 * @return bool
	 */
	public function is_manual_settings_requested() {
		return false !== get_transient( self::manual_settings_transient_key() );
	}

	/**
	 * Handles redirect when wizard=false parameter is present.
	 * Redirects to Paidy settings page.
	 */
	public function paidy_handle_wizard_false_redirect() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || 'wc-settings' !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['tab'] ) || 'checkout' !== $_GET['tab'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['section'] ) || $this->id !== $_GET['section'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['wizard'] ) || 'false' !== $_GET['wizard'] ) {
			return;
		}

		// Check user capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Remember the request so the settings page renders the plain gateway
		// fields after the redirect below strips wizard=false. Without this
		// the page would show the onboarding/under-review UI again and keep
		// #paidy-payment-settings hidden, so manual key entry was impossible.
		set_transient( self::manual_settings_transient_key(), 1, self::MANUAL_SETTINGS_TTL );

		// Redirect to Paidy settings page (remove wizard=false parameter).
		$redirect_url = add_query_arg(
			array(
				'page'    => 'wc-settings',
				'tab'     => 'checkout',
				'section' => $this->id,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * What to do about an application saved as submitted that has no
	 * application ID (issue #404).
	 *
	 * Up to 3.4.2 a store without the Paidy gateway settings got step 2 while
	 * nothing was sent. Such a store has no site hash: every send since 2.7.0
	 * stores one first and nothing deletes it, so it is sent once, unless the
	 * application is not complete or names another host than this site (a
	 * copy whose address was not replaced would send the production address
	 * with a hash of its own, which the intermediary takes as a new
	 * application). A store with a hash may have sent its application (the
	 * ID is kept only since 2.9.16), so that store, like those, is asked to
	 * check it and send it again itself.
	 *
	 * Only a site whose environment type is production is concerned; WordPress
	 * gives that type to a site that does not set WP_ENVIRONMENT_TYPE.
	 *
	 * @since 3.4.3
	 *
	 * @param mixed $onboarding     Stored onboarding settings.
	 * @param mixed $application_id Stored application ID.
	 * @param mixed $site_hash      Stored site hash.
	 * @param mixed $gateway        Stored Paidy gateway settings.
	 * @param mixed $paygent_paidy  Stored wc-paygent-paidy setting.
	 * @return string|null 'send' (send it once), 'ask' (ask the store manager)
	 *                     or null (nothing to do).
	 */
	private static function stuck_application_kind( $onboarding, $application_id, $site_hash, $gateway, $paygent_paidy ) {
		if ( ! self::is_applied( $onboarding ) || ! empty( $application_id ) ) {
			return null;
		}
		// A store with API keys already takes Paidy (keys entered by hand),
		// and one with Paidy through Paygent does not need this application.
		if ( is_array( $gateway ) && ( ! empty( $gateway['api_public_key'] ) || ! empty( $gateway['test_api_public_key'] ) ) ) {
			return null;
		}
		if ( ! empty( $paygent_paidy ) ) {
			return null;
		}
		$environment = null === self::$environment_type ? wp_get_environment_type() : self::$environment_type;
		if ( 'production' !== $environment ) {
			return null;
		}
		if ( empty( $site_hash ) && self::is_complete_application( $onboarding ) && self::names_this_site( $onboarding ) ) {
			return 'send';
		}
		return 'ask';
	}

	/**
	 * Whether stored onboarding settings are at step 2 (saved as submitted).
	 *
	 * @since 3.4.3
	 *
	 * @param mixed $onboarding Stored onboarding settings.
	 * @return bool
	 */
	private static function is_applied( $onboarding ) {
		return is_array( $onboarding ) && isset( $onboarding['currentStep'] ) && self::STEP_APPLIED === absint( $onboarding['currentStep'] );
	}

	/**
	 * Whether an application has what the wizard's form requires.
	 *
	 * Rows saved by other versions can miss fields: the standalone plugin's
	 * 1.4.x stored the survey under other names.
	 *
	 * @since 3.4.3
	 *
	 * @param array $onboarding Stored onboarding settings.
	 * @return bool
	 */
	private static function is_complete_application( $onboarding ) {
		$settings = self::paidy_sanitize_on_boarding_settings( $onboarding );
		foreach ( self::REQUIRED_FIELDS as $field ) {
			if ( '' === trim( (string) $settings[ $field ] ) ) {
				return false;
			}
		}
		if ( 'no' === $settings['securitySurvey01RadioControl'] && '' === trim( $settings['securitySurvey01TextControl'] ) ) {
			return false;
		}
		$measures = $settings['securitySurvey11CheckControl'] || $settings['securitySurvey12CheckControl']
			|| $settings['securitySurvey13CheckControl'] || $settings['securitySurvey14CheckControl'];
		return $measures || '' !== trim( $settings['securitySurvey10TextAreaControl'] );
	}

	/**
	 * Whether an application names this site's host, which is what it sends
	 * as the site URL.
	 *
	 * @since 3.4.3
	 *
	 * @param array $onboarding Stored onboarding settings.
	 * @return bool
	 */
	private static function names_this_site( $onboarding ) {
		$host = isset( $onboarding['storeUrl'] ) ? wp_parse_url( (string) $onboarding['storeUrl'], PHP_URL_HOST ) : null;
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		// The form takes it from home_url(), which plugins can filter.
		foreach ( array( home_url(), get_option( 'home' ) ) as $url ) {
			$site_host = wp_parse_url( (string) $url, PHP_URL_HOST );
			if ( is_string( $site_host ) && 0 === strcasecmp( $host, $site_host ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether WooCommerce is loaded. This class is loaded without it, and
	 * the send and the wizard need it.
	 *
	 * @since 3.4.3
	 *
	 * @return bool
	 */
	private static function woocommerce_loaded() {
		return null === self::$woocommerce_loaded ? class_exists( 'WooCommerce', false ) : self::$woocommerce_loaded;
	}

	/**
	 * The stuck_application_kind() of the stored options.
	 *
	 * The onboarding settings come first: most stores never applied, and
	 * this runs on admin page views.
	 *
	 * @since 3.4.3
	 *
	 * @return string|null
	 */
	private static function current_stuck_kind() {
		$onboarding = get_option( self::ONBOARDING_OPTION );
		if ( ! self::is_applied( $onboarding ) ) {
			return null;
		}
		return self::stuck_application_kind(
			$onboarding,
			get_option( 'paidy_application_id' ),
			get_option( 'paidy_site_hash' ),
			get_option( 'woocommerce_paidy_settings' ),
			get_option( 'wc-paygent-paidy' )
		);
	}

	/**
	 * Whether this request is a store manager opening an admin page.
	 *
	 * The admin_init action also runs for AJAX (a shopper's included),
	 * admin-post.php and form posts, as paidy_redirect_to_wizard() notes.
	 *
	 * @since 3.4.3
	 *
	 * @return bool
	 */
	private static function is_admin_page_view() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		return 'get' === $method
			&& ! wp_doing_ajax()
			&& ! ( isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'] )
			&& ! is_network_admin()
			&& current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Schedules the one-time send of an application that was never sent.
	 *
	 * Scheduled when a store manager opens the admin, so someone sees the
	 * notice, and sent from WP-Cron, so no admin page waits for the request.
	 * Not while applications are paused; it is scheduled once they resume.
	 *
	 * @since 3.4.3
	 */
	public static function maybe_schedule_resend() {
		if ( ! self::application_enabled() || ! self::woocommerce_loaded() || ! self::is_admin_page_view() || 'send' !== self::current_stuck_kind() ) {
			return;
		}
		if ( false !== get_option( self::RESEND_OPTION, false ) || false !== wp_next_scheduled( self::RESEND_HOOK ) ) {
			return;
		}
		$scheduled = wp_schedule_single_event( time(), self::RESEND_HOOK, array(), true );
		// Two requests at once: the other one scheduled it.
		if ( is_wp_error( $scheduled ) && 'duplicate_event' !== $scheduled->get_error_code() ) {
			wc_get_logger()->warning(
				'Paidy onboarding: could not schedule the send of the saved application: ' . $scheduled->get_error_message(),
				array( 'source' => 'paidy-wc' )
			);
		}
	}

	/**
	 * Sends an application that was saved as submitted but never sent, once.
	 *
	 * The record is created first with INSERT IGNORE, so of two runs at once
	 * only one sends, and a store is never sent again while it exists. The
	 * options are then read from the database, since another request may
	 * have changed them. A failed send brings the application back to the
	 * filled-in form, unless the row changed during the send.
	 *
	 * @since 3.4.3
	 */
	public static function resend_stuck_application() {
		// WooCommerce deactivated or applications paused since it was
		// scheduled: it is scheduled again once they are back, as long as
		// nothing is recorded here.
		if ( ! self::woocommerce_loaded() || ! self::application_enabled() || ! self::claim_resend() ) {
			return;
		}
		$onboarding = self::read_stored_option( self::ONBOARDING_OPTION );
		$others     = array(
			self::read_stored_option( 'paidy_application_id' ),
			self::read_stored_option( 'paidy_site_hash' ),
			self::read_stored_option( 'woocommerce_paidy_settings' ),
			self::read_stored_option( 'wc-paygent-paidy' ),
		);
		if ( null === $onboarding || in_array( null, $others, true ) ) {
			self::finish_resend( array( 'status' => 'failed' ) );
			return;
		}
		if ( 'send' !== self::stuck_application_kind( $onboarding['value'], $others[0]['value'], $others[1]['value'], $others[2]['value'], $others[3]['value'] ) ) {
			// Applied, approved or given keys since it was scheduled, or not
			// to be sent as it is (this request can see another home URL than
			// the one that scheduled it); resend_notice() asks about the last.
			self::finish_resend( array( 'status' => 'skipped' ) );
			return;
		}

		$settings  = self::paidy_sanitize_on_boarding_settings( $onboarding['value'] );
		$site_hash = self::get_or_create_site_hash();
		if ( '' !== $site_hash && self::send_apply_data_to_wcartws( $settings, $site_hash ) ) {
			self::finish_resend(
				array(
					'status'         => 'sent',
					'application_id' => (string) get_option( 'paidy_application_id', '' ),
				)
			);
			return;
		}

		$settings['currentStep'] = self::STEP_FORM;
		self::replace_stored_option( self::ONBOARDING_OPTION, $onboarding['raw'], $settings );
		self::finish_resend( array( 'status' => 'failed' ) );
	}

	/**
	 * Creates the send record, which only one run can do.
	 *
	 * The options API has no create-if-missing write (add_option() can
	 * overwrite a row another request just added), so this inserts it as
	 * JP4WC_Paidy_Card::move() does.
	 *
	 * @since 3.4.3
	 *
	 * @return bool Whether this run created it.
	 */
	private static function claim_resend() {
		global $wpdb;
		$record = maybe_serialize(
			array(
				'status' => 'sending',
				'time'   => time(),
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A create-if-missing write, which the options API has no call for; the cache is cleared below.
		$written = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::RESEND_OPTION, $record ) );
		self::forget_cached_option( self::RESEND_OPTION );
		return 1 === $written;
	}

	/**
	 * Stores the outcome of the send.
	 *
	 * @since 3.4.3
	 *
	 * @param array $record Status and, once sent, the application ID.
	 */
	private static function finish_resend( array $record ) {
		$record['time'] = time();
		update_option( self::RESEND_OPTION, $record, false );
	}

	/**
	 * Reads an option from the database, past the object cache.
	 *
	 * The onboarding settings are autoloaded, so a cached copy can predate
	 * another request's write.
	 *
	 * @since 3.4.3
	 *
	 * @param string $name Option name.
	 * @return array|null `raw` (null for a missing row) and `value` (false for
	 *                    a missing row), or null when the read failed.
	 */
	private static function read_stored_option( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the row as stored, past a cached copy.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		if ( '' !== $wpdb->last_error ) {
			return null;
		}
		if ( null === $row ) {
			return array(
				'raw'   => null,
				'value' => false,
			);
		}
		return array(
			'raw'   => (string) $row->option_value,
			'value' => maybe_unserialize( $row->option_value ),
		);
	}

	/**
	 * Replaces an option only while its row still holds the value read.
	 *
	 * @since 3.4.3
	 *
	 * @param string      $name  Option name.
	 * @param string|null $raw   Stored value as read by read_stored_option().
	 * @param mixed       $value New value.
	 * @return bool Whether the row was replaced.
	 */
	private static function replace_stored_option( $name, $raw, $value ) {
		global $wpdb;
		if ( null === $raw ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A compare-and-swap, which the options API has no call for; the cache is cleared below.
		$written = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $value ), $name, $raw ) );
		self::forget_cached_option( $name );
		return 1 === $written;
	}

	/**
	 * Drops an option from the object cache after a write that bypassed the options API.
	 *
	 * @since 3.4.3
	 *
	 * @param string $name Option name.
	 */
	private static function forget_cached_option( $name ) {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $name ] ) ) {
			unset( $notoptions[ $name ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}

	/**
	 * Which notice about the application to show, if any.
	 *
	 * @since 3.4.3
	 *
	 * @return array|null `kind` (sent, failed or ask) and `application_id`.
	 */
	private static function resend_notice() {
		// Every notice is about an application on the form or under review;
		// this runs on admin page views, so most stores stop here.
		$onboarding = get_option( self::ONBOARDING_OPTION );
		$step       = is_array( $onboarding ) && isset( $onboarding['currentStep'] ) ? absint( $onboarding['currentStep'] ) : 0;
		if ( self::STEP_FORM !== $step && self::STEP_APPLIED !== $step ) {
			return null;
		}
		$record = get_option( self::RESEND_OPTION, false );
		// While applications are paused, only the result of a send that
		// succeeded shows: the others ask to send the application again.
		if ( ! self::application_enabled() && ( ! is_array( $record ) || ! isset( $record['status'] ) || 'sent' !== $record['status'] ) ) {
			return null;
		}
		if ( false === $record ) {
			$kind = self::current_stuck_kind();
			if ( 'ask' === $kind ) {
				return array(
					'kind'           => 'ask',
					'application_id' => '',
				);
			}
			// The send is scheduled but WP-Cron has not run it (WP-Cron off
			// with no server cron), which would leave the store stuck unseen.
			$scheduled = wp_next_scheduled( self::RESEND_HOOK );
			if ( 'send' === $kind && false !== $scheduled && time() > $scheduled + self::RESEND_STALE_AFTER ) {
				return array(
					'kind'           => 'failed',
					'application_id' => '',
				);
			}
			return null;
		}
		$status = is_array( $record ) && isset( $record['status'] ) ? $record['status'] : '';
		// The scheduled run did not send it. If it still waits, it is never
		// sent automatically now, so the store manager is asked.
		if ( 'skipped' === $status ) {
			return null === self::current_stuck_kind() ? null : array(
				'kind'           => 'ask',
				'application_id' => '',
			);
		}
		if ( 'sent' === $status ) {
			return array(
				'kind'           => 'sent',
				'application_id' => isset( $record['application_id'] ) ? (string) $record['application_id'] : '',
			);
		}
		$stale = 'sending' === $status && isset( $record['time'] ) && time() > (int) $record['time'] + self::RESEND_STALE_AFTER;
		if ( 'failed' !== $status && ! $stale ) {
			return null;
		}
		// Only while the application still waits to be sent.
		if ( self::STEP_APPLIED === $step && ! empty( get_option( 'paidy_application_id' ) ) ) {
			return null;
		}
		return array(
			'kind'           => 'failed',
			'application_id' => '',
		);
	}

	/**
	 * Shows the notice about an application that was never sent.
	 *
	 * @since 3.4.3
	 */
	public static function render_resend_notice() {
		if ( ! self::woocommerce_loaded() || ! self::can_apply() ) {
			return;
		}
		$notice = self::resend_notice();
		if ( null === $notice ) {
			return;
		}
		$texts = self::with_bundled_translation(
			static function () use ( $notice ) {
				$button = __( 'Check and send the application', 'woocommerce-for-japan' );
				switch ( $notice['kind'] ) {
					case 'sent':
						return array(
							'class'   => 'notice-success',
							'message' => sprintf(
								/* translators: %s: Paidy application ID. */
								__( 'No application ID had been saved for your Paidy application, so the saved application was sent. Application ID: %s', 'woocommerce-for-japan' ),
								$notice['application_id']
							),
							'button'  => '',
							'close'   => __( 'Close', 'woocommerce-for-japan' ),
						);
					case 'failed':
						return array(
							'class'   => 'notice-error',
							'message' => __( 'The saved Paidy application could not be sent. Please check the application in Easy Paidy payment setup and send it again.', 'woocommerce-for-japan' ),
							'button'  => $button,
							'close'   => __( 'Close', 'woocommerce-for-japan' ),
						);
					default:
						return array(
							'class'   => 'notice-warning',
							'message' => __( 'No application ID is saved for your Paidy application, so it cannot be confirmed that the application reached Paidy. Please check the application in Easy Paidy payment setup and send it again.', 'woocommerce-for-japan' ),
							'button'  => $button,
							'close'   => __( 'Close', 'woocommerce-for-japan' ),
						);
				}
			}
		);

		echo '<div class="notice ' . esc_attr( $texts['class'] ) . ' jp4wc-paidy-application-notice"><p>' . esc_html( $texts['message'] ) . '</p><p>';
		if ( '' !== $texts['button'] ) {
			echo '<a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::REOPEN_ACTION ), self::REOPEN_ACTION ) ) . '">' . esc_html( $texts['button'] ) . '</a> ';
		}
		echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION ) ) . '">' . esc_html( $texts['close'] ) . '</a></p></div>';
	}

	/**
	 * Brings an application that was never sent back to the filled-in form
	 * and opens the wizard, where the store manager sends it.
	 *
	 * While applications are paused it only opens the wizard: a link shown
	 * before the pause must not use up the automatic send.
	 *
	 * @since 3.4.3
	 */
	public static function handle_reopen_application() {
		self::check_notice_request( self::REOPEN_ACTION );
		if ( ! self::application_enabled() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding' ) );
			exit;
		}
		// Written only while the row still holds what was read: the review
		// result can arrive meanwhile, and step 1 must not replace it.
		$onboarding = self::read_stored_option( self::ONBOARDING_OPTION );
		if ( null !== $onboarding && self::is_applied( $onboarding['value'] ) && empty( get_option( 'paidy_application_id' ) ) ) {
			$settings                = $onboarding['value'];
			$settings['currentStep'] = self::STEP_FORM;
			self::replace_stored_option( self::ONBOARDING_OPTION, $onboarding['raw'], $settings );
		}
		self::finish_resend( array( 'status' => 'reopened' ) );
		// The store manager sends it now; a send WP-Cron has not run yet is not needed.
		wp_clear_scheduled_hook( self::RESEND_HOOK );
		wp_safe_redirect( admin_url( 'admin.php?page=wc-admin&path=%2Fpaidy-on-boarding' ) );
		exit;
	}

	/**
	 * Closes the notice about the application.
	 *
	 * @since 3.4.3
	 */
	public static function handle_dismiss_resend_notice() {
		self::check_notice_request( self::DISMISS_ACTION );
		$record = get_option( self::RESEND_OPTION, array() );
		$record = is_array( $record ) ? $record : array();
		// While applications are paused, only the result of a send that
		// succeeded shows. Closing another one, shown before the pause, must
		// not use up the automatic send.
		if ( self::application_enabled() || ( isset( $record['status'] ) && 'sent' === $record['status'] ) ) {
			self::finish_resend( array_merge( $record, array( 'status' => 'dismissed' ) ) );
		}
		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url() );
		exit;
	}

	/**
	 * Whether the current user can send the application from the wizard.
	 *
	 * The wizard opens with manage_woocommerce, but it saves through
	 * /wp/v2/settings, which needs manage_options. A user without it could
	 * bring the application back to the form and hide the notice, and then
	 * not send it.
	 *
	 * @since 3.4.3
	 *
	 * @return bool
	 */
	private static function can_apply() {
		return current_user_can( 'manage_woocommerce' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Stops a notice link that is not the store manager's own.
	 *
	 * @since 3.4.3
	 *
	 * @param string $action Nonce action of the link.
	 */
	private static function check_notice_request( $action ) {
		if ( ! self::can_apply() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to update settings.', 'woocommerce-for-japan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Builds texts with the bundled translation as the fallback.
	 *
	 * The notice must read in Japanese before translate.wordpress.org has its
	 * strings. jp4wc_with_bundled_translation() is in the main file, which can
	 * be an earlier version's during an update.
	 *
	 * @since 3.4.3
	 *
	 * @param callable $callback Builds the texts.
	 * @return mixed What the callback returns.
	 */
	private static function with_bundled_translation( callable $callback ) {
		return function_exists( 'jp4wc_with_bundled_translation' ) ? jp4wc_with_bundled_translation( $callback ) : $callback();
	}
}
