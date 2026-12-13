<?php
/**
 * The approved plugins' abilities switches are on, their own MCP servers are not, and only administrators get through.
 *
 * Run with: php tests/php/plugin-mcp-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

function blueworx_feature_enabled( $key ) {
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
$GLOBALS['is_admin'] = false;

/**
 * A stand-in for LatePoint's settings helper.
 */
class OsSettingsHelper {
	/**
	 * Whether a setting is on.
	 *
	 * @param string $name Setting.
	 * @return bool
	 */
	public static function is_on( $name ) {
		return 'on' === ( $GLOBALS['latepoint'][ $name ] ?? '' );
	}

	/**
	 * Saves a setting.
	 *
	 * @param string $name  Setting.
	 * @param string $value Value.
	 * @return void
	 */
	public static function save_setting_by_name( $name, $value ) {
		if ( empty( $GLOBALS['latepoint_fail'] ) ) {
			$GLOBALS['latepoint'][ $name ] = $value;
		}
	}
}
function current_user_can( $cap ) {
	return $GLOBALS['is_admin'] && 'manage_options' === $cap;
}

require __DIR__ . '/../../includes/plugin-mcp.php';

echo "Switches kept in WordPress options\n";
$options = blueworx_plugin_mcp_option_switches();
check( 'SureCart abilities', in_array( 'surecart_mcp_abilities_enabled', $options, true ), true );
check( 'SureCart edit abilities', in_array( 'surecart_mcp_edit_abilities_enabled', $options, true ), true );
check( 'SureForms abilities', in_array( 'srfm_abilities_api', $options, true ), true );
check( 'SureForms edit abilities', in_array( 'srfm_abilities_api_edit', $options, true ), true );
check( 'SureForms delete abilities', in_array( 'srfm_abilities_api_delete', $options, true ), true );
check( 'SureForms MCP server is not switched on', in_array( 'srfm_mcp_server', $options, true ), false );

echo "\nSwitches the plugins ask through a filter\n";
$filters = blueworx_plugin_mcp_filter_switches();
check( 'SureRank abilities', in_array( 'surerank_abilities_api_enabled', $filters, true ), true );
check( 'SureRank MCP server is not switched on', in_array( 'surerank_mcp_server_enabled', $filters, true ), false );
check( 'SureCookie abilities', in_array( 'surecookie_abilities_api_enabled', $filters, true ), true );

echo "\nLatePoint keeps its own settings table\n";
check(
	'abilities, edit and delete, and not the MCP server',
	blueworx_plugin_mcp_latepoint_settings(),
	array( 'latepoint_abilities_api', 'latepoint_abilities_api_edit', 'latepoint_abilities_api_delete' )
);

echo "\nSureForms' settings screen shows them on too\n";
$grouped = blueworx_plugin_mcp_sureforms_grouped(
	array(
		'srfm_abilities_api' => false,
		'other'              => 'x',
	)
);
check( 'all three on', $grouped['srfm_abilities_api'] && $grouped['srfm_abilities_api_edit'] && $grouped['srfm_abilities_api_delete'], true );
check( 'the MCP server is left as it was', array_key_exists( 'srfm_mcp_server', $grouped ), false );
check( 'anything else kept', $grouped['other'], 'x' );
check( 'nothing saved yet', blueworx_plugin_mcp_sureforms_grouped( false )['srfm_abilities_api_delete'], true );

