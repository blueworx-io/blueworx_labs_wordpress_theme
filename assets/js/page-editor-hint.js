/**
 * A one-line hint at the top of the Block tab, for clients on a locked page.
 *
 * The server loads this only for people who cannot manage the lock, on a post
 * the lock covers. Whether the line shows is then the server's answer, asked
 * again as things change: the shared lock says yes only when the page is
 * locked for this person and really has sections (its own test, so classic
 * text that merely looks like a block comment does not count). The editor only
 * knows what was true when it opened, so the question is asked again every so
 * often, when the window is returned to, and when the saved content changes
 * (a new page gets its first layout). The line goes soon after an administrator
 * unlocks the page in another session. It also waits until the open editor
 * itself shows sections, so it never points at an empty list.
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
	var active = !! config.active;
	var lastContent = null;
	var asked = 0;
	var answered = 0;
	var hint = null;
	var queued = false;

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
		// The server's yes, and sections really loaded in this open editor: if an
		// administrator adds the first sections while a client has the empty page
		// open, the list here is still empty until the page is reloaded.
		var blocks = wp.data.select( 'core/block-editor' );
		var wanted = active && !! blocks && blocks.getBlockCount() > 0;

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

	// Asks the server. Answers can come back out of order, so only the newest
	// question's answer, or a later one, is kept.
	function refreshLock() {
		if ( document.hidden || ! config.restPath ) {
			return;
		}
		var mine = ++asked;
		wp.apiFetch( { path: config.restPath + '?context=edit&_fields=blueworx_page_hint' } ).then( function ( post ) {
			if ( mine > answered && post && typeof post.blueworx_page_hint === 'boolean' ) {
				answered = mine;
				active = post.blueworx_page_hint;
				queue();
			}
		}, function () {} );
	}

	// A save changes what the page holds: ask again.
	function onChange() {
		var editor = wp.data.select( 'core/editor' );
		var content = editor ? editor.getCurrentPostAttribute( 'content' ) : null;
		if ( null !== lastContent && content !== lastContent ) {
			refreshLock();
		}
		lastContent = content;
		queue();
	}

	wp.data.subscribe( onChange );
	new window.MutationObserver( queue ).observe( document.body, { childList: true, subtree: true } );
	window.setInterval( refreshLock, config.refreshEvery || 15000 );
	window.addEventListener( 'focus', refreshLock );
	document.addEventListener( 'visibilitychange', refreshLock );
	queue();
}() );
