/**
 * UC Drink Gallery — editor registration (required for block inserter).
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.blockEditor || ! wp.element || ! wp.components ) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelColorSettings = wp.blockEditor.PanelColorSettings;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var SelectControl = wp.components.SelectControl;
	var createElement = wp.element.createElement;
	var __ = wp.i18n.__;

	registerBlockType( 'uc/drink-gallery', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps( {
				className: 'uc-drink-gallery-editor',
			} );

			var filterTerm = attributes.filterTerm || 'all';
			var showSeasonButtons = !! attributes.showSeasonButtons;

			return createElement(
				'div',
				null,
				createElement(
					InspectorControls,
					null,
					createElement(
						PanelBody,
						{ title: __( 'Gallery settings', 'untouchedcocktails-theme' ), initialOpen: true },
						createElement( RangeControl, {
							label: __( 'Columns', 'untouchedcocktails-theme' ),
							value: attributes.columns || 4,
							onChange: function ( value ) {
								setAttributes( { columns: value } );
							},
							min: 1,
							max: 6,
						} ),
						createElement( ToggleControl, {
							label: __( 'Shuffle on each page load', 'untouchedcocktails-theme' ),
							checked: attributes.shuffle !== false,
							onChange: function ( value ) {
								setAttributes( { shuffle: value } );
							},
						} ),
						createElement( ToggleControl, {
							label: __( 'Show seasonal buttons', 'untouchedcocktails-theme' ),
							help: __(
								'Spring / Summer / Autumnal / Winter buttons filter the gallery and switch page feel.',
								'untouchedcocktails-theme'
							),
							checked: showSeasonButtons,
							onChange: function ( value ) {
								setAttributes( { showSeasonButtons: value } );
							},
						} ),
						createElement( SelectControl, {
							label: __( 'Default season / filter term', 'untouchedcocktails-theme' ),
							help: __(
								'Initial filter and page feel when the gallery loads.',
								'untouchedcocktails-theme'
							),
							value: filterTerm,
							options: [
								{ label: __( 'All', 'untouchedcocktails-theme' ), value: 'all' },
								{ label: __( 'Springtime', 'untouchedcocktails-theme' ), value: 'springtime' },
								{ label: __( 'Summertime', 'untouchedcocktails-theme' ), value: 'summertime' },
								{ label: __( 'Autumnal', 'untouchedcocktails-theme' ), value: 'autumnal' },
								{ label: __( 'Winter', 'untouchedcocktails-theme' ), value: 'winter' },
							],
							onChange: function ( value ) {
								setAttributes( { filterTerm: value } );
							},
						} )
					),
					createElement( PanelColorSettings, {
						title: __( 'Page feel colors', 'untouchedcocktails-theme' ),
						initialOpen: false,
						colorSettings: [
							{
								value: attributes.backgroundColor || undefined,
								onChange: function ( value ) {
									setAttributes( { backgroundColor: value || '' } );
								},
								label: __( 'Page background', 'untouchedcocktails-theme' ),
							},
							{
								value: attributes.fontColor || undefined,
								onChange: function ( value ) {
									setAttributes( { fontColor: value || '' } );
								},
								label: __( 'Font / heading color', 'untouchedcocktails-theme' ),
							},
							{
								value: attributes.highlightColor || undefined,
								onChange: function ( value ) {
									setAttributes( { highlightColor: value || '' } );
								},
								label: __( 'Highlight / accent color', 'untouchedcocktails-theme' ),
							},
						],
					} )
				),
				createElement(
					'div',
					blockProps,
					createElement(
						'div',
						{
							style: {
								border: '2px dashed #241547',
								borderRadius: '8px',
								padding: '2rem',
								textAlign: 'center',
								background: attributes.backgroundColor
									? attributes.backgroundColor
									: 'rgba(255,255,255,0.6)',
								color: attributes.fontColor || undefined,
							},
						},
						createElement( 'strong', null, __( 'UC Drink Gallery', 'untouchedcocktails-theme' ) ),
						createElement(
							'p',
							{ style: { margin: '0.5rem 0 0', fontSize: '0.9em', opacity: 0.85 } },
							showSeasonButtons
								? __(
										'Seasonal buttons + drink grid render on the frontend. Feel colors and default season apply on load.',
										'untouchedcocktails-theme'
								  )
								: __(
										'Published drink posts render here on the frontend — randomized, filterable, one image per post.',
										'untouchedcocktails-theme'
								  )
						),
						filterTerm && filterTerm !== 'all'
							? createElement(
									'p',
									{
										style: {
											margin: '0.75rem 0 0',
											fontSize: '0.85em',
											color: attributes.highlightColor || '#452987',
										},
									},
									__( 'Default filter:', 'untouchedcocktails-theme' ) + ' ' + filterTerm
							  )
							: null
					)
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
