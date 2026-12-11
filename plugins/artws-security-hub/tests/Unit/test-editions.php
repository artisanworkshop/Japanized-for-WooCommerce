<?php
/**
 * Tests for Artws_Sec_Editions: ranges rewritten for software whose editions share a slug (issue #395).
 *
 * The UpdraftPlus records are built from the ranges Wordfence published
 * (feed of 2026-12-07 and of 2026-12-08), with made-up IDs.
 *
 * @package Artws_Security_Hub
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- Test reads local fixture files directly.

/**
 * Artws_Sec_Editions_Test
 */
class Artws_Sec_Editions_Test extends Artws_Sec_Scan_Test_Case {

	/**
	 * A scan token that fits the contract.
	 */
	const SCAN_TOKEN = 'scn_AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

	/**
	 * Builds a V3 range.
	 *
	 * @param string $from           from_version.
	 * @param string $to             to_version.
	 * @param bool   $to_inclusive   to_inclusive.
	 * @param bool   $from_inclusive from_inclusive.
	 * @return array
	 */
	private static function range( $from, $to, $to_inclusive = true, $from_inclusive = true ) {
		return array(
			'from_version'   => $from,
			'from_inclusive' => $from_inclusive,
			'to_version'     => $to,
			'to_inclusive'   => $to_inclusive,
		);
	}

	/**
	 * Builds a V3 software entry of UpdraftPlus (or another slug).
	 *
	 * @param array    $ranges  V3 ranges.
	 * @param string[] $patched Patched versions.
	 * @param string   $slug    Slug.
	 * @param string   $name    V3 name.
	 * @return array
	 */
	private static function software_entry( array $ranges, array $patched, $slug = 'updraftplus', $name = 'UpdraftPlus' ) {
		$keyed = array();
		foreach ( $ranges as $range ) {
			$keyed[ $range['from_version'] . ' - ' . $range['to_version'] ] = $range;
		}
		return self::v3_software(
			'plugin',
			$slug,
			array(
				'name'              => $name,
				'affected_versions' => $keyed,
				'patched'           => array() !== $patched,
				'patched_versions'  => $patched,
			)
		);
	}

	/**
	 * The V3 UpdraftPlus records of both feeds, by name.
	 *
	 * @return array<string, array> Name => V3 record.
	 */
	private static function updraftplus_records() {
		$wporg_five = self::software_entry( array( self::range( '*', '1.26.14' ) ), array( '1.26.16' ), 'updraftplus', 'UpdraftPlus: WP Backup & Migration Plugin' );
		return array(
			// One of the five records the report was about, as the feed of 2026-12-07 had it.
			'five-1207' => self::v3_record( 1, array( $wporg_five, self::software_entry( array( self::range( '2.0.0', '2.26.16.25' ) ), array( '2.26.16.26' ), 'updraftplus', 'UpdraftPlus Premium' ) ) ),
			// The same record after Wordfence corrected it (feed of 2026-12-08).
			'five-1208' => self::v3_record( 2, array( $wporg_five, self::software_entry( array( self::range( '2.0.0', '2.26.15.0' ) ), array( '2.26.16.0' ), 'updraftplus', 'UpdraftPlus Premium' ) ) ),
			// 9baaa0d8: an exclusive upper bound below the patched release.
			'9baaa0d8'  => self::v3_record( 3, array( $wporg_five, self::software_entry( array( self::range( '2.0', '2.26.15.0', false ) ), array( '2.26.16.0' ) ) ) ),
			// b7c6aefb as it was: one entry with both editions' ranges.
			'b7c6aefb'  => self::v3_record( 4, array( self::software_entry( array( self::range( '*', '1.26.15' ), self::range( '2.0.0', '2.26.15' ) ), array( '1.26.16', '2.26.16.0' ) ) ) ),
			// 66944a3c: both editions in one entry, the 2.x bound exclusive at the patch.
			'66944a3c'  => self::v3_record( 5, array( self::software_entry( array( self::range( '1.23.8', '1.26.7' ), self::range( '2.26', '2.26.8.26', false ) ), array( '1.26.8', '2.26.8.26' ) ) ) ),
			// e901c2a0: the patch is a release of three numbers.
			'e901c2a0'  => self::v3_record( 6, array( self::software_entry( array( self::range( '*', '1.26.4' ) ), array( '1.26.5' ) ), self::software_entry( array( self::range( '2.0', '2.26.5', false ) ), array( '2.26.5' ) ) ) ),
		);
	}

	/**
	 * Converts a V3 record and rewrites it for the editions.
	 *
	 * @param array $record V3 record.
	 * @return array Result of Artws_Sec_Editions::normalize().
	 */
	private static function normalize_v3( array $record ) {
		$converted = Artws_Sec_Feed_Converter::convert( $record );
		return Artws_Sec_Editions::normalize( $converted['records'], $converted['names'] );
	}

