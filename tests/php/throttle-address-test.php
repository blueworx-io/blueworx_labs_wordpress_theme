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

function blueworx_ip_in_range( $ip, $range ) {
	return $ip === $range;
}

require __DIR__ . '/../../includes/helpers.php';

echo "When the site can tell who the visitor is\n";
$_SERVER['REMOTE_ADDR'] = '10.0.0.2';
$GLOBALS['visitor']     = '93.184.216.5';
check( 'the visitor behind a proxy is used, not the proxy', blueworx_throttle_address(), '93.184.216.5' );

echo "\nA proxy on the same machine\n";
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$GLOBALS['visitor']     = '1.2.3.4';
check( 'is not believed on its own: a visitor could have written the header', blueworx_throttle_address(), '127.0.0.1' );

$GLOBALS['filters']['blueworx_trusted_proxies'] = function () {
	return array( '127.0.0.1' );
};
check( 'is believed when the site names it', blueworx_throttle_address(), '1.2.3.4' );
unset( $GLOBALS['filters']['blueworx_trusted_proxies'] );

echo "\nWhen it cannot\n";
$_SERVER['REMOTE_ADDR'] = '10.0.0.2';
$GLOBALS['visitor']     = '';
check( 'the address the server saw is used', blueworx_throttle_address(), '10.0.0.2' );

unset( $_SERVER['REMOTE_ADDR'] );
check( 'no address at all gives an empty string', blueworx_throttle_address(), '' );

finish();
