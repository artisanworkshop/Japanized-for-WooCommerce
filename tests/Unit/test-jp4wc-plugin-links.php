<?php
/**
 * Tests for the links to the plugin author's sites (issue #351): the plugin's
 * row on the Plugins screen and the campaign parameters of the other links.
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Plugin_Links_Test
 */
class JP4WC_Plugin_Links_Test extends WP_UnitTestCase {

	const PRO_URL     = 'https://wc4jp-pro.work/product/jp4wc-pro/';
	const DOCS_URL    = 'https://artisanworkshop.github.io/Japanized-for-WooCommerce/';
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/woocommerce-for-japan/';

	/**
	 * A store manager who uses the admin in Japanese.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->assertTrue( function_exists( 'jp4wc_plugin_row_meta' ) );
		$this->assertTrue( class_exists( 'JP4WC_Recommendations', false ) );

		$this->user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $this->user_id, 'locale', 'ja' );
		wp_set_current_user( $this->user_id );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );

		delete_option( JP4WC_Recommendations::HIDE_OPTION );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		$this->set_pro_active( null );
		$GLOBALS['current_screen'] = null;
		parent::tearDown();
	}

	/**
	 * Sets whether JP4WC Pro counts as active.
	 *
	 * @param bool|null $value Null for the constant.
	 */
	private function set_pro_active( $value ) {
		$property = new ReflectionProperty( 'JP4WC_Recommendations', 'pro_active' );
		$property->setValue( null, $value );
	}

	/**
	 * The plugin's file relative to the plugins directory, as WordPress passes it.
	 *
	 * @return string
	 */
	private function plugin_file() {
		return plugin_basename( ( new ReflectionFunction( 'jp4wc_plugin_row_meta' ) )->getFileName() );
	}

	/**
	 * Returns the links the Plugins screen shows below the plugin's description.
	 *
	 * @return array<string, string> Href by label.
	 */
	private function row_meta() {
		return $this->hrefs( apply_filters( 'plugin_row_meta', array( 'Version 1' ), $this->plugin_file(), array(), 'all' ) );
	}

	/**
	 * Returns the hrefs of links, by label.
	 *
	 * @param array $links Links (HTML).
	 * @return array<string, string>
	 */
	private function hrefs( array $links ) {
		$hrefs = array();
		foreach ( $links as $link ) {
			if ( preg_match( '#<a href="([^"]*)"[^>]*>([^<]*)</a>#', $link, $match ) ) {
				$hrefs[ html_entity_decode( $match[2] ) ] = html_entity_decode( $match[1] );
			}
		}
		return $hrefs;
	}

	/**
	 * The filters are registered on the hooks of the Plugins screen.
	 */
	public function test_filters_are_registered() {
		$this->assertSame( 10, has_filter( 'plugin_action_links_' . $this->plugin_file(), 'jp4wc_plugin_action_links' ) );
		$this->assertSame( 10, has_filter( 'plugin_row_meta', 'jp4wc_plugin_row_meta' ) );
	}

	/**
	 * "Settings" comes first in the action links for a store manager.
	 */
	public function test_settings_link_for_a_store_manager() {
		$links = apply_filters( 'plugin_action_links_' . $this->plugin_file(), array( 'deactivate' => '<a href="#">Deactivate</a>' ), $this->plugin_file(), array(), 'all' );

		$this->assertCount( 2, $links );
		$this->assertSame( '<a href="#">Deactivate</a>', $links['deactivate'] );
		$this->assertSame( array( 'Settings' => admin_url( 'admin.php?page=jp4wc-settings' ) ), $this->hrefs( array( reset( $links ) ) ) );
	}

