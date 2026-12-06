<?php
/**
 * Tests for the holiday term (祝日期間) in the delivery date list (#381).
 *
 * The holiday used to move the first delivery date only while today (or the
 * next day after the deadline) was inside it, and the list then ran day by
 * day from the first date. A holiday ahead left its dates in the list, so
 * shoppers could pick days the store would have had to ship on while closed.
 *
 * Both checkouts now take the first shipping day as the first day from today
 * that is neither in the holiday nor a no-ship weekday, and leave out every
 * delivery date whose shipping day falls in the holiday: the delivery date
 * minus the start date (配達予約可能開始日), moved back to the previous day the
 * store ships when that is a no-ship weekday. The list still ends where the
 * reception period ends.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Delivery_Holiday_Test
 */
class JP4WC_Delivery_Holiday_Test extends WP_UnitTestCase {

	/**
	 * Delivery options this test touches.
	 *
	 * @var string[]
	 */
	private $options = array(
		'wc4jp-delivery-date',
		'wc4jp-delivery-date-required',
		'wc4jp-delivery-deadline',
		'wc4jp-start-date',
		'wc4jp-reception-period',
		'wc4jp-unspecified-date',
		'wc4jp-holiday-start-date',
		'wc4jp-holiday-end-date',
		'wc4jp-day-of-week',
		'wc4jp-no-mon',
		'wc4jp-no-tue',
		'wc4jp-no-wed',
		'wc4jp-no-thu',
		'wc4jp-no-fri',
		'wc4jp-no-sat',
		'wc4jp-no-sun',
	);

	/**
	 * The site's time zone settings before the test.
	 *
	 * @var array<string, mixed>
	 */
	private $saved_time_zone = array();

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'JP4WC_Delivery_Blocks_Integration' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/blocks/class-jp4wc-delivery-blocks-integration.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Delivery_Blocks_Integration' ) );

