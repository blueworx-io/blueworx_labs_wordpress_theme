<?php
/**
 * Plugin screens get their own Features section in the sidebar.
 *
 * Run with: php tests/php/admin-menu-groups-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function sanitize_key( $key ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $key ) );
}
function blueworx_feature_enabled( $key ) {
	return true;
}

require __DIR__ . '/../../includes/admin-menu-groups.php';

echo "The sections, in order\n";
check( 'Features sits between Content and Site', array_keys( blueworx_get_admin_menu_groups() ), array( 'overview', 'custom', 'content', 'features', 'site' ) );
check( 'it is called Features', blueworx_get_admin_menu_groups()['features'], 'Features' );

echo "\nWhere a menu lands\n";
check( 'Commerce (SureCart)', blueworx_get_default_admin_menu_group( 'sc-dashboard' ), 'features' );
check( 'Forms Builder (SureForms)', blueworx_get_default_admin_menu_group( 'sureforms_menu' ), 'features' );
check( 'SureRank', blueworx_get_default_admin_menu_group( 'surerank' ), 'features' );
check( 'Bookings (LatePoint)', blueworx_get_default_admin_menu_group( 'latepoint' ), 'features' );
check( 'Sports (Clubhouse)', blueworx_get_default_admin_menu_group( 'blueworx-clubhouse-setup' ), 'features' );
check( 'an unknown plugin', blueworx_get_default_admin_menu_group( 'some-plugin' ), 'features' );
check( 'a custom post type stays in Custom Content', blueworx_get_default_admin_menu_group( 'edit.php?post_type=event' ), 'custom' );
check( 'Dashboard stays in Overview', blueworx_get_default_admin_menu_group( 'index.php' ), 'overview' );
check( 'BlueWorx stays in Overview', blueworx_get_default_admin_menu_group( 'blueworx-labs-wordpress' ), 'overview' );
foreach ( array( 'blueworx-mcp', 'blueworx-tracking', 'blueworx-translation', 'blueworx-email-log', 'blueworx-speed-check' ) as $own_page ) {
	check( $own_page . ' has a row of its own, in Overview, not Features', blueworx_get_default_admin_menu_group( $own_page ), 'overview' );
}
check( 'Support access is in Site, not Overview', blueworx_get_default_admin_menu_group( 'blueworx-support' ), 'site' );
check( 'Support access comes directly after Users in Site', array_slice( array_keys( blueworx_get_admin_menu_group_rules() ), array_search( 'users.php', array_keys( blueworx_get_admin_menu_group_rules() ), true ) + 1, 1 ), array( 'blueworx-support' ) );
check( 'Pages stay in Content', blueworx_get_default_admin_menu_group( 'edit.php?post_type=page' ), 'content' );
check( 'Settings stay in Site', blueworx_get_default_admin_menu_group( 'options-general.php' ), 'site' );
check( "core's hidden Links menu is Content, so it never takes the Features heading", blueworx_get_default_admin_menu_group( 'edit-tags.php?taxonomy=link_category' ), 'content' );
check( 'Profile (non-admins) is Site, not a feature', blueworx_get_default_admin_menu_group( 'profile.php' ), 'site' );

echo "\nMoving a saved arrangement across\n";
$saved = array(
	'index.php'                => 'overview',
	'sc-dashboard'             => 'custom',
	'latepoint'                => 'overview',
	'surerank'                 => 'site',
	'edit.php?post_type=event' => 'custom',
	'edit.php'                 => 'content',
);
$moved = blueworx_admin_menu_groups_move_plugins_to_features( $saved );
check( 'a plugin left in Custom Content moves to Features', $moved['sc-dashboard'], 'features' );
check( 'a plugin left in Overview moves to Features', $moved['latepoint'], 'features' );
check( 'a plugin someone put in Site stays there', $moved['surerank'], 'site' );
check( 'a custom post type stays put', $moved['edit.php?post_type=event'], 'custom' );
check( 'core menus stay put', $moved['index.php'] . ',' . $moved['edit.php'], 'overview,content' );
check( 'nothing saved, nothing to move', blueworx_admin_menu_groups_move_plugins_to_features( array() ), array() );

echo "\nMoving Support access into Site on a site that saved its menu\n";
$saved_groups = array(
	'blueworx-support' => 'overview',
	'index.php'        => 'overview',
);
$moved_groups = array(
	'blueworx-support' => 'site',
	'index.php'        => 'overview',
);
check( 'saved in Overview, its old default, it moves to Site', blueworx_admin_menu_groups_move_support_to_site( $saved_groups ), $moved_groups );
check( 'put somewhere else on purpose, it stays', blueworx_admin_menu_groups_move_support_to_site( array( 'blueworx-support' => 'content' ) ), array( 'blueworx-support' => 'content' ) );
check( 'not saved at all, nothing changes', blueworx_admin_menu_groups_move_support_to_site( array( 'index.php' => 'overview' ) ), array( 'index.php' => 'overview' ) );
check(
	'in a saved order it goes directly after Users',
	blueworx_admin_menu_order_place_support( array( 'index.php', 'blueworx-support', 'themes.php', 'users.php', 'tools.php' ) ),
	array( 'index.php', 'themes.php', 'users.php', 'blueworx-support', 'tools.php' )
);
check( 'an order without Users is left alone', blueworx_admin_menu_order_place_support( array( 'blueworx-support', 'tools.php' ) ), array( 'blueworx-support', 'tools.php' ) );

finish();
