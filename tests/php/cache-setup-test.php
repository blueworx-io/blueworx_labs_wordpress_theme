<?php
/**
 * Breeze gets our standard settings once; Object Cache Pro is reported, not guessed.
 *
 * Run with: php tests/php/cache-setup-test.php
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

require __DIR__ . '/../../includes/cache-setup.php';

echo "Breeze page cache settings\n";
$current = array(
	'breeze-active'        => '0',
	'breeze-b-ttl'         => 60,
	'breeze-lazy-load'     => '1',
	'breeze-disable-admin' => array(
		'administrator' => 1,
		'editor'        => 1,
	),
);
$basic   = blueworx_breeze_standard_basic( $current, array( 'administrator', 'editor', 'subscriber' ) );
check( 'page cache on', $basic['breeze-active'], '1' );
check( 'compression on', $basic['breeze-gzip-compression'], '1' );
check( 'browser cache on', $basic['breeze-browser-cache'], '1' );
check( 'desktop and phone pages cached', $basic['breeze-desktop-cache'] . $basic['breeze-mobile-cache'], '11' );
check( 'pages kept for a day', $basic['breeze-b-ttl'], 1440 );
$nobody = array(
	'administrator' => 0,
	'editor'        => 0,
	'subscriber'    => 0,
);
check( 'nobody signed in is ever served a cached page', $basic['breeze-disable-admin'], $nobody );
check( 'a setting the standard does not cover is kept', $basic['breeze-lazy-load'], '1' );

echo "\nBreeze and Cloudways Varnish\n";
$varnish = blueworx_breeze_standard_varnish(
	array(
		'auto-purge-varnish'       => '0',
		'breeze-varnish-server-ip' => '10.0.0.1',
	)
);
check( 'Breeze clears Varnish when it clears', $varnish['auto-purge-varnish'], '1' );
check( 'a custom Varnish address is kept', $varnish['breeze-varnish-server-ip'], '10.0.0.1' );
check( 'an empty setting gets the usual address', blueworx_breeze_standard_varnish( '' )['breeze-varnish-server-ip'], '127.0.0.1' );

echo "\nWhen the standard is applied\n";
check( 'Breeze on, never applied', blueworx_cache_setup_is_due( true, false ), true );
check( 'Breeze on, applied already', blueworx_cache_setup_is_due( true, array( 'version' => blueworx_cache_setup_version() ) ), false );
check( 'Breeze on, an older standard', blueworx_cache_setup_is_due( true, array( 'version' => 0 ) ), true );
check( 'no Breeze', blueworx_cache_setup_is_due( false, false ), false );

echo "\nObject Cache Pro\n";
check( 'not installed', blueworx_object_cache_pro_state( false, null, false ), 'missing' );
check( 'installed, no settings in wp-config', blueworx_object_cache_pro_state( true, null, false ), 'needs_licence' );
check( 'installed, settings but no licence token', blueworx_object_cache_pro_state( true, array( 'host' => '127.0.0.1' ), false ), 'needs_licence' );
check( 'licensed, cache not switched on yet', blueworx_object_cache_pro_state( true, array( 'token' => 'abc' ), false ), 'off' );
check( 'licensed and running', blueworx_object_cache_pro_state( true, array( 'token' => 'abc' ), true ), 'on' );

finish();
