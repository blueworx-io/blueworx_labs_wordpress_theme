/**
 * The Google panel in the block editor's sidebar: show the page in search
 * results, hide it, or mark it as a thank-you page (which hides it too). Saved
 * as post meta with the page. Plain JavaScript on the React WordPress already
 * loads: no build step.
 */
(function () {
	'use strict';

	if ( ! window.wp || ! window.blueworxSearchVisibility ) {
		return;
	}

	var config = window.blueworxSearchVisibility;
	var h = wp.element.createElement;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	if ( ! Panel || ! wp.plugins || ! wp.data ) {
		return;
	}

	function SearchVisibilityPanel() {
		var meta = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		var editPost = wp.data.useDispatch( 'core/editor' ).editPost;
		var value = meta[ config.metaKey ] || '';

		function setValue( next ) {
			var change = {};
			change[ config.metaKey ] = next;
			editPost( { meta: change } );
		}

		var children = [];

		if ( config.automatic ) {
			// The page is hidden whatever is chosen, so the choice is not offered.
			children.push( h( 'p', { key: 'automatic', className: 'blueworx-search-visibility__automatic' }, config.automatic ) );
		} else {
			children.push(
				h( wp.components.RadioControl, {
					key: 'choice',
					label: config.copy.label,
					help: config.copy.help,
					selected: value,
					options: [
						{ label: config.copy.show, value: '' },
						{ label: config.copy.hide, value: 'hide' },
						{ label: config.copy.thank_you, value: 'thank-you' },
					],
					onChange: setValue,
				} )
			);
		}

		return h( Panel, { name: 'blueworx-search-visibility', title: config.copy.title, className: 'blueworx-search-visibility' }, children );
	}

	wp.plugins.registerPlugin( 'blueworx-search-visibility', {
		render: SearchVisibilityPanel,
		icon: null,
	} );
}() );
