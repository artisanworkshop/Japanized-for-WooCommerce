<?php
/**
 * Editions of software that share one slug, and the ranges rewritten for them.
 *
 * @package Artws_Security_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Artws_Sec_Editions
 *
 * Some vendors sell an edition of a WordPress.org plugin under the same
 * directory name, with versions of their own. Wordfence lists both under the
 * one slug, and clients match a slug's records with version_compare() only
 * (contract README), so a record written for one edition can hit the other,
 * and a version scheme that is not a release order (UpdraftPlus Premium's
 * 2.Y.Z.N, where N counts the add-ons installed) makes fixed versions look
 * older than vulnerable ones (issue #395).
 *
 * For the slugs in the registry, normalize() rewrites the ranges so that
 * version_compare() gives the right answer, which reaches every released
 * JP4WC without an update. A record it cannot place in an edition is
 * published as it is: the rewrite never hides a vulnerability it does not
 * understand.
 */
class Artws_Sec_Editions {

	/**
	 * Type/slug => edition key => edition.
	 *
	 * Data only, so that the registry can be published in the feed later.
	 * An edition has one or more of:
	 * - major: the first numbers of its versions (no two editions share one,
	 *   and the editions' ranges of numbers do not interleave);
	 * - names: V3 software[].name values that belong to it, for slugs whose
	 *   editions share version numbers;
	 * - release_parts: how many leading parts of its versions name a release;
	 *   the parts after them do not order releases;
	 * - label: the name shown for it.
	 *
	 * UpdraftPlus: updraftplus.com versions are the WordPress.org version with
	 * the first number raised by one (1.26.16 → 2.26.16) and a fourth number,
	 * the count of add-ons in the build (0 to 26 today).
	 */
	const REGISTRY = array(
		'plugin/updraftplus' => array(
			'wporg'  => array(
				'label' => 'UpdraftPlus (WordPress.org)',
				'major' => array( 1 ),
			),
			'vendor' => array(
				'label'         => 'UpdraftPlus (updraftplus.com / Premium)',
				'major'         => array( 2 ),
				'release_parts' => 3,
			),
		),
	);

