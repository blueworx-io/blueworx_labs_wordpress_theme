/**
 * One show/hide switch for clients, in the page and post editor.
 *
 * Two small jobs, both in the browser. The server rules are in
 * includes/editor-visibility.php.
 *
 * 1. WordPress's hide window says a hidden block "will be hidden in the editor".
 *    A client reads that as gone for good. It is swapped for a plain line: the
 *    section stays in the editor, it just does not show on the live page.
 * 2. Spectra's own "Hide on Desktop / Tablet / Mobile" switches are taken away
 *    from everyone but BlueWorx staff, using Spectra's own filter. Staff keep
 *    them, and what staff already set stays on the page.
 */
( function () {
	var config = window.blueworxEditorVisibility;

	if ( ! window.wp || ! wp.hooks || ! config ) {
		return;
	}

	// WordPress's own words, as they are in its code. Matched on the English
	// original, so a site in another language still gets the swap.
	var CORE_NOTE =
		'Block will be hidden in the editor, and omitted from the published markup on the frontend. You can configure it again by selecting it in the List View (%s).';

	if ( config.note ) {
		wp.hooks.addFilter( 'i18n.gettext', 'blueworx/hidden-section-note', function ( translation, text ) {
			return CORE_NOTE === text ? config.note : translation;
		} );
	}

	if ( ! config.hideSwitches ) {
		return;
	}

	// Spectra asks this question for every block, each time it draws the
	// switches, and once when it adds the setting to a block that is being
	// registered. The setting must still be added, or a block opened by a client
	// would lose what staff set when it is saved. So a block is only excluded
	// once it is registered with the setting already on it.
	wp.hooks.addFilter( 'spectra.excludedResponsiveConditionsBlocks', 'blueworx/no-device-switches', function ( blocks, name ) {
		if ( ! name || ! wp.blocks || ! wp.blocks.getBlockType ) {
			return blocks;
		}

		var type = wp.blocks.getBlockType( name );

		if ( type && type.attributes && type.attributes.responsiveConditions ) {
			return blocks.concat( [ name ] );
		}

		return blocks;
	} );
} )();
