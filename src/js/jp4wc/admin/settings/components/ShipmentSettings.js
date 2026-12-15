/**
 * Shipment Settings Component
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	PanelBody,
	PanelRow,
	ToggleControl,
	TextControl,
	Button,
	SelectControl,
	Notice,
	__experimentalNumberControl as NumberControl,
} from '@wordpress/components';
import { useState, useEffect } from '@wordpress/element';
import TabSuggestion from './TabSuggestion';

/**
 * A time as the time fields of "Delivery time zone management" give it.
 *
 * The settings API writes a saved time that reads as one as HH:MM (#382).
 */
const TIME_PATTERN = /^([01][0-9]|2[0-3]):[0-5][0-9]$/;

/**
 * Formats a saved time for the settings screen.
 *
 * Rows written through the REST API may hold a number or nothing.
 *
 * @param {*} time A start or end time.
 * @return {string} The time as text, '' when there is none.
 */
const timeText = ( time ) =>
	typeof time === 'string' || typeof time === 'number'
		? String( time ).trim()
		: '';

/**
 * The value a time field shows for a saved time.
 *
 * A time field shows only HH:MM. Another value, such as 14時, is given to it as
 * '' and stays in the row, so it is saved as it is and the row's warning names
 * it: given as it is, the browser emptied the field on each render, which also
 * dropped a time being typed, and showed 09:00:00 as 09:00 (#382).
 *
 * @param {*} time A start or end time.
 * @return {string} The time as HH:MM, '' otherwise.
 */
const fieldTime = ( time ) => {
	const text = timeText( time );
	return TIME_PATTERN.test( text ) ? text : '';
};

/**
 * Tells whether a time zone row has a start or an end time.
 *
 * Both checkouts offer every saved row, an empty one as an option with no
 * times ("-"), so such a row gives customers no time to choose.
 *
 * @param {Object} zone A row of "Delivery time zone management".
 * @return {boolean} Whether the row has a time.
 */
const hasTime = ( zone ) =>
	[ zone?.start_time, zone?.end_time ].some(
		( time ) => timeText( time ) !== ''
	);

/**
 * Tells why customers have no delivery time zone to choose (#380).
 *
 * The Checkout block registers its field only with at least one option, and
 * the classic checkout shows a select without any; the options are "Morning"
 * when it is on and one per row.
 *
 * @param {Object} settings  The settings being edited.
 * @param {Array}  timeZones The rows being edited.
 * @return {string} 'none' without any row, 'empty' with rows that have no
 *                  times, '' when there is something to choose or the field is off.
 */
const missingTimeZones = ( settings, timeZones ) => {
	if (
		settings?.[ 'delivery-time-zone' ] !== '1' ||
		settings?.[ 'delivery-time-morning' ] === '1'
	) {
		return '';
	}
	const rows = Array.isArray( timeZones ) ? timeZones : [];
	if ( rows.length === 0 ) {
		return 'none';
	}
	return rows.some( hasTime ) ? '' : 'empty';
};

/**
 * Tells what customers see wrong in a time zone row (#382).
 *
 * Both checkouts offer each row as its start and end time as they are saved,
 * so a time that is not HH:MM, a row with one time and a row that ends before
 * it starts are offered as they are. A row with neither time is left to the
 * notice under "Delivery time zone" (#380).
 *
 * @param {Object} zone A row of "Delivery time zone management".
 * @return {string[]} The warnings for the row, none when it is fine.
 */
const timeZoneWarnings = ( zone ) => {
	const start = timeText( zone?.start_time );
	const end = timeText( zone?.end_time );
	const warnings = [];
	if ( start === '' && end === '' ) {
		return warnings;
	}
	if ( start !== '' && ! TIME_PATTERN.test( start ) ) {
		warnings.push(
			sprintf(
				/* translators: %s: The start time as saved, such as 14時. */
				__(
					'The start time "%s" does not read as a time in 24-hour form. Customers see it as it is. Enter the time again.',
					'woocommerce-for-japan'
				),
				start
			)
		);
	}
	if ( end !== '' && ! TIME_PATTERN.test( end ) ) {
		warnings.push(
			sprintf(
				/* translators: %s: The end time as saved, such as 16時. */
				__(
					'The end time "%s" does not read as a time in 24-hour form. Customers see it as it is. Enter the time again.',
					'woocommerce-for-japan'
				),
				end
			)
		);
	}
	if ( start === '' ) {
		warnings.push(
			__(
				'There is no start time, so customers see a time zone with the end time only.',
				'woocommerce-for-japan'
			)
		);
	}
	if ( end === '' ) {
		warnings.push(
			__(
				'There is no end time, so customers see a time zone with the start time only.',
				'woocommerce-for-japan'
			)
		);
	}
	if (
		TIME_PATTERN.test( start ) &&
		TIME_PATTERN.test( end ) &&
		start >= end
	) {
		warnings.push(
			__(
				'The start time is not earlier than the end time. Check the times.',
				'woocommerce-for-japan'
			)
		);
	}
	return warnings;
};

