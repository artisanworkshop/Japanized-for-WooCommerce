<?php
/**
 * Admin notice of the security check.
 *
 * @package Japanized_For_WooCommerce
 * @since 3.0.0
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-jp4wc-security-feed.php';

/**
 * JP4WC_Security_Notice
 *
 * Tells the users who manage WooCommerce which installed software has known
 * vulnerabilities (and when the vulnerability data is out of date). A user who
 * closes the notice does not see it again until the findings change.
 */
class JP4WC_Security_Notice {

	/**
	 * User meta with the fingerprint of the findings the user closed the notice for.
	 */
	const DISMISSED_META = 'jp4wc_security_notice_dismissed';

	/**
	 * Ajax action and nonce action of closing the notice.
	 */
	const AJAX_ACTION = 'jp4wc_security_notice_dismiss';

	/**
	 * Handle of the inline script and style.
	 */
	const HANDLE = 'jp4wc-security-notice';

	/**
	 * Records listed in the notice; the rest are counted.
	 */
	const MAX_RECORDS = 20;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_dismiss' ) );
	}

	/**
	 * Returns what the notice shows to the current user.
	 *
	 * @return array|null Null when no notice is shown. Otherwise findings (null
	 *                    when no data could be downloaded), stale and fingerprint.
	 */
	public static function get_view() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! JP4WC_Security_Feed::is_enabled() ) {
			return null;
		}
		$findings = JP4WC_Security_Feed::get_findings();
		if ( null === $findings ) {
			// No data yet: say so once the syncs have failed for days, or the check would stay silent.
			if ( ! JP4WC_Security_Feed::is_unavailable() ) {
				return null;
			}
			$fingerprint = sha1( 'unavailable' );
			$stale       = false;
		} else {
			$stale = JP4WC_Security_Feed::is_stale( $findings );
			if ( array() === $findings['items'] && ! $stale ) {
				return null;
			}
			$fingerprint = self::fingerprint( $findings['items'], $stale );
		}

		if ( get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) === $fingerprint ) {
			return null;
		}

		return array(
			'findings'    => $findings,
			'stale'       => $stale,
			'fingerprint' => $fingerprint,
		);
	}

	/**
	 * Identifies what the notice reports: the affected copies, everything it
	 * shows of their records, and whether the data is out of date. A record
	 * whose severity or fix changes shows the closed notice again.
	 *
	 * @param array $items Affected copies.
	 * @param bool  $stale Whether the data is out of date.
	 * @return string SHA-1 in hex.
	 */
	public static function fingerprint( array $items, $stale ) {
		$keys = array();
		foreach ( $items as $item ) {
			foreach ( $item['vulnerabilities'] as $vulnerability ) {
				$keys[] = (string) wp_json_encode(
					array(
						$item['type'],
						$item['slug'],
						$item['name'],
						$item['version'],
						$vulnerability['id'],
						$vulnerability['title'],
						$vulnerability['reference'],
						$vulnerability['rating'],
						$vulnerability['patched'],
						$vulnerability['patched_versions'],
					)
				);
			}
		}
		sort( $keys );
		$keys[] = $stale ? 'stale' : 'fresh';
		return sha1( implode( "\n", $keys ) );
	}

	/**
	 * Adds the script that remembers a closed notice, when the notice is shown.
	 */
	public static function enqueue() {
		if ( null === self::get_view() ) {
			return;
		}

		wp_register_style( self::HANDLE, false, array(), JP4WC_VERSION );
		wp_enqueue_style( self::HANDLE );
		wp_add_inline_style(
			self::HANDLE,
			'.jp4wc-security-notice .jp4wc-sn-row{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;padding:8px 0}'
			. '.jp4wc-security-notice .jp4wc-sn-text{flex:1 1 20em;min-width:0;display:flex;flex-wrap:wrap;align-items:center;gap:4px 10px;line-height:1.5}'
			. '.jp4wc-security-notice .jp4wc-sn-badges{display:inline-flex;flex-wrap:wrap;gap:4px}'
			. '.jp4wc-security-notice .jp4wc-sn-sev{display:inline-block;box-sizing:border-box;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:600;line-height:1.6;white-space:nowrap;text-align:center;background:#dba617;color:#1d2327}'
			. '.jp4wc-security-notice .jp4wc-sn-sev.is-critical{background:#8a2424;color:#fff}'
			. '.jp4wc-security-notice .jp4wc-sn-sev.is-high{background:#d63638;color:#fff}'
			. '.jp4wc-security-notice .jp4wc-sn-sev.is-low{background:#f0f0f1}'
			. '.jp4wc-security-notice--critical{border-left-color:#8a2424}'
			. '.jp4wc-security-notice .jp4wc-sn-act{display:inline-flex;align-items:center;gap:4px;padding:1px 8px;border-radius:3px;background:#8a2424;color:#fff;font-size:12px;font-weight:700;line-height:1.7;white-space:nowrap}'
			. '.jp4wc-security-notice .jp4wc-sn-act svg{width:14px;height:14px;fill:currentColor}'
			. '.jp4wc-security-notice p.jp4wc-sn-note{margin:-2px 0 8px;padding:0;font-size:12px;color:#646970}'
			. '.jp4wc-security-notice .jp4wc-sn-types{margin:0 0 8px;padding-top:5px;border-top:1px solid #e4e5e7}'
			. '.jp4wc-security-notice .jp4wc-sn-type>summary{list-style:none;cursor:pointer;display:flex;flex-wrap:wrap;align-items:baseline;gap:2px 10px;padding:3px 0}'
			. '.jp4wc-security-notice .jp4wc-sn-type>summary::-webkit-details-marker{display:none}'
			. '.jp4wc-security-notice .jp4wc-sn-type>summary::before{content:"\25B8";width:1em;color:#2271b1}'
			. '.jp4wc-security-notice .jp4wc-sn-type[open]>summary::before{content:"\25BE"}'
			. '.jp4wc-security-notice .jp4wc-sn-type>summary .jp4wc-sn-sev{min-width:3.4em}'
			. '.jp4wc-security-notice .jp4wc-sn-type>summary strong{min-width:9em}'
			. '.jp4wc-security-notice .jp4wc-sn-type.is-critical{margin:0 -6px;padding:0 6px;border-radius:3px;background:rgba(138,36,36,.09)}'
			. '.jp4wc-security-notice .jp4wc-sn-meta{color:#646970}'
			. '.jp4wc-security-notice .jp4wc-sn-nofix{color:#8a2424;font-weight:600}'
			. '.jp4wc-security-notice .jp4wc-sn-body{padding:0 0 10px 1.6em}'
			. '.jp4wc-security-notice .jp4wc-sn-body h4{margin:8px 0 5px;font-size:13px}'
			. '.jp4wc-security-notice .jp4wc-sn-edition{font-weight:400;color:#50575e}'
			. '.jp4wc-security-notice .jp4wc-sn-records{margin:0;padding:0;list-style:none}'
			. '.jp4wc-security-notice .jp4wc-sn-records li{display:flex;gap:10px;align-items:baseline;margin:0 0 5px}'
			. '.jp4wc-security-notice .jp4wc-sn-records .jp4wc-sn-sev{flex:0 0 auto;min-width:3.4em}'
			. '.jp4wc-security-notice .jp4wc-sn-records li>span:last-child{min-width:0}'
			. '.jp4wc-security-notice .jp4wc-security-credits details{margin:0 0 .5em}'
			// The credits belong to the records, which show when a row is open. A browser without :has() always shows them.
			. '@supports selector(:has(a)){.jp4wc-security-notice:not(:has(.jp4wc-sn-type[open])) .jp4wc-security-credits{display:none}}'
		);

		wp_register_script( self::HANDLE, false, array(), JP4WC_VERSION, true );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, self::script() );
	}

	/**
	 * Returns the script that sends the fingerprint of a closed notice.
	 *
	 * Static: the values it sends are read from the notice's data attributes.
	 *
	 * @return string
	 */
	private static function script() {
		return <<<'JS'
document.addEventListener( 'click', function ( event ) {
	var button = event.target.closest ? event.target.closest( '.jp4wc-security-notice .notice-dismiss' ) : null;
	if ( ! button || ! window.ajaxurl || ! window.fetch ) {
		return;
	}
	var notice = button.closest( '.jp4wc-security-notice' );
	var body = new URLSearchParams();
	body.append( 'action', notice.getAttribute( 'data-action' ) );
	body.append( 'nonce', notice.getAttribute( 'data-nonce' ) );
	body.append( 'fingerprint', notice.getAttribute( 'data-fingerprint' ) );
	window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } );
} );
JS;
	}

	/**
	 * Prints the notice, with the strings the WordPress.org language pack lacks
	 * taken from the bundled translation.
	 */
	public static function render() {
		jp4wc_with_bundled_translation( Closure::fromCallable( array( __CLASS__, 'print_notice' ) ) );
	}

	/**
	 * Prints the notice (through render()).
	 *
	 * One row sums up the findings; below it, one closed row for each kind of
	 * software (WordPress, plugins, themes) opens to the records (#340).
	 */
	private static function print_notice() {
		$view = self::get_view();
		if ( null === $view ) {
			return;
		}
		$findings = $view['findings'];
		$items    = null !== $findings ? $findings['items'] : array();
		$severe   = null !== $findings && JP4WC_Security_Scanner::rating_rank( $findings['max_severity'] ) >= JP4WC_Security_Scanner::rating_rank( 'High' );
		$counts   = self::severity_counts( $items );
		$critical = $counts['critical'] > 0;

		printf(
			'<div class="notice %1$s is-dismissible jp4wc-security-notice%2$s" data-action="%3$s" data-nonce="%4$s" data-fingerprint="%5$s">',
			esc_attr( $severe ? 'notice-error' : 'notice-warning' ),
			esc_attr( $critical ? ' jp4wc-security-notice--critical' : '' ),
			esc_attr( self::AJAX_ACTION ),
			esc_attr( wp_create_nonce( self::AJAX_ACTION ) ),
			esc_attr( $view['fingerprint'] )
		);

		echo '<div class="jp4wc-sn-row"><div class="jp4wc-sn-text">';
		if ( $critical ) {
			echo '<span class="jp4wc-sn-act"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path fill-rule="evenodd" d="M10 1.5.8 18h18.4L10 1.5zM9 7.5h2V13H9V7.5zm0 7h2v2H9v-2z"/></svg>' . esc_html__( 'Act now', 'woocommerce-for-japan' ) . '</span>';
		}
		echo '<strong>' . esc_html__( 'Japanized for WooCommerce security check', 'woocommerce-for-japan' ) . '</strong>';
		if ( null === $findings ) {
			echo '<span>' . esc_html(
				sprintf(
					/* translators: %s: host name of the vulnerability feed, e.g. wc.artws.info */
					__( 'The vulnerability data could not be downloaded, so the installed plugins, themes and WordPress are not being checked. Make sure this server can connect to %s, or turn off "Security check" on the Security tab.', 'woocommerce-for-japan' ),
					(string) wp_parse_url( JP4WC_Security_Feed::base_url(), PHP_URL_HOST )
				)
			) . '</span>';
		} elseif ( array() === $items ) {
			echo '<span>' . esc_html( self::stale_text() ) . '</span>';
		} else {
			$count = (int) $findings['count'];
			echo '<span>' . esc_html(
				sprintf(
					/* translators: %d: number of vulnerabilities */
					_n( '%d known vulnerability found', '%d known vulnerabilities found', $count, 'woocommerce-for-japan' ),
					$count
				)
			) . '</span><span class="jp4wc-sn-badges">';
			$labels = self::severity_labels();
			foreach ( $counts as $severity => $number ) {
				if ( $number > 0 ) {
					self::render_badge( $severity, $labels[ $severity ] . ' ' . number_format_i18n( $number ) );
				}
			}
			echo '</span>';
		}
		printf(
			'</div><a class="button button-primary" href="%1$s">%2$s</a></div>',
			esc_url( self::tab_url() ),
			esc_html__( 'Open the Security tab', 'woocommerce-for-japan' )
		);

		if ( array() !== $items ) {
			if ( $view['stale'] ) {
				echo '<p class="jp4wc-sn-note">' . esc_html( self::stale_text() ) . '</p>';
			}
			self::render_types( $items );
			// The records are shown in the rows above, so their credits come with them.
			self::render_credits( $findings );
		}

		echo '</div>';
	}

	/**
	 * Returns the sentence about out-of-date vulnerability data.
	 *
	 * @since 3.2.1
	 *
	 * @return string
	 */
	private static function stale_text() {
		return __( 'The vulnerability data has not been updated for a while, so vulnerabilities disclosed since then are not checked.', 'woocommerce-for-japan' );
	}

	/**
	 * Returns the severity a rating is shown as: the four the Security tab uses
	 * (ratingSeverity() in security-labels.js), so both count the same.
	 *
	 * @since 3.2.1
	 *
	 * @param string $rating Rating of a record, '' without CVSS.
	 * @return string critical, high, medium or low.
	 */
	public static function severity_key( $rating ) {
		switch ( $rating ) {
			case 'Critical':
				return 'critical';
			case 'High':
				return 'high';
			case 'Low':
			case 'None':
				return 'low';
			default:
				return 'medium';
		}
	}

	/**
	 * Counts the records of the affected copies by severity.
	 *
	 * @since 3.2.1
	 *
	 * @param array $items Affected copies.
	 * @return array<string, int> Severity => number of records, most severe first.
	 */
	public static function severity_counts( array $items ) {
		$counts = array(
			'critical' => 0,
			'high'     => 0,
			'medium'   => 0,
			'low'      => 0,
		);
		foreach ( $items as $item ) {
			foreach ( $item['vulnerabilities'] as $vulnerability ) {
				++$counts[ self::severity_key( $vulnerability['rating'] ) ];
			}
		}
		return $counts;
	}

	/**
	 * Returns the names of the severities.
	 *
	 * @since 3.2.1
	 *
	 * @return array<string, string> Severity => name.
	 */
	private static function severity_labels() {
		return array(
			'critical' => _x( 'Critical', 'vulnerability severity', 'woocommerce-for-japan' ),
			'high'     => _x( 'High', 'vulnerability severity', 'woocommerce-for-japan' ),
			'medium'   => _x( 'Medium', 'vulnerability severity', 'woocommerce-for-japan' ),
			'low'      => _x( 'Low', 'vulnerability severity', 'woocommerce-for-japan' ),
		);
	}

	/**
	 * Orders copies and their records by the severities the notice shows.
	 *
	 * The scanner orders by rating, where a record without CVSS comes after
	 * None; the notice shows it as Medium, so it would come after Low records
	 * and could fall past the MAX_RECORDS cut of its row. usort() is stable
	 * (PHP 8), so the scanner's order stays within a severity.
	 *
	 * @since 3.2.1
	 *
	 * @param array $copies Affected copies of one kind.
	 * @return array The copies, most severe first, each with its records most severe first.
	 */
	private static function sort_by_severity( array $copies ) {
		$order = array_flip( array( 'critical', 'high', 'medium', 'low' ) );
		$rank  = static function ( array $vulnerability ) use ( $order ) {
			return $order[ self::severity_key( $vulnerability['rating'] ) ];
		};
		foreach ( $copies as &$copy ) {
			usort(
				$copy['vulnerabilities'],
				static function ( $a, $b ) use ( $rank ) {
					return $rank( $a ) <=> $rank( $b );
				}
			);
		}
		unset( $copy );
		usort(
			$copies,
			static function ( $a, $b ) use ( $rank ) {
				return $rank( $a['vulnerabilities'][0] ) <=> $rank( $b['vulnerabilities'][0] );
			}
		);
		return $copies;
	}

	/**
	 * Prints a severity badge.
	 *
	 * @since 3.2.1
	 *
	 * @param string $severity critical, high, medium or low.
	 * @param string $text     Text of the badge.
	 */
	private static function render_badge( $severity, $text ) {
		printf( '<span class="jp4wc-sn-sev is-%1$s">%2$s</span>', esc_attr( $severity ), esc_html( $text ) );
	}

	/**
	 * Prints one closed row for each kind of software that is affected. A row
	 * opens to the affected copies and their records.
	 *
	 * @since 3.2.1
	 *
	 * @param array $items Affected copies, most severe first.
	 */
	private static function render_types( array $items ) {
		$types  = array(
			'core'   => _x( 'WordPress core', 'security notice', 'woocommerce-for-japan' ),
			'plugin' => _x( 'Plugins', 'security notice', 'woocommerce-for-japan' ),
			'theme'  => _x( 'Themes', 'security notice', 'woocommerce-for-japan' ),
		);
		$labels = self::severity_labels();
		$no_fix = __( 'No fix', 'woocommerce-for-japan' );

		echo '<div class="jp4wc-sn-types">';
		foreach ( $types as $type => $name ) {
			$copies = array();
			foreach ( $items as $item ) {
				if ( $type === $item['type'] ) {
					$copies[] = $item;
				}
			}
			if ( array() === $copies ) {
				continue;
			}
			$copies = self::sort_by_severity( $copies );

			$counts  = self::severity_counts( $copies );
			$count   = array_sum( $counts );
			$worst   = 'low';
			$unfixed = 0;
			foreach ( $counts as $severity => $number ) {
				if ( $number > 0 ) {
					$worst = $severity;
					break;
				}
			}
			foreach ( $copies as $copy ) {
				if ( in_array( false, wp_list_pluck( $copy['vulnerabilities'], 'patched' ), true ) ) {
					++$unfixed;
				}
			}

			$single = 'core' === $type && 1 === count( $copies );
			$meta   = array(
				$single
					? esc_html( $copies[0]['version'] )
					/* translators: %d: number of plugins or themes */
					: esc_html( sprintf( _n( '%d item', '%d items', count( $copies ), 'woocommerce-for-japan' ), count( $copies ) ) ),
				/* translators: %d: number of vulnerabilities */
				esc_html( sprintf( _n( '%d vulnerability', '%d vulnerabilities', $count, 'woocommerce-for-japan' ), $count ) ),
			);
			if ( $unfixed > 0 ) {
				$meta[] = '<span class="jp4wc-sn-nofix">' . esc_html(
					$single
						? $no_fix
						/* translators: %d: number of plugins or themes with a vulnerability that has no fixed version */
						: sprintf( __( 'No fix: %d', 'woocommerce-for-japan' ), $unfixed )
				) . '</span>';
			}

			printf( '<details class="jp4wc-sn-type%s"><summary>', esc_attr( 'critical' === $worst ? ' is-critical' : '' ) );
			self::render_badge( $worst, $labels[ $worst ] );
			echo '<strong>' . esc_html( $name ) . '</strong><span class="jp4wc-sn-meta">' . implode( ' &middot; ', $meta ) . '</span></summary><div class="jp4wc-sn-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each part is escaped where $meta is built.

			$shown = 0;
			foreach ( $copies as $copy ) {
				if ( $shown >= self::MAX_RECORDS ) {
					break;
				}
				echo '<h4>' . esc_html( $copy['name'] . ' ' . $copy['version'] );
				// The edition of a product that shares the slug with another (since 3.4.2; earlier findings have none).
				if ( isset( $copy['edition_label'] ) && is_string( $copy['edition_label'] ) && '' !== $copy['edition_label'] ) {
					printf(
						' <span class="jp4wc-sn-edition">%s</span>',
						/* translators: %s: name of the edition of a plugin, such as "UpdraftPlus (updraftplus.com / Premium)" */
						esc_html( sprintf( _x( 'Edition: %s', 'security notice', 'woocommerce-for-japan' ), $copy['edition_label'] ) )
					);
				}
				echo '</h4><ul class="jp4wc-sn-records">';
				foreach ( $copy['vulnerabilities'] as $vulnerability ) {
					if ( $shown >= self::MAX_RECORDS ) {
						break;
					}
					++$shown;
					$severity = self::severity_key( $vulnerability['rating'] );
					echo '<li>';
					self::render_badge( $severity, $labels[ $severity ] );
					// The data license asks for a link to the record wherever it is shown.
					printf(
						'<span><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>%3$s</span></li>',
						esc_url( $vulnerability['reference'] ),
						esc_html( $vulnerability['title'] ),
						$vulnerability['patched'] ? '' : ' <span class="jp4wc-sn-nofix">' . esc_html( $no_fix ) . '</span>'
					);
				}
				echo '</ul>';
			}
			if ( $count > $shown ) {
				$more = $count - $shown;
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %d: number of vulnerabilities not listed */
						_n( 'and %d more', 'and %d more', $more, 'woocommerce-for-japan' ),
						$more
					)
				) . '</p>';
			}
			echo '</div></details>';
		}
		echo '</div>';
	}

	/**
	 * Returns the URL of the Security tab of the JP4WC settings, which shows
	 * the findings in full and links each affected copy to where it is updated.
	 *
	 * @return string
	 */
	public static function tab_url() {
		return add_query_arg(
			array(
				'page' => 'jp4wc-settings',
				'tab'  => 'security',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Prints the credit line and the copyright notices of the data, as its license asks.
	 *
	 * @param array $findings Findings.
	 */
	private static function render_credits( array $findings ) {
		echo '<div class="jp4wc-security-credits">';
		if ( isset( $findings['attribution'] ) && is_string( $findings['attribution'] ) && '' !== $findings['attribution'] ) {
			echo '<p class="description">' . esc_html( $findings['attribution'] ) . '</p>';
		}
		if ( isset( $findings['copyrights'] ) && is_array( $findings['copyrights'] ) ) {
			foreach ( $findings['copyrights'] as $copyright ) {
				printf(
					'<details><summary>%1$s</summary><p>%2$s</p><p><a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a></p></details>',
					esc_html( $copyright['notice'] ),
					esc_html( $copyright['license'] ),
					esc_url( $copyright['license_url'] ),
					esc_html__( 'License', 'woocommerce-for-japan' )
				);
			}
		}
		echo '</div>';
	}

	/**
	 * Remembers that the current user closed the notice (Ajax).
	 */
	public static function ajax_dismiss() {
		check_ajax_referer( self::AJAX_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( null, 403 );
		}
		$fingerprint = isset( $_POST['fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['fingerprint'] ) ) : '';
		if ( 1 !== preg_match( '/^[0-9a-f]{40}$/D', $fingerprint ) ) {
			wp_send_json_error( null, 400 );
		}
		update_user_meta( get_current_user_id(), self::DISMISSED_META, $fingerprint );
		wp_send_json_success();
	}
}

JP4WC_Security_Notice::init();
