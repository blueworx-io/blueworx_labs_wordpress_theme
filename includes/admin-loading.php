<?php
/**
 * The loading state on the BlueWorx screens.
 *
 * A BlueWorx screen is built from the design system's stylesheet, its icon
 * module and, on some screens, a script that finishes the layout. Until those
 * have arrived the page shows half-styled: icons as empty boxes, panels at the
 * wrong width, a frame still blank. This hides the screen's own content behind
 * a quiet placeholder until the page has finished loading, then shows it.
 *
 * Only the content area is covered. The top bar and the sidebar stay as they
 * are, so you can still see where you are and go somewhere else.
 *
 * It cannot get stuck, and it never shows without JavaScript:
 *
 *  - The class that turns it on is added by a script in the head. With
 *    JavaScript off that script never runs, the class is never there, and the
 *    placeholder stays display:none.
 *  - The same script takes the class off when the page has loaded, and in any
 *    case after a few seconds, whatever else has happened.
 *  - The placeholder only fades in after a short pause, so a screen that is
 *    ready at once never shows it at all.
 *
 * The rules and the script are printed inline rather than enqueued. The whole
 * point is the moment before the enqueued files apply, so this cannot be one of
 * them.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the screen being shown is one of the BlueWorx screens.
 *
 * The same test the design system uses to decide where it loads: a named
 * screen, or any screen whose page starts blueworx-.
 *
 * @return bool True on a BlueWorx screen.
 */
function blueworx_admin_loading_applies() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( $screen && in_array( $screen->id, blueworx_admin_design_screens(), true ) ) {
		$applies = true;
	} else {
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks whether to print a placeholder.
		$applies = 0 === strpos( $page, 'blueworx-' );
	}

	/**
	 * Filters whether a screen gets the loading placeholder.
	 *
	 * @param bool           $applies Whether it does.
	 * @param WP_Screen|null $screen  The screen being shown.
	 */
	return (bool) apply_filters( 'blueworx_admin_loading_applies', $applies, $screen );
}

/**
 * Reads one of the loading state's own files, for printing inline.
 *
 * @param string $relative_path Path inside the theme.
 * @return string The file's contents, or an empty string.
 */
function blueworx_admin_loading_file( $relative_path ) {
	$path = BLUEWORX_LABS_PATH . $relative_path;

	if ( ! is_readable( $path ) ) {
		return '';
	}

	$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file inside the theme, read to print inline.

	return false === $contents ? '' : $contents;
}

/**
 * Prints the loading rules and the script that turns them on, in the head.
 *
 * Hooked ahead of the enqueued stylesheets, like the admin re-skin's own
 * critical rules, so it is in the very first paint.
 *
 * @return void
 */
function blueworx_print_admin_loading_head() {
	if ( ! blueworx_admin_loading_applies() ) {
		return;
	}

	$css = blueworx_admin_loading_file( 'assets/css/admin-loading.css' );
	$js  = blueworx_admin_loading_file( 'assets/js/admin-loading.js' );

	// Both or neither: the rules on their own would do nothing, and the script
	// on its own would hide the content with no placeholder in its place.
	if ( '' === $css || '' === $js ) {
		return;
	}

	// Our own files, printed as they are. Nothing in them comes from a visitor.
	echo '<style id="blueworx-admin-loading-css">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme's own stylesheet.
	echo '<script id="blueworx-admin-loading-js">' . $js . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme's own script.
}
add_action( 'admin_print_styles', 'blueworx_print_admin_loading_head', -90 );

/**
 * Prints the placeholder at the top of the content area.
 *
 * Built from the design system's own pieces, a title and two cards made of
 * skeleton lines, so it is the shape of a BlueWorx screen in the system's own
 * loading pattern. Hidden unless the head script has turned the loading state
 * on, so it never shows with JavaScript off, and taken out of the page once
 * the screen is shown, so nothing that looks for the screen's first card finds
 * this one instead.
 *
 * Placed by id rather than a class: the system's own .bw-loading is its
 * spinner-and-label, and this is not that.
 *
 * all_admin_notices is the first thing core prints inside #wpbody-content on
 * every screen, which is where the placeholder has to sit.
 *
 * @return void
 */
function blueworx_print_admin_loading_placeholder() {
	if ( ! blueworx_admin_loading_applies() ) {
		return;
	}

	$card = '<div class="bw-card"><div class="bw-card__body bw-skel-stack">'
		. '<span class="bw-skel bw-skel--title"></span>'
		. '<span class="bw-skel bw-skel--text"></span>'
		. '<span class="bw-skel bw-skel--text"></span>'
		. '<span class="bw-skel bw-skel--text"></span>'
		. '</div></div>';

	printf(
		'<div id="blueworx-admin-loading" data-testid="bw-loading" role="status"><span class="screen-reader-text">%1$s</span><div id="blueworx-admin-loading-shapes" aria-hidden="true"><div class="bw-skel-stack"><span class="bw-skel bw-skel--title"></span><span class="bw-skel bw-skel--text"></span></div>%2$s%2$s</div></div>',
		esc_html__( 'Loading this screen', 'blueworx-labs-wordpress' ),
		$card // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup built above.
	);
}
add_action( 'all_admin_notices', 'blueworx_print_admin_loading_placeholder', -1000 );
