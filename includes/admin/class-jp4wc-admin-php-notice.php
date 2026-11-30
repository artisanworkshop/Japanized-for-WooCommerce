<?php
/**
 * Admin Dashboard - PHP notice
 *
 * @package     JP4WC\Admin
 * @version     2.6.12
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Builds the link. Loaded here too: during an update, an earlier version's includes() can load this file.
require_once __DIR__ . '/class-jp4wc-recommendations.php';

if ( ! class_exists( 'JP4WC_Admin_PHP_Notice', false ) ) :

	/**
	 * WC_Admin_Dashboard_Setup Class.
	 */
	class JP4WC_Admin_PHP_Notice {

		/**
		 * # of completed tasks.
		 *
		 * @var int
		 */
		private $completed_tasks_count = 0;

		/**
		 * JP4WC_Admin_PHP_Notice constructor.
		 */
		public function __construct() {
			if ( $this->should_display_php_notice() ) {
				add_meta_box(
					'jp4wc_admin_php_notice',
					__( '[Immediate response recommended]PHP Version notice!', 'woocommerce-for-japan' ) . '(' . PHP_VERSION . ')',
					array( $this, 'render' ),
					'dashboard',
					'normal',
					'high'
				);
			}
		}

		/**
		 * Render meta box output.
		 */
		public function render() {
			wp_enqueue_style( 'jp4wc_admin_php_notice', JP4WC_URL_PATH . 'assets/css/dashboard-php-notice.css', array(), JP4WC_VERSION );

			$php_notice_link = JP4WC_Recommendations::url( 'https://wc4jp-pro.work/php-updates-unavoidable-obligation/', 'php-update-article', 'dashboard-v1' );

			include __DIR__ . '/views/html-admin-dashboard-php-notice.php';
		}

		/**
		 * Check to see if we should display the notice
		 *
		 * @return bool
		 */
		public function should_display_php_notice() {
			if ( ! WC()->is_wc_admin_active() ) {
				return false;
			}

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return false;
			}

			$php_ver = phpversion();
			if ( version_compare( $php_ver, '8.3.0', '>=' ) ) {
				return false;
			}

			return true;
		}
	}

endif;
