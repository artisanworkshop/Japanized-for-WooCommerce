<?php
/**
 * Tests for the delivery deadline in the site's time zone (#371).
 *
 * The first delivery date moves to the next day once the delivery deadline
 * (最終集荷時間) has passed. The deadline used to be put on PHP's date, which
 * WordPress keeps in UTC, so between 0:00 and 9:00 in Japan it always looked
 * passed and the "next day", taken from the UTC date, was the site's today.
 * Both checkouts now decide in the site's time zone.
 *
 * The classic checkout also read an empty start date (配達予約可能開始日,
 * saved as '' until the field is changed) as "today", which threw away the
 * deadline, holiday and no-ship weekday result; it is 0 now, as at the
 * Checkout block.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Delivery_Deadline_Test
 */
class JP4WC_Delivery_Deadline_Test extends WP_UnitTestCase {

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
	 * @param string|null $time A time with its offset, e.g. 2026-12-06T00:11:00+09:00.
	 */
	private function set_now( $time ) {
		$now = null === $time ? null : new DateTimeImmutable( $time );
		foreach ( array( 'JP4WC_Delivery_Blocks_Integration', 'JP4WC_Delivery' ) as $class ) {
			( new ReflectionProperty( $class, 'now' ) )->setValue( null, $now );
		}
	}

	/**
	 * Set the site's time zone by name.
	 *
	 * @param string $timezone A time zone name, e.g. Asia/Tokyo.
	 */
	private function set_time_zone( $timezone ) {
		update_option( 'timezone_string', $timezone );
		update_option( 'gmt_offset', '' );
	}

	/**
	 * Today by the deadline, as the Checkout block decides it.
	 *
	 * @param mixed $deadline The saved deadline.
	 * @return string
	 */
	private function block_today( $deadline ) {
		$method = new ReflectionMethod( 'JP4WC_Delivery_Blocks_Integration', 'get_today_by_deadline' );
		return $method->invoke( new JP4WC_Delivery_Blocks_Integration(), $deadline );
	}

	/**
	 * Today by the deadline, as the classic checkout decides it.
	 *
	 * @param mixed $deadline The saved deadline.
	 * @return string
	 */
	private function classic_today( $deadline ) {
		return ( new JP4WC_Delivery() )->jp4wc_set_by_delivery_deadline( $deadline );
	}

	/**
	 * Option values and labels the Checkout block offers, in order.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function block_options() {
		$method = new ReflectionMethod( 'JP4WC_Delivery_Blocks_Integration', 'get_delivery_date_options' );
		return $method->invoke( new JP4WC_Delivery_Blocks_Integration() );
	}

	/**
	 * Option values and texts of the classic checkout's date select, in order,
	 * without the "not specified" option.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function classic_options() {
		// The settings delivery_date_designation() passes.
		$setting = array();
		foreach ( array( 'delivery-deadline', 'start-date', 'reception-period', 'unspecified-date', 'holiday-start-date', 'holiday-end-date', 'day-of-week' ) as $key ) {
			$setting[ $key ] = get_option( 'wc4jp-' . $key );
		}

		ob_start();
		( new JP4WC_Delivery() )->delivery_date_display( $setting );
		$html = ob_get_clean();

		preg_match_all( '#<option value="([^"]*)">([^<]*)</option>#', $html, $matches, PREG_SET_ORDER );
		$options = array();
		foreach ( $matches as $match ) {
			if ( '0' !== $match[1] ) {
				$options[] = array( $match[1], $match[2] );
			}
		}
		return $options;
	}

	/**
	 * Turn the delivery date field on.
	 *
	 * @param string $deadline   Delivery deadline.
	 * @param string $start_date Start date (days).
	 * @param string $period     Reception period (days).
	 */
	private function configure_dates( $deadline, $start_date = '0', $period = '3' ) {
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-deadline', $deadline );
		update_option( 'wc4jp-start-date', $start_date );
		update_option( 'wc4jp-reception-period', $period );
		update_option( 'wc4jp-unspecified-date', 'Not specified' );
		update_option( 'wc4jp-day-of-week', '1' );
	}

