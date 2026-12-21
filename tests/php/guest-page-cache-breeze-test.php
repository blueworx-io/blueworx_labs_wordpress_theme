<?php
/**
 * Guest page cache and Breeze: a page that must stay out of Breeze stays out even
 * when site code has already set DONOTCACHEPAGE to false, which nothing can undo.
 *
 * Its own run, because a constant can be set only once.
 *
 * Run with: php tests/php/guest-page-cache-breeze-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function blueworx_feature_enabled( $key ) {
	return false;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function nocache_headers() {}

require __DIR__ . '/../../includes/guest-page-cache.php';
require __DIR__ . '/../../includes/cache-never.php';

/**
 * Whether Breeze, as 2.1.18 decides as its buffer closes, would store the page.
 *
 * @return bool
 */
function breeze_would_store() {
	if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
		return false;
	}

	$logged = isset( $GLOBALS['breeze_user_logged'] ) ? $GLOBALS['breeze_user_logged'] : null;
	$use    = isset( $GLOBALS['breeze_use_cache_system'] ) ? $GLOBALS['breeze_use_cache_system'] : null;

	return ! ( true === $logged && false === $use );
}

echo "\nSite code has already set DONOTCACHEPAGE to false\n";
define( 'DONOTCACHEPAGE', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Stands in for site code.
check( 'Breeze would store the page as things are', breeze_would_store(), true );

blueworx_guest_cache_keep_breeze_out();
check( 'once the theme keeps Breeze out, Breeze does not store it', breeze_would_store(), false );
check( 'the constant itself is left as site code set it', DONOTCACHEPAGE, false );

unset( $GLOBALS['breeze_user_logged'], $GLOBALS['breeze_use_cache_system'] );
check( 'Breeze would store a fresh page again', breeze_would_store(), true );
blueworx_cache_never_mark();
check( 'a page marked never to be cached stays out of Breeze too', breeze_would_store(), false );

finish();
