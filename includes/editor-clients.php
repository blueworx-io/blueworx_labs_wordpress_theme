<?php
/**
 * No code view and no Custom HTML block for client logins.
 *
 * In the page and post editor, anyone who is not an administrator loses the
 * code editor (the "Code editor" choice in the editor's menu) and cannot add a
 * Custom HTML block. This covers every page and post, blog posts included. A
 * Custom HTML block already on a page stays and still shows; clients just
 * cannot add new ones or change the HTML in one. Administrators keep both.
 * Other editors (synced patterns, templates) are left as they are.
 *
 * The locked-page rules in the page lock are separate and stay as they are.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the editor being opened is one this rule covers for this person.
 *
 * It covers the page and post editor, for everyone but administrators.
 * Administrators are the same people who can lock and unlock pages.
 *
 * @param object|null $context Block editor context.
 * @return bool
 */
function blueworx_editor_clients_apply( $context ) {
	if ( empty( $context->post->post_type ) || current_user_can( 'manage_options' ) ) {
		return false;
	}

	$types = (array) apply_filters( 'blueworx_editor_clients_post_types', array( 'page', 'post' ) );

	return in_array( $context->post->post_type, $types, true );
}

/**
 * Turns the code editor off for client logins.
 *
 * @param array       $settings Block editor settings.
 * @param object|null $context  Block editor context.
 * @return array
 */
function blueworx_editor_clients_settings( $settings, $context = null ) {
	if ( blueworx_editor_clients_apply( $context ) ) {
		$settings['codeEditingEnabled'] = false;
	}

	return $settings;
}

/**
 * Keeps Custom HTML as it is, in the browser.
 *
 * Three parts. The block is kept out of the inserter's lists. A Custom HTML
 * block already on the page shows as it looks, with nothing to edit. And any
 * change the person makes that would leave the page with more Custom HTML than
 * it had (Duplicate, paste, a duplicated Group, an edited block, a restored older
 * version) is refused
 * before WordPress records it, so it takes no step in Undo, and the editor is put
 * back as it was; nothing else on the page goes with it. Moving existing Custom
 * HTML by cut and paste, or restoring the browser's backup of the page, still
 * works, because the HTML in it is not new. Changes other people send in while
 * editing the same page at the same time do not pass through this, and what they
 * add counts as already on the page.
 *
 * Done in the browser so that, when every block is allowed, blocks that
 * plugins register only in JavaScript are not dropped from the list.
 *
 * @return void
 */
