<?php
/**
 * Tests for the times of "Delivery time zone management" (#382).
 *
 * Up to 3.4.x the settings API saved the time zone rows as they were posted,
 * without sanitizing them or checking the times, and both checkouts offered
 * them as they were: "１８：００-２０：００", "9:00-12:00" (which JP4WC PRO's
 * Yamato B2 export cannot match) or markup. The rows are now sanitized and a
 * time that reads as one is written as HH:MM, when they are saved and when the
 * settings screen reads them. Any other value, and every row, is kept: every
 * tab of the settings screen posts the rows, and the screen warns about them.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Delivery_Time_Zone_Settings_Test
 */
class JP4WC_Delivery_Time_Zone_Settings_Test extends WP_UnitTestCase {

	/**
	 * Settings endpoint controller.
	 *
	 * @var JP4WC_Settings_API
	 */
	private $api;

	/**
	 * Options this test touches.
	 *
	 * @var string[]
	 */
	private $options = array(
		'wc4jp_time_zone_details',
		'wc4jp-delivery-time-morning',
		'wc4jp-delivery-time-zone',
	);

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'JP4WC_Settings_API' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/admin/class-jp4wc-settings-api.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Settings_API' ) );

		if ( ! class_exists( 'JP4WC_Delivery_Blocks_Integration' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/blocks/class-jp4wc-delivery-blocks-integration.php';
		}
		$this->assertTrue( class_exists( 'JP4WC_Delivery_Blocks_Integration' ) );

		$this->assertTrue( function_exists( 'jp4wc_normalize_delivery_time' ) );
		$this->assertTrue( function_exists( 'jp4wc_normalize_delivery_time_zones' ) );

		$this->api = new JP4WC_Settings_API();
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Tear down test environment after each test.
	 */
	public function tearDown(): void {
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
		parent::tearDown();
	}

	/**
	 * Times that read as a time of day, and how they are written.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public function times_that_read_as_one() {
		return array(
			'HH:MM'                       => array( '14:00', '14:00' ),
			'one-digit hour'              => array( '9:00', '09:00' ),
			'midnight'                    => array( '0:00', '00:00' ),
			'last minute'                 => array( '23:59', '23:59' ),
			'full-width digits and colon' => array( '１８：００', '18:00' ),
			'full-width one-digit hour'   => array( '９：３０', '09:30' ),
			'full-width colon only'       => array( '20：00', '20:00' ),
			'spaces'                      => array( ' 09:00 ', '09:00' ),
			'ideographic spaces'          => array( "\u{3000}9:00\u{3000}", '09:00' ),
			'markup'                      => array( '<b>9:00</b>', '09:00' ),
			'line break'                  => array( "9:00\n", '09:00' ),
		);
	}

	/**
	 * A time that reads as a time of day is written as HH:MM.
	 *
	 * @dataProvider times_that_read_as_one
	 *
	 * @param mixed  $time     The time as posted.
	 * @param string $expected The time as saved.
	 */
	public function test_a_time_is_written_as_hh_mm( $time, $expected ) {
		$this->assertSame( $expected, jp4wc_normalize_delivery_time( $time ) );
	}

	/**
	 * Values that do not read as a time of day.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public function values_kept_as_entered() {
		return array(
			'hour in kanji'                 => array( '14時', '14時' ),
			'full-width hour in kanji'      => array( '１４時', '１４時' ),
			'hour and minute in kanji'      => array( '14時30分', '14時30分' ),
			'24:00'                         => array( '24:00', '24:00' ),
			// Left in full width: only a value that reads as a time is rewritten.
			'full-width 24:00'              => array( '２４：００', '２４：００' ),
			'minute 60'                     => array( '9:60', '9:60' ),
			'seconds'                       => array( '09:00:00', '09:00:00' ),
			'three-digit hour'              => array( '009:00', '009:00' ),
			'a word'                        => array( 'AM & PM', 'AM & PM' ),
			'trailing line break in a word' => array( "14時\n", '14時' ),
			'a number'                      => array( 9, '9' ),
			'a float'                       => array( 9.5, '9.5' ),
			'empty'                         => array( '', '' ),
			'spaces only'                   => array( " \u{3000} ", '' ),
		);
	}

	/**
	 * Any other value is kept as entered, sanitized and without the spaces
	 * around it, and a number becomes text.
	 *
	 * @dataProvider values_kept_as_entered
	 *
	 * @param mixed  $time     The time as posted.
	 * @param string $expected The time as saved.
	 */
	public function test_any_other_value_is_kept_as_entered( $time, $expected ) {
		$this->assertSame( $expected, jp4wc_normalize_delivery_time( $time ) );
	}

	/**
	 * A value that is not text or a number is no time.
	 */
	public function test_a_value_that_is_not_text_is_empty() {
		foreach ( array( null, true, false, array( '09:00' ), new stdClass() ) as $value ) {
			$this->assertSame( '', jp4wc_normalize_delivery_time( $value ) );
		}
	}

	/**
	 * Every row is kept with its two times, numbered from 0; only an entry
	 * that is not a row is dropped.
	 */
	public function test_every_row_is_kept_with_its_two_times() {
		$rows = array(
			3     => array(
				'start_time' => '9:00',
				'end_time'   => '１２：００',
				'label'      => 'extra',
			),
			'x'   => 'not a row',
			7     => array(
				'start_time' => '14時',
				'end_time'   => '16時',
			),
			8     => array(
				'start_time' => '20:00',
				'end_time'   => '',
			),
			9     => array(
				'start_time' => '18:00',
				'end_time'   => '16:00',
			),
			10    => array(),
			'end' => array( 'end_time' => 21 ),
		);

		$this->assertSame(
			array(
				array(
					'start_time' => '09:00',
					'end_time'   => '12:00',
				),
				array(
					'start_time' => '14時',
					'end_time'   => '16時',
				),
				array(
					'start_time' => '20:00',
					'end_time'   => '',
				),
				array(
					'start_time' => '18:00',
					'end_time'   => '16:00',
				),
				array(
					'start_time' => '',
					'end_time'   => '',
				),
				array(
					'start_time' => '',
					'end_time'   => '21',
				),
			),
			jp4wc_normalize_delivery_time_zones( $rows )
		);
	}

	/**
	 * Saves the given value of timeZones through the settings endpoint.
	 *
	 * @param mixed $time_zones The posted rows.
	 */
	private function save_time_zones( $time_zones ) {
		$request = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'timeZones' => $time_zones ) ) );
		$this->api->update_settings( $request );
	}

	/**
	 * Saving writes the rows sanitized, with their times as HH:MM where they
	 * read as one, and keeps the others.
	 */
	public function test_saving_normalizes_the_rows() {
		$this->save_time_zones(
			array(
				array(
					'start_time' => '１８：００',
					'end_time'   => '２０：００',
				),
				array(
					'start_time' => '9:00',
					'end_time'   => '<script>x</script>12:00',
				),
				array(
					'start_time' => '14時',
					'end_time'   => '16時',
				),
				array(
					'start_time' => '20:00',
					'end_time'   => '',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'start_time' => '18:00',
					'end_time'   => '20:00',
				),
				array(
					'start_time' => '09:00',
					'end_time'   => '12:00',
				),
				array(
					'start_time' => '14時',
					'end_time'   => '16時',
				),
				array(
					'start_time' => '20:00',
					'end_time'   => '',
				),
			),
			get_option( 'wc4jp_time_zone_details' )
		);
	}

	/**
	 * A malformed timeZones leaves the saved rows as they are, including an
	 * array that holds no row, such as a single row object instead of a list.
	 */
	public function test_a_malformed_value_leaves_the_saved_rows() {
		$saved = array(
			array(
				'start_time' => '14時',
				'end_time'   => '16時',
			),
		);
		update_option( 'wc4jp_time_zone_details', $saved );

		$values = array(
			'rows',
			9,
			null,
			true,
			array(
				'start_time' => '9:00',
				'end_time'   => '12:00',
			),
			array( 'a' ),
		);
		foreach ( $values as $value ) {
			$this->save_time_zones( $value );
			$this->assertSame( $saved, get_option( 'wc4jp_time_zone_details' ), wp_json_encode( $value ) );
		}
	}

	/**
	 * Saving no row leaves none.
	 */
	public function test_saving_no_row_leaves_none() {
		update_option(
			'wc4jp_time_zone_details',
			array(
				array(
					'start_time' => '14:00',
					'end_time'   => '16:00',
				),
			)
		);

		$this->save_time_zones( array() );

		$this->assertSame( array(), get_option( 'wc4jp_time_zone_details' ) );
	}

	/**
	 * The settings screen reads the rows as the next save writes them, and
	 * the checkouts keep the saved rows until then.
	 */
	public function test_the_screen_reads_the_rows_as_the_next_save_writes_them() {
		$saved = array(
			3 => array(
				'start_time' => '9:00',
				'end_time'   => '１２：００',
			),
			5 => array(
				'start_time' => '14時',
				'end_time'   => 16,
			),
		);
		update_option( 'wc4jp_time_zone_details', $saved );
		update_option( 'wc4jp-delivery-time-zone', '1' );

		$settings = $this->api->get_settings( new WP_REST_Request( 'GET', '/jp4wc/v1/settings' ) )->get_data();

		$this->assertSame(
			array(
				array(
					'start_time' => '09:00',
					'end_time'   => '12:00',
				),
				array(
					'start_time' => '14時',
					'end_time'   => '16',
				),
			),
			$settings['timeZones']
		);
		$this->assertSame( $saved, get_option( 'wc4jp_time_zone_details' ), 'Reading the settings must not write them.' );

		$method = new ReflectionMethod( 'JP4WC_Delivery_Blocks_Integration', 'get_time_zone_options' );
		$this->assertSame(
			array( '9:00-１２：００', '14時-16' ),
			array_column( $method->invoke( new JP4WC_Delivery_Blocks_Integration() ), 'value' ),
			'The Checkout block offers the saved rows until the settings are saved.'
		);
	}

	/**
	 * Saved rows that are not an array read as none.
	 */
	public function test_malformed_saved_rows_read_as_none() {
		update_option( 'wc4jp_time_zone_details', 'rows' );

		$settings = $this->api->get_settings( new WP_REST_Request( 'GET', '/jp4wc/v1/settings' ) )->get_data();

		$this->assertSame( array(), $settings['timeZones'] );
	}

	/**
	 * What the settings screen reads, it saves back unchanged.
	 */
	public function test_saving_what_was_read_changes_nothing_more() {
		update_option(
			'wc4jp_time_zone_details',
			array(
				array(
					'start_time' => '9:00',
					'end_time'   => '12:00',
				),
				array(
					'start_time' => '夕方',
					'end_time'   => '',
				),
			)
		);
		$read = $this->api->get_settings( new WP_REST_Request( 'GET', '/jp4wc/v1/settings' ) )->get_data()['timeZones'];

		$this->save_time_zones( $read );

		$this->assertSame( $read, get_option( 'wc4jp_time_zone_details' ) );
		$this->assertSame( $read, $this->api->get_settings( new WP_REST_Request( 'GET', '/jp4wc/v1/settings' ) )->get_data()['timeZones'] );
	}
}
