<?php
/**
 * One show/hide switch for clients, in the page and post editor.
 *
 * WordPress has its own "Hide" choice in a block's options menu. A client uses
 * that one to take a section off the live page. The section stays in the
 * editor, so it can be shown again, and the page lock does not mind: hiding
 * changes a setting, not the layout.
 *
 * Spectra has a second set of switches of its own ("Hide on Desktop / Tablet /
 * Mobile", under Responsive Conditions). Those stay with BlueWorx staff, so a
 * client sees one way to hide a section, not two. They are taken out of the
 * editor for everyone else; anything staff already set stays on the page.
 *
 * Done in the browser, by Spectra's own filter (see
 * assets/js/editor-visibility.js). The script also swaps WordPress's note in the
 * hide window for a plainer one.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Spectra's own "hide on device" switches are taken away from this person.
 *
 * Everyone but BlueWorx staff (Client Admins included), the same people the
 * code view and the Custom HTML block are taken from. Only where WordPress has
 * its own Hide (6.9 and newer): before that Spectra's switches are the only way
 * to hide a section, so they stay.
 *
 * @return bool
 */
function blueworx_editor_visibility_hides_device_switches() {
	return is_wp_version_compatible( '6.9' ) && ! current_user_can( blueworx_staff_capability() );
}

/**
 * The plain line shown in WordPress's hide window.
 *
 * "%s" is where WordPress puts the List View's keyboard shortcut.
 *
 * @return string
 */
function blueworx_editor_visibility_note() {
	/* translators: %s: keyboard shortcut that opens the List View. */
	return __( 'A hidden section stays in the editor, but it does not show on the live page. To show it again, pick it in the List View (%s) and choose Show from its options menu.', 'blueworx-labs-wordpress' );
}

/**
 * Loads the script in the page and post editor.
 *
 * @return void
 */
function blueworx_editor_visibility_enqueue() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	// The Site Editor edits templates, not the pages clients work on.
	if ( ! $screen || 'post' !== $screen->base ) {
		return;
	}

	// Pages and posts only, as for the code view and Custom HTML. Synced patterns and other post types are left as they are.
	$types = (array) apply_filters( 'blueworx_editor_clients_post_types', array( 'page', 'post' ) );

	if ( empty( $screen->post_type ) || ! in_array( $screen->post_type, $types, true ) ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-editor-visibility',
		BLUEWORX_LABS_URL . 'assets/js/editor-visibility.js',
		array( 'wp-blocks', 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n' ),
		blueworx_get_admin_asset_version( 'assets/js/editor-visibility.js' ),
		true
	);

	wp_localize_script(
		'blueworx-editor-visibility',
		'blueworxEditorVisibility',
		array(
			'note'         => blueworx_editor_visibility_note(),
			'hideSwitches' => blueworx_editor_visibility_hides_device_switches(),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_editor_visibility_enqueue' );
