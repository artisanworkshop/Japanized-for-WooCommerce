<?php
/**
 * The "Recommended" box of the settings screen.
 *
 * @package Japanized_For_WooCommerce
 * @since 3.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * JP4WC_Recommendations
 *
 * Chooses the one paid plugin or service of the plugin's author that the box
 * at the top of the settings screen suggests (issue #349, epic #347). The
 * items are bundled here, the choice uses only data on this site, and nothing
 * is sent anywhere: the box links to the seller's page and that is all.
 *
 * The box shows to a user who can manage WooCommerce and uses the admin in
 * Japanese, unless the store turned recommendations off, during the first 7
 * days after the first install, or for 30 days after the user last closed
 * one. An item the user closed never comes back. Of the items that suit the
 * store, the first one in items() is shown.
 *
 * Loading this file adds no hooks: uninstall.php loads it as well.
 *
 * @since 3.3.0
 */
class JP4WC_Recommendations {

	/**
	 * Setting that turns recommendations off ('1'), saved from the General tab.
	 */
	const HIDE_OPTION = 'wc4jp-hide-recommendations';

	/**
	 * Time of the first install, stored by JP4WC_Install from 3.3.0 on.
	 *
	 * A site without the row was installed before 3.3.0 and has waited long
	 * enough.
	 */
	const INSTALLED_AT_OPTION = 'jp4wc_installed_at';

	/**
	 * User meta: the time each item was closed, by key.
	 */
	const DISMISSED_META = 'jp4wc_dismissed_recommendations';

	/**
	 * Transient that caches whether the store has a paid order in the last 30 days.
	 */
	const ORDERS_CACHE = 'jp4wc_has_paid_orders_in_last_30_days';

	/**
	 * Seconds after the first install during which nothing is suggested (7 days).
	 */
	const WAIT_AFTER_INSTALL = 604800;

	/**
	 * Seconds after a user closes an item during which nothing is suggested to them (30 days).
	 */
	const PAUSE_AFTER_DISMISS = 2592000;

	/**
	 * `utm_content` of the box: its place and the version of its text.
	 */
	const PLACE = 'settings-top-v1';

	/**
	 * Whether JP4WC Pro is active, set by tests. Null in production: the constant decides.
	 *
	 * @var bool|null
	 */
	private static $pro_active = null;

	/**
	 * Items used instead of the bundled ones, set by tests. Null in production.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $items = null;

	/**
	 * What the conditions read from other plugins and from the WordPress and
	 * WooCommerce versions, by name (see environment()), set by tests: each
	 * key given replaces that one read. Null in production.
	 *
	 * @since 3.4.0
	 * @var array<string, mixed>|null
	 */
	private static $environment = null;

