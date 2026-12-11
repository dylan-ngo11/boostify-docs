/* Boostify Docs - admin. */
( function ( $ ) {
	'use strict';

	var vars = window.bdocsAdmin || {};
	var status = $( '.bdocs-save-status' );
	var timer;

	function flash( text, isError ) {
		clearTimeout( timer );
		status.text( text ).toggleClass( 'is-error', !! isError ).addClass( 'is-visible' );
		timer = setTimeout( function () {
			status.removeClass( 'is-visible' );
		}, 2500 );
	}

	// Drag & drop ordering inside the same parent.
	$( '.bdocs-sortable' ).each( function () {
		$( this ).sortable( {
			items: '> li',
			handle: '> .bdocs-row > .bdocs-handle',
			axis: 'y',
			placeholder: 'bdocs-placeholder',
			forcePlaceholderSize: true,
			update: function () {
				var ids = $( this ).children( 'li' ).map( function () {
					return $( this ).data( 'id' );
				} ).get();

				$.post( vars.ajaxurl, {
					action: 'bdocs_sort',
					nonce: vars.nonce,
					ids: ids
				} ).done( function ( resp ) {
					flash( resp && resp.success ? vars.saved : vars.error, ! ( resp && resp.success ) );
				} ).fail( function () {
					flash( vars.error, true );
				} );
			}
		} );
	} );

	// Collapse / expand.
	$( '.bdocs-tree' ).on( 'click', '.bdocs-toggle', function () {
		var btn = $( this );
		var open = btn.attr( 'aria-expanded' ) === 'true';
		btn.attr( 'aria-expanded', open ? 'false' : 'true' );
	} );

	// Migration confirm.
	$( '.bdocs-migrate-form' ).on( 'submit', function ( e ) {
		var msg = $( this ).data( 'confirm' ) || vars.confirmMigrate;
		if ( msg && ! window.confirm( msg ) ) {
			e.preventDefault();
		}
	} );
}( jQuery ) );
