( function ( blocks, element, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var PlainText = blockEditor.PlainText;

	blocks.registerBlockType( 'scriptsandpixels/ai-assistant', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps(),
				el( PlainText, {
					__experimentalVersion: 2,
					tagName: 'button',
					type: 'button',
					className: 'wp-element-button spa-launch',
					value: props.attributes.label,
					placeholder: __( 'AI Assistant', 'scriptsandpixels-ai-assistant' ),
					disableLineBreaks: true,
					onChange: function ( label ) {
						props.setAttributes( { label: label } );
					},
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