	/**
	 * A user who cannot open the settings screen gets no "Settings".
	 */
	public function test_no_settings_link_without_the_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$links = array( 'deactivate' => '<a href="#">Deactivate</a>' );
		$this->assertSame( $links, apply_filters( 'plugin_action_links_' . $this->plugin_file(), $links, $this->plugin_file(), array(), 'all' ) );
	}

	/**
	 * The row of another plugin gets nothing.
	 */
	public function test_other_plugins_rows_are_left_alone() {
		$this->assertSame( array( 'Version 1' ), apply_filters( 'plugin_row_meta', array( 'Version 1' ), 'hello.php', array(), 'all' ) );
	}

	/**
	 * Documentation, Support and PRO version, the last one with the campaign parameters only.
	 */
	public function test_row_links_for_a_store_manager_in_japanese() {
		$links = apply_filters( 'plugin_row_meta', array( 'Version 1' ), $this->plugin_file(), array(), 'all' );
		$this->assertSame( 'Version 1', $links[0] );
		$this->assertCount( 4, $links );
		foreach ( array_slice( $links, 1 ) as $link ) {
			$this->assertStringContainsString( 'target="_blank" rel="noopener noreferrer"', $link );
		}

		$hrefs = $this->row_meta();
		$this->assertSame( array( 'Documentation', 'Support', 'PRO version' ), array_keys( $hrefs ) );
		$this->assertSame( self::DOCS_URL, $hrefs['Documentation'] );
		$this->assertSame( self::SUPPORT_URL, $hrefs['Support'] );

		$pro = $hrefs['PRO version'];
		$this->assertSame( self::PRO_URL, strtok( $pro, '?' ) );
		parse_str( (string) wp_parse_url( $pro, PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				'utm_source'   => 'jp4wc',
				'utm_medium'   => 'plugin-admin',
				'utm_campaign' => 'pro',
				'utm_content'  => 'plugins-row-v1',
			),
			$query
		);
		$this->assertStringNotContainsString( (string) wp_parse_url( home_url(), PHP_URL_HOST ), $pro );
	}

	/**
	 * Cases in which the row does not link to JP4WC PRO.
	 *
	 * @return array
	 */
	public function no_pro_link_provider() {
		return array(
			'JP4WC Pro active'           => array( 'pro' ),
			'admin in English'           => array( 'english' ),
			'recommendations turned off' => array( 'hidden' ),
			'not a store manager'        => array( 'no-capability' ),
			'network admin'              => array( 'network' ),
		);
	}

	/**
	 * Without one of the conditions, the row keeps Documentation and Support only.
	 *
	 * @dataProvider no_pro_link_provider
	 *
	 * @param string $situation Which condition fails.
	 */
	public function test_no_pro_link( $situation ) {
		switch ( $situation ) {
			case 'pro':
				$this->set_pro_active( true );
				break;
			case 'english':
				update_user_meta( $this->user_id, 'locale', 'en_US' );
				break;
			case 'hidden':
				update_option( JP4WC_Recommendations::HIDE_OPTION, '1' );
				break;
			case 'no-capability':
				$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
				update_user_meta( $user_id, 'locale', 'ja' );
				wp_set_current_user( $user_id );
				$this->assertFalse( current_user_can( 'manage_woocommerce' ) );
				break;
			case 'network':
				require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
				require_once ABSPATH . 'wp-admin/includes/screen.php';
				set_current_screen( 'plugins-network' );
				$this->assertTrue( is_network_admin() );
				break;
		}

		// Compared by URL: in the network admin the labels follow the user's language.
		$this->assertSame( array( self::DOCS_URL, self::SUPPORT_URL ), array_values( $this->row_meta() ) );
	}

	/**
	 * The labels come from the bundled translation when the loaded ones lack them.
	 */
	public function test_labels_use_the_bundled_translation() {
		$locale = static function () {
			return 'ja';
		};
		add_filter( 'pre_determine_locale', $locale );
		try {
			$row     = array_keys( $this->row_meta() );
			$actions = $this->hrefs( apply_filters( 'plugin_action_links_' . $this->plugin_file(), array(), $this->plugin_file(), array(), 'all' ) );
		} finally {
			remove_filter( 'pre_determine_locale', $locale );
		}

		$this->assertSame( array( 'ドキュメント', 'サポート', 'PRO 版' ), $row );
		$this->assertSame( array( '設定' ), array_keys( $actions ) );
	}

	/**
	 * Returns the source of a function.
	 *
	 * @param string $name Function.
	 * @return string
	 */
	private function source_of( $name ) {
		$function = new ReflectionFunction( $name );
		return implode( '', array_slice( file( $function->getFileName() ), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1 ) );
	}

	/**
	 * The callbacks run while WooCommerce is inactive: they use no WooCommerce function or class.
	 *
	 * The Plugins screen lists the plugin without WooCommerce too. The tests
	 * always load WooCommerce, so the source is checked instead: calls of
	 * wc_*(), woocommerce_*(), get_woocommerce_*() and WC() (namespaced or
	 * not), and any use of a WC_* or WooCommerce class.
	 */
	public function test_row_link_callbacks_use_no_woocommerce_code() {
		$names = array( T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED );
		$uses  = array();
		foreach ( array( 'jp4wc_plugin_action_links', 'jp4wc_plugin_row_meta', 'jp4wc_plugin_row_links_pro' ) as $name ) {
			$tokens = array_values(
				array_filter(
					token_get_all( '<?php ' . $this->source_of( $name ) ),
					static function ( $token ) {
						return ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
					}
				)
			);
			foreach ( $tokens as $i => $token ) {
				if ( ! is_array( $token ) || ! in_array( $token[0], $names, true ) || ! isset( $tokens[ $i + 1 ] ) ) {
					continue;
				}
				$next  = $tokens[ $i + 1 ];
				$short = ltrim( $token[1], '\\' );
				$call  = '(' === $next && preg_match( '/^(wc_|woocommerce_|get_woocommerce_|WC$)/i', $short );
				$class = ( ( is_array( $next ) && T_DOUBLE_COLON === $next[0] ) || ( isset( $tokens[ $i - 1 ] ) && is_array( $tokens[ $i - 1 ] ) && T_NEW === $tokens[ $i - 1 ][0] ) ) && preg_match( '/^(WC_|WooCommerce)/', $short );
				if ( $call || $class ) {
					$uses[] = $name . ': ' . $token[1];
				}
			}
		}
		$this->assertSame( array(), $uses );
	}

	/**
	 * What needs WooCommerce runs only after a check that it is there.
	 *
	 * The tests always load WooCommerce, so the order is checked on the source:
	 * "Settings" links to a screen that exists only with WooCommerce, and the
	 * PRO link needs JP4WC_Recommendations, which JP4WC loads only with it.
	 */
	public function test_woocommerce_dependent_links_check_first() {
		$actions = $this->source_of( 'jp4wc_plugin_action_links' );
		$guard   = strpos( $actions, "if ( ! class_exists( 'WooCommerce', false )" );
		$this->assertNotFalse( $guard );
		$this->assertLessThan( strpos( $actions, "admin_url( 'admin.php?page=jp4wc-settings' )" ), $guard );

		$pro   = $this->source_of( 'jp4wc_plugin_row_links_pro' );
		$guard = strpos( $pro, "if ( ! class_exists( 'JP4WC_Recommendations', false )" );
		$this->assertNotFalse( $guard );
		$this->assertLessThan( strpos( $pro, 'JP4WC_Recommendations::' ), $guard );

		$row  = $this->source_of( 'jp4wc_plugin_row_meta' );
		$when = strpos( $row, 'if ( jp4wc_plugin_row_links_pro() ) {' );
		$this->assertNotFalse( $when );
		$this->assertSame( 1, substr_count( $row, 'JP4WC_Recommendations::' ) );
		$this->assertLessThan( strpos( $row, 'JP4WC_Recommendations::url(' ), $when );
	}

	/**
	 * Links that another plugin's filter broke into a non-array still get the plugin's links.
	 */
	public function test_non_array_links_are_taken_as_a_list() {
		$actions = apply_filters( 'plugin_action_links_' . $this->plugin_file(), false, $this->plugin_file(), array(), 'all' );
		$this->assertSame( array( 'Settings' ), array_keys( $this->hrefs( $actions ) ) );

		$row = apply_filters( 'plugin_row_meta', false, $this->plugin_file(), array(), 'all' );
		$this->assertSame( array( 'Documentation', 'Support', 'PRO version' ), array_keys( $this->hrefs( $row ) ) );
	}

	/**
	 * The dashboard's PHP update notice links to the article with the campaign parameters.
	 */
	public function test_php_notice_link_has_the_campaign_parameters() {
		$this->assertTrue( class_exists( 'JP4WC_Admin_PHP_Notice', false ) );

		ob_start();
		( new JP4WC_Admin_PHP_Notice() )->render();
		$html = ob_get_clean();

		$this->assertSame( 1, preg_match( '#<a href="([^"]*)" class="button button-primary"#', $html, $match ) );
		$url = html_entity_decode( $match[1] );
		$this->assertSame( 'https://wc4jp-pro.work/php-updates-unavoidable-obligation/', strtok( $url, '?' ) );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				'utm_source'   => 'jp4wc',
				'utm_medium'   => 'plugin-admin',
				'utm_campaign' => 'php-update-article',
				'utm_content'  => 'dashboard-v1',
			),
			$query
		);
	}

	/**
	 * The settings screen's script builds the General tab's link to JP4WC PRO with the campaign parameters.
	 *
	 * The E2E test admin-settings.spec.ts checks the whole link.
	 */
	public function test_built_settings_script_has_the_general_tab_campaign() {
		$script = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/build/admin/settings.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file.

		$this->assertStringContainsString( 'general-postcode-v1', $script );
		$this->assertStringContainsString( 'plugin-admin', $script );
	}
}
