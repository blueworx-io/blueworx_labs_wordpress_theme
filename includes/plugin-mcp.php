<?php
/**
 * Switches on the approved plugins' abilities, for administrators only.
 *
 * AI agents reach the site through the theme's own Claude connection
 * (includes/mcp/), which can run the plugins' abilities (the WordPress
 * Abilities API). Several approved plugins keep those abilities behind
 * switches that are off by default or easy to switch off. This keeps them on,
 * so an agent can work in every part of the site:
 *
 * - SureCart:   abilities, edit and delete abilities (WordPress options).
 * - SureForms:  abilities, edit and delete abilities (WordPress options).
 * - SureRank:   abilities (the plugin's filter).
 * - SureCookie: abilities (the plugin's filter).
 * - LatePoint:  abilities, edit and delete abilities (LatePoint's own
 *               settings table, written once when found off).
 *
 * The plugins' own MCP servers (SureForms, SureRank, LatePoint) are NOT
 * switched on: the theme's Claude connection is the only way in, and the MCP
 * Adapter plugin that would serve them is not approved.
 *
 * Breeze and Object Cache Pro have no MCP settings. Spectra's AI > MCP Server
 * screen is not in any version on WordPress.org, so it cannot be switched here
 * yet.
 *
 * Administrators only: every one of these plugins' abilities also requires
 * manage_options, on top of whatever the plugin itself checks.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin switches kept as WordPress options.
 *
 * @return array Option names.
 */
function blueworx_plugin_mcp_option_switches() {
	return array(
		'surecart_mcp_abilities_enabled',
		'surecart_mcp_edit_abilities_enabled',
		'surecart_mcp_delete_abilities_enabled',
		'srfm_abilities_api',
		'srfm_abilities_api_edit',
		'srfm_abilities_api_delete',
	);
}

/**
 * Plugin switches the plugins ask through a filter.
 *
 * @return array Filter names.
 */
function blueworx_plugin_mcp_filter_switches() {
	return array(
		'surerank_abilities_api_enabled',
		'surecookie_abilities_api_enabled',
	);
}

/**
 * LatePoint's switches, kept in its own settings table.
 *
 * @return array Setting names.
 */
function blueworx_plugin_mcp_latepoint_settings() {
	return array( 'latepoint_abilities_api', 'latepoint_abilities_api_edit', 'latepoint_abilities_api_delete' );
}

/**
 * SureForms' grouped copy of its switches, which its settings screen reads.
 *
 * @param mixed $value Saved srfm_mcp_settings_options.
 * @return array The same, with the three abilities switches on.
 */
function blueworx_plugin_mcp_sureforms_grouped( $value ) {
	$value = is_array( $value ) ? $value : array();

	foreach ( array( 'srfm_abilities_api', 'srfm_abilities_api_edit', 'srfm_abilities_api_delete' ) as $key ) {
		$value[ $key ] = true;
	}

	return $value;
}

/**
 * Whether an ability belongs to one of the approved plugins.
 *
 * @param string $name Ability name, "namespace/ability".
 * @return bool True for an approved plugin's ability.
 */
function blueworx_is_plugin_ability( $name ) {
	$namespace = strtok( (string) $name, '/' );

	return in_array( $namespace, array( 'surecart', 'sureforms', 'surerank', 'surecookie', 'latepoint', 'spectra', 'spectra-blocks', 'spectra-pro', 'spectra-blocks-pro', 'uagb' ), true );
}

/**
 * Fences an approved plugin's ability to administrators.
 *
 * The plugin's own check still runs after this one, so an ability a plugin
 * holds back from everyone stays held back.
 *
 * @param array  $args Ability arguments.
 * @param string $name Ability name.
 * @return array Ability arguments.
 */
function blueworx_admin_only_plugin_ability_args( $args, $name ) {
	if ( ! is_array( $args ) || ! blueworx_is_plugin_ability( $name ) ) {
		return $args;
	}

	$own = isset( $args['permission_callback'] ) ? $args['permission_callback'] : null;

	$args['permission_callback'] = static function ( ...$input ) use ( $own ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return is_callable( $own ) ? call_user_func_array( $own, $input ) : true;
	};

	return $args;
}

