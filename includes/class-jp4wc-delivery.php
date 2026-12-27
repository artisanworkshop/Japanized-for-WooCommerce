<?php
/**
 * Japanized for WooCommerce
 *
 * @version     2.9.0
 * @package     Admin Screen
 * @author      ArtisanWorkshop
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class for handling delivery-related functionality in WooCommerce for Japan.
 *
 * This class manages Japanese-specific delivery options and settings for WooCommerce,
 * including shipping date selection, delivery time slots, and address validation
 * specific to Japanese postal addresses.
 *
 * @package Japanized For WooCommerce
 * @since 1.0.0
 */
class JP4WC_Delivery {

	/**
	 * The current time, for tests only: null in production, where
	 * jp4wc_set_by_delivery_deadline() reads current_datetime().
	 *
	 * @since 3.4.1
	 *
	 * @var DateTimeImmutable|null
	 */
	private static $now = null;

	/**
	 * The order meta keys of the Checkout block's delivery fields, which
	 * WooCommerce prints itself (show_in_order).
	 *
	 * @since 3.4.2
	 */
	private const BLOCK_META_KEYS = array(
		'date' => '_wc_other/jp4wc/delivery-date',
		'time' => '_wc_other/jp4wc/delivery-time',
	);

	/**
	 * The IDs the Checkout block's delivery fields are registered with.
	 *
	 * @since 3.4.2
	 */
	private const BLOCK_FIELD_IDS = array(
		'date' => 'jp4wc/delivery-date',
		'time' => 'jp4wc/delivery-time',
	);

	/**
	 * The order meta keys of the classic checkout's delivery fields. The
	 * delivery inputs of the "Shipping Detail" box have the same IDs.
	 *
	 * @since 3.4.2
	 */
	private const CLASSIC_META_KEYS = array(
		'date' => 'wc4jp-delivery-date',
		'time' => 'wc4jp-delivery-time-zone',
	);

