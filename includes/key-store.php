<?php
/**
 * The key store: one place to save, read and remove a key.
 *
 * Every feature that holds a key (an API key, a webhook secret, a client
 * secret) goes through this file, so they all follow the same rules:
 *
 * - A line in wp-config.php comes first. When one is set it is the key, and it
 *   cannot be changed or removed from the dashboard.
 * - Otherwise the key is a site setting that is never loaded on every page
 *   (autoload is "no"), so it is read only by the code that needs it.
 * - No encryption of our own. A homemade scheme gives a false feeling of
 *   safety; the wp-config.php line is the safer choice, and WordPress's own
 *   Secrets API is the place for stored keys when it ships (see
 *   blueworx_key_store_read(), blueworx_key_store_write() and
 *   blueworx_key_store_delete() below, the only three functions that touch
 *   the stored copy).
 * - The screen shows only the last few characters, an empty box keeps the
 *   saved key, and a tick box removes it.
 * - A key is never put in the REST API, never returned to an AI tool, and
 *   never written to a log or an export. The settings are not registered for
 *   REST (show_in_rest is off), and the AI connection redacts anything its
 *   name marks as a secret.
 *
 * The saved option names are the ones each feature has always used, so every
 * key saved before this existed keeps working.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bumped when the keys the store holds change, so the autoload tidy-up runs again.
 */
const BLUEWORX_KEY_STORE_VERSION = '1';

/**
 * The keys the theme holds.
 *
 * Each entry: the wp-config.php constant that overrides it ('' for none), the
 * option it is saved in, and a plain label.
 *
 * @return array[] Entries keyed by key name.
 */
function blueworx_key_store_registry() {
	return array(
		'klaviyo_private_key'    => array(
			'constant' => 'BLUEWORX_KLAVIYO_PRIVATE_KEY',
			'option'   => 'blueworx_klaviyo_private_key',
			'label'    => 'Klaviyo private API key',
		),
		'klaviyo_webhook_secret' => array(
			'constant' => 'BLUEWORX_KLAVIYO_WEBHOOK_SECRET',
			'option'   => 'blueworx_klaviyo_store_webhook_secret',
			'label'    => 'SureCart webhook signing secret',
		),
		'klaviyo_feed_secret'    => array(
			'constant' => '',
			'option'   => 'blueworx_klaviyo_feed_secret',
			'label'    => 'Klaviyo product feed secret',
		),
		'sso_client_secret'      => array(
			'constant' => 'BLUEWORX_SSO_CLIENT_SECRET',
			'option'   => 'blueworx_sso_client_secret',
			'label'    => 'Single sign-on client secret',
		),
		'psi_api_key'            => array(
			'constant' => 'BLUEWORX_PSI_API_KEY',
			'option'   => 'blueworx_psi_api_key',
			'label'    => 'Google PageSpeed API key',
		),
		'psi_hub_site_key'       => array(
			'constant' => 'BLUEWORX_PSI_HUB_SITE_KEY',
			'option'   => 'blueworx_psi_hub_site_key',
			'label'    => 'Speed results collector key',
		),
	);
}

/**
 * One key's entry in the registry.
 *
 * @param string $name Key name.
 * @return array|null The entry, or null for a name that is not a key.
 */
function blueworx_key_store_entry( $name ) {
	$registry = blueworx_key_store_registry();

	return isset( $registry[ $name ] ) ? $registry[ $name ] : null;
}

/**
 * Whether a wp-config.php line fixes this key.
 *
 * @param string $name Key name.
 * @return bool
 */
function blueworx_key_in_config( $name ) {
	$entry = blueworx_key_store_entry( $name );

	if ( ! $entry || '' === $entry['constant'] || ! defined( $entry['constant'] ) ) {
		return false;
	}

	$value = constant( $entry['constant'] );

	return is_string( $value ) && '' !== $value;
}

/**
 * Reads the saved copy of a key.
 *
 * The slot for WordPress's own Secrets API: when it ships (aimed at WordPress
 * 7.3), read from it here, and write and delete in the two functions below.
 * Nothing else in the theme touches the stored copy.
 *
 * @param array $entry Registry entry.
 * @return string
 */
function blueworx_key_store_read( $entry ) {
	return (string) get_option( $entry['option'], '' );
}

/**
 * Writes the saved copy of a key. Never autoloaded.
 *
 * @param array  $entry Registry entry.
 * @param string $value The key.
 * @return void
 */
function blueworx_key_store_write( $entry, $value ) {
	update_option( $entry['option'], $value, false );
}

/**
 * Removes the saved copy of a key.
 *
 * @param array $entry Registry entry.
 * @return void
 */
function blueworx_key_store_delete( $entry ) {
	delete_option( $entry['option'] );
}

