<?php
/**
 * JP4WC Admin Settings Class
 *
 * @package JP4WC
 * @since   3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Classes created by the hooks below. Loaded with this file, at plugins_loaded:
// a plugin update can remove the plugin directory before the hooks run (#268).
// Loaded here rather than in JP4WC::includes(), because during an update the
// previous version's includes() can load this file.
require_once __DIR__ . '/class-jp4wc-settings-api.php';
require_once __DIR__ . '/class-jp4wc-security-api.php';
require_once __DIR__ . '/class-jp4wc-admin-php-notice.php';
require_once __DIR__ . '/class-jp4wc-recommendations.php';
require_once __DIR__ . '/class-jp4wc-paidy-card.php';

/**
 * JP4WC Admin Settings Class by block.
 *
 * @class    JP4WC_Admin_Settings
 * @version  3.0.0
 * @package  JP4WC/Admin
 * @author   Shohei Tanaka
 */
class JP4WC_Admin_Settings {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'current_screen', array( $this, 'conditional_includes' ), 1 );
	}

	/**
	 * Add settings page to WordPress admin.
	 */
	public function add_settings_page() {
		add_submenu_page(
			'woocommerce',
			__( 'JP4WC Settings (Block)', 'woocommerce-for-japan' ),
			__( 'JP4WC Settings', 'woocommerce-for-japan' ),
			'manage_woocommerce',
			'jp4wc-settings',
			array( $this, 'render_settings_page' ),
			8
		);
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page() {
		?>
		<div class="wrap">
			<div id="jp4wc-admin-settings-root"></div>
		</div>
		<?php
	}

	/**
	 * Enqueue scripts and styles.
	 *
	 * @param string $hook The current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		// Only load on our settings page.
		if ( 'woocommerce_page_jp4wc-settings' !== $hook ) {
			return;
		}

		$asset_file_path = JP4WC_ABSPATH . 'assets/js/build/admin/settings.asset.php';

		if ( ! file_exists( $asset_file_path ) ) {
			return;
		}

		$asset_file = include $asset_file_path;

		wp_enqueue_script(
			'jp4wc-admin-settings',
			JP4WC_URL_PATH . 'assets/js/build/admin/settings.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);

		// Set script translations.
		wp_set_script_translations(
			'jp4wc-admin-settings',
			'woocommerce-for-japan',
			JP4WC_ABSPATH . 'i18n'
		);

		wp_enqueue_style(
			'jp4wc-admin-settings',
			JP4WC_URL_PATH . 'assets/js/build/admin/settings.css',
			array( 'wp-components' ),
			$asset_file['version']
		);

		// Add inline settings.
		wp_localize_script(
			'jp4wc-admin-settings',
			'jp4wcSettings',
			array(
				'apiUrl'        => rest_url( 'jp4wc/v1/settings' ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'siteUrl'       => get_site_url(),
				'adminUrl'      => admin_url(),
				// Read only: the settings response is saved back by the screen.
				'storeCurrency' => get_woocommerce_currency(),
				// The Commercial Law tab lists the empty ones. During an update,
				// the previous version's shortcode class can lack the method.
				'lawRequired'   => method_exists( 'JP4WC_Shortcodes', 'required_law_items' ) ? JP4WC_Shortcodes::required_law_items() : array(),
				// The options of the COD fee's tax class after Standard (#424). Read only.
				'taxClasses'    => method_exists( 'JP4WC_COD_Fee', 'get_tax_class_options' ) ? JP4WC_COD_Fee::get_tax_class_options() : array(),
			)
		);
	}

	/**
	 * Register REST API routes.
	 */
	public function register_rest_routes() {
		$controller = new JP4WC_Settings_API();
		$controller->register_routes();

		$security = new JP4WC_Security_API();
		$security->register_routes();

		JP4WC_Recommendations::register_routes();
		JP4WC_Paidy_Card::register_routes();
	}

	/**
	 * Include admin files conditionally.
	 */
	public function conditional_includes() {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		switch ( $screen->id ) {
			case 'dashboard':
			case 'dashboard-network':
				new JP4WC_Admin_PHP_Notice();
				break;
		}
	}
}
