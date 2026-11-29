<?php
/**
 * The "Apply for Paidy" card of the settings screen's Payment tab.
 *
 * @package Japanized_For_WooCommerce
 * @since 3.3.0
 */

defined( 'ABSPATH' ) || exit;

// Loaded here as well: an earlier version's JP4WC::includes() may load this file (#266).
require_once __DIR__ . '/class-jp4wc-recommendations.php';

/**
 * JP4WC_Paidy_Card
 *
 * Tells whether the Payment tab shows the card that suggests applying for
 * Paidy, and keeps what the store did with it (issue #350, epic #347). Since
 * 3.3.0 the wizard opens by itself only once, after the first install
 * (paidy_redirect_to_wizard()); this card takes over from there.
 *
 * The card shows while Paidy is off, the store sells in yen, it has not
 * applied for Paidy and does not take Paidy through Paygent. One state for
 * the whole site, since applying is the store's decision:
 *
 * - nothing done yet: shown;
 * - "Later": hidden. An update of the plugin at least 180 days later shows
 *   it once more when the store has a paid order in the last 30 days, and
 *   otherwise looks again at the next update;
 * - the card shown again closed in either way, or "Don't show again": never
 *   shown again.
 *
 * It is not one of the recommendations of the settings screen: "Hide
 * recommendations" does not hide it, and it does not wait 7 days after the
 * install or show in Japanese only (R4).
 *
 * Loading this file adds no hooks: uninstall.php loads it as well.
 *
 * @since 3.3.0
 */
class JP4WC_Paidy_Card {

	/**
	 * Option that holds the state, not autoloaded. No row: nothing done yet.
	 */
	const OPTION = 'jp4wc_paidy_card';

	/**
	 * State: closed with "Later".
	 */
	const LATER = 'later';

	/**
	 * State: shown again after an update.
	 */
	const AGAIN = 'again';

	/**
	 * State: never shown again.
	 */
	const NEVER = 'never';

	/**
	 * Seconds after "Later" from which an update may show the card again (180 days).
	 */
	const SHOW_AGAIN_AFTER = 15552000;

	/**
	 * Steps of the Paidy wizard after the store applied: under review, approved, rejected.
	 *
	 * The same as WC_Paidy_Apply_Admin_Dashboard's. An approved store has its
	 * keys, but Paidy stays off until the store turns it on.
	 */
	const APPLIED_STEPS = array( 2, 3, 99 );

