/**
 * Removes the page editor's template, discussion, slug and page order panels.
 *
 * Only loaded for people who are not administrators. The panel names come from
 * includes/page-tab.php. Editors that draw the Page tab from a server form
 * (WordPress 7.1 and newer) are handled there; this covers the editors that
 * draw one panel per control.
 */
( function () {
	if ( ! window.wp || ! wp.data || ! wp.domReady || ! window.blueworxPageTab ) {
		return;
	}

	wp.domReady( function () {
		var editor = wp.data.dispatch( 'core/editor' );

		if ( ! editor || ! editor.removeEditorPanel ) {
			return;
		}

		( window.blueworxPageTab.panels || [] ).forEach( function ( name ) {
			editor.removeEditorPanel( name );
		} );
	} );
} )();
