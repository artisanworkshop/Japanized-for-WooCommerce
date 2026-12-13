<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package Japanized_For_WooCommerce
 */

define( 'TESTS_PLUGIN_DIR', dirname( __DIR__ ) );
define( 'UNIT_TESTS_DATA_PLUGIN_DIR', TESTS_PLUGIN_DIR . '/tests/Data/' );

// Explicitly define WP_CORE_DIR (the location of the WordPress core) to prevent errors.
if ( ! defined( 'WP_CORE_DIR' ) ) {
	$_wp_core_dir = getenv( 'WP_CORE_DIR' );
	if ( ! $_wp_core_dir ) {
		$_wp_core_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress';
	}
	define( 'WP_CORE_DIR', $_wp_core_dir );
}

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
$_phpunit_polyfills_path = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
if ( false !== $_phpunit_polyfills_path ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_phpunit_polyfills_path );
}

if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$_tests_dir}/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once "{$_tests_dir}/includes/functions.php";

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
	// Load WooCommerce first.
	$woocommerce_plugin = getenv( 'WC_PLUGIN_DIR' );
	if ( ! $woocommerce_plugin ) {
		// Try to load from WordPress plugins directory.
		$_wp_core_dir = getenv( 'WP_CORE_DIR' );
		if ( ! $_wp_core_dir ) {
			$_wp_core_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress';
		}
		$woocommerce_plugin = $_wp_core_dir . '/wp-content/plugins/woocommerce/woocommerce.php';
	}

	if ( file_exists( $woocommerce_plugin ) ) {
		require_once $woocommerce_plugin;
		echo "WooCommerce loaded from: {$woocommerce_plugin}" . PHP_EOL;// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		// Mark WooCommerce as active for plugin detection.
		$active_plugins = get_option( 'active_plugins', array() );
		if ( ! in_array( 'woocommerce/woocommerce.php', $active_plugins, true ) ) {
			$active_plugins[] = 'woocommerce/woocommerce.php';
			update_option( 'active_plugins', $active_plugins );
		}
	} else {
		echo "Warning: WooCommerce not found at {$woocommerce_plugin}" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'WooCommerce-dependent tests may fail.' . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	// Load the plugin being tested.
	require dirname( __DIR__ ) . '/woocommerce-for-japan.php';
}

tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

/**
 * Install WooCommerce after loading.
 */
function _install_woocommerce() {
	// Define WooCommerce constants.
	define( 'WC_REMOVE_ALL_DATA', true );

	// Install WooCommerce.
	if ( class_exists( 'WC_Install' ) ) {
		WC_Install::install();

		// Reload capabilities and create tables.
		if ( class_exists( 'WC_Install' ) && method_exists( 'WC_Install', 'create_tables' ) ) {
			WC_Install::create_tables();
		}

		// The HPOS tables, so that a test can store orders there for a while:
		// orders stay in the posts table, and a table a test creates is
		// temporary, which MySQL cannot join to itself as HPOS queries do.
		if ( function_exists( 'wc_get_container' ) && class_exists( 'Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer' ) ) {
			wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		}

		// Set WooCommerce as installed.
		update_option( 'woocommerce_db_version', WC()->version );

		echo 'WooCommerce tables created successfully' . PHP_EOL;
	}
}

tests_add_filter( 'setup_theme', '_install_woocommerce' );

/**
 * Initialize JP4WC plugin after WooCommerce is loaded.
 */
function _init_jp4wc_plugin() {
	// Initialize JP4WC plugin.
	if ( function_exists( 'jp4wc_plugin' ) ) {
		jp4wc_plugin();
		echo 'JP4WC plugin initialized successfully' . PHP_EOL;
	}
}

tests_add_filter( 'plugins_loaded', '_init_jp4wc_plugin', 100 );

/**
 * Record the files and classes loaded by the end of plugins_loaded.
 *
 * A plugin update can remove the plugin directory after plugins_loaded, so the
 * plugin must have loaded every class file by then (#268).
 */
function _record_jp4wc_plugins_loaded_state() {
	$GLOBALS['jp4wc_tests_plugins_loaded_state'] = array(
		'files'   => get_included_files(),
		'classes' => get_declared_classes(),
	);
}

tests_add_filter( 'plugins_loaded', '_record_jp4wc_plugins_loaded_state', PHP_INT_MAX );

