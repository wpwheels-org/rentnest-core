/**
 * Registers the RentNest dynamic blocks in the editor with a live server-side preview
 * and auto-generated sidebar controls (from each block's attributes in block.json).
 * Built from assets/js into assets/build/js.
 * @param {Object} wp WordPress global.
 */
( function( wp ) {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl, TextControl, __experimentalNumberControl: NumberControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { __ } = wp.i18n;

	const SKIP = [ 'className', 'lock', 'metadata', 'style', 'fontSize', 'textColor' ];
	const humanize = ( key ) => key.replace( /([A-Z])/g, ' $1' ).replace( /^./, ( c ) => c.toUpperCase() );

	function controlsFor( name, attributes, setAttributes ) {
		const type = getBlockType( name );
		const defs = ( type && type.attributes ) || {};
		return Object.keys( defs )
			.filter( ( key ) => ! SKIP.includes( key ) )
			.map( ( key ) => {
				const def = defs[ key ];
				const common = { key, label: humanize( key ), __nextHasNoMarginBottom: true };
				if ( def.enum ) {
					return el( SelectControl, Object.assign( {}, common, {
						value: attributes[ key ],
						options: def.enum.map( ( v ) => ( { label: humanize( String( v ) ), value: v } ) ),
						onChange: ( v ) => setAttributes( { [ key ]: v } ),
					} ) );
				}
				if ( def.type === 'boolean' ) {
					return el( ToggleControl, Object.assign( {}, common, {
						checked: !! attributes[ key ],
						onChange: ( v ) => setAttributes( { [ key ]: v } ),
					} ) );
				}
				if ( def.type === 'number' && NumberControl ) {
					return el( NumberControl, Object.assign( {}, common, {
						value: attributes[ key ],
						onChange: ( v ) => setAttributes( { [ key ]: Number( v ) } ),
					} ) );
				}
				return el( TextControl, Object.assign( {}, common, {
					value: attributes[ key ] || '',
					help: key === 'fields' ? __( 'Comma-separated field keys, e.g. bedrooms,bathrooms,area,rent', 'rentnest-core' ) : undefined,
					onChange: ( v ) => setAttributes( { [ key ]: v } ),
				} ) );
			} );
	}

	( window.rentnestCoreBlocks || [] ).forEach( ( name ) => {
		const Edit = ( props ) => {
			const blockProps = useBlockProps( { className: 'frc-editor-preview' } );
			const controls = controlsFor( name, props.attributes, props.setAttributes );
			const query = props.context && props.context.postId ? { post_id: props.context.postId } : undefined;
			return el(
				Fragment,
				null,
				controls.length
					? el( InspectorControls, null, el( PanelBody, { title: __( 'Settings', 'rentnest-core' ) }, controls ) )
					: null,
				el( 'div', blockProps,
					el( ServerSideRender, {
						block: name,
						attributes: props.attributes,
						urlQueryArgs: query,
						skipBlockSupportAttributes: true,
					} ),
				),
			);
		};
		registerBlockType( name, {
			edit: Edit,
			save: () => null,
		} );
	} );
}( window.wp ) );
