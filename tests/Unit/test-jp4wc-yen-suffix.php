<?php
/**
 * Tests for JP4WC_Yen_Suffix: amounts in Japanese yen shown as "1,000円" (#344).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Yen_Suffix_Test
 */
class JP4WC_Yen_Suffix_Test extends WP_UnitTestCase {

	/**
	 * Set up a yen store with the setting off and two decimals turned off.
	 */
	public function setUp(): void {
		parent::setUp();

		update_option( 'woocommerce_currency', 'JPY' );
		update_option( 'woocommerce_currency_pos', 'left' );
		update_option( 'woocommerce_price_num_decimals', '0' );
		update_option( 'woocommerce_price_thousand_sep', ',' );
		update_option( 'woocommerce_price_decimal_sep', '.' );
		delete_option( JP4WC_Yen_Suffix::OPTION );
	}

	/**
	 * Tear down: the REST server is created again by the next test that needs it.
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		parent::tearDown();
	}

	/**
	 * The filters are added when the plugin loads, whatever the setting is.
	 */
	public function test_filters_are_added_when_the_plugin_loads() {
		$this->assertSame( 20, has_filter( 'woocommerce_currency_symbol', array( 'JP4WC_Yen_Suffix', 'currency_symbol' ) ) );
		$this->assertSame( 20, has_filter( 'wc_price_args', array( 'JP4WC_Yen_Suffix', 'price_args' ) ) );
		$this->assertSame( 10, has_filter( 'option_woocommerce_currency_pos', array( 'JP4WC_Yen_Suffix', 'currency_position' ) ) );
		$this->assertSame( 10, has_filter( 'pre_update_option_woocommerce_currency_pos', array( 'JP4WC_Yen_Suffix', 'keep_stored_position' ) ) );
		$this->assertSame( 10, has_filter( 'woocommerce_admin_settings_sanitize_option_woocommerce_currency_pos', array( 'JP4WC_Yen_Suffix', 'save_position_setting' ) ) );
		$this->assertSame( 10, has_filter( 'woocommerce_general_settings', array( 'JP4WC_Yen_Suffix', 'lock_position_setting' ) ) );
		// Added before woocommerce_init, which builds checkout field labels with wc_price().
		$this->assertContains( realpath( dirname( __DIR__, 2 ) . '/includes/class-jp4wc-yen-suffix.php' ), $GLOBALS['jp4wc_tests_plugins_loaded_state']['files'] );
	}

	/**
	 * The symbol of yen is 円 while the setting is on; other currencies keep theirs.
	 */
	public function test_symbol_of_yen() {
		$this->assertSame( '&yen;', get_woocommerce_currency_symbol( 'JPY' ) );

		$this->turn_on();
		$this->assertSame( '円', get_woocommerce_currency_symbol( 'JPY' ) );
		$this->assertSame( '円', get_woocommerce_currency_symbol() );
		$this->assertSame( '&#36;', get_woocommerce_currency_symbol( 'USD' ) );
		// The list of symbols, which WooCommerce's own code reads, is left alone.
		$this->assertSame( '&yen;', get_woocommerce_currency_symbols()['JPY'] );
	}

	/**
	 * The `jp4wc_yen_suffix_symbol` filter changes the symbol.
	 */
	public function test_symbol_filter() {
		$this->turn_on();
		$received = null;
		add_filter(
			'jp4wc_yen_suffix_symbol',
			static function ( $suffix, $symbol ) use ( &$received ) {
				$received = array( $suffix, $symbol );
				return '円（税込）';
			},
			10,
			2
		);

		$this->assertSame( '1,000円（税込）', $this->price_text( 1000 ) );
		$this->assertSame( array( '円', '&yen;' ), $received );
	}

	/**
	 * In a yen store, wc_price() shows "1,000円" while the setting is on.
	 */
	public function test_wc_price_in_a_yen_store() {
		$this->assertSame( '¥1,000', $this->price_text( 1000 ) );

		$this->turn_on();
		$this->assertSame( '1,000円', $this->price_text( 1000 ) );
		$this->assertSame( '-1,000円', $this->price_text( -1000 ) );
		$this->assertSame( '1,000円', $this->price_text( 1000, array( 'currency' => 'JPY' ) ) );
		// The symbol keeps the span themes style (WooCommerce 11.2 added attributes to it).
		$this->assertMatchesRegularExpression( '#<span class="woocommerce-Price-currencySymbol"[^>]*>円</span>#', wc_price( 1000 ) );
	}

