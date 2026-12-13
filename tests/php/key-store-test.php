<?php
/**
 * The key store: one place to save, read and remove a key.
 *
 * A wp-config.php line comes first, then a site setting that is never loaded
 * on every page. An empty box keeps the saved key, a tick removes it, and only
 * the end of a key is ever shown. Every saved option name is the one the
 * feature used before the store existed, so keys saved earlier keep working.
 *
 * Run with: php tests/php/key-store-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

require __DIR__ . '/stubs.php';

$GLOBALS['autoload'] = array();

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['options'][ $key ] );
	return true;
}
function wp_set_option_autoload( $option, $autoload ) {
	$GLOBALS['autoload'][ $option ] = $autoload;
	return true;
}

require __DIR__ . '/../../includes/key-store.php';
require __DIR__ . '/../../includes/mcp/surecart.php';

echo "Keys saved before the store existed keep working\n";
$GLOBALS['options'] = array(
	'blueworx_klaviyo_private_key'          => 'pk_old_key_0123456789abcdef',
	'blueworx_klaviyo_store_webhook_secret' => 'whsec_old_0123456789',
	'blueworx_klaviyo_feed_secret'          => 'feedsecretfeedsecretfeedsecret12',
	'blueworx_sso_client_secret'            => 'sso-old-secret-0123456789',
	'blueworx_psi_api_key'                  => 'AIzaOldKey0123456789',
	'blueworx_psi_hub_site_key'             => 'hub-old-key-0123456789',
);
check( 'Klaviyo private key', blueworx_key_get( 'klaviyo_private_key' ), 'pk_old_key_0123456789abcdef' );
check( 'SureCart webhook secret', blueworx_key_get( 'klaviyo_webhook_secret' ), 'whsec_old_0123456789' );
check( 'Klaviyo feed secret', blueworx_key_get( 'klaviyo_feed_secret' ), 'feedsecretfeedsecretfeedsecret12' );
check( 'single sign-on client secret', blueworx_key_get( 'sso_client_secret' ), 'sso-old-secret-0123456789' );
check( 'Google API key', blueworx_key_get( 'psi_api_key' ), 'AIzaOldKey0123456789' );
check( 'collector key', blueworx_key_get( 'psi_hub_site_key' ), 'hub-old-key-0123456789' );
check( 'a name that is not a key reads as empty', blueworx_key_get( 'nonsense' ), '' );
check( 'where the Klaviyo key lives', blueworx_key_store_entry( 'klaviyo_private_key' )['option'], 'blueworx_klaviyo_private_key' );
check( 'where the webhook secret lives', blueworx_key_store_entry( 'klaviyo_webhook_secret' )['option'], 'blueworx_klaviyo_store_webhook_secret' );

echo "\nSaving, replacing and removing\n";
$GLOBALS['options'] = array();
check( 'nothing saved reads as empty', blueworx_key_get( 'psi_api_key' ), '' );
check( 'and its source is none', blueworx_key_source( 'psi_api_key' ), 'none' );
check( 'a key is saved', blueworx_key_set( 'psi_api_key', 'abc123' ), true );
check( 'and read back', blueworx_key_get( 'psi_api_key' ), 'abc123' );
check( 'its source is the dashboard', blueworx_key_source( 'psi_api_key' ), 'saved' );
check( 'an empty key is not saved', blueworx_key_set( 'psi_api_key', '' ), false );
check( 'and the saved one is untouched', blueworx_key_get( 'psi_api_key' ), 'abc123' );
check( 'a name that is not a key is not saved', blueworx_key_set( 'nonsense', 'x' ), false );
check( 'a key is removed', blueworx_key_remove( 'psi_api_key' ), true );
check( 'and is gone', blueworx_key_get( 'psi_api_key' ), '' );
check( 'it is gone from the database too', array_key_exists( 'blueworx_psi_api_key', $GLOBALS['options'] ), false );

echo "\nWhat a settings screen posted\n";
blueworx_key_set( 'sso_client_secret', 'first-secret' );
check( 'an empty box keeps the saved key', blueworx_key_apply( 'sso_client_secret', '', false ), 'kept' );
check( 'and it is still there', blueworx_key_get( 'sso_client_secret' ), 'first-secret' );
check( 'a typed key replaces it', blueworx_key_apply( 'sso_client_secret', 'second-secret', false ), 'saved' );
check( 'the new one is read', blueworx_key_get( 'sso_client_secret' ), 'second-secret' );
check( 'the tick box removes it', blueworx_key_apply( 'sso_client_secret', '', true ), 'removed' );
check( 'and nothing is left', blueworx_key_get( 'sso_client_secret' ), '' );
blueworx_key_set( 'sso_client_secret', 'third-secret' );
check( 'a tick wins over a typed key', blueworx_key_apply( 'sso_client_secret', 'ignored', true ), 'removed' );
check( 'so it is gone', blueworx_key_get( 'sso_client_secret' ), '' );

echo "\nOnly the end of a key is shown\n";
check( 'a long key shows four characters', blueworx_key_mask( 'pk_0123456789abcdefghijklmnop' ), '••••••••mnop' );
check( 'a medium key shows two', blueworx_key_mask( 'abcdefghij' ), '••••••••ij' );
check( 'a short key shows none', blueworx_key_mask( 'shhh' ), '••••••••' );
check( 'no key shows nothing', blueworx_key_mask( '' ), '' );
check( 'the front of a key is never shown', false !== strpos( blueworx_key_mask( 'pk_secretsecretsecretXYZ9' ), 'pk_' ), false );

echo "\nA wp-config.php line comes first\n";
$GLOBALS['options'] = array(
	'blueworx_sso_client_secret'  => 'saved-in-database',
);
check( 'no line yet: the saved key', blueworx_key_get( 'sso_client_secret' ), 'saved-in-database' );
define( 'BLUEWORX_SSO_CLIENT_SECRET', 'from-wp-config-0123456789' );
check( 'the single sign-on secret takes a wp-config.php line', blueworx_key_get( 'sso_client_secret' ), 'from-wp-config-0123456789' );
check( 'which wins over the saved one', blueworx_key_source( 'sso_client_secret' ), 'config' );
check( 'the saved copy can still be told apart', blueworx_key_get_saved( 'sso_client_secret' ), 'saved-in-database' );
check( 'it cannot be replaced from the dashboard', blueworx_key_set( 'sso_client_secret', 'typed' ), false );
check( 'it cannot be removed from the dashboard', blueworx_key_remove( 'sso_client_secret' ), false );
check( 'a posted screen changes nothing', blueworx_key_apply( 'sso_client_secret', 'typed', true ), 'config' );
check( 'the saved copy is untouched', $GLOBALS['options']['blueworx_sso_client_secret'], 'saved-in-database' );
check( 'the file key is still the key', blueworx_key_get( 'sso_client_secret' ), 'from-wp-config-0123456789' );

define( 'BLUEWORX_KLAVIYO_PRIVATE_KEY', '' );
check( 'an empty line in the file is not a key', blueworx_key_in_config( 'klaviyo_private_key' ), false );
check( 'the feed secret has no wp-config.php line', blueworx_key_in_config( 'klaviyo_feed_secret' ), false );

echo "\nNever loaded on every page\n";
foreach ( blueworx_key_store_registry() as $name => $entry ) {
	if ( blueworx_key_in_config( $name ) ) {
		continue; // Fixed in wp-config.php above, so nothing is saved.
	}

	unset( $GLOBALS['autoload_given'] );
	blueworx_key_set( $name, 'value-' . $name );
	check( $name . ' is saved without autoload', $GLOBALS['autoload_given'][ $entry['option'] ] ?? null, false );
}
$GLOBALS['options'] = array(
	'blueworx_klaviyo_private_key'  => 'pk_x',
);
blueworx_key_store_stop_autoload();
check( 'a key saved by an earlier version stops being autoloaded', $GLOBALS['autoload']['blueworx_klaviyo_private_key'], false );
check( 'for every key', count( $GLOBALS['autoload'] ), count( blueworx_key_store_registry() ) );
check( 'and the option names are listed for exports and logs to leave out', in_array( 'blueworx_sso_client_secret', blueworx_key_store_option_names(), true ), true );


echo "\nNever given to an AI tool or written to a log\n";
foreach ( blueworx_key_store_registry() as $name => $entry ) {
	check( $name . ' is a name the connection hides', blueworx_mcp_is_secret_key( $entry['option'] ), true );
}

finish();
