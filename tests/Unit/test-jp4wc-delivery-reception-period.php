<?php
/**
 * Tests for the delivery term (配達予約可能期間) in force (#372).
 *
 * The settings screen showed 14 for a term that was never saved, and saved
 * '' when another setting was saved. The Checkout block read '' and 0 as 7,
 * the classic checkout compared its loop counter with the raw value and
 * listed no dates for '' in PHP 8, and a value that was not a number, or a
 * very large one, ran both loops until PHP ran out of memory.
 *
 * jp4wc_get_delivery_reception_period() now decides for both checkouts and
 * the settings endpoint: 7 for a value that is not a number, 0 for the first
 * date only, and no more than 365.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Delivery_Reception_Period_Test
 */
class JP4WC_Delivery_Reception_Period_Test extends WP_UnitTestCase {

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

		if ( ! class_exists( 'JP4WC_Settings_API' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-settings-api.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Settings_API' ) );

		$this->assertTrue( function_exists( 'jp4wc_get_delivery_reception_period' ) );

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
	 * @param string|null $time A time with its offset, e.g. 2026-12-07T10:00:00+09:00.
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
	 * Turn the delivery date field on: on Monday 2026-12-07 at 10:00, before
	 * the 15:00 deadline, with no start date, the first date is that day.
	 *
	 * @param mixed $period The saved reception period; false for no row.
	 */
	private function configure( $period ) {
		$this->set_now( '2026-12-07T10:00:00+09:00' );
		update_option( 'wc4jp-delivery-date', '1' );
		update_option( 'wc4jp-delivery-deadline', '15:00:00' );
		update_option( 'wc4jp-start-date', '0' );
		update_option( 'wc4jp-unspecified-date', 'Not specified' );
		if ( false === $period ) {
			delete_option( 'wc4jp-reception-period' );
		} else {
			update_option( 'wc4jp-reception-period', $period );
		}
	}

	/**
	 * The issue's case: a term that was never saved lists 8 dates at both
	 * checkouts, today and the 7 days after it.
	 */
	public function test_a_term_never_saved_lists_eight_dates() {
		$this->configure( false );

		$this->assert_dates( $this->days( '2026-12-07', '2026-12-14' ) );
	}

	/**
	 * The settings screen saved '' when another setting was saved; the
	 * classic checkout listed no dates for it.
	 */
	public function test_an_empty_term_lists_eight_dates() {
		$this->configure( '' );

		$this->assert_dates( $this->days( '2026-12-07', '2026-12-14' ) );
	}

	/**
	 * 0 offers the first date only; the Checkout block read it as 7.
	 */
	public function test_zero_lists_the_first_date_only() {
		$this->configure( '0' );

		$this->assert_dates( array( '2026-12-07' ) );
	}

	/**
	 * A term of N days lists N + 1 dates.
	 */
	public function test_a_term_lists_the_days_after_the_first_date() {
		$this->configure( '3' );

		$this->assert_dates( $this->days( '2026-12-07', '2026-12-10' ) );
	}

	/**
	 * A negative term counts as 0.
	 */
	public function test_a_negative_term_lists_the_first_date_only() {
		$this->configure( '-5' );

		$this->assert_dates( array( '2026-12-07' ) );
	}

	/**
	 * A term that is not a number is the default. It used to run both loops
	 * until PHP ran out of memory: in PHP 8, 0 <= 'abc' compares as strings.
	 */
	public function test_a_term_that_is_not_a_number_lists_eight_dates() {
		$this->configure( 'abc' );

		$this->assert_dates( $this->days( '2026-12-07', '2026-12-14' ) );
	}

	/**
	 * A term above 365 days lists a year and a day, however large it is.
	 *
	 * @dataProvider long_terms
	 *
	 * @param string $period The saved reception period.
	 */
	public function test_a_long_term_stops_at_365_days( $period ) {
		$this->configure( $period );

		$this->assert_dates( $this->days( '2026-12-07', '2027-12-07' ) );
	}

	/**
	 * Terms longer than the limit.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function long_terms() {
		return array(
			'just above'   => array( '400' ),
			'exponent'     => array( '1e10' ),
			'out of range' => array( '1e400' ),
		);
	}

	/**
	 * The term in force for a saved or posted value.
	 *
	 * @dataProvider values
	 *
	 * @param mixed $value    The value.
	 * @param int   $expected The term in days.
	 */
	public function test_the_term_in_force( $value, $expected ) {
		$this->assertSame( $expected, jp4wc_get_delivery_reception_period( $value ) );
	}

	/**
	 * Values and their terms.
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public function values() {
		return array(
			'empty'          => array( '', 7 ),
			'no row'         => array( false, 7 ),
			'true'           => array( true, 7 ),
			'not a number'   => array( 'abc', 7 ),
			'array'          => array( array( '14' ), 7 ),
			'zero'           => array( '0', 0 ),
			'integer'        => array( 14, 14 ),
			'string'         => array( '14', 14 ),
			'leading space'  => array( ' 5', 5 ),
			'decimal'        => array( '7.9', 7 ),
			'below one'      => array( '0.5', 0 ),
			'negative'       => array( '-1', 0 ),
			'the limit'      => array( '365', 365 ),
			'above it'       => array( '366', 365 ),
			'exponent'       => array( '1e10', 365 ),
			'infinite float' => array( '1e400', 365 ),
		);
	}

	/**
	 * Without a value, the saved option is read.
	 */
	public function test_the_term_in_force_reads_the_option() {
		$this->assertSame( 7, jp4wc_get_delivery_reception_period() );

		update_option( 'wc4jp-reception-period', '' );
		$this->assertSame( 7, jp4wc_get_delivery_reception_period() );

		update_option( 'wc4jp-reception-period', '21' );
		$this->assertSame( 21, jp4wc_get_delivery_reception_period() );
	}

	/**
	 * What the settings screen receives.
	 *
	 * @return array<string, mixed>
	 */
	private function reported_settings() {
		return ( new JP4WC_Settings_API() )->get_settings( new WP_REST_Request( 'GET', '/jp4wc/v1/settings' ) )->get_data();
	}

	/**
	 * The settings screen shows the term the checkouts use: 7 when the term
	 * was never saved, or saved empty, where it showed 14.
	 */
	public function test_the_settings_screen_is_given_the_term_in_force() {
		delete_option( 'wc4jp-reception-period' );
		$this->assertSame( '7', $this->reported_settings()['reception-period'] );

		update_option( 'wc4jp-reception-period', '' );
		$this->assertSame( '7', $this->reported_settings()['reception-period'] );

		update_option( 'wc4jp-reception-period', '0' );
		$this->assertSame( '0', $this->reported_settings()['reception-period'] );

		update_option( 'wc4jp-reception-period', '20' );
		$this->assertSame( '20', $this->reported_settings()['reception-period'] );
	}

	/**
	 * A save stores the term in force and answers with it, which the settings
	 * screen then shows.
	 *
	 * @dataProvider posted_terms
	 *
	 * @param mixed  $posted   The posted value.
	 * @param string $expected The saved value.
	 */
	public function test_a_save_stores_the_term_in_force( $posted, $expected ) {
		update_option( 'wc4jp-reception-period', '10' );

		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
		$request->set_body_params( array( 'reception-period' => $posted ) );
		$response = ( new JP4WC_Settings_API() )->update_settings( $request )->get_data();

		$this->assertSame( $expected, get_option( 'wc4jp-reception-period' ) );
		$this->assertSame( $expected, $response['reception-period'] );
	}

	/**
	 * Posted values and what is saved.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public function posted_terms() {
		return array(
			'empty'        => array( '', '7' ),
			'zero'         => array( '0', '0' ),
			'a term'       => array( '14', '14' ),
			'not a number' => array( 'abc', '7' ),
			'negative'     => array( '-3', '0' ),
			'too long'     => array( '1000', '365' ),
		);
	}
}
