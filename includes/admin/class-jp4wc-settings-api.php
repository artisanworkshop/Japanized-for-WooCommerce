<?php
/**
 * REST API Controller for JP4WC Settings
 *
 * @package Japanized_For_WooCommerce
 * @version 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well: an earlier version's JP4WC::includes() may load this file through class-jp4wc-admin-settings.php (#266).
require_once dirname( __DIR__ ) . '/class-jp4wc-login-limiter.php';
require_once dirname( __DIR__ ) . '/class-jp4wc-security-hardening.php';
require_once dirname( __DIR__ ) . '/class-jp4wc-xmlrpc-guard.php';

/**
 * JP4WC_Settings_API class.
 */
class JP4WC_Settings_API extends WP_REST_Controller {

	/**
	 * Endpoint namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'jp4wc/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'settings';

	/**
	 * Prefix for options.
	 *
	 * @var string
	 */
	protected $prefix = 'wc4jp-';

	/**
	 * Register the routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'get_settings_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'update_settings_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
				),
			)
		);
	}

	/**
	 * Check if a given request has access to get settings.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_Error|bool
	 */
	public function get_settings_permissions_check( $request ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to view settings.', 'woocommerce-for-japan' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	/**
	 * Check if a given request has access to update settings.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_Error|bool
	 */
	public function update_settings_permissions_check( $request ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to update settings.', 'woocommerce-for-japan' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	/**
	 * Get all settings.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_settings( $request ) {
		$settings_keys = $this->get_all_setting_keys();
		$option_map    = $this->get_option_map();
		$settings      = array();

		// Settings that are on until turned off. Reporting them as '' would let the
		// first save of any tab turn them off (#218).
		$defaults = array(
			'security-scan' => '1',
		);
		// The login attempt limits: reported within their ranges, as they are used.
		foreach ( JP4WC_Login_Limiter::LIMITS as $option_name => $range ) {
			$defaults[ substr( $option_name, strlen( $this->prefix ) ) ] = (string) $range[0];
		}

		foreach ( $settings_keys as $key ) {
			$option_name      = isset( $option_map[ $key ] ) ? $option_map[ $key ] : $this->prefix . $key;
			$settings[ $key ] = get_option( $option_name, isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
		}

		$settings = $this->fill_cod_fee_settings_in_force( $settings );

		// The delivery term both checkouts use. An empty one is 7 there, and
		// the screen showed 14 for it without saving that (#372).
		$settings['reception-period'] = (string) jp4wc_get_delivery_reception_period( $settings['reception-period'] );

		// The time zone rows as the next save writes them, so the time fields
		// show a saved 9:00 as 09:00 (#382). The checkouts keep using the saved
		// rows until then.
		$time_zones            = get_option( 'wc4jp_time_zone_details', array() );
		$settings['timeZones'] = is_array( $time_zones ) ? jp4wc_normalize_delivery_time_zones( $time_zones ) : array();

		return rest_ensure_response( $settings );
	}

	/**
	 * Report the COD fee settings that are in force, not only the ones saved
	 * on this screen.
	 *
	 * The COD fee reads each of these settings from the `wc4jp-` option when
	 * that option exists and from what the COD gateway's own settings page
	 * saved until 3.5.1 otherwise (JP4WC_COD_Fee::get_cod_fee_settings(); that
	 * page kept the tax class in `jp4wc_tax_class_for_cod`). A store configured
	 * on the gateway page can have no `wc4jp-` options, and this endpoint used
	 * to report its settings as empty. The settings screen saves every value
	 * it was given, so saving any tab wrote those empty values back, and the
	 * empty `wc4jp-` options then took precedence over the gateway page:
	 * the fee name, amount and free-above amount were gone and no COD fee was
	 * charged (#218).
	 *
	 * Returning the values in force makes the first save keep them.
	 *
	 * @since 2.9.17
	 *
	 * @param array<string, mixed> $settings Settings as read from the `wc4jp-` options.
	 * @return array<string, mixed>
	 */
	private function fill_cod_fee_settings_in_force( array $settings ) {
		$gateway_settings = get_option( 'woocommerce_cod_settings', array() );
		$gateway_settings = is_array( $gateway_settings ) ? $gateway_settings : array();

		foreach ( array( 'extra_charge_name', 'extra_charge_amount', 'extra_charge_max_cart_value', 'extra_charge_calc_taxes' ) as $key ) {
			if ( null === get_option( $this->prefix . $key, null ) && isset( $gateway_settings[ $key ] ) && is_scalar( $gateway_settings[ $key ] ) ) {
				$settings[ $key ] = (string) $gateway_settings[ $key ];
			}
		}

		// The tax class the fee is charged at: the gateway page's when it has
		// one, and the standard rate ('') for one WooCommerce does not have,
		// such as `reduced-rate` where WooCommerce named its classes in
		// Japanese (#424). `not-required` is reported as it is, and the select
		// offers it then (#430).
		if ( method_exists( 'JP4WC_COD_Fee', 'get_tax_class_in_force' ) ) {
			$settings['extra_charge_tax_class'] = JP4WC_COD_Fee::get_tax_class_in_force( 'cod' );
		}

		return $settings;
	}

	/**
	 * Update settings.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( $request ) {
		$params         = $request->get_params();
		$allowed_keys   = $this->get_all_setting_keys();
		$allowed_keys[] = 'timeZones';
		$option_map     = $this->get_option_map();

		// Save each setting — only allow whitelisted keys.
		foreach ( $params as $key => $value ) {
			if ( ! in_array( $key, $allowed_keys, true ) ) {
				continue;
			}
			if ( 'timeZones' === $key ) {
				// A malformed value leaves the saved rows as they are: one that
				// is not an array, or one that holds no row (a single row object
				// instead of a list). Every tab posts the rows, so the rows are
				// sanitized and their times normalized, and none is dropped
				// (#382).
				if ( ! is_array( $value ) ) {
					continue;
				}
				$time_zones = jp4wc_normalize_delivery_time_zones( $value );
				if ( array() === $time_zones && array() !== $value ) {
					continue;
				}
				update_option( 'wc4jp_time_zone_details', $time_zones );
			} else {
				$option_name = isset( $option_map[ $key ] ) ? $option_map[ $key ] : $this->prefix . $key;
				if ( 'delivery-time-morning-label' === $key ) {
					// A malformed value leaves the saved label as it is.
					if ( ! is_string( $value ) ) {
						continue;
					}
					// Offered as a checkout option value and saved to orders as is.
					$value = sanitize_text_field( $value );
				}
				if ( in_array( $key, array( 'security-scan', 'login-limit', 'hide-rest-users', 'hide-user-names', 'disallow-file-edit', 'disable-xmlrpc', 'hide-recommendations', 'yen-suffix', 'cod-hide-for-pickup', 'atstore-hide-for-delivery' ), true ) ) {
					// Anything but on is off, the way the other checkboxes are saved.
					$value = ( '1' === $value || true === $value ) ? '1' : '';
				}
				if ( 'reception-period' === $key ) {
					// Saved as the checkouts read it: 7 for an empty field, within 0 to 365 (#372).
					$value = (string) jp4wc_get_delivery_reception_period( $value );
				}
				if ( 'extra_charge_tax_class' === $key ) {
					// One of WooCommerce's tax classes by its slug, `not-required`,
					// or '' for the standard rate; anything else leaves the saved
					// class as it is.
					if ( ! is_string( $value ) || ! method_exists( 'JP4WC_COD_Fee', 'get_fee_tax_class' ) || JP4WC_COD_Fee::get_fee_tax_class( $value ) !== $value ) {
						continue;
					}
					// Every tab posts it as the screen showed it: one left as it
					// was changes nothing, so a value the screen shows as the
					// standard rate, such as a class WooCommerce does not have,
					// stays as saved.
					if ( JP4WC_COD_Fee::get_tax_class_in_force( 'cod' ) === $value ) {
						continue;
					}
					// The fee reads the COD gateway page's tax class first, so a
					// class chosen here is saved there too when it has one (#424).
					if ( false !== get_option( 'jp4wc_tax_class_for_cod' ) ) {
						update_option( 'jp4wc_tax_class_for_cod', $value );
					}
				}
				if ( 'xmlrpc-allow' === $key ) {
					// One method or prefix per line; sanitize_text_field() would join the lines.
					$value = JP4WC_XMLRPC_Guard::normalize_allow_list( $value );
				}
				if ( isset( JP4WC_Login_Limiter::LIMITS[ $option_name ] ) ) {
					// Within its range; the default for anything that is not a number.
					list( $default, $min, $max ) = JP4WC_Login_Limiter::LIMITS[ $option_name ];
					$value                       = (string) JP4WC_Login_Limiter::clamp( $value, $default, $min, $max );
				}
				update_option( $option_name, $value );
			}
		}

		// Get updated settings.
		return $this->get_settings( $request );
	}

	/**
	 * Get the option name map for keys that use a non-default WP option name.
	 *
	 * Add-on plugins can use the `jp4wc_setting_option_map` filter to map
	 * their REST key (e.g. 'pro-cod') to their existing WP option name
	 * (e.g. 'jp4wc_pro_cod'), preserving backward compatibility.
	 *
	 * @since 2.9.5
	 * @return array Map of key => full WP option name.
	 */
	private function get_option_map() {
		/**
		 * Filters the map of REST setting keys to WordPress option names.
		 *
		 * @since 2.9.5
		 * @param array $map Associative array of key => wp_option_name.
		 */
		return apply_filters( 'jp4wc_setting_option_map', array() );
	}

	/**
	 * Get all setting keys.
	 *
	 * @return array
	 */
	private function get_all_setting_keys() {
		$keys = array(
			// General settings.
			'yomigana',
			'yomigana-required',
			'honorific-suffix',
			'company-name',
			'zip2address',
			'yahoo-app-id',
			'no-ja',
			'free-shipping',
			'custom-email-customer-name',
			'billing_postcode',
			'billing_state',
			'billing_city',
			'billing_address_1',
			'billing_address_2',
			'billing_phone',
			'security-scan',
			'login-limit',
			'login-limit-ip-attempts',
			'login-limit-user-attempts',
			'login-limit-lockout-minutes',
			'hide-rest-users',
			'hide-user-names',
			'disallow-file-edit',
			'disable-xmlrpc',
			'xmlrpc-allow',
			'hide-recommendations',
			'yen-suffix',
			// Shipment settings.
			'delivery-date',
			'delivery-date-required',
			'start-date',
			'reception-period',
			'unspecified-date',
			'delivery-deadline',
			'no-mon',
			'no-tue',
			'no-wed',
			'no-thu',
			'no-fri',
			'no-sat',
			'no-sun',
			'holiday-start-date',
			'holiday-end-date',
			'delivery-time-zone',
			'delivery-time-zone-required',
			'unspecified-time',
			'delivery-time-morning',
			'delivery-time-morning-label',
			'date-format',
			'day-of-week',
			'delivery-notification-email',
			// Payment settings.
			'bankjp',
			'postofficebank',
			'atstore',
			'atstore-hide-for-delivery',
			'cod2',
			'cod-hide-for-pickup',
			'extra_charge_name',
			'extra_charge_amount',
			'extra_charge_max_cart_value',
			'extra_charge_calc_taxes',
			'extra_charge_tax_class',
			// Law settings.
			'law-shop-name',
			'law-company-name',
			'law-owner-name',
			'law-manager-name',
			'law-location',
			'law-contact',
			'law-tel',
			'law-price',
			'law-payment',
			'law-purchase',
			'law-delivery',
			'law-cost',
			'law-return',
			'law-special',
			// Affiliate settings.
			'affiliate-a8',
			'affiliate-a8-test',
			'affiliate-a8-pid',
			'affiliate-felmat',
			'affiliate-felmat-pid',
		);

		/**
		 * Filters the list of allowed setting keys for the REST API.
		 *
		 * Add-on plugins (e.g. jp4wc-pro) can use this filter to register
		 * additional setting keys so they are accepted by GET/POST /jp4wc/v1/settings.
		 *
		 * @since 2.9.5
		 * @param array $keys Whitelisted setting key suffixes (without the 'wc4jp-' prefix).
		 */
		return apply_filters( 'jp4wc_allowed_setting_keys', $keys );
	}
}
