<?php
/**
 * Tests for the [jp4wc_law] shortcode and its empty required items (#375).
 *
 * Up to 3.4.3 one empty required item replaced the whole table with a notice
 * for the store manager, which visitors saw too. Visitors now see the items
 * entered, and only users who can manage WooCommerce see the empty items,
 * above the table.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Law_Shortcode_Test
 */
class JP4WC_Law_Shortcode_Test extends WP_UnitTestCase {

	/**
	 * A value for every item, keyed by setting name without the wc4jp- prefix.
	 */
	const VALUES = array(
		'law-shop-name'    => 'Sample Shop',
		'law-company-name' => 'Sample Company',
		'law-owner-name'   => 'Taro Yamada',
		'law-manager-name' => 'Hanako Yamada',
		'law-location'     => '1-2-3 Chiyoda, Tokyo',
		'law-contact'      => 'info@example.com',
		'law-tel'          => '03-0000-0000',
		'law-price'        => 'Shown on each product page',
		'law-payment'      => 'Credit card, bank transfer',
		'law-purchase'     => 'From the cart page',
		'law-delivery'     => 'Within 3 days',
		'law-cost'         => 'Shipping 600 yen',
		'law-return'       => 'Within 8 days of delivery',
		'law-special'      => 'None',
	);

	/**
	 * The items the notice lists when they are empty, in the order of the table.
	 */
	const REQUIRED = array(
		'law-shop-name',
		'law-company-name',
		'law-owner-name',
		'law-location',
		'law-contact',
		'law-price',
		'law-payment',
		'law-purchase',
		'law-delivery',
		'law-cost',
		'law-return',
	);

	/**
	 * The notice sentence in English, and in the bundled Japanese translation.
	 */
	const NOTICE    = 'The following required items of &quot;Notation based on the Specified Commercial Transactions Law&quot; are empty, so the table leaves them out.';
	const NOTICE_JA = '「特定商取引法に基づく表記」の次の必須項目が入力されていないため、表に出ていません。';

	/**
	 * Path of a language pack, when a test made one.
	 *
	 * @var string
	 */
	private $pack = '';

	/**
	 * Locale of the translation controller before the test.
	 *
	 * @var string
	 */
	private $previous_locale = '';

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		foreach ( self::VALUES as $key => $value ) {
			update_option( 'wc4jp-' . $key, $value );
		}
		wp_set_current_user( 0 );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		foreach ( array_keys( self::VALUES ) as $key ) {
			delete_option( 'wc4jp-' . $key );
		}
		if ( '' !== $this->pack ) {
			unload_textdomain( 'woocommerce-for-japan', true );
			remove_filter( 'pre_determine_locale', array( $this, 'japanese' ) );
			WP_Translation_Controller::get_instance()->set_locale( $this->previous_locale );
			wp_delete_file( $this->pack );
		}
		wp_dequeue_script( 'jp4wc-admin-settings' );
		wp_deregister_script( 'jp4wc-admin-settings' );
		wp_dequeue_style( 'jp4wc-admin-settings' );
		wp_deregister_style( 'jp4wc-admin-settings' );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Sets the locale to Japanese (pre_determine_locale).
	 *
	 * @return string
	 */
	public function japanese() {
		return 'ja';
	}

	/**
	 * Logs in an editor, with or without the capability to manage WooCommerce.
	 *
	 * Granted by hand: WooCommerce's shop_manager role is not there in every test environment (CI).
	 *
	 * @param bool $manage_woocommerce Whether the user manages WooCommerce.
	 */
	private function log_in( $manage_woocommerce ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		if ( $manage_woocommerce ) {
			wp_get_current_user()->add_cap( 'manage_woocommerce' );
		}
	}

	/**
	 * Empties items.
	 *
	 * @param string[] $keys Setting names without the wc4jp- prefix.
	 */
	private function empty_items( array $keys ) {
		foreach ( $keys as $key ) {
			update_option( 'wc4jp-' . $key, '' );
		}
	}

	/**
	 * Returns what the shortcode prints.
	 *
	 * @return string
	 */
	private function render() {
		return do_shortcode( '[jp4wc_law]' );
	}

	/**
	 * Returns the labels of the table rows, in order.
	 *
	 * @param string $html Output of the shortcode.
	 * @return string[]
	 */
	private function row_labels( $html ) {
		preg_match_all( '#<tr><th>(.*?)</th><td>#', $html, $matches );
		return $matches[1];
	}

	/**
	 * Returns the items the notice lists, in order.
	 *
	 * @param string $html Output of the shortcode.
	 * @return string[]
	 */
	private function notice_items( $html ) {
		if ( ! preg_match( '#<div class="jp4wc-law-notice" role="note">.*?<ul>(.*?)</ul>#s', $html, $notice ) ) {
			return array();
		}
		preg_match_all( '#<li>(.*?)</li>#', $notice[1], $matches );
		return $matches[1];
	}

