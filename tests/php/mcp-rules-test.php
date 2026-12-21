<?php
/**
 * Connect Claude: BlueWorx's development rules reach every connected client.
 *
 * Checks the rules file holds the rules the Foundation sets, that they come back
 * as the server's instructions and as a readable MCP resource, and that the tools
 * that edit pages and content point to them.
 * tests/mcp-connection.spec.js checks it through a real connection.
 *
 * Run with: php tests/php/mcp-rules-test.php
 *
 * @package BlueWorxLabs
 */

// The shared WordPress stand-ins.
require __DIR__ . '/stubs.php';

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stand-ins.

define( 'EMPTY_TRASH_DAYS', 30 );

function home_url( $path = '' ) {
	return 'https://rules.test' . $path;
}

function get_bloginfo( $show = '' ) {
	return 'Rules Test';
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function a_type( $name, $rest_base, $label ) {
	return (object) array(
		'name'           => $name,
		'rest_base'      => $rest_base,
		'rest_namespace' => 'wp/v2',
		'labels'         => (object) array( 'singular_name' => $label ),
	);
}

function get_post_types( $args = array(), $output = 'names' ) {
	return array( 'page' => a_type( 'page', 'pages', 'Page' ) );
}

function get_taxonomies( $args = array(), $output = 'names' ) {
	return array( 'category' => a_type( 'category', 'categories', 'Category' ) );
}

function blueworx_mcp_resource_metadata_url() {
	return 'https://rules.test/.well-known/oauth-protected-resource';
}

function blueworx_mcp_surecart_active() {
	return false;
}

function blueworx_mcp_forge_active() {
	return false;
}

function blueworx_mcp_forge_tool_definitions() {
	return array();
}

function blueworx_mcp_surecart_tool_definitions() {
	return array();
}

function blueworx_sections() {
	return array( 'hero-home' => array() );
}

/**
 * The site's approved list, as the Plugin check screen builds it.
 *
 * @param bool $force Unused here.
 * @return array
 */
function blueworx_plugin_check_list( $force = false ) {
	++$GLOBALS['list_calls'];

	return array(
		'plugins' => $GLOBALS['approved'],
		'rules'   => array(
			'prefixes' => array( 'blueworx-' ),
			'blocked'  => array( 'blueworx-labs-clubhouse' ),
		),
		'fetched' => 1,
	);
}

$GLOBALS['approved'] = array(
	'sureforms' => array( 'name' => 'SureForms' ),
	'surerank'  => array( 'name' => 'SureRank' ),
);

define( 'BLUEWORX_LABS_VERSION', '9.9.9' );

require dirname( __DIR__, 2 ) . '/includes/mcp/rules.php';
require dirname( __DIR__, 2 ) . '/includes/mcp/server.php';
require dirname( __DIR__, 2 ) . '/includes/mcp/sections.php';
require dirname( __DIR__, 2 ) . '/includes/mcp/site.php';

$uri = blueworx_mcp_rules_uri();

// Connecting must never wait on the plugin list, which can mean a download.
$GLOBALS['list_calls'] = 0;
$short                 = blueworx_mcp_rules_summary();
check( 'the short rules do not ask for the plugin list', $GLOBALS['list_calls'], 0 );
check( 'the short rules keep the first layout of a new page allowed', false !== strpos( $short, 'first layout once' ) && false !== strpos( $short, 'insert_section' ), true );
check( 'and say the lock binds people who are not administrators', false !== strpos( $short, 'not an administrator' ), true );
check( 'the short rules forbid switching plugins off too', false !== strpos( $short, 'switch off' ), true );

$rules = blueworx_mcp_rules_text();
check( 'the full rules do ask for it', $GLOBALS['list_calls'], 1 );

check( 'the rules live in one file in the theme', is_readable( dirname( __DIR__, 2 ) . '/includes/mcp/rules.md' ), true );
foreach ( array( 'Page building order', 'Pages are locked', 'Approved plugins only', 'Forms use SureForms', 'Site CSS rules' ) as $heading ) {
	check( "the rules cover: $heading", false !== strpos( $rules, $heading ), true );
}
check( 'the order starts with standard blocks and ends with a new theme block', 1 === preg_match( '/1\. Standard WordPress blocks.*5\. A new block in the BlueWorx theme/s', $rules ), true );
check( 'the approved plugins come from the site own list', false !== strpos( $rules, 'SureForms, SureRank, and any plugin whose folder name starts with "blueworx-" (except these, which are never approved: blueworx-labs-clubhouse)' ), true );
check( 'and are not left as a placeholder', false === strpos( $rules, '{{' ), true );
$GLOBALS['approved'] = array( 'surecart' => array( 'name' => 'SureCart' ) );
check( 'a change to the list shows in the rules at once', false !== strpos( blueworx_mcp_rules_text(), 'approved list: SureCart, and any plugin' ), true );
$GLOBALS['approved'] = array(
	'sureforms' => array( 'name' => 'SureForms' ),
	'surerank'  => array( 'name' => 'SureRank' ),
);
check( 'the rules ban !important in site CSS', false !== strpos( $rules, '!important' ), true );

$init         = blueworx_mcp_handle_message(
	array(
		'jsonrpc' => '2.0',
		'id'      => 1,
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '2025-06-18' ),
	),
	array()
);
$summary      = blueworx_mcp_rules_summary();
$instructions = $init['result']['instructions'];
check( 'the server instructions open with the short rules', 0 === strpos( $instructions, $summary ), true );
check( 'which name every rule area and point to the full rules', 1 === preg_match( '/order.*locked.*approved plugins.*SureForms.*CSS.*' . preg_quote( $uri, '/' ) . '/s', $summary ), true );
check( 'the short rules fit where a client cuts instructions short', strlen( $summary ) < 1800, true );
check( 'and the tool guidance follows them', strpos( $instructions, 'Tools for reading and editing' ) > strlen( $summary ), true );
check( 'the server says it offers resources', isset( $init['result']['capabilities']['resources'] ), true );