	/**
	 * Edition keys, as software.edition carries them in the feed.
	 */
	const KEY_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,31}$/D';

	/**
	 * Versions whose release can be read: numbers separated by dots.
	 */
	const NUMERIC_VERSION = '/^[0-9]{1,15}(?:\.[0-9]{1,15})*$/D';

	/**
	 * Returns the registry.
	 *
	 * @return array
	 */
	public static function registry() {
		/**
		 * Filters the editions of software that share a slug.
		 *
		 * @param array $registry Type/slug => edition key => edition (see REGISTRY).
		 */
		$registry = apply_filters( 'artws_sec_editions', self::REGISTRY );
		return is_array( $registry ) ? $registry : array();
	}

	/**
	 * Returns the editions of one software, or null when it has none or they are malformed.
	 *
	 * @param string $type Software type.
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function editions_for( $type, $slug ) {
		$registry = self::registry();
		$key      = $type . '/' . $slug;
		if ( ! isset( $registry[ $key ] ) || ! self::is_valid( $registry[ $key ] ) ) {
			return null;
		}
		return $registry[ $key ];
	}

	/**
	 * Returns the editions published in the vulnerability file of one type, by slug.
	 *
	 * Clients show the edition of an installed copy (contract README: the one
	 * edition whose major numbers hold its version's first number), so only
	 * the label and the major numbers are published: names and release_parts
	 * describe Wordfence's records, not installed copies. Software whose
	 * editions are malformed is left out, as normalize() leaves it alone.
	 *
	 * @since 0.9.0
	 *
	 * @param string $type Software type (plugin, theme, core).
	 * @return array<string, array<string, array{label?: string, major?: int[]}>> Slug => edition key => edition.
	 */
	public static function published( $type ) {
		$published = array();
		foreach ( self::registry() as $key => $editions ) {
			if ( ! is_string( $key ) || 0 !== strpos( $key, $type . '/' ) || ! self::is_valid( $editions ) ) {
				continue;
			}
			$slug = substr( $key, strlen( $type ) + 1 );
			if ( '' === $slug || false !== strpos( $slug, '/' ) ) {
				continue;
			}
			foreach ( $editions as $edition => $data ) {
				$item = array();
				// The contract caps a label at 200 characters; a longer one is left out, not cut.
				if ( isset( $data['label'] ) && '' !== $data['label'] && mb_strlen( $data['label'], 'UTF-8' ) <= 200 ) {
					$item['label'] = $data['label'];
				}
				if ( isset( $data['major'] ) && array() !== $data['major'] ) {
					$item['major'] = $data['major'];
				}
				$published[ $slug ][ $edition ] = $item;
			}
		}
		return $published;
	}

	/**
	 * Whether a software's editions can be used.
	 *
	 * @param mixed $editions Edition key => edition.
	 * @return bool
	 */
	public static function is_valid( $editions ) {
		if ( ! is_array( $editions ) || array() === $editions ) {
			return false;
		}

		$spans = array();
		$seen  = array();
		foreach ( $editions as $key => $edition ) {
			if ( ! is_string( $key ) || ! preg_match( self::KEY_PATTERN, $key ) || ! is_array( $edition ) ) {
				return false;
			}
			if ( isset( $edition['label'] ) && ! is_string( $edition['label'] ) ) {
				return false;
			}
			if ( isset( $edition['release_parts'] ) && ( ! is_int( $edition['release_parts'] ) || $edition['release_parts'] < 1 || $edition['release_parts'] > 10 ) ) {
				return false;
			}

			$names = $edition['names'] ?? array();
			if ( ! is_array( $names ) || ! array_is_list( $names ) ) {
				return false;
			}
			foreach ( $names as $name ) {
				if ( ! is_string( $name ) || '' === $name ) {
					return false;
				}
			}

			$majors = $edition['major'] ?? array();
			if ( ! is_array( $majors ) || ! array_is_list( $majors ) ) {
				return false;
			}
			foreach ( $majors as $major ) {
				if ( ! is_int( $major ) || $major < 0 || isset( $seen[ $major ] ) ) {
					return false;
				}
				$seen[ $major ] = true;
			}
			// An edition that neither numbers nor names can pick is never used.
			if ( array() === $majors && array() === $names ) {
				return false;
			}
			if ( array() !== $majors ) {
				$spans[] = array( min( $majors ), max( $majors ) );
			}
		}

		// A range rewritten to an edition's span must not take in another edition's versions.
		usort(
			$spans,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		for ( $i = 1, $count = count( $spans ); $i < $count; $i++ ) {
			if ( $spans[ $i ][0] <= $spans[ $i - 1 ][1] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Rewrites the feed records of one V3 record for the editions of their software.
	 *
	 * Records of software without editions pass unchanged. For the rest, each
	 * V3 software entry is split into one record per edition, with
	 * software.edition set and the ranges and patched versions of that
	 * edition only; records of one edition under the same slug are merged.
	 *
	 * @param array $records Feed records from Artws_Sec_Feed_Converter::convert().
	 * @param array $names   V3 software[].name of each record (same keys).
	 * @return array{records: array<int, array>, normalized: int, left_as_is: array<int, array{slug: string, reason: string}>}
	 *               The records to check and publish, how many software entries
	 *               were rewritten, and the entries of registered software that
	 *               were left as they are, with the reason.
	 */
	public static function normalize( array $records, array $names ) {
		$result  = array(
			'records'    => array(),
			'normalized' => 0,
			'left_as_is' => array(),
		);
		$merged  = array();
		$present = self::editions_present( $records, $names );

		foreach ( $records as $index => $record ) {
			$type     = is_array( $record ) && is_array( $record['software'] ?? null ) ? ( $record['software']['type'] ?? null ) : null;
			$slug     = is_array( $record ) && is_array( $record['software'] ?? null ) ? ( $record['software']['slug'] ?? null ) : null;
			$editions = is_string( $type ) && is_string( $slug ) ? self::editions_for( $type, $slug ) : null;
			if ( null === $editions ) {
				$result['records'][] = $record;
				continue;
			}

			$split = self::split( $record, $names[ $index ] ?? null, $editions, $present[ $type . '/' . $slug ] ?? array() );
			if ( is_array( $split ) ) {
				foreach ( $split as $item ) {
					$check = Artws_Sec_Record_Validator::check_record( $item, $type );
					if ( null !== $check ) {
						$split = 'contract check after the rewrite: ' . $check;
						break;
					}
				}
			}
			if ( ! is_array( $split ) ) {
				$result['records'][]    = $record;
				$result['left_as_is'][] = array(
					'slug'   => $slug,
					'reason' => $split,
				);
				continue;
			}

			++$result['normalized'];
			foreach ( $split as $edition => $item ) {
				$key = $type . '/' . $slug . '/' . $edition;
				if ( isset( $merged[ $key ] ) ) {
					$result['records'][ $merged[ $key ] ] = self::merge( $result['records'][ $merged[ $key ] ], $item );
				} else {
					$merged[ $key ]      = count( $result['records'] );
					$result['records'][] = $item;
				}
			}
		}

		return $result;
	}

	/**
	 * Returns the editions that the ranges of one V3 record are placed in, by type/slug.
	 *
	 * An open bound is closed only toward an edition that the same Wordfence
	 * record describes in a range of its own: when it does not, nothing says
	 * that the other edition's versions are not affected.
	 *
	 * @param array $records Feed records of one V3 record.
	 * @param array $names   V3 software[].name of each record.
	 * @return array<string, string[]> Type/slug => edition keys.
	 */
	private static function editions_present( array $records, array $names ) {
		$present = array();
		foreach ( $records as $index => $record ) {
			$type     = is_array( $record ) && is_array( $record['software'] ?? null ) ? ( $record['software']['type'] ?? null ) : null;
			$slug     = is_array( $record ) && is_array( $record['software'] ?? null ) ? ( $record['software']['slug'] ?? null ) : null;
			$editions = is_string( $type ) && is_string( $slug ) ? self::editions_for( $type, $slug ) : null;
			if ( null === $editions || ! is_array( $record['affected_versions'] ?? null ) ) {
				continue;
			}
			foreach ( $record['affected_versions'] as $range ) {
				if ( ! is_array( $range ) || ! is_string( $range['from_version'] ?? null ) || ! is_string( $range['to_version'] ?? null ) ) {
					continue;
				}
				$edition = self::range_edition( $range, $names[ $index ] ?? null, $editions );
				if ( null !== $edition ) {
					$present[ $type . '/' . $slug ][ $edition ] = $edition;
				}
			}
		}
		return array_map( 'array_values', $present );
	}

	/**
	 * Splits one feed record into a record per edition.
	 *
	 * @param array    $record   Feed record of registered software.
	 * @param mixed    $name     V3 software[].name.
	 * @param array    $editions The software's editions.
	 * @param string[] $present  Editions that the V3 record places ranges in.
	 * @return array<string, array>|string Edition key => record, or why the record is left as it is.
	 */
	private static function split( array $record, $name, array $editions, array $present ) {
		$ranges           = $record['affected_versions'] ?? null;
		$patched_versions = $record['patched_versions'] ?? null;
		if ( ! is_array( $ranges ) || ! array_is_list( $ranges ) || array() === $ranges ) {
			return 'affected_versions';
		}
		if ( ! is_array( $patched_versions ) || ! array_is_list( $patched_versions ) ) {
			return 'patched_versions';
		}
		if ( ! is_bool( $record['patched'] ?? null ) ) {
			return 'patched';
		}

		$by_edition = array();
		foreach ( $ranges as $range ) {
			if ( ! is_array( $range ) || ! is_string( $range['from_version'] ?? null ) || ! is_string( $range['to_version'] ?? null ) || ! is_bool( $range['from_inclusive'] ?? null ) || ! is_bool( $range['to_inclusive'] ?? null ) ) {
				return 'affected_versions';
			}
			$edition = self::range_edition( $range, $name, $editions );
			if ( null === $edition ) {
				return 'edition not determined';
			}
			$by_edition[ $edition ][] = $range;
		}

		$split = array();
		foreach ( $by_edition as $edition => $edition_ranges ) {
			$parts   = $editions[ $edition ]['release_parts'] ?? 0;
			$majors  = $editions[ $edition ]['major'] ?? array();
			$first   = $parts > 0 && array() !== $majors ? self::release( (string) min( $majors ), $parts ) : null;
			$patched = array();
			foreach ( $patched_versions as $version ) {
				if ( ! is_string( $version ) ) {
					return 'patched_versions';
				}
				$owner = self::edition_by_major( $version, $editions );
				if ( null !== $owner && $owner !== $edition ) {
					continue;
				}
				if ( $parts > 0 ) {
					$version = self::release( $version, $parts );
					if ( null === $version ) {
						return 'version not numeric';
					}
				}
				if ( ! in_array( $version, $patched, true ) ) {
					$patched[] = $version;
				}
			}

			$rewritten = array();
			foreach ( $edition_ranges as $range ) {
				$range = self::rewrite_range( $range, $edition, $editions, $parts, $patched, $present );
				if ( null === $range ) {
					return 'version not numeric';
				}
				// A range that holds no build of its edition would hide the vulnerability (a fix in the release the range starts in).
				if ( self::is_empty( $range, $first ) ) {
					return 'empty range after the rewrite';
				}
				$rewritten[] = $range;
			}

			$item                        = $record;
			$item['software']['edition'] = $edition;
			$item['affected_versions']   = $rewritten;
			$item['patched']             = $record['patched'] && ( array() !== $patched || array() === $patched_versions );
			$item['patched_versions']    = $patched;
			$split[ $edition ]           = $item;
		}
		return $split;
	}

	/**
	 * Rewrites one range of an edition.
	 *
	 * An open bound is closed only toward an edition that the record
	 * describes, so that it does not take in that edition's versions: an open
	 * upper bound stops where the nearest such edition above begins, an open
	 * lower bound starts at the first edition above the nearest such edition
	 * below (editions above that one, which the record does not describe, stay
	 * in). With release_parts, bounds become releases: the lower bound the
	 * release it falls in, the upper bound the first patched release at or
	 * above it (or the release after it when none is), both so that every
	 * build of a release is on the same side.
	 *
	 * @param array    $range    Range of the record.
	 * @param string   $edition  Edition of the range.
	 * @param array    $editions The software's editions.
	 * @param int      $parts    release_parts of the edition (0 for none).
	 * @param string[] $patched  Patched versions of the edition (releases when $parts is set).
	 * @param string[] $present  Editions that the V3 record places ranges in.
	 * @return array|null The range, or null when a version cannot be read as a release.
	 */
	private static function rewrite_range( array $range, $edition, array $editions, $parts, array $patched, array $present ) {
		$from           = $range['from_version'];
		$from_inclusive = $range['from_inclusive'];
		$to             = $range['to_version'];
		$to_inclusive   = $range['to_inclusive'];

		if ( '*' === $from ) {
			$low = self::span_start( $edition, $editions, $present );
			if ( null !== $low ) {
				$from           = $low;
				$from_inclusive = true;
			}
		} elseif ( $parts > 0 ) {
			$from = self::release( $from, $parts );
			if ( null === $from ) {
				return null;
			}
			$from_inclusive = true;
		}

		if ( '*' === $to ) {
			$high = self::next_span_start( $edition, $editions, $present );
			if ( null !== $high ) {
				$to           = $high;
				$to_inclusive = false;
			}
		} elseif ( $parts > 0 ) {
			$release = self::release( $to, $parts );
			if ( null === $release ) {
				return null;
			}
			$fixed = null;
			foreach ( $patched as $version ) {
				if ( version_compare( $version, $release, '>=' ) && ( null === $fixed || version_compare( $version, $fixed, '<' ) ) ) {
					$fixed = $version;
				}
			}
			$to           = $fixed ?? self::next_release( $release );
			$to_inclusive = false;
		}

		return array(
			'from_version'   => $from,
			'from_inclusive' => $from_inclusive,
			'to_version'     => $to,
			'to_inclusive'   => $to_inclusive,
		);
	}

	/**
	 * Merges two records of the same edition from one V3 record.
	 *
	 * @param array $record Record kept.
	 * @param array $other  Record merged into it.
	 * @return array
	 */
	private static function merge( array $record, array $other ) {
		$record['affected_versions'] = array_merge( $record['affected_versions'], $other['affected_versions'] );
		foreach ( $other['patched_versions'] as $version ) {
			if ( ! in_array( $version, $record['patched_versions'], true ) ) {
				$record['patched_versions'][] = $version;
			}
		}
		$record['patched'] = $record['patched'] || $other['patched'];
		return $record;
	}

	/**
	 * Whether a rewritten range holds no build of its edition.
	 *
	 * With release_parts, rewrite_range() has written the bounds as releases,
	 * and the lower bound counts from the edition's first release at the
	 * lowest: "[2 .. 2.0.0)" and "[* .. 2.0.0)" hold "2" or 1.x versions, but
	 * no build such as 2.0.0.5.
	 *
	 * @param array       $range Range.
	 * @param string|null $first The edition's first release (with release_parts), or null.
	 * @return bool
	 */
	private static function is_empty( array $range, $first ) {
		$from           = $range['from_version'];
		$from_inclusive = $range['from_inclusive'];
		if ( null !== $first && ( '*' === $from || version_compare( $from, $first, '<' ) ) ) {
			$from           = $first;
			$from_inclusive = true;
		}
		$to = $range['to_version'];
		if ( '*' === $from || '*' === $to ) {
			return false;
		}
		$order = version_compare( $from, $to );
		return $order > 0 || ( 0 === $order && ! ( $from_inclusive && $range['to_inclusive'] ) );
	}

	/**
	 * Returns the edition of a range: by the first number of its upper bound
	 * (of its lower bound when the upper one is open), else by the V3 name.
	 *
	 * A range is in no edition when its upper bound is an edition's first
	 * version ("< 2.0" holds the versions below that edition, not its own),
	 * or when its bounds are in two editions.
	 *
	 * @param array $range    Range.
	 * @param mixed $name     V3 software[].name.
	 * @param array $editions The software's editions.
	 * @return string|null
	 */
	private static function range_edition( array $range, $name, array $editions ) {
		$from = $range['from_version'];
		$to   = $range['to_version'];
		if ( '*' !== $to ) {
			$edition = self::edition_by_major( $to, $editions );
			if ( null !== $edition ) {
				if ( self::is_edition_start( $to, $editions[ $edition ] ) ) {
					return null;
				}
				$lower = '*' !== $from ? self::edition_by_major( $from, $editions ) : null;
				return null === $lower || $lower === $edition ? $edition : null;
			}
		} elseif ( '*' !== $from ) {
			$edition = self::edition_by_major( $from, $editions );
			if ( null !== $edition ) {
				return $edition;
			}
		}
		return self::edition_by_name( $name, $editions );
	}

	/**
	 * Whether a version is the first version of an edition: its lowest major number, the rest zeros.
	 *
	 * @param string $version Version.
	 * @param array  $edition Edition.
	 * @return bool
	 */
	private static function is_edition_start( $version, array $edition ) {
		$majors = $edition['major'] ?? array();
		if ( array() === $majors || ! preg_match( '/^([0-9]{1,15})(?:\.0+)*$/D', $version, $match ) ) {
			return false;
		}
		return min( $majors ) === (int) $match[1];
	}

	/**
	 * Returns the one edition whose major numbers hold a version's first number.
	 *
	 * @param string $version  Version.
	 * @param array  $editions The software's editions.
	 * @return string|null
	 */
	private static function edition_by_major( $version, array $editions ) {
		if ( ! preg_match( '/^([0-9]{1,15})(?:\.|$)/D', $version, $match ) ) {
			return null;
		}
		$found = array();
		foreach ( $editions as $key => $edition ) {
			if ( in_array( (int) $match[1], $edition['major'] ?? array(), true ) ) {
				$found[] = $key;
			}
		}
		return 1 === count( $found ) ? $found[0] : null;
	}

	/**
	 * Returns the one edition that lists a V3 software name.
	 *
	 * @param mixed $name     V3 software[].name.
	 * @param array $editions The software's editions.
	 * @return string|null
	 */
	private static function edition_by_name( $name, array $editions ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return null;
		}
		$found = array();
		foreach ( $editions as $key => $edition ) {
			if ( in_array( $name, $edition['names'] ?? array(), true ) ) {
				$found[] = $key;
			}
		}
		return 1 === count( $found ) ? $found[0] : null;
	}

	/**
	 * Returns where an open lower bound starts: at the first edition above the
	 * nearest edition below that the record describes, or null when it
	 * describes none.
	 *
	 * @param string   $edition  Edition.
	 * @param array    $editions The software's editions.
	 * @param string[] $present  Editions that the V3 record places ranges in.
	 * @return string|null
	 */
	private static function span_start( $edition, array $editions, array $present ) {
		$majors = $editions[ $edition ]['major'] ?? array();
		if ( array() === $majors ) {
			return null;
		}
		$low   = min( $majors );
		$below = null;
		foreach ( $present as $key ) {
			$other = $editions[ $key ]['major'] ?? array();
			if ( $key !== $edition && array() !== $other && max( $other ) < $low && ( null === $below || max( $other ) > max( $editions[ $below ]['major'] ) ) ) {
				$below = $key;
			}
		}
		return null === $below ? null : self::next_span_start( $below, $editions, array_keys( $editions ) );
	}

	/**
	 * Returns where the nearest edition above, of those given, starts, or null when none lies above.
	 *
	 * @param string   $edition  Edition.
	 * @param array    $editions The software's editions.
	 * @param string[] $among    Editions to look at.
	 * @return string|null
	 */
	private static function next_span_start( $edition, array $editions, array $among ) {
		$majors = $editions[ $edition ]['major'] ?? array();
		if ( array() === $majors ) {
			return null;
		}
		$high = max( $majors );
		$next = null;
		foreach ( $among as $key ) {
			$other = $editions[ $key ] ?? array();
			if ( $key === $edition || array() === ( $other['major'] ?? array() ) ) {
				continue;
			}
			$start = min( $other['major'] );
			if ( $start > $high && ( null === $next || $start < $next ) ) {
				$next = $start;
			}
		}
		return null === $next ? null : (string) $next;
	}

	/**
	 * Returns the release of a version: its first $parts numbers, padded with zeros.
	 *
	 * @param string $version Version.
	 * @param int    $parts   release_parts.
	 * @return string|null Null when the version is not numbers separated by dots.
	 */
	private static function release( $version, $parts ) {
		if ( ! preg_match( self::NUMERIC_VERSION, $version ) ) {
			return null;
		}
		$numbers = array_slice( explode( '.', $version ), 0, $parts );
		return implode( '.', array_pad( $numbers, $parts, '0' ) );
	}

	/**
	 * Returns the lowest release that can follow one: its last number plus one.
	 *
	 * @param string $release Release from release().
	 * @return string
	 */
	private static function next_release( $release ) {
		$numbers   = explode( '.', $release );
		$numbers[] = (string) ( (int) array_pop( $numbers ) + 1 );
		return implode( '.', $numbers );
	}
}
