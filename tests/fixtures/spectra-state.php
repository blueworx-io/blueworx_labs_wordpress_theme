<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Turns Spectra Blocks on and off on the test site, and changes the site's
 * main colour the way the Design screen saves it, so the Spectra specs can
 * prove a block follows the Design screen.
 *
 * Usage: php spectra-state.php /absolute/path/to/wp-load.php <command> [value]
 *
 * Commands:
 *   activate      activates Spectra Blocks (must already be in plugins/)
 *   deactivate    deactivates it
 *   main <hex>    sets the main colour
 *   main-reset    puts the main colour back to its default
 *   font-pick     stores a font choice in Spectra's own settings, as if an
 *                 editor had picked one before the theme took over
 *
 * @package BlueWorxLabsTests
 */

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';
$value   = isset( $argv[3] ) ? $argv[3] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

define( 'WP_USE_THEMES', false );
require $wp_load;
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$plugin = 'spectra-blocks/spectra-blocks.php';

switch ( $command ) {
	case 'activate':
		$result = activate_plugin( $plugin );
		echo is_wp_error( $result ) ? 'error: ' . $result->get_error_message() : 'active', "\n";
		break;
	case 'deactivate':
		deactivate_plugins( $plugin );
		echo "off\n";
		break;
	case 'main':
		$design            = (array) get_option( 'blueworx_design', array() );
		$design['primary'] = $value;
		update_option( 'blueworx_design', $design );
		echo "main set\n";
		break;
	case 'main-reset':
		$design = (array) get_option( 'blueworx_design', array() );
		unset( $design['primary'] );
		update_option( 'blueworx_design', $design );
		echo "main reset\n";
		break;
	case 'font-pick':
		// Written straight to the table: the theme holds the setting off when read.
		global $wpdb;
		$wpdb->replace( $wpdb->options, array( 'option_name' => 'spectra_blocks_load_select_font_globally', 'option_value' => 'enabled', 'autoload' => 'yes' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		echo "picked\n";
		break;
	default:
		fwrite( STDERR, "Unknown command.\n" );
		exit( 1 );
}
