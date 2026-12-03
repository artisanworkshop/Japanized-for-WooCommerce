/**
 * General Settings Component
 */
import { __, _x } from '@wordpress/i18n';
import {
	PanelBody,
	PanelRow,
	ToggleControl,
	TextControl,
	Button,
	Notice,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import { campaignUrl } from './campaign-url';

const GeneralSettings = ( {
	settings,
	updateSetting,
	saveSettings,
	saving,
	suggestion,
} ) => {
	// Panel open state management
	const [ panelStates, setPanelStates ] = useState( () => {
		const defaults = {
			addressDisplay: true,
			priceDisplay: true,
			virtualOrder: true,
			recommendations: true,
		};
		const saved = localStorage.getItem( 'jp4wc-general-panel-states' );
		// Saved states predate panels added later, which open by default.
		return saved ? { ...defaults, ...JSON.parse( saved ) } : defaults;
	} );

	useEffect( () => {
		localStorage.setItem(
			'jp4wc-general-panel-states',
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

	return (
		<div className="jp4wc-general-settings">
			<PanelBody
				title={ __(
					'Address Display Setting',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.addressDisplay }
				onToggle={ () => togglePanel( 'addressDisplay' ) }
			>
				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __( 'Name Yomigana', 'woocommerce-for-japan' ) }
						help={ __(
							'Check it if you want to add Yomigana(furigana) input at cart, checkout and my account page.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.yomigana === '1' }
						onChange={ ( value ) =>
							updateSetting( 'yomigana', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Required Name Yomigana',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Check if you want to require yomigana.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'yomigana-required' ] === '1' }
						onChange={ ( value ) =>
							updateSetting(
								'yomigana-required',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Honorific suffix(Sama)',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Check it if you want to add honorific suffix(Sama) at cart, checkout and my account page.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'honorific-suffix' ] === '1' }
						onChange={ ( value ) =>
							updateSetting(
								'honorific-suffix',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'No Japanese Address',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Check it if you eliminate the order of addresses.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'no-ja' ] === '1' }
						onChange={ ( value ) =>
							updateSetting( 'no-ja', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Custamize Email template at customer name',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Please check it if you want to change customer name display.( from first name to full name )',
							'woocommerce-for-japan'
						) }
						checked={
							settings?.[ 'custom-email-customer-name' ] === '1'
						}
						onChange={ ( value ) =>
							updateSetting(
								'custom-email-customer-name',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				<div className="jp4wc-classic-section-header">
					<span>
						{ __(
							'Classic Checkout only',
							'woocommerce-for-japan'
						) }
					</span>
				</div>

				<div className="jp4wc-classic-section">
					<PanelRow>
						<ToggleControl
							__nextHasNoMarginBottom={ true }
							label={ __(
								'Free Shipping Display',
								'woocommerce-for-japan'
							) }
							help={ __(
								'Check it if you want to display free shipping message.',
								'woocommerce-for-japan'
							) }
							checked={ settings?.[ 'free-shipping' ] === '1' }
							onChange={ ( value ) =>
								updateSetting(
									'free-shipping',
									value ? '1' : ''
								)
							}
						/>
					</PanelRow>

					<PanelRow>
						<ToggleControl
							__nextHasNoMarginBottom={ true }
							label={ __(
								'Company Name',
								'woocommerce-for-japan'
							) }
							help={ __(
								'Check it if you want to add Company name input at cart, checkout and my account page.',
								'woocommerce-for-japan'
							) }
							checked={ settings?.[ 'company-name' ] === '1' }
							onChange={ ( value ) =>
								updateSetting(
									'company-name',
									value ? '1' : ''
								)
							}
						/>
					</PanelRow>

					<PanelRow>
						<ToggleControl
							__nextHasNoMarginBottom={ true }
							label={ __(
								'Automatic zip code entry',
								'woocommerce-for-japan'
							) }
							help={ __(
								'Check it if you want to use automatic zip code entry.',
								'woocommerce-for-japan'
							) }
							checked={ settings?.zip2address === '1' }
							onChange={ ( value ) =>
								updateSetting(
									'zip2address',
									value ? '1' : ''
								)
							}
						/>
					</PanelRow>

					{ settings?.zip2address === '1' && (
						<PanelRow>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom={ true }
								label={ __(
									'Yahoo APP ID',
									'woocommerce-for-japan'
								) }
								help={ __(
									'If you use it a bit for testing, you do not need to enter it here. But if you want to use Automatic zip code entry, you must get and input Yahoo APP ID here.',
									'woocommerce-for-japan'
								) }
								value={ settings?.[ 'yahoo-app-id' ] || '' }
								onChange={ ( value ) =>
									updateSetting( 'yahoo-app-id', value )
								}
							/>
						</PanelRow>
					) }

					{ /* Also explains a limit of this plugin: hidden only while JP4WC PRO is active. */ }
					{ suggestion && (
						<div className="jp4wc-pro-notice">
							<span className="jp4wc-pro-notice__icon">ℹ</span>
							<span>
								{ __(
									'Automatic zip code entry for Checkout Block is implemented in Japanized for WooCommerce PRO. If you want to use Automatic zip code entry with Checkout Block, please purchase Japanized for WooCommerce PRO.',
									'woocommerce-for-japan'
								) }
								{ ' ' }
								<a
									href={ campaignUrl(
										'https://wc4jp-pro.work/product/jp4wc-pro/',
										'pro',
										'general-postcode-v1'
									) }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ __(
										'Learn more about PRO',
										'woocommerce-for-japan'
									) }
								</a>
							</span>
						</div>
					) }
				</div>
			</PanelBody>

			<PanelBody
				title={ __( 'Price Display Setting', 'woocommerce-for-japan' ) }
				opened={ panelStates.priceDisplay }
				onToggle={ () => togglePanel( 'priceDisplay' ) }
			>
				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Show yen amounts as "1,000円"',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Puts 円 after amounts in Japanese yen instead of ¥ before them, in the store, in emails and in the admin. While this is on, the currency position setting of WooCommerce is not used for yen.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'yen-suffix' ] === '1' }
						onChange={ ( value ) =>
							updateSetting( 'yen-suffix', value ? '1' : '' )
						}
					/>
				</PanelRow>
				{ settings?.[ 'yen-suffix' ] === '1' &&
					window.jp4wcSettings?.storeCurrency &&
					window.jp4wcSettings.storeCurrency !== 'JPY' && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'The store currency is not Japanese yen. This setting changes only amounts in Japanese yen.',
								'woocommerce-for-japan'
							) }
						</Notice>
					) }
			</PanelBody>

			<PanelBody
				title={ __( 'Virtual order Setting', 'woocommerce-for-japan' ) }
				opened={ panelStates.virtualOrder }
				onToggle={ () => togglePanel( 'virtualOrder' ) }
			>
				<div style={ { marginBottom: '20px', marginTop: '10px' } }>
					{ __(
						'Check to hide address input field in virtual orders',
						'woocommerce-for-japan'
					) }
				</div>
				<PanelRow>
					<div style={ { width: '100%' } }>
						<div
							style={ {
								display: 'flex',
								flexWrap: 'wrap',
								gap: '20px',
							} }
						>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __(
									'Postcode / ZIP',
									'woocommerce-for-japan'
								) }
								checked={ settings?.billing_postcode === '1' }
								onChange={ ( value ) =>
									updateSetting(
										'billing_postcode',
										value ? '1' : ''
									)
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __(
									'Prefecture',
									'woocommerce-for-japan'
								) }
								checked={ settings?.billing_state === '1' }
								onChange={ ( value ) =>
									updateSetting(
										'billing_state',
										value ? '1' : ''
									)
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __(
									'Town / City',
									'woocommerce-for-japan'
								) }
								checked={ settings?.billing_city === '1' }
								onChange={ ( value ) =>
									updateSetting(
										'billing_city',
										value ? '1' : ''
									)
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __(
									'Street address',
									'woocommerce-for-japan'
								) }
								checked={ settings?.billing_address_1 === '1' }
								onChange={ ( value ) =>
									updateSetting(
										'billing_address_1',
										value ? '1' : ''
									)
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __(
									'Apartment, suite, unit, etc. (optional)',
									'woocommerce-for-japan'
								) }
								checked={ settings?.billing_address_2 === '1' }
								onChange={ ( value ) =>
									updateSetting(
										'billing_address_2',
										value ? '1' : ''
									)
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Phone', 'woocommerce-for-japan' ) }
								checked={ settings?.billing_phone === '1' }
								onChange={ ( value ) =>
									updateSetting(
										'billing_phone',
										value ? '1' : ''
									)
								}
							/>
						</div>
					</div>
				</PanelRow>
			</PanelBody>

			<PanelBody
				title={ _x(
					'Recommended',
					'settings screen box',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.recommendations }
				onToggle={ () => togglePanel( 'recommendations' ) }
			>
				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Hide recommendations',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Stops the suggestions of a paid plugin or service of the plugin author: the box at the top of this screen, the lines on the Payment, Shipment and Security tabs and the "PRO version" link on the Plugins screen. They are chosen from data on this site only, and nothing is sent.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'hide-recommendations' ] === '1' }
						onChange={ ( value ) =>
							updateSetting(
								'hide-recommendations',
								value ? '1' : ''
							)
						}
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

export default GeneralSettings;