	/**
	 * The bundled items, in the order they are tried.
	 *
	 * Each has a `key` (also the `utm_campaign`), the page it links to, a
	 * `condition` that tells whether it suits the store and, when it runs for
	 * a period, `start` and `end` (Y-m-d in the site's time zone, both days
	 * included). The texts are in the settings screen (Recommendation.js),
	 * where the bundled translation is used before a language pack.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function items() {
		if ( null !== self::$items ) {
			return self::$items;
		}
		return array(
			array(
				'key'       => 'pro',
				'url'       => 'https://wc4jp-pro.work/product/jp4wc-pro/',
				'condition' => static function () {
					return ! self::is_pro_active();
				},
			),
			array(
				'key'       => 'omotegae',
				'url'       => 'https://shinobiashi.ai/omotegae/',
				// A new look for a classic theme store that sells.
				'condition' => static function () {
					return ! wp_is_block_theme() && self::has_paid_orders_in_last_30_days();
				},
			),
			array(
				'key'       => 'ten',
				'url'       => 'https://shinobiashi.ai/plugins/token-expiry-notifier/',
				// Card expiry reminders for a store that sells subscriptions (3.4.0).
				'condition' => static function () {
					return self::environment( 'subscriptions' ) && ! self::environment( 'ten' );
				},
			),
			array(
				'key'       => 'docs',
				'url'       => 'https://wc4jp-pro.work/product/wcpdf-jp-v2/',
				// Japanized Documents V2, only where it would run (3.4.0).
				'condition' => static function () {
					return self::can_run_wcpdf_jp_v2()
						&& ! self::environment( 'wcpdf_jp_v1' )
						&& ! self::environment( 'wcpdf_jp_v2' );
				},
			),
			array(
				'key'       => 'consult',
				'url'       => 'https://shinobiashi.ai/services/development/',
				// Development and maintenance for a store that sells (3.4.0).
				'condition' => static function () {
					return self::has_paid_orders_in_last_30_days();
				},
			),
		);
	}

	/**
	 * Tells whether Japanized Documents V2 (wcpdf-jp-v2) would run on this site.
	 *
	 * V2 runs only on PDF Invoices & Packing Slips for WooCommerce 6.x, which
	 * it tells by the major version alone (6.0.0-beta.1 is 6), and needs
	 * WordPress 7.0 and WooCommerce 10.0 or later; its PHP requirement is the
	 * same as this plugin's. A store on the parent's 5.x is not offered
	 * anything: V1 gets no new features.
	 *
	 * @since 3.4.0
	 * @return bool
	 */
	private static function can_run_wcpdf_jp_v2() {
		$parent = self::environment( 'wcpdf_version' );
		$wc     = self::environment( 'wc_version' );

		return is_string( $parent ) && 6 === (int) $parent
			&& self::environment( 'wp_7_0' )
			&& is_string( $wc ) && version_compare( $wc, '10.0', '>=' );
	}

	/**
	 * Reads what an item's condition needs to know about other plugins and
	 * about the WordPress and WooCommerce versions.
	 *
	 * Only constants and classes that the plugins define when they load are
	 * looked at (class_exists() does not autoload), and nothing is sent.
	 * Tests replace a read through self::$environment.
	 *
	 * - `subscriptions`: WooCommerce Subscriptions is active.
	 * - `ten`: Token Expiry Notifier (saai-ten4wc) is active.
	 * - `wcpdf_version`: the version of the active PDF Invoices & Packing
	 *   Slips for WooCommerce, or null.
	 * - `wcpdf_jp_v1`, `wcpdf_jp_v2`: Japanized Documents V1 / V2 is active.
	 * - `wp_7_0`: WordPress is 7.0 or later, compared as plugin requirements
	 *   are (without a suffix such as -RC1).
	 * - `wc_version`: the WooCommerce version, or null.
	 *
	 * @since 3.4.0
	 * @param string $name Name of the read.
	 * @return bool|string|null
	 */
	private static function environment( $name ) {
		if ( is_array( self::$environment ) && array_key_exists( $name, self::$environment ) ) {
			return self::$environment[ $name ];
		}
		switch ( $name ) {
			case 'subscriptions':
				return class_exists( 'WC_Subscriptions', false );
			case 'ten':
				return defined( 'SAAI_TEN4WC_VERSION' );
			case 'wcpdf_version':
				return class_exists( 'WPO_WCPDF', false ) && defined( 'WPO_WCPDF_VERSION' ) ? (string) constant( 'WPO_WCPDF_VERSION' ) : null;
			case 'wcpdf_jp_v1':
				return defined( 'WCPDF_JP_V1\VERSION' );
			case 'wcpdf_jp_v2':
				return defined( 'WCPDF_JP_V2\VERSION' );
			case 'wp_7_0':
				return is_wp_version_compatible( '7.0' );
			case 'wc_version':
				return defined( 'WC_VERSION' ) ? (string) WC_VERSION : null;
		}
		return null;
	}

