/**
 * A one-line hint at the top of the Block tab, for clients on a locked page.
 *
 * The server loads this only for people who cannot manage the lock, on a
 * post the lock covers. Whether the hint shows is then read live from the
 * editor, the way the lock's own panel does: the page must be locked right now
 * and must already have its sections saved. So a new page, which is locked
 * from the start but still lets the client add its first sections, shows
 * nothing, and a page an administrator unlocks while it is open loses the line
 * at once. The line goes in before the block's own settings, so it is the first
 * thing in the tab. Plain JavaScript on the React WordPress already loads: no
 * build step.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.blueworxPageEditorHint || ! wp.hooks || ! wp.blockEditor || ! wp.data ) {
		return;
	}

	var config = window.blueworxPageEditorHint;
	var h = wp.element.createElement;
	var InspectorControls = wp.blockEditor.InspectorControls;

	// True while the page is locked and its sections are saved.
	function useHintWanted() {
		return wp.data.useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			var meta = editor.getEditedPostAttribute( 'meta' ) || {};
			var content = editor.getCurrentPostAttribute( 'content' ) || '';
			return !! meta[ config.metaKey ] && /<!--\s+wp:/.test( content );
		}, [] );
	}

	var withHint = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var wanted = useHintWanted();
			if ( ! props.isSelected || ! wanted ) {
				return h( BlockEdit, props );
			}
			return h(
				wp.element.Fragment,
				null,
				h(
					InspectorControls,
					null,
					h( 'p', { className: 'blueworx-block-hint' }, config.text )
				),
				h( BlockEdit, props )
			);
		};
	}, 'withBlueworxBlockHint' );

	wp.hooks.addFilter( 'editor.BlockEdit', 'blueworx/page-editor-hint', withHint );
}() );
