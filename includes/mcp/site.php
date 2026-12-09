<?php
/**
 * BlueWorx: Connect Claude — full access for an administrator.
 *
 * The named content tools in server.php cover pages, posts and terms. These
 * tools reach everything else an administrator can change: the SureCart shop
 * (surecart_request), the rest of the site (site_request: settings, content,
 * and any other plugin's own REST routes) and the options a plugin's settings
 * screen registers (update_site_setting).
 *
 * Every call runs as the administrator who approved the connection, through
 * WordPress's own REST controllers (rest_do_request()), so each controller's own
 * permission checks, validation and sanitising still apply. Only an
 * administrator is let in at all: blueworx_mcp_call_tool() checks manage_options
 * on every tool call, and the connection itself is refused for anyone else
 * (blueworx_mcp_user_may_connect()). Every change is added to the log shown on
 * the Connect Claude screen ("Recent changes by Claude"); a read is not.
 *
 * What stays out of reach, whatever the route: uploading or deleting files,
 * installing, switching or deleting plugins and themes, and anything to do with
 * users or their passwords. Those are what an approved connection to a live
 * site should never do on its own. SureCart's own pages (checkout, shop,
 * customer dashboard) stay locked too: changing one breaks the live shop.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The refusal for anyone who is not an administrator, or null for one.
 *
 * @return WP_Error|null
 */
function blueworx_mcp_site_admin_error() {
	if ( current_user_can( 'manage_options' ) ) {
		return null;
	}

	return new WP_Error( 'administrators_only', 'Only a site administrator can use Claude on this site.' );
}

/**
 * The HTTP methods the route tools may use.
 *
 * @return string[]
 */
function blueworx_mcp_route_methods() {
	return array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' );
}

/**
 * Checks a route path before WordPress sees it.
 *
 * It must start with "/", hold only the characters WordPress's own routes use,
 * and carry no query string, no "..", no doubled slash and no braces left over
 * from a placeholder. That keeps a path from being read as anything but a route.
 *
 * @param mixed $path Path given by the caller.
 * @return string|WP_Error The path, or why it is not usable.
 */
function blueworx_mcp_route_path( $path ) {
	$path = is_scalar( $path ) ? trim( (string) $path ) : '';

	if (
		'' === $path
		|| '/' !== $path[0]
		|| ! preg_match( '#^[A-Za-z0-9_./-]+$#', $path )
		|| false !== strpos( $path, '//' )
		|| preg_match( '#(^|/)\.\.?(/|$)#', $path )
	) {
		return new WP_Error( 'invalid_path', 'Give the route path, starting with "/", with every placeholder filled in and no "?query", e.g. "/products/abc123". The list_* routes tools show the routes.' );
	}

	return $path;
}

/**
 * Reads and checks the method, path, query and body a route tool was given.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error array( method, path, query, body ), or why not.
 */
function blueworx_mcp_route_args( $args ) {
	$method = strtoupper( trim( isset( $args['method'] ) && is_scalar( $args['method'] ) ? (string) $args['method'] : '' ) );

	if ( ! in_array( $method, blueworx_mcp_route_methods(), true ) ) {
		return new WP_Error( 'invalid_method', 'Use one of ' . implode( ', ', blueworx_mcp_route_methods() ) . '.' );
	}

	$path = blueworx_mcp_route_path( $args['path'] ?? '' );

	if ( is_wp_error( $path ) ) {
		return $path;
	}

	$query = $args['query'] ?? array();

	if ( ! is_array( $query ) ) {
		return new WP_Error( 'invalid_query', 'query must be an object of parameters.' );
	}

	$body = array_key_exists( 'body', $args ) ? $args['body'] : null;

	if ( null !== $body && ! is_array( $body ) ) {
		return new WP_Error( 'invalid_body', 'body must be a JSON object.' );
	}

	return array( $method, $path, $query, $body );
}

