<?php
/**
 * JP4WC Delivery Blocks Integration
 *
 * @package JP4WC\Blocks
 */

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
	return;
}

/**
 * Class for integrating delivery date and time fields with WooCommerce Blocks.
 * Uses WooCommerce Additional Checkout Fields API (no custom React components needed).
 */
class JP4WC_Delivery_Blocks_Integration implements IntegrationInterface {

	/**
	 * Prevent duplicate initialization.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Prevent duplicate field registration.
	 *
	 * @var bool
	 */
	private $fields_registered = false;

	/**
	 * The current time, for tests only: null in production, where
	 * get_today_by_deadline() reads current_datetime().
	 *
	 * @since 3.4.1
	 *
	 * @var DateTimeImmutable|null
	 */
	private static $now = null;

	/**
	 * The WooCommerce version, for tests only: null in production, where
	 * fields_can_be_hidden() reads WC_VERSION.
	 *
	 * @since 3.4.1
	 *
	 * @var string|null
	 */
	private static $wc_version = null;

	/**
	 * The first WooCommerce version whose additional checkout fields take a
	 * condition (JSON Schema) for `hidden`, evaluated by the Store API and by
	 * the Checkout block.
	 *
	 * @since 3.4.1
	 */
	private const CONDITIONAL_FIELDS_WC_VERSION = '9.9.0';

	/**
	 * The order meta keys WooCommerce saves the delivery fields under.
	 *
	 * @since 3.4.1
	 */
	private const ORDER_META_KEYS = array(
		'_wc_other/jp4wc/delivery-date',
		'_wc_other/jp4wc/delivery-time',
	);

	/**
	 * The name of the integration.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'jp4wc-delivery';
	}

	/**
	 * When called invokes any initialization/setup for the integration.
	 * NOTE: Field registration happens earlier in woocommerce_init hook (see class-jp4wc.php).
	 */
	public function initialize() {
		// Prevent duplicate initialization.
		if ( $this->initialized ) {
			$this->log_info( 'Already initialized - skipping' );
			return;
		}
		$this->initialized = true;

		// Check if Additional Checkout Fields API is available (WooCommerce 9.3+).
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$this->log_info( 'Additional Checkout Fields API not available - skipping Block integration' );
			return;
		}

		// DO NOT register fields here - they are registered earlier in woocommerce_init hook.
		// This ensures fields are available to the frontend before blocks are initialized.

