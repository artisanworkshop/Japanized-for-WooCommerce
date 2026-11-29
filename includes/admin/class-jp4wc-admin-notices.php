<?php
/**
 * What the removed admin notices left behind.
 *
 * @package woocommerce-for-japan
 * @category Admin
 * @author Shohei Tanaka
 * @since 2.3.4
 * @license GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Removes what the admin notices of earlier versions stored.
 *
 * Until 3.2.1 this class showed a promotional notice on every admin page, with
 * content fetched from wc.artws.info, and a notice about the removal of PayPal
 * that ended on 2026-02-28. Both were removed in 3.3.0 (issue #348). The file
 * stays: a request during an update from an earlier version can run that
 * version's JP4WC::includes(), which requires this path.
 *
 * Never reuse the names in LEFTOVER_OPTIONS and LEFTOVER_TRANSIENTS: the
 * clean-up runs on every update.
 *
 * @version 3.3.0
 * @since 2.3.4
 */
class JP4WC_Admin_Notices {

	/**
	 * Options the notices stored: the dismissal of each notice.
	 *
	 * The first two are the notices that the last versions could close
	 * (`ecbuddy` was the only key of the fetched content). The third closed the
	 * security checklist notice of 2.7.7 to 2.9.13. The other four are the
	 * dismissals of earlier promotional notices, from 2.3.x on, the newest
	 * first. Until 3.2.1 a review prompt whose script was no longer shipped
	 * still wrote `jp4wc_2025031pr_hide_notice`.
	 *
	 * @since 3.3.0
	 */
	const LEFTOVER_OPTIONS = array(
		'jp4wc_hide_ecbuddy_notice',
		'jp4wc_hide_paypal_deprecation_notice',
		'jp4wc_hide_security_check_notice',
		'jp4wc_2025031pr_hide_notice',
		'jp4wc_202502pr_hide_notice',
		'jp4wc_pr_hide_notice',
		'jp4wc_show_pr_notice',
	);

	/**
	 * Transients that cached the fetched promotional content (from 2.9.16 on).
	 *
	 * @since 3.3.0
	 */
	const LEFTOVER_TRANSIENTS = array(
		'jp4wc_promotion_content_raw',
	);

	/**
	 * Removes the options and transients of the current site.
	 *
	 * Runs from JP4WC_Install::install() on every install and update.
	 *
	 * @since 3.3.0
	 */
	public static function delete_leftovers() {
		foreach ( self::LEFTOVER_OPTIONS as $option ) {
			delete_option( $option );
		}
		foreach ( self::LEFTOVER_TRANSIENTS as $transient ) {
			delete_transient( $transient );
		}
	}

	/**
	 * Removes the options and transients of every site, when the plugin is deleted.
	 *
	 * @since 3.3.0
	 */
	public static function uninstall() {
		if ( ! is_multisite() ) {
			self::delete_leftovers();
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
				self::delete_leftovers();
			} finally {
				restore_current_blog();
			}
		}
	}
}