	/**
	 * Returns the keys of the bundled items.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_values( array_map( 'strval', array_column( self::items(), 'key' ) ) );
	}

	/**
	 * Returns the item the box shows to a user.
	 *
	 * @param int $user_id User.
	 * @param int $now     Current time.
	 * @return array{key: string, url: string}|null Null when nothing is shown.
	 */
	public static function select( $user_id, $now ) {
		$user_id = (int) $user_id;
		$now     = (int) $now;

		if ( ! user_can( $user_id, 'manage_woocommerce' ) || 'ja' !== get_user_locale( $user_id ) || '1' === get_option( self::HIDE_OPTION, '' ) ) {
			return null;
		}

		$installed_at = get_option( self::INSTALLED_AT_OPTION, 0 );
		if ( is_numeric( $installed_at ) && $now < (int) $installed_at + self::WAIT_AFTER_INSTALL ) {
			return null;
		}

		$dismissed = self::dismissed( $user_id );
		if ( $dismissed && $now < max( $dismissed ) + self::PAUSE_AFTER_DISMISS ) {
			return null;
		}

		foreach ( self::items() as $item ) {
			$key = (string) $item['key'];
			if ( isset( $dismissed[ $key ] ) || ! self::in_period( $item, $now ) || ! call_user_func( $item['condition'] ) ) {
				continue;
			}
			return array(
				'key' => $key,
				'url' => self::url( (string) $item['url'], $key, self::PLACE ),
			);
		}
		return null;
	}

	/**
	 * Records that a user closed an item. The item never shows to them again.
	 *
	 * @param int   $user_id User.
	 * @param mixed $key     Key of a bundled item.
	 * @param int   $now     Current time.
	 * @return bool False for anything but the key of a bundled item.
	 */
	public static function dismiss( $user_id, $key, $now ) {
		if ( ! is_string( $key ) || ! in_array( $key, self::keys(), true ) ) {
			return false;
		}
		$dismissed         = self::dismissed( (int) $user_id );
		$dismissed[ $key ] = (int) $now;
		update_user_meta( (int) $user_id, self::DISMISSED_META, $dismissed );
		return true;
	}

	/**
	 * Returns the time each item was closed by a user, by key.
	 *
	 * @param int $user_id User.
	 * @return array<string, int>
	 */
	private static function dismissed( $user_id ) {
		$value = get_user_meta( $user_id, self::DISMISSED_META, true );
		if ( ! is_array( $value ) ) {
			return array();
		}
		$dismissed = array();
		foreach ( $value as $key => $time ) {
			if ( is_string( $key ) && is_int( $time ) ) {
				$dismissed[ $key ] = $time;
			}
		}
		return $dismissed;
	}

