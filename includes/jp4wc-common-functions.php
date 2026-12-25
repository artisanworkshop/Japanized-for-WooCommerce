<?php
/**
 * Common Functions for WooCommerce for Japan
 *
 * This file contains common utility functions used throughout
 * the WooCommerce for Japan plugin.
 *
 * @package    Woocommerce_For_Japan
 * @subpackage Woocommerce_For_Japan/includes
 * @author     Artisan Workshop
 * @license    GPL-2.0+
 * @link       https://wc4jp-pro.work/
 * @since      2.6.0
 */

if ( ! function_exists( 'jp4wc_get_fee_tax_classes' ) ) {

	/**
	 * Get Tax class options.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	function jp4wc_get_fee_tax_classes() {
		$tax_class = array(
			'not-required' => __( 'Not Required', 'woocommerce-for-japan' ),
			'standard'     => __( 'Standard', 'woocommerce-for-japan' ),
		);

		// Keyed by the slug WooCommerce keeps, which need not be the sanitized name (#424).
		foreach ( WC_Tax::get_tax_rate_classes() as $class ) {
			$tax_class[ $class->slug ] = $class->name;
		}

		/**
		 * This hook is used to alter the tax classes.
		 *
		 * @since 2.6.0
		 * @param array $tax_class Tax classes.
		 */
		$filtered = apply_filters( 'jp4wc_tax_classes', $tax_class );

		// The gateway pages look a value up in the list, which is a fatal error
		// for anything but an array (#430).
		return is_array( $filtered ) ? $filtered : $tax_class;
	}
}

if ( ! function_exists( 'jp4wc_is_using_checkout_blocks' ) ) {

	/**
	 * A function to determine if a WooCommerce Checkout Block is being used.
	 *
	 * @return bool true if you are using Checkout Block, false if not.
	 */
	function jp4wc_is_using_checkout_blocks() {
		// Check if WooCommerce Blocks is active.
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Package' ) ) {
			return false;
		}

		// Block-based checkout only available on WooCommerce 6.9.0 and above.
		if ( version_compare( WC()->version, '6.9.0', '<' ) ) {
			return false;
		}

		// Check if we're in a REST API request (Checkout Block uses Store API).
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		// Get the checkout page ID from your WooCommerce settings.
		$checkout_page_id = wc_get_page_id( 'checkout' );

		if ( $checkout_page_id <= 0 ) {
			return false;
		}

		// Get the checkout page content.
		$checkout_post = get_post( $checkout_page_id );

		if ( ! $checkout_post || empty( $checkout_post->post_content ) ) {
			return false;
		}

		// Check if the checkout page contains the checkout block.
		if ( function_exists( 'has_block' ) ) {
			if ( has_block( 'woocommerce/checkout', $checkout_post ) ) {
				return true;
			}
		}

		// Fallback: Check for block comment in content.
		if ( strpos( $checkout_post->post_content, '<!-- wp:woocommerce/checkout' ) !== false ) {
			return true;
		}

		return false;
	}
}

if ( ! function_exists( 'jp4wc_has_orders_in_last_5_days' ) ) {
	/**
	 * Check if there are any orders in the last 5 days.
	 *
	 * @since 2.7.15
	 * @return bool True if orders exist, false otherwise.
	 */
	function jp4wc_has_orders_in_last_5_days() {
		// This gates the redirect to the Paidy wizard, checked on every
		// wp-admin request while it is pending (paidy_redirect_to_wizard()),
		// so cache the result — exact freshness doesn't matter there, and
		// this avoids a fresh order query on every single admin request.
		// get_transient() also returns false on a cache miss, which is
		// indistinguishable from a cached "false" (no recent orders) — use
		// a non-boolean sentinel so the common "quiet store" case actually
		// gets cached instead of re-querying on every call.
		$cache_key = 'jp4wc_has_orders_in_last_5_days';
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return '1' === $cached;
		}

		$args = array(
			'limit'        => 1,
			'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold', 'wc-pending', 'wc-refunded' ),
			'date_created' => '>' . ( time() - ( 5 * DAY_IN_SECONDS ) ),
		);

		$orders    = wc_get_orders( $args );
		$has_order = ! empty( $orders );

		set_transient( $cache_key, $has_order ? '1' : '0', HOUR_IN_SECONDS );

		return $has_order;
	}
}

