( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.blockEditor || ! wp.element || ! wp.components || ! wp.serverSideRender ) {
		return;
	}

	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var TextControl = wp.components.TextControl;
	var Placeholder = wp.components.Placeholder;
	var ServerSideRender = wp.serverSideRender;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'uc/article-source', {
		edit: function ( props ) {
			var url = props.attributes.url || '';
			var blockProps = useBlockProps();

			return el(
				'div',
				blockProps,
				el(
					Placeholder,
					{
						label: __( 'Article Source', 'untouchedcocktails-theme' ),
						instructions: __( 'Paste any article, video, or website URL.', 'untouchedcocktails-theme' ),
					},
					el( TextControl, {
						value: url,
						placeholder: 'https://',
						onChange: function ( value ) {
							props.setAttributes( { url: value } );
						},
					} )
				),
				url
					? el( ServerSideRender, {
							block: 'uc/article-source',
							attributes: { url: url },
					  } )
					: null
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
