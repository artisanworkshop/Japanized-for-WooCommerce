/**
 * Main Settings Component
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { TabPanel, Notice, Spinner, SnackbarList } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';

import GeneralSettings from './GeneralSettings';
import ShipmentSettings from './ShipmentSettings';
import PaymentSettings from './PaymentSettings';
import LawSettings from './LawSettings';
import AffiliateSettings from './AffiliateSettings';
import SecuritySettings from './SecuritySettings';
import Recommendation from './Recommendation';

import './Settings.scss';

/**
 * Fill in the default "Morning" delivery time zone label when the option is
 * on and the label is empty.
 *
 * The default is saved from here rather than left to the server: the plugin's
 * own translations are used here, while a WordPress.org language pack that
 * predates the string takes precedence over them in PHP. Every tab saves the
 * whole settings object, so this runs for all of them.
 *
 * @param {Object} values Settings about to be saved.
 * @return {Object} Settings to save.
 */
const withMorningLabel = ( values ) => {
	const label = values?.[ 'delivery-time-morning-label' ];
	if (
		values?.[ 'delivery-time-morning' ] !== '1' ||
		( typeof label === 'string' && label.trim() )
	) {
		return values;
	}
	return {
		...values,
		'delivery-time-morning-label': __( 'Morning', 'woocommerce-for-japan' ),
	};
};

