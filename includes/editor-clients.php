<?php
/**
 * No code view and no Custom HTML block for client logins.
 *
 * In the page and post editor, anyone who is not BlueWorx staff (Client Admins included) loses the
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
 * It covers the page and post editor, for everyone but BlueWorx staff.
 * Staff are the same people who can lock and unlock pages.
 *
 * @param object|null $context Block editor context.
 * @return bool
 */
function blueworx_editor_clients_apply( $context ) {
	if ( empty( $context->post->post_type ) || current_user_can( blueworx_staff_capability() ) ) {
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

	$note = wp_json_encode( __( 'This HTML also holds blocks the site draws itself. They are not shown here.', 'blueworx-labs-wordpress' ) );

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
			var parts = wp.element.useMemo( function () {
				if ( ! block ) { return { html: '', sheets: [] }; }
				// Embedded pages, plug-ins and scripts are left out as well.
				var doc = new DOMParser().parseFromString( htmlOf( block ), 'text/html' );
				// The block's own saved CSS comes first, so the parser puts it in the head:
				// it is kept, as styling only.
				// Each stylesheet stays its own, with its media, so print rules stay print
				// rules and an @import stays at the top of its own sheet.
				var sheets = Array.prototype.filter.call( doc.querySelectorAll( 'style' ), function ( node ) {
					// Only what a browser reads as CSS, as on the published page.
					var type = node.getAttribute( 'type' );
					return ! type || 'text/css' === type.toLowerCase();
				} ).map( function ( node ) {
					var sheet = document.createElement( 'style' );
					if ( node.getAttribute( 'media' ) ) { sheet.setAttribute( 'media', node.getAttribute( 'media' ) ); }
					sheet.textContent = node.textContent;
					return sheet.outerHTML;
				} );
				doc.querySelectorAll( 'script, iframe, frame, frameset, object, embed, applet, base, meta[http-equiv]' ).forEach( function ( node ) { node.remove(); } );
				return { html: wp.dom.safeHTML( doc.body.innerHTML ), sheets: sheets };
			}, [ block ] );
			// Blocks inside it that are drawn by the server (Latest Posts, say) have
			// no HTML of their own to show, so a plain note says they are there.
			var dynamic = wp.element.useMemo( function () {
				var found = [];
				( function look( blocks ) {
					( blocks || [] ).forEach( function ( inner ) {
						if ( String( wp.blocks.getBlockContent( inner ) ).trim() ) {
							look( inner.innerBlocks );
						} else {
							found.push( inner );
						}
					} );
				}( block ? block.innerBlocks : [] ) );
				return found;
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
			// A frame that is allowed no scripts at all, so nothing in the saved HTML
			// can run, whatever it holds (script links and event handlers included).
			// The editor can still read it to set its height, because the frame keeps
			// its own origin and has no way to run code of its own.
			var srcDoc = '<!doctype html><html><head><meta charset="utf-8"><style>' + styles.join( ' ' ) + '</style>' + parts.sheets.join( '' ) + '</head><body>' + parts.html + '</body></html>';
			function fit( event ) {
				var frame = event.target;
				try { frame.style.height = frame.contentDocument.documentElement.scrollHeight + 'px'; } catch ( error ) { return; }
			}
			return el( 'div', wp.blockEditor.useBlockProps( { className: 'blueworx-custom-html-read-only' } ),
				el( 'iframe', { sandbox: 'allow-same-origin', srcDoc: srcDoc, title: 'Custom HTML', tabIndex: -1, onLoad: fit, style: { width: '100%', border: 0, display: 'block', pointerEvents: 'none' } } ),
				dynamic.length ? el( 'p', { className: 'blueworx-custom-html-read-only__note' }, NOTE_TEXT ) : null );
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
	// it is never taken for the client's own. Undo and Redo are watched the same
	// way, and what they bring back is never counted as allowed.
	var allowed = null;
	var saved = null;
	var seen = null;
	var inHistory = false;

	// The blocks in the page's unsaved changes: the list the editor keeps, or, when
	// a change arrived as raw content (a restored revision), that content read as blocks.
	function editedBlocks( post ) {
		var edits = post.getPostEdits();
		if ( edits.blocks ) { return edits.blocks; }
		return 'string' === typeof edits.content ? wp.blocks.parse( edits.content ) : null;
	}

	function within( now ) {
		return Array.from( now.keys() ).every( function ( key ) { return now.get( key ) <= ( allowed.get( key ) || 0 ); } );
	}

	// Brings what is allowed up to date: what was saved is the starting point,
	// so HTML deleted and saved stays deleted, and what the page now holds
	// (other people's changes included) is added, except when it comes from Undo.
	function sync( post ) {
		var content = post.getCurrentPostAttribute( 'content' ) || '';
		if ( content !== saved ) {
			saved = content;
			allowed = tally( wp.blocks.parse( content ), new Map() );
			seen = null;
		}
		var edits = post.getPostEdits();
		var changed = edits.blocks || ( 'string' === typeof edits.content ? edits.content : null );
		if ( changed && changed !== seen ) {
			seen = changed;
			if ( ! inHistory ) {
				tally( editedBlocks( post ), new Map() ).forEach( function ( count, key ) {
					if ( count > ( allowed.get( key ) || 0 ) ) { allowed.set( key, count ); }
				} );
			}
		}
	}

	// Whether the browser's backup of this page (kept in the session by the editor)
	// holds Custom HTML the page may not have.
	// The editor reads the backup when it puts up its offer to restore it, and the
	// offer keeps that copy even if a later one replaces it in the browser's storage.
	// So the backup is read the moment an offer goes up, every time one does: when a
	// page opens, when the person comes back to it, or whenever the editor looks
	// again. An offer still showing keeps the copy it was made with.
	var OFFER = 'wpEditorAutosaveRestore';
	var backup = { key: null, offer: null, content: null };

	function backupKey( post ) {
		// The editor keeps a new post's backup under "auto-draft", any other under its id.
		var isNew = post.isEditedPostNew && post.isEditedPostNew();
		return 'wp-autosave-block-editor-post-' + ( isNew ? 'auto-draft' : post.getCurrentPostId() );
	}

	function offerShown() {
		var notices = wp.data.select( 'core/notices' );
		var all = notices && notices.getNotices ? notices.getNotices() : [];
		for ( var i = 0; i < all.length; i++ ) {
			if ( all[ i ] && OFFER === all[ i ].id ) { return all[ i ]; }
		}
		return null;
	}

	function noteBackup( post ) {
		var key = post ? backupKey( post ) : null;
		var offer = offerShown();
		if ( offer && offer !== backup.offer && key ) {
			backup = { key: key, offer: offer, content: null };
			try {
				var found = JSON.parse( window.sessionStorage.getItem( key ) );
				if ( found && 'string' === typeof found.content ) { backup.content = found.content; }
			} catch ( error ) {
				return;
			}
		} else if ( ! offer && key !== backup.key ) {
			// Another page and nothing on offer: no backup can be restored here.
			backup = { key: key, offer: null, content: null };
		}
	}

	function backupAddsHtml( post ) {
		noteBackup( post );
		sync( post );
		return null !== backup.content && ! within( tally( wp.blocks.parse( backup.content ), new Map() ) );
	}

	function currentPost() {
		var post = wp.data.select( 'core/editor' );
		return post && post.getCurrentPostId && post.getCurrentPostId() ? post : null;
	}

	function tell() {
		wp.data.dispatch( 'core/notices' ).createNotice( 'info', NOTICE, { type: 'snackbar', id: 'blueworx-no-custom-html' } );
	}

	function addRevisionGuard() {
		// Restoring a revision in the editor may save the draft first, and only then
		// hand the older content to editEntityRecord. So the older version is checked
		// as the editor reads it, before any of that starts: a refused one reaches the
		// editor as an error and nothing is saved or changed. Checked here and not as it
		// arrives from the server, because the editor keeps the ones it has already read.
		var core = wp.data.resolveSelect && wp.data.resolveSelect( 'core' );
		if ( ! core || ! core.getRevision || core.getRevision.blueworxGuard ) { return; }
		var read = core.getRevision;

		function guardedRead( kind, name, id ) {
			return read.apply( this, arguments ).then( function ( revision ) {
				var post = currentPost();
				if ( 'postType' === kind && post && name === post.getCurrentPostType() && Number( id ) === Number( post.getCurrentPostId() )
					&& revision && revision.content && 'string' === typeof revision.content.raw ) {
					sync( post );
					if ( ! within( tally( wp.blocks.parse( revision.content.raw ), new Map() ) ) ) {
						tell();
						throw new Error( NOTICE );
					}
				}
				return revision;
			} );
		}
		guardedRead.blueworxGuard = true;
		core.getRevision = guardedRead;
	}

	function install() {
		addRevisionGuard();
		var core;
		try { core = wp.data.dispatch( 'core' ); } catch ( error ) { return; }
		if ( ! core || ! core.editEntityRecord || core.editEntityRecord.blueworxGuard ) { return; }
		var original = core.editEntityRecord;
		var history = { undo: core.undo, redo: core.redo };

		function guarded( kind, name, id, edits ) {
			var post = currentPost();
			if ( 'postType' !== kind || ! edits || ! post
				|| name !== post.getCurrentPostType() || Number( id ) !== Number( post.getCurrentPostId() ) ) {
				return original.apply( this, arguments );
			}
			// Restoring the browser's backup sends the title and excerpt first and the
			// body after. When the body would be refused, none of it goes in.
			if ( ! edits.blocks && 'string' !== typeof edits.content && 'title' in edits && 'excerpt' in edits && backupAddsHtml( post ) ) {
				tell();
				throw new Error( NOTICE );
			}
			// The page's blocks as they would be after this change: the list the
			// editor sends, or, for a restored revision, the content it sends as text.
			var incoming = edits.blocks || ( 'string' === typeof edits.content ? wp.blocks.parse( edits.content ) : null );
			if ( ! incoming ) {
				return original.apply( this, arguments );
			}
			sync( post );
			if ( within( tally( incoming, new Map() ) ) ) {
				return original.apply( this, arguments );
			}
			tell();
			if ( ! edits.blocks ) {
				// Text from a restored revision never reached the editor, so there is
				// nothing to put back. Stopping here also stops the restore before it
				// saves the page or says it worked.
				throw new Error( NOTICE );
			}
			// A new list of the same blocks, so the editor cannot mistake it for the one
			// it has. Only the blocks: the page is not marked as changed.
			var before = post.getPostEdits().blocks || wp.blocks.parse( post.getEditedPostContent() );
			return original.call( this, kind, name, id, { blocks: before.slice() }, { undoIgnore: true } );
		}
		guarded.blueworxGuard = true;
		core.editEntityRecord = guarded;

		[ [ 'undo', 'redo' ], [ 'redo', 'undo' ] ].forEach( function ( pair ) {
			var run = history[ pair[ 0 ] ];
			var back = history[ pair[ 1 ] ];
			if ( 'function' !== typeof run || 'function' !== typeof back ) { return; }
			core[ pair[ 0 ] ] = function () {
				var post = currentPost();
				if ( ! post ) { return run.apply( this, arguments ); }
				sync( post );
				var result;
				inHistory = true;
				try {
					result = run.apply( this, arguments );
					sync( post );
					var now = editedBlocks( post );
					if ( now && ! within( tally( now, new Map() ) ) ) {
						tell();
						back.call( this );
						sync( post );
					}
				} finally {
					inHistory = false;
				}
				return result;
			};
		} );
	}
	install();
	document.addEventListener( 'DOMContentLoaded', install );
	wp.data.subscribe( function () {
		install();
		var post = currentPost();
		if ( post ) {
			sync( post );
		}
		noteBackup( post );
	} );
}() );
JS;

	wp_add_inline_script( 'wp-blocks', str_replace( array( 'NOTICE', 'NOTE_TEXT' ), array( $notice, $note ), $script ) );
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

/**
 * How many of each piece of Custom HTML a list of parsed blocks holds.
 *
 * @param array[] $blocks Blocks as parse_blocks() gives them.
 * @param int[]   $counts Counts so far, by the HTML.
 * @return int[]
 */
function blueworx_editor_clients_html_counts( $blocks, $counts = array() ) {
	foreach ( (array) $blocks as $block ) {
		if ( 'core/html' === ( $block['blockName'] ?? '' ) ) {
			// The block's contents, blocks inside it included, so a change to a block
			// nested in the Custom HTML counts as a change. Its own settings (a new
			// name, a lock) do not: they add no HTML.
			$contents          = $block;
			$contents['attrs'] = array();
			$key               = md5( serialize_block( $contents ) );
			$counts[ $key ]    = ( $counts[ $key ] ?? 0 ) + 1;
		}
		$counts = blueworx_editor_clients_html_counts( $block['innerBlocks'] ?? array(), $counts );
	}

	return $counts;
}

/**
 * Whether going back to one version of a page would bring back Custom HTML the
 * page does not have now.
 *
 * @param int[] $before Counts in the version to go back to.
 * @param int[] $now    Counts in the page as it is.
 * @return bool
 */
function blueworx_editor_clients_restore_adds_html( $before, $now ) {
	foreach ( $before as $key => $count ) {
		if ( $count > ( $now[ $key ] ?? 0 ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The classic "restore this revision" screen, outside the block editor.
 *
 * A client login cannot bring back Custom HTML the page no longer has by going
 * back to an older version. The nonce is still checked by core when it restores;
 * this only reads.
 *
 * @return void
 */
function blueworx_editor_clients_classic_restore() {
	// The same request fields, in the same order, as core's revision screen reads
	// them, so this checks the revision core is about to restore.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only; core checks the nonce before it restores.
	$action      = ! empty( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
	$revision_id = ! empty( $_REQUEST['revision'] ) ? absint( $_REQUEST['revision'] ) : 0;
	if ( ! $revision_id && ! empty( $_REQUEST['to'] ) && is_numeric( $_REQUEST['to'] ) ) {
		$revision_id = absint( $_REQUEST['to'] );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( 'restore' !== $action ) {
		return;
	}

	$revision = wp_get_post_revision( $revision_id );
	if ( ! $revision || ! $revision->post_parent ) {
		return;
	}

	// Core stops here for someone who may not edit the page, so nothing about the
	// revision is said to them.
	if ( ! current_user_can( 'edit_post', $revision->post_parent ) ) {
		return;
	}

	$post = get_post( $revision->post_parent );
	if ( ! $post || ! blueworx_editor_clients_apply( (object) array( 'post' => $post ) ) ) {
		return;
	}

	$before = blueworx_editor_clients_html_counts( parse_blocks( $revision->post_content ) );
	$now    = blueworx_editor_clients_html_counts( parse_blocks( $post->post_content ) );

	if ( blueworx_editor_clients_restore_adds_html( $before, $now ) ) {
		wp_die(
			esc_html__( "Custom HTML can't be added here, and that older version has some the page does not have now.", 'blueworx-labs-wordpress' ),
			'',
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
}
add_action( 'load-revision.php', 'blueworx_editor_clients_classic_restore' );
