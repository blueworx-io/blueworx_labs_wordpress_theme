<?php
/**
 * The renaming rules for roles, and that plugins are never renamed.
 *
 * All of this is text in, text out, so it is checked here rather than by driving
 * a browser. What only a running site can show is that the new names reach the
 * screens, and tests/display-names.spec.js covers that.
 *
 * Run with: php tests/php/display-names-test.php
 *
 * @package BlueWorxLabs
 */

// The shared WordPress stand-ins. Kept apart from the docblock above, which
// phpcs otherwise reads as this statement's rather than the file's.
require __DIR__ . '/stubs.php';

// This script stands in for WordPress rather than being loaded into it, so its
// stubs have to carry core's names.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Same: the hook arguments are part of the signature.

function blueworx_feature_enabled( $key ) {
	return true;
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
// phpcs:enable Squiz.Commenting.FunctionComment.Missing

require __DIR__ . '/../../includes/display-names.php';

/**
 * What one role name comes out as.
 *
 * @param string $name Role name as registered.
 * @return string Name to display.
 */
function blueworx_role_shown_as( $name ) {
	return blueworx_rename_role_name( $name, $name, 'User role' );
}

echo "Roles say where they belong, then what they do\n";

check( 'Editor becomes Site: Editor', blueworx_role_shown_as( 'Editor' ), 'Site: Editor' );
check( 'Author becomes Site: Author', blueworx_role_shown_as( 'Author' ), 'Site: Author' );
check( 'Contributor becomes Site: Contributor', blueworx_role_shown_as( 'Contributor' ), 'Site: Contributor' );
check( 'Subscriber becomes Site: Basic User', blueworx_role_shown_as( 'Subscriber' ), 'Site: Basic User' );
check( 'SureCart Shop Manager becomes SureCart: Manager', blueworx_role_shown_as( 'SureCart Shop Manager' ), 'SureCart: Manager' );
check( 'SureCart Accountant becomes SureCart: Accountant', blueworx_role_shown_as( 'SureCart Accountant' ), 'SureCart: Accountant' );
check( 'LatePoint Agent becomes LatePoint: Agent', blueworx_role_shown_as( 'LatePoint Agent' ), 'LatePoint: Agent' );

// The two editors are the whole reason the names carry where they belong, so
// they must not come out the same.
check( 'and the shop editor is not the site editor', blueworx_role_shown_as( 'SureCart Shop Worker' ), 'SureCart: Editor' );
check( 'SureCart Customer becomes SureCart: Customer', blueworx_role_shown_as( 'SureCart Customer' ), 'SureCart: Customer' );

echo "\nNo role uses a dropped plugin rename\n";
foreach ( blueworx_role_display_names() as $old => $new ) {
	check( "$old does not read Commerce, Bookings, Forms Builder or Dashboards", (bool) preg_match( '/^(Commerce|Bookings|Forms Builder|Dashboards)\b/', $new ), false );
}

echo "\nAnd the one that runs everything is left alone\n";

check( 'Administrator is unchanged', blueworx_role_shown_as( 'Administrator' ), 'Administrator' );

check( 'and so is text that only looks like a role', blueworx_rename_role_name( 'Subscriber', 'Subscriber', 'Post status' ), 'Subscriber' );

echo "\nPlugins keep their own names\n";

// Renaming plugins was dropped: nothing here may touch a plugin's name.
check( 'there is no plugin name map', function_exists( 'blueworx_plugin_display_names' ), false );
check( 'nor a Plugins screen rename', function_exists( 'blueworx_rename_plugins_list' ), false );
check( 'nor a sidebar rename', function_exists( 'blueworx_rename_admin_menu' ), false );
check( 'nor a heading rename', function_exists( 'blueworx_rename_screen_headings' ), false );
check( 'and a plugin name is not a role name', blueworx_rename_role_name( 'SureCart', 'SureCart', 'User role' ), 'SureCart' );

finish();
