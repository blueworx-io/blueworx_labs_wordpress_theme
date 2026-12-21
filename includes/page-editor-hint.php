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
	return __( 'Pick a section in the list on the left (the Document Overview button at the top opens it if it is closed), then change its words, pictures and links on the page itself.', 'blueworx-labs-wordpress' );
}

/**
 * Whether the shared page lock is there to ask.
 *
 * @return bool
 */
function blueworx_page_editor_hint_has_lock() {
	return class_exists( '\Blueworx\PageLock\v1\Lock' );
}

/**
 * Whether the hint script is loaded for this page.
 *
 * Asks the shared page lock itself, so the two stay in step: a post type the
 * lock covers, locked, for someone who cannot manage the lock. Whether the page
 * has its sections yet, and whether it is still locked, can change while the
 * editor is open, so assets/js/page-editor-hint.js asks the server again (see
 * blueworx_page_editor_hint_has_layout()).
 *
 * @param WP_Post|null $post The page being edited.
 * @return bool
 */
function blueworx_page_editor_hint_applies( $post ) {
	if ( ! $post || ! blueworx_page_editor_hint_has_lock() ) {
		return false;
	}

	return \Blueworx\PageLock\v1\Lock::applies( $post->ID );
}

/**
 * Whether the hint should show right now: the page is locked for this person
 * and the shared lock finds real sections on it.
 *
 * This is the lock's own "frozen" test, so a page with only classic text, or
 * text that merely looks like a block comment, is not counted. It is sent to
 * the editor when it opens and read again from the REST API as the page
 * changes.
 *
 * @param WP_Post|null $post The page.
 * @return bool
 */
function blueworx_page_editor_hint_has_layout( $post ) {
	if ( ! $post || ! blueworx_page_editor_hint_has_lock() ) {
		return false;
	}

	return (bool) \Blueworx\PageLock\v1\Lock::frozen( $post );
}

/**
 * Adds the hint's yes or no to the REST API, for the post types the lock covers.
 *
 * @return void
 */
function blueworx_page_editor_hint_register_field() {
	if ( ! blueworx_page_editor_hint_has_lock() ) {
		return;
	}

	register_rest_field(
		\Blueworx\PageLock\v1\Lock::post_types(),
		'blueworx_page_hint',
		array(
			'get_callback' => static function ( $prepared ) {
				return blueworx_page_editor_hint_has_layout( get_post( (int) $prepared['id'] ) );
			},
			'schema'       => array(
				'description' => __( 'Whether the page editor shows a client the hint about picking a section.', 'blueworx-labs-wordpress' ),
				'type'        => 'boolean',
				'context'     => array( 'edit' ),
				'readonly'    => true,
			),
		)
	);
}
add_action( 'rest_api_init', 'blueworx_page_editor_hint_register_field' );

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
			'active'   => blueworx_page_editor_hint_has_layout( get_post() ),
			'restPath' => rest_get_route_for_post( get_post() ),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_enqueue_page_editor_hint' );