		if ( ! class_exists( 'JP4WC_Delivery' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/class-jp4wc-delivery.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Delivery' ) );

		$this->saved_time_zone = array(
			'timezone_string' => get_option( 'timezone_string' ),
			'gmt_offset'      => get_option( 'gmt_offset' ),
		);

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		update_option( 'timezone_string', 'Asia/Tokyo' );
		update_option( 'gmt_offset', '' );
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		$this->set_now( null );

		foreach ( $this->saved_time_zone as $option => $value ) {
			update_option( $option, $value );
		}
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		parent::tearDown();
	}

	/**
	 * Set the current time both delivery classes read; null for the real time.
	 *
	 * @param string|null $time A time with its offset, e.g. 2026-12-05T23:40:00+09:00.
	 */
	private function set_now( $time ) {
		$now = null === $time ? null : new DateTimeImmutable( $time );
		foreach ( array( 'JP4WC_Delivery_Blocks_Integration', 'JP4WC_Delivery' ) as $class ) {
			( new ReflectionProperty( $class, 'now' ) )->setValue( null, $now );
		}
	}

	/**
	 * Option values the Checkout block offers, in order.
	 *
	 * @return string[]
	 */
	private function block_dates() {
		$method = new ReflectionMethod( 'JP4WC_Delivery_Blocks_Integration', 'get_delivery_date_options' );
		return array_column( $method->invoke( new JP4WC_Delivery_Blocks_Integration() ), 'value' );
	}

	/**
	 * Option values of the classic checkout's date select, in order, without
	 * the "not specified" option.
	 *
	 * @return string[]
	 */
	private function classic_dates() {
		// The settings delivery_date_designation() passes.
		$setting = array();
		foreach ( array( 'delivery-deadline', 'start-date', 'reception-period', 'unspecified-date', 'holiday-start-date', 'holiday-end-date', 'day-of-week' ) as $key ) {
			$setting[ $key ] = get_option( 'wc4jp-' . $key );
		}

		ob_start();
		( new JP4WC_Delivery() )->delivery_date_display( $setting );
		$html = ob_get_clean();

		preg_match_all( '#<option value="([^"]*)">#', $html, $matches );
		return array_values(
			array_filter(
				$matches[1],
				static function ( $value ) {
					return '0' !== $value;
				}
			)
		);
	}

	/**
	 * Assert that both checkouts offer these dates, in this order.
	 *
	 * @param string[] $expected Option values.
	 */
	private function assert_dates( array $expected ) {
		$this->assertSame( $expected, $this->block_dates(), 'Checkout block' );
		$this->assertSame( $expected, $this->classic_dates(), 'Classic checkout' );
	}

	/**
	 * Every date from the first to the last, both included.
	 *
	 * @param string $first The first date, Y-m-d.
	 * @param string $last  The last date, Y-m-d.
	 * @return string[]
	 */
	private function days( $first, $last ) {
		$days = array();
		$day  = new DateTimeImmutable( $first, new DateTimeZone( 'UTC' ) );
		$end  = new DateTimeImmutable( $last, new DateTimeZone( 'UTC' ) );
		while ( $day <= $end ) {
			$days[] = $day->format( 'Y-m-d' );
			$day    = $day->modify( '+1 day' );
		}
		return $days;
	}

	/**
	 * Turn the delivery date field on.
	 *
	 * @param string $now        The current time.
	 * @param string $deadline   Delivery deadline.
	 * @param string $start_date Start date (days).
	 * @param string $period     Reception period (days).
	 */
	private function configure( $now, $deadline, $start_date, $period ) {
		$this->set_now( $now );
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-deadline', $deadline );
		update_option( 'wc4jp-start-date', $start_date );
		update_option( 'wc4jp-reception-period', $period );
		update_option( 'wc4jp-unspecified-date', 'Not specified' );
	}

	/**
	 * Set the holiday term as the settings screen saves it.
	 *
	 * @param mixed $start The holiday start date; false for no row.
	 * @param mixed $end   The holiday end date; false for no row.
	 */
	private function set_holiday( $start, $end ) {
		foreach ( array(
			'wc4jp-holiday-start-date' => $start,
			'wc4jp-holiday-end-date'   => $end,
		) as $option => $value ) {
			if ( false === $value ) {
				delete_option( $option );
			} else {
				update_option( $option, $value );
			}
		}
	}

	/**
	 * The issue's case: on Saturday 2026-12-05 at 23:40 with the deadline at
	 * 23:00 and Sunday as a no-ship weekday, the list starts on Monday 12/07.
	 * A holiday from 12/10 to 12/12 takes out those days and Sunday 12/13,
	 * whose parcel would ship on Saturday 12/12. Sunday 12/20 stays: it ships
	 * on Saturday 12/19.
	 */
	public function test_a_holiday_ahead_takes_its_days_out_of_the_list() {
		$this->configure( '2026-12-05T23:40:00+09:00', '23:00:00', '0', '14' );
		update_option( 'wc4jp-no-sun', '1' );
		$this->set_holiday( '2026-12-10', '2026-12-12' );

		$this->assert_dates( array_merge( $this->days( '2026-12-07', '2026-12-09' ), $this->days( '2026-12-14', '2026-12-21' ) ) );
	}

	/**
	 * While today is in the holiday, the list starts after it, as before.
	 */
	public function test_today_in_the_holiday_starts_the_list_after_it() {
		$this->configure( '2026-12-05T23:40:00+09:00', '23:00:00', '0', '14' );
		update_option( 'wc4jp-no-sun', '1' );
		$this->set_holiday( '2026-12-06', '2026-12-08' );

		$this->assert_dates( $this->days( '2026-12-09', '2026-12-23' ) );
	}

	/**
	 * Skipping the no-ship weekend can land in a holiday that starts on
	 * Monday: the first shipping day is then the day after the holiday.
	 */
	public function test_the_first_shipping_day_is_never_in_the_holiday() {
		$this->configure( '2026-12-26T10:00:00+09:00', '15:00:00', '0', '3' );
		update_option( 'wc4jp-no-sat', '1' );
		update_option( 'wc4jp-no-sun', '1' );
		$this->set_holiday( '2026-12-28', '2027-01-03' );

		$this->assert_dates( $this->days( '2027-01-04', '2027-01-07' ) );
	}

	/**
	 * With a start date of 2 days, a delivery date ships 2 days before it.
	 * 12/30 ships on 12/28, before the holiday, and stays; 12/31 to 1/5 would
	 * ship from 12/29 to 1/3 and go; 1/6 ships on 1/4, after the holiday.
	 */
	public function test_a_start_date_moves_the_days_left_out() {
		$this->configure( '2026-12-28T10:00:00+09:00', '15:00:00', '2', '10' );
		$this->set_holiday( '2026-12-29', '2027-01-03' );

		$this->assert_dates( array_merge( array( '2026-12-30' ), $this->days( '2027-01-06', '2027-01-09' ) ) );
	}

	/**
	 * A delivery date whose shipping day is a no-ship weekday ships on the
	 * day the store ships before it. With the holiday ending on Saturday 1/2
	 * and Sunday as a no-ship weekday, 1/4 would ship on Sunday 1/3, so on
	 * Saturday 1/2, in the holiday, and goes; 1/5 ships on Monday 1/4.
	 */
	public function test_a_no_ship_weekday_after_the_holiday_ships_in_it() {
		$this->configure( '2026-12-28T10:00:00+09:00', '15:00:00', '1', '10' );
		update_option( 'wc4jp-no-sun', '1' );
		$this->set_holiday( '2026-12-29', '2027-01-02' );

		$this->assert_dates( array_merge( array( '2026-12-29' ), $this->days( '2027-01-05', '2027-01-08' ) ) );
	}

	/**
	 * A shipping day that is a no-ship weekday at the start of the holiday
	 * moves back to before it. With the holiday from Sunday 12/27 and Sunday
	 * as a no-ship weekday, 12/28 would ship on Sunday 12/27, so on Saturday
	 * 12/26, and stays; 1/4 would ship on Sunday 1/3, so on Saturday 1/2, in
	 * the holiday, and goes.
	 */
	public function test_a_no_ship_weekday_at_the_holiday_start_ships_before_it() {
		$this->configure( '2026-12-24T10:00:00+09:00', '15:00:00', '1', '14' );
		update_option( 'wc4jp-no-sun', '1' );
		$this->set_holiday( '2026-12-27', '2027-01-03' );

		$this->assert_dates( array_merge( $this->days( '2026-12-25', '2026-12-28' ), $this->days( '2027-01-05', '2027-01-08' ) ) );
	}

	/**
	 * Turn every weekday but Sunday into a no-ship weekday.
	 */
	private function ship_on_sundays_only() {
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ) as $day ) {
			update_option( 'wc4jp-no-' . $day, '1' );
		}
	}

	/**
	 * The longest way to the first shipping day: six no-ship weekdays, the
	 * holiday (Sunday 12/13), six more no-ship weekdays, then Sunday 12/20.
	 */
	public function test_the_first_shipping_day_after_six_no_ship_weekdays_twice() {
		$this->configure( '2026-12-07T10:00:00+09:00', '15:00:00', '0', '7' );
		$this->ship_on_sundays_only();
		$this->set_holiday( '2026-12-13', '2026-12-13' );

		$this->assert_dates( $this->days( '2026-12-20', '2026-12-27' ) );
	}

	/**
	 * The longest way back to a shipping day: Saturday 12/19 ships six days
	 * before, on Sunday 12/13, in the holiday, and goes with the days before
	 * it back to 12/13; the days up to 12/12 ship on Sunday 12/06.
	 */
	public function test_a_shipping_day_six_no_ship_weekdays_back() {
		$this->configure( '2026-12-06T10:00:00+09:00', '15:00:00', '0', '14' );
		$this->ship_on_sundays_only();
		$this->set_holiday( '2026-12-13', '2026-12-13' );

		$this->assert_dates( array_merge( $this->days( '2026-12-06', '2026-12-12' ), array( '2026-12-20' ) ) );
	}

	/**
	 * A date_i18n filter that changes the digits (a calendar plugin) makes
	 * the list's dates unreadable. The list is still built: such a date is
	 * not shipped in the holiday, where reading it used to throw.
	 */
	public function test_a_date_filter_that_changes_the_digits() {
		$this->configure( '2026-12-28T10:00:00+09:00', '15:00:00', '0', '3' );
		$this->set_holiday( '2027-01-10', '2027-01-12' );
		add_filter(
			'date_i18n',
			static function ( $date ) {
				return strtr( $date, array_combine( range( 0, 9 ), array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ) ) );
			}
		);

		$this->assertCount( 4, $this->block_dates(), 'Checkout block' );
		$this->assertCount( 4, $this->classic_dates(), 'Classic checkout' );
	}

	/**
	 * Holiday terms that are not a holiday: half filled, reversed, unreadable
	 * or not saved. The classic checkout used to read a missing start date
	 * as "a holiday until the end date".
	 *
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	public static function no_holiday_cases() {
		return array(
			'not saved'           => array( false, false ),
			'both empty'          => array( '', '' ),
			'start date only'     => array( '2026-12-10', '' ),
			'end date only'       => array( '', '2026-12-12' ),
			'end before start'    => array( '2026-12-12', '2026-12-10' ),
			'unreadable start'    => array( 'abc', '2026-12-12' ),
			'unreadable end'      => array( '2026-12-10', 'abc' ),
			'all in the past'     => array( '2026-11-01', '2026-11-03' ),
			'after the last date' => array( '2026-12-22', '2026-12-25' ),
		);
	}

	/**
	 * A holiday term that is not a holiday, or that misses the list, leaves
	 * the list as it is.
	 *
	 * @dataProvider no_holiday_cases
	 *
	 * @param mixed $start The holiday start date.
	 * @param mixed $end   The holiday end date.
	 */
	public function test_no_holiday( $start, $end ) {
		$this->configure( '2026-12-05T23:40:00+09:00', '23:00:00', '0', '14' );
		update_option( 'wc4jp-no-sun', '1' );
		$this->set_holiday( $start, $end );

		$this->assert_dates( $this->days( '2026-12-07', '2026-12-21' ) );
	}

	/**
	 * A holiday longer than the rest of the list leaves the first date: the
	 * first shipping day is never in the holiday, so the list is never empty.
	 */
	public function test_the_list_is_never_empty() {
		$this->configure( '2026-12-28T10:00:00+09:00', '15:00:00', '0', '3' );
		$this->set_holiday( '2026-12-29', '2027-01-10' );

		$this->assert_dates( array( '2026-12-28' ) );
	}

	/**
	 * Every weekday as a no-ship weekday cannot be followed: the days are
	 * listed as without no-ship weekdays (the old loop never ended).
	 */
	public function test_every_weekday_as_a_no_ship_weekday() {
		$this->configure( '2026-12-28T10:00:00+09:00', '15:00:00', '0', '3' );
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $day ) {
			update_option( 'wc4jp-no-' . $day, '1' );
		}
		$this->set_holiday( '2026-12-30', '2026-12-30' );

		$this->assert_dates( array( '2026-12-28', '2026-12-29', '2026-12-31' ) );
	}
}
