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

	// Editors before WordPress 7.2 have the page actions in the browser, so they
	// are taken out of the menu itself (not just hidden, which would leave them
	// in the keyboard's way). They are registered a moment after the page loads,
	// so it is tried on every change of the editor for a few seconds.
	function removeActions() {
		var ids = config.actions || [];

		if ( ! ids.length || ! wp.editor || ! wp.editor.unregisterEntityAction ) {
			return;
		}

		var busy = false;
		var unregister = function () {
			// Taking an action out changes the editor, which calls this again.
			if ( busy ) {
				return;
			}
			busy = true;
			ids.forEach( function ( id ) {
				wp.editor.unregisterEntityAction( 'postType', 'page', id );
			} );
			busy = false;
		};
		var stop = wp.data.subscribe( unregister );

		unregister();
		setTimeout( stop, 15000 );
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
		removeActions();

		if ( window.MutationObserver ) {
			new MutationObserver( hideRows ).observe( document.body, { childList: true, subtree: true } );
		}
		hideRows();
	} );
} )();
