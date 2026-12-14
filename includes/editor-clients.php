<?php
/**
 * No code view and no Custom HTML block for client logins.
 *
 * In the page and post editor, anyone who is not an administrator loses the
 * code editor (the "Code editor" choice in the editor's menu) and cannot add a
 * Custom HTML block. This covers every page and post, blog posts included. A
 * Custom HTML block already on a page stays and still shows; clients just
 * cannot add new ones. Administrators keep both. Other editors (synced
 * patterns, templates) are left as they are.
 *
 * The locked-page rules in the page lock are separate and stay as they are.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the editor being opened is one this rule covers for this person.
 *
 * It covers the page and post editor, for everyone but administrators.
 * Administrators are the same people who can lock and unlock pages.
 *
 * @param object|null $context Block editor context.
 * @return bool
 */
function blueworx_editor_clients_apply( $context ) {
	if ( empty( $context->post->post_type ) || current_user_can( 'manage_options' ) ) {
		return false;
	}

	$types = (array) apply_filters( 'blueworx_editor_clients_post_types', array( 'page', 'post' ) );

	return in_array( $context->post->post_type, $types, true );
}

/**
 * Turns the code editor off for client logins.
 *
 * @param array       $settings Block editor settings.
 * @param object|null $context  Block editor context.
 * @return array
 */
function blueworx_editor_clients_settings( $settings, $context = null ) {
	if ( blueworx_editor_clients_apply( $context ) ) {
		$settings['codeEditingEnabled'] = false;
	}

	return $settings;
}

/**
 * Keeps new Custom HTML blocks out of the editor, in the browser.
 *
 * Used when every block is allowed, so the list cannot be built in PHP without
 * dropping blocks that plugins register only in JavaScript. The block is still
 * registered, so one already on a page loads and shows as before.
 *
 * @return void
 */
function blueworx_editor_clients_hide_html_inserter() {
	static $added = false;

	if ( $added ) {
		return;
	}
	$added = true;

	$notice = wp_json_encode( __( "Custom HTML can't be added here, so the block was removed.", 'blueworx-labs-wordpress' ) );

	// Two parts. The block is kept out of the inserter's lists. And any
	// Custom HTML block that was not on the page when it opened is taken off
	// again, which stops Duplicate, paste and a duplicated Group from adding one,
	// while a block already there can still be moved, even into a Group.
	$script = <<<JS
wp.hooks.addFilter( 'blocks.registerBlockType', 'blueworx/no-new-custom-html', function ( settings, name ) {
	if ( 'core/html' !== name ) { return settings; }
	return Object.assign( {}, settings, { supports: Object.assign( {}, settings.supports, { inserter: false } ) } );
} );
( function () {
	var known = null;
	var busy = false;
	wp.data.subscribe( function () {
		var blocks = wp.data.select( 'core/block-editor' );
		var post = wp.data.select( 'core/editor' );
		if ( busy || ! blocks || ! post || ! post.getCurrentPostId() ) { return; }
		var ids = blocks.getClientIdsWithDescendants().filter( function ( id ) {
			return 'core/html' === blocks.getBlockName( id );
		} );
		if ( null === known ) {
			// Wait until the page's own blocks are in, so none of them counts as new.
			if ( blocks.getBlockCount() > 0 || '' === post.getEditedPostAttribute( 'content' ) ) { known = ids; }
			return;
		}
		var added = ids.filter( function ( id ) { return -1 === known.indexOf( id ); } );
		if ( ! added.length ) { return; }
		busy = true;
		wp.data.dispatch( 'core/block-editor' ).removeBlocks( added );
		wp.data.dispatch( 'core/notices' ).createNotice( 'info', {$notice}, { type: 'snackbar' } );
		busy = false;
	} );
}() );
JS;

	wp_add_inline_script( 'wp-blocks', $script );
}

/**
 * Takes the Custom HTML block out of what client logins can add.
 *
 * @param bool|string[] $allowed Allowed block names, or true for all.
 * @param object|null   $context Block editor context.
 * @return bool|string[]
 */
function blueworx_editor_clients_blocks( $allowed, $context = null ) {
	if ( false === $allowed || ! blueworx_editor_clients_apply( $context ) ) {
		return $allowed;
	}

	if ( true === $allowed ) {
		blueworx_editor_clients_hide_html_inserter();
		return $allowed;
	}

	return array_values( array_diff( (array) $allowed, array( 'core/html' ) ) );
}

// After the page lock's own, which runs at the default priority.
add_filter( 'block_editor_settings_all', 'blueworx_editor_clients_settings', 20, 2 );
add_filter( 'allowed_block_types_all', 'blueworx_editor_clients_blocks', 20, 2 );
