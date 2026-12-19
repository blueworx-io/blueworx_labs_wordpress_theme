/**
 * Puts one line at the top of the Block tab: what a client can change here.
 *
 * The line is the block's own description, which WordPress draws first in the
 * tab. A variation (a Row is a Group) has a description of its own, so that is
 * swapped too. WordPress runs this filter again over blocks that registered
 * before it, so the order the scripts load in does not matter.
 */
( function ( wp, hint ) {
	'use strict';

	if ( ! wp || ! wp.hooks || ! hint || ! hint.text ) {
		return;
	}

	wp.hooks.addFilter( 'blocks.registerBlockType', 'blueworx/editor-hint', function ( settings ) {
		var changed = Object.assign( {}, settings, { description: hint.text } );
		if ( Array.isArray( settings.variations ) ) {
			changed.variations = settings.variations.map( function ( variation ) {
				return Object.assign( {}, variation, { description: hint.text } );
			} );
		}
		return changed;
	} );
}( window.wp, window.blueworxEditorHint ) );
