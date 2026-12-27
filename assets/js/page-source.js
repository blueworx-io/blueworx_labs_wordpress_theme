/**
 * The Source panel in the page editor's sidebar, and the hold on publishing
 * until a page has a source.
 *
 * A page a plugin claims (a store page, a legal page) has its source set for
 * it, and the panel only says so. Any other page is given one here. Until it
 * has one, the final Publish button is held back and the editor says why, with
 * a button to use the default. Saving a draft is never held back: a page only
 * needs a source to go live. Plain JavaScript on the React WordPress already
 * loads: no build step.
 */
(function () {
	'use strict';

	if ( ! window.wp || ! window.blueworxPageSource ) {
		return;
	}

	var config = window.blueworxPageSource;
	var h = wp.element.createElement;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var PrePublish = ( wp.editor && wp.editor.PluginPrePublishPanel ) || ( wp.editPost && wp.editPost.PluginPrePublishPanel );
	var LOCK = 'blueworx-page-source';
	var NOTICE = 'blueworx-page-source-required';
	var LIVE = [ 'publish', 'future', 'private' ];

	if ( ! Panel || ! wp.plugins || ! wp.data || ! wp.components ) {
		return;
	}

	var defaultChoice = ( config.choices || [] ).filter( function ( choice ) {
		return choice.value === config.defaultKey;
	} )[ 0 ];

	/**
	 * The page's chosen source, and a way to change it.
	 *
	 * @return {{value: string, setValue: Function}}
	 */
	function useSource() {
		var meta = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		var editPost = wp.data.useDispatch( 'core/editor' ).editPost;

		return {
			value: meta[ config.metaKey ] || '',
			setValue: function ( next ) {
				var change = {};
				change[ config.metaKey ] = next;
				editPost( { meta: change } );
			},
		};
	}

	/**
	 * The choice itself, with the warning while nothing is chosen.
	 *
	 * @return {Element}
	 */
	function SourceControl() {
		var source = useSource();
		var children = [];

		if ( ! source.value ) {
			var actions = [];

			if ( defaultChoice ) {
				actions.push( {
					label: config.copy.useIt.replace( '%s', defaultChoice.label ),
					onClick: function () {
						source.setValue( defaultChoice.value );
					},
				} );
			}

			children.push(
				h(
					wp.components.Notice,
					{ key: 'required', status: 'warning', isDismissible: false, actions: actions, className: 'blueworx-page-source__required' },
					config.copy.required
				)
			);
		}

		children.push(
			h( wp.components.SelectControl, {
				key: 'choice',
				label: config.copy.label,
				help: config.copy.help,
				value: source.value,
				options: [ { label: config.copy.choose, value: '' } ].concat( config.choices || [] ),
				onChange: source.setValue,
				__nextHasNoMarginBottom: true,
			} )
		);

		return h( 'div', { className: 'blueworx-page-source' }, children );
	}

	/**
	 * Holds back publishing while the page has no source.
	 *
	 * Saving is locked only when it would put the page live: the final Publish
	 * button in the pre-publish checks, the Publish button itself when those
	 * checks are switched off, and Update on a page that is live already. Save
	 * draft stays free. While locked, the editor's notice bar says why.
	 *
	 * @return {null}
	 */
	function PublishHold() {
		var source = useSource();
		var state = wp.data.useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			var editPost = select( 'core/edit-post' );
			var opened = editor.isPublishSidebarOpened ? editor.isPublishSidebarOpened() : ( editPost && editPost.isPublishSidebarOpened && editPost.isPublishSidebarOpened() );
			var enabled = editor.isPublishSidebarEnabled ? editor.isPublishSidebarEnabled() : true;

			return {
				live: LIVE.indexOf( editor.getCurrentPostAttribute( 'status' ) ) !== -1,
				opened: !! opened,
				enabled: !! enabled,
			};
		}, [] );
		var editorActions = wp.data.useDispatch( 'core/editor' );
		var notices = wp.data.useDispatch( 'core/notices' );
		var hold = ! source.value && ( state.live || state.opened || ! state.enabled );

		wp.element.useEffect(
			function () {
				if ( hold ) {
					editorActions.lockPostSaving( LOCK );

					var actions = [];
					if ( defaultChoice ) {
						actions.push( {
							label: config.copy.useIt.replace( '%s', defaultChoice.label ),
							onClick: function () {
								source.setValue( defaultChoice.value );
							},
						} );
					}

					notices.createWarningNotice( config.copy.required, { id: NOTICE, isDismissible: false, actions: actions } );
				} else {
					editorActions.unlockPostSaving( LOCK );
					notices.removeNotice( NOTICE );
				}
			},
			[ hold ]
		);

		return null;
	}

	function PageSource() {
		if ( config.claimed ) {
			return h(
				Panel,
				{ name: 'blueworx-page-source', title: config.copy.title, className: 'blueworx-page-source-panel' },
				h( 'p', { className: 'blueworx-page-source__claimed' }, config.copy.claimed.replace( '%s', config.claimed ) )
			);
		}

		var parts = [
			h( Panel, { key: 'panel', name: 'blueworx-page-source', title: config.copy.title, className: 'blueworx-page-source-panel' }, h( SourceControl ) ),
			h( PublishHold, { key: 'hold' } ),
		];

		if ( PrePublish ) {
			parts.push( h( PrePublish, { key: 'pre', title: config.copy.title, initialOpen: true, className: 'blueworx-page-source-prepublish' }, h( SourceControl ) ) );
		}

		return h( wp.element.Fragment, null, parts );
	}

	wp.plugins.registerPlugin( 'blueworx-page-source', {
		render: PageSource,
		icon: null,
	} );
}() );