if ( ! function_exists( 'jp4wc_get_delivery_time_morning_label' ) ) {
	/**
	 * Get the "Morning" delivery time zone offered ahead of the configured time zones.
	 *
	 * The label is used as both the option value and the option text, so the
	 * order meta holds the same text the customer chose (as it does for the
	 * "start-end" values of the configured time zones).
	 *
	 * @since 2.9.17
	 * @return string The label, or an empty string when the option is disabled.
	 */
	function jp4wc_get_delivery_time_morning_label() {
		if ( '1' !== get_option( 'wc4jp-delivery-time-morning' ) ) {
			return '';
		}

		$label = get_option( 'wc4jp-delivery-time-morning-label', '' );
		$label = is_string( $label ) ? trim( sanitize_text_field( $label ) ) : '';

		// '0' is the value of the "Not specified" option at the classic checkout.
		if ( '' === $label || '0' === $label ) {
			$label = __( 'Morning', 'woocommerce-for-japan' );
		}

		return $label;
	}
}

if ( ! function_exists( 'jp4wc_get_delivery_time_zone_options' ) ) {
	/**
	 * Get the delivery time zones customers can choose.
	 *
	 * "Morning" comes first when it is on, then one option per row of
	 * "Delivery time zone management". A row with an empty start and end time
	 * is offered as "-" (the settings screen warns about it); an entry without
	 * the two times is no row and is left out.
	 *
	 * Both checkouts offer this list. When it is empty there is nothing to
	 * choose, so neither shows the field and no order is asked for a time
	 * zone, "Delivery time zone required" or not. Up to 3.6.0 the classic
	 * checkout then showed a select without options and refused every order
	 * that needed shipping (#447).
	 *
	 * The "Not specified" choice is not part of the list: each checkout adds
	 * it in its own way.
	 *
	 * @since 3.6.1
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	function jp4wc_get_delivery_time_zone_options() {
		$options = array();

		$morning_label = jp4wc_get_delivery_time_morning_label();
		if ( '' !== $morning_label ) {
			$options[] = array(
				'value' => $morning_label,
				'label' => $morning_label,
			);
		}

		$time_zones = get_option( 'wc4jp_time_zone_details' );
		if ( ! is_array( $time_zones ) ) {
			return $options;
		}

		foreach ( $time_zones as $time_zone ) {
			if ( ! isset( $time_zone['start_time'], $time_zone['end_time'] ) ) {
				continue;
			}

			$options[] = array(
				'value' => $time_zone['start_time'] . '-' . $time_zone['end_time'],
				'label' => $time_zone['start_time'] . __( '-', 'woocommerce-for-japan' ) . $time_zone['end_time'],
			);
		}

		return $options;
	}
}

if ( ! function_exists( 'jp4wc_get_delivery_reception_period' ) ) {
	/**
	 * Get the delivery term (配達予約可能期間) in force.
	 *
	 * The term is the number of days after the first date that can be chosen,
	 * so both checkouts list term + 1 dates, and 0 lists the first date only.
	 * A value that is not a number (an empty field, which the settings screen
	 * saved until it was changed) is the default of 7, and a number is kept
	 * within 0 to 365.
	 *
	 * Until 3.4.1 each place read the option its own way: the settings screen
	 * showed 14 for an empty value without saving it, the Checkout block used
	 * 7 for an empty value and for 0, and the classic checkout compared its
	 * loop counter with the raw value, which lists no dates for '' in PHP 8.
	 * A value that is not a number, or a very large one, ran the loops of
	 * both checkouts until PHP ran out of memory (#372).
	 *
	 * @since 3.4.1
	 *
	 * @param mixed $value The saved or posted value; null reads the option.
	 * @return int The term in days, from 0 to 365.
	 */
	function jp4wc_get_delivery_reception_period( $value = null ) {
		$default = 7;
		$min     = 0;
		$max     = 365;

		if ( null === $value ) {
			$value = get_option( 'wc4jp-reception-period', '' );
		}
		if ( is_bool( $value ) || ! is_numeric( $value ) ) {
			return $default;
		}

		// Compared as a float: (int) turns '1e400' (INF) into 0.
		$days = (float) $value;
		if ( $days <= $min ) {
			return $min;
		}
		if ( $days >= $max ) {
			return $max;
		}
		return (int) $days;
	}
}