function blueworx_editor_clients_guard_html() {
	static $added = false;

	if ( $added ) {
		return;
	}
	$added = true;

	$notice = wp_json_encode( __( "Custom HTML can't be added or changed here, so that change was undone.", 'blueworx-labs-wordpress' ) );

	$script = <<<'JS'
( function () {
	// The HTML a Custom HTML block holds: an attribute before WordPress 7.1,
	// the block's own inner content since.
	function htmlOf( block ) {
		return String( wp.blocks.getBlockContent( block ) || block.attributes.content || '' );
	}

	// How many blocks of each piece of Custom HTML there are. A Map, so any text
	// at all can be a key.
	function tally( blocks, into ) {
		( blocks || [] ).forEach( function ( block ) {
			if ( 'core/html' === block.name ) {
				var key = htmlOf( block );
				into.set( key, ( into.get( key ) || 0 ) + 1 );
			}
			tally( block.innerBlocks, into );
		} );
		return into;
	}

	wp.hooks.addFilter( 'blocks.registerBlockType', 'blueworx/no-new-custom-html', function ( settings, name ) {
		if ( 'core/html' !== name ) { return settings; }
		return Object.assign( {}, settings, { supports: Object.assign( {}, settings.supports, { inserter: false } ) } );
	} );

	// An existing Custom HTML block shows what it draws, with no HTML to edit.
	wp.hooks.addFilter( 'editor.BlockEdit', 'blueworx/custom-html-read-only', function ( BlockEdit ) {
		function ReadOnlyHtml( props ) {
			var el = wp.element.createElement;
			var block = wp.data.useSelect( function ( select ) {
				return select( 'core/block-editor' ).getBlock( props.clientId );
			}, [ props.clientId ] );
			// Drawn without its scripts and event handlers, as WordPress does in its
			// own preview, so opening the page in the editor runs nothing. The saved
			// HTML is not touched.
			var html = wp.element.useMemo( function () {
				return block ? wp.dom.safeHTML( htmlOf( block ) ) : '';
			}, [ block ] );
			// Blocks inside it that are drawn by the server (Latest Posts, say) have
			// no HTML of their own to put in the frame, so they are shown below it.
			var dynamic = wp.element.useMemo( function () {
				return ( block ? block.innerBlocks : [] ).filter( function ( inner ) {
					return ! String( wp.blocks.getBlockContent( inner ) ).trim();
				} );
			}, [ block ] );
			// The editor's own styles, as WordPress gives them to its own preview.
			var editorStyles = wp.data.useSelect( function ( select ) {
				return select( 'core/block-editor' ).getSettings().styles;
			}, [] );
			var styles = wp.element.useMemo( function () {
				return [
					'html,body,:root{margin:0!important;padding:0!important;overflow:visible!important;min-height:auto!important}',
				].concat( wp.blockEditor.transformStyles( ( editorStyles || [] ).filter( function ( style ) { return style.css; } ) ) );
			}, [ editorStyles ] );
			return el( 'div', wp.blockEditor.useBlockProps( { className: 'blueworx-custom-html-read-only' } ),
				el( wp.components.SandBox, { html: html, styles: styles, title: 'Custom HTML' } ),
				dynamic.length ? el( wp.blockEditor.BlockPreview, { blocks: dynamic, viewportWidth: 1200 } ) : null );
		}
		return function ( props ) {
			return wp.element.createElement( 'core/html' === props.name ? ReadOnlyHtml : BlockEdit, props );
		};
	} );

	// Every change the person makes to the page goes through the editor's
	// editEntityRecord, and so does nothing that other people editing the same
	// page at the same time send in: theirs are applied directly. So a change
	// that would leave more Custom HTML than the page had is refused here, before
	// WordPress records it, and the editor is put back as it was (a step that is
	// kept out of Undo). Anything another person added is part of "as it was", so
	// it is never taken for the client's own.
	var allowed = null;
	var saved = null;
	function install() {
		var core;
		try { core = wp.data.dispatch( 'core' ); } catch ( error ) { return; }
		if ( ! core || ! core.editEntityRecord || core.editEntityRecord.blueworxGuard ) { return; }
		var original = core.editEntityRecord;
		function guarded( kind, name, id, edits ) {
			var post = wp.data.select( 'core/editor' );
			if ( 'postType' !== kind || ! edits || ! post || ! post.getCurrentPostId
				|| name !== post.getCurrentPostType() || Number( id ) !== Number( post.getCurrentPostId() ) ) {
				return original.apply( this, arguments );
			}
			// The page's blocks as they would be after this change: the list the
			// editor sends, or, for a restored revision, the content it sends as text.
			var incoming = edits.blocks || ( 'string' === typeof edits.content ? wp.blocks.parse( edits.content ) : null );
			if ( ! incoming ) {
				return original.apply( this, arguments );
			}
			// What was saved is the new starting point: HTML deleted and saved stays deleted.
			var content = post.getCurrentPostAttribute( 'content' ) || '';
			if ( content !== saved ) {
				saved = content;
				allowed = tally( wp.blocks.parse( content ), new Map() );
			}
			var before = post.getPostEdits().blocks || wp.blocks.parse( post.getEditedPostContent() );
			// What the page holds now, other people's changes included, is allowed.
			tally( before, new Map() ).forEach( function ( count, key ) {
				if ( count > ( allowed.get( key ) || 0 ) ) { allowed.set( key, count ); }
			} );
			var now = tally( incoming, new Map() );
			var fine = Array.from( now.keys() ).every( function ( key ) { return now.get( key ) <= ( allowed.get( key ) || 0 ); } );
			if ( fine ) {
				return original.apply( this, arguments );
			}
			wp.data.dispatch( 'core/notices' ).createNotice( 'info', NOTICE, { type: 'snackbar', id: 'blueworx-no-custom-html' } );
			if ( ! edits.blocks ) {
				// Text from a revision never reached the editor, so there is nothing to put back.
				return Promise.resolve();
			}
			// A new list of the same blocks, so the editor cannot mistake it for the one
			// it has. Only the blocks: the page is not marked as changed.
			return original.call( this, kind, name, id, { blocks: before.slice() }, { undoIgnore: true } );
		}
		guarded.blueworxGuard = true;
		core.editEntityRecord = guarded;
	}
	install();
	document.addEventListener( 'DOMContentLoaded', install );
	wp.data.subscribe( install );
}() );
JS;

	wp_add_inline_script( 'wp-blocks', str_replace( 'NOTICE', $notice, $script ) );
}

/**
 * Keeps Custom HTML out of what client logins can add, and existing ones as they are.
 *
 * @param bool|string[] $allowed Allowed block names, or true for all.
 * @param object|null   $context Block editor context.
 * @return bool|string[]
 */
function blueworx_editor_clients_blocks( $allowed, $context = null ) {
	if ( ! blueworx_editor_clients_apply( $context ) ) {
		return $allowed;
	}

	// The site's own list is left as it is, even one that is false or has no
	// Custom HTML in it: taking it out would stop an existing block being cut and
	// pasted back. The browser guard keeps new ones out and shows existing ones
	// read-only.
	blueworx_editor_clients_guard_html();

	return $allowed;
}

// After the page lock's own, which runs at the default priority.
add_filter( 'block_editor_settings_all', 'blueworx_editor_clients_settings', 20, 2 );
add_filter( 'allowed_block_types_all', 'blueworx_editor_clients_blocks', 20, 2 );