	/**
	 * Times, deadlines and the first day they give.
	 *
	 * @return array<string, array{0: string, 1: string, 2: mixed, 3: string}>
	 */
	public static function deadline_cases() {
		return array(
			// The issue's cases: 0:11 in Japan is still the day before in UTC.
			'0:11 JST, deadline 0:10 passed'          => array( 'Asia/Tokyo', '2026-12-06T00:11:00+09:00', '00:10:00', '2026-12-07' ),
			'0:11 JST, deadline 23:59 not yet'        => array( 'Asia/Tokyo', '2026-12-06T00:11:00+09:00', '23:59:00', '2026-12-06' ),
			'0:11 JST, deadline 10:00 not yet'        => array( 'Asia/Tokyo', '2026-12-06T00:11:00+09:00', '10:00:00', '2026-12-06' ),
			'23:46 JST, deadline 23:59 not yet'       => array( 'Asia/Tokyo', '2026-12-05T23:46:00+09:00', '23:59:00', '2026-12-05' ),
			'23:46 JST, deadline 0:10 passed'         => array( 'Asia/Tokyo', '2026-12-05T23:46:00+09:00', '00:10:00', '2026-12-06' ),
			'8:59 JST, deadline 8:30 passed'          => array( 'Asia/Tokyo', '2026-12-06T08:59:00+09:00', '08:30:00', '2026-12-07' ),
			'deadline without seconds'                => array( 'Asia/Tokyo', '2026-12-06T00:11:00+09:00', '00:10', '2026-12-07' ),
			'the same instant given in UTC'           => array( 'Asia/Tokyo', '2026-12-05T15:11:00+00:00', '00:10:00', '2026-12-07' ),
			// Daytime, which worked before.
			'14:59 JST, deadline 15:00 not yet'       => array( 'Asia/Tokyo', '2026-12-06T14:59:00+09:00', '15:00:00', '2026-12-06' ),
			'15:00:00 JST, deadline 15:00 not passed' => array( 'Asia/Tokyo', '2026-12-06T15:00:00+09:00', '15:00:00', '2026-12-06' ),
			'15:01 JST, deadline 15:00 passed'        => array( 'Asia/Tokyo', '2026-12-06T15:01:00+09:00', '15:00:00', '2026-12-07' ),
			'last day of the year, deadline passed'   => array( 'Asia/Tokyo', '2026-12-31T23:30:00+09:00', '15:00:00', '2027-01-01' ),
			// West of UTC, the UTC date is already the next day in the evening.
			'20:00 New York, deadline 19:00 passed'   => array( 'America/New_York', '2026-12-06T20:00:00-05:00', '19:00:00', '2026-12-07' ),
			'18:30 New York, deadline 19:00 not yet'  => array( 'America/New_York', '2026-12-06T18:30:00-05:00', '19:00:00', '2026-12-06' ),
			// Daylight saving time starts at 23:00 in Nuuk on 2026-03-28, so
			// 23:30 the next day does not exist: the next day is still the 28th.
			'23:30 Nuuk before the change to DST'     => array( 'America/Nuuk', '2026-03-27T23:30:00-02:00', '15:00:00', '2026-03-28' ),
			// An empty or unreadable deadline counts as passed, as it always has.
			'empty deadline at exactly 0:00 JST'      => array( 'Asia/Tokyo', '2026-12-06T00:00:00+09:00', '', '2026-12-07' ),
			'empty deadline at 0:11 JST'              => array( 'Asia/Tokyo', '2026-12-06T00:11:00+09:00', '', '2026-12-07' ),
			'empty deadline at 10:00 JST'             => array( 'Asia/Tokyo', '2026-12-06T10:00:00+09:00', '', '2026-12-07' ),
			'missing deadline'                        => array( 'Asia/Tokyo', '2026-12-06T10:00:00+09:00', false, '2026-12-07' ),
			'unreadable deadline'                     => array( 'Asia/Tokyo', '2026-12-06T10:00:00+09:00', 'abc', '2026-12-07' ),
		);
	}

	/**
	 * Both checkouts decide today by the deadline in the site's time zone.
	 *
	 * @dataProvider deadline_cases
	 *
	 * @param string $timezone The site's time zone.
	 * @param string $now      The current time.
	 * @param mixed  $deadline The saved deadline.
	 * @param string $expected The first day.
	 */
	public function test_today_by_deadline_is_in_the_site_time_zone( $timezone, $now, $deadline, $expected ) {
		$this->set_time_zone( $timezone );
		$this->set_now( $now );

		$this->assertSame( $expected, $this->block_today( $deadline ), 'Checkout block' );
		$this->assertSame( $expected, $this->classic_today( $deadline ), 'Classic checkout' );
	}

	/**
	 * A site set to a UTC offset rather than a time zone name decides the same way.
	 */
	public function test_today_by_deadline_with_a_utc_offset() {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 9 );
		$this->set_now( '2026-12-06T00:11:00+09:00' );