/**
 * Turns LatePoint's switches on where they are off.
 *
 * LatePoint reads its settings from its own table with no filter, so the only
 * way to switch them is to save them, as its settings screen does. Only from an
 * administrator's dashboard visit, and only when one is found off, so it is a
 * read on every other request.
 *
 * @return void
 */
function blueworx_switch_on_latepoint_mcp() {
	if ( ! class_exists( 'OsSettingsHelper' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$on = defined( 'LATEPOINT_VALUE_ON' ) ? LATEPOINT_VALUE_ON : 'on';

	foreach ( blueworx_plugin_mcp_latepoint_settings() as $setting ) {
		if ( ! OsSettingsHelper::is_on( $setting ) ) {
			OsSettingsHelper::save_setting_by_name( $setting, $on );
		}
	}
}

/**
 * Marks a site that ran theme 2.38 or 2.39 for the LatePoint clean-up.
 *
 * Only those sites had the LatePoint server switched on by the theme (the
 * database version was 17 while they ran). A site that installs this theme
 * fresh, or arrives from before 2.38, may have switched the server on itself
 * for its own clients, so it is left alone.
 *
 * @param int $stored_version The database version before this update.
 * @return void
 */
function blueworx_migrate_latepoint_server_cleanup( $stored_version ) {
	if ( 17 === (int) $stored_version ) {
		update_option( 'blueworx_plugin_mcp_latepoint_server_off', 'pending', false );
	}
}

/**
 * Turns off the LatePoint MCP server that theme 2.38 and 2.39 switched on.
 *
 * Those versions saved latepoint_mcp_server as on, in LatePoint's own table,
 * and removing the switch-on would leave it on. Claude reaches the site only
 * through the theme's own connection, so on a marked site it is turned off.
 * Runs on an administrator's dashboard visit whether or not "AI access to
 * plugins" is on, and is done only once LatePoint confirms the setting is off:
 * until then the next visit tries again.
 *
 * @return void
 */
function blueworx_switch_off_latepoint_server() {
	if ( 'pending' !== get_option( 'blueworx_plugin_mcp_latepoint_server_off' ) || ! class_exists( 'OsSettingsHelper' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( OsSettingsHelper::is_on( 'latepoint_mcp_server' ) ) {
		OsSettingsHelper::save_setting_by_name( 'latepoint_mcp_server', defined( 'LATEPOINT_VALUE_OFF' ) ? LATEPOINT_VALUE_OFF : 'off' );
	}

	if ( ! OsSettingsHelper::is_on( 'latepoint_mcp_server' ) ) {
		update_option( 'blueworx_plugin_mcp_latepoint_server_off', 'done', false );
	}
}

/**
 * Registers the switches.
 *
 * @return void
 */
function blueworx_register_plugin_mcp_switches() {
	foreach ( blueworx_plugin_mcp_option_switches() as $option ) {
		add_filter( 'pre_option_' . $option, '__return_true', 999 );
	}

	foreach ( blueworx_plugin_mcp_filter_switches() as $filter ) {
		add_filter( $filter, '__return_true', 999 );
	}

	add_filter( 'option_srfm_mcp_settings_options', 'blueworx_plugin_mcp_sureforms_grouped', 999 );
	add_filter( 'default_option_srfm_mcp_settings_options', 'blueworx_plugin_mcp_sureforms_grouped', 999 );
	add_filter( 'wp_register_ability_args', 'blueworx_admin_only_plugin_ability_args', 999, 2 );
	add_action( 'admin_init', 'blueworx_switch_on_latepoint_mcp' );
}

// Not part of the switch: a site that turned "AI access to plugins" off still
// needs the server the theme once switched on turned off.
add_action( 'admin_init', 'blueworx_switch_off_latepoint_server' );

if ( blueworx_feature_enabled( 'plugin_mcp' ) ) {
	blueworx_register_plugin_mcp_switches();
}
