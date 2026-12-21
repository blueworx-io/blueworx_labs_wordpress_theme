/**
 * One show/hide switch for clients, in the page and post editor.
 *
 * Small jobs, all in the browser. The server rules are in
 * includes/editor-visibility.php.
 *
 * 1. WordPress's hide window says a hidden block "will be hidden in the editor".
 *    A client reads that as gone for good. It is swapped for a plain line: the
 *    section stays in the editor, it just does not show on the live page.
 * 2. Spectra's own "Hide on Desktop / Tablet / Mobile" switches are taken away
 *    from everyone but BlueWorx staff, using Spectra's own filter. Staff keep
 *    them, and what staff already set stays on the page.
 * 3. A block staff hid on one device still shows Spectra's hidden-block stripes
 *    in that device's preview, for clients too.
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

	var ASK = 'spectra.excludedResponsiveConditionsBlocks';
	var REGISTERING = 'blocks.registerBlockType';

	// Spectra asks one question both when it draws the switches and when a block
	// is registered, which is when it adds the setting to the block. WordPress
	// registers a block again whenever another filter is added, so the setting
	// has to be added every time or a block opened by a client would lose what
	// staff set when it is saved. So nothing is excluded while a block is being
	// registered: this filter goes first and the next one last, with Spectra's
	// between them.
	var registering = false;

	wp.hooks.addFilter( REGISTERING, 'blueworx/device-switches-start', function ( settings ) {
		registering = true;
		return settings;
	}, 0 );

	wp.hooks.addFilter( REGISTERING, 'blueworx/device-switches-end', function ( settings ) {
		registering = false;
		return settings;
	}, 1000000 );

	wp.hooks.addFilter( ASK, 'blueworx/no-device-switches', function ( blocks, name ) {
		return name && ! registering ? blocks.concat( [ name ] ) : blocks;
	} );

	// Spectra marks a block hidden on the device being previewed in the same
	// place it draws the switches, so taking the switches away takes the marks
	// too. They are put back, as Spectra draws them.
	if ( wp.compose && wp.data && wp.element ) {
		wp.hooks.addFilter( 'editor.BlockListBlock', 'blueworx/device-hidden-mark', function ( BlockListBlock ) {
			return wp.compose.createHigherOrderComponent( function ( Inner ) {
				return function ( props ) {
					var conditions = props.attributes && props.attributes.responsiveConditions;
					var device = wp.data.useSelect( function ( select ) {
						var editor = select( 'core/editor' );
						return ( editor && editor.getDeviceType && editor.getDeviceType() ) || 'desktop';
					}, [] );
					var key = { desktop: 'hideOnDesktop', tablet: 'hideOnTablet', mobile: 'hideOnMobile' }[ String( device ).toLowerCase() ];

					if ( conditions && key && conditions[ key ] ) {
						props = Object.assign( {}, props, {
							className: ( props.className ? props.className + ' ' : '' ) + 'spectra-responsive-hidden',
						} );
					}

					return wp.element.createElement( Inner, props );
				};
			}, 'blueworxDeviceHiddenMark' )( BlockListBlock );
		} );
	}
} )();
