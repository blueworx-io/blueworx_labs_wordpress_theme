<?php
/**
 * Keeps the admin menu on screen while a page or post is edited.
 *
 * WordPress opens the block editor full-screen, which hides the admin menu and
 * the BlueWorx top bar, and leaves people hunting for the way back. This turns
 * full-screen off in the page and post editor and keeps it off: the body class
 * WordPress adds up front is taken away, and assets/js/editor-keep-menu.js sets
 * the editor's own preference to off whenever it is found on.
 *
 * The site editor is left alone. It has no non-full-screen layout.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes the full-screen class off the page and post editor's body.
 *
 * @param string $classes Space-separated body classes.
 * @param string $base    The screen's base, e.g. 'post' or 'site-editor'.
 * @return string Body classes.
 */
function blueworx_editor_body_class_without_fullscreen( $classes, $base ) {
	if ( 'post' !== $base ) {
		return $classes;
	}

	return preg_replace( '/(^|\s)is-fullscreen-mode(?=\s|$)/', '', (string) $classes );
}

/**
 * Admin body class filter for the current screen.
 *
 * @param string $classes Space-separated body classes.
 * @return string Body classes.
 */
function blueworx_editor_keep_menu_body_class( $classes ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen ? blueworx_editor_body_class_without_fullscreen( $classes, $screen->base ) : $classes;
}

/**
 * Loads the script that keeps the editor's full-screen preference off.
 *
 * @return void
 */
function blueworx_enqueue_editor_keep_menu() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'post' !== $screen->base ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-editor-keep-menu',
		BLUEWORX_LABS_URL . 'assets/js/editor-keep-menu.js',
		array( 'wp-data', 'wp-dom-ready', 'wp-preferences' ),
		blueworx_get_admin_asset_version( 'assets/js/editor-keep-menu.js' ),
		true
	);
}

if ( blueworx_feature_enabled( 'editor_menu' ) ) {
	// After core's own filter in edit-form-blocks.php, which adds the class.
	add_filter( 'admin_body_class', 'blueworx_editor_keep_menu_body_class', 99 );
	add_action( 'enqueue_block_editor_assets', 'blueworx_enqueue_editor_keep_menu' );
}
