<?php
/**
 * Japanized for WooCommerce Uninstall
 *
 * @package woocommerce-for-japan
 * @category Core
 * @author Artisan Workshop
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// delete option settings.
delete_option( 'wc4jp-bankjp' );
delete_option( 'woocommerce_bankjp_settings' );
delete_option( 'wc4jp-postofficebank' );
delete_option( 'woocommerce_postofficebankjp_settings' );
delete_option( 'wc4jp-atstore' );
delete_option( 'wc4jp-atstore-hide-for-delivery' );
delete_option( 'woocommerce_atstorejp_settings' );
delete_option( 'wc4jp-cod2' );
delete_option( 'wc4jp-cod-hide-for-pickup' );
delete_option( 'woocommerce_cod2_settings' );
delete_option( 'wc4jp-company-name' );
delete_option( 'wc4jp-yomigana' );
delete_option( 'woocommerce_cod_extra_charge_name' );
delete_option( 'woocommerce_cod_extra_charge_amount' );
delete_option( 'woocommerce_cod_extra_charge_max_cart_value' );
delete_option( 'woocommerce_cod_extra_charge_calc_taxes' );
delete_option( 'woocommerce_cod_settings' );

// Left behind by the usage tracking feature, removed in 2.9.17.
wp_clear_scheduled_hook( 'jp4wc_tracker_send_event' );
wp_clear_scheduled_hook( 'wc4jp_tracker_send_event' );
delete_option( 'wc4jp-tracking' );
delete_option( 'jp4wc_tracker_last_send' );

// Left behind by the promotional notice and the PayPal notice, removed in 3.3.0: on every site.
require_once __DIR__ . '/includes/admin/class-jp4wc-admin-notices.php';
JP4WC_Admin_Notices::uninstall();

// The settings screen's "Recommended" box: its setting and install time on every site, and closed items.
require_once __DIR__ . '/includes/admin/class-jp4wc-recommendations.php';
JP4WC_Recommendations::uninstall();

// The "1,000円" display setting on every site. WooCommerce's currency position keeps the store's own value.
require_once __DIR__ . '/includes/class-jp4wc-yen-suffix.php';
JP4WC_Yen_Suffix::uninstall();

// The Payment tab's "Apply for Paidy" card: its state on every site.
require_once __DIR__ . '/includes/admin/class-jp4wc-paidy-card.php';
JP4WC_Paidy_Card::uninstall();

// The security check: its WP-Cron events, options and downloaded files on every site, and closed notices.
require_once __DIR__ . '/includes/admin/class-jp4wc-security-notice.php';
JP4WC_Security_Feed::uninstall();
delete_metadata( 'user', 0, JP4WC_Security_Notice::DISMISSED_META, '', true );

// The free security check: a deletion request to wc.artws.info for each site that has a
// token for its URL (the terms of use promise it), then its consent, token and report.
require_once __DIR__ . '/includes/class-jp4wc-security-scan.php';
JP4WC_Security_Scan::uninstall();

// The login attempt limiter: its counts and settings on every site.
require_once __DIR__ . '/includes/class-jp4wc-login-limiter.php';
JP4WC_Login_Limiter::uninstall();

// The hardening options on every site.
require_once __DIR__ . '/includes/class-jp4wc-security-hardening.php';
JP4WC_Security_Hardening::uninstall();

// The XML-RPC setting, its allow list and the record of the calls on every site.
require_once __DIR__ . '/includes/class-jp4wc-xmlrpc-guard.php';
JP4WC_XMLRPC_Guard::uninstall();

/**
 * Deletes the Paidy plugin options from the database.
 */
function jp4wc_delete_paidy_options() {
	global $wpdb;

	// delete option settings.
	$options = array_merge(
		wp_load_alloptions(),
		wp_cache_get( 'alloptions', 'options' )
	);
	foreach ( $options as $option_name => $option_value ) {
		if ( strpos( $option_name, 'woocommerce_paidy_' ) === 0 || strpos( $option_name, 'wc-paidy-' ) === 0 ) {
			delete_option( $option_name );
		}
	}
	delete_option( 'wc_paidy_show_pr_notice' );
	delete_option( 'paidy_application_id' );
	// The one-time send of an application that was never sent (WC_Paidy_Admin_Wizard::RESEND_OPTION / RESEND_HOOK).
	delete_option( 'jp4wc_paidy_application_resend' );
	wp_clear_scheduled_hook( 'jp4wc_paidy_resend_application' );

	// Delete onboarding state token options, signature-claim options, and
	// event-claim options (one non-autoloaded row per token/claim, keyed by a
	// random or hashed suffix) — the suffixes cannot be enumerated via a core
	// API, so a direct LIKE query is required per prefix. Must match
	// WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX / SIGNATURE_USED_PREFIX /
	// EVENT_CLAIM_PREFIX (the class is not loaded during uninstall, so the
	// constants cannot be referenced directly). Without this, rows accumulate
	// indefinitely and an immediate reinstall could reject an otherwise-fresh
	// callback because its old claim is still on record.
	$prefixes_to_purge = array(
		'paidy_onboarding_state_', // STATE_OPTION_PREFIX.
		'paidy_receiver_sig_',     // SIGNATURE_USED_PREFIX.
		'paidy_receiver_event_',   // EVENT_CLAIM_PREFIX.
	);
	foreach ( $prefixes_to_purge as $prefix ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}

jp4wc_delete_paidy_options();
