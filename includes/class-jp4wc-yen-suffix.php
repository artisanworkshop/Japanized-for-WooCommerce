<?php
/**
 * Show amounts in Japanese yen as "1,000円".
 *
 * @package Japanized_For_WooCommerce
 * @since 3.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * JP4WC_Yen_Suffix
 *
 * WooCommerce shows yen with the symbol ¥ in front ("¥1,000"), and its
 * currency position setting only moves that symbol ("1,000¥"). When the
 * General tab's setting is on, amounts in Japanese yen get 円 after the
 * number instead (issue #344).
 *
 * The plugin builds no price strings: it changes what WooCommerce reads, so
 * every screen that formats prices through WooCommerce follows.
 *
 * - The symbol of JPY, through `woocommerce_currency_symbol`.
 * - The position for prices formatted by wc_price(), through `wc_price_args`.
 * - The position for the Store API, the block data (`wcSettings`), the
 *   analytics and accounting.js. WooCommerce reads it there straight from the
 *   `woocommerce_currency_pos` option (11.3.1 and earlier), so the reads of
 *   that option are changed while the store currency is yen.
 *
 * The changed value ("right") is never stored, so turning the setting off
 * brings back the position the store had. While the reads are changed,
 * writes of that option are refused and the field on WooCommerce's General
 * settings is disabled, or saving those settings would store the changed
 * value. The only write is the position sent from those settings while the
 * store currency is not yen (save_position_setting()).
 *
 * Loading this file adds no hooks: uninstall.php loads it as well.
 * JP4WC::includes() calls init().
 *
 * @since 3.3.0
 */
class JP4WC_Yen_Suffix {

	/**
	 * Setting that turns the "1,000円" display on ('1'), saved from the General tab.
	 */
	const OPTION = 'wc4jp-yen-suffix';

	/**
	 * Symbol shown after amounts in yen, unless the `jp4wc_yen_suffix_symbol` filter changes it.
	 */
	const SYMBOL = '円';

	/**
	 * Currency position read while the store currency is yen: no space, as in "1,000円".
	 */
	const POSITION = 'right';

	/**
	 * Price format of wc_price() for amounts in yen (the symbol after the number).
	 */
	const PRICE_FORMAT = '%2$s%1$s';

	/**
	 * Set while the `woocommerce_currency_pos` option is read as stored.
	 *
	 * @var bool
	 */
	private static $bypass = false;

	/**
	 * Add the hooks.
	 *
	 * They are added whatever the setting is, and every callback checks it: the
	 * symbol is used as early as woocommerce_init (labels of checkout fields
	 * built with wc_price()), and a setting saved during a request applies to
	 * the rest of it.
	 */
	public static function init() {
		add_filter( 'woocommerce_currency_symbol', array( __CLASS__, 'currency_symbol' ), 20, 2 );
		add_filter( 'wc_price_args', array( __CLASS__, 'price_args' ), 20 );
		add_filter( 'option_woocommerce_currency_pos', array( __CLASS__, 'currency_position' ) );
		add_filter( 'pre_update_option_woocommerce_currency_pos', array( __CLASS__, 'keep_stored_position' ), 10, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_woocommerce_currency_pos', array( __CLASS__, 'save_position_setting' ), 10, 3 );
		add_filter( 'woocommerce_general_settings', array( __CLASS__, 'lock_position_setting' ) );
	}

	/**
	 * Whether the setting is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return '1' === get_option( self::OPTION, '' );
	}

	/**
	 * Whether the reads of the currency position are changed: the setting is on
	 * and the store currency is yen.
	 *
	 * A multi-currency plugin that switches the currency of a page through the
	 * `woocommerce_currency` filter switches this as well.
	 *
	 * @return bool
	 */
	public static function rewrites_position() {
		return self::enabled() && 'JPY' === get_woocommerce_currency();
	}

	/**
	 * The currency position stored in WooCommerce's settings.
	 *
	 * @return mixed The `woocommerce_currency_pos` option as other filters leave it.
	 */
	public static function stored_position() {
		$previous     = self::$bypass;
		self::$bypass = true;
		try {
			return get_option( 'woocommerce_currency_pos' );
		} finally {
			self::$bypass = $previous;
		}
	}

	/**
	 * Use 円 as the symbol of Japanese yen.
	 *
	 * Only the symbol of one currency is changed, not the list of symbols
	 * (`woocommerce_currency_symbols`). WooCommerce builds the labels of its
	 * currency select with this function, so it shows 円 there as well.
	 *
	 * @param string $symbol   Currency symbol.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function currency_symbol( $symbol, $currency = '' ) {
		if ( 'JPY' !== $currency || ! self::enabled() ) {
			return $symbol;
		}

		/**
		 * Filters the symbol shown after amounts in Japanese yen while the
		 * "1,000円" setting is on.
		 *
		 * @since 3.3.0
		 *
		 * @param string $suffix Symbol shown after the amount. Default '円'.
		 * @param string $symbol Symbol WooCommerce would use.
		 */
		$suffix = apply_filters( 'jp4wc_yen_suffix_symbol', self::SYMBOL, $symbol );

		return is_scalar( $suffix ) ? (string) $suffix : self::SYMBOL;
	}

