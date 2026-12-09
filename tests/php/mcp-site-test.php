<?php
/**
 * Connect Claude: full access for an administrator.
 *
 * Drives the four tools that reach the whole site (surecart_request,
 * list_surecart_routes, site_request, list_site_routes) and the two that change
 * a settings-screen option (list_site_settings, update_site_setting), plus the
 * administrator check every tool call now goes through. Anyone who is not an
 * administrator is refused, every change is logged for the Connect Claude
 * screen, and the few things that stay out of reach (files, plugins, themes,
 * users, a site's own shop pages) still do.
 *
 * Run with: php tests/php/mcp-site-test.php
 *
 * @package BlueWorxLabs
 */

// The shared WordPress stand-ins.
require __DIR__ . '/stubs.php';

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.ClassComment.Missing, Squiz.Commenting.VariableComment.Missing, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test stand-ins.

define( 'BLUEWORX_MCP_FORGE_NAMESPACE', 'blueworx-forge/v1' );
define( 'BLUEWORX_MCP_OPTION_LOG', 'blueworx_mcp_log' );
define( 'BLUEWORX_MCP_OPTION_GRANTS', 'blueworx_mcp_grants' );

function admin_url( $path = '' ) {
	return 'https://shop.test/wp-admin/' . $path;
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_date( $format, $time = null ) {
	return gmdate( $format, $time );
}

function current_user_can( $capability ) {
	return ! empty( $GLOBALS['caps'][ $capability ] );
}

function wp_set_current_user( $id ) {}

function get_post_types( $args = array(), $output = 'names' ) {
	return array();
}

function get_taxonomies( $args = array(), $output = 'names' ) {
	return array();
}

function blueworx_mcp_forge_tool_definitions() {
	return array();
}

function blueworx_mcp_forge_tool_handlers() {
	return array();
}

function blueworx_mcp_forge_site_info() {
	return array();
}

class WP_REST_Request {
	public $method;
	public $route;
	public $query   = array();
	public $headers = array();
	public $body    = null;

	public function __construct( $method = 'GET', $route = '' ) {
		$this->method = $method;
		$this->route  = $route;
	}

	public function set_query_params( $params ) {
		$this->query = $params;
	}

	public function set_header( $key, $value ) {
		$this->headers[ $key ] = $value;
	}

	public function set_body( $body ) {
		$this->body = $body;
	}
}

class Fake_Response {
	public $data;
	public $error;

	public function __construct( $data, $error = false ) {
		$this->data  = $data;
		$this->error = $error;
	}

	public function is_error() {
		return $this->error;
	}

	public function get_data() {
		return $this->data;
	}

	public function get_headers() {
		return array(
			'X-WP-Total'      => 3,
			'X-WP-TotalPages' => 1,
		);
	}
}

class Fake_Server {
	public function get_routes( $namespace = '' ) {
		$all = array(
			'/wp/v2/settings'                     => array(
				array(
					'methods' => array(
						'GET'  => true,
						'POST' => true,
					),
				),
			),
			'/wp/v2/pages/(?P<id>[\d]+)'          => array(
				array(
					'methods' => array(
						'GET'    => true,
						'POST'   => true,
						'DELETE' => true,
					),
				),
			),
			'/wp/v2/plugins'                      => array(
				array(
					'methods' => array(
						'GET'  => true,
						'POST' => true,
					),
				),
			),
			'/wp/v2/users'                        => array(
				array(
					'methods' => array(
						'GET'  => true,
						'POST' => true,
					),
				),
			),
			'/surecart/v1/products'               => array(
				array(
					'methods' => array(
						'GET'  => true,
						'POST' => true,
					),
				),
			),
			'/surecart/v1/products/(?P<id>[^/]+)' => array(
				array(
					'methods' => array(
						'GET'    => true,
						'PATCH'  => true,
						'DELETE' => true,
					),
				),
			),
			'/blueworx-forge/v1/work-items'       => array( array( 'methods' => array( 'GET' => true ) ) ),
			'/yoast/v1/configuration'             => array(
				array(
					'methods' => array(
						'GET'  => true,
						'POST' => true,
					),
				),
			),
		);

		return array_filter(
			$all,
			function ( $route ) use ( $namespace ) {
				return '' === $namespace || 0 === strpos( $route, '/' . $namespace . '/' );
			},
			ARRAY_FILTER_USE_KEY
		);
	}
}

if ( ! defined( 'ARRAY_FILTER_USE_KEY' ) ) {
	define( 'ARRAY_FILTER_USE_KEY', 2 );
}

function rest_get_server() {
	return new Fake_Server();
}

$GLOBALS['rest']     = array();
$GLOBALS['rest_out'] = null;

function rest_do_request( $request ) {
	$GLOBALS['rest'][] = $request;

	if ( $GLOBALS['rest_out'] instanceof Fake_Response ) {
		return $GLOBALS['rest_out'];
	}

	return new Fake_Response( array( 'id' => 'prod_1' ) );
}

function get_registered_settings() {
	return $GLOBALS['registered_settings'];
}

$GLOBALS['registered_settings'] = array(
	'shop_banner'      => array(
		'type'  => 'string',
		'group' => 'shop_group',
	),
	'shop_free_ship'   => array(
		'type'  => 'boolean',
		'group' => 'shop_group',
	),
	'shop_api_key'     => array(
		'type'  => 'string',
		'group' => 'shop_group',
	),
	'active_plugins'   => array(
		'type'  => 'array',
		'group' => 'x',
	),
	'blueworx_mcp_log' => array(
		'type'  => 'array',
		'group' => 'x',
	),
);

$GLOBALS['options']['shop_banner']    = 'Free delivery';
$GLOBALS['options']['shop_free_ship'] = false;
$GLOBALS['options']['shop_api_key']   = 'sk_live_secret';

function error_of( $result ) {
	return is_wp_error( $result ) ? $result->get_error_code() : 'no error';
}

function writes() {
	return array_values(
		array_filter(
			$GLOBALS['rest'],
			function ( $request ) {
				return 'GET' !== $request->method;
			}
		)
	);
}

$GLOBALS['log'] = array();

function blueworx_mcp_log( $user_id, $client_name, $action, $target ) {
	$GLOBALS['log'][] = array( $user_id, $client_name, $action, $target );
}

require dirname( __DIR__, 2 ) . '/includes/mcp/server.php';
require dirname( __DIR__, 2 ) . '/includes/mcp/surecart.php';
require dirname( __DIR__, 2 ) . '/includes/mcp/site.php';

$grant = array(
	'user_id'     => 1,
	'client_name' => 'Claude',
);

// ---- Only an administrator gets in. ----

$GLOBALS['caps'] = array();
$refused         = blueworx_mcp_call_tool( 'get_site_info', array(), $grant );
check( 'a person who is not an administrator is refused, on any tool', ! empty( $refused['isError'] ), true );
$refused = blueworx_mcp_call_tool(
	'surecart_request',
	array(
		'method' => 'POST',
		'path'   => '/products',
	),
	$grant
);
check( 'and cannot change the shop', ! empty( $refused['isError'] ), true );
$refused = blueworx_mcp_call_tool(
	'site_request',
	array(
		'method' => 'POST',
		'path'   => '/wp/v2/settings',
		'body'   => array( 'title' => 'x' ),
	),
	$grant
);
check( 'or the site', ! empty( $refused['isError'] ), true );
check( 'nothing reached WordPress', $GLOBALS['rest'], array() );
check( 'and nothing was logged', $GLOBALS['log'], array() );

$GLOBALS['caps'] = array( 'manage_options' => true );

// ---- SureCart. ----

$names = wp_list_pluck_names( blueworx_mcp_tool_definitions() );
foreach ( array( 'surecart_request', 'list_surecart_routes', 'site_request', 'list_site_routes', 'list_site_settings', 'update_site_setting' ) as $tool ) {
	check( $tool . ' is listed', in_array( $tool, $names, true ), true );
}

function wp_list_pluck_names( $tools ) {
	return array_map(
		function ( $tool ) {
			return $tool['name'];
		},
		$tools
	);
}

$GLOBALS['options']['surecart_checkout_page_id'] = '41';

// SureCart is not running in this test, so the tool says so.
$off = blueworx_mcp_tool_surecart_request(
	array(
		'method' => 'POST',
		'path'   => '/products',
	)
);
check( 'with SureCart off, the shop tool says so', error_of( $off ), 'surecart_inactive' );

define( 'SURECART_PLUGIN_FILE', __FILE__ );

$made = blueworx_mcp_tool_surecart_request(
	array(
		'method' => 'POST',
		'path'   => '/products',
		'body'   => array(
			'name'  => 'Hoodie',
			'token' => 'abc',
		),
	)
);
check( 'a product can be created', error_of( $made ), 'no error' );
$sent = writes();
check( 'as a POST to SureCart\'s own route', $sent[0]->route, '/surecart/v1/products' );
check( 'with the body as JSON', $sent[0]->body, '{"name":"Hoodie","token":"abc"}' );
check( 'the answer comes back', $made['data'], array( 'id' => 'prod_1' ) );
$through = blueworx_mcp_call_tool(
	'surecart_request',
	array(
		'method' => 'POST',
		'path'   => '/products',
	),
	$grant
);
check( 'and the change is logged', end( $GLOBALS['log'] ), array( 1, 'Claude', 'changed', 'SureCart POST /products' ) );
check( 'the log line is not part of the answer', isset( $through['structuredContent']->_log ), false );

$GLOBALS['rest_out'] = new Fake_Response(
	array(
		'id'          => 'prod_1',
		'name'        => 'Hoodie',
		'signing_key' => 'whsec_123',
		'nested'      => array(
			'api_key' => 'k',
			'ok'      => 1,
		),
		'purchasable' => true,
	)
);
$got                 = blueworx_mcp_tool_surecart_request(
	array(
		'method' => 'PATCH',
		'path'   => '/products/prod_1',
		'body'   => array( 'name' => 'Hoodie' ),
	)
);
check(
	'secrets are scrubbed out of an answer',
	$got['data'],
	array(
		'id'          => 'prod_1',
		'name'        => 'Hoodie',
		'nested'      => array( 'ok' => 1 ),
		'purchasable' => true,
	)
);
check( 'a change to a price is logged too', $got['_log'], array( 'changed', 'SureCart PATCH /products/prod_1' ) );
$GLOBALS['rest_out'] = null;

$before = count( $GLOBALS['log'] );
$read   = blueworx_mcp_tool_surecart_request(
	array(
		'method' => 'GET',
		'path'   => '/products',
		'query'  => array( 'per_page' => 5 ),
	)
);
check( 'a read is allowed', error_of( $read ), 'no error' );
check( 'with its query', end( $GLOBALS['rest'] )->query, array( 'per_page' => 5 ) );
check( 'and the total', $read['total'], 3 );
check( 'a read is not logged', count( $GLOBALS['log'] ), $before );

foreach ( array(
	'a climbing path'             => '/products/../../wp/v2/users',
	'a query string'              => '/products?x=1',
	'a doubled slash'             => '//products',
	'no leading slash'            => 'products',
	'an empty path'               => '',
	'SureCart\'s namespace again' => '/surecart/v1/products',
) as $label => $path ) {
	$count = count( $GLOBALS['rest'] );
	check(
		$label . ' is refused',
		error_of(
			blueworx_mcp_tool_surecart_request(
				array(
					'method' => 'POST',
					'path'   => $path,
				)
			)
		),
		'invalid_path'
	);
	check( $label . ' never reached WordPress', count( $GLOBALS['rest'] ), $count );
}
check(
	'an odd method is refused',
	error_of(
		blueworx_mcp_tool_surecart_request(
			array(
				'method' => 'TRACE',
				'path'   => '/products',
			)
		)
	),
	'invalid_method'
);
check(
	'a body that is not an object is refused',
	error_of(
		blueworx_mcp_tool_surecart_request(
			array(
				'method' => 'POST',
				'path'   => '/products',
				'body'   => 'x',
			)
		)
	),
	'invalid_body'
);

$GLOBALS['rest_out'] = new Fake_Response(
	array(
		'code'    => 'forbidden',
		'message' => '<b>Nope.</b>',
	),
	true
);
$before              = count( $GLOBALS['log'] );
$refused             = blueworx_mcp_tool_surecart_request(
	array(
		'method' => 'POST',
		'path'   => '/products',
	)
);
check( 'SureCart\'s refusal comes back in its words', is_wp_error( $refused ) ? $refused->get_error_message() : '', 'Nope.' );
check( 'and a refused change is not logged as made', count( $GLOBALS['log'] ), $before );
$GLOBALS['rest_out'] = null;

$routes = blueworx_mcp_tool_list_surecart_routes( array() );
check( 'SureCart\'s routes are listed', array_column( $routes['routes'], 'path' ), array( '/products', '/products', '/products/{id}', '/products/{id}', '/products/{id}' ) );
check( 'with each method', array_column( $routes['routes'], 'method' ), array( 'GET', 'POST', 'GET', 'PATCH', 'DELETE' ) );
$found = blueworx_mcp_tool_list_surecart_routes( array( 'search' => 'nothing' ) );
check( 'a search narrows them', $found['routes'], array() );

// ---- The rest of the site. ----

$GLOBALS['log'] = array();
$set            = blueworx_mcp_tool_site_request(
	array(
		'method' => 'POST',
		'path'   => '/wp/v2/settings',
		'body'   => array( 'title' => 'New name' ),
	)
);
check( 'a site setting can be changed', error_of( $set ), 'no error' );
check( 'through the real route', end( $GLOBALS['rest'] )->route, '/wp/v2/settings' );
$logged = blueworx_mcp_call_tool(
	'site_request',
	array(
		'method' => 'POST',
		'path'   => '/yoast/v1/configuration',
		'body'   => array( 'x' => 1 ),
	),
	$grant
);
check( 'a plugin\'s own route works', empty( $logged['isError'] ), true );
check( 'and the change is logged', $GLOBALS['log'], array( array( 1, 'Claude', 'changed', 'Site POST /yoast/v1/configuration' ) ) );

foreach ( array(
	'installing a plugin'              => array( 'POST', '/wp/v2/plugins' ),
	'switching a plugin on'            => array( 'PUT', '/wp/v2/plugins/akismet/akismet' ),
	'deleting a plugin'                => array( 'DELETE', '/wp/v2/plugins/akismet/akismet' ),
	'installing a theme'               => array( 'POST', '/wp/v2/themes' ),
	'uploading a file'                 => array( 'POST', '/wp/v2/media' ),
	'editing an image file'            => array( 'POST', '/wp/v2/media/9/edit' ),
	'uploading a font'                 => array( 'POST', '/wp/v2/font-families/3/font-faces' ),
	'deleting a file'                  => array( 'DELETE', '/wp/v2/media/9' ),
	'adding a user'                    => array( 'POST', '/wp/v2/users' ),
	'changing a user'                  => array( 'PATCH', '/wp/v2/users/1' ),
	'a new application password'       => array( 'POST', '/wp/v2/users/1/application-passwords' ),
	'the same in capitals'             => array( 'POST', '/WP/V2/Plugins' ),
	'the same with a last slash'       => array( 'POST', '/wp/v2/plugins/' ),
	'changing a SureCart product post' => array( 'POST', '/wp/v2/sc_product/5' ),
	'changing a SureCart collection'   => array( 'POST', '/wp/v2/sc-collections' ),
	'the checkout page'                => array( 'POST', '/wp/v2/pages/41' ),
	'binning the checkout page'        => array( 'DELETE', '/wp/v2/pages/41' ),
	'the shop through the site tool'   => array( 'POST', '/surecart/v1/products' ),
	'Forge through the site tool'      => array( 'POST', '/blueworx-forge/v1/work-items' ),
	'a path with a query string'       => array( 'POST', '/wp/v2/settings?x=1' ),
	'a climbing path'                  => array( 'POST', '/wp/v2/pages/../plugins' ),
) as $label => $call ) {
	$count = count( $GLOBALS['rest'] );
	$out   = blueworx_mcp_tool_site_request(
		array(
			'method' => $call[0],
			'path'   => $call[1],
		)
	);
	check( $label . ' is refused', is_wp_error( $out ), true );
	check( $label . ' never reached WordPress', count( $GLOBALS['rest'] ), $count );
}

foreach ( array(
	'the plugin list'   => '/wp/v2/plugins',
	'the user list'     => '/wp/v2/users',
	'the checkout page' => '/wp/v2/pages/41',
	'the media list'    => '/wp/v2/media',
) as $label => $path ) {
	check(
		'reading ' . $label . ' is fine',
		error_of(
			blueworx_mcp_tool_site_request(
				array(
					'method' => 'GET',
					'path'   => $path,
				)
			)
		),
		'no error'
	);
}

check(
	'a page other than the shop\'s can be changed',
	error_of(
		blueworx_mcp_tool_site_request(
			array(
				'method' => 'POST',
				'path'   => '/wp/v2/pages/7',
				'body'   => array( 'title' => 'About' ),
			)
		)
	),
	'no error'
);
check(
	'a media item\'s text can be edited',
	error_of(
		blueworx_mcp_tool_site_request(
			array(
				'method' => 'POST',
				'path'   => '/wp/v2/media/9',
				'body'   => array( 'alt_text' => 'A hoodie' ),
			)
		)
	),
	'no error'
);

$site_routes = blueworx_mcp_tool_list_site_routes( array() );
$paths       = array_unique( array_column( $site_routes['routes'], 'path' ) );
check( 'the site\'s routes are listed', in_array( '/wp/v2/settings', $paths, true ), true );
check( 'with placeholders', in_array( '/wp/v2/pages/{id}', $paths, true ), true );
check( 'other plugins\' routes too', in_array( '/yoast/v1/configuration', $paths, true ), true );
check( 'but not SureCart\'s, which has its own tool', in_array( '/surecart/v1/products', $paths, true ), false );
check( 'nor Forge\'s', in_array( '/blueworx-forge/v1/work-items', $paths, true ), false );
$methods = array();
foreach ( $site_routes['routes'] as $route ) {
	if ( '/wp/v2/plugins' === $route['path'] ) {
		$methods[] = $route['method'];
	}
}
check( 'a route is listed only with the methods that can be used', $methods, array( 'GET' ) );
$yoast = blueworx_mcp_tool_list_site_routes( array( 'namespace' => 'yoast/v1' ) );
check( 'a namespace narrows them', array_column( $yoast['routes'], 'path' ), array( '/yoast/v1/configuration', '/yoast/v1/configuration' ) );

// ---- Settings screens' own options. ----

$GLOBALS['log'] = array();
$list           = blueworx_mcp_tool_list_site_settings( array() );
$byname         = array();
foreach ( $list['settings'] as $row ) {
	$byname[ $row['name'] ] = $row;
}
check( 'a registered setting is listed with its value', $byname['shop_banner']['value'], 'Free delivery' );
check( 'a secret\'s value is hidden', $byname['shop_api_key']['value'], '(hidden)' );
check( 'a site-critical option is not offered', isset( $byname['active_plugins'] ), false );
check( 'nor the connection\'s own records', isset( $byname['blueworx_mcp_log'] ), false );
$one = blueworx_mcp_tool_list_site_settings( array( 'search' => 'ship' ) );
check( 'a search narrows them', array_column( $one['settings'], 'name' ), array( 'shop_free_ship' ) );

$put = blueworx_mcp_tool_update_site_setting(
	array(
		'name'  => 'shop_banner',
		'value' => 'Spend £50, ship free',
	)
);
check( 'a setting can be changed', error_of( $put ), 'no error' );
check( 'it is saved', $GLOBALS['options']['shop_banner'], 'Spend £50, ship free' );
check( 'and logged', $put['_log'], array( 'changed', 'Setting shop_banner' ) );

$put = blueworx_mcp_tool_update_site_setting(
	array(
		'name'  => 'shop_free_ship',
		'value' => 'true',
	)
);
check( 'a yes/no setting takes yes', $GLOBALS['options']['shop_free_ship'], true );

$put = blueworx_mcp_tool_update_site_setting(
	array(
		'name'  => 'shop_api_key',
		'value' => 'new-key',
	)
);
check( 'a secret can be set', $GLOBALS['options']['shop_api_key'], 'new-key' );
check( 'but never echoed', isset( $put['value'] ), false );
check( 'or its value logged', $put['_log'], array( 'changed', 'Setting shop_api_key' ) );

$count = count( $GLOBALS['log'] );
foreach ( array( 'active_plugins', 'blueworx_mcp_log', 'blueworx_mcp_grants', 'siteurl', 'not_registered' ) as $name ) {
	check(
		$name . ' cannot be set',
		error_of(
			blueworx_mcp_tool_update_site_setting(
				array(
					'name'  => $name,
					'value' => 'x',
				)
			)
		),
		'unknown_setting'
	);
}
check( 'none of that was logged', count( $GLOBALS['log'] ), $count );
$via = blueworx_mcp_call_tool(
	'update_site_setting',
	array(
		'name'  => 'shop_banner',
		'value' => 'Via the server',
	),
	$grant
);
check( 'a setting changed through the server is logged', end( $GLOBALS['log'] ), array( 1, 'Claude', 'changed', 'Setting shop_banner' ) );
check( 'and active_plugins is untouched', isset( $GLOBALS['options']['active_plugins'] ), false );

finish();
