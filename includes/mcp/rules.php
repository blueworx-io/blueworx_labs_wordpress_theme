<?php
/**
 * BlueWorx: Connect Claude — the development rules.
 *
 * Anyone who connects an AI client to a site through this theme is held to
 * BlueWorx's development rules: the page building order, the page lock, approved
 * plugins, forms in SureForms and the site CSS rules. They live in one file,
 * rules.md beside this one, taken from the Foundation's rules, so they update with
 * each release of the theme. They reach the client two ways: as the server's
 * instructions when it connects, and in full as an MCP resource it can read at
 * any time. The descriptions of the tools that edit pages and content point to them.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address of the rules resource.
 *
 * @return string URI.
 */
function blueworx_mcp_rules_uri() {
	return 'blueworx://rules/development';
}

/**
 * Where the rules file is. A filter lets a test point it elsewhere.
 *
 * @return string Path.
 */
function blueworx_mcp_rules_file() {
	return (string) apply_filters( 'blueworx_mcp_rules_file', __DIR__ . '/rules.md' );
}

/**
 * Describes the plugins this site approves, for the rules.
 *
 * Taken from the same list the Plugin check screen uses, so the rules follow it
 * (including a site's own filters) rather than a copy that goes stale.
 *
 * @return string Plain words.
 */
function blueworx_mcp_rules_approved_plugins() {
	$fallback = 'the plugins on the Plugin check screen of this site (BlueWorx\'s own plugins and the plugins BlueWorx has approved)';

	if ( ! function_exists( 'blueworx_plugin_check_list' ) ) {
		return $fallback;
	}

	$list = blueworx_plugin_check_list();

	if ( empty( $list['plugins'] ) || ! is_array( $list['plugins'] ) ) {
		return $fallback;
	}

	$names = array();

	foreach ( $list['plugins'] as $slug => $entry ) {
		$names[] = is_array( $entry ) && ! empty( $entry['name'] ) ? (string) $entry['name'] : (string) $slug;
	}

	$text = implode( ', ', $names );

	foreach ( isset( $list['rules']['prefixes'] ) ? (array) $list['rules']['prefixes'] : array() as $prefix ) {
		$text .= ', and any plugin whose folder name starts with "' . $prefix . '"';
	}

	$blocked = isset( $list['rules']['blocked'] ) ? array_filter( array_map( 'strval', (array) $list['rules']['blocked'] ) ) : array();

	if ( ! empty( $blocked ) ) {
		$text .= ' (except these, which are never approved: ' . implode( ', ', $blocked ) . ')';
	}

	return $text;
}

/**
 * Reads the rules file as it is, before the site's plugin list is put in.
 *
 * @return string The rules, as Markdown. Never empty: if the file cannot be read,
 *                a short notice says the rules could not be loaded.
 */
function blueworx_mcp_rules_raw() {
	$file  = blueworx_mcp_rules_file();
	$rules = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file inside the theme.

	if ( ! is_string( $rules ) || '' === trim( $rules ) ) {
		return 'BlueWorx development rules could not be loaded from this site. Do not build or change pages until an administrator has checked the BlueWorx Enhance theme.';
	}

	return trim( str_replace( "\r\n", "\n", $rules ) );
}

/**
 * The whole rules, with this site's approved plugins in them.
 *
 * @return string The rules, as Markdown.
 */
function blueworx_mcp_rules_text() {
	$rules = blueworx_mcp_rules_raw();

	// The list can mean a download from GitHub when it has gone stale, so it is
	// only asked for when the rules are read in full, never when a client connects.
	if ( false === strpos( $rules, '{{APPROVED_PLUGINS}}' ) ) {
		return $rules;
	}

	return str_replace( '{{APPROVED_PLUGINS}}', blueworx_mcp_rules_approved_plugins(), $rules );
}

/**
 * The short version of the rules, for the server's instructions.
 *
 * Some clients shorten long instructions, so the short version goes first and
 * the tool guidance follows it; the whole rules are in the resource.
 *
 * @return string The "In short" part of the rules, with a pointer to the rest.
 */
function blueworx_mcp_rules_summary() {
	$rules = blueworx_mcp_rules_raw();

	if ( 1 !== preg_match( '/^## In short\n(.*?)(?=^## )/ms', $rules, $found ) ) {
		// No summary to be found: send the whole of it rather than nothing.
		return $rules;
	}

	return 'BlueWorx development rules, which apply to everyone who connects to this site:' . "\n" . trim( $found[1] ) . "\n" . 'Read the full rules (page building order, page lock, approved plugins, forms, site CSS) in the resource ' . blueworx_mcp_rules_uri() . ' before building or changing pages.';
}

/**
 * The sentence that tool descriptions end with.
 *
 * @return string Sentence.
 */
function blueworx_mcp_rules_pointer() {
	return ' Follow BlueWorx\'s development rules (page building order, the page lock, approved plugins, SureForms for forms, site CSS rules): they are in the server instructions and the resource ' . blueworx_mcp_rules_uri() . '.';
}

/**
 * The resources this server offers, for resources/list.
 *
 * @return array Resource definitions.
 */
function blueworx_mcp_resource_definitions() {
	return array(
		array(
			'uri'         => blueworx_mcp_rules_uri(),
			'name'        => 'blueworx-development-rules',
			'title'       => 'BlueWorx development rules',
			'description' => 'The rules everyone building or editing this site must follow: page building order, the page lock, approved plugins, forms use SureForms, and the site CSS rules.',
			'mimeType'    => 'text/markdown',
		),
	);
}

/**
 * Reads one resource, for resources/read.
 *
 * @param string $uri Address of the resource.
 * @return array|null The result, or null for an address this server does not have.
 */
function blueworx_mcp_resource_read( $uri ) {
	if ( blueworx_mcp_rules_uri() !== $uri ) {
		return null;
	}

	return array(
		'contents' => array(
			array(
				'uri'      => $uri,
				'mimeType' => 'text/markdown',
				'text'     => blueworx_mcp_rules_text(),
			),
		),
	);
}
