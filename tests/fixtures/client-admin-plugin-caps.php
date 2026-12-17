<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Gives the Administrator role the kind of capabilities SureCart, SureForms,
 * SureRank and Spectra add to it (and one that is not theirs), then lets the
 * Client Admin role pick them up the way it does on a real site, so the test can
 * check which of them a Client Admin ends up with. "remove" undoes it.
 *
 * Usage: php client-admin-plugin-caps.php /absolute/path/to/wp-load.php add|remove
 *
 * @package BlueWorxLabsTests
 */

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

define( 'WP_CLI', true );
define( 'WP_USE_THEMES', false );
require $wp_load;

$caps = array(
	'edit_sc_bwtest_products',
	'read_sc_bwtest_orders',
	'bwtest_surerank_settings',
	'bwtest_sureforms_entries',
	'bwtest_spectra_popups',
	'bwtest_not_theirs',
);

$admin = get_role( 'administrator' );

foreach ( $caps as $cap ) {
	if ( 'add' === $command ) {
		$admin->add_cap( $cap );
	} else {
		$admin->remove_cap( $cap );
	}
}

// The role catches up the next time the site loads; do it now, as that would.
delete_option( 'blueworx_client_admin_caps_hash' );
blueworx_client_admin_sync_role();

echo $command . "\n";
