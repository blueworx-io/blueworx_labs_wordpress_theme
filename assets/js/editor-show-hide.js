/**
 * Plain words for WordPress's own "Hide" window, for client logins.
 *
 * WordPress talks about viewports and published markup. This swaps those
 * sentences, through WordPress's own translation hook, for what a client needs
 * to know: the section stays in the editor but is not on the live page. A
 * sentence WordPress has changed or translated is left as it is.
 */
( function ( wp, copy ) {
	'use strict';

	if ( ! wp || ! wp.hooks || ! copy ) {
		return;
	}

	var words = {
		'Select the viewport size for which you want to hide the block.': copy.choose,
		'Omit from published content': copy.hide,
		'Block will be hidden in the editor, and omitted from the published markup on the frontend. You can configure it again by selecting it in the List View (%s).': copy.again,
		'Block hidden. You can access it via the List View (%s).': copy.hidden,
	};

	wp.hooks.addFilter( 'i18n.gettext', 'blueworx/show-hide', function ( translation, text ) {
		return translation === text && Object.prototype.hasOwnProperty.call( words, text ) ? words[ text ] : translation;
	} );
}( window.wp, window.blueworxShowHide ) );