/**
 * The key: the wp-config.php line if there is one, else the saved copy.
 *
 * @param string $name Key name.
 * @return string The key, or an empty string when there is none.
 */
function blueworx_key_get( $name ) {
	$entry = blueworx_key_store_entry( $name );

	if ( ! $entry ) {
		return '';
	}

	if ( blueworx_key_in_config( $name ) ) {
		return (string) constant( $entry['constant'] );
	}

	return blueworx_key_store_read( $entry );
}

/**
 * The saved copy of a key, ignoring any wp-config.php line.
 *
 * @param string $name Key name.
 * @return string The saved copy, or an empty string.
 */
function blueworx_key_get_saved( $name ) {
	$entry = blueworx_key_store_entry( $name );

	return $entry ? blueworx_key_store_read( $entry ) : '';
}

/**
 * Where the key in force comes from.
 *
 * @param string $name Key name.
 * @return string 'config' (wp-config.php), 'saved' (the dashboard) or 'none'.
 */
function blueworx_key_source( $name ) {
	if ( blueworx_key_in_config( $name ) ) {
		return 'config';
	}

	return '' !== blueworx_key_get_saved( $name ) ? 'saved' : 'none';
}

/**
 * Saves a key.
 *
 * Refused while a wp-config.php line fixes the key, and for an empty value
 * (use blueworx_key_remove() to remove one).
 *
 * @param string $name  Key name.
 * @param string $value The key, as it is to be kept.
 * @return bool Whether it was saved.
 */
function blueworx_key_set( $name, $value ) {
	$entry = blueworx_key_store_entry( $name );
	$value = (string) $value;

	if ( ! $entry || '' === $value || blueworx_key_in_config( $name ) ) {
		return false;
	}

	blueworx_key_store_write( $entry, $value );

	return true;
}

/**
 * Removes the saved copy of a key.
 *
 * Refused while a wp-config.php line fixes the key: that line is not ours to
 * remove.
 *
 * @param string $name Key name.
 * @return bool Whether it was removed.
 */
function blueworx_key_remove( $name ) {
	$entry = blueworx_key_store_entry( $name );

	if ( ! $entry || blueworx_key_in_config( $name ) ) {
		return false;
	}

	blueworx_key_store_delete( $entry );

	return true;
}

/**
 * Applies what a settings screen posted for a key.
 *
 * An empty box keeps the saved key; a typed value replaces it; the tick box
 * removes it. A line in wp-config.php stops all three.
 *
 * @param string $name   Key name.
 * @param string $typed  What was typed, already tidied and checked. Empty keeps.
 * @param bool   $remove Whether the "remove the saved key" box was ticked.
 * @return string 'config' (nothing changed, the file wins), 'removed', 'saved' or 'kept'.
 */
function blueworx_key_apply( $name, $typed, $remove = false ) {
	if ( blueworx_key_in_config( $name ) ) {
		return 'config';
	}

	if ( $remove ) {
		blueworx_key_remove( $name );

		return 'removed';
	}

	if ( '' !== (string) $typed ) {
		blueworx_key_set( $name, (string) $typed );

		return 'saved';
	}

	return 'kept';
}

/**
 * Shows only the end of a key, enough to tell which one is saved.
 *
 * Short keys show fewer characters so a mask never gives away most of one.
 *
 * @param string $key The key.
 * @return string
 */
function blueworx_key_mask( $key ) {
	$key = (string) $key;

	if ( '' === $key ) {
		return '';
	}

	$tail = strlen( $key ) >= 16 ? 4 : ( strlen( $key ) >= 8 ? 2 : 0 );

	return str_repeat( '•', 8 ) . ( $tail ? substr( $key, -$tail ) : '' );
}

/**
 * The option names of every saved key, for code that must keep them out of
 * an export or a log.
 *
 * @return string[]
 */
function blueworx_key_store_option_names() {
	return array_values( array_column( blueworx_key_store_registry(), 'option' ) );
}

/**
 * Makes sure no saved key is loaded on every page.
 *
 * Keys saved by an earlier version may still be autoloaded. Switched to "no"
 * once, on an administrator's visit, with the function WordPress has had since
 * 6.4 (older versions simply keep the old setting).
 *
 * @return void
 */
function blueworx_key_store_stop_autoload() {
	if ( BLUEWORX_KEY_STORE_VERSION === get_option( 'blueworx_key_store_version' ) || ! function_exists( 'wp_set_option_autoload' ) ) {
		return;
	}

	foreach ( blueworx_key_store_option_names() as $option ) {
		wp_set_option_autoload( $option, false );
	}

	update_option( 'blueworx_key_store_version', BLUEWORX_KEY_STORE_VERSION, false );
}

add_action( 'admin_init', 'blueworx_key_store_stop_autoload' );