	/**
	 * Returns the stored state.
	 *
	 * @return array{state: string, time: int} State '' when nothing was done yet.
	 */
	public static function state() {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) || ! isset( $value['state'] ) || ! in_array( $value['state'], array( self::LATER, self::AGAIN, self::NEVER ), true ) ) {
			return array(
				'state' => '',
				'time'  => 0,
			);
		}
		return array(
			'state' => $value['state'],
			'time'  => isset( $value['time'] ) && is_int( $value['time'] ) ? $value['time'] : 0,
		);
	}

	/**
	 * Tells whether the Payment tab shows the card.
	 *
	 * @return bool
	 */
	public static function should_show() {
		$state = self::state()['state'];
		if ( '' !== $state && self::AGAIN !== $state ) {
			return false;
		}

		// Read the setting rather than create a gateway, whose constructor adds its hooks again.
		$settings = get_option( 'woocommerce_paidy_settings', array() );
		if ( is_array( $settings ) && isset( $settings['enabled'] ) && 'yes' === $settings['enabled'] ) {
			return false;
		}

		// Paidy takes yen only (wc4jp_paidy_available_gateways()).
		if ( ! function_exists( 'get_woocommerce_currency' ) || 'JPY' !== get_woocommerce_currency() ) {
			return false;
		}

		$onboarding = get_option( 'woocommerce_paidy_on_boarding_settings', array() );
		$step       = is_array( $onboarding ) && isset( $onboarding['currentStep'] ) && is_numeric( $onboarding['currentStep'] ) ? (int) $onboarding['currentStep'] : 0;
		if ( in_array( $step, self::APPLIED_STEPS, true ) ) {
			return false;
		}

		// Paidy through Paygent for WooCommerce.
		if ( get_option( 'wc-paygent-paidy' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Records that the card was closed.
	 *
	 * The state only moves on, so a tab opened before another closed the
	 * card cannot bring it back.
	 *
	 * @param mixed $choice 'later' or 'never'.
	 * @param int   $now    Current time.
	 * @return bool False for any other choice.
	 */
	public static function dismiss( $choice, $now ) {
		if ( ! is_string( $choice ) || ! in_array( $choice, array( self::LATER, self::NEVER ), true ) ) {
			return false;
		}
		$state = self::state()['state'];
		if ( self::NEVER === $choice || self::AGAIN === $state ) {
			$next = self::NEVER;
		} elseif ( '' === $state ) {
			$next = self::LATER;
		} else {
			// "Later" from a tab opened before the card was closed.
			return true;
		}
		update_option(
			self::OPTION,
			array(
				'state' => $next,
				'time'  => (int) $now,
			),
			false
		);
		return true;
	}

	/**
	 * Looks, after an update of the plugin, whether the card closed with
	 * "Later" shows once more.
	 *
	 * Runs from JP4WC_Install on init 5, before WooCommerce registers the
	 * order statuses (init 9). WP_Query ignores a status that is not
	 * registered, so on the posts storage the order check would count orders
	 * of any status: it runs on wp_loaded instead.
	 */
	public static function after_update() {
		if ( ! did_action( 'wp_loaded' ) ) {
			add_action( 'wp_loaded', array( __CLASS__, 'reconsider_now' ) );
			return;
		}
		self::reconsider( time() );
	}

	/**
	 * The wp_loaded callback of after_update().
	 */
	public static function reconsider_now() {
		self::reconsider( time() );
	}

	/**
	 * Shows the card once more when it was closed with "Later" at least 180
	 * days ago and the store has a paid order in the last 30 days.
	 *
	 * @param int $now Current time.
	 * @return bool Whether the card shows again.
	 */
	public static function reconsider( $now ) {
		$state = self::state();
		if ( self::LATER !== $state['state'] || (int) $now < $state['time'] + self::SHOW_AGAIN_AFTER ) {
			return false;
		}
		// Whether one exists only: the amount is not read.
		if ( ! JP4WC_Recommendations::has_paid_orders_in_last_30_days() ) {
			return false;
		}
		// The order check can take a while: read the state from the database again,
		// so a card closed for good meanwhile (a tab opened earlier) stays closed.
		wp_cache_delete( self::OPTION, 'options' );
		if ( self::LATER !== self::state()['state'] ) {
			return false;
		}
		update_option(
			self::OPTION,
			array(
				'state' => self::AGAIN,
				'time'  => (int) $now,
			),
			false
		);
		return true;
	}

	/**
	 * Registers GET /jp4wc/v1/paidy-card, which tells whether the card
	 * shows, and POST /jp4wc/v1/paidy-card/dismiss, which closes it.
	 *
	 * They are not part of /jp4wc/v1/settings, whose every save sends the whole
	 * settings object back.
	 */
	public static function register_routes() {
		register_rest_route(
			'jp4wc/v1',
			'/paidy-card',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_get' ),
					'permission_callback' => array( __CLASS__, 'rest_get_permissions_check' ),
				),
			)
		);
		register_rest_route(
			'jp4wc/v1',
			'/paidy-card/dismiss',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'rest_dismiss' ),
					'permission_callback' => array( __CLASS__, 'rest_dismiss_permissions_check' ),
					'args'                => array(
						'choice' => array(
							'type'     => 'string',
							'enum'     => array( self::LATER, self::NEVER ),
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Allows store managers to read whether the card shows.
	 *
	 * @return true|WP_Error
	 */
	public static function rest_get_permissions_check() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to view settings.', 'woocommerce-for-japan' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Allows store managers to close the card.
	 *
	 * @return true|WP_Error
	 */
	public static function rest_dismiss_permissions_check() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to update settings.', 'woocommerce-for-japan' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Answers GET /jp4wc/v1/paidy-card.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_get() {
		return rest_ensure_response( array( 'show' => self::should_show() ) );
	}

	/**
	 * Answers POST /jp4wc/v1/paidy-card/dismiss with whether the card shows afterwards.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_dismiss( $request ) {
		if ( ! self::dismiss( $request['choice'], time() ) ) {
			return new WP_Error( 'rest_invalid_param', 'Unknown choice.', array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'show' => self::should_show() ) );
	}

	/**
	 * Removes the state of every site when the plugin is deleted.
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
}