const Settings = () => {
	const [ settings, setSettings ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	// The settings could not be loaded: shown above the tabs.
	const [ error, setError ] = useState( null );
	// The result of the last save, shown at the bottom of the screen, where
	// the Save Settings button of every tab is (#378). A new id makes each
	// result a new snackbar, read out again even when the text is the same.
	const [ snackbars, setSnackbars ] = useState( [] );
	const snackbarCount = useRef( 0 );
	// The saved "Hide recommendations", not the toggle being edited: the server
	// chooses the recommendation with the saved one.
	const [ hideRecommendations, setHideRecommendations ] = useState( false );
	// The PRO lines of the General, Shipment and Payment tabs, which the
	// server chooses from the saved settings (/jp4wc/v1/recommendations/tabs).
	const [ tabSuggestions, setTabSuggestions ] = useState( null );
	const tabSuggestionsRequest = useRef( 0 );

	// Load settings from API
	useEffect( () => {
		loadSettings();
	}, [] );


	// Read after the settings load and after each save, so that the lines
	// follow the saved settings, never the ones being edited. An answer to an
	// earlier request is dropped.
	const loadTabSuggestions = async () => {
		const request = ++tabSuggestionsRequest.current;
		let response = null;
		try {
			response = await apiFetch( {
				path: '/jp4wc/v1/recommendations/tabs',
			} );
		} catch ( err ) {
			// No line when it cannot be read.
		}
		if ( request === tabSuggestionsRequest.current ) {
			setTabSuggestions( response );
		}
	};

	const loadSettings = async () => {
		setLoading( true );
		try {
			const response = await apiFetch( {
				path: '/jp4wc/v1/settings',
				method: 'GET',
			} );
			setSettings( response );
			setHideRecommendations(
				response?.[ 'hide-recommendations' ] === '1'
			);
			loadTabSuggestions();
		} catch ( err ) {
			setError(
				err.message ||
					__( 'Failed to load settings', 'woocommerce-for-japan' )
			);
		} finally {
			setLoading( false );
		}
	};

	/**
	 * Shows the result of a save in place of the previous one.
	 *
	 * A failure stays until it is closed and is read out at once, as an
	 * error notice is.
	 *
	 * @param {string}  content Message.
	 * @param {boolean} failed  Whether the save failed.
	 */
	const showSaveResult = ( content, failed = false ) => {
		snackbarCount.current += 1;
		setSnackbars( [
			{
				id: `jp4wc-settings-${ snackbarCount.current }`,
				content,
				explicitDismiss: failed,
				politeness: failed ? 'assertive' : 'polite',
			},
		] );
	};

	const saveSettings = async ( updatedSettings ) => {
		setSaving( true );
		setSnackbars( [] );

		try {
			const response = await apiFetch( {
				path: '/jp4wc/v1/settings',
				method: 'POST',
				data: withMorningLabel( updatedSettings ),
			} );

			setSettings( response );
			// The saved settings are loaded now.
			setError( null );
			setHideRecommendations(
				response?.[ 'hide-recommendations' ] === '1'
			);
			loadTabSuggestions();
			showSaveResult(
				__( 'Settings saved successfully.', 'woocommerce-for-japan' )
			);
		} catch ( err ) {
			showSaveResult(
				err.message ||
					__( 'Failed to save settings', 'woocommerce-for-japan' ),
				true
			);
		} finally {
			setSaving( false );
		}
	};

	const updateSetting = ( key, value ) => {
		// Functional update so that several calls in one handler all apply.
		setSettings( ( prevSettings ) => ( {
			...prevSettings,
			[ key ]: value,
		} ) );
	};

	if ( loading ) {
		return (
			<div className="jp4wc-settings-loading">
				<Spinner />
				<p>{ __( 'Loading settings...', 'woocommerce-for-japan' ) }</p>
			</div>
		);
	}

	const tabs = applyFilters( 'jp4wc.settings.tabs', [
		{
			name: 'general',
			title: __( 'General Settings', 'woocommerce-for-japan' ),
			className: 'jp4wc-tab-general',
		},
		{
			name: 'shipment',
			title: __( 'Shipment Settings', 'woocommerce-for-japan' ),
			className: 'jp4wc-tab-shipment',
		},
		{
			name: 'payment',
			title: __( 'Payment Settings', 'woocommerce-for-japan' ),
			className: 'jp4wc-tab-payment',
		},
		{
			name: 'law',
			title: __( 'Commercial Law', 'woocommerce-for-japan' ),
			className: 'jp4wc-tab-law',
		},
		{
			name: 'affiliate',
			title: __( 'Affiliate', 'woocommerce-for-japan' ),
			className: 'jp4wc-tab-affiliate',
		},
		{
			name: 'security',
			title: __( 'Security', 'woocommerce-for-japan' ),
			className: 'jp4wc-tab-security',
		},
	] );

	// A link can open a tab: ?page=jp4wc-settings&tab=security (the security notice).
	const requestedTab = new URLSearchParams( window.location.search ).get(
		'tab'
	);
	const initialTabName = tabs.some( ( tab ) => tab.name === requestedTab )
		? requestedTab
		: undefined;

	return (
		<div className="jp4wc-settings-container">
			<div className="jp4wc-settings-header">
				<h1>
					{ __(
						'Japanized for WooCommerce Settings',
						'woocommerce-for-japan'
					) }
				</h1>
			</div>

			{ error && (
				<Notice
					status="error"
					isDismissible
					onRemove={ () => setError( null ) }
				>
					{ error }
				</Notice>
			) }

			{ ! hideRecommendations && <Recommendation /> }

			<TabPanel
				className="jp4wc-settings-tabs"
				activeClass="is-active"
				tabs={ tabs }
				initialTabName={ initialTabName }
			>
				{ ( tab ) => (
					<div className="jp4wc-settings-tab-content">
						{ tab.name === 'general' && (
							<GeneralSettings
								settings={ settings }
								updateSetting={ updateSetting }
								saveSettings={ saveSettings }
								saving={ saving }
								suggestion={ tabSuggestions?.general === true }
							/>
						) }
						{ tab.name === 'shipment' && (
							<ShipmentSettings
								settings={ settings }
								updateSetting={ updateSetting }
								saveSettings={ saveSettings }
								saving={ saving }
								suggestion={ tabSuggestions?.shipment === true }
							/>
						) }
						{ tab.name === 'payment' && (
							<PaymentSettings
								settings={ settings }
								updateSetting={ updateSetting }
								saveSettings={ saveSettings }
								saving={ saving }
								suggestion={ tabSuggestions?.payment === true }
							/>
						) }
						{ tab.name === 'law' && (
							<LawSettings
								settings={ settings }
								updateSetting={ updateSetting }
								saveSettings={ saveSettings }
								saving={ saving }
							/>
						) }
						{ tab.name === 'affiliate' && (
							<AffiliateSettings
								settings={ settings }
								updateSetting={ updateSetting }
								saveSettings={ saveSettings }
								saving={ saving }
							/>
						) }
						{ tab.name === 'security' && (
							<SecuritySettings
								settings={ settings }
								updateSetting={ updateSetting }
								saveSettings={ saveSettings }
								saving={ saving }
							/>
						) }
						{ applyFilters(
							'jp4wc.settings.tabContent',
							null,
							tab,
							{
								settings,
								updateSetting,
								saveSettings,
								saving,
							}
						) }
					</div>
				) }
			</TabPanel>

			<SnackbarList
				className="jp4wc-settings-snackbars"
				notices={ snackbars }
				onRemove={ ( id ) =>
					setSnackbars( ( list ) =>
						list.filter( ( snackbar ) => snackbar.id !== id )
					)
				}
			/>
		</div>
	);
};

export default Settings;
