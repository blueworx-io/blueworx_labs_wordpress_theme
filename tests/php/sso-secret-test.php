<?php
/**
 * The single sign-on client secret goes through the key store.
 *
 * A saved secret keeps working, and a BLUEWORX_SSO_CLIENT_SECRET line in
 * wp-config.php overrides it.
 *
 * Run with: php tests/php/sso-secret-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

require __DIR__ . '/stubs.php';

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return true;
}
function blueworx_feature_enabled( $key ) {
	return 'sso' === $key;
}

require __DIR__ . '/../../includes/key-store.php';
require __DIR__ . '/../../includes/sso/sso.php';

$GLOBALS['options'] = array(
	'blueworx_sso_issuer'    => 'https://idp.test',
	'blueworx_sso_client_id' => 'client-abc',
);

check( 'no secret: sign-on is not ready', blueworx_sso_enabled(), false );
check( 'no secret reads as the fallback', blueworx_sso_option( 'client_secret', 'none' ), 'none' );

$GLOBALS['options']['blueworx_sso_client_secret'] = 'saved-before-the-update';
check( 'a secret saved before the key store still works', blueworx_sso_option( 'client_secret' ), 'saved-before-the-update' );
check( 'and sign-on is ready', blueworx_sso_enabled(), true );
check( 'other settings are read as they always were', blueworx_sso_option( 'client_id' ), 'client-abc' );

define( 'BLUEWORX_SSO_CLIENT_SECRET', 'set-in-wp-config' );
check( 'a wp-config.php line overrides the saved secret', blueworx_sso_option( 'client_secret' ), 'set-in-wp-config' );
check( 'sign-on is ready from the line alone', array( blueworx_sso_enabled(), blueworx_key_source( 'sso_client_secret' ) ), array( true, 'config' ) );

$GLOBALS['options'] = array(
	'blueworx_sso_issuer'    => 'https://idp.test',
	'blueworx_sso_client_id' => 'client-abc',
);
check( 'with nothing saved the line is enough', blueworx_sso_enabled(), true );

finish();
