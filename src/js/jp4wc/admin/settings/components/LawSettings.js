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
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';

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
