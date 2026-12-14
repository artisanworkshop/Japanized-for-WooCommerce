/**
 * Law Settings Component
 */
import { __ } from '@wordpress/i18n';
import {
	PanelBody,
	PanelRow,
	TextControl,
	TextareaControl,
	Button,
	Notice,
	ExternalLink,
} from '@wordpress/components';
import { useState, useEffect, useRef } from '@wordpress/element';
import { useCopyToClipboard } from '@wordpress/compose';
import { speak } from '@wordpress/a11y';

const LAW_SHORTCODE = '[jp4wc_law]';

// The Consumer Affairs Agency's guide to the mail-order rules. It suggests
// nothing, so it carries no campaign parameters.
const LAW_GUIDE_URL = 'https://www.no-trouble.caa.go.jp/what/mailorder/';

/**
 * How to show the items on a page: the shortcode with a button that copies it,
 * the HTML the fields take and the guide to the law (#377).
 *
 * The HTML the sentence names is the one JP4WC_Shortcodes::jp4wc_law() keeps.
 */
const LawIntro = () => {
	const [ copied, setCopied ] = useState( false );
	const timer = useRef();

	useEffect( () => () => clearTimeout( timer.current ), [] );

	const copyRef = useCopyToClipboard( LAW_SHORTCODE, () => {
		setCopied( true );
		speak( __( 'Shortcode copied', 'woocommerce-for-japan' ) );
		clearTimeout( timer.current );
		timer.current = setTimeout( () => setCopied( false ), 3000 );
	} );

	return (
		<div className="jp4wc-law-intro">
			<p>
				{ __(
					'To show these items on your site, put the shortcode below in a page (in the block editor, in a Shortcode block). The items entered are shown as a table, and items left empty are not shown.',
					'woocommerce-for-japan'
				) }
			</p>
			<p className="jp4wc-law-shortcode">
				<code>{ LAW_SHORTCODE }</code>
				<Button variant="secondary" size="small" ref={ copyRef }>
					{ copied
						? __( 'Shortcode copied', 'woocommerce-for-japan' )
						: __( 'Copy the shortcode', 'woocommerce-for-japan' ) }
				</Button>
			</p>
			<p>
				{ __(
					'A line break entered in a field breaks the line in the table too. You can also write links (a), line breaks (br) and bold text (strong, b) in HTML.',
					'woocommerce-for-japan'
				) }
			</p>
			<p>
				<ExternalLink href={ LAW_GUIDE_URL }>
					{ __(
						'Specified Commercial Transactions Act guide: mail order (Consumer Affairs Agency, in Japanese)',
						'woocommerce-for-japan'
					) }
				</ExternalLink>
			</p>
		</div>
	);
};

const LawSettings = ( { settings, updateSetting, saveSettings, saving } ) => {
	// Panel open state management
	const [ panelStates, setPanelStates ] = useState( () => {
		const saved = localStorage.getItem( 'jp4wc-law-panel-states' );
		return saved
			? JSON.parse( saved )
			: {
					commercialLaw: true,
			  };
	} );

	useEffect( () => {
		localStorage.setItem(
			'jp4wc-law-panel-states',
			JSON.stringify( panelStates )
		);
	}, [ panelStates ] );

	const togglePanel = ( panelName ) => {
		setPanelStates( ( prev ) => ( {
			...prev,
			[ panelName ]: ! prev[ panelName ],
		} ) );
	};

	const handleSave = () => {
		saveSettings( settings );
	};

	// Required items left empty in the form; the list comes from PHP (#375).
	const requiredItems = window.jp4wcSettings?.lawRequired || [];
	const missingItems = requiredItems.filter( ( item ) => {
		const value = settings?.[ item.key ];
		return typeof value !== 'string' || value.trim() === '';
	} );

	return (
		<div className="jp4wc-law-settings">
			<PanelBody
				title={ __(
					'Specified Commercial Transaction Law',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.commercialLaw }
				onToggle={ () => togglePanel( 'commercialLaw' ) }
			>
				<LawIntro />
				{ missingItems.length > 0 && (
					<Notice
						status="warning"
						isDismissible={ false }
						className="jp4wc-law-missing-notice"
					>
						<p>
							{ __(
								'The following required items are empty. Items left empty are not shown in the table of the [jp4wc_law] shortcode.',
								'woocommerce-for-japan'
							) }
						</p>
						<ul>
							{ missingItems.map( ( item ) => (
								<li key={ item.key }>{ item.label }</li>
							) ) }
						</ul>
					</Notice>
				) }
				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Shop Name', 'woocommerce-for-japan' ) }
						value={ settings?.[ 'law-shop-name' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-shop-name', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Sales company name (company name)',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-company-name' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-company-name', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Owner Name', 'woocommerce-for-japan' ) }
						value={ settings?.[ 'law-owner-name' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-owner-name', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Manager Name', 'woocommerce-for-japan' ) }
						value={ settings?.[ 'law-manager-name' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-manager-name', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __( 'Location', 'woocommerce-for-japan' ) }
						// eslint-disable-next-line @wordpress/i18n-hyphenated-range -- street numbers and a postal code, not ranges
						help={ __(
							'The address where the business actually operates, with the street number in full. Example: 1-1-1 Chiyoda, Chiyoda-ku, Tokyo 100-0001, Sample Building 3F',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-location' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-location', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Contact', 'woocommerce-for-japan' ) }
						value={ settings?.[ 'law-contact' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-contact', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Telephone', 'woocommerce-for-japan' ) }
						help={ __(
							'Mail-order sellers are asked by law to show a telephone number. See the Consumer Affairs Agency guide for when it may be left out.',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-tel' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-tel', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __( 'Selling price', 'woocommerce-for-japan' ) }
						help={ __(
							'Example: Shown on each product page (tax included).',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-price' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-price', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Payment method',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Every way to pay that you accept, and when payment is due. Example: Credit card (when ordering), bank transfer (in advance, within 7 days of the order)',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-payment' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-payment', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Product purchase method',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Example: Add items to the cart, choose a payment method on the checkout page and place the order.',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-purchase' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-purchase', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Product delivery time',
							'woocommerce-for-japan'
						) }
						help={ __(
							'The number of days until shipping, or the date by which you ship. Example: Shipped within 3 business days of the order (for bank transfer, after the payment is confirmed).',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-delivery' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-delivery', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Costs other than product charges',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Shipping, fees and any other costs besides the price, as amounts. Example: Shipping (600 yen anywhere in Japan), cash on delivery fee (330 yen)',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-cost' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-cost', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Returns / Cancellations',
							'woocommerce-for-japan'
						) }
						help={ __(
							"Whether you accept returns and, if you do, the conditions such as the deadline, and who pays the shipping. Example: Contact us within 8 days of delivery. The shipping cost of a return for the customer's own reasons is paid by the customer.",
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-return' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-return', value )
						}
						rows={ 3 }
					/>
				</PanelRow>

				<PanelRow>
					<TextareaControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Special conditions',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Any other conditions of sale, such as a limit on quantities. Example: Up to 3 per customer',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'law-special' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'law-special', value )
						}
						rows={ 3 }
					/>
				</PanelRow>
			</PanelBody>

			<div className="jp4wc-settings-footer">
				<Button
					variant="primary"
					onClick={ handleSave }
					isBusy={ saving }
					disabled={ saving }
				>
					{ saving
						? __( 'Saving...', 'woocommerce-for-japan' )
						: __( 'Save Settings', 'woocommerce-for-japan' ) }
				</Button>
			</div>
		</div>
	);
};

export default LawSettings;