	/**
	 * Returns the labels of items.
	 *
	 * @param string[] $keys Setting names without the wc4jp- prefix.
	 * @return string[]
	 */
	private function labels( array $keys ) {
		$items = JP4WC_Shortcodes::law_items();
		return array_map(
			static function ( $key ) use ( $items ) {
				return $items[ $key ]['label'];
			},
			$keys
		);
	}

	/**
	 * Every item entered: the whole table, and no notice even for a store manager.
	 */
	public function test_every_item_entered_shows_the_whole_table() {
		$this->assertTrue( shortcode_exists( 'jp4wc_law' ) );
		$this->log_in( true );

		$html = $this->render();

		$this->assertSame( $this->labels( array_keys( self::VALUES ) ), $this->row_labels( $html ) );
		$this->assertStringContainsString( '<tr><th>Location</th><td>1-2-3 Chiyoda, Tokyo</td></tr>', $html );
		$this->assertStringNotContainsString( 'jp4wc-law-notice', $html );
	}

	/**
	 * A required item left empty: visitors still see the table, without that row and without the notice.
	 */
	public function test_visitors_see_the_items_entered_when_a_required_item_is_empty() {
		$this->empty_items( array( 'law-location' ) );

		$html = $this->render();

		$expected = array_keys( self::VALUES );
		unset( $expected[ array_search( 'law-location', $expected, true ) ] );
		$this->assertSame( $this->labels( array_values( $expected ) ), $this->row_labels( $html ) );
		$this->assertStringContainsString( '<tr><th>Shop Name</th><td>Sample Shop</td></tr>', $html );
		$this->assertStringNotContainsString( 'jp4wc-law-notice', $html );
		$this->assertStringNotContainsString( 'required items', $html );
		$this->assertStringNotContainsString( 'jp4wc-settings', $html );
	}

	/**
	 * A user who cannot manage WooCommerce sees no notice either.
	 */
	public function test_users_who_cannot_manage_woocommerce_see_no_notice() {
		$this->empty_items( array( 'law-location' ) );
		$this->log_in( false );

		$html = $this->render();

		$this->assertStringContainsString( '<table', $html );
		$this->assertStringNotContainsString( 'jp4wc-law-notice', $html );
	}

	/**
	 * A store manager sees the empty items above the table, with a link to the Commercial Law tab.
	 */
	public function test_store_managers_see_the_empty_items_above_the_table() {
		$this->empty_items( array( 'law-payment', 'law-location' ) );
		$this->log_in( true );

		$html = $this->render();

		$this->assertSame( array( 'Location', 'Payment method' ), $this->notice_items( $html ) );
		$this->assertStringContainsString( self::NOTICE, $html );
		$this->assertStringContainsString( 'Only users who can manage WooCommerce see this message.', $html );
		$this->assertSame( 1, preg_match( '#<a href="([^"]*)">Enter them on the Commercial Law tab of the JP4WC settings</a>#', $html, $link ) );
		// Compared decoded: WordPress 7.2 escapes & in URLs as &#38;, 7.1 as &#038;.
		$this->assertSame( admin_url( 'admin.php?page=jp4wc-settings&tab=law' ), html_entity_decode( $link[1], ENT_QUOTES ) );

		$notice = strpos( $html, 'jp4wc-law-notice' );
		$table  = strpos( $html, '<table' );
		$this->assertIsInt( $notice );
		$this->assertIsInt( $table );
		$this->assertLessThan( $table, $notice );
		$this->assertNotContains( 'Location', $this->row_labels( $html ) );
		$this->assertContains( 'Shop Name', $this->row_labels( $html ) );
	}

	/**
	 * The three items that are not required leave the notice out when empty.
	 */
	public function test_items_that_are_not_required_raise_no_notice() {
		$this->empty_items( array( 'law-manager-name', 'law-tel', 'law-special' ) );
		$this->log_in( true );

		$html = $this->render();

		$this->assertStringNotContainsString( 'jp4wc-law-notice', $html );
		$this->assertSame( $this->labels( self::REQUIRED ), $this->row_labels( $html ) );
	}

	/**
	 * Nothing entered: visitors see nothing, not an empty table.
	 */
	public function test_visitors_see_nothing_when_every_item_is_empty() {
		$this->empty_items( array_keys( self::VALUES ) );

		$this->assertSame( '', $this->render() );
	}

	/**
	 * Nothing entered: a store manager sees the notice with every required item, and no table.
	 */
	public function test_store_managers_see_only_the_notice_when_every_item_is_empty() {
		$this->empty_items( array_keys( self::VALUES ) );
		$this->log_in( true );

		$html = $this->render();

		$this->assertSame( $this->labels( self::REQUIRED ), $this->notice_items( $html ) );
		$this->assertStringNotContainsString( '<table', $html );
	}

