<?php
/**
 * No code view and no Custom HTML block for client logins.
 *
 * In the page and post editor, anyone who is not an administrator loses the
 * code editor (the "Code editor" choice in the editor's menu) and cannot add a
 * Custom HTML block. This covers every page and post, blog posts included. A
 * Custom HTML block already on a page stays and still shows; clients just
 * cannot add new ones. Administrators keep both.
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
 * Whether the person in the editor keeps code view and the Custom HTML block.
 *
 * Administrators do, the same people who can lock and unlock pages.
 *
 * @return bool
 */
function blueworx_editor_keeps_code() {
	return (bool) current_user_can( 'manage_options' );
}

/**
 * Turns the code editor off for client logins.
 *
 * @param array $settings Block editor settings.
 * @return array
 */
function blueworx_editor_clients_settings( $settings ) {
	if ( blueworx_editor_keeps_code() ) {
		return $settings;
	}

	$settings['codeEditingEnabled'] = false;

	return $settings;
}

/**
 * Takes the Custom HTML block out of what client logins can add.
 *
 * @param bool|string[] $allowed Allowed block names, or true for all.
 * @return bool|string[]
 */
function blueworx_editor_clients_blocks( $allowed ) {
	if ( false === $allowed || blueworx_editor_keeps_code() ) {
		return $allowed;
	}

	if ( true === $allowed ) {
		$allowed = array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );
	}

	return array_values( array_diff( (array) $allowed, array( 'core/html' ) ) );
}

// After the page lock's own, which runs at the default priority.
add_filter( 'block_editor_settings_all', 'blueworx_editor_clients_settings', 20 );
add_filter( 'allowed_block_types_all', 'blueworx_editor_clients_blocks', 20 );
