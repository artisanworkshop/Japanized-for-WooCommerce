<?php
/**
 * Tests for the [jp4wc_law] shortcode: its empty required items (#375), the
 * line breaks entered in its fields (#374) and the stylesheet of its table (#373).
 *
 * Up to 3.4.3 one empty required item replaced the whole table with a notice
 * for the store manager, which visitors saw too. Visitors now see the items
 * entered, and only users who can manage WooCommerce see the empty items,
 * above the table. The line breaks entered in a field were shown as spaces;
 * they now break the line in the table too. The table had only the classes of
 * the core Table block, whose stylesheet most themes load only on pages with a
 * Table block; it now loads a stylesheet of its own.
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
		wp_dequeue_style( JP4WC_Shortcodes::STYLE_HANDLE );
		wp_deregister_style( JP4WC_Shortcodes::STYLE_HANDLE );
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
	 * Returns the content of the table cell of an item.
	 *
	 * @param string $html  Output of the shortcode.
	 * @param string $label Label of the item.
	 * @return string
	 */
	private function cell( $html, $label ) {
		$this->assertSame( 1, preg_match( '#<tr><th>' . preg_quote( $label, '#' ) . '</th><td>(.*?)</td></tr>#s', $html, $matches ) );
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
	 * A line break in a value that is not valid UTF-8 still breaks the line (#374, R1-1).
	 *
	 * With the u modifier preg_replace_callback() returns null for such a value,
	 * and the line breaks would be left out.
	 */
	public function test_a_line_break_in_a_value_that_is_not_valid_utf8_breaks_the_line() {
		$value = static function () {
			return "\xff\n\xfe";
		};
		add_filter( 'pre_option_wc4jp-law-special', $value );
		try {
			$html = $this->render();
		} finally {
			remove_filter( 'pre_option_wc4jp-law-special', $value );
		}

		$this->assertSame( "\xff<br />\n\xfe", $this->cell( $html, 'Special conditions' ) );
	}

	/**
	 * Line breaks entered in a field break the line in the table too (#374).
	 *
	 * Up to 3.4.x they were shown as spaces. The Japanese text checks that the
	 * bytes of a character are left whole: 全 is E5 85 A8, and 0x85 is NEL.
	 */
	public function test_line_breaks_in_a_field_break_the_line_in_the_table() {
		update_option( 'wc4jp-law-cost', "送料 全国一律600円。\n代引き手数料330円。\n振込手数料はお客様のご負担です。" );

		$html = $this->render();

		$this->assertSame(
			"送料 全国一律600円。<br />\n代引き手数料330円。<br />\n振込手数料はお客様のご負担です。",
			$this->cell( $html, 'Costs other than product charges' )
		);
	}

	/**
	 * Provides each form of line break.
	 *
	 * @return array<string, array{string}>
	 */
	public function line_break_provider() {
		return array(
			'LF'   => array( "\n" ),
			'CRLF' => array( "\r\n" ),
			'CR'   => array( "\r" ),
		);
	}

	/**
	 * Each form of line break gives one break (wp_kses() of newer WordPress turns CR into LF).
	 *
	 * @dataProvider line_break_provider
	 * @param string $line_break The line break.
	 */
	public function test_each_form_of_line_break_gives_one_break( $line_break ) {
		update_option( 'wc4jp-law-location', '1-2-3 Chiyoda' . $line_break . 'Tokyo' );

		$cell = $this->cell( $this->render(), 'Location' );

		$this->assertSame( 1, preg_match( '#^1-2-3 Chiyoda<br />(?:\r\n|\r|\n)Tokyo$#', $cell ), $cell );
	}

	/**
	 * A blank line shows as a blank line, as in the field.
	 */
	public function test_a_blank_line_shows_as_a_blank_line() {
		update_option( 'wc4jp-law-return', "Within 8 days of delivery.\n\nContact us first." );

		$this->assertSame(
			"Within 8 days of delivery.<br />\n<br />\nContact us first.",
			$this->cell( $this->render(), 'Returns / Cancellations' )
		);
	}

	/**
	 * Provides a line that ends with <br>, written in each way.
	 *
	 * @return array<string, array{string}>
	 */
	public function line_ending_with_br_provider() {
		return array(
			'br'                => array( "<br>\n" ),
			'br/'               => array( "<br/>\n" ),
			'br /'              => array( "<br />\n" ),
			'upper case'        => array( "<BR>\n" ),
			'spaces after'      => array( "<br>  \n" ),
			'tab after'         => array( "<br>\t\n" ),
			'CRLF'              => array( "<br>\r\n" ),
			'with an attribute' => array( "<br class=\"x\">\n" ),
		);
	}

	/**
	 * A line that already ends with <br> keeps one break, as up to 3.4.x.
	 *
	 * @dataProvider line_ending_with_br_provider
	 * @param string $end The end of the first line.
	 */
	public function test_a_line_that_ends_with_br_keeps_one_break( $end ) {
		update_option( 'wc4jp-law-payment', 'Credit card' . $end . 'Bank transfer' );

		$cell = $this->cell( $this->render(), 'Payment method' );

		$this->assertSame( 1, preg_match_all( '#<br#i', $cell ), $cell );
		$this->assertSame( 1, preg_match( '#^Credit card<br\s*/?>[ \t]*(?:\r\n|\r|\n)Bank transfer$#i', $cell ), $cell );
	}

	/**
	 * A blank line after a line that ends with <br> still shows as a blank line.
	 */
	public function test_a_blank_line_after_br_shows_as_a_blank_line() {
		update_option( 'wc4jp-law-payment', "Credit card<br>\n\nBank transfer" );

		$cell = $this->cell( $this->render(), 'Payment method' );

		$this->assertSame( 2, preg_match_all( '#<br#i', $cell ), $cell );
	}

	/**
	 * A tag written over several lines stays one tag, and its text breaks where the field does.
	 *
	 * The line breaks are changed after wp_kses(), which rebuilds the tag.
	 */
	public function test_a_tag_written_over_several_lines_stays_a_tag() {
		update_option( 'wc4jp-law-purchase', "<a\nhref=\"https://example.com/cart/\"\ntarget=\"_blank\">Cart\npage</a>" );

		$this->assertSame(
			"<a href=\"https://example.com/cart/\" target=\"_blank\">Cart<br />\npage</a>",
			$this->cell( $this->render(), 'Product purchase method' )
		);
	}

	/**
	 * A line break inside an attribute value is left as it is.
	 */
	public function test_a_line_break_inside_an_attribute_is_left_alone() {
		update_option( 'wc4jp-law-purchase', "<a href=\"https://example.com/\n\">Shop</a>" );

		$cell = $this->cell( $this->render(), 'Product purchase method' );

		$this->assertStringNotContainsString( '<br', $cell );
		$this->assertStringEndsWith( '>Shop</a>', $cell );
	}

	/**
	 * The HTML the Commercial Law tab names is kept in the table, and other tags are not.
	 *
	 * The tab says links (a), line breaks (br) and bold text (strong, b) can be
	 * written in the fields (LawSettings.js, #377). Other tags lose their tags
	 * and keep their text.
	 */
	public function test_the_html_the_settings_tab_names_is_kept() {
		update_option(
			'wc4jp-law-special',
			'<a href="https://example.com/" target="_blank">Link</a> <br> <strong>Strong</strong> <b>Bold</b> <em>Em</em> <ul><li>Item</li></ul> <span>Span</span>'
		);

		$cell = $this->cell( $this->render(), 'Special conditions' );

		$this->assertStringContainsString( '<a href="https://example.com/" target="_blank">Link</a>', $cell );
		$this->assertMatchesRegularExpression( '#<br\s*/?>#i', $cell );
		$this->assertStringContainsString( '<strong>Strong</strong>', $cell );
		$this->assertStringContainsString( '<b>Bold</b>', $cell );
		foreach ( array( '<em', '<ul', '<li', '<span' ) as $tag ) {
			$this->assertStringNotContainsString( $tag, $cell );
		}
		foreach ( array( 'Em', 'Item', 'Span' ) as $text ) {
			$this->assertStringContainsString( $text, $cell );
		}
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
	 * The table loads its own stylesheet, with the path WordPress needs to print it inline (#373).
	 */
	public function test_the_table_loads_its_stylesheet() {
		$this->assertFalse( wp_style_is( JP4WC_Shortcodes::STYLE_HANDLE, 'enqueued' ) );

		$html = $this->render();

		$this->assertStringContainsString( '<div class="jp4wc-law"><table class="jp4wc-law-table">', $html );
		$this->assertTrue( wp_style_is( JP4WC_Shortcodes::STYLE_HANDLE, 'enqueued' ) );
		$style = wp_styles()->registered[ JP4WC_Shortcodes::STYLE_HANDLE ];
		$this->assertSame( JP4WC_URL_PATH . 'assets/css/jp4wc-law.css', $style->src );
		$this->assertSame( JP4WC_VERSION, $style->ver );
		$path = wp_styles()->get_data( JP4WC_Shortcodes::STYLE_HANDLE, 'path' );
		$this->assertSame( JP4WC_ABSPATH . 'assets/css/jp4wc-law.css', $path );
		$this->assertFileIsReadable( $path );
	}

	/**
	 * No table, no stylesheet: neither when nothing is shown nor with the notice alone.
	 */
	public function test_no_stylesheet_without_the_table() {
		$this->empty_items( array_keys( self::VALUES ) );

		$this->assertSame( '', $this->render() );
		$this->assertFalse( wp_style_is( JP4WC_Shortcodes::STYLE_HANDLE, 'enqueued' ) );

		$this->log_in( true );
		$this->assertNotSame( array(), $this->notice_items( $this->render() ) );
		$this->assertFalse( wp_style_is( JP4WC_Shortcodes::STYLE_HANDLE, 'enqueued' ) );
	}

	/**
	 * The table and its stylesheet leave the core Table block out (#373).
	 *
	 * Its classes brought the core stylesheet's rules wherever that stylesheet
	 * was loaded, such as on a page that also has a Table block; the stripes
	 * made the cell borders transparent. Each rule of the stylesheet starts at
	 * .jp4wc-law, so it styles nothing else on the page, and weighs at most one
	 * class and one element once the parts in :where() are left out, so a
	 * store's rule that adds a class or an element wins (docs/law.md).
	 */
	public function test_the_table_does_not_use_the_core_table_block() {
		$this->assertStringNotContainsString( 'wp-block-table', $this->render() );

		$css = file_get_contents( JP4WC_ABSPATH . 'assets/css/jp4wc-law.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of the plugin.
		$this->assertIsString( $css );
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		$this->assertStringNotContainsString( 'wp-block-table', $css );
		$this->assertStringNotContainsString( 'is-style-stripes', $css );

		$this->assertGreaterThan( 0, preg_match_all( '/([^{};]+)\{/', $css, $matches ) );
		$selectors = array();
		foreach ( $matches[1] as $prelude ) {
			if ( 0 === strpos( trim( $prelude ), '@' ) ) {
				continue;
			}
			foreach ( explode( ',', $prelude ) as $selector ) {
				$selectors[] = trim( $selector );
			}
		}
		$this->assertNotSame( array(), $selectors );
		foreach ( $selectors as $selector ) {
			$this->assertMatchesRegularExpression( '/^\.jp4wc-law(?:\s|$)/', $selector );
			$weighed = preg_replace( '/:where\((?:[^()]|\([^()]*\))*\)/', '', $selector );
			$this->assertMatchesRegularExpression( '/^\.jp4wc-law(?:\s+[a-z]+)?$/', $weighed, $selector );
		}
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