/**
 * Runs one request through WordPress's REST layer, as the current user.
 *
 * The answer is turned into plain arrays (SureCart hands back model objects)
 * and scrubbed of anything that looks like a key, token or password, so a
 * secret never leaves the site however deeply it sits in a record.
 *
 * @param string     $method HTTP method.
 * @param string     $route  Full route, e.g. /wp/v2/settings.
 * @param array      $query  Query parameters.
 * @param array|null $body   JSON body, for writes.
 * @return array|WP_Error array( data, total, total_pages ), or why it was refused.
 */
function blueworx_mcp_route_call( $method, $route, $query = array(), $body = null ) {
	$request = new WP_REST_Request( $method, $route );

	if ( ! empty( $query ) ) {
		$request->set_query_params( $query );
	}

	if ( null !== $body ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( empty( $body ) ? '{}' : wp_json_encode( $body ) );
	}

	$response = rest_do_request( $request );
	$data     = json_decode( wp_json_encode( $response->get_data() ), true );

	if ( $response->is_error() ) {
		$code    = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : 'rest_error';
		$message = is_array( $data ) && isset( $data['message'] ) ? wp_strip_all_tags( (string) $data['message'] ) : '';

		if ( 'rest_no_route' === $code ) {
			return new WP_Error( $code, 'There is no such route on this site. The list routes tools show the ones there are.' );
		}

		$params = is_array( $data ) && isset( $data['data']['params'] ) && is_array( $data['data']['params'] ) ? $data['data']['params'] : array();

		foreach ( $params as $field => $problem ) {
			$message .= ' ' . $field . ': ' . wp_strip_all_tags( (string) $problem );
		}

		return new WP_Error( $code, '' === $message ? 'WordPress refused that.' : $message );
	}

	$headers = method_exists( $response, 'get_headers' ) ? (array) $response->get_headers() : array();
	$out     = array( 'data' => blueworx_mcp_surecart_scrub( $data ) );

	foreach ( $headers as $name => $value ) {
		if ( 'x-wp-total' === strtolower( (string) $name ) ) {
			$out['total'] = (int) $value;
		} elseif ( 'x-wp-totalpages' === strtolower( (string) $name ) ) {
			$out['total_pages'] = (int) $value;
		}
	}

	return $out;
}

/**
 * Shapes what a route tool answers, and logs a change.
 *
 * @param string $label  Who answered, for the log: "SureCart" or "Site".
 * @param string $method HTTP method.
 * @param string $path   Path as the tool showed it.
 * @param array  $answer What blueworx_mcp_route_call() gave.
 * @return array Result.
 */
function blueworx_mcp_route_result( $label, $method, $path, $answer ) {
	$out = array_merge(
		array(
			'method' => $method,
			'path'   => $path,
		),
		$answer
	);

	if ( 'GET' !== $method ) {
		$out['_log'] = array( 'changed', $label . ' ' . $method . ' ' . substr( $path, 0, 150 ) );
	}

	return $out;
}

/**
 * Lists the routes in a namespace in the form the request tools take.
 *
 * Read from WordPress's own route table, so a route a plugin adds is listed the
 * day it ships. Placeholders are shown as "{name}"; a method the tools would
 * refuse is left out.
 *
 * @param string   $space    Namespace, e.g. surecart/v1. Empty for every one.
 * @param string   $search    Only paths containing this.
 * @param string[] $skip      Namespaces (first path segment) to leave out.
 * @param callable $blocked   Given method and full path, true when it is refused.
 * @param bool     $strip     Whether to show paths without the namespace.
 * @return array Tool result.
 */