	/**
	 * Spaces alone count as empty, and "0" counts as a value.
	 */
	public function test_spaces_alone_are_empty_and_zero_is_a_value() {
		update_option( 'wc4jp-law-location', " \n\t " );
		update_option( 'wc4jp-law-tel', '0' );
		$this->log_in( true );

		$html = $this->render();

		$this->assertSame( array( 'Location' ), $this->notice_items( $html ) );
		$this->assertNotContains( 'Location', $this->row_labels( $html ) );
		$this->assertStringContainsString( '<tr><th>Telephone</th><td>0</td></tr>', $html );
	}

	/**
	 * Ideographic and no-break spaces alone count as empty, as on the settings screen (R1-1).
	 *
	 * PHP's trim() keeps them, while String.prototype.trim() of the Commercial Law tab drops them.
	 */
	public function test_ideographic_and_no_break_spaces_alone_are_empty() {
		update_option( 'wc4jp-law-location', "\u{3000}\u{3000}" );
		update_option( 'wc4jp-law-payment', "\u{00A0}\n" );
		update_option( 'wc4jp-law-contact', "\u{3000}info@example.com\u{3000}" );
		$this->log_in( true );

		$html = $this->render();

		$this->assertSame( array( 'Location', 'Payment method' ), $this->notice_items( $html ) );
		$this->assertStringContainsString( '<tr><th>Contact</th><td>info@example.com</td></tr>', $html );
	}

	/**
	 * A value that is not valid UTF-8 is still shown, trimmed as before.
	 *
	 * The options table refuses such a value, so it is fed through pre_option_.
	 */
	public function test_a_value_that_is_not_valid_utf8_is_kept() {
		$value = static function () {
			return " \xff\xfe ";
		};
		add_filter( 'pre_option_wc4jp-law-special', $value );
		try {
			$html = $this->render();
		} finally {
			remove_filter( 'pre_option_wc4jp-law-special', $value );
		}

		$this->assertStringContainsString( "<tr><th>Special conditions</th><td>\xff\xfe</td></tr>", $html );
	}

	/**
	 * A value that is not a string counts as empty.
	 */
	public function test_a_value_that_is_not_a_string_is_empty() {
		update_option( 'wc4jp-law-location', array( 'Tokyo' ) );
		$this->log_in( true );

		$html = $this->render();

		$this->assertSame( array( 'Location' ), $this->notice_items( $html ) );
		$this->assertStringNotContainsString( 'Array', $html );
	}

	/**
	 * The notice is translated by the bundled .mo when the language pack lacks it.
	 *
	 * The notice is new in 3.5.0, so the language pack has no translation for it
	 * until it is translated on translate.wordpress.org; the item names come from
	 * the language pack, which has them.
	 */
	public function test_the_notice_uses_the_bundled_translation() {
		$this->assertTrue( function_exists( 'jp4wc_with_bundled_translation' ) );
		$this->pack = trailingslashit( get_temp_dir() ) . 'woocommerce-for-japan-ja-' . wp_generate_password( 12, false ) . '.mo';
		$mo         = new MO();
		$mo->set_header( 'Plural-Forms', 'nplurals=1; plural=0;' );
		$mo->add_entry(
			new Translation_Entry(
				array(
					'singular'     => 'Location',
					'translations' => array( '所在地 (language pack)' ),
				)
			)
		);
		$this->assertTrue( $mo->export_to_file( $this->pack ) );
		$this->previous_locale = WP_Translation_Controller::get_instance()->get_locale();
		add_filter( 'pre_determine_locale', array( $this, 'japanese' ) );
		unload_textdomain( 'woocommerce-for-japan', true );
		$this->assertTrue( load_textdomain( 'woocommerce-for-japan', $this->pack, 'ja' ) );

		$this->empty_items( array( 'law-location' ) );
		$this->log_in( true );

		$html = $this->render();

		$this->assertStringContainsString( self::NOTICE_JA, $html );
		$this->assertStringContainsString( '>JP4WC 設定の「特定商取引法」タブで入力する</a>', $html );
		$this->assertSame( array( '所在地 (language pack)' ), $this->notice_items( $html ) );
	}

	/**
	 * The settings screen gets the required items from the same list (jp4wcSettings.lawRequired).
	 */
	public function test_the_settings_screen_gets_the_required_items() {
		$settings = new JP4WC_Admin_Settings();
		$settings->enqueue_scripts( 'woocommerce_page_jp4wc-settings' );

		$data = wp_scripts()->get_data( 'jp4wc-admin-settings', 'data' );
		$this->assertIsString( $data );
		$this->assertSame( 1, preg_match( '/var jp4wcSettings = (\{.*\});/s', $data, $json ) );
		$localized = json_decode( $json[1], true );

		$this->assertSame(
			array_map(
				static function ( $key, $label ) {
					return array(
						'key'   => $key,
						'label' => $label,
					);
				},
				self::REQUIRED,
				$this->labels( self::REQUIRED )
			),
			$localized['lawRequired']
		);
	}
}
