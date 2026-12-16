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
	// the arrow keys would stall on it. They are handled here instead, over the
	// items that are still shown, so the keyboard goes straight past it.
	function onMenuKey( event ) {
		var key = event.key;
		var target = event.target;

		if ( ! target || ! target.closest ) {
			return;
		}

		var isLetter = key.length === 1 && key !== ' ' && ! event.ctrlKey && ! event.metaKey && ! event.altKey;

		if ( key !== 'ArrowDown' && key !== 'ArrowUp' && ! isLetter ) {
			return;
		}

		// Focus is on an item, or on the menu itself (typing a letter that starts
		// the hidden item's name leaves it there).
		var onMenu = target.matches( '[role="menu"]' );
		var menu = onMenu ? target : target.closest( '[role="menu"]' );

		if ( ! menu || ! ( onMenu || target.matches( '[role="menuitem"]' ) ) ) {
			return;
		}

		var all = Array.prototype.slice.call( menu.querySelectorAll( '[role="menuitem"]' ) );

		if ( ! all.some( function ( item ) { return item.hidden; } ) ) {
			return;
		}

		var shown = all.filter( function ( item ) { return ! item.hidden; } );

		if ( isLetter ) {
			// WordPress's type-to-find would try the hidden item and keep the letters
			// in its search, which then swallows the Space key. In a menu that has a
			// hidden item the search is done here instead, one letter at a time: the
			// next shown item that starts with the letter, and WordPress is not told.
			var letter = key.toLowerCase();
			var from = shown.indexOf( target );
			var found = null;

			for ( var step = 1; step <= shown.length && ! found; step++ ) {
				var candidate = shown[ ( from + step + shown.length ) % shown.length ];

				if ( candidate.textContent.trim().toLowerCase().indexOf( letter ) === 0 ) {
					found = candidate;
				}
			}

			event.preventDefault();
			event.stopPropagation();

			if ( found ) {
				found.focus();
			}
			return;
		}

		var index = onMenu ? -1 : shown.indexOf( target );

		if ( ! shown.length || ( ! onMenu && index === -1 ) ) {
			return;
		}

		var next;

		if ( onMenu ) {
			next = key === 'ArrowDown' ? shown[ 0 ] : shown[ shown.length - 1 ];
		} else {
			next = shown[ ( index + ( key === 'ArrowDown' ? 1 : shown.length - 1 ) ) % shown.length ];
		}

		event.preventDefault();
		event.stopPropagation();
		next.focus();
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
		el.hidden = true;
		el.style.display = 'none';
	}

	function hideRows() {
		var labels = config.rows || [];
		var items = config.items || [];

		document.querySelectorAll( '[role="menuitem"]' ).forEach( function ( item ) {
			// Items that open a dialog end in an ellipsis: "Order…".
			if ( items.indexOf( item.textContent.replace( /(…|[.]{3})$/, '' ).trim() ) !== -1 ) {
				hide( item );
			}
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
			new MutationObserver( hideRows ).observe( document.body, { childList: true, subtree: true } );
		}
		hideRows();
	} );
} )();
