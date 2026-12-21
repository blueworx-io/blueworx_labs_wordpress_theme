<?php
/**
 * A one-line hint at the top of the Block tab for clients.
 *
 * On a locked page a client cannot add, move or remove sections. Without a
 * word of help they hunt for the buttons that are not there. This puts one
 * plain line at the top of the Block tab: what they can change, and where to
 * pick the part to change. It is only for people who cannot manage the lock,
 * on a locked page once it has its sections; administrators, new pages and
 * unlocked pages see nothing new.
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
 * Whether the hint script is loaded for this page.
 *
 * Asks the shared page lock itself, so the two stay in step: a post type the
 * lock covers, locked, for someone who cannot manage the lock. Whether the page
 * has its sections yet, and whether it is still locked, is read live in the
 * editor (assets/js/page-editor-hint.js), so a new page and a page unlocked
 * while it is open both stay free of the hint.
 *
 * @param WP_Post|null $post The page being edited.
 * @return bool
 */
function blueworx_page_editor_hint_applies( $post ) {
	if ( ! $post || ! class_exists( '\Blueworx\PageLock\v1\Lock' ) ) {
		return false;
	}

	return \Blueworx\PageLock\v1\Lock::applies( $post->ID );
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
		array( 'wp-api-fetch', 'wp-data', 'wp-editor' ),
		blueworx_get_admin_asset_version( 'assets/js/page-editor-hint.js' ),
		true
	);
	wp_localize_script(
		'blueworx-page-editor-hint',
		'blueworxPageEditorHint',
		array(
			'text'     => blueworx_page_editor_hint_text(),
			'metaKey'  => \Blueworx\PageLock\v1\Lock::META,
			'restPath' => rest_get_route_for_post( get_post() ),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_enqueue_page_editor_hint' );