// Start up the WP testing environment.
require "{$_tests_dir}/includes/bootstrap.php";

/**
 * Fail a test that would send a request to the Paidy onboarding intermediary.
 *
 * The wizard sends the application whenever its option is saved as
 * submitted (#404), and paidy.artws.info is the production intermediary: a
 * test answers the request itself through pre_http_request, or the test
 * site's application would reach Paidy. This runs last, so a test's own
 * answer comes first, and the exception fails the test instead of a warning
 * standing in for it.
 *
 * @param false|array|WP_Error $preempt The answer so far.
 * @param array                $args    Request arguments.
 * @param string               $url     Request URL.
 * @return false|array|WP_Error
 * @throws RuntimeException When no test answered a request to the intermediary.
 */
function _jp4wc_tests_block_paidy_intermediary( $preempt, $args, $url ) {
	if ( false === $preempt && 'paidy.artws.info' === wp_parse_url( $url, PHP_URL_HOST ) ) {
		throw new RuntimeException( 'Unmocked request to the Paidy onboarding intermediary: ' . $url ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A test failure message, never printed to a page.
	}
	return $preempt;
}

add_filter( 'pre_http_request', '_jp4wc_tests_block_paidy_intermediary', PHP_INT_MAX, 3 );

/**
 * Run a callback, dropping one known PHP 8.5 deprecation notice raised
 * inside WooCommerce.
 *
 * SplObjectStorage::contains() is deprecated in PHP 8.5, and phpunit.xml
 * turns deprecations into exceptions, while a store only gets the notice.
 * WooCommerce calls it in two places:
 *
 * - WooCommerce 11.3.1 checks the session in every Store API checkout with
 *   SessionConcurrencyGuard::has_changed(), so the checkout answered 500 in
 *   the tests (#342).
 * - WooCommerce 10.2.2 bundles opis/json-schema 2.4.1, which calls it
 *   whenever it validates a schema, as WooCommerce does for the delivery
 *   fields' `hidden` condition (#370): when the field is registered and when
 *   the Store API evaluates it. The exception stopped the registration, so
 *   the fields were missing in the PHP 8.5 jobs. WooCommerce 11.2.1 and
 *   11.3.1 bundle 2.6.0, which does not call it, and the 10.6.2 jobs pass.
 *
 * Only that notice is dropped (not passed to PHPUnit), and only while the
 * callback runs: E_DEPRECATED about SplObjectStorage::contains() raised in
 * SessionConcurrencyGuard.php or in opis/json-schema's sources. Every other
 * error goes to PHPUnit's handler as before, so a deprecation that this
 * plugin causes, in its own code or inside WooCommerce, still fails the test.
 * Drop a case once the WooCommerce versions CI runs no longer call
 * contains() there.
 *
 * PHPUnit registers its handler before each test, so this one has to be set
 * inside the test, on top of it.
 *
 * @param callable $callback What to run.
 * @return mixed What the callback returns.
 */
function jp4wc_tests_without_known_php85_notices( callable $callback ) {
	$previous = null;
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Test code: filters what PHPUnit's handler receives.
	$previous = set_error_handler(
		static function ( $errno, $errstr, $errfile = '', $errline = 0 ) use ( &$previous ) {
			$file = wp_normalize_path( $errfile );
			if (
				E_DEPRECATED === $errno
				&& false !== strpos( $errstr, 'SplObjectStorage::contains()' )
				&& (
					'/src/StoreApi/Utilities/SessionConcurrencyGuard.php' === substr( $file, -strlen( '/src/StoreApi/Utilities/SessionConcurrencyGuard.php' ) )
					|| false !== strpos( $file, '/vendor/opis/json-schema/src/' )
				)
			) {
				return true;
			}
			return null === $previous ? false : (bool) call_user_func( $previous, $errno, $errstr, $errfile, $errline );
		}
	);
	try {
		return call_user_func( $callback );
	} finally {
		restore_error_handler();
	}
}

/**
 * Dispatch a REST request, dropping the known PHP 8.5 deprecation notices
 * of jp4wc_tests_without_known_php85_notices().
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function jp4wc_tests_dispatch_rest_request( WP_REST_Request $request ) {
	return jp4wc_tests_without_known_php85_notices(
		static function () use ( $request ) {
			return rest_get_server()->dispatch( $request );
		}
	);
}
