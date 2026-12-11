<?php
/**
 * The "Password reset emails stopped" feature drops the admin copy of a reset.
 *
 * Run with: php tests/php/password-reset-emails-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

require __DIR__ . '/stubs.php';

$GLOBALS['feature_on'] = true;
function blueworx_feature_enabled( $key ) {
	return 'password_reset_emails' === $key ? $GLOBALS['feature_on'] : true;
}
$GLOBALS['removed'] = array();
function remove_action( $hook, $callback, $priority = 10 ) {
	$GLOBALS['removed'][] = $hook . ':' . $callback . ':' . $priority;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}

echo "Switched on\n";
require __DIR__ . '/../../includes/email-notifications.php';
check(
	'the admin "Password Changed" email is unhooked from the reset',
	in_array( 'after_password_reset:wp_password_change_notification:10', $GLOBALS['removed'], true ),
	true
);
check(
	'the email with the reset link is left alone',
	count( array_filter( $GLOBALS['removed'], static fn( $r ) => 0 === strpos( $r, 'retrieve_password' ) ) ),
	0
);

finish();