if ( ! function_exists( 'jp4wc_normalize_delivery_time' ) ) {
	/**
	 * Normalize a start or end time of a delivery time zone.
	 *
	 * The value is sanitized and the spaces around it, ideographic ones too,
	 * are dropped. A value that reads as a time of day, with half-width or
	 * full-width digits and colon (9:00, １８：００), is written as HH:MM, the
	 * form the time fields of the settings screen use and the one JP4WC PRO's
	 * Yamato B2 export reads. Any other value is kept as it is: both checkouts
	 * show it as entered, and rewriting a store's 14時 would change what
	 * customers see without the store doing anything (#382).
	 *
	 * Up to 3.4.x the settings screen saved the times as they were posted.
	 *
	 * @since 3.5.0
	 *
	 * @param mixed $time The saved or posted time.
	 * @return string The time as HH:MM when it reads as one, else the value as entered.
	 */
	function jp4wc_normalize_delivery_time( $time ) {
		if ( ! is_string( $time ) && ! is_int( $time ) && ! is_float( $time ) ) {
			return '';
		}

		$time    = sanitize_text_field( (string) $time );
		$trimmed = preg_replace( '/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $time );
		$time    = null === $trimmed ? trim( $time ) : $trimmed;

		$half_width = strtr(
			$time,
			array(
				'０' => '0',
				'１' => '1',
				'２' => '2',
				'３' => '3',
				'４' => '4',
				'５' => '5',
				'６' => '6',
				'７' => '7',
				'８' => '8',
				'９' => '9',
				'：' => ':',
			)
		);
		if ( preg_match( '/^([0-9]{1,2}):([0-5][0-9])$/D', $half_width, $matches ) && (int) $matches[1] <= 23 ) {
			return sprintf( '%02d:%s', (int) $matches[1], $matches[2] );
		}

		return $time;
	}
}

if ( ! function_exists( 'jp4wc_normalize_delivery_time_zones' ) ) {
	/**
	 * Normalize the rows of "Delivery time zone management".
	 *
	 * Each row keeps its start and end time, normalized by
	 * jp4wc_normalize_delivery_time(), and the rows are numbered from 0, as the
	 * classic checkout reads them. Only an entry that is not a row is dropped:
	 * neither checkout can offer it. A row with a time that does not read as
	 * one, with one time or with none is kept, since every tab of the settings
	 * screen posts the rows, and dropping them would lose a store's rows on
	 * the first save of any tab (the settings screen warns about such rows).
	 *
	 * @since 3.5.0
	 *
	 * @param array $rows The saved or posted rows.
	 * @return array<int, array{start_time: string, end_time: string}>
	 */
	function jp4wc_normalize_delivery_time_zones( array $rows ) {
		$normalized = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$normalized[] = array(
				'start_time' => jp4wc_normalize_delivery_time( isset( $row['start_time'] ) ? $row['start_time'] : '' ),
				'end_time'   => jp4wc_normalize_delivery_time( isset( $row['end_time'] ) ? $row['end_time'] : '' ),
			);
		}
		return $normalized;
	}
}
