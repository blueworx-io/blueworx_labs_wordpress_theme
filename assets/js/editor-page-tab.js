/**
 * Hides the page editor's template, discussion, slug, author and page order
 * controls, for people who are not administrators.
 *
 * Only loaded for them. The names and labels come from includes/page-tab.php.
 * Editors that draw the Page tab from a server form (WordPress 7.1 and newer)
 * are handled there; this covers the editors that draw one panel per control:
 * the panels are removed by name, and the rows of the Summary panel that have
 * no name of their own are hidden by their label. The Summary panel itself
 * stays, because it holds the status and date.
 */
( function () {
	var config = window.blueworxPageTab;

	if ( ! window.wp || ! wp.data || ! wp.domReady || ! config ) {
		return;
	}

	// Tell the server which requests come from the page editor (and not the
	// Site Editor), without relying on the browser's referrer.
	if ( wp.apiFetch && wp.apiFetch.use && config.header ) {
		wp.apiFetch.use( function ( options, next ) {
			var headers = Object.assign( {}, options.headers );

			headers[ config.header ] = '1';
			return next( Object.assign( {}, options, { headers: headers } ) );
		} );
	}

	// Editors before WordPress 7.2 draw "Order" in the browser and cannot take it
	// out of the menu, so it is hidden. A hidden item cannot take the focus, so
	// the arrow keys would stall on it: they are handled here, over the items that
	// are still shown. No other key is touched, so WordPress's own type-to-find and
	// the browser's keys (such as / for Quick Find) work as they always do.
	// Only the items this script hid: a menu of a block or another plugin that
	// hides items of its own is not touched.
	function isHiddenByTheme( item ) {
		return item.hasAttribute( 'data-blueworx-hidden' );
	}

	function onMenuKey( event ) {
		var target = event.target;

		if ( ( event.key !== 'ArrowDown' && event.key !== 'ArrowUp' ) || ! target || ! target.closest || ! target.matches( '[role="menuitem"]' ) ) {
			return;
		}

		var menu = target.closest( '[role="menu"]' );

		if ( ! menu ) {
			return;
		}

		var all = Array.prototype.slice.call( menu.querySelectorAll( '[role="menuitem"]' ) );

		if ( ! all.some( isHiddenByTheme ) ) {
			return;
		}

		var shown = all.filter( function ( item ) { return ! isHiddenByTheme( item ); } );
		var index = shown.indexOf( target );

		if ( index === -1 ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();
		shown[ ( index + ( event.key === 'ArrowDown' ? 1 : shown.length - 1 ) ) % shown.length ].focus();
	}

	function removePanels() {
		// The panel store moved from core/edit-post to core/editor in WordPress 6.5.
		var stores = [ 'core/editor', 'core/edit-post' ];

		stores.forEach( function ( store ) {
			var actions = wp.data.dispatch( store );

			if ( actions && actions.removeEditorPanel ) {
				( config.panels || [] ).forEach( function ( name ) {
					actions.removeEditorPanel( name );
				} );
			}
		} );
	}

	function hide( el ) {
		el.setAttribute( 'data-blueworx-hidden', '' );
		el.hidden = true;
		el.style.display = 'none';
	}

	// Items that open a dialog end in an ellipsis: "Order…".
	function nameOf( item ) {
		return item.textContent.replace( /(…|[.]{3})$/, '' ).trim();
	}

	// The menus whose items may be hidden: only the page's Actions menu, which is
	// the menu the editor's Actions button has open. A menu of a block or another
	// plugin with an item of the same name keeps it. The button is found by the
	// editor's own class, not by its label or by what the menu holds, which change
	// with the language and the page (a new page has no Trash).
	var sawActionsButton = false;

	function actionMenus() {
		var button = document.querySelector( '.editor-all-actions-button[aria-expanded="true"]' );

		if ( document.querySelector( '.editor-all-actions-button' ) ) {
			sawActionsButton = true;
		}

		// The button is drawn only while the sidebar shows the page, so it is often
		// not on screen. Only an editor that has never drawn it (one without that
		// class) falls back to a menu that a button in the page sidebar has open.
		// Once the button has been seen, no other menu is ever taken for it.
		if ( ! button && ! sawActionsButton ) {
			button = document.querySelector( '.editor-sidebar [aria-haspopup="menu"][aria-expanded="true"]:not(.block-editor-block-inspector *), .interface-complementary-area [aria-haspopup="menu"][aria-expanded="true"]:not(.block-editor-block-inspector *)' );
		}

		var controlled = button && document.getElementById( button.getAttribute( 'aria-controls' ) );

		if ( ! controlled ) {
			return [];
		}

		return controlled.matches( '[role="menu"]' ) ? [ controlled ] : Array.prototype.slice.call( controlled.querySelectorAll( '[role="menu"]' ) );
	}

	function hideRows() {
		var labels = config.rows || [];
		var items = config.items || [];

		actionMenus().forEach( function ( menu ) {
			menu.querySelectorAll( '[role="menuitem"]' ).forEach( function ( item ) {
				if ( items.indexOf( nameOf( item ) ) !== -1 ) {
					hide( item );
				}
			} );
		} );

		document.querySelectorAll( '.editor-post-panel__row' ).forEach( function ( row ) {
			var label = row.querySelector( '.editor-post-panel__row-label' );

			if ( label && labels.indexOf( label.textContent.trim() ) !== -1 ) {
				hide( row );
			}
		} );
	}

	wp.domReady( function () {
		removePanels();
		document.addEventListener( 'keydown', onMenuKey, true );

		if ( window.MutationObserver ) {
			new MutationObserver( hideRows ).observe( document.body, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'aria-expanded' ] } );
		}
		hideRows();
	} );
} )();
