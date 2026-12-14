<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Puts one stand-in plugin on the test site and reads or changes the lists
 * WordPress keeps of what updates itself.
 *
 * Usage: php auto-updates.php /absolute/path/to/wp-load.php <command>
 *
 *   add      Drops an inactive stand-in plugin, so there is something new.
 *   state    Prints the two lists as JSON.
 *   disable  Takes the stand-in off the plugin list, as "Disable auto-updates" does.
 *   remove   Deletes the stand-in and forgets it.
 *
 * @package BlueWorxLabsTests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.WP.AlternativeFunctions -- A CLI fixture writing its own files and stderr.
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Reports a bad path on the command line.

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

if ( ! in_array( $command, array( 'add', 'state', 'disable', 'remove' ), true ) ) {
	fwrite( STDERR, "Command must be add, state, disable or remove.\n" );
	exit( 1 );
}

$plugin_dir  = dirname( $wp_load ) . '/wp-content/plugins/bw-test-auto-update';
$plugin_file = $plugin_dir . '/bw-test-auto-update.php';
$plugin_key  = 'bw-test-auto-update/bw-test-auto-update.php';

if ( 'add' === $command && ! is_file( $plugin_file ) ) {
	if ( ! is_dir( $plugin_dir ) ) {
		mkdir( $plugin_dir, 0777, true );
	}
	file_put_contents( $plugin_file, "<?php\n/**\n * Plugin Name: BW Test Auto Update\n * Version: 1.0.0\n * Description: Test fixture only.\n */\n" );
}

if ( 'remove' === $command && is_file( $plugin_file ) ) {
	unlink( $plugin_file );
	rmdir( $plugin_dir );
}

require $wp_load;

if ( 'disable' === $command ) {
	update_site_option( 'auto_update_plugins', array_values( array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( $plugin_key ) ) ) );
}

if ( 'remove' === $command ) {
	update_site_option( 'auto_update_plugins', array_values( array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( $plugin_key ) ) ) );
	update_site_option( 'blueworx_auto_update_seen_plugins', array_values( array_diff( (array) get_site_option( 'blueworx_auto_update_seen_plugins', array() ), array( $plugin_key ) ) ) );
}

echo wp_json_encode(
	array(
		'plugins' => array_values( (array) get_site_option( 'auto_update_plugins', array() ) ),
		'themes'  => array_values( (array) get_site_option( 'auto_update_themes', array() ) ),
	)
) . "\n";