	/**
	 * In a store with another currency, only amounts in yen change.
	 */
	public function test_wc_price_in_a_dollar_store() {
		update_option( 'woocommerce_currency', 'USD' );
		$this->turn_on();

		$this->assertSame( '$10', $this->price_text( 10 ) );
		$this->assertSame( '1,000円', $this->price_text( 1000, array( 'currency' => 'JPY' ) ) );
		$this->assertSame( 'left', get_option( 'woocommerce_currency_pos' ) );
	}

	/**
	 * In a yen store, an amount in another currency keeps the stored position,
	 * not the one read while the setting is on.
	 */
	public function test_other_currency_in_a_yen_store_keeps_the_stored_position() {
		$this->turn_on();
		$this->assertSame( '$10', $this->price_text( 10, array( 'currency' => 'USD' ) ) );

		// The position cannot be written while the setting is on.
		update_option( JP4WC_Yen_Suffix::OPTION, '' );
		update_option( 'woocommerce_currency_pos', 'right_space' );
		$this->turn_on();
		$this->assertSame( "10\u{00a0}$", $this->price_text( 10, array( 'currency' => 'USD' ) ) );

		// A format the caller chose is left alone.
		$this->assertSame(
			'USD 10 $',
			$this->price_text(
				10,
				array(
					'currency'     => 'USD',
					'price_format' => 'USD %2$s %1$s',
				)
			)
		);
	}

	/**
	 * The currency position reads as "right" only while the setting is on and
	 * the store currency is yen; the stored value stays.
	 */
	public function test_currency_position_reads() {
		update_option( 'woocommerce_currency_pos', 'left_space' );
		$this->assertSame( 'left_space', get_option( 'woocommerce_currency_pos' ) );

		$this->turn_on();
		$this->assertSame( 'right', get_option( 'woocommerce_currency_pos' ) );
		$this->assertSame( '%2$s%1$s', get_woocommerce_price_format() );
		$this->assertSame( 'left_space', JP4WC_Yen_Suffix::stored_position() );
		$this->assertSame( 'left_space', $this->stored_row() );

		// A multi-currency plugin that switches the page to another currency.
		$to_usd = static function () {
			return 'USD';
		};
		add_filter( 'woocommerce_currency', $to_usd );
		$this->assertSame( 'left_space', get_option( 'woocommerce_currency_pos' ) );
		remove_filter( 'woocommerce_currency', $to_usd );

		update_option( JP4WC_Yen_Suffix::OPTION, '' );
		$this->assertSame( 'left_space', get_option( 'woocommerce_currency_pos' ) );
	}

	/**
	 * A filter on the currency that reads the position again gets the stored
	 * value instead of looping.
	 */
	public function test_currency_filter_reading_the_position_does_not_loop() {
		update_option( 'woocommerce_currency_pos', 'left_space' );
		$this->turn_on();
		$seen   = array();
		$reader = static function ( $currency ) use ( &$seen ) {
			$seen[] = get_option( 'woocommerce_currency_pos' );
			return $currency;
		};
		add_filter( 'woocommerce_currency', $reader );

		$this->assertSame( 'right', get_option( 'woocommerce_currency_pos' ) );
		$this->assertSame( array( 'left_space' ), $seen );
	}

	/**
	 * Writes of the currency position are refused while its reads are changed,
	 * so turning the setting off brings back the stored position.
	 */
	public function test_writes_of_the_position_are_refused_while_it_is_rewritten() {
		update_option( 'woocommerce_currency_pos', 'left_space' );
		$this->turn_on();

		$this->assertFalse( update_option( 'woocommerce_currency_pos', 'right' ) );
		$this->assertFalse( update_option( 'woocommerce_currency_pos', 'left' ) );
		$this->assertSame( 'left_space', $this->stored_row() );

		update_option( JP4WC_Yen_Suffix::OPTION, '' );
		$this->assertSame( 'left_space', get_option( 'woocommerce_currency_pos' ) );
		$this->assertSame( '¥ 1,000', str_replace( "\u{00a0}", ' ', $this->price_text( 1000 ) ) );
	}

	/**
	 * In a store with another currency the position is read as stored, so it
	 * can be changed.
	 */
	public function test_writes_of_the_position_in_a_dollar_store() {
		update_option( 'woocommerce_currency', 'USD' );
		$this->turn_on();

		$this->assertTrue( update_option( 'woocommerce_currency_pos', 'right_space' ) );
		$this->assertSame( 'right_space', $this->stored_row() );
	}