	/**
	 * Whether any of the records affects a version.
	 *
	 * @param array  $records Feed records.
	 * @param string $version Installed version.
	 * @return bool
	 */
	private static function affects( array $records, $version ) {
		foreach ( $records as $record ) {
			if ( Artws_Sec_Vuln_Index::is_affected( $version, $record['affected_versions'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Replaces the registry for one test.
	 *
	 * @param array $registry Registry.
	 */
	private static function use_registry( array $registry ) {
		add_filter(
			'artws_sec_editions',
			static function () use ( $registry ) {
				return $registry;
			}
		);
	}

	/**
	 * The shipped registry is well formed.
	 */
	public function test_registry_is_well_formed() {
		$this->assertNotSame( array(), Artws_Sec_Editions::REGISTRY );
		foreach ( Artws_Sec_Editions::REGISTRY as $key => $editions ) {
			$parts = explode( '/', $key, 2 );
			$this->assertCount( 2, $parts, $key );
			$this->assertContains( $parts[0], Artws_Sec_Record_Validator::TYPES, $key );
			$this->assertTrue( Artws_Sec_Record_Validator::is_slug( $parts[1] ), $key );
			$this->assertTrue( Artws_Sec_Editions::is_valid( $editions ), $key );
			$this->assertGreaterThanOrEqual( 2, count( $editions ), $key );
			foreach ( $editions as $edition ) {
				$this->assertIsString( $edition['label'] ?? null, $key );
			}
		}
		$this->assertSame( array( 'wporg', 'vendor' ), array_keys( Artws_Sec_Editions::editions_for( 'plugin', 'updraftplus' ) ) );
	}

	/**
	 * Registries that cannot be used.
	 *
	 * @return array<string, array{mixed}>
	 */
	public function invalid_editions_provider() {
		return array(
			'not an array'            => array( 'wporg' ),
			'empty'                   => array( array() ),
			'bad key'                 => array( array( 'Pro' => array( 'major' => array( 1 ) ) ) ),
			'shared major'            => array(
				array(
					'a' => array( 'major' => array( 1 ) ),
					'b' => array( 'major' => array( 1 ) ),
				),
			),
			'interleaved spans'       => array(
				array(
					'a' => array( 'major' => array( 1, 3 ) ),
					'b' => array( 'major' => array( 2 ) ),
				),
			),
			'major not an integer'    => array( array( 'a' => array( 'major' => array( '1' ) ) ) ),
			'release_parts 0'         => array(
				array(
					'a' => array(
						'major'         => array( 1 ),
						'release_parts' => 0,
					),
				),
			),
			'nothing picks it'        => array( array( 'a' => array( 'label' => 'A' ) ) ),
			'names not a list'        => array( array( 'a' => array( 'names' => array( 'x' => 'A' ) ) ) ),
			'empty name'              => array( array( 'a' => array( 'names' => array( '' ) ) ) ),
			'label not a string'      => array(
				array(
					'a' => array(
						'major' => array( 1 ),
						'label' => 1,
					),
				),
			),
			'edition not an array'    => array( array( 'a' => 1 ) ),
			'numeric key of an array' => array( array( array( 'major' => array( 1 ) ) ) ),
		);
	}

	/**
	 * A malformed registry entry is not used.
	 *
	 * @dataProvider invalid_editions_provider
	 *
	 * @param mixed $editions Editions of one software.
	 */
	public function test_invalid_editions_are_not_used( $editions ) {
		$this->assertFalse( Artws_Sec_Editions::is_valid( $editions ) );

		self::use_registry( array( 'plugin/updraftplus' => $editions ) );
		$this->assertNull( Artws_Sec_Editions::editions_for( 'plugin', 'updraftplus' ) );

		$record = self::updraftplus_records()['five-1207'];
		$result = self::normalize_v3( $record );
		$this->assertSame( Artws_Sec_Feed_Converter::convert( $record )['records'], $result['records'] );
		$this->assertSame( 0, $result['normalized'] );
	}

	/**
	 * Installed versions and whether each record affects them, after the rewrite.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public function updraftplus_provider() {
		$rows = array();
		foreach ( array( 'five-1207', 'five-1208' ) as $name ) {
			// The report: fixed builds without add-ons and with all of them.
			$rows[ "$name fixed, no add-ons" ]  = array( $name, '2.26.16.0', false );
			$rows[ "$name fixed, 26 add-ons" ]  = array( $name, '2.26.16.26', false );
			$rows[ "$name fixed, three parts" ] = array( $name, '2.26.16', false );
			// Missed by the corrected values: every build of 2.26.15.
			$rows[ "$name vulnerable, no add-ons" ] = array( $name, '2.26.15.0', true );
			$rows[ "$name vulnerable, 26 add-ons" ] = array( $name, '2.26.15.26', true );
			$rows[ "$name first premium release" ]  = array( $name, '2.0.0.0', true );
			$rows[ "$name wporg vulnerable" ]       = array( $name, '1.26.14', true );
			$rows[ "$name wporg fixed" ]            = array( $name, '1.26.16', false );
		}
		return $rows + array(
			'9baaa0d8 26 add-ons'            => array( '9baaa0d8', '2.26.15.26', true ),
			'9baaa0d8 no add-ons'            => array( '9baaa0d8', '2.26.15.0', true ),
			'9baaa0d8 fixed'                 => array( '9baaa0d8', '2.26.16.0', false ),
			'b7c6aefb premium vulnerable'    => array( 'b7c6aefb', '2.26.15.26', true ),
			'b7c6aefb premium, no add-ons'   => array( 'b7c6aefb', '2.26.15.0', true ),
			'b7c6aefb premium fixed'         => array( 'b7c6aefb', '2.26.16.0', false ),
			'b7c6aefb wporg vulnerable'      => array( 'b7c6aefb', '1.26.15', true ),
			'b7c6aefb wporg fixed'           => array( 'b7c6aefb', '1.26.16', false ),
			'66944a3c fixed, no add-ons'     => array( '66944a3c', '2.26.8.0', false ),
			'66944a3c vulnerable, 26'        => array( '66944a3c', '2.26.7.26', true ),
			'66944a3c from 2.26'             => array( '66944a3c', '2.26.0.0', true ),
			'66944a3c before 2.26'           => array( '66944a3c', '2.25.9.26', false ),
			'66944a3c wporg vulnerable'      => array( '66944a3c', '1.26.7', true ),
			'66944a3c wporg fixed'           => array( '66944a3c', '1.26.8', false ),
			'e901c2a0 fixed, no add-ons'     => array( 'e901c2a0', '2.26.5.0', false ),
			'e901c2a0 vulnerable'            => array( 'e901c2a0', '2.26.4.26', true ),
			'e901c2a0 wporg does not get 2x' => array( 'e901c2a0', '1.26.5', false ),
		);
	}

	/**
	 * The rewritten ranges give the right answer for each build (acceptance criteria of #395).
	 *
	 * Checked with the server's matcher and with the client's, which every
	 * released JP4WC uses unchanged.
	 *
	 * @dataProvider updraftplus_provider
	 *
	 * @param string $name     Record of updraftplus_records().
	 * @param string $version  Installed version.
	 * @param bool   $affected Expected result.
	 */
	public function test_updraftplus_builds( $name, $version, $affected ) {
		require_once dirname( ARTWS_SEC_CONTRACT_DIR, 3 ) . '/includes/class-jp4wc-security-scanner.php';
		$this->assertTrue( class_exists( 'JP4WC_Security_Scanner', false ) );

		$result = self::normalize_v3( self::updraftplus_records()[ $name ] );

		$this->assertSame( array(), $result['left_as_is'] );
		$this->assertSame( $affected, self::affects( $result['records'], $version ) );
		$client = false;
		foreach ( $result['records'] as $record ) {
			$client = $client || JP4WC_Security_Scanner::is_affected( $version, $record['affected_versions'] );
		}
		$this->assertSame( $affected, $client );
	}

	/**
	 * Without the registry, the records give the answers of the report: the reason for the rewrite.
	 */
	public function test_without_the_registry_the_builds_are_misread() {
		self::use_registry( array() );
		$records = self::updraftplus_records();

		$this->assertTrue( self::affects( self::normalize_v3( $records['five-1207'] )['records'], '2.26.16.0' ) );
		$this->assertFalse( self::affects( self::normalize_v3( $records['five-1208'] )['records'], '2.26.15.26' ) );
		$this->assertFalse( self::affects( self::normalize_v3( $records['9baaa0d8'] )['records'], '2.26.15.26' ) );
		$this->assertTrue( self::affects( self::normalize_v3( $records['66944a3c'] )['records'], '2.26.8.0' ) );
	}

	/**
	 * One entry with both editions becomes a record per edition, each with its own patched versions.
	 */
	public function test_an_entry_with_both_editions_is_split() {
		$result = self::normalize_v3( self::updraftplus_records()['66944a3c'] );

		$this->assertSame( 1, $result['normalized'] );
		$this->assertCount( 2, $result['records'] );
		list( $wporg, $vendor ) = $result['records'];

		$this->assertSame(
			array(
				'type'    => 'plugin',
				'slug'    => 'updraftplus',
				'edition' => 'wporg',
			),
			$wporg['software']
		);
		$this->assertSame( array( self::range( '1.23.8', '1.26.7' ) ), $wporg['affected_versions'] );
		$this->assertSame( array( '1.26.8' ), $wporg['patched_versions'] );
		$this->assertTrue( $wporg['patched'] );

		$this->assertSame( 'vendor', $vendor['software']['edition'] );
		$this->assertSame( array( self::range( '2.26.0', '2.26.8', false ) ), $vendor['affected_versions'] );
		$this->assertSame( array( '2.26.8' ), $vendor['patched_versions'] );
		$this->assertTrue( $vendor['patched'] );

		// Everything else is Wordfence's.
		foreach ( array( 'id', 'title', 'remediation', 'cvss', 'published', 'reference' ) as $key ) {
			$this->assertSame( $wporg[ $key ], $vendor[ $key ], $key );
		}
		$this->assertSame( 'Generated record 5', $vendor['title'] );
	}

	/**
	 * The rewritten records of the report: the 2.x upper bound becomes the patched release.
	 */
	public function test_rewritten_premium_range() {
		foreach ( array( 'five-1207', 'five-1208', '9baaa0d8' ) as $name ) {
			$records = self::normalize_v3( self::updraftplus_records()[ $name ] )['records'];
			$this->assertCount( 2, $records, $name );
			$this->assertSame( array( self::range( '*', '1.26.14' ) ), $records[0]['affected_versions'], $name );
			$this->assertSame( array( '1.26.16' ), $records[0]['patched_versions'], $name );
			$this->assertSame( array( self::range( '2.0.0', '2.26.16', false ) ), $records[1]['affected_versions'], $name );
			$this->assertSame( array( '2.26.16' ), $records[1]['patched_versions'], $name );
		}
	}

	/**
	 * Without a patch, the upper bound takes in every build of its release.
	 */
	public function test_unpatched_premium_range_covers_its_release() {
		$record  = self::v3_record( 7, array( self::software_entry( array( self::range( '2.0', '2.26.15.3' ) ), array() ) ) );
		$records = self::normalize_v3( $record )['records'];

		$this->assertSame( array( self::range( '2.0.0', '2.26.16', false ) ), $records[0]['affected_versions'] );
		$this->assertFalse( $records[0]['patched'] );
		$this->assertSame( array(), $records[0]['patched_versions'] );
		$this->assertTrue( self::affects( $records, '2.26.15.26' ) );
		$this->assertFalse( self::affects( $records, '2.26.16.0' ) );
	}

	/**
	 * Open bounds are closed at the edition's span; the lowest span keeps an open lower bound.
	 */
	public function test_open_bounds_stop_at_the_span() {
		$record  = self::v3_record(
			8,
			array(
				self::software_entry( array( self::range( '1.0', '*' ) ), array(), 'updraftplus', 'UpdraftPlus' ),
				self::software_entry( array( self::range( '*', '2.26.3' ) ), array( '2.26.4' ), 'updraftplus', 'UpdraftPlus Premium' ),
			)
		);
		$records = self::normalize_v3( $record )['records'];

		$this->assertSame( array( self::range( '1.0', '2', false ) ), $records[0]['affected_versions'] );
		$this->assertSame( array( self::range( '2', '2.26.4', false ) ), $records[1]['affected_versions'] );
		$this->assertTrue( self::affects( $records, '1.99.0' ) );
		$this->assertTrue( self::affects( $records, '2.26.3.26' ) );
		$this->assertFalse( self::affects( $records, '2.26.4.0' ) );
	}

	/**
	 * A patched version of the other edition stays out; one that leaves an edition without a patch makes it unpatched.
	 */
	public function test_patched_versions_of_the_other_edition_are_dropped() {
		$record  = self::v3_record( 9, array( self::software_entry( array( self::range( '*', '1.26.14' ), self::range( '2.0.0', '2.26.15.0' ) ), array( '1.26.16' ) ) ) );
		$records = self::normalize_v3( $record )['records'];

		$this->assertSame( array( '1.26.16' ), $records[0]['patched_versions'] );
		$this->assertTrue( $records[0]['patched'] );
		$this->assertSame( array(), $records[1]['patched_versions'] );
		$this->assertFalse( $records[1]['patched'] );
		$this->assertSame( array( self::range( '2.0.0', '2.26.16', false ) ), $records[1]['affected_versions'] );
	}

	/**
	 * Records of one edition under the same slug in one V3 record are merged.
	 */
	public function test_entries_of_one_edition_are_merged() {
		$record = self::v3_record(
			10,
			array(
				self::software_entry( array( self::range( '*', '1.9.5' ) ), array( '1.9.6' ) ),
				self::software_entry( array( self::range( '1.10.0', '1.10.2' ) ), array( '1.10.3', '1.9.6' ) ),
			)
		);
		$result = self::normalize_v3( $record );

		$this->assertSame( 2, $result['normalized'] );
		$this->assertCount( 1, $result['records'] );
		$this->assertSame( array( self::range( '*', '1.9.5' ), self::range( '1.10.0', '1.10.2' ) ), $result['records'][0]['affected_versions'] );
		$this->assertSame( array( '1.9.6', '1.10.3' ), $result['records'][0]['patched_versions'] );
	}

	/**
	 * Entries the rewrite cannot place.
	 *
	 * @return array<string, array{array, string}>
	 */
	public function left_as_is_provider() {
		return array(
			'no bound and no name'        => array( self::software_entry( array( self::range( '*', '*' ) ), array() ), 'edition not determined' ),
			'a third series'              => array( self::software_entry( array( self::range( '3.0.0', '3.1.0' ) ), array( '3.1.1' ) ), 'edition not determined' ),
			'one range of the two'        => array( self::software_entry( array( self::range( '*', '1.26.14' ), self::range( '0.1', '0.2' ) ), array( '1.26.16' ) ), 'edition not determined' ),
			'not a number'                => array( self::software_entry( array( self::range( '2.0.0', '2.26.16-beta' ) ), array( '2.26.16.0' ) ), 'version not numeric' ),
			'patch not a number'          => array( self::software_entry( array( self::range( '2.0.0', '2.26.15' ) ), array( '2.26.16-1' ) ), 'version not numeric' ),
			// The release the range starts in is the patched one: the rewritten range would hold nothing.
			// Alone, the open lower bound stays, but no 2.x build is left before the patched first release.
			'alone, in the first release' => array( self::software_entry( array( self::range( '*', '2.0.0.5' ) ), array( '2.0.0.6' ) ), 'empty range after the rewrite' ),
			'within the patched release'  => array( self::software_entry( array( self::range( '2.26.16.0', '2.26.16.25' ) ), array( '2.26.16.26' ) ), 'empty range after the rewrite' ),
			// Ends where the 2.x builds begin: the range is about the versions below them.
			'below the 2.x builds'        => array( self::software_entry( array( self::range( '*', '2.0', false ) ), array() ), 'edition not determined' ),
			'up to the first 2.x build'   => array( self::software_entry( array( self::range( '*', '2.0.0' ) ), array() ), 'edition not determined' ),
			'across both editions'        => array( self::software_entry( array( self::range( '1.0', '2.26.15' ) ), array( '1.26.16', '2.26.16.0' ) ), 'edition not determined' ),
		);
	}

	/**
	 * What the rewrite cannot place is published as Wordfence wrote it, and counted.
	 *
	 * @dataProvider left_as_is_provider
	 *
	 * @param array  $entry  V3 software entry.
	 * @param string $reason Reason recorded.
	 */
	public function test_entries_that_cannot_be_placed_are_left_as_they_are( array $entry, $reason ) {
		$record = self::v3_record( 11, array( $entry ) );
		$result = self::normalize_v3( $record );

		$this->assertSame( Artws_Sec_Feed_Converter::convert( $record )['records'], $result['records'] );
		$this->assertSame( 0, $result['normalized'] );
		$this->assertSame(
			array(
				array(
					'slug'   => 'updraftplus',
					'reason' => $reason,
				),
			),
			$result['left_as_is']
		);
	}

	/**
	 * A range closed at the first 2.x release by a patch in that release holds no build, and is left as it is.
	 *
	 * "[* .. 2.0.0.5]" next to a 1.x range starts at 2, and the patched
	 * 2.0.0.6 makes its end 2.0.0: "[2 .. 2.0.0)" holds no 2.0.0.N build.
	 */
	public function test_a_range_empty_as_releases_is_left_as_it_is() {
		$record = self::v3_record(
			21,
			array(
				self::software_entry( array( self::range( '*', '1.26.14' ) ), array( '1.26.16' ) ),
				self::software_entry( array( self::range( '*', '2.0.0.5' ) ), array( '2.0.0.6' ) ),
			)
		);
		$result = self::normalize_v3( $record );

		$this->assertSame( 1, $result['normalized'] );
		$this->assertSame(
			array(
				array(
					'slug'   => 'updraftplus',
					'reason' => 'empty range after the rewrite',
				),
			),
			$result['left_as_is']
		);
		$this->assertSame( Artws_Sec_Feed_Converter::convert( $record )['records'][1], $result['records'][1] );
		$this->assertTrue( self::affects( $result['records'], '2.0.0.0' ) );
		$this->assertTrue( self::affects( $result['records'], '2.0.0.5' ) );
		$this->assertTrue( self::affects( $result['records'], '1.26.14' ) );
	}

	/**
	 * Every 2.x entry counted as rewritten still holds a build that Wordfence's range holds.
	 *
	 * Each review round of #395 found one more way for a rewritten range to
	 * hold no build of its edition (R1-1); this sweeps the shapes together:
	 * open and explicit lower bounds, upper bounds in and after the first
	 * release, patches in the first release and later, alone and next to a
	 * 1.x range. A build inside the patched release may drop out (that is the
	 * fix of #395), but never all of them.
	 */
	public function test_rewritten_ranges_keep_a_build_wordfence_lists() {
		$lowers  = array( '*', '2', '2.0', '2.0.0', '2.0.0.0', '2.0.0.3', '2.26.15.0', '2.26.16.0' );
		$uppers  = array( '2.0.0', '2.0.0.5', '2.0.1.2', '2.26.15', '2.26.15.0', '2.26.16.25', '2.26.16' );
		$patches = array( array(), array( '2.0.0.0' ), array( '2.0.0.6' ), array( '2.0.1.3' ), array( '2.26.16.0' ), array( '2.26.16.26' ) );
		$wporg   = self::software_entry( array( self::range( '*', '1.26.14' ) ), array( '1.26.16' ) );
		$checked = 0;

		foreach ( $lowers as $from ) {
			foreach ( $uppers as $to ) {
				foreach ( array( true, false ) as $to_inclusive ) {
					foreach ( $patches as $patched ) {
						$entry  = self::software_entry( array( self::range( $from, $to, $to_inclusive ) ), $patched );
						$builds = array_values(
							array_filter(
								self::builds_near( array_merge( array( $from, $to ), $patched ) ),
								static function ( $build ) use ( $from, $to, $to_inclusive ) {
									return Artws_Sec_Vuln_Index::is_affected( $build, array( self::range( $from, $to, $to_inclusive ) ) );
								}
							)
						);
						if ( array() === $builds ) {
							continue;
						}
						foreach ( array( array( $entry ), array( $wporg, $entry ) ) as $entries ) {
							$records = self::normalize_v3( self::v3_record( 30, $entries ) )['records'];
							$vendor  = array_values(
								array_filter(
									$records,
									static function ( $record ) {
										return 'vendor' === ( $record['software']['edition'] ?? null );
									}
								)
							);
							if ( array() === $vendor ) {
								continue;
							}
							$kept = array_filter(
								$builds,
								static function ( $build ) use ( $vendor ) {
									return self::affects( $vendor, $build );
								}
							);
							$this->assertNotEmpty( $kept, sprintf( '[%s .. %s%s patched %s, %d entries', $from, $to, $to_inclusive ? ']' : ')', implode( ',', $patched ), count( $entries ) ) );
							++$checked;
						}
					}
				}
			}
		}
		$this->assertGreaterThan( 200, $checked );
	}

	/**
	 * 2.x builds around some versions: each version, the 0th, 5th, 25th and 26th build of its release and of the next one.
	 *
	 * @param string[] $versions Versions.
	 * @return string[]
	 */
	private static function builds_near( array $versions ) {
		$builds = array( '2.0.0.0' );
		foreach ( $versions as $version ) {
			if ( ! preg_match( '/^2(?:\.[0-9]+)*$/D', $version ) ) {
				continue;
			}
			$numbers  = array_pad( array_slice( explode( '.', $version ), 0, 3 ), 3, '0' );
			$next     = $numbers;
			$next[2]  = (string) ( (int) $next[2] + 1 );
			$builds[] = $version;
			foreach ( array( $numbers, $next ) as $release ) {
				foreach ( array( 0, 5, 25, 26 ) as $addons ) {
					$builds[] = implode( '.', $release ) . '.' . $addons;
				}
			}
		}
		return array_values( array_unique( $builds ) );
	}

	/**
	 * A rewrite whose result fails the contract leaves the record as Wordfence wrote it.
	 *
	 * Ten release parts pad a 53-character version past the contract's 64.
	 */
	public function test_a_rewrite_that_breaks_the_contract_is_left_as_it_was() {
		$version = '11111.' . implode( '.', array_fill( 0, 3, str_repeat( '1', 15 ) ) );
		self::use_registry(
			array(
				'plugin/updraftplus' => array(
					'long' => array(
						'major'         => array( 11111 ),
						'release_parts' => 10,
					),
				),
			)
		);
		$record = self::v3_record( 16, array( self::software_entry( array( self::range( '*', $version ) ), array() ) ) );
		$this->assertNull( Artws_Sec_Record_Validator::check_record( Artws_Sec_Feed_Converter::convert( $record )['records'][0], 'plugin' ), 'Wordfence\'s record passes the contract.' );

		$result = self::normalize_v3( $record );

		$this->assertSame( Artws_Sec_Feed_Converter::convert( $record )['records'], $result['records'] );
		$this->assertSame( 0, $result['normalized'] );
		$this->assertSame(
			array(
				array(
					'slug'   => 'updraftplus',
					'reason' => 'contract check after the rewrite: affected_versions[0].to_version',
				),
			),
			$result['left_as_is']
		);
	}

	/**
	 * An open bound stays open when the record describes no edition on that side.
	 *
	 * Wordfence listing one edition does not say the other is not affected.
	 */
	public function test_open_bounds_of_a_lone_edition_stay_open() {
		$vendor = self::normalize_v3( self::v3_record( 17, array( self::software_entry( array( self::range( '*', '2.26.15.0' ) ), array( '2.26.16.0' ) ) ) ) )['records'];
		$this->assertSame( array( self::range( '*', '2.26.16', false ) ), $vendor[0]['affected_versions'] );
		$this->assertSame( 'vendor', $vendor[0]['software']['edition'] );
		$this->assertTrue( self::affects( $vendor, '1.26.14' ) );
		$this->assertTrue( self::affects( $vendor, '2.26.15.26' ) );
		$this->assertFalse( self::affects( $vendor, '2.26.16.0' ) );

		$wporg = self::normalize_v3( self::v3_record( 18, array( self::software_entry( array( self::range( '1.0', '*' ) ), array() ) ) ) )['records'];
		$this->assertSame( array( self::range( '1.0', '*' ) ), $wporg[0]['affected_versions'] );
		$this->assertSame( 'wporg', $wporg[0]['software']['edition'] );
		$this->assertTrue( self::affects( $wporg, '2.26.16.0' ) );
	}

	/**
	 * An open bound stops at the nearest edition the record describes, keeping the editions it skips.
	 */
	public function test_open_bounds_keep_editions_the_record_does_not_describe() {
		self::use_registry(
			array(
				'plugin/updraftplus' => array(
					'one'   => array( 'major' => array( 1 ) ),
					'two'   => array( 'major' => array( 2 ) ),
					'three' => array( 'major' => array( 3 ) ),
				),
			)
		);
		$record  = self::v3_record(
			19,
			array(
				self::software_entry( array( self::range( '1.0', '*' ) ), array() ),
				self::software_entry( array( self::range( '*', '3.5' ) ), array( '3.6' ) ),
			)
		);
		$records = self::normalize_v3( $record )['records'];

		$this->assertSame( array( self::range( '1.0', '3', false ) ), $records[0]['affected_versions'] );
		$this->assertSame( array( self::range( '2', '3.5' ) ), $records[1]['affected_versions'] );
		$this->assertTrue( self::affects( $records, '2.5' ) );
		$this->assertTrue( self::affects( $records, '3.5' ) );
		$this->assertFalse( self::affects( $records, '3.6' ) );
		$this->assertFalse( self::affects( $records, '0.9' ) );
	}

	/**
	 * Software without editions passes byte for byte, also next to software that has them.
	 */
	public function test_software_without_editions_is_unchanged() {
		$feed     = json_decode( self::fixture_feed(), true );
		$feed[]   = self::updraftplus_records()['66944a3c'];
		$generate = static function () use ( $feed ) {
			$builder = new Artws_Sec_Feed_Builder();
			foreach ( $feed as $record ) {
				$builder->add( $record['id'], wp_json_encode( $record ) );
			}
			return $builder->result();
		};

		$with = $generate();
		self::use_registry( array() );
		$without = $generate();

		$this->assertNotSame( $with['vulnerabilities']['plugin']['updraftplus'], $without['vulnerabilities']['plugin']['updraftplus'] );
		unset( $with['vulnerabilities']['plugin']['updraftplus'], $without['vulnerabilities']['plugin']['updraftplus'] );
		$this->assertNotSame( array(), $with['vulnerabilities']['plugin'] );
		$this->assertSame( $without['vulnerabilities'], $with['vulnerabilities'] );
	}

	/**
	 * Names pick the edition when the numbers cannot, and an entry with editions may have no numbers at all.
	 */
	public function test_names_pick_the_edition() {
		self::use_registry(
			array(
				'plugin/sample-fields' => array(
					'free' => array( 'names' => array( 'Sample Fields' ) ),
					'pro'  => array( 'names' => array( 'Sample Fields PRO' ) ),
				),
				'plugin/updraftplus'   => array(
					'wporg'  => array( 'major' => array( 1 ) ),
					'vendor' => array(
						'major'         => array( 2 ),
						'release_parts' => 3,
						'names'         => array( 'UpdraftPlus Premium' ),
					),
				),
			)
		);

		$fields = self::normalize_v3(
			self::v3_record(
				12,
				array(
					self::software_entry( array( self::range( '*', '6.3.6' ) ), array( '6.3.7' ), 'sample-fields', 'Sample Fields' ),
					self::software_entry( array( self::range( '*', '6.3.6.2' ) ), array( '6.3.6.3' ), 'sample-fields', 'Sample Fields PRO' ),
				)
			)
		)['records'];
		$this->assertSame( array( 'free', 'pro' ), array_map( static fn( $r ) => $r['software']['edition'], $fields ) );
		$this->assertSame( array( self::range( '*', '6.3.6.2' ) ), $fields[1]['affected_versions'], 'No span, no release_parts: the range stays.' );

		$premium_entry = self::software_entry( array( self::range( '*', '*' ) ), array(), 'updraftplus', 'UpdraftPlus Premium' );
		$premium       = self::normalize_v3( self::v3_record( 13, array( self::software_entry( array( self::range( '*', '1.26.14' ) ), array( '1.26.16' ) ), $premium_entry ) ) )['records'];
		$this->assertSame( 'vendor', $premium[1]['software']['edition'] );
		$this->assertSame( array( self::range( '2', '*' ) ), $premium[1]['affected_versions'], 'Next to a 1.x range, the open bound stops at 2.' );

		$alone = self::normalize_v3( self::v3_record( 20, array( $premium_entry ) ) )['records'];
		$this->assertSame( 'vendor', $alone[0]['software']['edition'] );
		$this->assertSame( array( self::range( '*', '*' ) ), $alone[0]['affected_versions'], 'Alone, it stays open.' );
	}

	/**
	 * Adding a registry entry is enough for another vendor's scheme: a free version is not hit by a premium range.
	 *
	 * Shaped like miniorange-oauth-oidc-single-sign-on in the feed: one record
	 * with seven entries, "* - N.5.3" for each series. The slug is made up:
	 * the vendor's version scheme was not checked (#395).
	 */
	public function test_a_registry_entry_is_enough_for_another_vendor() {
		$majors   = array( 18, 28, 30, 38, 40, 48, 50 );
		$editions = array();
		$entries  = array();
		foreach ( $majors as $major ) {
			$editions[ "series-$major" ] = array( 'major' => array( $major ) );
			$entries[]                   = self::software_entry( array( self::range( '*', "$major.5.3" ) ), array( "$major.5.4" ), 'sample-sso' );
		}
		$record = self::v3_record( 14, $entries );

		$before = self::normalize_v3( $record )['records'];
		$this->assertTrue( self::affects( $before, '18.5.4' ), 'Without an entry, "* - 40.5.3" hits the fixed 18.5.4.' );

		self::use_registry( array( 'plugin/sample-sso' => $editions ) );
		$after = self::normalize_v3( $record )['records'];

		$this->assertCount( 7, $after );
		$this->assertSame( array( self::range( '*', '18.5.3' ) ), $after[0]['affected_versions'] );
		$this->assertSame( array( self::range( '40', '40.5.3' ) ), $after[4]['affected_versions'] );
		$this->assertFalse( self::affects( $after, '18.5.4' ) );
		$this->assertTrue( self::affects( $after, '18.5.3' ) );
		$this->assertTrue( self::affects( $after, '40.5.3' ) );
		$this->assertFalse( self::affects( $after, '40.5.4' ) );
	}

	/**
	 * The builder publishes the rewritten records, counts the rewrite, and keeps examples of what it left.
	 */
	public function test_builder_counts_the_rewrite() {
		$records   = self::updraftplus_records();
		$unplaced  = self::v3_record( 15, array( self::software_entry( array( self::range( '*', '*' ) ), array() ) ) );
		$builder   = new Artws_Sec_Feed_Builder();
		$published = array( $records['five-1207'], $records['66944a3c'], $unplaced );
		foreach ( $published as $record ) {
			$builder->add( $record['id'], wp_json_encode( $record ) );
		}
		$result = $builder->result();

		$this->assertSame( 3, $result['stats']['editions_rewritten'] );
		$this->assertSame( 1, $result['stats']['editions_as_is'] );
		$this->assertSame(
			array(
				array(
					'id'     => $unplaced['id'],
					'slug'   => 'updraftplus',
					'reason' => 'edition not determined',
				),
			),
			$result['stats']['edition_samples']
		);
		$this->assertSame( 5, $result['counts']['plugin'] );
		$this->assertSame( 0, $result['stats']['excluded'] );

		$editions = array();
		foreach ( $result['vulnerabilities']['plugin']['updraftplus'] as $json ) {
			$record     = json_decode( $json, true );
			$editions[] = $record['software']['edition'] ?? '-';
		}
		$this->assertSame( array( 'wporg', 'vendor', 'wporg', 'vendor', '-' ), $editions );
	}

	/**
	 * The contract sample of two editions is what the server publishes for the same V3 record.
	 */
	public function test_contract_sample_is_the_server_output() {
		self::use_registry(
			array(
				'plugin/sample-two-editions' => array(
					'wporg'  => array(
						'label' => 'Sample Two Editions (WordPress.org)',
						'major' => array( 1 ),
					),
					'vendor' => array(
						'label'         => 'Sample Two Editions (vendor / Pro)',
						'major'         => array( 2 ),
						'release_parts' => 3,
					),
				),
			)
		);
		$record  = self::v3_record(
			0,
			array(
				self::v3_software(
					'plugin',
					'sample-two-editions',
					array(
						'name'              => 'Sample Two Editions',
						'affected_versions' => array(
							'* - 1.4.2'        => self::range( '*', '1.4.2' ),
							'2.0.0 - 2.4.3.25' => self::range( '2.0.0', '2.4.3.25' ),
						),
						'patched_versions'  => array( '1.4.3', '2.4.3.26' ),
						'remediation'       => 'Update to version 2.4.3.26, or a newer patched version',
					)
				),
			),
			array(
				'id'        => '00000000-0000-4000-8000-000000000005',
				'title'     => 'Sample Two Editions <= 1.4.2 and Sample Two Editions Premium <= 2.4.3.25 - Cross-Site Request Forgery (fixture)',
				'cvss'      => array(
					'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:U/C:H/I:H/A:H',
					'score'  => 8.1,
					'rating' => 'High',
				),
				'published' => '2026-11-20 00:00:00',
			)
		);
		$builder = new Artws_Sec_Feed_Builder();
		$builder->add( $record['id'], wp_json_encode( $record ) );

		$sample = json_decode( file_get_contents( ARTWS_SEC_CONTRACT_DIR . '/vuln-plugins.json' ), true );
		$this->assertSame(
			$sample['vulnerabilities']['sample-two-editions'],
			array_map( static fn( $json ) => json_decode( $json, true ), $builder->result()['vulnerabilities']['plugin']['sample-two-editions'] )
		);
		$this->assertSame( $sample['editions'], Artws_Sec_Editions::published( 'plugin' ) );
	}

	/**
	 * The shipped registry publishes UpdraftPlus's labels and major numbers, and nothing else.
	 */
	public function test_published_editions_of_the_registry() {
		$this->assertSame(
			array(
				'updraftplus' => array(
					'wporg'  => array(
						'label' => 'UpdraftPlus (WordPress.org)',
						'major' => array( 1 ),
					),
					'vendor' => array(
						'label' => 'UpdraftPlus (updraftplus.com / Premium)',
						'major' => array( 2 ),
					),
				),
			),
			Artws_Sec_Editions::published( 'plugin' )
		);
		$this->assertSame( array(), Artws_Sec_Editions::published( 'theme' ) );
		$this->assertSame( array(), Artws_Sec_Editions::published( 'core' ) );
	}

	/**
	 * Only the label and the major numbers are published, for the type asked;
	 * malformed software is left out, and a label too long for the contract is
	 * dropped while the edition stays.
	 */
	public function test_published_editions_keep_label_and_major_of_usable_entries() {
		self::use_registry(
			array(
				'plugin/sample-names'  => array(
					'free' => array(
						'label' => 'Sample Names',
						'names' => array( 'Sample Names' ),
					),
					'pro'  => array(
						'label'         => str_repeat( 'x', 201 ),
						'names'         => array( 'Sample Names Pro' ),
						'release_parts' => 3,
					),
				),
				'plugin/sample-broken' => array( 'Pro' => array( 'major' => array( 1 ) ) ),
				'plugin/a/b'           => array( 'free' => array( 'major' => array( 1 ) ) ),
				'plugins'              => array( 'free' => array( 'major' => array( 1 ) ) ),
				'theme/sample-theme'   => array(
					'free' => array(
						'label' => 'Sample Theme',
						'major' => array( 1 ),
					),
					'pro'  => array( 'major' => array( 2 ) ),
				),
			)
		);

		$this->assertSame(
			array(
				'sample-names' => array(
					'free' => array( 'label' => 'Sample Names' ),
					'pro'  => array(),
				),
			),
			Artws_Sec_Editions::published( 'plugin' )
		);
		$this->assertSame(
			array(
				'sample-theme' => array(
					'free' => array(
						'label' => 'Sample Theme',
						'major' => array( 1 ),
					),
					'pro'  => array( 'major' => array( 2 ) ),
				),
			),
			Artws_Sec_Editions::published( 'theme' )
		);
		$this->assertSame( array(), Artws_Sec_Editions::published( 'core' ) );
	}

	/**
	 * The free security check reports the same: V-01 follows the rewritten records in the index.
	 */
	public function test_free_check_reports_the_rewritten_records() {
		self::publish_contract_feed();
		$builder = new Artws_Sec_Feed_Builder();
		foreach ( self::updraftplus_records() as $record ) {
			$builder->add( $record['id'], wp_json_encode( $record ) );
		}
		$vulnerabilities = $builder->result()['vulnerabilities'];
		foreach ( array(
			'plugin' => 'vuln-plugins.json',
			'theme'  => 'vuln-themes.json',
			'core'   => 'vuln-core.json',
		) as $type => $file ) {
			$data = json_decode( file_get_contents( ARTWS_SEC_CONTRACT_DIR . '/' . $file ), true );
			foreach ( $data['vulnerabilities'] as $slug => $records ) {
				$vulnerabilities[ $type ][ $slug ] = array_map( 'wp_json_encode', $records );
			}
		}
		Artws_Sec_Vuln_Index::write( $vulnerabilities, self::FEED_VERSION );

		$report = static function ( $version ) {
			$request  = Artws_Sec_Scan_Request::normalize(
				self::sample_request(
					array(
						'software' => array(
							array(
								'type'    => 'plugin',
								'slug'    => 'updraftplus',
								'version' => $version,
								'active'  => true,
							),
						),
					)
				)
			);
			$findings = Artws_Sec_Report_Builder::build( $request, Artws_Sec_Feed_Updater::get_state(), Artws_Sec_Feed_Updater::get_eol(), self::SCAN_TOKEN, 1792459800 )['findings'];
			$found    = array();
			foreach ( $findings as $finding ) {
				if ( 'V-01' === $finding['check_id'] && 'updraftplus' === $finding['software']['slug'] ) {
					$found[ substr( $finding['reference'], -2 ) ] = $finding['fix'][0];
				}
			}
			ksort( $found );
			return $found;
		};

		$this->assertSame( array(), $report( '2.26.16.0' ) );
		$this->assertSame( array(), $report( '2.26.16.26' ) );

		$fix = '「プラグイン」画面で updraftplus を 2.26.16 以上に更新してください。';
		$this->assertSame(
			array(
				'01' => $fix,
				'02' => $fix,
				'03' => $fix,
				'04' => $fix,
			),
			$report( '2.26.15.26' )
		);
		$this->assertSame( array( '05' => '「プラグイン」画面で updraftplus を 2.26.8 以上に更新してください。' ), array_intersect_key( $report( '2.26.7.26' ), array( '05' => true ) ) );
		$this->assertArrayNotHasKey( '05', $report( '2.26.8.0' ) );

		$wporg = $report( '1.26.14' );
		$this->assertSame( '「プラグイン」画面で updraftplus を 1.26.16 以上に更新してください。', $wporg['01'] );
		$this->assertSame( array(), $report( '1.26.16' ) );
	}
}