	/**
	 * Tells whether an item runs at a time.
	 *
	 * @param array<string, mixed> $item Item.
	 * @param int                  $now  Current time.
	 * @return bool False when a date is not a valid Y-m-d.
	 */
	private static function in_period( array $item, $now ) {
		foreach ( array( 'start', 'end' ) as $edge ) {
			if ( empty( $item[ $edge ] ) ) {
				continue;
			}
			$day = is_string( $item[ $edge ] ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $item[ $edge ], wp_timezone() ) : false;
			if ( false === $day || $day->format( 'Y-m-d' ) !== $item[ $edge ] ) {
				return false;
			}
			if ( 'start' === $edge ? $now < $day->getTimestamp() : $now >= $day->modify( '+1 day' )->getTimestamp() ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Adds the campaign parameters to a link to the author's sites.
	 *
	 * Only the place and the item go into them: never the site's URL, a store,
	 * user or version. Every link of the plugin to the author's sites that
	 * suggests something takes them from here (the settings screen's script
	 * has the same in campaign-url.js).
	 *
	 * @param string $url      Page.
	 * @param string $campaign `utm_campaign`: the key of the item, or the name of the article.
	 * @param string $content  `utm_content`: the place and the version of its text.
	 * @return string
	 */
	public static function url( $url, $campaign, $content ) {
		return add_query_arg(
			array(
				'utm_source'   => 'jp4wc',
				'utm_medium'   => 'plugin-admin',
				'utm_campaign' => rawurlencode( $campaign ),
				'utm_content'  => rawurlencode( $content ),
			),
			$url
		);
	}

	/**
	 * Tells whether JP4WC Pro is active.
	 *
	 * @return bool
	 */
	public static function is_pro_active() {
		return null === self::$pro_active ? defined( 'JP4WC_PRO_VERSION' ) : self::$pro_active;
	}

	/**
	 * Tells which one-line suggestions the Security tab may show to a user
	 * (issue #352).
	 *
	 * `pro`: the scheduled updates of JP4WC PRO, beside the automatic updates
	 * check (V-04). `security`: the maintenance service, at the bottom of the
	 * tab. Both need a user who can manage WooCommerce and uses the admin in
	 * Japanese, and a store that did not turn recommendations off; unlike the
	 * box, they do not wait after the install or after a suggestion was
	 * closed. The tab shows them only beside a check that failed, which it
	 * tells from the checks run on this site: nothing here reads the report
	 * of the free check of wc.artws.info, and nothing is sent.
	 *
	 * @since 3.4.0
	 * @param int $user_id User.
	 * @return array{pro: bool, security: bool}
	 */
	public static function security_tab( $user_id ) {
		$allowed = self::lines_allowed( (int) $user_id );

		return array(
			'pro'      => $allowed && ! self::is_pro_active(),
			'security' => $allowed,
		);
	}

	/**
	 * Tells which one-line pointers to JP4WC PRO the General, Shipment and
	 * Payment tabs may show to a user (issue #353), one per tab at most.
	 *
	 * `payment`: the tiered COD fees, while cash on delivery (COD, or COD for
	 * Subscriptions) is enabled. `shipment`: the Yamato Transport B2 Cloud
	 * export and the tracking numbers, while the delivery date or the delivery
	 * time zone is on. Both need what the Security tab lines need (see
	 * security_tab()), and JP4WC PRO inactive. `general`: the notice that the
	 * postal code auto-fill of the Checkout block is in JP4WC PRO, which also
	 * explains a limit of this plugin, so it needs only JP4WC PRO inactive.
	 *
	 * Everything is read from saved settings: the settings screen reads this
	 * again after each save, and nothing is sent.
	 *
	 * @since 3.4.0
	 * @param int $user_id User.
	 * @return array{general: bool, shipment: bool, payment: bool}
	 */
	public static function settings_tabs( $user_id ) {
		$pro     = ! self::is_pro_active();
		$allowed = $pro && self::lines_allowed( (int) $user_id );

		return array(
			'general'  => $pro,
			'shipment' => $allowed && ( (bool) get_option( 'wc4jp-delivery-date' ) || (bool) get_option( 'wc4jp-delivery-time-zone' ) ),
			'payment'  => $allowed && self::is_cod_enabled(),
		);
	}

	/**
	 * Tells whether the one-line pointers beside settings and checks may show
	 * to a user: one who can manage WooCommerce and uses the admin in Japanese,
	 * in a store that did not turn recommendations off.
	 *
	 * Unlike the box, they do not wait after the install or after a
	 * suggestion was closed.
	 *
	 * @since 3.4.0
	 * @param int $user_id User.
	 * @return bool
	 */
	private static function lines_allowed( $user_id ) {
		return user_can( $user_id, 'manage_woocommerce' )
			&& 'ja' === get_user_locale( $user_id )
			&& '1' !== get_option( self::HIDE_OPTION, '' );
	}

	/**
	 * Tells whether cash on delivery is enabled: WooCommerce's COD, or COD for
	 * Subscriptions, which needs both its module (`wc4jp-cod2`) and its own
	 * "Enable" setting.
	 *
	 * Reads the settings only: the gateways are not loaded, and the fee is
	 * not looked at.
	 *
	 * @since 3.4.0
	 * @return bool
	 */
	private static function is_cod_enabled() {
		$cod = get_option( 'woocommerce_cod_settings', array() );
		if ( is_array( $cod ) && isset( $cod['enabled'] ) && 'yes' === $cod['enabled'] ) {
			return true;
		}
		if ( ! get_option( 'wc4jp-cod2' ) ) {
			return false;
		}
		$cod2 = get_option( 'woocommerce_cod2_settings', array() );
		return is_array( $cod2 ) && isset( $cod2['enabled'] ) && 'yes' === $cod2['enabled'];
	}

	/**
	 * Tells whether the store has an order in the last 30 days that is
	 * processing or completed.
	 *
	 * Only whether one exists: the amount is not read. The answer is kept for
	 * an hour.
	 *
	 * @return bool
	 */
	public static function has_paid_orders_in_last_30_days() {
		// get_transient() returns false on a miss, so a cached "no" is '0'.
		$cached = get_transient( self::ORDERS_CACHE );
		if ( false !== $cached ) {
			return '1' === $cached;
		}
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}

		$orders    = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array( 'wc-processing', 'wc-completed' ),
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
				'limit'        => 1,
				'return'       => 'ids',
			)
		);
		$has_order = ! empty( $orders );

		set_transient( self::ORDERS_CACHE, $has_order ? '1' : '0', HOUR_IN_SECONDS );

		return $has_order;
	}