	/**
	 * __construct function.
	 *
	 * @access public
	 * @return void
	 */
	public function __construct() {
		// Show delivery date and time at checkout page.
		add_action( 'woocommerce_before_order_notes', array( $this, 'delivery_date_designation' ), 10 );
		// Save delivery date and time values to order.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_delivery_data_to_order' ), 10, 2 );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'update_order_meta' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'jp4wc_delivery_posted_data' ) );
		// Validate delivery date and time fields at checkout.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_date_time_checkout_field' ), 10, 2 );
		// Block checkout validation.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_delivery_fields_block_checkout' ), 10, 2 );
		// Show on order detail at thanks page (frontend).
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'frontend_order_timedate' ) );
		// Show on order detail email (frontend).
		add_filter( 'woocommerce_email_order_meta', array( $this, 'email_order_delivery_details' ), 10, 3 );
		// Shop Order functions — legacy post list and HPOS order list.
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'shop_order_columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_shop_order_columns' ), 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'shop_order_columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_shop_order_columns' ), 2, 2 );
		// display in Order meta box ship date and time (admin).
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_meta_box' ), 0, 1 );

		add_filter( 'woocommerce_payment_successful_result', array( $this, 'jp4wc_delivery_check_data' ), 10, 2 );
	}

	/**
	 * Delivery date designation.
	 *
	 * @return void
	 */
	public function delivery_date_designation() {
		// Skip if using Checkout Block (additional fields are handled by the block integration).
		if ( function_exists( 'jp4wc_is_using_checkout_blocks' ) && jp4wc_is_using_checkout_blocks() ) {
			return;
		}

		// Use static variable to prevent multiple displays.
		static $displayed = false;

		// Return if already displayed.
		if ( $displayed ) {
			return;
		}

		// Hide for virtual products only.
		$virtual_cnt = 0;
		$product_cnt = 0;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			if ( $product->is_virtual() ) {
				++$virtual_cnt;
			}
			++$product_cnt;
		}
		if ( $product_cnt === $virtual_cnt ) {
			return;
		}

		// Without a field to show there is no heading either: a time zone field
		// with nothing to choose is not shown (#447).
		if ( ! get_option( 'wc4jp-delivery-date' ) && ! $this->offers_time_zones() ) {
			return;
		}

		// Display delivery date designation.
		$setting_methods = array(
			'delivery-date',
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
			'unspecified-time',
			'date-format',
			'day-of-week',
		);
		foreach ( $setting_methods as $setting_method ) {
			$setting[ $setting_method ] = get_option( 'wc4jp-' . $setting_method );
		}
		echo '<h3>' . esc_html__( 'Delivery request date and time', 'woocommerce-for-japan' ) . '</h3>';
		$this->delivery_date_display( $setting );
		$this->delivery_time_display( $setting );

		// Mark as displayed.
		$displayed = true;
	}

	/**
	 * Display Delivery date select at Checkout.
	 *
	 * @param array $setting Delivery date setting.
	 */
	public function delivery_date_display( array $setting ) {
		if ( get_option( 'wc4jp-delivery-date' ) ) {
			// Set delivery date.
			$today = $this->jp4wc_set_by_delivery_deadline( $setting['delivery-deadline'] );
			// The first day the store ships on, past the holiday and the
			// no-ship weekdays, as at the Checkout block (#381).
			$holiday          = $this->get_holiday_term(
				isset( $setting['holiday-start-date'] ) ? $setting['holiday-start-date'] : false,
				isset( $setting['holiday-end-date'] ) ? $setting['holiday-end-date'] : false
			);
			$no_ship_weekdays = $this->get_no_ship_weekdays();
			$start_day        = $this->get_first_shipping_day( $today, $holiday, $no_ship_weekdays );
			// An empty start date is 0, as at the Checkout block. The settings
			// screen saves '' until the field is changed, and strtotime() could
			// not read "<date>  day", so the first day was the site's today (#371).
			$start_date_offset = isset( $setting['start-date'] ) ? max( 0, (int) $setting['start-date'] ) : 0;
			if ( $start_date_offset > 0 ) {
				$start_day = date_i18n( 'Y-m-d', strtotime( $start_day . ' +' . $start_date_offset . ' days' ) );
			}
			// Set Japanese Week name.
			$week = array(
				__( 'Sun', 'woocommerce-for-japan' ),
				__( 'Mon', 'woocommerce-for-japan' ),
				__( 'Tue', 'woocommerce-for-japan' ),
				__( 'Wed', 'woocommerce-for-japan' ),
				__( 'Thr', 'woocommerce-for-japan' ),
				__( 'Fri', 'woocommerce-for-japan' ),
				__( 'Sat', 'woocommerce-for-japan' ),
			);

			echo '<p class="form-row delivery-date" id="order_wc4jp_delivery_date_field">';
			echo '<label for="wc4jp_delivery_date" class="">' . esc_html__( 'Preferred delivery date', 'woocommerce-for-japan' ) . '</label>';
			echo '<select name="wc4jp_delivery_date" class="input-select" id="wc4jp_delivery_date">';
			if ( '1' !== get_option( 'wc4jp-delivery-date-required' ) ) {
				echo '<option value="0">' . esc_html( $setting['unspecified-date'] ) . '</option>';
			}
			// The list ends where the reception period ends; the days that
			// would ship in the holiday are left out. The period is read as at
			// the Checkout block: an empty one listed no dates here (#372).
			$reception_period = jp4wc_get_delivery_reception_period( isset( $setting['reception-period'] ) ? $setting['reception-period'] : null );
			for ( $i = 0; $i <= $reception_period; $i++ ) {
				if ( ! $this->is_shipped_in_holiday( $start_day, $start_date_offset, $holiday, $no_ship_weekdays ) ) {
					$start_day_timestamp = strtotime( $start_day );
					$set_display_date    = date_i18n( 'Y-m-d h:i:s', $start_day_timestamp );
					$value_date[ $i ]    = get_date_from_gmt( $set_display_date, 'Y-m-d' );
					$display_date[ $i ]  = get_date_from_gmt( $set_display_date, __( 'Y/m/d', 'woocommerce-for-japan' ) );
					if ( $setting['day-of-week'] ) {
						$week_name = $week[ date_i18n( 'w', $start_day_timestamp ) ];
						/* translators: %s: The day of the week (e.g., Mon, Tue, Wed). */
						$display_date[ $i ] = $display_date[ $i ] . sprintf( __( '(%s)', 'woocommerce-for-japan' ), $week_name );
					}
					echo '<option value="' . esc_attr( $value_date[ $i ] ) . '">' . esc_html( $display_date[ $i ] ) . '</option>';
				}
				$start_day = date_i18n( 'Y-m-d', strtotime( $start_day . ' 1 day' ) );
			}
			echo '</select>';
			echo '</p>';

			// after display delivery date select action hook.
			do_action( 'after_wc4jp_delivery_date', $setting, $start_day ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public action; renaming it would drop existing listeners.
		}
	}

	/**
	 * Set delivery date based on delivery deadline.
	 *
	 * This function determines the effective "today" date based on whether
	 * the current time has passed the specified delivery deadline.
	 *
	 * The deadline is a time of day in the site's time zone, so it is put on
	 * the site's date and compared with the current time there, and the next
	 * day is the site's next date. Until 3.4.1 the deadline was put on PHP's
	 * date, which WordPress keeps in UTC: between 0:00 and 9:00 in Japan the
	 * deadline then always looked passed, and the "next day" taken from the
	 * UTC date was the site's today (#371).
	 *
	 * An empty or unreadable deadline counts as passed, as it always has.
	 * This copy and JP4WC_Delivery_Blocks_Integration::get_today_by_deadline()
	 * decide the same way.
	 *
	 * @param string $settung_delivery_deadline The delivery deadline time.
	 * @return string The calculated today date in Y-m-d format.
	 */
	public function jp4wc_set_by_delivery_deadline( $settung_delivery_deadline ) {
		$timezone = wp_timezone();
		$now      = ( null !== self::$now ? self::$now : current_datetime() )->setTimezone( $timezone );
		$deadline = false;
		if ( is_string( $settung_delivery_deadline ) && '' !== trim( $settung_delivery_deadline ) ) {
			$deadline = date_create_immutable( $now->format( 'Y-m-d' ) . ' ' . trim( $settung_delivery_deadline ), $timezone );
		}
		if ( false === $deadline || $now > $deadline ) {
			// Midnight, not this time tomorrow: that time may not exist where
			// daylight saving time starts late in the evening.
			return $now->modify( 'tomorrow' )->format( 'Y-m-d' );
		}
		return $now->format( 'Y-m-d' );
	}

	/**
	 * Calculate the delivery start day based on current date and settings.
	 *
	 * This function determines the appropriate delivery start date, taking into account
	 * holidays and other date restrictions specified in the settings.
	 *
	 * @param string $today   The current date string.
	 * @param array  $setting The delivery settings array.
	 * @return string The calculated delivery start date in Y-m-d format.
	 */
	public function jp4wc_get_delivery_start_day_by_holiday( $today, $setting ) {
		// Get delivery start day.
		$delivery_start_day = new DateTime( $today );
		if (
			isset( $setting['holiday-start-date'] ) &&
			isset( $setting['holiday-end-date'] ) &&
			strtotime( $today ) >= strtotime( $setting['holiday-start-date'] ) &&
			strtotime( $today ) <= strtotime( $setting['holiday-end-date'] )
		) {
			$delivery_start_day->setDate(
				substr( $setting['holiday-end-date'], 0, 4 ),
				substr( $setting['holiday-end-date'], 5, 2 ),
				substr( $setting['holiday-end-date'], 8, 2 )
			);
			$delivery_start_day->modify( '+1 day' );
		}
		return $delivery_start_day->format( 'Y-m-d' );
	}

	/**
	 * Calculate the earliest possible shipping date based on prohibited shipping days.
	 *
	 * This function determines the earliest available shipping date from a given start date,
	 * taking into account days of the week when shipping is not allowed.
	 *
	 * @param string $start_date The starting date from which to calculate (default: 'today').
	 * @return string The earliest possible shipping date in Y-m-d format.
	 */
	public function jp4wc_get_earliest_shipping_date( $start_date = 'today' ) {
		// Shipping prohibition day option setting (day of the week in "no-XXX" format).
		$weekday_options = array(
			'0' => 'no-sun', // Sunday.
			'1' => 'no-mon', // Monday.
			'2' => 'no-tue', // Tuesday.
			'3' => 'no-wed', // Wednesday.
			'4' => 'no-thu', // Thursday.
			'5' => 'no-fri', // Friday.
			'6' => 'no-sat', // Saturday.
		);

		$no_ship_weekdays = array();
		foreach ( $weekday_options as $key => $value ) {
			if ( get_option( 'wc4jp-' . $value ) ) {
				$no_ship_weekdays[] = intval( $key );
			}
		}

		// Convert a given start date to a timestamp.
		$start_timestamp = strtotime( $start_date );  // Supports 'today' and 'Y-m-d'.
		if ( false === $start_timestamp ) {
			return '無効な開始日です';
		}

		$days_to_add = 0;

		while ( true ) {
			// $start_timestamp に $daysToAdd 日を加算した日付の曜日を取得
			// date("w") は曜日を数字（0: 日, 1: 月, ..., 6: 土）で返す
			$current_day = date_i18n( 'w', strtotime( "+$days_to_add days", $start_timestamp ) );

			// If the current day is not included in the list of days on which shipments cannot be made, the loop ends.
			if ( ! in_array( intval( $current_day ), $no_ship_weekdays, true ) ) {
				break;
			}
			++$days_to_add;
		}

		// Calculate and format the available shipping date (e.g. "Y-m-d").
		$shipping_date = date_i18n( 'Y-m-d', strtotime( "+$days_to_add days", $start_timestamp ) );
		return $shipping_date;
	}

	/**
	 * The holiday term (祝日期間) as its first and last day, or null.
	 *
	 * Both dates have to be readable, and the start date may not be after
	 * the end date; anything else is no holiday. Until 3.4.1 the classic
	 * checkout read an empty or unreadable start date as a holiday until the
	 * end date, while the Checkout block ignored a term with an empty date
	 * (#381).
	 *
	 * This copy and JP4WC_Delivery_Blocks_Integration::get_holiday_term()
	 * decide the same way.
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
	 * This copy and JP4WC_Delivery_Blocks_Integration::get_no_ship_weekdays()
	 * decide the same way.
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
	 * This copy and JP4WC_Delivery_Blocks_Integration::get_first_shipping_day()
	 * decide the same way.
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
	 * This copy and JP4WC_Delivery_Blocks_Integration::is_shipped_in_holiday()
	 * decide the same way.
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
	 * Whether the delivery time zone is on and there is one to choose.
	 *
	 * Without one, the classic checkout shows no field and no order is asked
	 * for a time zone, as at the Checkout block, which registers its field
	 * only with an option (#447).
	 *
	 * @since 3.6.1
	 *
	 * @return bool
	 */
	private function offers_time_zones() {
		return get_option( 'wc4jp-delivery-time-zone' ) && ! empty( jp4wc_get_delivery_time_zone_options() );
	}

	/**
	 * Whether an order that needs shipping must have a delivery time zone.
	 *
	 * @since 3.6.1
	 *
	 * @return bool
	 */
	private function is_time_zone_required() {
		return '1' === get_option( 'wc4jp-delivery-time-zone-required' ) && $this->offers_time_zones();
	}

	/**
	 * Display Delivery time select at checkout
	 *
	 * Nothing is shown when there is no time zone to choose (#447).
	 *
	 * @param array $setting Delivery time setting.
	 */
	public function delivery_time_display( $setting ) {
		if ( ! $this->offers_time_zones() ) {
			return;
		}

		echo '<p class="form-row delivery-time" id="order_wc4jp_delivery_time_field">';
		echo '<label for="wc4jp_delivery_time_zone" class="">' . esc_html__( 'Delivery Time Zone', 'woocommerce-for-japan' ) . '</label>';
		echo '<select name="wc4jp_delivery_time_zone" class="input-select" id="wc4jp_delivery_time_zone">';
		if ( ! $this->is_time_zone_required() ) {
			echo '<option value="0">' . esc_html( $setting['unspecified-time'] ) . '</option>';
		}
		foreach ( jp4wc_get_delivery_time_zone_options() as $option ) {
			echo '<option value="' . esc_attr( $option['value'] ) . '">' . esc_html( $option['label'] ) . '</option>';
		}
		echo '</select>';
		echo '</p>';
	}

	/**
	 * Save delivery data to order during order creation
	 *
	 * This method is called during woocommerce_checkout_create_order hook,
	 * which ensures the data is saved even when guest creates an account during checkout.
	 *
	 * @param WC_Order $order The order object.
	 * @param array    $data  The posted checkout data.
	 * @return void
	 */
	public function save_delivery_data_to_order( $order, $data ) {
		// Check if this is a block checkout request.
		$is_block_checkout = did_action( 'woocommerce_store_api_checkout_update_order_from_request' ) > 0;

		// Skip if block checkout (handled by validate_delivery_fields_block_checkout).
		if ( $is_block_checkout ) {
			return;
		}

		// The values are stored as entered, like the Checkout block and the admin meta box
		// store them, and are escaped where they are output (see display_date_and_time_zone()).

		// Process delivery date.
		if ( isset( $data['wc4jp_delivery_date'] ) ) {
			$date = apply_filters( 'wc4jp_delivery_date', sanitize_text_field( $data['wc4jp_delivery_date'] ), $order->get_id() );
			if ( ! empty( $date ) && '0' !== $date ) {
				if ( get_option( 'wc4jp-date-format' ) ) {
					$date_timestamp = strtotime( $date );
					$formatted_date = date_i18n( get_option( 'wc4jp-date-format' ), $date_timestamp );
					$order->update_meta_data( 'wc4jp-delivery-date', $formatted_date );
				} else {
					$order->update_meta_data( 'wc4jp-delivery-date', $date );
				}
			}
		}

		// Process delivery time zone.
		if ( isset( $data['wc4jp_delivery_time_zone'] ) ) {
			$time = apply_filters( 'wc4jp_delivery_time_zone', sanitize_text_field( $data['wc4jp_delivery_time_zone'] ), $order->get_id() );
			if ( ! empty( $time ) && '0' !== $time ) {
				$order->update_meta_data( 'wc4jp-delivery-time-zone', $time );
			}
		}

		// Process tracking ship date.
		if ( isset( $data['wc4jp-tracking-ship-date'] ) ) {
			$ship_date = apply_filters( 'wc4jp_ship_date', sanitize_text_field( $data['wc4jp-tracking-ship-date'] ), $order->get_id() );
			if ( ! empty( $ship_date ) && '0' !== $ship_date ) {
				$order->update_meta_data( 'wc4jp-tracking-ship-date', $ship_date );
			}
		}
	}

	/**
	 * Helper: Update order meta on successful checkout submission
	 *
	 * @param int $order_id Order ID.
	 */
	public function update_order_meta( $order_id ) {

		// Check if this is a block checkout request.
		$is_block_checkout = did_action( 'woocommerce_store_api_checkout_update_order_from_request' ) > 0;

		// Skip if block checkout (handled by validate_delivery_fields_block_checkout).
		if ( $is_block_checkout ) {
			return;
		}

		if ( ! isset( $_POST['woocommerce-process-checkout-nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' )
		) {
			return;
		}

		$order = wc_get_order( $order_id );

		// Process delivery date.
		if ( isset( $_POST['wc4jp_delivery_date'] ) ) {
			$date = apply_filters( 'wc4jp_delivery_date', sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_date'] ) ), $order_id );
			if ( ! empty( $date ) && '0' !== $date ) {
				if ( get_option( 'wc4jp-date-format' ) ) {
					$date_timestamp = strtotime( $date );
					$formatted_date = date_i18n( get_option( 'wc4jp-date-format' ), $date_timestamp );
					$order->update_meta_data( 'wc4jp-delivery-date', $formatted_date );
				} else {
					$order->update_meta_data( 'wc4jp-delivery-date', $date );
				}
			} else {
				$order->delete_meta_data( 'wc4jp-delivery-date' );
			}
		}

		// Process delivery time zone.
		if ( isset( $_POST['wc4jp_delivery_time_zone'] ) ) {
			$time = apply_filters( 'wc4jp_delivery_time_zone', sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_time_zone'] ) ), $order_id );
			if ( ! empty( $time ) && '0' !== $time ) {
				$order->update_meta_data( 'wc4jp-delivery-time-zone', $time );
			} else {
				$order->delete_meta_data( 'wc4jp-delivery-time-zone' );
			}
		}

		// Process tracking ship date.
		if ( isset( $_POST['wc4jp-tracking-ship-date'] ) ) {
			$ship_date = apply_filters( 'wc4jp_ship_date', sanitize_text_field( wp_unslash( $_POST['wc4jp-tracking-ship-date'] ) ), $order_id );
			if ( ! empty( $ship_date ) && '0' !== $ship_date ) {
				$order->update_meta_data( 'wc4jp-tracking-ship-date', $ship_date );
			} else {
				$order->delete_meta_data( 'wc4jp-tracking-ship-date' );
			}
		}

		$order->save();
	}

	/**
	 * Capture delivery date and time from posted checkout data
	 *
	 * @param array $data Posted checkout data.
	 * @return array Modified posted checkout data.
	 */
	public function jp4wc_delivery_posted_data( $data ) {
		$date_value = '';
		$time_value = '';

		if ( isset( $_POST['wc4jp_delivery_date'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$date_value                  = sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_date'] ) );// phpcs:ignore WordPress.Security.NonceVerification
			$data['wc4jp_delivery_date'] = $date_value;
		}
		if ( isset( $_POST['wc4jp_delivery_time_zone'] ) ) {// phpcs:ignore WordPress.Security.NonceVerification
			$time_value                       = sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_time_zone'] ) );// phpcs:ignore WordPress.Security.NonceVerification
			$data['wc4jp_delivery_time_zone'] = $time_value;
		}

		return $data;
	}

	/**
	 * Validate delivery date and time fields at checkout
	 *
	 * Checks if delivery date is required and has been filled in by the customer.
	 * Adds an error if the field is required but empty.
	 *
	 * @param array    $fields The checkout fields.
	 * @param WP_Error $errors Validation errors.
	 * @return void
	 */
	public function validate_date_time_checkout_field( $fields, $errors ) {
		if ( ! isset( $_POST['woocommerce-process-checkout-nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' )
		) {
			// Log nonce verification failure for debugging.
			if ( function_exists( 'wc_get_logger' ) ) {
				$logger = wc_get_logger();
				$logger->warning(
					'Delivery validation skipped: Nonce verification failed',
					array( 'source' => 'jp4wc_delivery_validation' )
				);
			}
			return;
		}

		// Check if we're dealing with virtual products only.
		$has_physical = false;
		if ( WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$product = $cart_item['data'];
				if ( ! $product->is_virtual() ) {
					$has_physical = true;
					break;
				}
			}
		}

		// Skip validation if only virtual products.
		if ( ! $has_physical ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				$logger = wc_get_logger();
				$logger->info(
					'Delivery validation skipped: Virtual products only',
					array( 'source' => 'jp4wc_delivery_validation' )
				);
			}
			return;
		}

		if ( get_option( 'wc4jp-delivery-date' ) && '1' === get_option( 'wc4jp-delivery-date-required' ) ) {
			// Check both $fields array and direct POST data.
			$date_value = isset( $fields['wc4jp_delivery_date'] ) ? $fields['wc4jp_delivery_date'] : '';

			// Fallback to POST if not in fields array.
			if ( empty( $date_value ) && isset( $_POST['wc4jp_delivery_date'] ) ) {
				$date_value = sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_date'] ) );
			}

			if ( empty( $date_value ) || '0' === $date_value ) {
				$errors->add( 'wc4jp_delivery_date_required', __( '"Desired delivery date" is a required field. Please enter it.', 'woocommerce-for-japan' ), array( 'status' => 400 ) );

				// Log validation failure.
				if ( function_exists( 'wc_get_logger' ) ) {
					$logger = wc_get_logger();
					$logger->warning(
						sprintf(
							'Delivery date validation failed. Fields array: %s, POST data: %s',
							isset( $fields['wc4jp_delivery_date'] ) ? 'exists' : 'missing',
							isset( $_POST['wc4jp_delivery_date'] ) ? 'exists' : 'missing'
						),
						array( 'source' => 'jp4wc_delivery_validation' )
					);
				}
			}
		}

		if ( $this->is_time_zone_required() ) {
			// Check both $fields array and direct POST data.
			$time_value = isset( $fields['wc4jp_delivery_time_zone'] ) ? $fields['wc4jp_delivery_time_zone'] : '';

			// Fallback to POST if not in fields array.
			if ( empty( $time_value ) && isset( $_POST['wc4jp_delivery_time_zone'] ) ) {
				$time_value = sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_time_zone'] ) );
			}

			if ( empty( $time_value ) || '0' === $time_value ) {
				$errors->add( 'wc4jp_delivery_time_zone_required', __( '"Desired delivery time zone" is a required field. Please enter it.', 'woocommerce-for-japan' ), array( 'status' => 400 ) );

				// Log validation failure.
				if ( function_exists( 'wc_get_logger' ) ) {
					$logger = wc_get_logger();
					$logger->warning(
						sprintf(
							'Delivery time validation failed. Fields array: %s, POST data: %s',
							isset( $fields['wc4jp_delivery_time_zone'] ) ? 'exists' : 'missing',
							isset( $_POST['wc4jp_delivery_time_zone'] ) ? 'exists' : 'missing'
						),
						array( 'source' => 'jp4wc_delivery_validation' )
					);
				}
			}
		}
	}





	/**
	 * Validate delivery fields for block checkout
	 *
	 * NOTE: Validation for Checkout Block is now handled by class-jp4wc-delivery-blocks-integration.php
	 * This method is kept for backward compatibility but does nothing as validation is performed
	 * via the woocommerce_store_api_validate_additional_field filter hook.
	 *
	 * @param WC_Order        $order   Order object.
	 * @param WP_REST_Request $request Request object.
	 * @return void
	 */
	public function validate_delivery_fields_block_checkout( $order, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The arguments of the woocommerce_store_api_checkout_update_order_from_request action.
		// Validation is now handled by JP4WC_Delivery_Blocks_Integration::validate_additional_field()
		// This method is intentionally left empty to avoid duplicate validation.
	}

	/**
	 * Frontend: Add date and timeslot to frontend order overview
	 *
	 * @param object $order WP_Order.
	 */
	public function frontend_order_timedate( $order ) {
		// Use static variable to prevent multiple displays.
		static $displayed_orders = array();

		$order_id = $order->get_id();

		// Return if already displayed for this order.
		if ( isset( $displayed_orders[ $order_id ] ) ) {
			return;
		}

		// Mark as displayed.
		$displayed_orders[ $order_id ] = true;

		$this->display_date_and_time_zone( $order, true );
	}
	/**
	 * Helper: Display Date and Timeslot
	 *
	 * For the order details page and the emails, where WooCommerce prints
	 * the Checkout block's delivery fields itself: a value it prints
	 * (`block_fields` of has_date_or_time()) is left out, so the customer
	 * sees each value once (#369). The order list shows every value
	 * (display_in_order_list()).
	 *
	 * @param object $order WP_Order.
	 * @param bool   $show_title Display title.
	 * @param bool   $plain_text Display as plain text.
	 */
	public function display_date_and_time_zone( $order, $show_title = false, $plain_text = false ) {

		$date_time = $this->has_date_or_time( $order );

		if ( ! $date_time ) {
			return;
		}
		if ( ! empty( $date_time['block_fields'] ) ) {
			foreach ( $date_time['block_fields'] as $field ) {
				$date_time[ $field ] = false;
			}
			if ( false === $date_time['date'] && false === $date_time['time'] ) {
				return;
			}
		}

		$this->print_date_and_time_zone( $order, $date_time, $show_title, $plain_text );
	}

	/**
	 * Admin: Display every delivery value of an order in the order list,
	 * those of the Checkout block's fields included.
	 *
	 * @since 3.4.2
	 *
	 * @param WC_Order $order The order.
	 */
	private function display_in_order_list( $order ) {
		$date_time = $this->has_date_or_time( $order );

		if ( $date_time ) {
			$this->print_date_and_time_zone( $order, $date_time );
		}
	}

	/**
	 * Helper: Print a delivery date and time.
	 *
	 * @since 3.4.2 Split from display_date_and_time_zone().
	 *
	 * @param WC_Order $order      The order.
	 * @param array    $date_time  The values to print, as has_date_or_time() returns them.
	 * @param bool     $show_title Display title.
	 * @param bool     $plain_text Display as plain text.
	 */
	private function print_date_and_time_zone( $order, $date_time, $show_title = false, $plain_text = false ) {
		if ( '0' === $date_time['date'] ) {
			$date_time['date'] = get_option( 'wc4jp-unspecified-date' );
		}
		if ( '0' === $date_time['time'] ) {
			$date_time['time'] = get_option( 'wc4jp-unspecified-time' );
		}
		$date_time['date'] = apply_filters( 'wc4jp_unspecified_date', $date_time['date'], $order );
		$date_time['time'] = apply_filters( 'wc4jp_unspecified_time', $date_time['time'], $order );
		$show_title        = apply_filters( 'wc4jp_show_title', $show_title, $date_time['date'], $date_time['time'], $order );

		$html = '';

		if ( $plain_text ) {
			$html = "\n\n==========\n\n";

			if ( $show_title ) {
				$html .= sprintf( "%s \n", strtoupper( apply_filters( 'wc4jp_delivery_details_text', __( 'Scheduled Delivery date and time', 'woocommerce-for-japan' ), $order ) ) );
			}

			if ( $date_time['date'] ) {
				$html .= sprintf( "\n%s: %s", apply_filters( 'wc4jp_delivery_date_text', __( 'Scheduled Delivery Date', 'woocommerce-for-japan' ), $order ), $date_time['date'] );
			}

			if ( $date_time['time'] ) {
				$html .= sprintf( "\n%s: %s", apply_filters( 'wc4jp_time_zone_text', __( 'Scheduled Time Zone', 'woocommerce-for-japan' ), $order ), $date_time['time'] );
			}

			$html .= "\n\n==========\n\n";
		} else {
			if ( $show_title ) {
				$html .= sprintf( '<h2>%s</h2>', apply_filters( 'wc4jp_delivery_details_text', __( 'Scheduled Delivery date and time', 'woocommerce-for-japan' ), $order ) );
			}

			if ( $date_time['date'] ) {
				$html .= sprintf( '<p class="jp4wc_date"><strong>%s</strong> <br>%s</p>', apply_filters( 'wc4jp_delivery_date_text', __( 'Scheduled Delivery Date', 'woocommerce-for-japan' ), $order ), esc_html( $date_time['date'] ) );
			}

			if ( $date_time['time'] ) {
				$html .= sprintf( '<p class="jp4wc_time"><strong>%s</strong> <br>%s</p>', apply_filters( 'wc4jp_time_zone_text', __( 'Scheduled Time Zone', 'woocommerce-for-japan' ), $order ), esc_html( $date_time['time'] ) );
			}
		}
		$output = apply_filters( 'jp4wc_display_date_and_time_zone', $html, $date_time, $show_title );
		if ( $plain_text ) {
			// Plain text, not HTML: nothing in it is interpreted as markup, so an
			// entity would show literally and the text is printed as it is. The stored
			// values are sanitized on save; wp_strip_all_tags() is not used because it
			// would trim the blank lines around the block.
			echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, see above.
		} else {
			echo wp_kses_post( $output );
		}
	}

	/**
	 * Frontend: Add date and timeslot to order email
	 *
	 * @param object $order WP_Order.
	 * @param bool   $sent_to_admin Sent to admin.
	 * @param bool   $plain_text Plain text.
	 */
	public function email_order_delivery_details( $order, $sent_to_admin, $plain_text ) {
		if ( $plain_text ) {
			$this->display_date_and_time_zone( $order, true, true );
		} else {
			$this->display_date_and_time_zone( $order, true );
		}
	}

	/**
	 * Helper: Check if order has date or time
	 *
	 * See get_delivery_meta() for where the values are read from (#369).
	 *
	 * @param object $order WP_Order.
	 * @return array|bool False without a value, otherwise `date` and `time`
	 *                    (false when empty), `is_block` (true, only for an
	 *                    order that keeps them in the Checkout block's
	 *                    fields) and, for such an order, `block_fields`
	 *                    (since 3.4.2): the names of the values WooCommerce
	 *                    prints itself, those kept in a Checkout block field
	 *                    that is registered in this request.
	 */
	public function has_date_or_time( $order ) {
		$meta     = array(
			'date' => false,
			'time' => false,
		);
		$has_meta = false;
		$delivery = $this->get_delivery_meta( $order );

		foreach ( array( 'date', 'time' ) as $field ) {
			if ( $delivery['values'][ $field ] ) {
				$meta[ $field ] = $delivery['values'][ $field ];
				$has_meta       = true;
			}
		}

		if ( ! $has_meta ) {
			return false;
		}

		if ( $delivery['is_block'] ) {
			$meta['is_block']     = true;
			$meta['block_fields'] = array();
			foreach ( array_keys( array_filter( $delivery['in_block'] ) ) as $field ) {
				if ( $this->is_registered_block_field( $field ) ) {
					$meta['block_fields'][] = $field;
				}
			}
		}

		return $meta;
	}

	/**
	 * Helper: The delivery date and time of an order, and where they are kept.
	 *
	 * An order keeps them in one place: in the Checkout block's fields
	 * (BLOCK_META_KEYS) when it has a value there, or when it has neither
	 * value but was placed with those fields; otherwise in the classic
	 * checkout's (CLASSIC_META_KEYS).
	 *
	 * Each value is read as up to 3.4.1: the classic key first, then the
	 * Checkout block's field. Up to 3.4.1, updating a Checkout block order
	 * in the admin also copied the values of the "Shipping Detail" box to
	 * the classic keys, and WooCommerce then saved its own form over the
	 * Checkout block's fields (#369), so where the two differ the classic
	 * key mostly holds the value the store set: the date the customer chose
	 * when WooCommerce no longer offered it (#368), or a value changed in
	 * the box. It is also the value the box, the order list and other
	 * plugins showed. The next update in the admin saves it in the Checkout
	 * block's field and deletes the copy (save_meta_box()).
	 *
	 * @since 3.4.2
	 *
	 * @param WC_Order $order The order.
	 * @return array {
	 *     @type bool  $is_block Whether the order keeps them in the Checkout block's fields.
	 *     @type array $values   The values in force, keyed by `date` and `time` ('' for none).
	 *     @type array $in_block Whether each value is the one kept in the Checkout block's field, keyed the same way.
	 * }
	 */
	private function get_delivery_meta( $order ) {
		$values    = array();
		$in_block  = array();
		$has_block = false;
		$has_other = false;

		foreach ( array( 'date', 'time' ) as $field ) {
			$block   = $this->get_meta_string( $order, self::BLOCK_META_KEYS[ $field ] );
			$classic = $this->get_meta_string( $order, self::CLASSIC_META_KEYS[ $field ] );

			$values[ $field ]   = ! empty( $classic ) ? $classic : $block;
			$in_block[ $field ] = ! empty( $block ) && $values[ $field ] === $block;
			$has_block          = $has_block || ! empty( $block );
			$has_other          = $has_other || ! empty( $classic );
		}

		if ( $has_block ) {
			$is_block = true;
		} elseif ( $has_other ) {
			$is_block = false;
		} else {
			$is_block = $order->meta_exists( self::BLOCK_META_KEYS['date'] ) || $order->meta_exists( self::BLOCK_META_KEYS['time'] );
		}

		return array(
			'is_block' => $is_block,
			'values'   => $values,
			'in_block' => $in_block,
		);
	}

	/**
	 * Helper: An order meta value as a string ('' when missing or not a
	 * scalar).
	 *
	 * @since 3.4.2
	 *
	 * @param WC_Order $order The order.
	 * @param string   $key   The meta key.
	 * @return string
	 */
	private function get_meta_string( $order, $key ) {
		$value = $order->get_meta( $key, true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Helper: Whether a Checkout block delivery field is registered in this
	 * request. WooCommerce prints only the values of registered fields; a
	 * field is not registered while its setting is off or it has no option
	 * to offer (JP4WC_Delivery_Blocks_Integration::register_checkout_fields()).
	 *
	 * @since 3.4.2
	 *
	 * @param string $field `date` or `time`.
	 * @return bool
	 */
	private function is_registered_block_field( $field ) {
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Package' ) || ! class_exists( 'Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields' ) ) {
			return false;
		}
		$checkout_fields = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class );

		return method_exists( $checkout_fields, 'is_field' ) && $checkout_fields->is_field( self::BLOCK_FIELD_IDS[ $field ] );
	}

	/**
	 * Admin: Add Columns to orders tab
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function shop_order_columns( $columns ) {

		if ( get_option( 'wc4jp-delivery-date' ) || get_option( 'wc4jp-delivery-time-zone' ) ) {
			$columns['wc4jp_delivery'] = __( 'Delivery', 'woocommerce-for-japan' );
		}

		return $columns;
	}

	/**
	 * Admin: Output date and timeslot columns on orders tab
	 *
	 * @param string $column Column.
	 */
	public function render_shop_order_columns( $column ) {
		// Use static variable to prevent multiple displays.
		static $displayed_columns = array();

		global $post, $the_order;
		if ( empty( $the_order ) || $the_order->get_id() !== $post->ID ) {
			$the_order = wc_get_order( $post->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global for the order list row, as its list table sets it.
		}

		$order_id = $the_order->get_id();

		// Create unique key for this order and column.
		$display_key = $order_id . '_' . $column;

		// Return if already displayed for this order and column.
		if ( isset( $displayed_columns[ $display_key ] ) ) {
			return;
		}

		switch ( $column ) {
			case 'wc4jp_delivery':
				$this->display_in_order_list( $the_order );
				// Mark as displayed.
				$displayed_columns[ $display_key ] = true;

				break;
		}
	}
	/**
	 * Admin: Output delivery column on HPOS order list.
	 *
	 * @param string   $column Column ID.
	 * @param WC_Order $order  Order object passed by HPOS action.
	 */
	public function render_hpos_shop_order_columns( $column, $order ) {
		if ( 'wc4jp_delivery' === $column ) {
			$this->display_in_order_list( $order );
		}
	}

	/**
	 * Add the meta box for shipment info on the order page
	 *
	 * @access public
	 */
	public function add_meta_box() {
		if ( get_option( 'wc4jp-delivery-date' ) || get_option( 'wc4jp-delivery-time-zone' ) ) {
			$current_screen = get_current_screen();
			if ( 'shop_order' === $current_screen->id || 'woocommerce_page_wc-orders' === $current_screen->id ) {
				add_meta_box( 'woocommerce-shipping-date-and-time', __( 'Shipping Detail', 'woocommerce-for-japan' ), array( &$this, 'meta_box' ), $current_screen->id, 'side', 'high' );
			}
		}
	}

	/**
	 * Show the meta box for shipment info on the order page
	 *
	 * @access public
	 */
	public function meta_box() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads the ID of the order on screen to show it; nothing is changed.
		if ( isset( $_GET['post'] ) ) {
			$order_id = absint( sanitize_text_field( wp_unslash( $_GET['post'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		} elseif ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$order_id = absint( sanitize_text_field( wp_unslash( $_GET['id'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		} else {
			$order_id = false;
		}

		if ( $order_id ) {
			$order = wc_get_order( $order_id );
		} else {
			$order = false;
		}
		$shipping_fields = $this->shipping_fields( $order );
		echo '<div id="jp4wc_shipping_data_wrapper">';
		foreach ( $shipping_fields as $key => $value ) {
			if ( 'text' === $value['type'] ) {
				woocommerce_wp_text_input( $value );
			}
		}
		echo '</div>';
	}

	/**
	 * Save the meta box for shipment info on the order page.
	 *
	 * The box is where an order's delivery date and time are edited. For an
	 * order that keeps them in the Checkout block's fields they are saved
	 * there, and the copy an earlier version made of each saved input under
	 * its classic key is deleted, so the order keeps one value of each
	 * (#369); the order edit
	 * form of WooCommerce no longer lists those fields
	 * (JP4WC_Delivery_Blocks_Integration::remove_fields_from_admin_edit_form()),
	 * which saves after this box and replaced its values. A value equal to
	 * the saved one is not written.
	 *
	 * @access public
	 * @param string $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( ! $order ) {
			return;
		}

		$is_block      = $this->get_delivery_meta( $order )['is_block'];
		$delivery_keys = $is_block ? self::BLOCK_META_KEYS : self::CLASSIC_META_KEYS;
		// The meta key each delivery input of the box is saved under.
		$delivery_targets = array(
			self::CLASSIC_META_KEYS['date'] => $delivery_keys['date'],
			self::CLASSIC_META_KEYS['time'] => $delivery_keys['time'],
		);
		$shipping_fields  = $this->shipping_fields( $order );
		$posted_delivery  = array();
		$changed          = false;

		foreach ( $shipping_fields as $field ) {
			if ( ! isset( $field['id'] ) || ! isset( $_POST[ $field['id'] ] ) ) {
				continue;
			}
			$value = wc_clean( sanitize_text_field( wp_unslash( $_POST[ $field['id'] ] ) ) );

			if ( isset( $delivery_targets[ $field['id'] ] ) ) {
				$meta_key          = $delivery_targets[ $field['id'] ];
				$posted_delivery[] = $field['id'];
			} else {
				$meta_key = $field['id'];
			}

			if ( $this->get_meta_string( $order, $meta_key ) === $value ) {
				continue;
			}
			$order->update_meta_data( $meta_key, $value );
			$changed = true;
		}

		// The copies earlier versions made of a Checkout block order's values,
		// of the inputs saved above: their IDs are the classic keys.
		if ( $is_block ) {
			foreach ( $posted_delivery as $meta_key ) {
				if ( $order->meta_exists( $meta_key ) ) {
					$order->delete_meta_data( $meta_key );
					$changed = true;
				}
			}
		}

		if ( $changed ) {
			$order->save();
		}
	}
	/**
	 * Show the meta box for shipment info on the order page
	 *
	 * @access public
	 * @param object $order WP_Order.
	 * @return array
	 */
	public function shipping_fields( $order ) {
		if ( $order ) {
			// The values in force, wherever the order keeps them (#369).
			$delivery = $this->get_delivery_meta( $order );
			$date     = $delivery['values']['date'];
			$time     = $delivery['values']['time'];

			$delivery_date = $order->get_meta( 'wc4jp-tracking-ship-date', true );
		} else {
			$date          = '';
			$time          = '';
			$delivery_date = '';
		}
		$shipping_fields = array(
			'wc4jp-delivery-date'      => array(
				'type'        => 'text',
				'id'          => 'wc4jp-delivery-date',
				'label'       => __( 'Delivery Date', 'woocommerce-for-japan' ),
				'description' => __( 'Date on which the customer wished delivery.', 'woocommerce-for-japan' ),
				'class'       => 'wc4jp-delivery-date',
				'value'       => ( $date ) ? $date : '',
			),
			'wc4jp-delivery-time-zone' => array(
				'type'        => 'text',
				'id'          => 'wc4jp-delivery-time-zone',
				'label'       => __( 'Time Zone', 'woocommerce-for-japan' ),
				'description' => __( 'Time Zone on which the customer wished delivery.', 'woocommerce-for-japan' ),
				'class'       => 'wc4jp-delivery-time-zone',
				'value'       => ( $time ) ? $time : '',
			),
			'wc4jp-tracking-ship-date' => array(
				'type'        => 'text',
				'id'          => 'wc4jp-tracking-ship-date',
				'label'       => __( 'Tracking Ship Date', 'woocommerce-for-japan' ),
				'description' => __( 'Actually shipped to date', 'woocommerce-for-japan' ),
				'class'       => 'wc4jp-tracking-ship-date',
				'value'       => ( $delivery_date ) ? $delivery_date : '',
			),
		);
		return apply_filters( 'wc4jp_shipping_fields', $shipping_fields, $order );
	}

	/**
	 * Check delivery date data after successful payment and send admin notification if required date is missing.
	 *
	 * An order without a shipping line is left alone (since 3.4.1): it came
	 * from a cart that needed no shipping (only virtual products, or
	 * shipping turned off for the store). The Checkout block hides the
	 * delivery fields for such a cart (#370) and the classic checkout when
	 * every product is virtual. WooCommerce applies this filter in the
	 * classic checkout and on the order payment page, which would otherwise
	 * mark such an order as failed after the shopper paid. A classic order
	 * of physical products in a store without shipping is still checked
	 * when it is placed (validate_date_time_checkout_field()).
	 *
	 * A time zone is asked for only while there is one to choose (since
	 * 3.6.1): neither checkout shows the field otherwise, so an order placed
	 * without one and paid on the order payment page was marked as failed
	 * after the payment (#447).
	 *
	 * An order paid on the order payment page goes on without a required date
	 * or time zone (since 3.6.1), and only the shop is told, by e-mail. That
	 * page has no delivery fields, so the shopper could not add them, and was
	 * asked to pay again for an order just paid (#448).
	 *
	 * @param array $result   Payment successful result.
	 * @param int   $order_id Order ID passed by WooCommerce as the second filter argument.
	 * @return array Modified payment result.
	 */
	public function jp4wc_delivery_check_data( $result, $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return $result;
		}

		if ( empty( $order->get_shipping_methods() ) ) {
			return $result;
		}

		// Check both shortcode and Checkout Block meta keys for delivery date.
		$date = $order->get_meta( 'wc4jp-delivery-date', true );
		if ( empty( $date ) ) {
			$date = $order->get_meta( '_wc_other/jp4wc/delivery-date', true );
		}

		// Check both shortcode and Checkout Block meta keys for delivery time.
		$time = $order->get_meta( 'wc4jp-delivery-time-zone', true );
		if ( empty( $time ) ) {
			$time = $order->get_meta( '_wc_other/jp4wc/delivery-time', true );
		}

		$is_order_pay = $this->is_paid_on_order_pay_page( $order );
		$has_error    = false;

		if ( get_option( 'wc4jp-delivery-date' ) && '1' === get_option( 'wc4jp-delivery-date-required' ) ) {
			if ( empty( $date ) ) {
				// Send an email to the administrator.
				$this->send_admin_notification_email( $order_id, 'delivery_date' );
				// Cancel the order and mark it as failed.
				if ( ! $is_order_pay ) {
					$order->update_status( 'failed', __( 'Order failed: Required delivery date was not provided.', 'woocommerce-for-japan' ) );
					$has_error = true;
				}
			}
		}

		if ( $this->is_time_zone_required() ) {
			if ( empty( $time ) ) {
				// Send an email to the administrator.
				$this->send_admin_notification_email( $order_id, 'delivery_time' );
				// Cancel the order and mark it as failed if not already failed.
				if ( ! $is_order_pay ) {
					if ( ! $has_error ) {
						$order->update_status( 'failed', __( 'Order failed: Required delivery time zone was not provided.', 'woocommerce-for-japan' ) );
					}
					$has_error = true;
				}
			}
		}

		// If there's an error, modify the result to show failure.
		if ( $has_error ) {
			$result['result']   = 'failure';
			$result['messages'] = __( 'Required delivery information is missing. Please contact the store for assistance.', 'woocommerce-for-japan' );
		}

		return $result;
	}

	/**
	 * Whether the current request pays for an order on the order payment page.
	 *
	 * Only WooCommerce's handler of that page (WC_Form_Handler::pay_action())
	 * fires the action. The query var alone does not tell, since the client can
	 * add it to a checkout request, but it says which order the page is for.
	 *
	 * @since 3.6.1
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function is_paid_on_order_pay_page( $order ) {
		global $wp;

		return did_action( 'woocommerce_before_pay_action' ) > 0
			&& isset( $wp->query_vars['order-pay'] )
			&& absint( $wp->query_vars['order-pay'] ) === $order->get_id();
	}

	/**
	 * Send an admin notification email that a required delivery date or time zone was not entered.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $type Type of missing information ('delivery_date' or 'delivery_time').
	 */
	private function send_admin_notification_email( $order_id, $type ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Get the administrator's email address and blog name.
		$wc4jp_delivery_notification_email = get_option( 'wc4jp-delivery-notification-email' );
		if ( ! empty( $wc4jp_delivery_notification_email ) ) {
			$admin_email = $wc4jp_delivery_notification_email;
		} else {
			$admin_email = get_option( 'admin_email' );
		}
		$blog_name = get_option( 'blogname' );

		// Determine the required type based on the missing information.
		$required_type = '';
		if ( 'delivery_time' === $type ) {
			$required_type = __( 'delivery time zone', 'woocommerce-for-japan' );
		} elseif ( 'delivery_date' === $type ) {
			$required_type = __( 'delivery date', 'woocommerce-for-japan' );
		}

		if ( '' === $required_type ) {
			return;
		}

		$subject = sprintf(
			/* translators: %1$s: Blog name, %2$s: require type , %3$s: Order number */
			__( '[%1$s] There are orders with no requested %2$s specified (Order number: #%3$s)', 'woocommerce-for-japan' ),
			$blog_name,
			$required_type,
			$order->get_order_number()
		);

		// Email body.
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$is_hpos_enabled = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		} else {
			$is_hpos_enabled = false;
		}

		if ( $is_hpos_enabled ) {
			$order_admin_url = admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id );
		} else {
			$order_admin_url = admin_url( 'post.php?post=' . $order_id . '&action=edit' );
		}

		// A WordPress.org language pack has no translation of this text until it is translated there.
		$build_text = static function () {
			/* translators: %1$s: Order number, %2$s: Order date, %3$s: Customer name, %4$s: Customer email, %5$s: Order detail URL, %6$s: Missing item (delivery date or delivery time zone) */
			return __( "Order Number: #%1\$s\nOrder Date: %2\$s\nCustomer Name: %3\$s\nCustomer Email: %4\$s\n\nThe requested %6\$s is a required field but has not been entered.\nPlease review the order details and contact the customer.\n\nOrder Details Page: %5\$s", 'woocommerce-for-japan' );
		};

		$message  = sprintf(
			function_exists( 'jp4wc_with_bundled_translation' ) ? jp4wc_with_bundled_translation( $build_text ) : $build_text(),
			$order->get_order_number(),
			$order->get_date_created()->date_i18n( 'Y年m月d日 H:i' ),
			$order->get_billing_last_name() . ' ' . $order->get_billing_first_name(),
			$order->get_billing_email(),
			$order_admin_url,
			$required_type
		);
		$message .= "\n";
		$message .= '========================' . "\n";
		$message .= __( 'Diagnostic Information', 'woocommerce-for-japan' ) . "\n";
		$message .= '========================' . "\n\n";

		// Checkout type detection.
		$message          .= '--- ' . __( 'Checkout Type', 'woocommerce-for-japan' ) . ' ---' . "\n";
		$is_order_pay      = $this->is_paid_on_order_pay_page( $order );
		$is_block_checkout = false;
		$block_date        = $order->get_meta( '_wc_other/jp4wc/delivery-date', true );
		$block_time        = $order->get_meta( '_wc_other/jp4wc/delivery-time', true );
		$shortcode_date    = $order->get_meta( 'wc4jp-delivery-date', true );
		$shortcode_time    = $order->get_meta( 'wc4jp-delivery-time-zone', true );

		if ( ! empty( $block_date ) || ! empty( $block_time ) ) {
			$is_block_checkout = true;
		}

		if ( $is_order_pay ) {
			$message .= 'Type: Order payment page' . "\n";
		} else {
			$message .= 'Type: ' . ( $is_block_checkout ? 'Block Checkout' : 'Shortcode Checkout' ) . "\n";
			if ( function_exists( 'jp4wc_is_using_checkout_blocks' ) ) {
				$message .= 'Page Using Blocks: ' . ( jp4wc_is_using_checkout_blocks() ? 'Yes' : 'No' ) . "\n";
			}
		}
		$message .= "\n";

		// Delivery date and time values.
		$message .= '--- ' . __( 'Delivery Data', 'woocommerce-for-japan' ) . ' ---' . "\n";
		$message .= 'Block Date Meta (_wc_other/jp4wc/delivery-date): ' . ( ! empty( $block_date ) ? $block_date : '(empty)' ) . "\n";
		$message .= 'Block Time Meta (_wc_other/jp4wc/delivery-time): ' . ( ! empty( $block_time ) ? $block_time : '(empty)' ) . "\n";
		$message .= 'Shortcode Date Meta (wc4jp-delivery-date): ' . ( ! empty( $shortcode_date ) ? $shortcode_date : '(empty)' ) . "\n";
		$message .= 'Shortcode Time Meta (wc4jp-delivery-time-zone): ' . ( ! empty( $shortcode_time ) ? $shortcode_time : '(empty)' ) . "\n";
		$message .= "\n";

		// Plugin settings.
		$message .= '--- ' . __( 'Plugin Settings', 'woocommerce-for-japan' ) . ' ---' . "\n";
		$message .= 'Delivery Date Enabled: ' . ( get_option( 'wc4jp-delivery-date' ) ? 'Yes' : 'No' ) . "\n";
		$message .= 'Delivery Date Required: ' . ( '1' === get_option( 'wc4jp-delivery-date-required' ) ? 'Yes' : 'No' ) . "\n";
		$message .= 'Delivery Time Enabled: ' . ( get_option( 'wc4jp-delivery-time-zone' ) ? 'Yes' : 'No' ) . "\n";
		$message .= 'Delivery Time Required: ' . ( '1' === get_option( 'wc4jp-delivery-time-zone-required' ) ? 'Yes' : 'No' ) . "\n";
		$message .= "\n";

		// POST data (if available and not block checkout or the order payment page, which have none of these fields).
		if ( ! $is_order_pay && ! $is_block_checkout && ! empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$message .= '--- ' . __( 'POST Data', 'woocommerce-for-japan' ) . ' ---' . "\n";
			$message .= 'wc4jp_delivery_date: ';
			if ( isset( $_POST['wc4jp_delivery_date'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$message .= sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_date'] ) ) . "\n"; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			} else {
				$message .= '(not set)' . "\n";
			}
			$message .= 'wc4jp_delivery_time_zone: ';
			if ( isset( $_POST['wc4jp_delivery_time_zone'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$message .= sanitize_text_field( wp_unslash( $_POST['wc4jp_delivery_time_zone'] ) ) . "\n"; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			} else {
				$message .= '(not set)' . "\n";
			}
			$message .= 'Nonce Present: ' . ( isset( $_POST['woocommerce-process-checkout-nonce'] ) ? 'Yes' : 'No' ) . "\n"; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$message .= "\n";
		}

		// Cart contents. On the order payment page, the cart is not the order being paid.
		if ( ! $is_order_pay && WC()->cart ) {
			$message       .= '--- ' . __( 'Cart Information', 'woocommerce-for-japan' ) . ' ---' . "\n";
			$virtual_count  = 0;
			$physical_count = 0;
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$product = $cart_item['data'];
				if ( $product->is_virtual() ) {
					++$virtual_count;
				} else {
					++$physical_count;
				}
			}
			$message .= 'Virtual Products: ' . $virtual_count . "\n";
			$message .= 'Physical Products: ' . $physical_count . "\n";
			$message .= 'Should Show Delivery Fields: ' . ( $physical_count > 0 ? 'Yes' : 'No' ) . "\n";
			$message .= "\n";
		}

		// Environment information.
		$message .= '--- ' . __( 'Environment', 'woocommerce-for-japan' ) . ' ---' . "\n";
		if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$message .= 'User Agent: ' . sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) . "\n";
		}
		$message .= 'WordPress Version: ' . get_bloginfo( 'version' ) . "\n";
		$message .= 'WooCommerce Version: ' . WC()->version . "\n";
		$message .= 'PHP Version: ' . PHP_VERSION . "\n";
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$message .= 'REST Request: Yes' . "\n";
			if ( isset( $_SERVER['REQUEST_URI'] ) ) {
				$message .= 'Request URI: ' . sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) . "\n";
			}
		} else {
			$message .= 'REST Request: No' . "\n";
		}
		$message .= "\n";

		// Check recent logs for validation issues. Only the checkout's check writes them.
		if ( ! $is_order_pay && function_exists( 'wc_get_logger' ) ) {
			$message .= '--- ' . __( 'Note', 'woocommerce-for-japan' ) . ' ---' . "\n";
			$message .= __( 'Please check WooCommerce logs (jp4wc_delivery_validation) for detailed validation information.', 'woocommerce-for-japan' ) . "\n";
		}

		// Email headers.
		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'From: ' . $blog_name . ' <' . $admin_email . '>',
		);

		// Send email.
		if ( $subject && $message ) {
			wp_mail( $admin_email, $subject, $message, $headers );

			// Log the event.
			if ( function_exists( 'wc_get_logger' ) ) {
				$logger = wc_get_logger();
				$logger->info(
					sprintf(
						/* translators: %1$s: require type , %2$s: Order ID */
						__( '%1$sAn empty notification email has been sent. Order ID: %2$d', 'woocommerce-for-japan' ),
						$required_type,
						$order_id
					),
					array( 'source' => 'jp4wc_delivery' )
				);
			}
		}
	}
}

new JP4WC_Delivery();
