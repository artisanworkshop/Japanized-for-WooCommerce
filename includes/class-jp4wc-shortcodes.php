<?php
/**
 * Japanized for WooCommerce
 * Shortcodes
 *
 * @version     2.5.12
 * @package     Japanized_For_WooCommerce
 * @author      Artisan Workshop
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * WooCommerce Shortcodes class.
 */
class JP4WC_Shortcodes {

	/**
	 * __construct function.
	 *
	 * @access public
	 * @return void
	 */
	public function __construct() {
		$this->init();
	}
	/**
	 * Init shortcodes.
	 */
	public static function init() {
		$shortcodes = array(
			'jp4wc_law' => __CLASS__ . '::jp4wc_law',
		);

		foreach ( $shortcodes as $shortcode => $function ) {
			add_shortcode( apply_filters( "{$shortcode}_jp4wc_shortcode_tag", $shortcode ), $function ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- hook name is dynamically built with jp4wc_-prefixed shortcode keys
		}
	}

	/**
	 * Returns the items of the notation, in the order of the table.
	 *
	 * Keyed by the setting name without the wc4jp- prefix. The items that are
	 * not required are left out of the notice of empty items.
	 *
	 * @since 3.5.0
	 * @return array<string, array{label: string, required: bool}>
	 */
	public static function law_items() {
		return array(
			'law-shop-name'    => array(
				'label'    => __( 'Shop Name', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-company-name' => array(
				'label'    => __( 'Sales company name (company name)', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-owner-name'   => array(
				'label'    => __( 'Owner Name', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-manager-name' => array(
				'label'    => __( 'Manager Name', 'woocommerce-for-japan' ),
				'required' => false,
			),
			'law-location'     => array(
				'label'    => __( 'Location', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-contact'      => array(
				'label'    => __( 'Contact', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-tel'          => array(
				'label'    => __( 'Telephone', 'woocommerce-for-japan' ),
				'required' => false,
			),
			'law-price'        => array(
				'label'    => __( 'Selling price', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-payment'      => array(
				'label'    => __( 'Payment method', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-purchase'     => array(
				'label'    => __( 'Product purchase method', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-delivery'     => array(
				'label'    => __( 'Product delivery time', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-cost'         => array(
				'label'    => __( 'Costs other than product charges', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-return'       => array(
				'label'    => __( 'Returns / Cancellations', 'woocommerce-for-japan' ),
				'required' => true,
			),
			'law-special'      => array(
				'label'    => __( 'Special conditions', 'woocommerce-for-japan' ),
				'required' => false,
			),
		);
	}

	/**
	 * Returns the required items for the Commercial Law tab of the settings screen.
	 *
	 * @since 3.5.0
	 * @return array<int, array{key: string, label: string}>
	 */
	public static function required_law_items() {
		$items = array();
		foreach ( self::law_items() as $key => $item ) {
			if ( $item['required'] ) {
				$items[] = array(
					'key'   => $key,
					'label' => $item['label'],
				);
			}
		}
		return $items;
	}

	/**
	 * Returns the saved value of an item, or '' when it is empty.
	 *
	 * @since 3.5.0
	 * @param string $key Setting name without the wc4jp- prefix.
	 * @return string
	 */
	private static function law_value( $key ) {
		$value = get_option( 'wc4jp-' . $key );
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		// Spaces around the value are dropped, ideographic and no-break spaces
		// too, as the settings screen does with String.prototype.trim(); "0" is
		// a value. Invalid UTF-8 makes preg_replace() return null.
		$trimmed = preg_replace( '/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', (string) $value );
		return null === $trimmed ? trim( (string) $value ) : $trimmed;
	}

	/**
	 * Returns the HTML of a value for its table cell.
	 *
	 * The value passes through wp_kses(), then each line break entered in the
	 * field gets a <br /> in front of it, so the table breaks the line where the
	 * field does (#374). It is done after wp_kses(), which rebuilds the tags, so
	 * a tag written over several lines stays one tag. Line breaks inside a tag
	 * are left as they are, and so is a line that already ends with <br>: up to
	 * 3.4.x such a line was the only way to break one, and it keeps one break.
	 * The line breaks are matched byte by byte, without \R or the u modifier, so
	 * neither the bytes of other characters nor invalid UTF-8 can change them.
	 *
	 * @since 3.5.0
	 * @param string                              $value        The value, trimmed.
	 * @param array<string, array<string, mixed>> $allowed_html Tags allowed in the value.
	 * @return string
	 */
	private static function law_cell( $value, $allowed_html ) {
		$html = wp_kses( $value, $allowed_html );
		$cell = preg_replace_callback(
			'/<br\s*\/?>[ \t]*(?:\r\n|\r|\n)|<[^>]*>|(\r\n|\r|\n)/i',
			static function ( $matches ) {
				return isset( $matches[1] ) ? '<br />' . $matches[1] : $matches[0];
			},
			$html
		);
		return null === $cell ? $html : $cell;
	}

	/**
	 * Shortcode [jp4wc_law]: the notation based on the Specified Commercial Transactions Law.
	 *
	 * Visitors see the items entered. Users who can manage WooCommerce also see
	 * the required items that are empty, above the table (#375). A line break
	 * entered in a field breaks the line in the table too (#374).
	 *
	 * @return string
	 */
	public static function jp4wc_law() {
		$allowed_html = array(
			'a'      => array(
				'href'   => array(),
				'target' => array(),
			),
			'br'     => array(),
			'strong' => array(),
			'b'      => array(),
		);
		$rows         = '';
		$missing      = array();
		foreach ( self::law_items() as $key => $item ) {
			$value = self::law_value( $key );
			if ( '' !== $value ) {
				$rows .= '        <tr><th>' . esc_html( $item['label'] ) . '</th><td>' . self::law_cell( $value, $allowed_html ) . '</td></tr>' . "\n";
			} elseif ( $item['required'] ) {
				$missing[] = $item['label'];
			}
		}

		$content = '';
		if ( $missing && current_user_can( 'manage_woocommerce' ) ) {
			$content = self::missing_items_notice( $missing );
		}
		if ( '' !== $rows ) {
			$content .= '<div class="jp4wc-law"><table class="wp-block-table is-style-stripes">
    <tbody>
' . $rows . '    </tbody>
</table></div>';
		}
		return $content;
	}

	/**
	 * Returns the notice of the required items that are empty, for store managers.
	 *
	 * @since 3.5.0
	 * @param string[] $missing Labels of the empty items.
	 * @return string
	 */
	private static function missing_items_notice( $missing ) {
		$build = static function () use ( $missing ) {
			$notice  = '<div class="jp4wc-law-notice" role="note"><p>';
			$notice .= esc_html__( 'The following required items of "Notation based on the Specified Commercial Transactions Law" are empty, so the table leaves them out. Only users who can manage WooCommerce see this message.', 'woocommerce-for-japan' );
			$notice .= '</p><ul>';
			foreach ( $missing as $label ) {
				$notice .= '<li>' . esc_html( $label ) . '</li>';
			}
			$notice .= '</ul><p><a href="' . esc_url( admin_url( 'admin.php?page=jp4wc-settings&tab=law' ) ) . '">';
			$notice .= esc_html__( 'Enter them on the Commercial Law tab of the JP4WC settings', 'woocommerce-for-japan' );
			$notice .= '</a></p></div>';
			return $notice;
		};
		// During an update, the previous version's main file can lack the helper.
		return function_exists( 'jp4wc_with_bundled_translation' ) ? jp4wc_with_bundled_translation( $build ) : $build();
	}
}
new JP4WC_Shortcodes();
