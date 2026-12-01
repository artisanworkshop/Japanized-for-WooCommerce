<?php
/**
 * Main class file for Japanized for WooCommerce
 *
 * @package Japanized for WooCommerce
 * @version 2.9.0
 * @since 2.7.15
 */

if ( ! class_exists( 'JP4WC' ) ) :

	/**
	 * Main class for Japanized for WooCommerce
	 *
	 * @package Japanized for WooCommerce
	 * @since 1.0.0
	 */
	class JP4WC {

		/**
		 * Japanized for WooCommerce Framework version.
		 *
		 * @var string
		 */
		public $framework_version = '2.0.14';

		/**
		 * The single instance of the class.
		 *
		 * @var object
		 */
		protected static $instance = null;

		/**
		 * Japanized for WooCommerce Constructor.
		 *
		 * @access public
		 */
		public function __construct() {
			$this->init();
			// change paypal checkout for japan.
			add_filter( 'woocommerce_paypal_express_checkout_paypal_locale', array( &$this, 'jp4wc_paypal_locale' ) );
			add_filter( 'woocommerce_paypal_express_checkout_request_body', array( &$this, 'jp4wc_paypal_button_source' ) );
			// change amazon pay PlatformId for japan.
			add_filter( 'woocommerce_amazon_pa_api_request_args', array( &$this, 'jp4wc_amazon_pay' ) );
			// rated appeal.
			add_action( 'wp_ajax_wc4jp_rated', array( __CLASS__, 'jp4wc_rated' ) );
			add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
			// Add COD gateway for fee.
			add_filter( 'woocommerce_payment_gateways', array( $this, 'add_jp4wc_custom_cod_gateway' ) );
		}

		/**
		 * Get class instance.
		 *
		 * @return object Instance.
		 */
		public static function instance() {
			if ( null === static::$instance ) {
				static::$instance = new static();
			}
			return static::$instance;
		}

		/**
		 * Init the feature plugin, only if we can detect WooCommerce.
		 *
		 * @since 2.0.0
		 * @version 2.0.0
		 */
		public function init() {
			$this->define_constants();
			$this->includes();
			add_action( 'init', array( $this, 'on_plugins_loaded' ), 20 );
			self::hook_blocks_support();
			if ( ! get_transient( 'jp4wc_first_installing' ) ) {
				// First time installing.
				set_transient( 'jp4wc_first_installing', 'yes', 180 * DAY_IN_SECONDS );
			}
		}

		/**
		 * Setup plugin once all other plugins are loaded.
		 *
		 * @return void
		 */
		public function on_plugins_loaded() {
			// Admin product meta. Its file is loaded in includes().
			new JP4WC_Admin_Product_Meta();
			// Initialize admin settings.
			// Must be initialized for both admin and frontend to register REST API routes.
			new JP4WC_Admin_Settings();
		}

		/**
		 * Define plugin constants.
		 */
		public function define_constants() {
			define( 'JP4WC_URL_PATH', plugins_url( '/', __FILE__ ) );
			define( 'JP4WC_ABSPATH', __DIR__ . '/' );
			define( 'JP4WC_INCLUDES_PATH', JP4WC_ABSPATH . 'includes/' );
			define( 'JP4WC_PLUGIN_FILE', __FILE__ );
			define( 'JP4WC_FRAMEWORK_VERSION', $this->framework_version );
		}

		/**
		 * Include JP4WC classes.
		 *
		 * The class files are loaded here, at plugins_loaded, or by the files loaded
		 * here, and the hooks that run later only create instances. A plugin update
		 * replaces the plugin directory while requests are running, so a file required
		 * after plugins_loaded can be missing by then and stop the request with a fatal
		 * error (#266, #268).
		 */
		private function includes() {
			// load framework.
			$version_text = 'v' . str_replace( '.', '_', JP4WC_FRAMEWORK_VERSION );
			if ( ! class_exists( '\\ArtisanWorkshop\\PluginFramework\\' . $version_text . '\\JP4WC_Framework' ) ) {
				require_once JP4WC_INCLUDES_PATH . 'jp4wc-framework/class-jp4wc-framework.php';
			}
			// common functions.
			require_once JP4WC_INCLUDES_PATH . 'jp4wc-common-functions.php';

			// Install.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-install.php';
			// Admin Setting Screen.
			require_once JP4WC_INCLUDES_PATH . 'admin/class-jp4wc-admin-settings.php';
			// Admin product meta, created in on_plugins_loaded().
			require_once JP4WC_INCLUDES_PATH . 'admin/class-jp4wc-admin-product-meta.php';
			// The "Recommended" box of the settings screen and its REST routes.
			require_once JP4WC_INCLUDES_PATH . 'admin/class-jp4wc-recommendations.php';

			// Clean-up of the admin notices removed in 3.3.0, run by JP4WC_Install.
			require_once JP4WC_INCLUDES_PATH . 'admin/class-jp4wc-admin-notices.php';

			// Payment Gateway For Bank.
			require_once JP4WC_INCLUDES_PATH . 'gateways/bank-jp/class-wc-gateway-bank-jp.php';
			// Payment Gateway For Post Office Bank.
			require_once JP4WC_INCLUDES_PATH . 'gateways/postofficebank/class-wc-gateway-postofficebank-jp.php';
			// Payment Gateway at Real Store.
			require_once JP4WC_INCLUDES_PATH . 'gateways/atstore/class-wc-gateway-atstore-jp.php';

			// Payment Gateway For COD subscriptions.
			require_once JP4WC_INCLUDES_PATH . 'gateways/cod/class-wc-gateway-cod2.php';
			require_once JP4WC_INCLUDES_PATH . 'gateways/cod/class-wc-addons-gateway-cod2.php';

			// Block checkout support, created in jp4wc_blocks_support(). Each file
			// returns early when WooCommerce Blocks is not available.
			require_once JP4WC_INCLUDES_PATH . 'blocks/class-wc-payments-postofficebank-blocks-support.php';
			require_once JP4WC_INCLUDES_PATH . 'blocks/class-wc-payments-bank-jp-blocks-support.php';
			require_once JP4WC_INCLUDES_PATH . 'blocks/class-wc-payments-atstore-blocks-support.php';
			require_once JP4WC_INCLUDES_PATH . 'blocks/class-wc-payments-cod2-blocks-support.php';
			require_once JP4WC_INCLUDES_PATH . 'blocks/class-jp4wc-delivery-blocks-integration.php';
			require_once JP4WC_INCLUDES_PATH . 'blocks/class-jp4wc-yomigana-blocks-integration.php';

			// Address Setting.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-address-fields.php';
			// Automatic address entry from zip code using Yahoo API.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-address-yahoo-auto-entry.php';
			// Delivery Setting.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-delivery.php';
			// ADD COD Fee.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-cod-fee.php';
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-cod-fee-handler.php';

			// ADD Shortcodes.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-shortcodes.php';
			// Add Free Shipping display.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-free-shipping.php';
			// Add Custom E-mail.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-custom-email.php';
			// Add Payments setting.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-payments.php';
			// Add affiliates setting.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-affiliate.php';
			// Add Subscriptions setting.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-subscriptions.php';
			// Add Virtual setting.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-virtual.php';
			// Amounts in Japanese yen shown as "1,000円". Its filters are added here,
			// before woocommerce_init, where checkout field labels use wc_price().
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-yen-suffix.php';
			JP4WC_Yen_Suffix::init();
			// Security check: vulnerability feed, matching and admin notice.
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-security-feed.php';
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-login-limiter.php';
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-security-hardening.php';
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-xmlrpc-guard.php';
			require_once JP4WC_INCLUDES_PATH . 'class-jp4wc-security-scan.php';
			require_once JP4WC_INCLUDES_PATH . 'admin/class-jp4wc-security-notice.php';
		}

		/**
		 * Set PayPal Checkout setting Japan for Artisan Workshop.
		 *
		 * @since  2.0.0
		 * @param  string $locale PayPal locale.
		 * @return string
		 */
		public function jp4wc_paypal_locale( $locale ) {
			$locale = 'ja_JP';

			return $locale;
		}

		/**
		 * Set PayPal Checkout for Artisan Workshop.
		 *
		 * @param array $body PayPal request arguments.
		 * @return array
		 */
		public function jp4wc_paypal_button_source( $body ) {
			if ( isset( $body['BUTTONSOURCE'] ) ) {
				$body['BUTTONSOURCE'] = 'ArtisanWorkshop_Cart_EC_JP';
			}
			return $body;
		}

		/**
		 * Set Amazon Pay PlatformId for Artisan Workshop.
		 *
		 * @param array $args Amazon Pay request arguments.
		 * @return array
		 */
		public function jp4wc_amazon_pay( $args ) {
			if ( isset( $args['OrderReferenceAttributes.PlatformId'] ) ) {
				$args['OrderReferenceAttributes.PlatformId'] = 'A2Q9IBPXOLHU7H';
			}
			return $args;
		}

		/**
		 * Change the admin footer text on WooCommerce for Japan admin pages.
		 *
		 * @since  1.2
		 * @version 2.0.0
		 * @param  string $footer_text footer text.
		 * @return string
		 */
		public function admin_footer_text( $footer_text ) {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return $footer_text;
			}
			if ( function_exists( 'get_current_screen' ) ) :
				$current_screen = get_current_screen();
				$wc4jp_pages    = 'woocommerce_page_wc4jp-options';
				// Check to make sure we're on a WooCommerce admin page.
				if ( isset( $current_screen->id ) && $current_screen->id === $wc4jp_pages ) {
					if ( ! get_option( 'wc4jp_admin_footer_text_rated' ) ) {
						/* translators: %1$s and %2$s are HTML tags for a link that wraps around the five-star rating. %1$s opens the link and %2$s closes it. The &#9733; characters represent star symbols that will be displayed in the rating. */
						$footer_text = sprintf( __( 'If you like <strong>Japanized for WooCommerce</strong> please leave us a %1$s&#9733;&#9733;&#9733;&#9733;&#9733;%2$s rating. A huge thanks in advance!', 'woocommerce-for-japan' ), '<a href="https://wordpress.org/support/plugin/woocommerce-for-japan/reviews?rate=5#new-post" target="_blank" class="wc4jp-rating-link" data-rated="' . esc_attr__( 'Thanks :)', 'woocommerce-for-japan' ) . '">', '</a>' );
						wc_enqueue_js(
							"
					jQuery( 'a.wc4jp-rating-link' ).click( function() {
						jQuery.post( '" . WC()->ajax_url() . "', { action: 'wc4jp_rated', security: '" . wp_create_nonce( 'wc4jp_rated' ) . "' } );
						jQuery( this ).parent().text( jQuery( this ).data( 'rated' ) );
					});
				"
						);
					} else {
						$footer_text = __( 'Thank you for installing with Japanized for WooCommerce.', 'woocommerce-for-japan' );
					}
				}
			endif;
			return $footer_text;
		}

		/**
		 * Triggered when clicking the rating footer.
		 */
		public static function jp4wc_rated() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				die( -1 );
			}

			check_ajax_referer( 'wc4jp_rated', 'security' );

			update_option( 'wc4jp_admin_footer_text_rated', 1 );
			die();
		}

		/**
		 * Run jp4wc_blocks_support() once WooCommerce Blocks is loaded.
		 *
		 * WooCommerce fires woocommerce_blocks_loaded from its own plugins_loaded 10
		 * callback. When that callback runs before this plugin's (WooCommerce
		 * network-activated on a multisite while this plugin is activated per site),
		 * the action has already fired here, and a callback added to it would never
		 * run (#320).
		 *
		 * @since 3.1.0
		 */
		private static function hook_blocks_support() {
			if ( did_action( 'woocommerce_blocks_loaded' ) ) {
				self::jp4wc_blocks_support();
				return;
			}
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'jp4wc_blocks_support' ) );
		}

		/**
		 * Registers WooCommerce Blocks integration.
		 *
		 * The callbacks are named methods: WordPress keeps one entry per callback
		 * and priority, so a second call adds nothing, while a payment method
		 * registered twice is a _doing_it_wrong() notice.
		 */
		public static function jp4wc_blocks_support() {
			if ( class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
				add_action( 'woocommerce_blocks_payment_method_type_registration', array( __CLASS__, 'jp4wc_register_payment_method_types' ) );
			}

			// CRITICAL: Register checkout fields EARLY on woocommerce_init.
			// Additional Checkout Fields API requires registration before blocks are initialized.
			add_action( 'woocommerce_init', array( __CLASS__, 'jp4wc_register_checkout_fields' ), 5 );

			// Register block integrations for UI rendering.
			add_action( 'woocommerce_blocks_checkout_block_registration', array( __CLASS__, 'jp4wc_register_checkout_block_integrations' ) );
		}

		/**
		 * Register the payment method blocks of the enabled gateways.
		 *
		 * @since 3.1.0
		 * @param Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry Payment method registry.
		 */
		public static function jp4wc_register_payment_method_types( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
			if ( get_option( 'wc4jp-postofficebank' ) ) {
				if ( class_exists( 'WC_Payments_PostOfficeBank_Blocks_Support', false ) ) {
					$payment_method_registry->register( new WC_Payments_PostOfficeBank_Blocks_Support() );
				}
			}
			if ( get_option( 'wc4jp-bankjp' ) ) {
				if ( class_exists( 'WC_Payments_BANK_JP_Blocks_Support', false ) ) {
					$payment_method_registry->register( new WC_Payments_BANK_JP_Blocks_Support() );
				}
			}
			if ( get_option( 'wc4jp-atstore' ) ) {
				if ( class_exists( 'WC_Payments_AtStore_Blocks_Support', false ) ) {
					$payment_method_registry->register( new WC_Payments_AtStore_Blocks_Support() );
				}
			}
			if ( get_option( 'wc4jp-cod2' ) ) {
				if ( class_exists( 'WC_Payments_Cod2_Blocks_Support', false ) ) {
					$payment_method_registry->register( new WC_Payments_Cod2_Blocks_Support() );
				}
			}
		}

		/**
		 * Register the delivery and yomigana checkout fields, on woocommerce_init.
		 *
		 * @since 3.1.0
		 */
		public static function jp4wc_register_checkout_fields() {
			global $jp4wc_delivery_init_done, $jp4wc_delivery_integration, $jp4wc_yomigana_init_done, $jp4wc_yomigana_integration;

			if ( ! $jp4wc_delivery_init_done ) {
				$jp4wc_delivery_init_done = true;
				if ( class_exists( 'JP4WC_Delivery_Blocks_Integration' ) ) {
					$jp4wc_delivery_integration = new JP4WC_Delivery_Blocks_Integration();
					// Register fields immediately on woocommerce_init.
					$jp4wc_delivery_integration->register_checkout_fields();
				}
			}

			if ( ! $jp4wc_yomigana_init_done ) {
				$jp4wc_yomigana_init_done = true;
				if ( class_exists( 'JP4WC_Yomigana_Blocks_Integration' ) ) {
					$jp4wc_yomigana_integration = new JP4WC_Yomigana_Blocks_Integration();
					// Register fields immediately on woocommerce_init.
					$jp4wc_yomigana_integration->register_checkout_fields();
				}
			}
		}

		/**
		 * Register the delivery and yomigana integrations of the Checkout block.
		 *
		 * @since 3.1.0
		 * @param Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $integration_registry Integration registry.
		 */
		public static function jp4wc_register_checkout_block_integrations( $integration_registry ) {
			global $jp4wc_delivery_integration, $jp4wc_yomigana_integration;

			// Reuse the instances created on woocommerce_init.
			if ( isset( $jp4wc_delivery_integration ) && $jp4wc_delivery_integration instanceof JP4WC_Delivery_Blocks_Integration ) {
				$integration_registry->register( $jp4wc_delivery_integration );
			} elseif ( class_exists( 'JP4WC_Delivery_Blocks_Integration' ) ) {
				// Fallback: create new instance if somehow the global wasn't set.
				$integration_registry->register( new JP4WC_Delivery_Blocks_Integration() );
			}

			if ( isset( $jp4wc_yomigana_integration ) && $jp4wc_yomigana_integration instanceof JP4WC_Yomigana_Blocks_Integration ) {
				$integration_registry->register( $jp4wc_yomigana_integration );
			} elseif ( class_exists( 'JP4WC_Yomigana_Blocks_Integration' ) ) {
				// Fallback: create new instance if somehow the global wasn't set.
				$integration_registry->register( new JP4WC_Yomigana_Blocks_Integration() );
			}
		}

		/**
		 * Add the gateway to WooCommerce
		 *
		 * @param array $methods Payment methods.
		 * @return array $methods Payment methods.
		 */
		public function add_jp4wc_custom_cod_gateway( $methods ) {
			// Add the COD gateway for Fee.
			$methods[] = 'JP4WC_COD_Fee';
			$key       = array_search( 'WC_Gateway_COD', $methods, true );
			if ( false !== $key ) {
				unset( $methods[ $key ] );
			}

			return $methods;
		}
	}

endif;
