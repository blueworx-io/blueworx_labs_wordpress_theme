<?php
/**
 * Sign-in and sign-up limits count the visitor, not the proxy in front of the site.
 *
 * Run with: php tests/php/throttle-address-test.php
 *
 * The real proxy rules from bot-control.php are loaded, so the limits and the
 * proxy check are tested against each other, not against a stand-in.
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
function wp_unslash( $value ) {
	return $value;
}

require __DIR__ . '/../../includes/helpers.php';
require __DIR__ . '/../../includes/bot-control.php';

/**
 * Sets what the site's own proxy rules would say the visitor is.
 *
 * @param string|null $visitor Address, or null to use the real rules.
 */
function say_visitor( $visitor ) {
	if ( null === $visitor ) {
		unset( $GLOBALS['filters']['blueworx_visitor_ip'] );
		return;
	}

	$GLOBALS['filters']['blueworx_visitor_ip'] = function () use ( $visitor ) {
		return $visitor;
	};
}

echo "When the site can tell who the visitor is\n";
$_SERVER['REMOTE_ADDR'] = '10.0.0.2';
say_visitor( '93.184.216.5' );
check( 'the visitor behind a proxy is used, not the proxy', blueworx_throttle_address(), '93.184.216.5' );

echo "\nA proxy on the same machine\n";
say_visitor( null );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';

// Every way of writing a loopback address. The proxy check believes each of
// them, so the limits must see each as this machine too.
foreach ( array( '127.0.0.1', '127.8.9.10', '::1', '0:0:0:0:0:0:0:1', '0000:0000:0000:0000:0000:0000:0000:0001', '::ffff:127.0.0.1', '::FFFF:127.0.0.1', '::ffff:7f00:1', '0:0:0:0:0:ffff:7f00:1' ) as $local ) {
	$_SERVER['REMOTE_ADDR'] = $local;
	check( "is believed by the proxy check when it is $local", blueworx_visitor_ip(), '1.2.3.4' );
	check( "is not believed for the limits on its own when it is $local", blueworx_throttle_address(), $local );
}

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$GLOBALS['filters']['blueworx_trusted_proxies'] = function () {
	return array( '127.0.0.1' );
};
check( 'is believed when the site names it', blueworx_throttle_address(), '1.2.3.4' );

$_SERVER['REMOTE_ADDR'] = '0:0:0:0:0:0:0:1';

$GLOBALS['filters']['blueworx_trusted_proxies'] = function () {
	return array( '::1' );
};
check( 'is believed when the site names it, however it is written', blueworx_throttle_address(), '1.2.3.4' );
unset( $GLOBALS['filters']['blueworx_trusted_proxies'], $_SERVER['HTTP_X_FORWARDED_FOR'] );

echo "\nWhen it cannot\n";
$_SERVER['REMOTE_ADDR'] = '10.0.0.2';
say_visitor( '' );
check( 'the address the server saw is used', blueworx_throttle_address(), '10.0.0.2' );

unset( $_SERVER['REMOTE_ADDR'] );
check( 'no address at all gives an empty string', blueworx_throttle_address(), '' );

finish();
