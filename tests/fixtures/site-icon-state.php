<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Sets the two things the site icon depends on: the icon under Settings >
 * General, and the design's small mark.
 *
 * Usage: php site-icon-state.php /absolute/path/to/wp-load.php <command> [id]
 *
 *   icon <id>   sets the Site Icon (the `site_icon` option) to an attachment
 *   mark <id>   sets the design's small mark to an attachment
 *   clear       clears both, as on a site that has set neither
 *
 * @package BlueWorxLabsTests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.WP.AlternativeFunctions -- A CLI fixture writing to stderr.
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Reports a bad path on the command line.

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';
$id      = isset( $argv[3] ) ? (int) $argv[3] : 0;

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

// See impostor-support-user.php: without this, Site Protection can wp_die() the
// script the moment WordPress finishes loading.
define( 'WP_CLI', true );
define( 'WP_USE_THEMES', false );
require $wp_load;

$design = get_option( 'blueworx_design', array() );
$design = is_array( $design ) ? $design : array();

if ( 'icon' === $command && $id > 0 ) {
	update_option( 'site_icon', $id );
} elseif ( 'mark' === $command && $id > 0 ) {
	$design['logo_mark'] = $id;
	update_option( 'blueworx_design', $design );
} elseif ( 'clear' === $command ) {
	delete_option( 'site_icon' );
	unset( $design['logo_mark'] );
	update_option( 'blueworx_design', $design );
} else {
	fwrite( STDERR, "Usage: icon <id> | mark <id> | clear\n" );
	exit( 1 );
}

echo 'ok';
