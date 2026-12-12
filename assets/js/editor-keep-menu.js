/**
 * Keeps the page and post editor out of full-screen, so the admin menu stays.
 *
 * The editor keeps full-screen as a per-person preference and opens in it by
 * default. This sets it to off when the editor starts, and again if anyone
 * switches it back on, so the menu is always there to get back to.
 */
( function () {
	if ( ! window.wp || ! wp.data || ! wp.domReady ) {
		return;
	}

	var SCOPE = 'core/edit-post';
	var KEY = 'fullscreenMode';

	function keepMenu() {
		var prefs = wp.data.select( 'core/preferences' );

		if ( prefs && false !== prefs.get( SCOPE, KEY ) ) {
			wp.data.dispatch( 'core/preferences' ).set( SCOPE, KEY, false );
		}
	}

	wp.domReady( function () {
		keepMenu();
		wp.data.subscribe( keepMenu, 'core/preferences' );
	} );
} )();
