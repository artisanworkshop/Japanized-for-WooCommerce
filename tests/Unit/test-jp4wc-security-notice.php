<?php
/**
 * Tests for the admin notice of the security check (issue #257).
 *
 * @package Japanized_For_WooCommerce
 */

/**
 * JP4WC_Security_Notice_Test
 */
class JP4WC_Security_Notice_Test extends WP_UnitTestCase {

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->assertTrue( class_exists( 'JP4WC_Security_Notice' ), 'The plugin loads the security notice at plugins_loaded.' );

		update_option( JP4WC_Security_Feed::SETTING, '1' );
		// Granted by hand: WooCommerce's shop_manager role is not there in every test environment (CI).
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'manage_woocommerce' );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		delete_option( JP4WC_Security_Feed::FINDINGS_OPTION );
		wp_dequeue_script( JP4WC_Security_Notice::HANDLE );
		wp_deregister_script( JP4WC_Security_Notice::HANDLE );
		wp_dequeue_style( JP4WC_Security_Notice::HANDLE );
		wp_deregister_style( JP4WC_Security_Notice::HANDLE );
		parent::tearDown();
	}

	/**
	 * One record, as the scanner stores it.
	 *
	 * @param string $suffix           Last digits of the ID.
	 * @param string $rating           Rating, or ''.
	 * @param bool   $patched          Whether a fix exists.
	 * @param array  $patched_versions Fixed versions.
	 * @param string $title            Title.
	 * @return array
	 */
	private static function record( $suffix, $rating = 'High', $patched = true, $patched_versions = array( '1.2.4' ), $title = 'Sample - Cross-Site Scripting' ) {
		$id = '00000000-0000-4000-8000-' . str_pad( $suffix, 12, '0', STR_PAD_LEFT );
		return array(
			'id'               => $id,
			'title'            => $title,
			'reference'        => 'https://www.wordfence.com/threat-intel/vulnerabilities/id/' . $id,
			'rating'           => $rating,
			'score'            => '' === $rating ? null : 7.5,
			'patched'          => $patched,
			'patched_versions' => $patched_versions,
		);
	}

	/**
	 * One affected copy.
	 *
	 * @param string $type    Type.
	 * @param string $slug    Slug.
	 * @param array  $records Records.
	 * @param string $file    Plugin file.
	 * @return array
	 */
	private static function item( $type, $slug, array $records, $file = '' ) {
		return array(
			'type'            => $type,
			'slug'            => $slug,
			'name'            => ucwords( str_replace( '-', ' ', $slug ) ),
			'version'         => '1.2.3',
			'file'            => $file,
			'vulnerabilities' => $records,
		);
	}

	/**
	 * Stores findings as the scanner does.
	 *
	 * @param array $items Affected copies.
	 * @param array $extra Values to change.
	 */
	private static function store_findings( array $items, array $extra = array() ) {
		$count = 0;
		foreach ( $items as $item ) {
			$count += count( $item['vulnerabilities'] );
		}
		update_option(
			JP4WC_Security_Feed::FINDINGS_OPTION,
			array_merge(
				array(
					'checked_at'   => time(),
					'version'      => '2026-10-20.1',
					'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'stale'        => false,
					'copyrights'   => array(
						'defiant' => array(
							'notice'      => 'Copyright 2012-2026 Defiant Inc.',
							'license'     => 'Sample license text.',
							'license_url' => 'https://www.wordfence.com/wordfence-intelligence-terms-and-conditions/',
						),
					),
					'attribution'  => 'Vulnerability data: Wordfence Intelligence',
					'count'        => $count,
					'max_severity' => JP4WC_Security_Scanner::max_rating( $items ),
					'items'        => $items,
				),
				$extra
			),
			false
		);
	}

	/**
	 * Prints the notice.
	 *
	 * @return string
	 */
	private static function render() {
		ob_start();
		JP4WC_Security_Notice::render();
		return ob_get_clean();
	}

	/**
	 * The notice is hooked to the admin screens.
	 */
	public function test_hooks_are_registered() {
		$this->assertNotFalse( has_action( 'admin_notices', array( 'JP4WC_Security_Notice', 'render' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( 'JP4WC_Security_Notice', 'enqueue' ) ) );
		$this->assertNotFalse( has_action( 'wp_ajax_' . JP4WC_Security_Notice::AJAX_ACTION, array( 'JP4WC_Security_Notice', 'ajax_dismiss' ) ) );
	}

	/**
	 * Returns the row of one kind of software, from its details tag to the end of its body.
	 *
	 * @param string $html Notice.
	 * @param string $name Name of the kind, e.g. Plugins.
	 * @return string The row, or '' when it is not there.
	 */
	private static function type_row( $html, $name ) {
		if ( 1 !== preg_match( '#<details class="jp4wc-sn-type[^"]*"><summary>(?:(?!</details>).)*?<strong>' . preg_quote( $name, '#' ) . '</strong>.*?</details>#s', $html, $match ) ) {
			return '';
		}
		return $match[0];
	}

	/**
	 * The summary, one closed row per kind of software, the records with links, and the credits (#340).
	 */
	public function test_sums_up_the_findings_by_kind_of_software() {
		self::store_findings(
			array(
				self::item( 'core', 'wordpress', array( self::record( '201', 'High', true, array( '6.4.3', '6.5.1' ) ) ) ),
				self::item(
					'plugin',
					'sample-plugin',
					array(
						self::record( '1', 'High', true, array( '1.2.4' ), 'Sample <script>alert(1)</script> XSS' ),
						self::record( '2', 'None' ),
					),
					'sample-plugin/sample-plugin.php'
				),
				self::item( 'plugin', 'other-plugin', array( self::record( '3', '', false, array() ) ) ),
				self::item( 'theme', 'sample-theme', array( self::record( '101', 'Low' ) ) ),
			)
		);

		$html = self::render();

		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'is-dismissible', $html );
		$this->assertStringNotContainsString( 'jp4wc-security-notice--critical', $html );
		$this->assertStringNotContainsString( 'Act now', $html );
		$this->assertStringContainsString( '5 known vulnerabilities found', $html );
		// A record without a rating counts as Medium and None as Low, as on the Security tab.
		$this->assertStringContainsString( '<span class="jp4wc-sn-badges"><span class="jp4wc-sn-sev is-high">High 2</span><span class="jp4wc-sn-sev is-medium">Medium 1</span><span class="jp4wc-sn-sev is-low">Low 2</span></span>', $html );
		$this->assertStringNotContainsString( 'is-critical', $html );
		$this->assertStringContainsString( '<a class="button button-primary" href="' . esc_url( JP4WC_Security_Notice::tab_url() ) . '">Open the Security tab</a>', $html );

		// One closed row per kind, in the order WordPress, plugins, themes.
		$this->assertSame( 3, substr_count( $html, '<details class="jp4wc-sn-type' ) );
		$this->assertStringNotContainsString( ' open', $html );
		$core   = self::type_row( $html, 'WordPress core' );
		$plugin = self::type_row( $html, 'Plugins' );
		$theme  = self::type_row( $html, 'Themes' );
		$this->assertNotSame( '', $core );
		$this->assertNotSame( '', $plugin );
		$this->assertNotSame( '', $theme );
		$this->assertLessThan( strpos( $html, $plugin ), strpos( $html, $core ) );
		$this->assertLessThan( strpos( $html, $theme ), strpos( $html, $plugin ) );

		$this->assertStringContainsString( '<summary><span class="jp4wc-sn-sev is-high">High</span><strong>WordPress core</strong><span class="jp4wc-sn-meta">1.2.3 &middot; 1 vulnerability</span></summary>', $core );
		$this->assertStringContainsString( '<summary><span class="jp4wc-sn-sev is-high">High</span><strong>Plugins</strong><span class="jp4wc-sn-meta">2 items &middot; 3 vulnerabilities &middot; <span class="jp4wc-sn-nofix">No fix: 1</span></span></summary>', $plugin );
		$this->assertStringContainsString( '<summary><span class="jp4wc-sn-sev is-low">Low</span><strong>Themes</strong><span class="jp4wc-sn-meta">1 item &middot; 1 vulnerability</span></summary>', $theme );

		// Inside a row: the copies, not linked, and each record with its severity and a link to it.
		$this->assertStringContainsString( '<h4>Sample Plugin 1.2.3</h4>', $plugin );
		$this->assertStringContainsString( '<h4>Other Plugin 1.2.3</h4>', $plugin );
		$this->assertStringContainsString( 'Sample &lt;script&gt;alert(1)&lt;/script&gt; XSS', $plugin );
		$this->assertStringNotContainsString( '<script>alert(1)', $html );
		$this->assertStringContainsString( '<li><span class="jp4wc-sn-sev is-high">High</span><span><a href="https://www.wordfence.com/threat-intel/vulnerabilities/id/00000000-0000-4000-8000-000000000001" target="_blank" rel="noopener noreferrer">', $plugin );
		$this->assertStringContainsString( '<li><span class="jp4wc-sn-sev is-medium">Medium</span><span><a href="https://www.wordfence.com/threat-intel/vulnerabilities/id/00000000-0000-4000-8000-000000000003" target="_blank" rel="noopener noreferrer">Sample - Cross-Site Scripting</a> <span class="jp4wc-sn-nofix">No fix</span></span></li>', $plugin );
		$this->assertSame( 5, substr_count( $html, 'target="_blank" rel="noopener noreferrer">Sample' ) );
		// The Security tab is the only place the notice links to in this plugin's admin (#259).
		$this->assertSame( 1, substr_count( $html, esc_url( JP4WC_Security_Notice::tab_url() ) ) );
		$this->assertStringNotContainsString( 'plugins.php', $html );

		$this->assertStringContainsString( 'Vulnerability data: Wordfence Intelligence', $html );
		$this->assertStringContainsString( '<summary>Copyright 2012-2026 Defiant Inc.</summary>', $html );
		$this->assertStringContainsString( 'Sample license text.', $html );
		$this->assertStringContainsString( 'href="https://www.wordfence.com/wordfence-intelligence-terms-and-conditions/"', $html );
		$this->assertStringNotContainsString( 'has not been updated', $html );
	}

	/**
	 * The edition of a copy follows its name, as text; copies without one,
	 * findings saved before 3.4.2 and a label that is not text show none (#395).
	 */
	public function test_shows_the_edition_of_a_copy() {
		$labeled                  = self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) );
		$labeled['edition']       = 'vendor';
		$labeled['edition_label'] = 'Sample (vendor / <b>Pro</b>)';
		$unknown                  = self::item( 'plugin', 'unknown-edition', array( self::record( '2' ) ) );
		$unknown['edition']       = '';
		$unknown['edition_label'] = '';
		$broken                   = self::item( 'plugin', 'broken-label', array( self::record( '3' ) ) );
		$broken['edition_label']  = array( 'Pro' );
		self::store_findings( array( $labeled, $unknown, $broken, self::item( 'plugin', 'saved-by-3-4-1', array( self::record( '4' ) ) ) ) );

		$plugin = self::type_row( self::render(), 'Plugins' );

		$this->assertStringContainsString( '<h4>Sample Plugin 1.2.3 <span class="jp4wc-sn-edition">Edition: Sample (vendor / &lt;b&gt;Pro&lt;/b&gt;)</span></h4>', $plugin );
		$this->assertStringContainsString( '<h4>Unknown Edition 1.2.3</h4>', $plugin );
		$this->assertStringContainsString( '<h4>Broken Label 1.2.3</h4>', $plugin );
		$this->assertStringContainsString( '<h4>Saved By 3 4 1 1.2.3</h4>', $plugin );
		$this->assertSame( 1, substr_count( $plugin, 'jp4wc-sn-edition' ) );
	}

	/**
	 * The edition is shown in Japanese from the bundled translation (#395).
	 */
	public function test_edition_uses_the_bundled_translation() {
		$labeled                  = self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) );
		$labeled['edition_label'] = 'Sample Pro';
		self::store_findings( array( $labeled ) );
		$japanese = static function () {
			return 'ja';
		};
		add_filter( 'pre_determine_locale', $japanese );
		try {
			$html = self::render();
		} finally {
			remove_filter( 'pre_determine_locale', $japanese );
		}

		$this->assertStringContainsString( '<span class="jp4wc-sn-edition">エディション: Sample Pro</span>', $html );
	}

	/**
	 * A closed notice stays closed when only the edition is added: it shows no new finding (#395).
	 */
	public function test_edition_does_not_change_the_fingerprint() {
		$items   = array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) );
		$labeled = $items;

		$labeled[0]['edition']       = 'vendor';
		$labeled[0]['edition_label'] = 'Sample Pro';

		$this->assertSame( JP4WC_Security_Notice::fingerprint( $items, false ), JP4WC_Security_Notice::fingerprint( $labeled, false ) );
	}

	/**
	 * A Critical record adds the "Act now" label and marks its row (#340).
	 */
	public function test_critical_findings_ask_to_act_now() {
		self::store_findings(
			array(
				self::item( 'core', 'wordpress', array( self::record( '201', 'Critical' ), self::record( '202', 'Medium' ) ) ),
				self::item( 'plugin', 'sample-plugin', array( self::record( '1', 'High', false, array() ) ) ),
			)
		);

		$html = self::render();

		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( ' jp4wc-security-notice--critical"', $html );
		$this->assertMatchesRegularExpression( '#<span class="jp4wc-sn-act"><svg [^>]*aria-hidden="true"[^>]*>.*?</svg>Act now</span><strong>Japanized for WooCommerce security check</strong>#s', $html );
		$this->assertStringContainsString( '<span class="jp4wc-sn-sev is-critical">Critical 1</span>', $html );
		$this->assertStringContainsString( '<details class="jp4wc-sn-type is-critical"><summary><span class="jp4wc-sn-sev is-critical">Critical</span><strong>WordPress core</strong><span class="jp4wc-sn-meta">1.2.3 &middot; 2 vulnerabilities</span></summary>', $html );
		$this->assertStringContainsString( '<details class="jp4wc-sn-type"><summary><span class="jp4wc-sn-sev is-high">High</span><strong>Plugins</strong><span class="jp4wc-sn-meta">1 item &middot; 1 vulnerability &middot; <span class="jp4wc-sn-nofix">No fix: 1</span></span></summary>', $html );
		$this->assertStringNotContainsString( ' open', $html, 'The rows stay closed.' );
	}

	/**
	 * WordPress core says "No fix" without a count.
	 */
	public function test_core_without_a_fix() {
		self::store_findings( array( self::item( 'core', 'wordpress', array( self::record( '201', 'Medium', false, array() ) ) ) ) );

		$this->assertStringContainsString( '<span class="jp4wc-sn-meta">1.2.3 &middot; 1 vulnerability &middot; <span class="jp4wc-sn-nofix">No fix</span></span>', self::render() );
	}

	/**
	 * A row lists its records in the severities it shows: a record without CVSS
	 * shows as Medium, so it comes before Low records and inside the cut (R1-1).
	 */
	public function test_unrated_records_come_before_low_ones() {
		$low = array();
		for ( $i = 1; $i <= JP4WC_Security_Notice::MAX_RECORDS; $i++ ) {
			$low[] = self::record( (string) $i, 'Low' );
		}
		// The scanner's order: by rating, with no rating after None.
		self::store_findings(
			array(
				self::item( 'plugin', 'low-plugin', $low ),
				self::item( 'plugin', 'unrated-plugin', array( self::record( '50', 'None' ), self::record( '51', '' ) ) ),
			)
		);

		$row = self::type_row( self::render(), 'Plugins' );

		$this->assertStringContainsString( '<summary><span class="jp4wc-sn-sev is-medium">Medium</span><strong>Plugins</strong>', $row );
		$this->assertLessThan( strpos( $row, '<h4>Low Plugin 1.2.3</h4>' ), strpos( $row, '<h4>Unrated Plugin 1.2.3</h4>' ) );
		$this->assertLessThan( strpos( $row, '00000000-0000-4000-8000-000000000050' ), strpos( $row, '00000000-0000-4000-8000-000000000051' ), 'The unrated record comes before the None one.' );
		$this->assertStringContainsString( 'and 2 more', $row, 'The Low records are the ones cut.' );
	}

	/**
	 * "No fix" counts copies, not records.
	 */
	public function test_no_fix_counts_copies() {
		self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1', 'High', false, array() ), self::record( '2', 'High', false, array() ) ) ) ) );

		$this->assertStringContainsString( '1 item &middot; 2 vulnerabilities &middot; <span class="jp4wc-sn-nofix">No fix: 1</span>', self::render() );
	}

	/**
	 * Counting by severity, as the Security tab does.
	 */
	public function test_severity_counts() {
		$items = array(
			self::item( 'plugin', 'a', array( self::record( '1', 'Critical' ), self::record( '2', 'High' ), self::record( '3', '' ) ) ),
			self::item( 'theme', 'b', array( self::record( '4', 'Medium' ), self::record( '5', 'Low' ), self::record( '6', 'None' ) ) ),
		);

		$this->assertSame(
			array(
				'critical' => 1,
				'high'     => 1,
				'medium'   => 2,
				'low'      => 2,
			),
			JP4WC_Security_Notice::severity_counts( $items )
		);
		$this->assertSame( 'medium', JP4WC_Security_Notice::severity_key( 'Unknown' ) );
	}

	/**
	 * Without a High or Critical record, the notice is a warning.
	 */
	public function test_medium_findings_are_a_warning() {
		self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1', 'Medium' ), self::record( '2', '' ) ) ) ) );

		$html = self::render();

		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringNotContainsString( 'notice-error', $html );
		$this->assertStringNotContainsString( 'Act now', $html );
	}

	/**
	 * Findings on out-of-date data say so under the summary.
	 */
	public function test_stale_data_with_findings() {
		self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1', 'Medium' ) ) ) ), array( 'stale' => true ) );

		$html = self::render();

		$this->assertStringContainsString( '1 known vulnerability found', $html );
		$this->assertStringContainsString( '<p class="jp4wc-sn-note">The vulnerability data has not been updated for a while', $html );
		$this->assertStringContainsString( '<strong>Plugins</strong>', $html );
	}

	/**
	 * Out-of-date data is shown even when nothing was found.
	 */
	public function test_stale_data_is_shown_without_findings() {
		self::store_findings( array(), array( 'stale' => true ) );

		$html = self::render();

		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'The vulnerability data has not been updated for a while', $html );
		$this->assertStringNotContainsString( 'known vulnerabilit', $html );
		$this->assertStringNotContainsString( 'jp4wc-sn-types', $html );
		// No record is shown, so neither are its credits (#340).
		$this->assertStringNotContainsString( 'Wordfence', $html );
		$this->assertStringContainsString( 'Open the Security tab</a>', $html );
	}

	/**
	 * Without data, a notice says so once the syncs have failed for days (G2-1).
	 */
	public function test_unavailable_data_is_shown() {
		delete_option( JP4WC_Security_Feed::FINDINGS_OPTION );
		update_option( JP4WC_Security_Feed::STATE_OPTION, array( 'failing_since' => time() - DAY_IN_SECONDS ), false );
		try {
			$this->assertSame( '', self::render(), 'Not after one day.' );

			update_option( JP4WC_Security_Feed::STATE_OPTION, array( 'failing_since' => time() - 4 * DAY_IN_SECONDS ), false );
			$html = self::render();

			$this->assertStringContainsString( 'notice-warning', $html );
			$this->assertStringContainsString( 'The vulnerability data could not be downloaded', $html );
			$this->assertStringContainsString( 'can connect to wc.artws.info', $html );
			$this->assertStringContainsString( 'turn off &quot;Security check&quot; on the Security tab.', $html, 'The toggle as the Security tab names it (#316).' );
			$this->assertStringContainsString( '<a class="button button-primary" href="' . esc_url( JP4WC_Security_Notice::tab_url() ) . '">Open the Security tab</a>', $html );
			$this->assertStringNotContainsString( 'jp4wc-security-credits', $html );

			update_user_meta( get_current_user_id(), JP4WC_Security_Notice::DISMISSED_META, JP4WC_Security_Notice::get_view()['fingerprint'] );
			$this->assertSame( '', self::render(), 'It can be closed.' );
		} finally {
			delete_option( JP4WC_Security_Feed::STATE_OPTION );
		}
	}

	/**
	 * Data generated more than three days ago counts as out of date.
	 */
	public function test_old_data_is_shown_as_stale() {
		self::store_findings( array(), array( 'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 4 * DAY_IN_SECONDS ) ) );

		$this->assertStringContainsString( 'has not been updated for a while', self::render() );
	}

	/**
	 * Cases with no notice.
	 *
	 * @return array<string, array{callable}>
	 */
	public function hidden_provider() {
		return array(
			'nothing found, fresh data' => array(
				static function () {
					self::store_findings( array() );
				},
			),
			'no match yet'              => array(
				static function () {
					delete_option( JP4WC_Security_Feed::FINDINGS_OPTION );
				},
			),
			'check turned off'          => array(
				static function () {
					self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) ) );
					add_filter( 'pre_option_' . JP4WC_Security_Feed::SETTING, '__return_empty_string' );
				},
			),
			'user cannot manage'        => array(
				static function () {
					self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) ) );
					wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
				},
			),
		);
	}

	/**
	 * No notice and no script in these cases.
	 *
	 * @dataProvider hidden_provider
	 *
	 * @param callable $arrange Sets up the case.
	 */
	public function test_no_notice( $arrange ) {
		$arrange();
		try {
			$this->assertSame( '', self::render() );
			JP4WC_Security_Notice::enqueue();
			$this->assertFalse( wp_script_is( JP4WC_Security_Notice::HANDLE, 'enqueued' ) );
		} finally {
			remove_filter( 'pre_option_' . JP4WC_Security_Feed::SETTING, '__return_empty_string' );
		}
	}

	/**
	 * The script that remembers a closed notice is added with the notice.
	 */
	public function test_enqueue_adds_the_script_with_the_notice() {
		self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) ) );

		JP4WC_Security_Notice::enqueue();

		$this->assertTrue( wp_script_is( JP4WC_Security_Notice::HANDLE, 'enqueued' ) );
		$script = implode( "\n", wp_scripts()->get_data( JP4WC_Security_Notice::HANDLE, 'after' ) );
		$this->assertStringContainsString( '.jp4wc-security-notice .notice-dismiss', $script );
		$this->assertStringContainsString( 'data-fingerprint', $script );

		// The credits go with the records: hidden only while every row is closed, and only where :has() works (R1-3).
		$this->assertTrue( wp_style_is( JP4WC_Security_Notice::HANDLE, 'enqueued' ) );
		$style = implode( "\n", wp_styles()->get_data( JP4WC_Security_Notice::HANDLE, 'after' ) );
		$this->assertStringContainsString( '@supports selector(:has(a)){.jp4wc-security-notice:not(:has(.jp4wc-sn-type[open])) .jp4wc-security-credits{display:none}}', $style );
		$this->assertSame( 1, substr_count( $style, '.jp4wc-security-credits{' ), 'No other rule hides the credits.' );
	}

	/**
	 * A long list is cut, and the rest is counted.
	 */
	public function test_long_list_is_cut() {
		$records = array();
		for ( $i = 1; $i <= JP4WC_Security_Notice::MAX_RECORDS + 5; $i++ ) {
			$records[] = self::record( (string) $i, 'Low' );
		}
		self::store_findings( array( self::item( 'plugin', 'sample-plugin', $records ) ) );

		$html = self::render();

		$this->assertSame( JP4WC_Security_Notice::MAX_RECORDS, substr_count( $html, 'target="_blank" rel="noopener noreferrer">Sample' ) );
		$this->assertStringContainsString( 'and 5 more', $html );
		$this->assertStringContainsString( '1 item &middot; 25 vulnerabilities', $html, 'The row counts every record.' );
	}

	/**
	 * Each kind of software lists up to MAX_RECORDS records of its own.
	 */
	public function test_each_kind_is_cut_on_its_own() {
		$records = array();
		for ( $i = 1; $i <= JP4WC_Security_Notice::MAX_RECORDS + 2; $i++ ) {
			$records[] = self::record( (string) $i, 'Low' );
		}
		self::store_findings(
			array(
				self::item( 'plugin', 'sample-plugin', $records ),
				self::item( 'theme', 'sample-theme', array( self::record( '101', 'Low' ) ) ),
			)
		);

		$html = self::render();

		$this->assertStringContainsString( 'and 2 more', self::type_row( $html, 'Plugins' ) );
		$this->assertStringContainsString( '00000000-0000-4000-8000-000000000101', self::type_row( $html, 'Themes' ) );
	}

	/**
	 * A closed notice stays closed until the findings change.
	 */
	public function test_closed_notice_comes_back_when_the_findings_change() {
		$items = array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) );
		self::store_findings( $items );
		$view = JP4WC_Security_Notice::get_view();
		$this->assertNotNull( $view );
		$this->assertStringContainsString( 'data-fingerprint="' . $view['fingerprint'] . '"', self::render() );

		update_user_meta( get_current_user_id(), JP4WC_Security_Notice::DISMISSED_META, $view['fingerprint'] );
		$this->assertSame( '', self::render() );

		// The same findings, matched again later.
		self::store_findings( $items, array( 'checked_at' => time() + 60 ) );
		$this->assertSame( '', self::render() );

		$items[0]['vulnerabilities'][] = self::record( '2' );
		self::store_findings( $items );
		$this->assertStringContainsString( 'notice-error', self::render(), 'A new record shows the notice again.' );

		self::store_findings( array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) ), array( 'stale' => true ) );
		$this->assertStringContainsString( 'has not been updated', self::render(), 'Data going out of date shows the notice again.' );
	}

	/**
	 * What a record shows: a change to any of it shows a closed notice again (G1-4).
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public function shown_field_provider() {
		return array(
			'severity'       => array( 'rating', 'Critical' ),
			'fix available'  => array( 'patched_versions', array( '1.2.4', '1.3.0' ) ),
			'no fix anymore' => array( 'patched', false ),
			'title'          => array( 'title', 'Sample <= 1.2.4 - Cross-Site Scripting' ),
		);
	}

	/**
	 * A closed notice comes back when a record it showed changes.
	 *
	 * @dataProvider shown_field_provider
	 *
	 * @param string $field Record field.
	 * @param mixed  $value New value.
	 */
	public function test_closed_notice_comes_back_when_a_record_changes( $field, $value ) {
		$items = array( self::item( 'plugin', 'sample-plugin', array( self::record( '1' ) ) ) );
		self::store_findings( $items );
		update_user_meta( get_current_user_id(), JP4WC_Security_Notice::DISMISSED_META, JP4WC_Security_Notice::get_view()['fingerprint'] );
		$this->assertSame( '', self::render() );

		$items[0]['vulnerabilities'][0][ $field ] = $value;
		self::store_findings( $items );

		$this->assertStringContainsString( 'jp4wc-security-notice', self::render() );
	}
}