	/**
	 * Put the symbol after amounts in yen formatted by wc_price().
	 *
	 * The function is also given amounts in other currencies (orders placed
	 * in another currency through a multi-currency plugin). In a store whose
	 * currency is yen, their default format comes from the changed position,
	 * so it is set back to the one of the stored position.
	 *
	 * @param array $args Arguments of wc_price().
	 * @return array
	 */
	public static function price_args( $args ) {
		if ( ! is_array( $args ) || ! self::enabled() ) {
			return $args;
		}

		$store    = get_woocommerce_currency();
		$currency = ( isset( $args['currency'] ) && is_string( $args['currency'] ) && '' !== $args['currency'] ) ? $args['currency'] : $store;

		if ( 'JPY' === $currency ) {
			$args['price_format'] = self::PRICE_FORMAT;
		} elseif ( 'JPY' === $store && isset( $args['price_format'] ) && get_woocommerce_price_format() === $args['price_format'] ) {
			$args['price_format'] = self::stored_price_format();
		}

		return $args;
	}

	/**
	 * Read the currency position as "right" while the store currency is yen.
	 *
	 * @param mixed $value Stored currency position.
	 * @return mixed
	 */
	public static function currency_position( $value ) {
		if ( self::$bypass ) {
			return $value;
		}

		// get_woocommerce_currency() runs other plugins' filters, which may
		// read this option again: they get the stored value.
		self::$bypass = true;
		try {
			$rewrites = self::rewrites_position();
		} finally {
			self::$bypass = false;
		}

		return $rewrites ? self::POSITION : $value;
	}

	/**
	 * Refuse writes of the currency position while its reads are changed.
	 *
	 * Code that reads the settings and saves them back (WooCommerce's settings
	 * REST API, for example) would otherwise store "right", and turning the
	 * setting off would then leave "1,000¥". Returning the old value makes
	 * update_option() find nothing to change.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Value read before the update, as changed by currency_position().
	 * @return mixed
	 */
	public static function keep_stored_position( $value, $old_value ) {
		return self::rewrites_position() ? $old_value : $value;
	}

	/**
	 * Save the currency position from WooCommerce's General settings while the
	 * setting is on.
	 *
	 * Not sent: the field is disabled by lock_position_setting(), and
	 * WooCommerce would save the field's default ("left") in its place.
	 * Returning null makes WooCommerce skip the option, also when the same save
	 * changes the store currency from yen to another one, before which the
	 * field was disabled.
	 *
	 * Sent while the store currency is not yen: the field was enabled, and the
	 * value is written here. WooCommerce writes the options only after all of
	 * them are sanitized, the currency first, so a save that also changes the
	 * currency to yen would have keep_stored_position() refuse it.
	 *
	 * Only WC_Admin_Settings::save_fields() applies this filter.
	 *
	 * @param mixed      $value     Value WooCommerce is about to save.
	 * @param array      $option    Settings field.
	 * @param mixed|null $raw_value Value sent by the form, or null when it was not sent.
	 * @return mixed|null
	 */
	public static function save_position_setting( $value, $option, $raw_value ) {
		if ( ! self::enabled() ) {
			return $value;
		}
		if ( null === $raw_value ) {
			return null;
		}
		if ( null !== $value && ! self::rewrites_position() ) {
			update_option( 'woocommerce_currency_pos', $value );
			return null;
		}
		return $value;
	}

	/**
	 * Disable the currency position on WooCommerce's General settings while its
	 * reads are changed, and say why.
	 *
	 * The field shows the stored position, which comes back when the setting is
	 * turned off.
	 *
	 * @param array $settings General settings fields.
	 * @return array
	 */
	public static function lock_position_setting( $settings ) {
		if ( ! is_array( $settings ) || ! self::rewrites_position() ) {
			return $settings;
		}

		foreach ( $settings as $key => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['id'] ) || 'woocommerce_currency_pos' !== $field['id'] ) {
				continue;
			}

			$stored  = self::stored_position();
			$options = ( isset( $field['options'] ) && is_array( $field['options'] ) ) ? $field['options'] : array();
			$label   = '';
			if ( is_string( $stored ) ) {
				$label = ( isset( $options[ $stored ] ) && is_string( $options[ $stored ] ) ) ? $options[ $stored ] : $stored;
			}

			$attributes             = ( isset( $field['custom_attributes'] ) && is_array( $field['custom_attributes'] ) ) ? $field['custom_attributes'] : array();
			$attributes['disabled'] = 'disabled';

			$field['custom_attributes'] = $attributes;
			$field['value']             = $stored;
			// The field's own description moves to the help tip.
			$field['desc_tip'] = ( isset( $field['desc'] ) && is_string( $field['desc'] ) && '' !== $field['desc'] ) ? $field['desc'] : false;
			$field['desc']     = jp4wc_with_bundled_translation(
				static function () use ( $label ) {
					return sprintf(
						/* translators: 1: URL of the General tab of Japanized for WooCommerce, 2: currency position stored in WooCommerce, such as "Left". */
						__( 'Amounts in Japanese yen are shown as "1,000円" by the <a href="%1$s">setting of Japanized for WooCommerce</a>, so this setting is not used for them. Turning that setting off brings back the position saved here: %2$s.', 'woocommerce-for-japan' ),
						esc_url( admin_url( 'admin.php?page=jp4wc-settings&tab=general' ) ),
						esc_html( $label )
					);
				}
			);

			$settings[ $key ] = $field;
		}

		return $settings;
	}

	/**
	 * Delete the setting on every site.
	 *
	 * WooCommerce's `woocommerce_currency_pos` holds the store's own position
	 * (the changed value is never stored), so it is left alone.
	 */
	public static function uninstall() {
		if ( ! is_multisite() ) {
			delete_option( self::OPTION );
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				delete_option( self::OPTION );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * The default price format of wc_price() for the stored currency position.
	 *
	 * @return string
	 */
	private static function stored_price_format() {
		$previous     = self::$bypass;
		self::$bypass = true;
		try {
			return get_woocommerce_price_format();
		} finally {
			self::$bypass = $previous;
		}
	}
}
