<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Sets which list the Plugin check sees, through the mu-plugin that
 * tests/global-setup.js writes. The harness has no real plugins, so this also
 * drops one inactive stand-in plugin to have something to list.
 *
 * Usage: php plugin-check.php /absolute/path/to/wp-load.php <mode>
 *
 *   none    Nothing is approved, so every installed plugin is flagged.
 *   all     Every installed plugin is approved.
 *   prefix  Nothing is named, but a prefix approves the bw-test- stand-ins.
 *   missing Everything installed is approved, plus two approved plugins that
 *           are not installed (see tests/global-setup.js).
 *   baseline Nothing but what the theme always lists: SureRank, SureForms Pro and Forge.
 *   hello   Puts WordPress's bundled Hello Dolly back, switched off, and clears
 *           the daily wait so the next admin screen removes it.
 *   off     Removes the stand-ins and the mode, back to everything approved.
 *
 * @package BlueWorxLabsTests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.WP.AlternativeFunctions -- A CLI fixture writing its own files and stderr.
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Reports a bad path on the command line.

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$mode    = isset( $argv[2] ) ? $argv[2] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

if ( ! in_array( $mode, array( 'none', 'all', 'prefix', 'missing', 'baseline', 'hello', 'off' ), true ) ) {
	fwrite( STDERR, "Mode must be none, all, prefix, missing, baseline, hello or off.\n" );
	exit( 1 );
}

$plugin_dir  = dirname( $wp_load ) . '/wp-content/plugins/bw-test-unapproved';
$plugin_file = $plugin_dir . '/bw-test-unapproved.php';

if ( 'off' === $mode ) {
	if ( is_file( $plugin_file ) ) {
		unlink( $plugin_file );
		rmdir( $plugin_dir );
	}
} elseif ( ! is_file( $plugin_file ) ) {
	if ( ! is_dir( $plugin_dir ) ) {
		mkdir( $plugin_dir, 0777, true );
	}
	file_put_contents( $plugin_file, "<?php\n/**\n * Plugin Name: BW Test Unapproved\n * Version: 1.2.3\n * Description: Test fixture only.\n */\n" );
}

require $wp_load;

if ( in_array( $mode, array( 'off', 'hello' ), true ) ) {
	delete_option( 'bw_test_approved_mode' );
} else {
	update_option( 'bw_test_approved_mode', $mode );
}

// The plugin the install test puts in place, switched off and deleted again.
$installed_dir = WP_PLUGIN_DIR . '/bw-test-installable';
if ( in_array( $mode, array( 'off', 'missing' ), true ) && is_dir( $installed_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	deactivate_plugins( 'bw-test-installable/bw-test-installable.php', true );
	unlink( $installed_dir . '/bw-test-installable.php' );
	rmdir( $installed_dir );
}

if ( 'hello' === $mode ) {
	file_put_contents( WP_PLUGIN_DIR . '/hello.php', "<?php\n/**\n * Plugin Name: Hello Dolly\n * Version: 1.7.2\n */\n" );
	delete_site_transient( 'blueworx_hello_dolly_checked' );
}

echo wp_json_encode( array( 'mode' => $mode ) ) . "\n";