/**
 * The choices of "Date format".
 *
 * A store may have saved another format on the settings screen of earlier
 * versions (Y/m/d was filled in there), which the classic checkout still
 * uses: it is offered too, so the field shows it (#382).
 *
 * @param {string} saved The saved format.
 * @return {Array} The options.
 */
const dateFormatOptions = ( saved ) => {
	const options = [
		{ label: 'Y-m-d', value: 'Y-m-d' },
		{ label: 'Y年m月d日', value: 'Y年m月d日' },
		{ label: 'm/d/Y', value: 'm/d/Y' },
		{ label: 'd/m/Y', value: 'd/m/Y' },
	];
	if (
		typeof saved === 'string' &&
		saved !== '' &&
		! options.some( ( option ) => option.value === saved )
	) {
		options.push( { label: saved, value: saved } );
	}
	return options;
};

const ShipmentSettings = ( {
	settings,
	updateSetting,
	saveSettings,
	saving,
	suggestion,
} ) => {
	// The rows are part of the settings, so a save from any tab posts them as
	// edited, and the rows the save answers with are shown (#382).
	const timeZones = Array.isArray( settings?.timeZones )
		? settings.timeZones
		: [];

	// Panel open state management
	const [ panelStates, setPanelStates ] = useState( () => {
		const saved = localStorage.getItem( 'jp4wc-shipment-panel-states' );
		return saved
			? JSON.parse( saved )
			: {
					deliveryDate: true,
					deliveryTime: true,
					notification: true,
			  };
	} );

	useEffect( () => {
		localStorage.setItem(
			'jp4wc-shipment-panel-states',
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

	const addTimeZone = () => {
		updateSetting( 'timeZones', [
			...timeZones,
			{ start_time: '', end_time: '' },
		] );
	};

	const removeTimeZone = ( index ) => {
		updateSetting(
			'timeZones',
			timeZones.filter( ( _, i ) => i !== index )
		);
	};

	// A new row object, so the rows as loaded are never changed in place.
	const updateTimeZone = ( index, field, value ) => {
		updateSetting(
			'timeZones',
			timeZones.map( ( zone, i ) =>
				i === index ? { ...zone, [ field ]: value } : zone
			)
		);
	};

	// Follows the values being edited, as the Commercial Law tab does.
	const missing = missingTimeZones( settings, timeZones );

	return (
		<div className="jp4wc-shipment-settings">
			<PanelBody
				title={ __(
					'Delivery date designation',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.deliveryDate }
				onToggle={ () => togglePanel( 'deliveryDate' ) }
			>
				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Preferred delivery date',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Check it if you want to use delivery date designation.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'delivery-date' ] === '1' }
						onChange={ ( value ) =>
							updateSetting( 'delivery-date', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Preferred delivery date required',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Please check if a delivery date is required.',
							'woocommerce-for-japan'
						) }
						checked={
							settings?.[ 'delivery-date-required' ] === '1'
						}
						onChange={ ( value ) =>
							updateSetting(
								'delivery-date-required',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<NumberControl
						__next40pxDefaultSize
						label={ __( 'Start Date', 'woocommerce-for-japan' ) }
						help={ __(
							'Number of days from today to start accepting orders',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'start-date' ] || '0' }
						onChange={ ( value ) =>
							updateSetting( 'start-date', value )
						}
						min={ 0 }
					/>
				</PanelRow>

				<PanelRow>
					{ /* The server reports the term in force and keeps it within this range (jp4wc_get_delivery_reception_period(), #372). */ }
					<NumberControl
						__next40pxDefaultSize
						label={ __( 'Delivery Term', 'woocommerce-for-japan' ) }
						help={ __(
							'Number of days after the first date that can also be chosen (0 to 365). 0 offers only the first date; an empty field is saved as 7.',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'reception-period' ] ?? '' }
						onChange={ ( value ) =>
							updateSetting( 'reception-period', value )
						}
						min={ 0 }
						max={ 365 }
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Unspecified date description',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Text to display when date is not specified',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'unspecified-date' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'unspecified-date', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __( 'Date format', 'woocommerce-for-japan' ) }
						help={ __(
							'The format of the preferred delivery date saved to orders placed at the classic checkout. The dates customers choose from, and the dates of orders placed with the Checkout block (saved as Y-m-d), do not use it.',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'date-format' ] || 'Y-m-d' }
						options={ dateFormatOptions(
							settings?.[ 'date-format' ]
						) }
						onChange={ ( value ) =>
							updateSetting( 'date-format', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Display day of week',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'day-of-week' ] === '1' }
						onChange={ ( value ) =>
							updateSetting( 'day-of-week', value ? '1' : '' )
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Delivery deadline',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Time format: HH:MM:SS (e.g., 14:00:00)',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'delivery-deadline' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'delivery-deadline', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<div style={ { width: '100%' } }>
						<h4>
							{ __(
								'No delivery weekday',
								'woocommerce-for-japan'
							) }
						</h4>
						<p className="description">
							{ __(
								'Days of the week you do not ship. The first delivery date is counted from the next day you ship. Delivery dates on these days stay in the list, as a parcel shipped earlier can arrive on them, unless the holiday term leaves them out.',
								'woocommerce-for-japan'
							) }
						</p>
						<div
							style={ {
								display: 'flex',
								flexWrap: 'wrap',
								gap: '20px',
							} }
						>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Mon', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-mon' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-mon', value ? '1' : '' )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Tue', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-tue' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-tue', value ? '1' : '' )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Wed', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-wed' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-wed', value ? '1' : '' )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Thr', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-thu' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-thu', value ? '1' : '' )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Fri', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-fri' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-fri', value ? '1' : '' )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Sat', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-sat' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-sat', value ? '1' : '' )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom={ true }
								label={ __( 'Sun', 'woocommerce-for-japan' ) }
								checked={ settings?.[ 'no-sun' ] === '1' }
								onChange={ ( value ) =>
									updateSetting( 'no-sun', value ? '1' : '' )
								}
							/>
						</div>
					</div>
				</PanelRow>

				<PanelRow>
					<div style={ { width: '100%' } }>
						<h4>
							{ __( 'Holiday term', 'woocommerce-for-japan' ) }
						</h4>
						<p className="description">
							{ __(
								'You do not ship from the holiday start date to the holiday end date. Delivery dates that would have to ship in this period are not offered. A delivery date ships the Start Date days before it, moved back past any no-ship weekdays.',
								'woocommerce-for-japan'
							) }
						</p>
						<div style={ { display: 'flex', gap: '10px' } }>
							<div style={ { flex: 1 } }>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom={ true }
									label={ __(
										'Holiday start date',
										'woocommerce-for-japan'
									) }
									type="date"
									value={
										settings?.[ 'holiday-start-date' ] || ''
									}
									onChange={ ( value ) =>
										updateSetting(
											'holiday-start-date',
											value
										)
									}
								/>
							</div>
							<div style={ { flex: 1 } }>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom={ true }
									label={ __(
										'Holiday end date',
										'woocommerce-for-japan'
									) }
									type="date"
									value={
										settings?.[ 'holiday-end-date' ] || ''
									}
									onChange={ ( value ) =>
										updateSetting(
											'holiday-end-date',
											value
										)
									}
								/>
							</div>
						</div>
					</div>
				</PanelRow>
			</PanelBody>

			<PanelBody
				title={ __(
					'Delivery Time designation',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.deliveryTime }
				onToggle={ () => togglePanel( 'deliveryTime' ) }
			>
				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Delivery time zone',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Check it if you want to use delivery time zone.',
							'woocommerce-for-japan'
						) }
						checked={ settings?.[ 'delivery-time-zone' ] === '1' }
						onChange={ ( value ) =>
							updateSetting(
								'delivery-time-zone',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				{ missing && (
					<Notice
						status="warning"
						isDismissible={ false }
						className="jp4wc-time-zone-missing-notice"
					>
						{ missing === 'none' ? (
							<>
								<p>
									{ __(
										'There is no delivery time zone, and "Morning" is off. With these settings, the Checkout block does not show the delivery time zone field, and the classic checkout shows it with no time zone to choose. Add a time zone under "Delivery time zone management" below, or turn on the option that shows "Morning" as the first time zone.',
										'woocommerce-for-japan'
									) }
								</p>
								{ settings?.[
									'delivery-time-zone-required'
								] === '1' && (
									<p>
										{ __(
											'As "Delivery time zone required" is also on, no order that needs shipping can be placed at the classic checkout.',
											'woocommerce-for-japan'
										) }
									</p>
								) }
							</>
						) : (
							<p>
								{ __(
									'The time zone rows have neither a start time nor an end time. With these settings, every time zone customers can choose has no times. Enter the start and end times, or remove the empty rows and turn on the option that shows "Morning" as the first time zone.',
									'woocommerce-for-japan'
								) }
							</p>
						) }
					</Notice>
				) }

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Delivery time zone required',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Please check if a delivery time is required.',
							'woocommerce-for-japan'
						) }
						checked={
							settings?.[ 'delivery-time-zone-required' ] === '1'
						}
						onChange={ ( value ) =>
							updateSetting(
								'delivery-time-zone-required',
								value ? '1' : ''
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Unspecified Time description',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Text to display when time is not specified',
							'woocommerce-for-japan'
						) }
						value={ settings?.[ 'unspecified-time' ] || '' }
						onChange={ ( value ) =>
							updateSetting( 'unspecified-time', value )
						}
					/>
				</PanelRow>

				<PanelRow>
					<ToggleControl
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Show "Morning" as the first time zone',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Adds a "Morning" option ahead of the time zones below.',
							'woocommerce-for-japan'
						) }
						checked={
							settings?.[ 'delivery-time-morning' ] === '1'
						}
						onChange={ ( value ) => {
							updateSetting(
								'delivery-time-morning',
								value ? '1' : ''
							);
							// Fill in the default label, so whichever tab saves next saves it too.
							if (
								value &&
								! settings?.[
									'delivery-time-morning-label'
								]?.trim()
							) {
								updateSetting(
									'delivery-time-morning-label',
									__( 'Morning', 'woocommerce-for-japan' )
								);
							}
						} }
					/>
				</PanelRow>

				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'"Morning" option label',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Text shown for the "Morning" option and saved to the order. Saved as "Morning" when left empty.',
							'woocommerce-for-japan'
						) }
						placeholder={ __( 'Morning', 'woocommerce-for-japan' ) }
						value={
							settings?.[ 'delivery-time-morning-label' ] || ''
						}
						onChange={ ( value ) =>
							updateSetting(
								'delivery-time-morning-label',
								value
							)
						}
					/>
				</PanelRow>

				<PanelRow>
					<div style={ { width: '100%' } }>
						<h4>
							{ __(
								'Delivery time zone management',
								'woocommerce-for-japan'
							) }
						</h4>
						<p className="jp4wc-time-zone-help">
							{ __(
								'Customers see the times in 24-hour form.',
								'woocommerce-for-japan'
							) }
						</p>
						{ timeZones.map( ( zone, index ) => {
							const warnings = timeZoneWarnings( zone );
							return (
								<div
									key={ index }
									className="jp4wc-time-zone-row"
									style={ {
										marginBottom: '10px',
										padding: '10px',
										border: '1px solid #ddd',
									} }
								>
									<div
										style={ {
											display: 'flex',
											alignItems: 'flex-end',
											gap: '10px',
										} }
									>
										<div style={ { flex: 1 } }>
											<TextControl
												__next40pxDefaultSize
												__nextHasNoMarginBottom={ true }
												type="time"
												label={ __(
													'Start Time',
													'woocommerce-for-japan'
												) }
												value={ fieldTime(
													zone?.start_time
												) }
												onChange={ ( value ) =>
													updateTimeZone(
														index,
														'start_time',
														value
													)
												}
											/>
										</div>
										<div style={ { flex: 1 } }>
											<TextControl
												__next40pxDefaultSize
												__nextHasNoMarginBottom={ true }
												type="time"
												label={ __(
													'End Time',
													'woocommerce-for-japan'
												) }
												value={ fieldTime(
													zone?.end_time
												) }
												onChange={ ( value ) =>
													updateTimeZone(
														index,
														'end_time',
														value
													)
												}
											/>
										</div>
										<div style={ { paddingBottom: '8px' } }>
											<Button
												variant="secondary"
												isDestructive
												onClick={ () =>
													removeTimeZone( index )
												}
											>
												{ __(
													'Remove',
													'woocommerce-for-japan'
												) }
											</Button>
										</div>
									</div>
									{ warnings.length > 0 && (
										<Notice
											status="warning"
											isDismissible={ false }
											className="jp4wc-time-zone-row-notice"
										>
											{ warnings.map( ( warning ) => (
												<p key={ warning }>
													{ warning }
												</p>
											) ) }
										</Notice>
									) }
								</div>
							);
						} ) }
						<Button variant="secondary" onClick={ addTimeZone }>
							{ __( 'Add Time Zone', 'woocommerce-for-japan' ) }
						</Button>
					</div>
				</PanelRow>
			</PanelBody>

			{ /* After the delivery date and time settings: one line while either is on. */ }
			{ suggestion && <TabSuggestion item="shipment" /> }

			<PanelBody
				title={ __(
					'Notification of missing required fields',
					'woocommerce-for-japan'
				) }
				opened={ panelStates.notification }
				onToggle={ () => togglePanel( 'notification' ) }
			>
				<PanelRow>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom={ true }
						label={ __(
							'Notification email address',
							'woocommerce-for-japan'
						) }
						help={ __(
							'Email address to notify when required delivery fields are missing',
							'woocommerce-for-japan'
						) }
						type="email"
						value={
							settings?.[ 'delivery-notification-email' ] || ''
						}
						onChange={ ( value ) =>
							updateSetting(
								'delivery-notification-email',
								value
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

export default ShipmentSettings;