		$this->assertSame( '2026-12-07', $this->block_today( '00:10:00' ) );
		$this->assertSame( '2026-12-07', $this->classic_today( '00:10:00' ) );
		$this->assertSame( '2026-12-06', $this->block_today( '23:59:00' ) );
		$this->assertSame( '2026-12-06', $this->classic_today( '23:59:00' ) );
	}

	/**
	 * The Checkout block lists the days from the next day once the deadline
	 * passed at 0:11 in Japan, with their weekdays.
	 */
	public function test_block_options_start_the_next_day_after_the_deadline() {
		$this->set_time_zone( 'Asia/Tokyo' );
		$this->set_now( '2026-12-06T00:11:00+09:00' );
		$this->configure_dates( '00:10:00' );

		$this->assertSame(
			array(
				array(
					'value' => '2026-12-07',
					'label' => '2026/12/07(Mon)',
				),
				array(
					'value' => '2026-12-08',
					'label' => '2026/12/08(Tue)',
				),
				array(
					'value' => '2026-12-09',
					'label' => '2026/12/09(Wed)',
				),
				array(
					'value' => '2026-12-10',
					'label' => '2026/12/10(Thr)',
				),
			),
			$this->block_options()
		);
	}

	/**
	 * The Checkout block lists the days from today while the deadline is ahead.
	 */
	public function test_block_options_start_today_before_the_deadline() {
		$this->set_time_zone( 'Asia/Tokyo' );
		$this->set_now( '2026-12-06T00:11:00+09:00' );
		$this->configure_dates( '23:59:00' );

		$this->assertSame( '2026-12-06', $this->block_options()[0]['value'] );
	}

	/**
	 * The classic checkout lists the days from the next day once the deadline
	 * passed at 0:11 in Japan, with their weekdays.
	 */
	public function test_classic_options_start_the_next_day_after_the_deadline() {
		$this->set_time_zone( 'Asia/Tokyo' );
		$this->set_now( '2026-12-06T00:11:00+09:00' );
		$this->configure_dates( '00:10:00' );

		$this->assertSame(
			array(
				array( '2026-12-07', '2026/12/07(Mon)' ),
				array( '2026-12-08', '2026/12/08(Tue)' ),
				array( '2026-12-09', '2026/12/09(Wed)' ),
				array( '2026-12-10', '2026/12/10(Thr)' ),
			),
			$this->classic_options()
		);
	}

	/**
	 * The classic checkout lists the days from today while the deadline is ahead.
	 */
	public function test_classic_options_start_today_before_the_deadline() {
		$this->set_time_zone( 'Asia/Tokyo' );
		$this->set_now( '2026-12-06T00:11:00+09:00' );
		$this->configure_dates( '23:59:00' );

		$this->assertSame( '2026-12-06', $this->classic_options()[0][0] );
	}

	/**
	 * Start dates as the settings screen may save them, and the first day the
	 * classic checkout offers on Saturday 2027-03-06 before the deadline, with
	 * Saturday and Sunday as no-ship weekdays.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function start_date_cases() {
		return array(
			'empty, as saved until the field is changed' => array( '', '2027-03-08' ),
			'missing'                                    => array( false, '2027-03-08' ),
			'0'                                          => array( '0', '2027-03-08' ),
			'2'                                          => array( '2', '2027-03-10' ),
			// Read as a whole number at both checkouts since 3.4.1 (#381);
			// the Checkout block used to start '2日' today and '1.5' later.
			'2日'                                         => array( '2日', '2027-03-10' ),
			'1.5'                                        => array( '1.5', '2027-03-09' ),
		);
	}

	/**
	 * An empty start date is 0 at the classic checkout, so the no-ship
	 * weekdays (and the deadline and holidays) still move the first day.
	 *
	 * @dataProvider start_date_cases
	 *
	 * @param mixed  $start_date The saved start date.
	 * @param string $expected   The first day.
	 */
	public function test_classic_start_date( $start_date, $expected ) {
		$this->set_time_zone( 'Asia/Tokyo' );
		$this->set_now( '2027-03-06T10:00:00+09:00' );
		$this->configure_dates( '15:00:00' );
		update_option( 'wc4jp-no-sat', '1' );
		update_option( 'wc4jp-no-sun', '1' );
		if ( false === $start_date ) {
			delete_option( 'wc4jp-start-date' );
		} else {
			update_option( 'wc4jp-start-date', $start_date );
		}

		$this->assertSame( $expected, $this->classic_options()[0][0], 'Classic checkout' );
		$this->assertSame( $expected, $this->block_options()[0]['value'], 'Checkout block' );
	}

	/**
	 * Without a time set by a test, the real current time is used.
	 */
	public function test_real_time_is_used_by_default() {
		$this->set_time_zone( 'Asia/Tokyo' );
		$before = current_datetime();
		$days   = array(
			'block passed'    => $this->block_today( 'abc' ),
			'classic passed'  => $this->classic_today( 'abc' ),
			'block not yet'   => $this->block_today( '23:59:59' ),
			'classic not yet' => $this->classic_today( '23:59:59' ),
		);
		$after  = current_datetime();

		$today    = $before->format( 'Y-m-d' );
		$tomorrow = $before->modify( 'tomorrow' )->format( 'Y-m-d' );

		if ( $after->format( 'Y-m-d' ) === $today && $after->format( 'H:i:s' ) < '23:59:59' ) {
			// An unreadable deadline always counts as passed.
			$this->assertSame( $tomorrow, $days['block passed'] );
			$this->assertSame( $tomorrow, $days['classic passed'] );
			// 23:59:59 has not passed yet.
			$this->assertSame( $today, $days['block not yet'] );
			$this->assertSame( $today, $days['classic not yet'] );
			return;
		}

		// The calls ran into the last second of the day or past midnight.
		$days_after = array( $tomorrow, $after->modify( 'tomorrow' )->format( 'Y-m-d' ) );
		$this->assertContains( $days['block passed'], $days_after );
		$this->assertContains( $days['classic passed'], $days_after );
		$this->assertContains( $days['block not yet'], array_merge( array( $today ), $days_after ) );
		$this->assertContains( $days['classic not yet'], array_merge( array( $today ), $days_after ) );
	}
}