function blueworx_mcp_route_list( $space, $search, $skip, $blocked, $strip ) {
	$limit  = 300;
	$routes = array();
	$total  = 0;
	$prefix = '/' . $space;

	foreach ( rest_get_server()->get_routes( $space ) as $route => $handlers ) {
		$path = preg_replace( '/\(\?P<([A-Za-z0-9_]+)>[^)]*\)/', '{$1}', (string) $route );

		if ( '/' !== substr( $path, 0, 1 ) || ( '' !== $space && $path === $prefix ) || ( '' !== $search && false === strpos( strtolower( $path ), $search ) ) ) {
			continue;
		}

		$segment = explode( '/', ltrim( $path, '/' ) )[0];

		if ( in_array( $segment, $skip, true ) ) {
			continue;
		}

		foreach ( (array) $handlers as $handler ) {
			foreach ( array_keys( (array) ( $handler['methods'] ?? array() ) ) as $method ) {
				if ( $blocked && $blocked( (string) $method, $path ) ) {
					continue;
				}

				++$total;

				if ( count( $routes ) < $limit ) {
					$routes[] = array(
						'method' => (string) $method,
						'path'   => $strip ? substr( $path, strlen( $prefix ) ) : $path,
					);
				}
			}
		}
	}

	$out = array(
		'routes' => $routes,
		'total'  => $total,
	);

	if ( $total > $limit ) {
		$out['note'] = 'Only the first ' . $limit . ' are shown. Narrow it with search.';
	}

	return $out;
}

/**
 * Describes the full-access tools, for tools/list.
 *
 * @return array Tool definitions.
 */
function blueworx_mcp_site_tool_definitions() {
	$readonly = array(
		'readOnlyHint'  => true,
		'openWorldHint' => false,
	);
	$writes   = array(
		'readOnlyHint'    => false,
		'destructiveHint' => true,
		'openWorldHint'   => false,
	);
	$request  = function ( $where ) {
		return array(
			'method' => array(
				'type'        => 'string',
				'enum'        => blueworx_mcp_route_methods(),
				'description' => 'HTTP method.',
			),
			'path'   => array(
				'type'        => 'string',
				'description' => $where,
			),
			'query'  => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'description'          => 'Query parameters, for reads and filters.',
			),
			'body'   => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'description'          => 'JSON body, for writes.',
			),
		);
	};

	return array(
		array(
			'name'        => 'list_surecart_routes',
			'title'       => 'List the SureCart routes',
			'description' => 'Lists every route SureCart answers on this site, one line per method, for surecart_request. Paths show their placeholders in braces, e.g. "/products/{id}".',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'search' => array(
						'type'        => 'string',
						'description' => 'Only routes whose path contains this, e.g. "price" or "coupon".',
					),
				),
			),
			'annotations' => $readonly,
		),
		array(
			'name'        => 'surecart_request',
			'title'       => 'Change the SureCart shop',
			'description' => 'Calls any SureCart REST route as the administrator who connected Claude, so products, prices, variants, collections, coupons, bumps, shipping, tax, orders, customers, subscriptions and the store\'s settings and look can all be read and changed. SureCart\'s own permission checks apply, and a refusal comes back in its words. Prefer get_store_record and list_store_records for reading. Read a record before changing it. Every change is logged on the Connect Claude screen. list_surecart_routes shows the routes.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => $request( 'Path under SureCart\'s /surecart/v1, starting with "/", placeholders filled in, e.g. "/products/prod_abc123".' ),
				'required'   => array( 'method', 'path' ),
			),
			'annotations' => $writes,
		),
		array(
			'name'        => 'list_site_routes',
			'title'       => 'List the site\'s routes',
			'description' => 'Lists the REST routes the site and its plugins have, one line per method, for site_request: settings, content types, comments, menus, templates, styles, and every other plugin\'s own routes. SureCart\'s and Forge\'s are reached with their own tools, so they are left out.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'search'    => array(
						'type'        => 'string',
						'description' => 'Only routes whose path contains this, e.g. "settings".',
					),
					'namespace' => array(
						'type'        => 'string',
						'description' => 'Only one plugin\'s routes, e.g. "wp/v2" or "yoast/v1".',
					),
				),
			),
			'annotations' => $readonly,
		),
		array(
			'name'        => 'site_request',
			'title'       => 'Change the site',
			'description' => 'Calls any REST route of the site or its plugins as the administrator who connected Claude: the site\'s settings (/wp/v2/settings), content of any type, comments, menus, templates and styles, and the settings routes other plugins provide. Each route\'s own permission checks apply. It cannot upload or delete files, install, switch or delete plugins or themes, or touch users; SureCart and Forge have their own tools. Every change is logged on the Connect Claude screen. list_site_routes shows the routes.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => $request( 'Full route path, starting with "/", placeholders filled in, e.g. "/wp/v2/settings".' ),
				'required'   => array( 'method', 'path' ),
			),
			'annotations' => $writes,
		),
		array(
			'name'        => 'list_site_settings',
			'title'       => 'List the settings screens\' options',
			'description' => 'Lists the options plugins and the site register for their settings screens, with their current value (a key, token or password shows as hidden). For a plugin with no REST route of its own, this and update_site_setting are how its settings screen is changed.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'search' => array(
						'type'        => 'string',
						'description' => 'Only options whose name contains this.',
					),
					'group'  => array(
						'type'        => 'string',
						'description' => 'Only options on this settings screen (its option group).',
					),
				),
			),
			'annotations' => $readonly,
		),
		array(
			'name'        => 'update_site_setting',
			'title'       => 'Change a settings screen option',
			'description' => 'Sets one option that a plugin or the site registered for its settings screen (list_site_settings shows them). The plugin\'s own sanitiser runs on the value, as when the screen is saved. Site-critical options (the active plugins, site address, new-user role, admin email, theme) and this connection\'s own records cannot be set. The change is logged on the Connect Claude screen; the value is not.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'name'  => array(
						'type'        => 'string',
						'description' => 'Option name, as list_site_settings shows it.',
					),
					'value' => array(
						'description' => 'The new value: text, a number, true or false, or an object or list for an option that holds one.',
					),
				),
				'required'   => array( 'name', 'value' ),
			),
			'annotations' => $writes,
		),
	);
}