		// Hide WooCommerce's default display of additional fields (we use our own).
		add_filter( 'woocommerce_order_get_formatted_meta_data', array( $this, 'hide_additional_fields_from_order_meta' ), 10, 2 );
	}

	/**
	 * Returns an array of script handles to enqueue in the frontend context.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array();
	}

	/**
	 * Returns an array of script handles to enqueue in the editor context.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * An array of key, value pairs of data made available to the block on the client side.
	 *
	 * @return array
	 */
	public function get_script_data() {
		return array();
	}

	/**
	 * Register additional checkout fields using WooCommerce Additional Checkout Fields API.
	 * This automatically creates the UI in the checkout block.
	 */
	public function register_checkout_fields() {
		// Prevent duplicate registration.
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$this->log_info( 'ERROR: woocommerce_register_additional_checkout_field function not found' );
			return;
		}

		// CRITICAL: Check if woocommerce_blocks_loaded has run.
		// If not, the CheckoutFields class won't be available yet.
		$blocks_loaded = did_action( 'woocommerce_blocks_loaded' );
		if ( ! $blocks_loaded ) {
			$this->log_info( 'Blocks not loaded yet - adding hook to woocommerce_blocks_loaded' );
			add_action(
				'woocommerce_blocks_loaded',
				array( $this, 'register_checkout_fields' ),
				10
			);
			return;
		}

		// Verify CheckoutFields class is available.
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields' ) ) {
			$this->log_info( 'ERROR: CheckoutFields class not found even after woocommerce_blocks_loaded' );
			return;
		}

		// Verify Package container is available.
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Package' ) ) {
			$this->log_info( 'ERROR: Package class not found' );
			return;
		}

		// Get delivery date options (excludes the "unspecified" entry — that is passed as placeholder).
		$delivery_dates            = $this->get_delivery_date_options();
		$delivery_date_placeholder = $this->get_unspecified_date_label();
		$time_zones                = $this->get_time_zone_options();
		$delivery_time_placeholder = $this->get_unspecified_time_label();

		// Hide both fields when the cart needs no shipping (#370).
		$hidden     = $this->fields_can_be_hidden() ? $this->hidden_without_shipping() : null;
		$registered = false;

		// Register delivery date field as select.
		if ( get_option( 'wc4jp-delivery-date' ) && ! empty( $delivery_dates ) ) {
			$date_required = get_option( 'wc4jp-delivery-date-required' ) === '1';
			$date_args     = array(
				'id'            => 'jp4wc/delivery-date',
				'label'         => __( 'Preferred delivery date', 'woocommerce-for-japan' ),
				'location'      => 'order',
				'type'          => 'select',
				'options'       => $delivery_dates,
				'required'      => $date_required,
				'show_in_order' => true,
			);
			// When not required, use the admin-configured "unspecified" text as the WC placeholder
			// (WooCommerce always prepends { value: '', label: placeholder } to the options list).
			// Setting default '' means that placeholder option is pre-selected on page load.
			if ( ! $date_required ) {
				$date_args['placeholder'] = $delivery_date_placeholder;
				$date_args['default']     = '';
			}
			if ( null !== $hidden ) {
				$date_args['hidden'] = $hidden;
			}
			try {
				woocommerce_register_additional_checkout_field( $date_args );
				$registered = true;
			} catch ( \Exception $e ) {
				$this->log_info( 'ERROR registering delivery date field: ' . $e->getMessage() );
			}
		} else {
			$this->log_debug( 'Delivery date field NOT registered. Option: ' . get_option( 'wc4jp-delivery-date' ) . ', Dates: ' . count( $delivery_dates ) );
		}

		// Register delivery time field as select.
		if ( get_option( 'wc4jp-delivery-time-zone' ) && ! empty( $time_zones ) ) {
			$time_required = get_option( 'wc4jp-delivery-time-zone-required' ) === '1';
			$time_args     = array(
				'id'            => 'jp4wc/delivery-time',
				'label'         => __( 'Delivery Time Zone', 'woocommerce-for-japan' ),
				'location'      => 'order',
				'type'          => 'select',
				'options'       => $time_zones,
				'required'      => $time_required,
				'show_in_order' => true,
			);
			// When not required, use the admin-configured "unspecified" text as the WC placeholder.
			if ( ! $time_required ) {
				$time_args['placeholder'] = $delivery_time_placeholder;
				$time_args['default']     = '';
			}
			if ( null !== $hidden ) {
				$time_args['hidden'] = $hidden;
			}
			try {
				woocommerce_register_additional_checkout_field( $time_args );
				$registered = true;
			} catch ( \Exception $e ) {
				$this->log_info( 'ERROR registering delivery time field: ' . $e->getMessage() );
			}
		} else {
			$this->log_debug( 'Delivery time field NOT registered. Option: ' . get_option( 'wc4jp-delivery-time-zone' ) . ', Zones: ' . count( $time_zones ) );
		}

		// Keep a hidden field's value out of the order (#370).
		if ( null !== $hidden && $registered ) {
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'clear_hidden_fields_from_order' ), 10, 2 );
		}

		// Keep the saved values when an order is updated in the admin (#368).
		// After WooCommerce adds the fields to the order edit form (priority 10).
		if ( $registered ) {
			add_filter( 'woocommerce_admin_shipping_fields', array( __CLASS__, 'keep_saved_value_in_admin_options' ), 20, 3 );
		}

		// Flag already set at the beginning of this method.
		$this->fields_registered = true;
	}

	/**
	 * Whether the delivery fields can be hidden for a cart that needs no
	 * shipping.
	 *
	 * WooCommerce 9.9 added conditions (JSON Schema) to `hidden` and
	 * `required`. Earlier versions must not get one: they do not check
	 * `hidden` (9.8 took conditions only under an experimental `rules` key),
	 * so an array there could hide the field in the Checkout block for every
	 * cart. With those versions the fields show as they always did.
	 *
	 * @since 3.4.1
	 *
	 * @return bool
	 */
	private function fields_can_be_hidden() {
		$version = null !== self::$wc_version ? self::$wc_version : ( defined( 'WC_VERSION' ) ? WC_VERSION : '' );
		return is_string( $version ) && '' !== $version && version_compare( $version, self::CONDITIONAL_FIELDS_WC_VERSION, '>=' );
	}

	/**
	 * The condition that hides a delivery field: the cart needs no shipping.
	 *
	 * That is when the Checkout block shows no shipping address or options
	 * (WC_Cart::needs_shipping(): only virtual products, shipping turned off
	 * for the store, or no shipping method set up). The classic checkout
	 * hides the fields only when every product is virtual.
	 *
	 * The condition starts at `cart`, the form every version from 9.9 reads
	 * the same way: 9.9 always evaluates it as the `properties` of the
	 * document, and 10.0 does so when it starts with `cart`, `checkout` or
	 * `customer` (a full schema with `type` at the top is evaluated as it
	 * is from 10.0, but is an invalid schema for 9.9, which then shows the
	 * field). Every document carries `cart`, empty while the client loads,
	 * and `needs_shipping` is required, so a cart without it fails the
	 * condition and the field stays visible instead of hidden for every
	 * cart. WooCommerce never requires a hidden field
	 * (CheckoutFields::is_required_field()), so `required` stays a boolean.
	 *
	 * @since 3.4.1
	 *
	 * @return array JSON Schema properties evaluated against WooCommerce's checkout document.
	 */
	private function hidden_without_shipping() {
		return array(
			'cart' => array(
				'type'       => 'object',
				'required'   => array( 'needs_shipping' ),
				'properties' => array(
					'needs_shipping' => array( 'const' => false ),
				),
			),
		);
	}

	/**
	 * Remove the delivery fields from an order whose cart needs no shipping.
	 *
	 * The Checkout block keeps a value chosen while the cart needed shipping
	 * and still posts it once the field is hidden, and WooCommerce saves the
	 * values of hidden fields unless its experimental blocks are turned on
	 * (CheckoutTrait::resolve_and_persist_additional_fields()), so an order
	 * of a PDF alone would carry a delivery date. This action runs after
	 * WooCommerce saved the fields and before it saves the order.
	 *
	 * Only for the checkout route: the order payment route (/checkout/<id>)
	 * fires the same action with a cart that has nothing to do with the
	 * order. The cart test is the one the hidden condition reads, since
	 * WooCommerce takes cart.needs_shipping from WC_Cart::needs_shipping().
	 *
	 * @since 3.4.1
	 *
	 * @param WC_Order        $order   Order object.
	 * @param WP_REST_Request $request Request object.
	 */
	public static function clear_hidden_fields_from_order( $order, $request ) {
		if ( ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request ) {
			return;
		}
		// Both Store API namespaces, in any case, as WordPress matches routes.
		if ( ! preg_match( '#^/wc/store(?:/v1)?/checkout/?$#iD', $request->get_route() ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->needs_shipping() ) {
			return;
		}
		foreach ( self::ORDER_META_KEYS as $key ) {
			$order->delete_meta_data( $key );
		}
	}

	/**
	 * Offer an order's saved delivery date and time on the order edit form.
	 *
	 * WooCommerce puts the delivery fields on the shipping edit form of the
	 * order edit screen (CheckoutFieldsAdmin::admin_order_fields()) as
	 * selects whose options are the registered ones: the dates that can be
	 * chosen today and the time zones set up now. A date chosen at checkout
	 * leaves that list as the days go by, and a time zone leaves it when the
	 * setting changes. No option is then selected, the browser posts the
	 * first one, and WooCommerce saves it without checking it against the
	 * options (WC_Meta_Box_Order_Data::save()), so updating the order for
	 * any reason replaced the customer's choice with the first option.
	 *
	 * The saved value is added as the first option, labelled as it is
	 * saved, as WooCommerce shows a value it has no option for. Fields are
	 * told apart by their `id`: WooCommerce may change the array keys.
	 *
	 * @since 3.4.2
	 *
	 * @param array              $fields  The shipping fields of the order edit screen.
	 * @param WC_Order|bool|null $order   The order.
	 * @param string             $context The context of the fields (view or edit).
	 * @return array
	 */
	public static function keep_saved_value_in_admin_options( $fields, $order = null, $context = 'edit' ) {
		if ( 'edit' !== $context || ! is_array( $fields ) ) {
			return $fields;
		}

		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['id'], $field['type'], $field['options'], $field['value'] ) ) {
				continue;
			}
			if ( ! in_array( $field['id'], self::ORDER_META_KEYS, true ) || 'select' !== $field['type'] || ! is_array( $field['options'] ) ) {
				continue;
			}

			$value = $field['value'];
			if ( ! is_string( $value ) || '' === $value || array_key_exists( $value, $field['options'] ) ) {
				continue;
			}

			$fields[ $key ]['options'] = array( $value => $value ) + $field['options'];
		}

		return $fields;
	}

	/**
	 * Validate delivery fields on checkout for Store API.
	 * Note: This hook is called during total calculation, not just final checkout.
	 * We should NOT throw exceptions here as it causes 500 errors during intermediate updates.
	 *
	 * @param WC_Order        $order   Order object.
	 * @param WP_REST_Request $request Request object.
	 */
	public function validate_on_checkout( $order, $request ) {

		// Get additional_fields from request.
		$additional_fields = $request->get_param( 'additional_fields' );

		if ( ! is_array( $additional_fields ) ) {
			return;
		}
	}

	/**
	 * Validate additional field value.
	 * NOTE: This is called during total calculations too, not just final checkout.
	 * We need to check if this is a final checkout submission before validating.
	 *
	 * @param bool   $is_valid Whether the field is valid.
	 * @param string $key      The field key.
	 * @param mixed  $value    The field value.
	 * @return bool|WP_Error True if valid, WP_Error if not.
	 */
	public function validate_additional_field( $is_valid, $key, $value ) {
		// Check if this is a calc_totals request.
		if ( isset( $_GET['__experimental_calc_totals'] ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_GET['_locale'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells the Store API request type apart; nothing is read or saved from it.
			$this->log_info( 'Skipping validation - this is a calc_totals request' );
			return $is_valid;
		}

		// Validate delivery date if required.
		if ( 'jp4wc/delivery-date' === $key ) {
			$is_required = get_option( 'wc4jp-delivery-date-required' ) === '1';

			if ( $is_required ) {
				// Check if value is null, empty string, or '0'.
				if ( is_null( $value ) || '' === $value || '0' === $value ) {
					$this->log_info( 'Delivery date validation FAILED - returning WP_Error' );
					return new WP_Error(
						'invalid_delivery_date',
						__( 'Please select a delivery date.', 'woocommerce-for-japan' )
					);
				}
			}
		}

		// Validate delivery time if required.
		if ( 'jp4wc/delivery-time' === $key ) {
			$is_required = get_option( 'wc4jp-delivery-time-zone-required' ) === '1';

			if ( $is_required ) {
				// Check if value is null, empty string, or '0'.
				if ( is_null( $value ) || '' === $value || '0' === $value ) {
					return new WP_Error(
						'invalid_delivery_time',
						__( 'Please select a delivery time zone.', 'woocommerce-for-japan' )
					);
				}
			}
		}
		return $is_valid;
	}

	/**
	 * Get delivery date options in the format required by Additional Checkout Fields API.
	 *
	 * @return array Array of options with 'value' and 'label' keys.
	 */
	private function get_delivery_date_options() {
		$options = array();
		// Note: the "unspecified" option is NOT added here.
		// It is passed as the `placeholder` parameter to woocommerce_register_additional_checkout_field,
		// so WooCommerce renders it as the pre-selected first option with value ''.

		// Get delivery settings.
		$delivery_deadline = get_option( 'wc4jp-delivery-deadline' );
		$start_date_offset = max( 0, (int) get_option( 'wc4jp-start-date' ) );
		$reception_period  = jp4wc_get_delivery_reception_period();
		$holiday           = $this->get_holiday_term( get_option( 'wc4jp-holiday-start-date' ), get_option( 'wc4jp-holiday-end-date' ) );
		$no_ship_weekdays  = $this->get_no_ship_weekdays();
		$show_day_of_week  = get_option( 'wc4jp-day-of-week' );

		// Calculate start date.
		$today     = $this->get_today_by_deadline( $delivery_deadline );
		$start_day = $this->get_first_shipping_day( $today, $holiday, $no_ship_weekdays );

		if ( $start_date_offset > 0 ) {
			$start_day = date_i18n( 'Y-m-d', strtotime( $start_day . ' +' . $start_date_offset . ' days' ) );
		}

		// Week names.
		$week = array(
			__( 'Sun', 'woocommerce-for-japan' ),
			__( 'Mon', 'woocommerce-for-japan' ),
			__( 'Tue', 'woocommerce-for-japan' ),
			__( 'Wed', 'woocommerce-for-japan' ),
			__( 'Thr', 'woocommerce-for-japan' ),
			__( 'Fri', 'woocommerce-for-japan' ),
			__( 'Sat', 'woocommerce-for-japan' ),
		);

		// Generate date options. The list ends where the reception period
		// ends; the days that would ship in the holiday are left out.
		for ( $i = 0; $i <= $reception_period; $i++ ) {
			if ( ! $this->is_shipped_in_holiday( $start_day, $start_date_offset, $holiday, $no_ship_weekdays ) ) {
				$timestamp    = strtotime( $start_day );
				$value_date   = date_i18n( 'Y-m-d', $timestamp );
				$display_date = date_i18n( __( 'Y/m/d', 'woocommerce-for-japan' ), $timestamp );

				if ( $show_day_of_week ) {
					$week_name = $week[ date_i18n( 'w', $timestamp ) ];
					// translators: %s: The day of the week (e.g., Mon, Tue, Wed).
					$display_date = $display_date . sprintf( __( '(%s)', 'woocommerce-for-japan' ), $week_name );
				}

				$options[] = array(
					'value' => $value_date,
					'label' => $display_date,
				);
			}

			$start_day = date_i18n( 'Y-m-d', strtotime( $start_day . ' +1 day' ) );
		}

		return $options;
	}

	/**
	 * Get time zone options in the format required by Additional Checkout Fields API.
	 *
	 * @return array Array of options with 'value' and 'label' keys.
	 */
	private function get_time_zone_options() {
		$options           = array();
		$time_zone_setting = get_option( 'wc4jp_time_zone_details' );

		// Note: the "unspecified" option is NOT added here.
		// It is passed as the `placeholder` parameter to woocommerce_register_additional_checkout_field.

		// The "Morning" option comes first, ahead of the configured time zones.
		$morning_label = jp4wc_get_delivery_time_morning_label();
		if ( '' !== $morning_label ) {
			$options[] = array(
				'value' => $morning_label,
				'label' => $morning_label,
			);
		}

		if ( empty( $time_zone_setting ) || ! is_array( $time_zone_setting ) ) {
			return $options;
		}

		// Add time zone options.
		foreach ( $time_zone_setting as $time_zone ) {
			if ( ! isset( $time_zone['start_time'] ) || ! isset( $time_zone['end_time'] ) ) {
				continue;
			}

			$value = $time_zone['start_time'] . '-' . $time_zone['end_time'];
			$label = $time_zone['start_time'] . __( '-', 'woocommerce-for-japan' ) . $time_zone['end_time'];

			$options[] = array(
				'value' => $value,
				'label' => $label,
			);
		}

		return $options;
	}

	/**
	 * Get the "unspecified date" label configured in admin settings.
	 *
	 * @return string
	 */
	private function get_unspecified_date_label() {
		$label = get_option( 'wc4jp-unspecified-date' );
		return ! empty( $label ) ? $label : __( 'Not specified', 'woocommerce-for-japan' );
	}

	/**
	 * Get the "unspecified time" label configured in admin settings.
	 *
	 * @return string
	 */
	private function get_unspecified_time_label() {
		$label = get_option( 'wc4jp-unspecified-time' );
		return ! empty( $label ) ? $label : __( 'Not specified', 'woocommerce-for-japan' );
	}

	/**
	 * Calculate today based on delivery deadline.
	 *
	 * The deadline is a time of day in the site's time zone, so it is put on
	 * the site's date and compared with the current time there, and the next
	 * day is the site's next date. Until 3.4.1 the deadline was put on PHP's
	 * date, which WordPress keeps in UTC: between 0:00 and 9:00 in Japan the
	 * deadline then always looked passed, and the "next day" taken from the
	 * UTC date was the site's today (#371).
	 *
	 * An empty or unreadable deadline counts as passed, as it always has.
	 * This copy and JP4WC_Delivery::jp4wc_set_by_delivery_deadline() decide
	 * the same way.
	 *
	 * @param string $delivery_deadline Delivery deadline time.
	 * @return string Today's date in Y-m-d format.
	 */
	private function get_today_by_deadline( $delivery_deadline ) {
		$timezone = wp_timezone();
		$now      = ( null !== self::$now ? self::$now : current_datetime() )->setTimezone( $timezone );
		$deadline = false;
		if ( is_string( $delivery_deadline ) && '' !== trim( $delivery_deadline ) ) {
			$deadline = date_create_immutable( $now->format( 'Y-m-d' ) . ' ' . trim( $delivery_deadline ), $timezone );
		}
		if ( false === $deadline || $now > $deadline ) {
			// Midnight, not this time tomorrow: that time may not exist where
			// daylight saving time starts late in the evening.
			return $now->modify( 'tomorrow' )->format( 'Y-m-d' );
		}
		return $now->format( 'Y-m-d' );
	}

	/**
	 * The holiday term (祝日期間) as its first and last day, or null.
	 *
	 * Both dates have to be readable, and the start date may not be after
	 * the end date; anything else is no holiday. Until 3.4.1 the Checkout
	 * block ignored a term with an empty date, while the classic checkout
	 * read an empty or unreadable start date as a holiday until the end date
	 * (#381).
	 *
	 * This copy and JP4WC_Delivery::get_holiday_term() decide the same way.
	 *
	 * @since 3.4.1
	 *
	 * @param mixed $start_date The saved holiday start date.
	 * @param mixed $end_date   The saved holiday end date.
	 * @return string[]|null The first and the last day of the holiday, Y-m-d.
	 */
	private function get_holiday_term( $start_date, $end_date ) {
		$term = array();
		foreach ( array( $start_date, $end_date ) as $date ) {
			// date_create_immutable( '' ) would be the current time.
			if ( ! is_string( $date ) || '' === trim( $date ) ) {
				return null;
			}
			$day = date_create_immutable( trim( $date ), new DateTimeZone( 'UTC' ) );
			if ( false === $day ) {
				return null;
			}
			$term[] = $day->format( 'Y-m-d' );
		}
		return $term[0] <= $term[1] ? $term : null;
	}

	/**
	 * The no-ship weekdays (未出荷曜日), 0 for Sunday to 6 for Saturday.
	 *
	 * All seven cannot be followed and count as none: until 3.4.1 the loop
	 * that skipped them never ended.
	 *
	 * This copy and JP4WC_Delivery::get_no_ship_weekdays() decide the same way.
	 *
	 * @since 3.4.1
	 *
	 * @return int[]
	 */
	private function get_no_ship_weekdays() {
		$weekdays = array();
		foreach ( array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ) as $weekday => $name ) {
			if ( get_option( 'wc4jp-no-' . $name ) ) {
				$weekdays[] = $weekday;
			}
		}
		return 7 === count( $weekdays ) ? array() : $weekdays;
	}

	/**
	 * The first day the store ships on: the first day from today that is
	 * neither in the holiday nor a no-ship weekday.
	 *
	 * Until 3.4.1 only today was checked against the holiday, before the
	 * no-ship weekdays were skipped, so skipping them could land in a
	 * holiday that started later (#381).
	 *
	 * This copy and JP4WC_Delivery::get_first_shipping_day() decide the same way.
	 *
	 * @since 3.4.1
	 *
	 * @param string        $today            Today by the deadline, Y-m-d.
	 * @param string[]|null $holiday          The holiday from get_holiday_term().
	 * @param int[]         $no_ship_weekdays The weekdays from get_no_ship_weekdays().
	 * @return string The first shipping day, Y-m-d.
	 */
	private function get_first_shipping_day( $today, $holiday, $no_ship_weekdays ) {
		$utc = new DateTimeZone( 'UTC' );
		$day = date_create_immutable( $today, $utc );
		if ( false === $day ) {
			return $today;
		}
		// At most 13 steps: six no-ship weekdays in a row before the holiday,
		// the jump over it, and six more after it.
		for ( $i = 0; $i < 13; $i++ ) {
			$date = $day->format( 'Y-m-d' );
			if ( null !== $holiday && $date >= $holiday[0] && $date <= $holiday[1] ) {
				// A Y-m-d date that get_holiday_term() wrote.
				$day = ( new DateTimeImmutable( $holiday[1], $utc ) )->modify( '+1 day' );
			} elseif ( in_array( (int) $day->format( 'w' ), $no_ship_weekdays, true ) ) {
				$day = $day->modify( '+1 day' );
			} else {
				break;
			}
		}
		return $day->format( 'Y-m-d' );
	}

	/**
	 * Whether a delivery date would have to ship in the holiday.
	 *
	 * A parcel ships the start date's days (配達予約可能開始日) before its
	 * delivery date, moved back past any no-ship weekdays. Only the weekday
	 * decides that move, holiday or not: with the holiday from a no-ship
	 * Sunday, a parcel due to ship that Sunday ships on the Saturday before
	 * and its date stays. The days before the holiday stay too: a parcel
	 * shipped then can arrive in the holiday (#381).
	 *
	 * A date that cannot be read is not shipped in the holiday: the dates of
	 * the list come from date_i18n(), whose filter may change the digits,
	 * and new DateTimeImmutable() would throw on every request.
	 *
	 * This copy and JP4WC_Delivery::is_shipped_in_holiday() decide the same way.
	 *
	 * @since 3.4.1
	 *
	 * @param string        $delivery_date    The delivery date, Y-m-d.
	 * @param int           $offset           The start date, in days.
	 * @param string[]|null $holiday          The holiday from get_holiday_term().
	 * @param int[]         $no_ship_weekdays The weekdays from get_no_ship_weekdays().
	 * @return bool
	 */
	private function is_shipped_in_holiday( $delivery_date, $offset, $holiday, $no_ship_weekdays ) {
		if ( null === $holiday ) {
			return false;
		}
		$day = date_create_immutable( $delivery_date, new DateTimeZone( 'UTC' ) );
		if ( false === $day ) {
			return false;
		}
		$day = $day->modify( '-' . $offset . ' days' );
		// At most six weekdays are no-ship weekdays.
		for ( $i = 0; $i < 6; $i++ ) {
			if ( ! in_array( (int) $day->format( 'w' ), $no_ship_weekdays, true ) ) {
				break;
			}
			$day = $day->modify( '-1 day' );
		}
		$date = $day->format( 'Y-m-d' );
		return $date >= $holiday[0] && $date <= $holiday[1];
	}

	/**
	 * Hide additional checkout fields from WooCommerce's default order meta display.
	 * We use our own display logic instead.
	 *
	 * @param array    $formatted_meta Formatted meta data.
	 * @param WC_Order $order Order object.
	 * @return array Modified formatted meta data.
	 */
	public function hide_additional_fields_from_order_meta( $formatted_meta, $order ) {
		$fields_to_hide = array(
			'_wc_other/jp4wc/delivery-date',
			'_wc_other/jp4wc/delivery-time',
		);

		foreach ( $formatted_meta as $key => $meta ) {
			if ( in_array( $meta->key, $fields_to_hide, true ) ) {
				unset( $formatted_meta[ $key ] );
			}
		}

		return $formatted_meta;
	}

	/**
	 * Log informational message.
	 *
	 * @param string $message Message to log.
	 */
	private function log_info( $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$logger->info(
				'[JP4WC Delivery Blocks] ' . $message,
				array( 'source' => 'jp4wc_delivery_block' )
			);
		}
	}

	/**
	 * Log debug message — only outputs when WP_DEBUG is enabled.
	 *
	 * @param string $message Message to log.
	 */
	private function log_debug( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$logger->debug(
				'[JP4WC Delivery Blocks] ' . $message,
				array( 'source' => 'jp4wc_delivery_block' )
			);
		}
	}
}
