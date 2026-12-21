<?php
/**
 * A one-line hint at the top of the Block tab for clients.
 *
 * On a locked page a client cannot add, move or remove sections. Without a
 * word of help they hunt for the buttons that are not there. This puts one
 * plain line at the top of the Block tab: what they can change, and where to
 * pick the part to change. It is only for people who cannot manage the lock,
 * on a page that is locked; administrators and unlocked pages see nothing new.
 * assets/js/page-editor-hint.js draws it.
 *
 * It lives in the theme, not in the shared page lock's own folder: that folder
 * is a copy of Foundation's and must stay identical to it.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The hint line a client sees at the top of the Block tab.
 *
 * @return string
 */
function blueworx_page_editor_hint_text() {
	return __( 'Pick a section in the list on the left, then change its words, pictures and links here.', 'blueworx-labs-wordpress' );
}

/**
 * Whether the current person should see the hint on this page.
 *
 * Same test the page lock uses: a locked page, and a person who is not allowed
 * to manage the lock.
 *
 * @param WP_Post|null $post The page being edited.
 * @return bool
 */
function blueworx_page_editor_hint_applies( $post ) {
	if ( ! $post || 'page' !== $post->post_type ) {
		return false;
	}

	if ( current_user_can( apply_filters( 'blueworx_page_lock_capability', 'manage_options' ) ) ) {
		return false;
	}

	return (bool) get_post_meta( $post->ID, '_blueworx_page_lock', true );
}

/**
 * Loads the hint script in the block editor, for clients on locked pages.
 *
 * @return void
 */
function blueworx_enqueue_page_editor_hint() {
	if ( ! blueworx_page_editor_hint_applies( get_post() ) ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-page-editor-hint',
		BLUEWORX_LABS_URL . 'assets/js/page-editor-hint.js',
		array( 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-element', 'wp-hooks' ),
		blueworx_get_admin_asset_version( 'assets/js/page-editor-hint.js' ),
		true
	);
	wp_localize_script(
		'blueworx-page-editor-hint',
		'blueworxPageEditorHint',
		array( 'text' => blueworx_page_editor_hint_text() )
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_enqueue_page_editor_hint' );
