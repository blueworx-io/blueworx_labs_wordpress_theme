<?php
/**
 * The admin menu stays on screen while a page or post is edited.
 *
 * Run with: php tests/php/editor-menu-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function blueworx_feature_enabled( $key ) {
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

require __DIR__ . '/../../includes/editor-menu.php';

echo "The page and post editor\n";
check( 'full-screen class taken off', blueworx_editor_body_class_without_fullscreen( ' post-php is-fullscreen-mode ', 'post' ), ' post-php ' );
check( 'other classes kept', blueworx_editor_body_class_without_fullscreen( 'a is-fullscreen-mode b', 'post' ), 'a b' );
check( 'no full-screen class, nothing changes', blueworx_editor_body_class_without_fullscreen( 'a b', 'post' ), 'a b' );

echo "\nThe site editor is full-screen by design\n";
check( 'left alone', blueworx_editor_body_class_without_fullscreen( 'a is-fullscreen-mode', 'site-editor' ), 'a is-fullscreen-mode' );

finish();
