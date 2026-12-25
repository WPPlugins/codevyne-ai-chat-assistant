/**
 * Codevyne AI Chat Assistant: "AI Chat" block for the block editor.
 * Plain JavaScript (no build step). The block is rendered on the server.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'codevynewp-ai/chat', {
		edit: function ( props ) {
			var attrs = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Chat settings', 'codevyne-ai-chat-assistant' ) },
						el( TextControl, {
							label: __( 'Height', 'codevyne-ai-chat-assistant' ),
							help: __( 'For example 640px, 80vh or 40rem.', 'codevyne-ai-chat-assistant' ),
							value: attrs.height,
							onChange: function ( value ) {
								props.setAttributes( { height: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Colour theme', 'codevyne-ai-chat-assistant' ),
							value: attrs.theme,
							options: [
								{ label: __( 'Use the plugin setting', 'codevyne-ai-chat-assistant' ), value: '' },
								{ label: __( 'Light', 'codevyne-ai-chat-assistant' ), value: 'light' },
								{ label: __( 'Dark', 'codevyne-ai-chat-assistant' ), value: 'dark' },
								{ label: __( "Follow the visitor's device", 'codevyne-ai-chat-assistant' ), value: 'auto' }
							],
							onChange: function ( value ) {
								props.setAttributes( { theme: value } );
							}
						} )
					)
				),
				el( Placeholder, {
					icon: 'format-chat',
					label: __( 'AI Chat', 'codevyne-ai-chat-assistant' ),
					instructions: __( 'The AI chat shows here on the live page. Change the assistant in Codevyne AI Chat > Settings.', 'codevyne-ai-chat-assistant' )
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
