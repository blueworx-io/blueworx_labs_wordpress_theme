<?php
/**
 * Switches on the approved plugins' own MCP settings, for administrators only.
 *
 * AI agents reach the site through MCP, never the browser. Several approved
 * plugins ship their own abilities (the WordPress Abilities API) and MCP server,
 * each behind switches that are off by default or easy to switch off. This keeps
 * them on, so an agent can work in every part of the site:
 *
 * - SureCart:   abilities, edit and delete abilities (WordPress options).
 * - SureForms:  abilities, edit, delete and its MCP server (WordPress options).
 * - SureRank:   abilities and MCP server (the plugin's filters).
 * - SureCookie: abilities (the plugin's filter).
 * - LatePoint:  abilities, edit, delete and its MCP server (LatePoint's own
 *               settings table, written once when found off).
 *
 * Breeze and Object Cache Pro have no MCP settings. Spectra's AI > MCP Server
 * screen is not in any version on WordPress.org, so it cannot be switched here
 * yet.
 *
 * Administrators only: every one of these plugins' abilities also requires
 * manage_options, on top of whatever the plugin itself checks.
 *
 * The theme's own Connect Claude server is separate (includes/mcp/).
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
		'srfm_mcp_server',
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
		'surerank_mcp_server_enabled',
		'surecookie_abilities_api_enabled',
	);
}

/**
 * LatePoint's switches, kept in its own settings table.
 *
 * @return array Setting names.
 */
function blueworx_plugin_mcp_latepoint_settings() {
	return array( 'latepoint_abilities_api', 'latepoint_abilities_api_edit', 'latepoint_abilities_api_delete', 'latepoint_mcp_server' );
}

/**
 * SureForms' grouped copy of its switches, which its settings screen reads.
 *
 * @param mixed $value Saved srfm_mcp_settings_options.
 * @return array The same, with all four switches on.
 */
function blueworx_plugin_mcp_sureforms_grouped( $value ) {
	$value = is_array( $value ) ? $value : array();

	foreach ( array( 'srfm_abilities_api', 'srfm_abilities_api_edit', 'srfm_abilities_api_delete', 'srfm_mcp_server' ) as $key ) {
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

if ( blueworx_feature_enabled( 'plugin_mcp' ) ) {
	blueworx_register_plugin_mcp_switches();
}
