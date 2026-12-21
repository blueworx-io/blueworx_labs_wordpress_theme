<?php
/**
 * Sign-in and sign-up limits count the visitor, not the proxy in front of the site.
 *
 * Run with: php tests/php/throttle-address-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

$GLOBALS['visitor'] = '';

function blueworx_visitor_ip() {
	return $GLOBALS['visitor'];
}
function wp_unslash( $value ) {
	return $value;
}

require __DIR__ . '/../../includes/helpers.php';

echo "When the site can tell who the visitor is\n";
$_SERVER['REMOTE_ADDR'] = '10.0.0.2';
$GLOBALS['visitor']     = '93.184.216.5';
check( 'the visitor behind a proxy is used, not the proxy', blueworx_throttle_address(), '93.184.216.5' );

echo "\nWhen it cannot\n";
$GLOBALS['visitor'] = '';
check( 'the address the server saw is used', blueworx_throttle_address(), '10.0.0.2' );

unset( $_SERVER['REMOTE_ADDR'] );
check( 'no address at all gives an empty string', blueworx_throttle_address(), '' );

finish();
