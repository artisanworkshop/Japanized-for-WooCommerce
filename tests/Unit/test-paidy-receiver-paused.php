<?php
/**
 * Tests that the Paidy onboarding receiver accepts no result while it is paused.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * WC_Paidy_Receiver_Paused_Test
 */
class WC_Paidy_Receiver_Paused_Test extends WP_UnitTestCase {

	const SITE_HASH      = 'aB3$dE6&gH9(kL2-';
	const TOKEN          = 'abcdefghijklmnopqrstuvwxyzABCDEF';
	const APPLICATION_ID = 'WC000000571';

	/**
	 * Paidy settings of a store that already has its keys.
	 *
	 * @var array
	 */
	private $settings = array(
		'enabled'             => 'yes',
		'environment'         => 'live',
		'api_public_key'      => 'pk_live_current',
		'api_secret_key'      => 'sk_live_current',
		'test_api_public_key' => 'pk_test_current',
		'test_api_secret_key' => 'sk_test_current',
	);

	/**
	 * Set up a store that has applied and has its keys.
	 */
	public function setUp(): void {
		parent::setUp();
		update_option( 'paidy_site_hash', self::SITE_HASH );
		update_option( 'paidy_application_id', self::APPLICATION_ID );
		update_option( 'woocommerce_paidy_settings', $this->settings );
		update_option( 'woocommerce_paidy_on_boarding_settings', array( 'currentStep' => 3 ) );
		update_option( WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX . self::TOKEN, time(), false );
	}

	/**
	 * Encrypt a key the way the intermediary does.
	 *
	 * @param string $plain Plain key.
	 * @return string
	 */
	private function encrypt_key( $plain ) {
		$aes_key = substr( hash( 'sha256', self::SITE_HASH ), 0, 32 );
		$aes_iv  = substr( hash( 'sha256', self::SITE_HASH . 'iv' ), 0, 16 );
		return base64_encode( openssl_encrypt( $plain, 'AES-256-CBC', $aes_key, OPENSSL_RAW_DATA, $aes_iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * The rows the receiver keeps to authorize requests, read from the
	 * database: state tokens (options and legacy transients), signature
	 * claims, the signature warning throttle (a transient) and event claims.
	 *
	 * @return array Option name => value.
	 */
	private function authorization_rows() {
		global $wpdb;
		$prefixes = array(
			WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX,
			'_transient_' . WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX,
			'_transient_timeout_' . WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX,
			WC_Paidy_Apply_Receiver::SIGNATURE_USED_PREFIX,
			'_transient_' . WC_Paidy_Apply_Receiver::SIGNATURE_WARNING_THROTTLE,
			'_transient_timeout_' . WC_Paidy_Apply_Receiver::SIGNATURE_WARNING_THROTTLE,
			WC_Paidy_Apply_Receiver::EVENT_CLAIM_PREFIX,
		);
		$rows     = array();
		foreach ( $prefixes as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The rows as stored, not as cached.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
			foreach ( $found as $row ) {
				$rows[ $row->option_name ] = $row->option_value;
			}
		}
		ksort( $rows );
		return $rows;
	}

	/**
	 * Every result, over every way a request can be authenticated.
	 *
	 * @return array
	 */
	public function provide_requests() {
		$cases = array();
		foreach ( array( 'approved', 'rejected', 'canceled' ) as $status ) {
			foreach ( array( 'signature', 'state', 'state in a GET request' ) as $auth ) {
				$cases[ "$status, $auth" ] = array( $status, $auth );
			}
		}
		return $cases;
	}

	/**
	 * A correctly authenticated result changes nothing in the store.
	 *
	 * @dataProvider provide_requests
	 *
	 * @param string $status Result of the review.
	 * @param string $auth   How the request is authenticated.
	 */
	public function test_paused_receiver_changes_nothing( $status, $auth ) {
		$params = array(
			'application_id'  => self::APPLICATION_ID,
			'paidy_status'    => $status,
			'public_live_key' => $this->encrypt_key( 'pk_live_other' ),
			'secret_live_key' => $this->encrypt_key( 'sk_live_other' ),
			'public_test_key' => $this->encrypt_key( 'pk_test_other' ),
			'secret_test_key' => $this->encrypt_key( 'sk_test_other' ),
		);
		if ( 'signature' !== $auth ) {
			$params['state'] = self::TOKEN;
		}
		if ( 'state in a GET request' === $auth ) {
			$request = new WP_REST_Request( 'GET', '/paidy-receiver/v1/receive' );
			$request->set_query_params( $params );
		} else {
			$request = new WP_REST_Request( 'POST', '/paidy-receiver/v1/receive' );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}
		if ( 'signature' === $auth ) {
			$timestamp = (string) time();
			$request->set_header( WC_Paidy_Apply_Receiver::TIMESTAMP_HEADER, $timestamp );
			$request->set_header( WC_Paidy_Apply_Receiver::SIGNATURE_HEADER, hash_hmac( 'sha256', $timestamp . '.' . $request->get_body(), self::SITE_HASH ) );
		}

		$onboarding    = get_option( 'woocommerce_paidy_on_boarding_settings' );
		$authorization = $this->authorization_rows();
		$this->assertArrayHasKey( WC_Paidy_Apply_Receiver::STATE_OPTION_PREFIX . self::TOKEN, $authorization );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( $authorization, $this->authorization_rows(), 'A state token, signature claim or event claim changed.' );

		$this->assertSame( $this->settings, get_option( 'woocommerce_paidy_settings' ), 'The keys changed.' );
		$this->assertSame( 3, $onboarding['currentStep'] );
		$this->assertSame( $onboarding, get_option( 'woocommerce_paidy_on_boarding_settings' ) );
		$this->assertSame( self::APPLICATION_ID, get_option( 'paidy_application_id' ) );
		$this->assertFalse( get_option( 'paidy_received_data' ) );
		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'paidy_receiver_paused', $response->get_data()['code'] );
	}
}