	/**
	 * WooCommerce's General settings disable the currency position, show the
	 * stored one and say why.
	 */
	public function test_general_settings_disable_the_position() {
		update_option( 'woocommerce_currency_pos', 'left_space' );

		$field = $this->field( $this->general_settings(), 'woocommerce_currency_pos' );
		$this->assertArrayNotHasKey( 'disabled', isset( $field['custom_attributes'] ) ? $field['custom_attributes'] : array() );

		$this->turn_on();
		$field = $this->field( $this->general_settings(), 'woocommerce_currency_pos' );
		$this->assertSame( 'disabled', $field['custom_attributes']['disabled'] );
		$this->assertSame( 'left_space', $field['value'] );
		$this->assertStringContainsString( 'admin.php?page=jp4wc-settings&#038;tab=general', $field['desc'] );
		$this->assertStringContainsString( '"1,000円"', $field['desc'] );
		$this->assertStringContainsString( $field['options']['left_space'], $field['desc'] );
		$this->assertSame( 'This controls the position of the currency symbol.', $field['desc_tip'] );

		update_option( 'woocommerce_currency', 'USD' );
		$field = $this->field( $this->general_settings(), 'woocommerce_currency_pos' );
		$this->assertArrayNotHasKey( 'disabled', isset( $field['custom_attributes'] ) ? $field['custom_attributes'] : array() );
	}

	/**
	 * The disabled field is not sent by the form, and WooCommerce would save its
	 * default ("left"); the stored position stays, also when the same save
	 * changes the currency from yen to another one.
	 */
	public function test_saving_general_settings_keeps_the_stored_position() {
		update_option( 'woocommerce_currency_pos', 'left_space' );
		$this->turn_on();
		$fields = array(
			$this->field( $this->general_settings(), 'woocommerce_currency' ),
			$this->field( $this->general_settings(), 'woocommerce_currency_pos' ),
		);

		WC_Admin_Settings::save_fields( $fields, array( 'woocommerce_currency' => 'JPY' ) );
		$this->assertSame( 'left_space', $this->stored_row() );

		WC_Admin_Settings::save_fields( $fields, array( 'woocommerce_currency' => 'USD' ) );
		$this->assertSame( 'USD', get_option( 'woocommerce_currency' ) );
		$this->assertSame( 'left_space', $this->stored_row() );

		// With the setting off, the field is sent and saved as usual.
		update_option( JP4WC_Yen_Suffix::OPTION, '' );
		WC_Admin_Settings::save_fields(
			$fields,
			array(
				'woocommerce_currency'     => 'JPY',
				'woocommerce_currency_pos' => 'right_space',
			)
		);
		$this->assertSame( 'right_space', $this->stored_row() );
	}

	/**
	 * In a store with another currency the field is enabled: a save that also
	 * changes the currency to yen stores the position sent with it (R1-2).
	 * WooCommerce writes the currency first, after which writes of the
	 * position are refused.
	 */
	public function test_saving_general_settings_that_switch_to_yen_stores_the_sent_position() {
		update_option( 'woocommerce_currency', 'USD' );
		$this->turn_on();
		$fields = array(
			$this->field( $this->general_settings(), 'woocommerce_currency' ),
			$this->field( $this->general_settings(), 'woocommerce_currency_pos' ),
		);
		$this->assertArrayNotHasKey( 'disabled', isset( $fields[1]['custom_attributes'] ) ? $fields[1]['custom_attributes'] : array() );

		WC_Admin_Settings::save_fields(
			$fields,
			array(
				'woocommerce_currency'     => 'JPY',
				'woocommerce_currency_pos' => 'right_space',
			)
		);
		$this->assertSame( 'JPY', get_option( 'woocommerce_currency' ) );
		$this->assertSame( 'right_space', $this->stored_row() );
		$this->assertSame( 'right', get_option( 'woocommerce_currency_pos' ) );

		// "right" equals the value read while the setting is on, and is stored too.
		update_option( 'woocommerce_currency', 'USD' );
		WC_Admin_Settings::save_fields(
			$fields,
			array(
				'woocommerce_currency'     => 'JPY',
				'woocommerce_currency_pos' => 'right',
			)
		);
		$this->assertSame( 'right', $this->stored_row() );
	}