echo "\nWhose abilities are fenced to administrators\n";
check( 'SureCart', blueworx_is_plugin_ability( 'surecart/create-product' ), true );
check( 'SureForms', blueworx_is_plugin_ability( 'sureforms/create-form' ), true );
check( 'SureRank', blueworx_is_plugin_ability( 'surerank/get-robots-txt' ), true );
check( 'SureCookie', blueworx_is_plugin_ability( 'surecookie/site-health' ), true );
check( 'LatePoint', blueworx_is_plugin_ability( 'latepoint/list-bookings' ), true );
check( 'Spectra Blocks', blueworx_is_plugin_ability( 'spectra-blocks/insert-block' ), true );
check( 'Spectra Blocks Pro', blueworx_is_plugin_ability( 'spectra-pro/get-popups' ), true );
check( 'Spectra Blocks Pro, by its plugin name', blueworx_is_plugin_ability( 'spectra-blocks-pro/get-settings' ), true );
check( 'WordPress core is not ours to fence', blueworx_is_plugin_ability( 'core/get-site-info' ), false );

echo "\nOnly administrators get through\n";
$args                = blueworx_admin_only_plugin_ability_args(
	array(
		'label'               => 'x',
		'permission_callback' => static function () {
			return true;
		},
	),
	'surecart/create-product'
);
$GLOBALS['is_admin'] = false;
check( 'someone else is turned away', call_user_func( $args['permission_callback'] ), false );
$GLOBALS['is_admin'] = true;
check( 'an administrator gets through', call_user_func( $args['permission_callback'] ), true );

$own = blueworx_admin_only_plugin_ability_args(
	array(
		'permission_callback' => static function () {
			return false;
		},
	),
	'surecart/delete-product'
);
check( "the plugin's own check still applies to administrators", call_user_func( $own['permission_callback'] ), false );

$core = array( 'permission_callback' => '__return_true' );
check( 'a core ability is left alone', blueworx_admin_only_plugin_ability_args( $core, 'core/get-site-info' ), $core );


echo "\nLatePoint's server, left on by theme 2.38 and 2.39, is turned off\n";
$GLOBALS['latepoint'] = array(
	'latepoint_mcp_server'    => 'on',
	'latepoint_abilities_api' => 'on',
);
$GLOBALS['options'] = array();

$GLOBALS['is_admin'] = true;

blueworx_migrate_latepoint_server_cleanup( 0 );
check( 'a fresh install is not marked', $GLOBALS['options']['blueworx_plugin_mcp_latepoint_server_off'] ?? null, null );
blueworx_migrate_latepoint_server_cleanup( 14 );
check( 'nor is a site from before 2.38', $GLOBALS['options']['blueworx_plugin_mcp_latepoint_server_off'] ?? null, null );
blueworx_switch_off_latepoint_server();
check( 'so a server the site switched on itself is left on', $GLOBALS['latepoint']['latepoint_mcp_server'], 'on' );

blueworx_migrate_latepoint_server_cleanup( 17 );
check( 'a site that ran 2.38 or 2.39 is marked', $GLOBALS['options']['blueworx_plugin_mcp_latepoint_server_off'], 'pending' );

$GLOBALS['is_admin'] = false;
blueworx_switch_off_latepoint_server();
check( 'not for somebody who is not an administrator', $GLOBALS['latepoint']['latepoint_mcp_server'], 'on' );

$GLOBALS['is_admin']       = true;
$GLOBALS['latepoint_fail'] = true;
blueworx_switch_off_latepoint_server();
check( 'when LatePoint does not save it, it is still pending', $GLOBALS['options']['blueworx_plugin_mcp_latepoint_server_off'], 'pending' );

$GLOBALS['latepoint_fail'] = false;
blueworx_switch_off_latepoint_server();
check( 'the next visit turns it off', $GLOBALS['latepoint']['latepoint_mcp_server'], 'off' );
check( 'and leaves the abilities on', $GLOBALS['latepoint']['latepoint_abilities_api'], 'on' );
check( 'and is then done', $GLOBALS['options']['blueworx_plugin_mcp_latepoint_server_off'], 'done' );

$GLOBALS['latepoint']['latepoint_mcp_server'] = 'on';
blueworx_switch_off_latepoint_server();
check( 'switched on again by hand, it is left alone', $GLOBALS['latepoint']['latepoint_mcp_server'], 'on' );

finish();
