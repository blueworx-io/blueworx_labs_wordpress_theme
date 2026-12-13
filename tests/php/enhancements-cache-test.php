<?php
/**
 * Saving the Enhancements screen (switches and translation settings) clears the page cache.
 *
 * Run with: php tests/php/enhancements-cache-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

namespace {
	require __DIR__ . '/stubs.php';

	$GLOBALS['purges'] = array();
	function blueworx_purge_site_cache( $reason ) {
		$GLOBALS['purges'][] = $reason;
	}
	function blueworx_feature_enabled( $key ) {
		return false;
	}
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}

	require dirname( __DIR__, 2 ) . '/includes/admin-settings.php';

	echo "Saving Enhancements clears the cache\n";

	blueworx_feature_settings_refresh_cache();
	check( 'one purge', count( $GLOBALS['purges'] ), 1 );
	check( 'named Enhancements', $GLOBALS['purges'][0], 'Enhancements' );

	// The save handler must call it, and before it redirects.
	$source = '';
	foreach ( array( 'blueworx_save_feature_settings' ) as $name ) {
		$handler = new ReflectionFunction( $name );
		$source  = implode( '', array_slice( file( $handler->getFileName() ), $handler->getStartLine() - 1, $handler->getEndLine() - $handler->getStartLine() + 1 ) );
	}

	$refresh = strpos( $source, 'blueworx_feature_settings_refresh_cache()' );
	check( 'the save handler clears the cache', false !== $refresh, true );
	check( 'before it redirects', $refresh < strpos( $source, 'wp_safe_redirect(' ), true );

	// Translation settings are saved on the Translation screen now, and clear the
	// cache there once they are written.
	require dirname( __DIR__, 2 ) . '/includes/feature-pages.php';

	$handler = new ReflectionFunction( 'blueworx_handle_translation_screen_save' );
	$source  = implode( '', array_slice( file( $handler->getFileName() ), $handler->getStartLine() - 1, $handler->getEndLine() - $handler->getStartLine() + 1 ) );
	$saved   = strpos( $source, 'blueworx_translate_save_settings(' );
	$cleared = strpos( $source, 'blueworx_feature_settings_refresh_cache()' );
	check( 'the Translation screen clears the cache', false !== $cleared, true );
	check( 'after translation settings are saved', false !== $saved && $cleared > $saved, true );
	check( 'before it redirects', $cleared < strpos( $source, 'wp_safe_redirect(' ), true );

	finish();
}