/**
 * Maps the full-access tool names to the functions that run them.
 *
 * @return array Callables keyed by tool name.
 */
function blueworx_mcp_site_tool_handlers() {
	return array(
		'list_surecart_routes' => 'blueworx_mcp_tool_list_surecart_routes',
		'surecart_request'     => 'blueworx_mcp_tool_surecart_request',
		'list_site_routes'     => 'blueworx_mcp_tool_list_site_routes',
		'site_request'         => 'blueworx_mcp_tool_site_request',
		'list_site_settings'   => 'blueworx_mcp_tool_list_site_settings',
		'update_site_setting'  => 'blueworx_mcp_tool_update_site_setting',
	);
}

/**
 * Tool: list the SureCart routes.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error
 */
function blueworx_mcp_tool_list_surecart_routes( $args ) {
	$gate = blueworx_mcp_site_admin_error();

	if ( $gate ) {
		return $gate;
	}

	$off = blueworx_mcp_surecart_unavailable();

	if ( null !== $off ) {
		return $off;
	}

	$search = isset( $args['search'] ) && is_scalar( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
	$out    = blueworx_mcp_route_list( 'surecart/v1', $search, array(), null, true );

	$out['note'] = 'Call one with surecart_request, filling in each {placeholder}.' . ( isset( $out['note'] ) ? ' ' . $out['note'] : '' );

	return $out;
}

/**
 * Tool: call any SureCart route as the connected administrator.
 *
 * The route is always under /surecart/v1: the caller gives only the part after
 * it, and it may not spell the namespace out again.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error
 */
function blueworx_mcp_tool_surecart_request( $args ) {
	$gate = blueworx_mcp_site_admin_error();

	if ( $gate ) {
		return $gate;
	}

	$off = blueworx_mcp_surecart_unavailable();

	if ( null !== $off ) {
		return $off;
	}

	$given = blueworx_mcp_route_args( $args );

	if ( is_wp_error( $given ) ) {
		return $given;
	}

	list( $method, $path, $query, $body ) = $given;

	if ( 0 === strpos( strtolower( $path ), '/surecart/' ) ) {
		return new WP_Error( 'invalid_path', 'Give the path under SureCart\'s namespace, without "/surecart/v1", e.g. "/products/prod_abc123".' );
	}

	$answer = blueworx_mcp_route_call( $method, '/surecart/v1' . $path, $query, $body );

	if ( is_wp_error( $answer ) ) {
		return $answer;
	}

	return blueworx_mcp_route_result( 'SureCart', $method, $path, $answer );
}

/**
 * Whether a path starts in a namespace that has its own tool.
 *
 * @param string $path Lower-cased path.
 * @return string The tool to use instead, or an empty string.
 */
function blueworx_mcp_site_other_tool( $path ) {
	if ( 0 === strpos( $path, '/surecart/' ) ) {
		return 'surecart_request';
	}

	if ( defined( 'BLUEWORX_MCP_FORGE_NAMESPACE' ) && 0 === strpos( $path, '/' . strtolower( strtok( BLUEWORX_MCP_FORGE_NAMESPACE, '/' ) ) . '/' ) ) {
		return 'forge_request';
	}

	return '';
}

/**
 * The refusal for a call site_request will not make, or null when it may.
 *
 * Reads are never refused here. Writes are refused for files, plugins, themes,
 * users, SureCart's own records and SureCart's shop pages. A plugin or site can
 * add a refusal with the blueworx_mcp_site_route_blocked filter.
 *
 * @param string $method HTTP method.
 * @param string $path   Full route path.
 * @return WP_Error|null
 */
function blueworx_mcp_site_route_blocked( $method, $path ) {
	$clean = strtolower( rtrim( $path, '/' ) );
	$other = blueworx_mcp_site_other_tool( $clean . '/' );

	if ( '' !== $other ) {
		return new WP_Error( 'use_other_tool', 'That part of the site has its own tool: use ' . $other . '.' );
	}

	$error = null;

	if ( 'GET' !== $method ) {
		if ( preg_match( '#^/wp/v2/(plugins|themes)(/|$)#', $clean ) ) {
			$error = new WP_Error( 'blocked_route', 'Claude cannot install, switch on, switch off or delete plugins and themes. That is done in WordPress.' );
		} elseif ( preg_match( '#^/wp/v2/users(/|$)#', $clean ) ) {
			$error = new WP_Error( 'blocked_route', 'Claude cannot add, change or remove users or their passwords. That is done in WordPress.' );
		} elseif ( preg_match( '#^/wp/v2/media/[^/]+/(edit|post-process)$|^/wp/v2/font-families/[^/]+/font-faces#', $clean ) || ( '/wp/v2/media' === $clean && 'POST' === $method ) || ( 'DELETE' === $method && preg_match( '#^/wp/v2/media/#', $clean ) ) ) {
			$error = new WP_Error( 'blocked_route', 'Claude cannot upload, edit or delete files. A media item\'s text (title, caption, alt text) can be changed.' );
		} elseif ( preg_match( '#^/wp/v2/sc[_-]#', $clean ) ) {
			$error = new WP_Error( 'surecart_read_only', 'That is one of SureCart\'s own records, kept in step with SureCart. Change it with surecart_request (for a product, "/products/{id}").' );
		} elseif ( preg_match( '#^/wp/v2/[a-z0-9_-]+/(\d+)$#', $clean, $matches ) ) {
			$error = blueworx_mcp_surecart_page_locked_error( (int) $matches[1] );
		}
	}

	/**
	 * Lets a site or plugin refuse a call site_request would make.
	 *
	 * @param WP_Error|null $error  Refusal so far, or null.
	 * @param string        $method HTTP method.
	 * @param string        $path   Full route path.
	 */
	return apply_filters( 'blueworx_mcp_site_route_blocked', $error, $method, $path );
}

/**
 * Tool: list the site's routes.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error
 */
function blueworx_mcp_tool_list_site_routes( $args ) {
	$gate = blueworx_mcp_site_admin_error();

	if ( $gate ) {
		return $gate;
	}

	$search = isset( $args['search'] ) && is_scalar( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
	$space  = isset( $args['namespace'] ) && is_scalar( $args['namespace'] ) ? trim( (string) $args['namespace'], " /\t" ) : '';
	$skip   = array( 'surecart' );

	if ( defined( 'BLUEWORX_MCP_FORGE_NAMESPACE' ) ) {
		$skip[] = strtok( BLUEWORX_MCP_FORGE_NAMESPACE, '/' );
	}

	$out = blueworx_mcp_route_list(
		$space,
		$search,
		$skip,
		function ( $method, $path ) {
			return 'GET' !== $method && is_wp_error( blueworx_mcp_site_route_blocked( $method, $path ) );
		},
		false
	);

	$out['note'] = 'Call one with site_request, filling in each {placeholder}.' . ( isset( $out['note'] ) ? ' ' . $out['note'] : '' );

	return $out;
}

/**
 * Tool: call any route of the site as the connected administrator.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error
 */
function blueworx_mcp_tool_site_request( $args ) {
	$gate = blueworx_mcp_site_admin_error();

	if ( $gate ) {
		return $gate;
	}

	$given = blueworx_mcp_route_args( $args );

	if ( is_wp_error( $given ) ) {
		return $given;
	}

	list( $method, $path, $query, $body ) = $given;

	$blocked = blueworx_mcp_site_route_blocked( $method, $path );

	if ( is_wp_error( $blocked ) ) {
		return $blocked;
	}

	$answer = blueworx_mcp_route_call( $method, $path, $query, $body );

	if ( is_wp_error( $answer ) ) {
		return $answer;
	}

	return blueworx_mcp_route_result( 'Site', $method, $path, $answer );
}

/**
 * Whether an option may not be set from here, whatever registered it.
 *
 * These are the options that decide who can sign in, which code runs and where
 * the site lives, and this connection's own records. Changing any of them from
 * a connection is the way out of every other limit in this file.
 *
 * @param string $name Option name.
 * @return bool
 */
function blueworx_mcp_setting_protected( $name ) {
	$protected = array( 'active_plugins', 'active_sitewide_plugins', 'siteurl', 'home', 'default_role', 'users_can_register', 'admin_email', 'new_admin_email', 'template', 'stylesheet', 'current_theme', 'recently_activated' );

	return in_array( $name, $protected, true )
		|| 0 === strpos( $name, 'blueworx_mcp_' )
		|| (bool) preg_match( '/_user_roles$|^(auth|secure_auth|logged_in|nonce)_(key|salt)$/', $name );
}

/**
 * Whether an option's value is a secret that is never shown.
 *
 * @param string $name Option name.
 * @return bool
 */
function blueworx_mcp_setting_secret( $name ) {
	return (bool) preg_match( '/(token|secret|password|private|signing|api[_-]?key|_key$|licen[sc]e)/i', $name );
}

/**
 * The options plugins and the site register for their settings screens.
 *
 * @return array[] Registered settings keyed by option name, without the protected ones.
 */
function blueworx_mcp_registered_settings() {
	$found = array();

	foreach ( (array) get_registered_settings() as $name => $setting ) {
		if ( is_string( $name ) && '' !== $name && ! blueworx_mcp_setting_protected( $name ) ) {
			$found[ $name ] = (array) $setting;
		}
	}

	return $found;
}

/**
 * Tool: list the options settings screens register.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error
 */
function blueworx_mcp_tool_list_site_settings( $args ) {
	$gate = blueworx_mcp_site_admin_error();

	if ( $gate ) {
		return $gate;
	}

	$search = isset( $args['search'] ) && is_scalar( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
	$group  = isset( $args['group'] ) && is_scalar( $args['group'] ) ? trim( (string) $args['group'] ) : '';
	$rows   = array();
	$total  = 0;

	foreach ( blueworx_mcp_registered_settings() as $name => $setting ) {
		if ( ( '' !== $search && false === strpos( strtolower( $name ), $search ) ) || ( '' !== $group && ( $setting['group'] ?? '' ) !== $group ) ) {
			continue;
		}

		++$total;

		if ( count( $rows ) >= 200 ) {
			continue;
		}

		$value = blueworx_mcp_setting_secret( $name )
			? '(hidden)'
			: blueworx_mcp_surecart_scrub( get_option( $name, $setting['default'] ?? null ) );

		$rows[] = array(
			'name'        => $name,
			'group'       => (string) ( $setting['group'] ?? '' ),
			'type'        => (string) ( $setting['type'] ?? 'string' ),
			'description' => (string) ( $setting['description'] ?? '' ),
			'value'       => $value,
		);
	}

	$out = array(
		'settings' => $rows,
		'total'    => $total,
	);

	if ( $total > count( $rows ) ) {
		$out['note'] = 'Only the first ' . count( $rows ) . ' are shown. Narrow it with search or group.';
	}

	return $out;
}

/**
 * Turns a value into the type an option was registered with.
 *
 * @param mixed  $value Value given.
 * @param string $type  Registered type.
 * @return mixed|WP_Error The value, or why it does not fit.
 */
function blueworx_mcp_setting_value( $value, $type ) {
	switch ( $type ) {
		case 'boolean':
			if ( is_bool( $value ) ) {
				return $value;
			}

			$word = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';

			if ( in_array( $word, array( 'true', '1', 'yes', 'on' ), true ) ) {
				return true;
			}

			if ( in_array( $word, array( 'false', '0', 'no', 'off', '' ), true ) ) {
				return false;
			}

			return new WP_Error( 'invalid_value', 'This setting is yes or no: give true or false.' );

		case 'integer':
		case 'number':
			if ( ! is_numeric( $value ) ) {
				return new WP_Error( 'invalid_value', 'This setting is a number.' );
			}

			return 'integer' === $type ? (int) $value : $value + 0;

		case 'array':
		case 'object':
			return is_array( $value ) ? $value : new WP_Error( 'invalid_value', 'This setting holds an object or a list, so give one.' );
	}

	if ( is_scalar( $value ) ) {
		return (string) $value;
	}

	return is_array( $value ) ? $value : new WP_Error( 'invalid_value', 'Give text, a number, true or false, or an object or list.' );
}

/**
 * Tool: set one option a settings screen registered.
 *
 * Only an option that is registered (register_setting()) can be set, which is
 * what makes it part of a settings screen, and update_option() runs the
 * plugin's own sanitiser on the value exactly as when the screen is saved.
 *
 * @param array $args Tool arguments.
 * @return array|WP_Error
 */
function blueworx_mcp_tool_update_site_setting( $args ) {
	$gate = blueworx_mcp_site_admin_error();

	if ( $gate ) {
		return $gate;
	}

	$name     = isset( $args['name'] ) && is_scalar( $args['name'] ) ? trim( (string) $args['name'] ) : '';
	$settings = blueworx_mcp_registered_settings();

	if ( '' === $name || ! isset( $settings[ $name ] ) || ! array_key_exists( 'value', $args ) ) {
		return new WP_Error( 'unknown_setting', 'That is not a settings screen option Claude can set. list_site_settings shows the ones it can.' );
	}

	$value = blueworx_mcp_setting_value( $args['value'], (string) ( $settings[ $name ]['type'] ?? 'string' ) );

	if ( is_wp_error( $value ) ) {
		return $value;
	}

	$before = get_option( $name, null );

	update_option( $name, $value );

	$after = get_option( $name, null );
	$out   = array(
		'name'    => $name,
		'changed' => $before !== $after,
	);

	if ( ! blueworx_mcp_setting_secret( $name ) ) {
		$out['value'] = blueworx_mcp_surecart_scrub( $after );
	}

	if ( $out['changed'] ) {
		$out['_log'] = array( 'changed', 'Setting ' . $name );
	}

	return $out;
}
