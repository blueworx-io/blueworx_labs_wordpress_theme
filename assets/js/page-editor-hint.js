/**
 * A one-line hint at the top of the Block tab, for clients on a locked page.
 *
 * The server only loads this for those people, so it draws on every block that
 * is selected. The line goes in before the block's own settings, so it is the
 * first thing in the tab. Plain JavaScript on the React WordPress already
 * loads: no build step.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.blueworxPageEditorHint || ! wp.hooks || ! wp.blockEditor ) {
		return;
	}

	var h = wp.element.createElement;
	var InspectorControls = wp.blockEditor.InspectorControls;

	var withHint = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( ! props.isSelected ) {
				return h( BlockEdit, props );
			}
			return h(
				wp.element.Fragment,
				null,
				h(
					InspectorControls,
					null,
					h( 'p', { className: 'blueworx-block-hint' }, window.blueworxPageEditorHint.text )
				),
				h( BlockEdit, props )
			);
		};
	}, 'withBlueworxBlockHint' );

	wp.hooks.addFilter( 'editor.BlockEdit', 'blueworx/page-editor-hint', withHint );
}() );
