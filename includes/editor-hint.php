<?php
/**
 * A one-line hint at the top of the Block tab, for clients on a locked page.
 *
 * WordPress opens the Block tab with a sentence about what the block is. On a
 * locked page a client cannot add or restyle blocks, so that sentence is
 * swapped for what they can do. Nothing is added to the editor: the line is
 * WordPress's own, and the page lock leaves it on screen.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the hint in the editor of a page that is locked for the signed-in person.
 *
 * @return void
 */
function blueworx_editor_hint_assets() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$post   = get_post();
	$lock   = '\Blueworx\PageLock\v1\Lock';

	if ( ! $screen || 'post' !== $screen->base || ! $post || ! is_callable( array( $lock, 'applies' ) ) || ! call_user_func( array( $lock, 'applies' ), $post->ID ) ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-editor-hint',
		BLUEWORX_LABS_URL . 'assets/js/editor-hint.js',
		array( 'wp-hooks' ),
		blueworx_get_admin_asset_version( 'assets/js/editor-hint.js' ),
		true
	);
	wp_localize_script(
		'blueworx-editor-hint',
		'blueworxEditorHint',
		array(
			'text' => __( 'Type straight on the page to change the words. Links, pictures and hiding are in the toolbar above what you select.', 'blueworx-labs-wordpress' ),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_editor_hint_assets' );
