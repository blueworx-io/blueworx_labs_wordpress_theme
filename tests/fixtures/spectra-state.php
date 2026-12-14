<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Turns Spectra Blocks on and off on the test site, and changes the site's
 * main colour the way the Design screen saves it, so the Spectra specs can
 * prove a block follows the Design screen. `read` and `restore` put a reused
 * test site back exactly as it was.
 *
 * Usage: php spectra-state.php /absolute/path/to/wp-load.php <command> [value]
 *
 * Commands:
 *   read          prints the state to put back, as JSON: whether Spectra is
 *                 active, the site's design choices, and Spectra's own stored
 *                 font and Style Guide settings
 *   restore <json> puts that state back
 *   activate      activates Spectra Blocks (must already be in plugins/)
 *   main <hex>    sets the main colour
 *   font-pick     stores a font choice in Spectra's own settings, as if an
 *                 editor had picked one before the theme took over
 *   guide-save    stores a Style Guide that repaints the main colour, as a
 *                 site would have from before the theme took over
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

/**
 * The options this fixture touches, read from the table so the theme's own
 * overrides do not hide what is stored.
 *
 * @return string[] Option names.
 */
function spectra_state_options() {
	return array( 'blueworx_design', 'spectra_blocks_load_select_font_globally', 'spectra_blocks_pro_style_guide', 'spectra_blocks_pro_gs_user_css' );
}

/**
 * Writes an option straight to the table.
 *
 * @param string $name  Option name.
 * @param string $value Stored (serialised) value.
 * @return void
 */
function spectra_state_write( $name, $value ) {
	global $wpdb;

	$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->options,
		array(
			'option_name'  => $name,
			'option_value' => $value,
			'autoload'     => 'yes',
		)
	);
}

switch ( $command ) {
	case 'read':
		global $wpdb;
		$stored = array();

		foreach ( spectra_state_options() as $name ) {
			$row             = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$stored[ $name ] = null === $row ? null : $row;
		}

		echo wp_json_encode(
			array(
				'active'  => is_plugin_active( $plugin ),
				'options' => $stored,
			)
		), "\n";
		break;
	case 'restore':
		global $wpdb;
		$state = json_decode( $value, true );

		foreach ( (array) $state['options'] as $name => $stored ) {
			if ( null === $stored ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} else {
				spectra_state_write( $name, $stored );
			}
		}

		wp_cache_flush();

		if ( empty( $state['active'] ) ) {
			deactivate_plugins( $plugin );
		}

		echo "restored\n";
		break;
	case 'activate':
		$result = activate_plugin( $plugin );
		echo is_wp_error( $result ) ? 'error: ' . $result->get_error_message() : 'active', "\n";
		break;
	case 'main':
		$design            = (array) get_option( 'blueworx_design', array() );
		$design['primary'] = $value;
		update_option( 'blueworx_design', $design );
		echo "main set\n";
		break;
	case 'font-pick':
		// Written straight to the table: the theme holds the setting off when read.
		spectra_state_write( 'spectra_blocks_load_select_font_globally', 'enabled' );
		echo "picked\n";
		break;
	case 'guide-save':
		// The nine colours Spectra's Style Guide holds; the main one is the point.
		spectra_state_write(
			'spectra_blocks_pro_style_guide',
			serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				array(
					'version' => 2,
					'colors'  => array( 'primary' => $value ),
				)
			)
		);
		wp_cache_flush();
		echo "guide saved\n";
		break;
	default:
		fwrite( STDERR, "Unknown command.\n" );
		exit( 1 );
}
