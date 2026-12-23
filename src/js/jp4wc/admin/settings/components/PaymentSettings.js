/**
 * Payment Settings Component
 */
import { __ } from '@wordpress/i18n';
import {
	PanelBody,
	PanelRow,
	ToggleControl,
	TextControl,
	Button,
	SelectControl,
	Notice,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import PaidyCard from './PaidyCard';
import TabSuggestion from './TabSuggestion';

const PaymentSettings = ( {
	settings,
	updateSetting,
	saveSettings,
	saving,
	suggestion,
} ) => {
	// Panel open state management
	const [ panelStates, setPanelStates ] = useState( () => {
		const saved = localStorage.getItem( 'jp4wc-payment-panel-states' );
		return saved
			? JSON.parse( saved )
			: {
					paymentMethod: true,
					extraCharge: true,
			  };
	} );

	useEffect( () => {
		localStorage.setItem(
			'jp4wc-payment-panel-states',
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
		<div className="jp4wc-payment-settings">
			<PaidyCard />

			<PanelBody
				title={ __( 'Payment Method', 'woocommerce-for-japan' ) }
				opened={ panelStates.paymentMethod }
				onToggle={ () => togglePanel( 'paymentMethod' ) }
			>
				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'BANK PAYMENT IN JAPAN',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Enable bank payment method',
							'woocommerce-for-japan'
						) }
						checked={ settings?.bankjp === '1' }
						onChange={ ( value ) =>
							updateSetting( 'bankjp', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Postal transfer',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Enable postal transfer payment method',
							'woocommerce-for-japan'
						) }
						checked={ settings?.postofficebank === '1' }
						onChange={ ( value ) =>
							updateSetting( 'postofficebank', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __( 'Pay at store', 'woocommerce-for-japan' ) }
						help={ __(
							'Enable pay at store payment method',
							'woocommerce-for-japan'
						) }
						checked={ settings?.atstore === '1' }
						onChange={ ( value ) =>
							updateSetting( 'atstore', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Hide pay at store for delivery orders',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Orders shipped to the customer do not offer Pay at store. Orders with a shipment picked up at the store and orders that need no shipping still offer it.',
							'woocommerce-for-japan'
						) }
						checked={
							settings?.[ 'atstore-hide-for-delivery' ] === '1'
						}
						onChange={ ( value ) =>
							updateSetting(
								'atstore-hide-for-delivery',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'COD for Subscriptions',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Enable COD for subscription orders',
							'woocommerce-for-japan'
						) }
						checked={ settings?.cod2 === '1' }
						onChange={ ( value ) =>
							updateSetting( 'cod2', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Hide cash on delivery for local pickup',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Orders picked up at the store do not offer Cash on Delivery or COD for Subscriptions, and have no COD fee. Enable another payment method, such as Pay at store, for those orders.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'cod-hide-for-pickup' ] === '1' }
						onChange={ ( value ) =>
							updateSetting(
								'cod-hide-for-pickup',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

			</PanelBody>

			<PanelBody
				title={ __(
					'Extra charge for COD method',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.extraCharge }
				onToggle={ () => togglePanel( 'extraCharge' ) }
			>
				<Notice
					status="info"
					isDismissible={ false }
				>
					<p>
						{ __(
							'These settings apply to the standard WooCommerce "Cash on Delivery" payment method.',
							'woocommerce-for-japan'
						) }
					</p>
					<p>
						{ __(
							'To configure the COD fee for "Cash on Delivery for Subscriptions", please go to:',
							'woocommerce-for-japan'
						) }
						{ ' ' }
						<a
							href={ ( window.jp4wcSettings?.adminUrl || '/wp-admin/' ) + 'admin.php?page=wc-settings&tab=checkout&section=cod2' }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __(
								'WooCommerce → Settings → Payments → Cash on Delivery for Subscriptions',
								'woocommerce-for-japan'
							) }
						</a>
					</p>
				</Notice>
				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Fee name', 'woocommerce-for-japan' ) }
						help={ __(
							'Name of the COD fee',
							'woocommerce-for-japan'
						) }
						value={ settings?.extra_charge_name || '' }
						onChange={ ( value ) =>
							updateSetting( 'extra_charge_name', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Extra charge amount',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Amount to charge for COD',
							'woocommerce-for-japan'
						) }
						type="number"
						value={ settings?.extra_charge_amount || '0' }
						onChange={ ( value ) =>
							updateSetting( 'extra_charge_amount', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Maximum cart value to which adding fee',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Maximum cart value for COD fee application',
							'woocommerce-for-japan'
						) }
						type="number"
						value={ settings?.extra_charge_max_cart_value || '0' }
						onChange={ ( value ) =>
							updateSetting(
								'extra_charge_max_cart_value',
								value
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Includes taxes',
							'woocommerce-for-japan'
						) }
						value={ ( () => {
							const v = settings?.extra_charge_calc_taxes;
							if ( v === 'yes' ) return 'tax-excl';
							if ( ! v || v === 'no' ) return 'no-tax';
							return v;
						} )() }
						options={ [
							{
								label: __( 'Do not calculate taxes', 'woocommerce-for-japan' ),
								value: 'no-tax',
							},
							{
								label: __( 'The fee is taxes included', 'woocommerce-for-japan' ),
								value: 'tax-incl',
							},
							{
								label: __( 'The fee is taxes excluded', 'woocommerce-for-japan' ),
								value: 'tax-excl',
							},
						] }
						onChange={ ( value ) =>
							updateSetting( 'extra_charge_calc_taxes', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Tax Class', 'woocommerce-for-japan' ) }
						value={ settings?.extra_charge_tax_class || '' }
						options={ [
							{
								label: __(
									'Standard',
									'woocommerce-for-japan'
								),
								value: '',
							},
							// WooCommerce's own tax classes: their slugs depend on
							// the language WooCommerce was installed in (#424).
							// "Not Required" comes first while the COD fee is
							// saved with it (#430).
							...( window.jp4wcSettings?.taxClasses || [] ),
						] }
						onChange={ ( value ) =>
							updateSetting( 'extra_charge_tax_class', value )
						}
					/>
				</PanelRow>
			</PanelBody>

			{ /* Below the COD fee settings: the server shows it while cash on delivery is enabled. */ }
			{ suggestion && <TabSuggestion item="payment" /> }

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

export default PaymentSettings;
