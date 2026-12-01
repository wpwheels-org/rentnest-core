/* global jQuery, rentnestCoreAdmin */
( function( $ ) {
	'use strict';

	// Tabs (arrow-key navigable).
	$( document ).on( 'click', '.frc-tab', function() {
		const $tab = $( this );
		const $box = $tab.closest( '.frc-box' );
		$box.find( '.frc-tab' ).attr( { 'aria-selected': 'false', tabindex: '-1' } );
		$tab.attr( { 'aria-selected': 'true', tabindex: '0' } );
		$box.find( '.frc-panel' ).attr( 'hidden', true );
		$( '#' + $tab.attr( 'aria-controls' ) ).removeAttr( 'hidden' );
	} );
	$( document ).on( 'keydown', '.frc-tab', function( e ) {
		if ( e.key !== 'ArrowRight' && e.key !== 'ArrowLeft' ) {
			return;
		}
		const $tabs = $( this ).closest( '.frc-tabs' ).find( '.frc-tab' );
		const i = $tabs.index( this );
		const next = $tabs.eq( ( i + ( e.key === 'ArrowRight' ? 1 : -1 ) + $tabs.length ) % $tabs.length );
		next.trigger( 'click' ).trigger( 'focus' );
		e.preventDefault();
	} );

	// Show "Available from" only for Available soon, "reserved mode" only for Reserved.
	function syncConditional() {
		const status = $( '#frc-status' ).val();
		$( '[data-show-when]' ).each( function() {
			const show = String( $( this ).data( 'showWhen' ) ).split( ' ' ).indexOf( status ) !== -1;
			$( this ).prop( 'hidden', ! show );
		} );
	}
	$( document ).on( 'change', '#frc-status', syncConditional );
	$( syncConditional );

	// Gallery picker.
	let frame;
	$( document ).on( 'click', '[data-gallery-pick]', function() {
		const $input = $( '#' + $( this ).data( 'galleryPick' ) );
		const $preview = $input.siblings( '[data-gallery-preview]' );
		frame = wp.media( {
			title: rentnestCoreAdmin.galleryTitle,
			button: { text: rentnestCoreAdmin.galleryButton },
			library: { type: 'image' },
			multiple: 'add',
		} );
		frame.on( 'open', function() {
			const selection = frame.state().get( 'selection' );
			String( $input.val() ).split( ',' ).filter( Boolean ).forEach( function( id ) {
				const att = wp.media.attachment( id );
				att.fetch();
				selection.add( att );
			} );
		} );
		frame.on( 'select', function() {
			const items = frame.state().get( 'selection' ).toJSON();
			$input.val( items.map( ( a ) => a.id ).join( ',' ) );
			$preview.empty();
			items.forEach( function( a ) {
				const src = ( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url );
				$preview.append( $( '<li>' ).append( $( '<img>', { src, alt: '' } ) ) );
			} );
		} );
		frame.open();
	} );
	$( document ).on( 'click', '[data-gallery-clear]', function() {
		const $input = $( '#' + $( this ).data( 'galleryClear' ) );
		$input.val( '' );
		$input.siblings( '[data-gallery-preview]' ).empty();
	} );
}( jQuery ) );
