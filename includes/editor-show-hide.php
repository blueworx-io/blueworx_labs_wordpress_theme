<?php
/**
 * One way for a client to hide a section: WordPress's own "Hide".
 *
 * Spectra has device options of its own ("Hide on desktop" and so on), and the
 * page lock offers them to clients in the block's toolbar. Two switches that do
 * nearly the same thing is one too many, so on a locked page those stay with
 * staff, and WordPress's "Hide" says plainly what it does.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes Spectra's device options off the list of things a client may change.
 *
 * The page lock asks for this list only when it checks somebody it applies to,
 * so staff are not affected. An option staff have set stays as it is.
 *
 * @param string[] $attributes Block settings a client may change on a locked page.
 * @return string[]
 */
function blueworx_show_hide_lock_attributes( $attributes ) {
	return array_values(
		array_diff(
			(array) $attributes,
			array( 'responsiveConditions', 'UAGHideDesktop', 'UAGHideTab', 'UAGHideMob', 'UAGResponsiveConditions' )
		)
	);
}
add_filter( 'blueworx_page_lock_content_attributes', 'blueworx_show_hide_lock_attributes' );

/**
 * Gives a client one switch in the editor, in plain words.
 *
 * @return void
 */
function blueworx_show_hide_editor_assets() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'post' !== $screen->base || current_user_can( blueworx_staff_capability() ) ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-editor-show-hide',
		BLUEWORX_LABS_URL . 'assets/js/editor-show-hide.js',
		array( 'wp-hooks' ),
		blueworx_get_admin_asset_version( 'assets/js/editor-show-hide.js' ),
		true
	);
	wp_localize_script(
		'blueworx-editor-show-hide',
		'blueworxShowHide',
		array(
			'choose' => __( 'A hidden section stays here in the editor, but visitors do not see it on the live page. Choose where to hide it.', 'blueworx-labs-wordpress' ),
			'hide'   => __( 'Hide on the live page', 'blueworx-labs-wordpress' ),
			/* translators: %s: The shortcut key that opens the list of sections. */
			'again'  => __( 'To show it again, choose it in the list of sections on the left (%s).', 'blueworx-labs-wordpress' ),
			/* translators: %s: The shortcut key that opens the list of sections. */
			'hidden' => __( 'Hidden from the live page once you save. To show it again, choose it in the list of sections on the left (%s).', 'blueworx-labs-wordpress' ),
		)
	);

	// The page lock's own toolbar button for Spectra's device options.
	wp_register_style( 'blueworx-editor-show-hide', false, array(), BLUEWORX_LABS_VERSION );
	wp_enqueue_style( 'blueworx-editor-show-hide' );
	wp_add_inline_style( 'blueworx-editor-show-hide', '.blueworx-page-lock-visibility{display:none!important}' );
}
add_action( 'enqueue_block_editor_assets', 'blueworx_show_hide_editor_assets' );
