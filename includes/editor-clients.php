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
 * change that leaves the page with Custom HTML it did not have when it opened
 * (Duplicate, paste, a duplicated Group, an edited block) is undone whole, so
 * nothing else on the page goes with it. Moving existing Custom HTML by cut and
 * paste, or restoring the browser's backup of the page, still works, because
 * the HTML in it is not new. While others edit the same post at the same time
 * their changes cannot be told from the client's own, so that undo is off then.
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

	// Whether other people can edit this post at the same time. Their changes
	// arrive in the same list of blocks as the client's own and cannot be told
	// apart from them, so the undo of a copy is left off then, rather than risk
	// undoing an administrator's work. Custom HTML still cannot be added from the
	// inserter or the code editor, and an existing block still shows read-only.
	function sharedEditing() {
		var post = wp.data.select( 'core/editor' );
		var config = wp.data.select( 'core' ).getEntityConfig( 'postType', post.getCurrentPostType() );
		return !! ( config && config.syncConfig );
	}

	wp.hooks.addFilter( 'blocks.registerBlockType', 'blueworx/no-new-custom-html', function ( settings, name ) {
		if ( 'core/html' !== name ) { return settings; }
		return Object.assign( {}, settings, { supports: Object.assign( {}, settings.supports, { inserter: false } ) } );
	} );

	// An existing Custom HTML block shows what it draws, with no HTML to edit.
	wp.hooks.addFilter( 'editor.BlockEdit', 'blueworx/custom-html-read-only', function ( BlockEdit ) {
		function ReadOnlyHtml( props ) {
			var el = wp.element.createElement;
			var html = wp.data.useSelect( function ( select ) {
				var block = select( 'core/block-editor' ).getBlock( props.clientId );
				return block ? htmlOf( block ) : '';
			}, [ props.clientId ] );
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
				el( wp.components.SandBox, { html: html, styles: styles, title: 'Custom HTML' } ) );
		}
		return function ( props ) {
			return wp.element.createElement( 'core/html' === props.name ? ReadOnlyHtml : BlockEdit, props );
		};
	} );

	var allowed = null;
	var seen = null;
	var good = null;
	wp.data.subscribe( function () {
		var post = wp.data.select( 'core/editor' );
		if ( ! post || ! post.getCurrentPostId || ! post.getCurrentPostId() ) { return; }
		if ( null === allowed ) {
			allowed = tally( wp.blocks.parse( post.getCurrentPostAttribute( 'content' ) || '' ), new Map() );
		}
		var edits = post.getPostEdits();
		if ( ! edits.blocks || edits.blocks === seen ) { return; }
		seen = edits.blocks;
		var now = tally( edits.blocks, new Map() );
		var fine = Array.from( now.keys() ).every( function ( key ) { return now.get( key ) <= ( allowed.get( key ) || 0 ); } );
		if ( fine || sharedEditing() ) {
			good = { blocks: edits.blocks, selection: edits.selection };
			return;
		}
		// Put the page back as it was just before, without a step in Undo. A new
		// list of the same blocks, so the editor cannot mistake it for one of its own.
		var back = good || { blocks: wp.blocks.parse( post.getCurrentPostAttribute( 'content' ) || '' ) };
		var change = {
			blocks: back.blocks.slice(),
			content: function ( record ) { return wp.blocks.__unstableSerializeAndClean( record.blocks ); },
		};
		if ( back.selection ) { change.selection = back.selection; }
		seen = change.blocks;
		wp.data.dispatch( 'core' ).editEntityRecord( 'postType', post.getCurrentPostType(), post.getCurrentPostId(), change, { undoIgnore: true } );
		wp.data.dispatch( 'core/notices' ).createNotice( 'info', NOTICE, { type: 'snackbar', id: 'blueworx-no-custom-html' } );
	} );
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