	/**
	 * The explanation on WooCommerce's General settings is translated from the
	 * bundled translation, which a language pack may not have yet (R1-3).
	 */
	public function test_general_settings_explanation_uses_the_bundled_translation() {
		$this->turn_on();
		$locale = static function () {
			return 'ja';
		};
		add_filter( 'pre_determine_locale', $locale );
		try {
			$field = $this->field( $this->general_settings(), 'woocommerce_currency_pos' );
		} finally {
			remove_filter( 'pre_determine_locale', $locale );
		}

		$this->assertStringContainsString( 'Japanized for WooCommerce の設定</a>で日本円の金額を「1,000円」の形で表示しているため', $field['desc'] );
	}

	/**
	 * The Store API, which the Cart and Checkout blocks use, puts 円 after the
	 * amounts while the setting is on.
	 */
	public function test_store_api_cart_totals() {
		$product = new WC_Product_Simple();
		$product->set_name( 'Product' );
		$product->set_regular_price( '1000' );
		$product->set_virtual( true );
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->save() );

		$totals = $this->cart_totals();
		$this->assertSame( '¥', $totals['currency_prefix'] );
		$this->assertSame( '', $totals['currency_suffix'] );

		$this->turn_on();
		$totals = $this->cart_totals();
		$this->assertSame( '', $totals['currency_prefix'] );
		$this->assertSame( '円', $totals['currency_suffix'] );
		$this->assertSame( '円', $totals['currency_symbol'] );
		$this->assertSame( 'left', $this->stored_row() );
	}

	/**
	 * The setting is saved from the settings screen as on ('1') or off ('').
	 */
	public function test_setting_is_saved_as_a_checkbox() {
		$api = new JP4WC_Settings_API();
		foreach ( array(
			array( '1', '1' ),
			array( true, '1' ),
			array( 'yes', '' ),
			array( '', '' ),
		) as $case ) {
			list( $value, $saved ) = $case;
			$request               = new WP_REST_Request( 'POST', '/jp4wc/v1/settings' );
			$request->set_body_params( array( 'yen-suffix' => $value ) );
			$reported = $api->update_settings( $request )->get_data();

			$this->assertSame( $saved, get_option( JP4WC_Yen_Suffix::OPTION ), wp_json_encode( $value ) );
			$this->assertSame( $saved, $reported['yen-suffix'] );
		}
	}

	/**
	 * Deleting the plugin removes the setting and leaves WooCommerce's position alone.
	 */
	public function test_uninstall_removes_the_setting() {
		update_option( 'woocommerce_currency_pos', 'left_space' );
		$this->turn_on();

		JP4WC_Yen_Suffix::uninstall();

		$this->assertFalse( get_option( JP4WC_Yen_Suffix::OPTION ) );
		$this->assertSame( 'left_space', get_option( 'woocommerce_currency_pos' ) );
	}

	/**
	 * Turn the setting on.
	 */
	private function turn_on() {
		update_option( JP4WC_Yen_Suffix::OPTION, '1' );
	}

	/**
	 * Text of wc_price() without its markup.
	 *
	 * @param float $amount Amount.
	 * @param array $args   Arguments of wc_price().
	 * @return string
	 */
	private function price_text( $amount, $args = array() ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * The currency position as stored in the database.
	 *
	 * @return string|null
	 */
	private function stored_row() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'woocommerce_currency_pos' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? $row->option_value : null;
	}

	/**
	 * WooCommerce's General settings fields.
	 *
	 * @return array
	 */
	private function general_settings() {
		if ( ! class_exists( 'WC_Admin_Settings', false ) ) {
			require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		}
		if ( ! class_exists( 'WC_Settings_Page', false ) ) {
			require_once WC_ABSPATH . 'includes/admin/settings/class-wc-settings-page.php';
		}
		if ( ! class_exists( 'WC_Settings_General', false ) ) {
			require_once WC_ABSPATH . 'includes/admin/settings/class-wc-settings-general.php';
		}
		$page = new WC_Settings_General();
		return $page->get_settings_for_section( '' );
	}

	/**
	 * One settings field by its ID.
	 *
	 * @param array  $settings Settings fields.
	 * @param string $id       Field ID.
	 * @return array
	 */
	private function field( $settings, $id ) {
		foreach ( $settings as $field ) {
			if ( isset( $field['id'] ) && $id === $field['id'] ) {
				return $field;
			}
		}
		$this->fail( 'No field ' . $id );
	}

	/**
	 * Totals of GET /wc/store/v1/cart.
	 *
	 * @return array
	 */
	private function cart_totals() {
		global $wp_rest_server;
		$wp_rest_server = null;

		$response = jp4wc_tests_dispatch_rest_request( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		return (array) $data['totals'];
	}
}
