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
 * Reads the rules from the theme.
 *
 * @return string The rules, as Markdown. Never empty: if the file cannot be read,
 *                a short notice says the rules could not be loaded.
 */
function blueworx_mcp_rules_text() {
	$file  = __DIR__ . '/rules.md';
	$rules = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file inside the theme.

	if ( ! is_string( $rules ) || '' === trim( $rules ) ) {
		return 'BlueWorx development rules could not be loaded from this site. Do not build or change pages until an administrator has checked the BlueWorx Enhance theme.';
	}

	return trim( str_replace( "\r\n", "\n", $rules ) );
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