$list = blueworx_mcp_handle_message(
	array(
		'jsonrpc' => '2.0',
		'id'      => 2,
		'method'  => 'resources/list',
	),
	array()
);
check( 'the rules are listed as a resource', array_column( $list['result']['resources'], 'uri' ), array( $uri ) );

$read = blueworx_mcp_handle_message(
	array(
		'jsonrpc' => '2.0',
		'id'      => 3,
		'method'  => 'resources/read',
		'params'  => array( 'uri' => $uri ),
	),
	array()
);
check( 'the rules are read in full', $read['result']['contents'][0]['text'], $rules );
check( 'as Markdown', $read['result']['contents'][0]['mimeType'], 'text/markdown' );

$unknown = blueworx_mcp_handle_message(
	array(
		'jsonrpc' => '2.0',
		'id'      => 4,
		'method'  => 'resources/read',
		'params'  => array( 'uri' => 'blueworx://rules/other' ),
	),
	array()
);
check( 'any other address is not found', $unknown['error']['code'], -32002 );

// A rules file that cannot be read says so, rather than going out empty.
$GLOBALS['filters']['blueworx_mcp_rules_file'] = function () {
	return __DIR__ . '/no-such-rules.md';
};
check( 'a missing rules file says the rules could not be loaded', 0 === strpos( blueworx_mcp_rules_text(), 'BlueWorx development rules could not be loaded' ), true );
check( 'and the instructions still carry that notice', 0 === strpos( blueworx_mcp_rules_summary(), 'BlueWorx development rules could not be loaded' ), true );
unset( $GLOBALS['filters']['blueworx_mcp_rules_file'] );

$tools = blueworx_mcp_tool_definitions();
foreach ( array( 'create_content', 'update_content', 'trash_content', 'insert_section', 'site_request' ) as $name ) {
	$found = array_values(
		array_filter(
			$tools,
			function ( $tool ) use ( $name ) {
				return $tool['name'] === $name;
			}
		)
	);
	check( "$name points to the rules", ! empty( $found ) && false !== strpos( $found[0]['description'], $uri ), true );
}

finish();
