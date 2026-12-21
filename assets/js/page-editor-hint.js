/**
 * A one-line hint at the top of the Block tab, for clients on a locked page.
 *
 * The server loads this only for people who cannot manage the lock, on a post
 * the lock covers. Whether the line shows is then worked out here, live:
 *
 * - the page must already have its sections saved. A new page is locked from
 *   the start but still lets the client add its first sections, so it shows
 *   nothing until the first layout is saved;
 * - the page must still be locked on the server. The editor only knows the
 *   lock as it was when it opened, so the server is asked again every so
 *   often and when the window is returned to, and the line goes soon after an
 *   administrator unlocks the page in another session.
 *
 * The line is put straight into the Block tab, above whatever it holds, so it
 * is there before a block is picked (when the tab says "No block selected")
 * and it never touches the blocks or the block editor: clicking into a block
 * keeps the cursor. Plain JavaScript on what WordPress already loads: no build
 * step.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.blueworxPageEditorHint || ! wp.data || ! wp.apiFetch ) {
		return;
	}

	var config = window.blueworxPageEditorHint;
	var CLASS = 'blueworx-block-hint';
	var serverLocked = true;
	var hint = null;
	var queued = false;

	function layoutSaved() {
		var editor = wp.data.select( 'core/editor' );
		return !! editor && /<!--\s+wp:/.test( editor.getCurrentPostAttribute( 'content' ) || '' );
	}

	// The Block tab's contents: the settings of the picked block, or the line
	// saying none is picked. Its parent is the tab's panel.
	function blockTab() {
		var inside = document.querySelector( '.block-editor-block-inspector, .block-editor-block-inspector__no-blocks' );
		if ( ! inside ) {
			return null;
		}
		return inside.closest( '[role="tabpanel"]' ) || inside.parentNode;
	}

	function sync() {
		queued = false;
		var tab = blockTab();
		var wanted = serverLocked && layoutSaved();

		if ( ! wanted || ! tab ) {
			if ( hint && hint.parentNode ) {
				hint.parentNode.removeChild( hint );
			}
			return;
		}

		if ( ! hint ) {
			hint = document.createElement( 'p' );
			hint.className = CLASS;
			hint.style.margin = '0';
			hint.style.padding = '16px 16px 0';
			hint.textContent = config.text;
		}
		if ( tab.firstChild !== hint ) {
			tab.insertBefore( hint, tab.firstChild );
		}
	}

	function queue() {
		if ( ! queued ) {
			queued = true;
			window.requestAnimationFrame( sync );
		}
	}

	function refreshLock() {
		if ( document.hidden || ! config.restPath ) {
			return;
		}
		wp.apiFetch( { path: config.restPath + '?context=edit&_fields=meta' } ).then( function ( post ) {
			if ( post && post.meta && config.metaKey in post.meta ) {
				serverLocked = !! post.meta[ config.metaKey ];
				queue();
			}
		}, function () {} );
	}

	wp.data.subscribe( queue );
	new window.MutationObserver( queue ).observe( document.body, { childList: true, subtree: true } );
	window.setInterval( refreshLock, config.refreshEvery || 15000 );
	window.addEventListener( 'focus', refreshLock );
	document.addEventListener( 'visibilitychange', refreshLock );
	queue();
}() );
