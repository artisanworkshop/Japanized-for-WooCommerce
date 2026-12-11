<?php
/**
 * Matches the installed software against the vulnerability feed.
 *
 * @package Japanized_For_WooCommerce
 * @since 3.0.0
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-jp4wc-security-feed-reader.php';

/**
 * JP4WC_Security_Scanner
 *
 * Reads the vulnerability files that JP4WC_Security_Feed keeps and returns the
 * records that affect the installed plugins, themes and WordPress. The rules
 * are those of the feed contract (tests/fixtures/security-feed/README.md):
 * a version is affected when one of the record's ranges holds it, the plugin
 * slug is its directory name (or its file name without `.php`), the theme slug
 * is its directory name and the core slug is `wordpress`.
 */
class JP4WC_Security_Scanner {

	/**
	 * CVSS ratings of the contract, lowest first.
	 *
	 * A record with any other rating is skipped: the contract treats a new value
	 * as an incompatible change, and a reader skips what it does not know.
	 */
	const RATINGS = array( 'None', 'Low', 'Medium', 'High', 'Critical' );

	/**
	 * Keys of the editions of a slug, as the feed contract defines them.
	 *
	 * @since 3.4.2
	 */
	const EDITION_KEY_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,31}$/D';

	/**
	 * Most characters of an edition label, as the feed contract defines it.
	 *
	 * @since 3.4.2
	 */
	const EDITION_LABEL_MAX_LENGTH = 200;

	/**
	 * Returns the installed software, by type and slug.
	 *
	 * Software without a version is left out. version_compare() treats an
	 * empty version as older than any other, so it would match every range
	 * that has no lower bound.
	 *
	 * @return array<string, array<string, array<int, array{name: string, version: string, file: string}>>>
	 *         Type (plugin, theme, core) => slug => installed copies.
	 */
	public static function installed_software() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$installed = array(
			'plugin' => array(),
			'theme'  => array(),
			'core'   => array(),
		);

		foreach ( get_plugins() as $file => $data ) {
			$file    = (string) $file;
			$slug    = false === strpos( $file, '/' ) ? basename( $file, '.php' ) : strtok( $file, '/' );
			$version = isset( $data['Version'] ) && is_string( $data['Version'] ) ? trim( $data['Version'] ) : '';
			if ( '' === $slug || '' === $version ) {
				continue;
			}
			$name                           = isset( $data['Name'] ) && is_string( $data['Name'] ) && '' !== $data['Name'] ? $data['Name'] : $slug;
			$installed['plugin'][ $slug ][] = array(
				'name'    => $name,
				'version' => $version,
				'file'    => $file,
			);
		}

		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$version = trim( (string) $theme->get( 'Version' ) );
			if ( '' === $version ) {
				continue;
			}
			$name = (string) $theme->get( 'Name' );
			$installed['theme'][ (string) $stylesheet ][] = array(
				'name'    => '' !== $name ? $name : (string) $stylesheet,
				'version' => $version,
				'file'    => '',
			);
		}

		$version = trim( (string) get_bloginfo( 'version' ) );
		if ( '' !== $version ) {
			$installed['core']['wordpress'][] = array(
				'name'    => 'WordPress',
				'version' => $version,
				'file'    => '',
			);
		}

		/**
		 * Filters the software the security check matches against the vulnerability feed.
		 *
		 * @since 3.0.0
		 * @param array $installed Type (plugin, theme, core) => slug => list of
		 *                         array( 'name', 'version', 'file' ). `file` is the
		 *                         plugin file relative to the plugins directory, or ''.
		 */
		return apply_filters( 'jp4wc_security_installed_software', $installed );
	}

	/**
	 * Returns the installed software that the vulnerability files list.
	 *
	 * A file that cannot be read is skipped, and a file that turns out to be
	 * damaged keeps what was found before the damage.
	 *
	 * Each affected copy also gets the edition the file's `editions` give it
	 * (since 3.4.2), for display only: the edition decides no match, and the
	 * file may put `editions` after the records.
	 *
	 * @param array<string, string> $files     Type => path of its vulnerability file (decompressed JSON).
	 * @param array                 $installed Installed software, as installed_software() returns it.
	 * @return array<int, array> Each affected copy: type, slug, name, version, file, edition and
	 *                           edition_label (the key and the label of its edition, '' when
	 *                           unknown or without one) and vulnerabilities (normalized
	 *                           records, most severe first).
	 */
	public static function scan( array $files, array $installed ) {
		$items = array();
		foreach ( $files as $type => $path ) {
			if ( empty( $installed[ $type ] ) || ! is_array( $installed[ $type ] ) || ! is_readable( $path ) ) {
				continue;
			}
			list( $found, $editions ) = self::read_file( $type, $path, $installed[ $type ] );

			// After the whole file: the contract lets `editions` come after the records.
			$editions = self::parse_editions( $editions, $type );
			foreach ( $found as $item ) {
				$items[] = self::add_edition( $item, $editions );
			}
		}

		usort(
			$items,
			static function ( $a, $b ) {
				$by_severity = self::rating_rank( $b['vulnerabilities'][0]['rating'] ) <=> self::rating_rank( $a['vulnerabilities'][0]['rating'] );
				return 0 !== $by_severity ? $by_severity : strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $items;
	}

	/**
	 * Reads one vulnerability file: the affected copies and the decoded `editions` member.
	 *
	 * A file that turns out to be damaged keeps what was found before the damage.
	 *
	 * @since 3.4.2
	 *
	 * @param string $type   Software type of the file.
	 * @param string $path   Path of the file (decompressed JSON).
	 * @param array  $wanted Installed copies of the type, by slug.
	 * @return array{0: array<int, array>, 1: mixed} The affected copies, as match_software()
	 *                                               returns them, and `editions` (null when absent).
	 */
	private static function read_file( $type, $path, array $wanted ) {
		$found    = array();
		$editions = null;
		try {
			JP4WC_Security_Feed_Reader::read(
				$path,
				static function ( $key, $json ) use ( &$editions ) {
					if ( 'editions' === $key ) {
						$editions = json_decode( $json, true );
					}
				},
				static function ( $slug, $json ) use ( $type, $wanted, &$found ) {
					if ( ! isset( $wanted[ $slug ] ) || ! is_array( $wanted[ $slug ] ) ) {
						return;
					}
					$records = json_decode( $json, true );
					if ( ! is_array( $records ) ) {
						return;
					}
					foreach ( $wanted[ $slug ] as $software ) {
						$item = self::match_software( $type, $slug, $software, $records );
						if ( null !== $item ) {
							$found[] = $item;
						}
					}
				}
			);
		} catch ( UnexpectedValueException $e ) {
			// The file was checked when it was downloaded; keep what was found.
			return array( $found, $editions );
		}
		return array( $found, $editions );
	}

	/**
	 * Returns the records that affect one installed copy.
	 *
	 * @param string $type     Software type.
	 * @param string $slug     Slug.
	 * @param mixed  $software One entry of installed_software().
	 * @param array  $records  Records listed under the slug.
	 * @return array|null The affected copy, or null when no record affects it.
	 */
	private static function match_software( $type, $slug, $software, array $records ) {
		if ( ! is_array( $software ) || ! isset( $software['version'] ) || ! is_string( $software['version'] ) || '' === $software['version'] ) {
			return null;
		}

		$vulnerabilities = array();
		foreach ( $records as $record ) {
			$record = self::normalize_record( $record, $type, $slug );
			if ( null === $record || isset( $vulnerabilities[ $record['id'] ] ) ) {
				continue;
			}
			if ( self::is_affected( $software['version'], $record['affected_versions'] ) ) {
				unset( $record['affected_versions'] );
				$vulnerabilities[ $record['id'] ] = $record;
			}
		}
		if ( array() === $vulnerabilities ) {
			return null;
		}

		$vulnerabilities = array_values( $vulnerabilities );
		usort(
			$vulnerabilities,
			static function ( $a, $b ) {
				$by_rating = self::rating_rank( $b['rating'] ) <=> self::rating_rank( $a['rating'] );
				return 0 !== $by_rating ? $by_rating : ( (float) $b['score'] <=> (float) $a['score'] );
			}
		);

		return array(
			'type'            => $type,
			'slug'            => (string) $slug,
			'name'            => isset( $software['name'] ) && is_string( $software['name'] ) ? $software['name'] : (string) $slug,
			'version'         => $software['version'],
			'file'            => isset( $software['file'] ) && is_string( $software['file'] ) ? $software['file'] : '',
			'edition'         => '',
			'edition_label'   => '',
			'vulnerabilities' => $vulnerabilities,
		);
	}

	/**
	 * Checks the editions of a vulnerability file and passes them through the filter.
	 *
	 * The software of a slug whose editions are malformed gets no edition.
	 *
	 * @since 3.4.2
	 *
	 * @param mixed  $editions The decoded `editions` member of the file, or null without one.
	 * @param string $type     Software type of the file.
	 * @return array<string, array<string, array{label: string, major: int[]}>> Slug => edition key => edition.
	 */
	private static function parse_editions( $editions, $type ) {
		/**
		 * Filters the editions the security check shows for software whose
		 * products share a slug (the `editions` of the vulnerability file).
		 *
		 * An installed copy is shown as the one edition whose major numbers
		 * hold its version's first number. Editions decide no match.
		 *
		 * @since 3.4.2
		 * @param array  $editions Slug => edition key => array( 'label' => string ('' for none),
		 *                         'major' => int[] ), as the file gives them; slugs whose
		 *                         editions are malformed are left out.
		 * @param string $type     plugin, theme or core.
		 */
		$filtered = apply_filters( 'jp4wc_security_software_editions', self::check_editions( $editions ), $type );
		return self::check_editions( $filtered );
	}

	/**
	 * Keeps the slugs whose editions are well formed.
	 *
	 * @since 3.4.2
	 *
	 * @param mixed $editions Slug => edition key => edition.
	 * @return array<string, array<string, array{label: string, major: int[]}>>
	 */
	private static function check_editions( $editions ) {
		$checked = array();
		if ( ! is_array( $editions ) ) {
			return $checked;
		}
		foreach ( $editions as $slug => $by_key ) {
			$slug_editions = self::check_slug_editions( $by_key );
			if ( null !== $slug_editions ) {
				$checked[ (string) $slug ] = $slug_editions;
			}
		}
		return $checked;
	}

	/**
	 * Checks the editions of one slug.
	 *
	 * @since 3.4.2
	 *
	 * @param mixed $editions Edition key => edition.
	 * @return array<string, array{label: string, major: int[]}>|null Null when one of them is malformed.
	 */
	private static function check_slug_editions( $editions ) {
		if ( ! is_array( $editions ) || array() === $editions ) {
			return null;
		}
		$checked = array();
		$seen    = array();
		foreach ( $editions as $key => $edition ) {
			// json_decode() turns a key such as "1" into an integer.
			$key = (string) $key;
			if ( 1 !== preg_match( self::EDITION_KEY_PATTERN, $key ) || ! is_array( $edition ) ) {
				return null;
			}

			// '' is no label: the checked editions say so, and the filter gets them that way.
			$label = array_key_exists( 'label', $edition ) ? $edition['label'] : '';
			if ( ! is_string( $label ) || 1 !== preg_match( '//u', $label ) || mb_strlen( $label, 'UTF-8' ) > self::EDITION_LABEL_MAX_LENGTH ) {
				return null;
			}

			$majors = array();
			if ( array_key_exists( 'major', $edition ) ) {
				if ( ! is_array( $edition['major'] ) || ! array_is_list( $edition['major'] ) ) {
					return null;
				}
				foreach ( $edition['major'] as $major ) {
					// No two editions of a slug share a number, so a version names one edition at most.
					if ( ! is_int( $major ) || $major < 0 || isset( $seen[ $major ] ) ) {
						return null;
					}
					$seen[ $major ] = true;
					$majors[]       = $major;
				}
			}

			$checked[ $key ] = array(
				'label' => $label,
				'major' => $majors,
			);
		}
		return $checked;
	}

	/**
	 * Sets the edition of an affected copy.
	 *
	 * @since 3.4.2
	 *
	 * @param array $item     Affected copy, as match_software() returns it.
	 * @param array $editions Editions of its type, as parse_editions() returns them.
	 * @return array
	 */
	private static function add_edition( array $item, array $editions ) {
		if ( ! isset( $editions[ $item['slug'] ] ) ) {
			return $item;
		}
		$edition = self::edition_of( $item['version'], $editions[ $item['slug'] ] );
		if ( null !== $edition ) {
			$item['edition']       = $edition;
			$item['edition_label'] = $editions[ $item['slug'] ][ $edition ]['label'];
		}
		return $item;
	}

	/**
	 * Returns the one edition whose major numbers hold a version's first number.
	 *
	 * @since 3.4.2
	 *
	 * @param string $version  Installed version.
	 * @param array  $editions Edition key => edition, as check_slug_editions() returns them.
	 * @return string|null
	 */
	private static function edition_of( $version, array $editions ) {
		if ( 1 !== preg_match( '/^([0-9]{1,15})(?:\.|$)/D', $version, $match ) ) {
			return null;
		}
		$found = array();
		foreach ( $editions as $key => $edition ) {
			if ( in_array( (int) $match[1], $edition['major'], true ) ) {
				$found[] = (string) $key;
			}
		}
		return 1 === count( $found ) ? $found[0] : null;
	}

	/**
	 * Checks one record and keeps the fields the security check uses.
	 *
	 * The feed is not checked against its JSON Schema here (contract README):
	 * a record is skipped when a value this method uses is missing or of the
	 * wrong kind, or is a value the contract does not define.
	 *
	 * @param mixed  $record Decoded record.
	 * @param string $type   Type of the file the record comes from.
	 * @param string $slug   Slug the record is listed under.
	 * @return array|null id, title, reference, rating ('' without CVSS), score
	 *                    (null without CVSS), patched, patched_versions and
	 *                    affected_versions; null to skip the record.
	 */
	public static function normalize_record( $record, $type, $slug ) {
		if ( ! is_array( $record ) || ! isset( $record['software'] ) || ! is_array( $record['software'] ) ) {
			return null;
		}
		$software = $record['software'];
		if ( ! isset( $software['type'], $software['slug'] ) || $type !== $software['type'] || (string) $slug !== $software['slug'] ) {
			return null;
		}
		if ( ! isset( $record['id'] ) || ! is_string( $record['id'] ) || 1 !== preg_match( '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/D', $record['id'] ) ) {
			return null;
		}
		if ( ! isset( $record['title'] ) || ! is_string( $record['title'] ) || '' === $record['title'] ) {
			return null;
		}
		if ( ! isset( $record['reference'] ) || ! self::is_https_url( $record['reference'] ) ) {
			return null;
		}

		$ranges = self::normalize_ranges( isset( $record['affected_versions'] ) ? $record['affected_versions'] : null );
		if ( null === $ranges ) {
			return null;
		}

		$rating = '';
		$score  = null;
		if ( isset( $record['cvss'] ) ) {
			$cvss = $record['cvss'];
			if ( ! is_array( $cvss ) || ! isset( $cvss['rating'] ) || ! in_array( $cvss['rating'], self::RATINGS, true ) ) {
				return null;
			}
			// A CVSS object always has a score from 0 to 10 in the contract.
			if ( ! isset( $cvss['score'] ) || ! ( is_int( $cvss['score'] ) || is_float( $cvss['score'] ) ) || $cvss['score'] < 0 || $cvss['score'] > 10 ) {
				return null;
			}
			$rating = $cvss['rating'];
			$score  = (float) $cvss['score'];
		}

		// The notice shows these as the fix: a wrong kind of value must not read as "no fix".
		if ( ! isset( $record['patched'] ) || ! is_bool( $record['patched'] ) ) {
			return null;
		}
		if ( ! isset( $record['patched_versions'] ) || ! is_array( $record['patched_versions'] ) || ! array_is_list( $record['patched_versions'] ) ) {
			return null;
		}
		foreach ( $record['patched_versions'] as $version ) {
			if ( ! is_string( $version ) || 1 !== preg_match( '/^\S+$/D', $version ) ) {
				return null;
			}
		}

		return array(
			'id'                => strtolower( $record['id'] ),
			'title'             => $record['title'],
			'reference'         => $record['reference'],
			'rating'            => $rating,
			'score'             => $score,
			'patched'           => $record['patched'],
			'patched_versions'  => $record['patched_versions'],
			'affected_versions' => $ranges,
		);
	}

	/**
	 * Checks the version ranges of a record.
	 *
	 * @param mixed $ranges `affected_versions` of a record.
	 * @return array|null The ranges, or null when one of them is malformed.
	 */
	private static function normalize_ranges( $ranges ) {
		if ( ! is_array( $ranges ) || array() === $ranges ) {
			return null;
		}
		$result = array();
		foreach ( $ranges as $range ) {
			if ( ! is_array( $range ) || ! isset( $range['from_version'], $range['to_version'], $range['from_inclusive'], $range['to_inclusive'] ) ) {
				return null;
			}
			foreach ( array( 'from_version', 'to_version' ) as $key ) {
				if ( ! is_string( $range[ $key ] ) || 1 !== preg_match( '/^\S+$/D', $range[ $key ] ) ) {
					return null;
				}
			}
			if ( ! is_bool( $range['from_inclusive'] ) || ! is_bool( $range['to_inclusive'] ) ) {
				return null;
			}
			$result[] = array(
				'from_version'   => $range['from_version'],
				'from_inclusive' => $range['from_inclusive'],
				'to_version'     => $range['to_version'],
				'to_inclusive'   => $range['to_inclusive'],
			);
		}
		return $result;
	}

	/**
	 * Whether a version lies in one of the ranges.
	 *
	 * The rule of the contract (and of Wordfence Intelligence V3): `*` is no
	 * bound, and each bound is compared with version_compare().
	 *
	 * @param string $version Installed version.
	 * @param array  $ranges  Ranges as normalize_record() returns them.
	 * @return bool
	 */
	public static function is_affected( $version, array $ranges ) {
		if ( ! is_string( $version ) || '' === $version ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			$from = $range['from_version'];
			$to   = $range['to_version'];

			$above_from = '*' === $from
				|| version_compare( $from, $version, '<' )
				|| ( $range['from_inclusive'] && version_compare( $from, $version, '==' ) );
			$below_to   = '*' === $to
				|| version_compare( $version, $to, '<' )
				|| ( $range['to_inclusive'] && version_compare( $version, $to, '==' ) );

			if ( $above_from && $below_to ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the highest rating among the affected copies.
	 *
	 * @param array $items Affected copies, as scan() returns them.
	 * @return string A rating of RATINGS, or '' when no record has one.
	 */
	public static function max_rating( array $items ) {
		$max = '';
		foreach ( $items as $item ) {
			foreach ( $item['vulnerabilities'] as $vulnerability ) {
				if ( self::rating_rank( $vulnerability['rating'] ) > self::rating_rank( $max ) ) {
					$max = $vulnerability['rating'];
				}
			}
		}
		return $max;
	}

	/**
	 * Returns the rank of a rating: -1 for none, then 0 (None) to 4 (Critical).
	 *
	 * @param string $rating Rating.
	 * @return int
	 */
	public static function rating_rank( $rating ) {
		$rank = array_search( $rating, self::RATINGS, true );
		return false === $rank ? -1 : $rank;
	}

	/**
	 * Whether a value is an https URL, as the contract defines it.
	 *
	 * @param mixed $url Value.
	 * @return bool
	 */
	public static function is_https_url( $url ) {
		return is_string( $url ) && strlen( $url ) <= 2048 && 1 === preg_match( '~^https://[^\s/?#]+\S*$~D', $url );
	}
}