	/**
	 * Records the time of the first install, from which the box waits 7 days.
	 *
	 * Runs from JP4WC_Install when no version was stored before.
	 */
	public static function record_first_install() {
		update_option( self::INSTALLED_AT_OPTION, time(), false );
	}

	/**
	 * Registers GET /jp4wc/v1/recommendations, which gives the item the box
	 * shows to the current user, POST /jp4wc/v1/recommendations/dismiss,
	 * which closes one, and GET /jp4wc/v1/recommendations/tabs (3.4.0), which
	 * gives the lines of the General, Shipment and Payment tabs.
	 *
	 * They are not part of /jp4wc/v1/settings, whose every save sends the whole
	 * settings object back.
	 */
	public static function register_routes() {
		register_rest_route(
			'jp4wc/v1',
			'/recommendations',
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
			'/recommendations/dismiss',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'rest_dismiss' ),
					'permission_callback' => array( __CLASS__, 'rest_dismiss_permissions_check' ),
					'args'                => array(
						'key' => array(
							'type'     => 'string',
							'enum'     => self::keys(),
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			'jp4wc/v1',
			'/recommendations/tabs',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_get_tabs' ),
					'permission_callback' => array( __CLASS__, 'rest_get_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Allows store managers to read the recommendation.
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
	 * Allows store managers to close a recommendation.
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
	 * Answers GET /jp4wc/v1/recommendations.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_get() {
		return rest_ensure_response(
			array(
				'recommendation' => self::select( get_current_user_id(), time() ),
			)
		);
	}

	/**
	 * Answers GET /jp4wc/v1/recommendations/tabs.
	 *
	 * @since 3.4.0
	 * @return WP_REST_Response
	 */
	public static function rest_get_tabs() {
		return rest_ensure_response( self::settings_tabs( get_current_user_id() ) );
	}

	/**
	 * Answers POST /jp4wc/v1/recommendations/dismiss with what the box shows afterwards.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_dismiss( $request ) {
		$now = time();
		if ( ! self::dismiss( get_current_user_id(), $request['key'], $now ) ) {
			return new WP_Error( 'rest_invalid_param', 'Unknown recommendation.', array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'recommendation' => self::select( get_current_user_id(), $now ),
			)
		);
	}

	/**
	 * Removes the setting, the time of the first install and the cached order
	 * check of every site, and every user's closed items, when the plugin is
	 * deleted.
	 */
	public static function uninstall() {
		$delete = static function () {
			delete_option( self::HIDE_OPTION );
			delete_option( self::INSTALLED_AT_OPTION );
			delete_transient( self::ORDERS_CACHE );
		};
		if ( ! is_multisite() ) {
			$delete();
		} else {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				try {
					$delete();
				} finally {
					restore_current_blog();
				}
			}
		}
		delete_metadata( 'user', 0, self::DISMISSED_META, '', true );
	}
}
