/**
 * Registers the RentNest dynamic blocks in the editor with a live server-side preview
 * and auto-generated sidebar controls (from each block's attributes in block.json).
 * Built from assets/js into assets/build/js.
 * @param {Object} wp WordPress global.
 */
( function( wp ) {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { createElement: el, Fragment, useState, useEffect } = wp.element;
	const { useBlockProps, InspectorControls, MediaUpload, MediaUploadCheck } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl, TextControl, CheckboxControl, BaseControl, Button, Disabled, Spinner, __experimentalNumberControl: NumberControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const apiFetch = wp.apiFetch;
	const { useSelect } = wp.data;
	const { __, _n, sprintf } = wp.i18n;

	const SKIP = [ 'className', 'lock', 'metadata', 'style', 'fontSize', 'textColor' ];
	const humanize = ( key ) => key.replace( /([A-Z])/g, ' $1' ).replace( /^./, ( c ) => c.toUpperCase() );

	/**
	 * Unique integer floors, lowest first: the shape the floors attribute is saved in.
	 * @param {Array} list Raw values.
	 * @return {number[]} Clean floors.
	 */
	const cleanFloors = ( list ) => Array.from( new Set(
		( Array.isArray( list ) ? list : [] )
			.map( ( v ) => parseInt( v, 10 ) )
			.filter( ( v ) => ! Number.isNaN( v ) ),
	) ).sort( ( a, b ) => a - b );

	/**
	 * Floors picker. Options come live from the flats that are published, so a new
	 * floor shows up as soon as a flat on it exists. Nothing checked = every floor.
	 * @param {Object}   props          Control props.
	 * @param {Array}    props.value    Selected floors.
	 * @param {Function} props.onChange Receives the new floors.
	 * @return {Object} Element.
	 */
	function FloorsControl( { value, onChange } ) {
		const [ floors, setFloors ] = useState( null );
		const [ failed, setFailed ] = useState( false );
		const selected = cleanFloors( value );

		useEffect( () => {
			let live = true;
			apiFetch( { path: '/rentnest-core/v1/floors' } )
				.then( ( list ) => live && setFloors( Array.isArray( list ) ? list : [] ) )
				.catch( () => {
					if ( live ) {
						setFailed( true );
						setFloors( [] );
					}
				} );
			return () => {
				live = false;
			};
		}, [] );

		// Keep floors that are selected but no longer have a flat, so they can be unchecked.
		const known = ( floors || [] ).map( ( f ) => f.value );
		const options = ( floors || [] ).map( ( f ) => ( {
			value: f.value,
			label: f.label,
			help: sprintf( /* translators: %d: number of flats */ _n( '%d flat', '%d flats', f.count, 'rentnest-core' ), f.count ),
		} ) ).concat( selected.filter( ( v ) => ! known.includes( v ) ).map( ( v ) => ( {
			value: v,
			/* translators: %d: floor number */
			label: sprintf( __( 'Floor %d', 'rentnest-core' ), v ),
			help: __( 'No published flats on this floor', 'rentnest-core' ),
		} ) ) ).sort( ( a, b ) => b.value - a.value ); // Top floor first, like the stack.

		const toggle = ( floor, on ) => onChange( cleanFloors( on ? selected.concat( floor ) : selected.filter( ( v ) => v !== floor ) ) );

		let body;
		if ( null === floors ) {
			body = el( Spinner );
		} else if ( ! options.length ) {
			body = el( 'p', null, failed
				? __( 'Could not load floors. Every floor is shown.', 'rentnest-core' )
				: __( 'No flats are published yet. Every floor will be shown.', 'rentnest-core' ) );
		} else {
			body = options.map( ( o ) => el( CheckboxControl, {
				key: o.value,
				label: o.label,
				help: o.help,
				checked: selected.includes( o.value ),
				onChange: ( on ) => toggle( o.value, on ),
				__nextHasNoMarginBottom: true,
			} ) );
		}

		return el( BaseControl, {
			id: 'rentnest-core-floors',
			label: __( 'Floors', 'rentnest-core' ),
			help: selected.length
				? __( 'Only the checked floors are shown.', 'rentnest-core' )
				: __( 'Nothing checked: every floor is shown.', 'rentnest-core' ),
			__nextHasNoMarginBottom: true,
		},
		body,
		selected.length ? el( Button, { variant: 'link', onClick: () => onChange( [] ) }, __( 'Show all floors', 'rentnest-core' ) ) : null,
		);
	}

	/**
	 * Build a media library picker for an attribute that stores an image ID (0 = none).
	 * @param {Object}  opts       Options.
	 * @param {string}  opts.id    Control ID.
	 * @param {string}  opts.label Label.
	 * @param {string}  opts.help  Help text.
	 * @param {boolean} opts.dark  Preview on a dark background, like the front page photos.
	 * @return {Function} Control component.
	 */
	const imageControl = ( { id, label, help, dark } ) => function ImageControl( { value, onChange } ) {
		const media = useSelect( ( select ) => value ? select( 'core' ).getMedia( value, { context: 'view' } ) : null, [ value ] );
		return el( BaseControl, { id, label, help, __nextHasNoMarginBottom: true },
			media && media.source_url ? el( 'div', {
				style: { padding: '12px', marginBottom: '8px', borderRadius: '2px', border: '1px solid #ddd', background: dark ? '#141a18' : '#fff' },
			}, el( 'img', { src: media.source_url, alt: '', style: { display: 'block', maxWidth: '100%', maxHeight: '80px' } } ) ) : null,
			el( MediaUploadCheck, null, el( MediaUpload, {
				allowedTypes: [ 'image' ],
				value: value || undefined,
				onSelect: ( image ) => onChange( image.id ),
				render: ( { open } ) => el( 'div', { style: { display: 'flex', gap: '12px' } },
					el( Button, { id, variant: 'secondary', onClick: open, 'aria-label': ( value ? __( 'Replace', 'rentnest-core' ) : __( 'Choose image', 'rentnest-core' ) ) + ': ' + label },
						value ? __( 'Replace', 'rentnest-core' ) : __( 'Choose image', 'rentnest-core' ) ),
					value ? el( Button, { variant: 'link', isDestructive: true, onClick: () => onChange( 0 ), 'aria-label': __( 'Remove', 'rentnest-core' ) + ': ' + label }, __( 'Remove', 'rentnest-core' ) ) : null,
				),
			} ) ),
		);
	};

	// Attributes whose control is not derived from its type.
	const CUSTOM = {
		floors: FloorsControl,
		logoId: imageControl( {
			id: 'rentnest-core-logo',
			label: __( 'Site logo', 'rentnest-core' ),
			help: __( 'Shown over the dark photos on the front page. Empty: the WordPress site logo, or the site title.', 'rentnest-core' ),
			dark: true,
		} ),
		transparentLogoId: imageControl( {
			id: 'rentnest-core-transparent-logo',
			label: __( 'Transparent logo', 'rentnest-core' ),
			help: __( 'Transparent background with dark text, shown on light backgrounds and all other pages. Empty: the site logo is used.', 'rentnest-core' ),
		} ),
	};

	function controlsFor( name, attributes, setAttributes ) {
		const type = getBlockType( name );
		const defs = ( type && type.attributes ) || {};
		return Object.keys( defs )
			.filter( ( key ) => ! SKIP.includes( key ) )
			.map( ( key ) => {
				const def = defs[ key ];
				const common = { key, label: humanize( key ), __nextHasNoMarginBottom: true };
				if ( CUSTOM[ key ] ) {
					return el( CUSTOM[ key ], {
						key,
						value: attributes[ key ],
						onChange: ( v ) => setAttributes( { [ key ]: v } ),
					} );
				}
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
				// Disabled: a followed link or sent form would navigate the editor canvas away and crash the editor.
				el( 'div', blockProps,
					el( Disabled, null,
						el( ServerSideRender, {
							block: name,
							attributes: props.attributes,
							urlQueryArgs: query,
							skipBlockSupportAttributes: true,
						} ),
					),
				),
			);
		};
		registerBlockType( name, {
			edit: Edit,
			save: () => null,
		} );
	} );
}( window.wp ) );
