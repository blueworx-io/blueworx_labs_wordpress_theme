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

echo "\nStore pages are never kept by Breeze\n";
$never = blueworx_cache_never_urls( array( 7, 8, 9, 10 ), array( 7 => '/checkout/', 8 => '/my-account', 9 => '/', 10 => '/shop/cart/' ) );
check( 'checkout, account and nested cart listed, home page not', $never, array( 'checkout/(.*)', 'my-account/(.*)', 'shop/cart/(.*)' ) );
check( 'a page with no address is skipped', blueworx_cache_never_urls( array( 1 ), array() ), array() );
$adv = blueworx_breeze_standard_advanced( array( 'breeze-exclude-urls' => array( 'thank-you/(.*)', 'checkout/(.*)' ), 'breeze-wp-emoji' => '1' ), $never );
check( 'our entries added once, theirs kept', $adv['breeze-exclude-urls'], array( 'thank-you/(.*)', 'checkout/(.*)', 'my-account/(.*)', 'shop/cart/(.*)' ) );
check( 'another advanced setting kept', $adv['breeze-wp-emoji'], '1' );
check( 'an empty setting is fine', blueworx_breeze_standard_advanced( '', $never )['breeze-exclude-urls'], $never );

echo "\nPutting the safety settings back\n";
$roles = array( 'administrator', 'subscriber' );
$good  = array(
	'breeze-disable-admin' => array(
		'administrator' => 0,
		'subscriber'    => 0,
	),
);
check( 'as the standard: no change', blueworx_cache_safety_drifted( $good, $adv, $roles, $never ), false );
check( 'a role cached again', blueworx_cache_safety_drifted( array( 'breeze-disable-admin' => array( 'subscriber' => 1 ) ), $adv, $roles, $never ), true );
check( 'a store page dropped from the list', blueworx_cache_safety_drifted( $good, array( 'breeze-exclude-urls' => array( 'checkout/(.*)' ) ), $roles, $never ), true );
check( 'nothing saved yet, store pages missing', blueworx_cache_safety_drifted( '', '', $roles, $never ), true );
check( 'nothing saved yet, no store pages', blueworx_cache_safety_drifted( '', '', $roles, array() ), false );
check( 'a lazy-load change by hand is not our business', blueworx_cache_safety_drifted( $good + array( 'breeze-lazy-load' => '0' ), $adv, $roles, $never ), false );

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
check( 'running with its licence kept outside wp-config', blueworx_object_cache_pro_state( true, null, true ), 'on' );
check( 'running is enough, even if the folder is somewhere else', blueworx_object_cache_pro_state( false, null, true ), 'on' );
check( 'nothing recommended missing', blueworx_object_cache_pro_advice( array( 'async_flush' => true, 'split_alloptions' => true, 'prefetch' => true ) ), array() );
check( 'recommended settings left out are named', blueworx_object_cache_pro_advice( array( 'token' => 'abc', 'prefetch' => true ) ), array( 'async_flush', 'split_alloptions' ) );
check( 'no config to read, no advice', blueworx_object_cache_pro_advice( null ), array() );

finish();
