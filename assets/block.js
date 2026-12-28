( function ( blocks, element, components, blockEditor, ServerSideRender ) {
	const el = element.createElement;
	const { objekte = [], titel = '' } = window.kmMiete || {};
	blocks.registerBlockType( 'kiss/miete', {
		edit( { attributes, setAttributes } ) {
			return el( 'div', blockEditor.useBlockProps(),
				el( blockEditor.InspectorControls, {},
					el( components.PanelBody, { title: titel },
						el( components.SelectControl, { label: titel, value: attributes.objekt, options: objekte, onChange: ( objekt ) => setAttributes( { objekt } ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } )
					)
				),
				el( components.Disabled, {}, el( ServerSideRender, { block: 'kiss/miete', attributes, skipBlockSupportAttributes: true } ) )
			);
		},
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.serverSideRender );
