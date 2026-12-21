<?php // phpcs:disable Squiz.Commenting, Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO, WordPress.Files.FileName, WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.WP.AlternativeFunctions, WordPress.Arrays.ArrayDeclarationSpacing, Generic.Formatting.MultipleStatementAlignment, Generic.CodeAnalysis.UnusedFunctionParameter -- A test script: its stand-ins carry WordPress's own names and signatures, and its checks are plain top-level statements.
/**
 * The rules behind the Client Admin role, without WordPress.
 *
 * Who counts as a Client Admin, who counts as BlueWorx staff, which roles and
 * users a Client Admin may manage, which settings they may save, and which
 * screens and capabilities are shut. That the rules hold on a live site, in the
 * browser and through Claude, is covered by tests/client-admin.spec.js.
 *
 * Run with: php tests/php/client-admin-test.php
 *
 * @package BlueWorxLabs
 */

require __DIR__ . '/stubs.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Same.

$GLOBALS['roles'] = array(
	'administrator'         => array( 'capabilities' => array( 'manage_options' => true, 'install_plugins' => true, 'edit_users' => true, 'edit_sc_products' => true, 'edit_sc_orders' => true, 'surerank_settings' => true, 'edit_posts' => true ) ),
	'blueworx_client_admin' => array( 'capabilities' => array( 'manage_options' => true, 'edit_users' => true ) ),
	'editor'                => array( 'capabilities' => array( 'edit_posts' => true, 'edit_others_posts' => true, 'unfiltered_html' => true ) ),
	'subscriber'            => array( 'capabilities' => array( 'read' => true ) ),
	'sc_shop_manager'       => array( 'capabilities' => array( 'read' => true, 'edit_sc_products' => true ) ),
	'author'                => array( 'capabilities' => array( 'edit_posts' => true, 'publish_posts' => true, 'upload_files' => true ) ),
	// Saved with only "read", as the real ones are: their rights are added while a page loads.
	'blueworx_support'      => array( 'capabilities' => array( 'read' => true ) ),
	'blueworx_external'     => array( 'capabilities' => array( 'read' => true ) ),
);

$GLOBALS['users'] = array();

class WP_User {
	public $ID    = 0;
	public $roles   = array();
	public $allcaps = array();
	public function __construct( $id = 0, $roles = array(), $allcaps = array() ) {
		$this->ID      = $id;
		$this->roles   = $roles;
		$this->allcaps = $allcaps;
	}
}

class WP_Role {
	public $capabilities = array();
	public function __construct( $capabilities ) {
		$this->capabilities = $capabilities;
	}
}

function get_role( $slug ) {
	return isset( $GLOBALS['roles'][ $slug ] ) ? new WP_Role( $GLOBALS['roles'][ $slug ]['capabilities'] ) : null;
}

function get_userdata( $id ) {
	return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function wp_get_current_user() {
	return isset( $GLOBALS['current_user'] ) ? $GLOBALS['current_user'] : new WP_User( 0, array() );
}

function is_multisite() {
	return true;
}

function is_super_admin( $id ) {
	return in_array( (int) $id, (array) ( $GLOBALS['supers'] ?? array() ), true );
}

function blueworx_readonly_roles() {
	return array( 'blueworx_support', 'blueworx_external' );
}
function blueworx_support_role_slug() {
	return 'blueworx_support';
}
function blueworx_external_role_slug() {
	return 'blueworx_external';
}
function get_registered_settings() {
	return array(
		'blogname'         => array( 'show_in_rest' => array( 'name' => 'title' ) ),
		'admin_email'      => array( 'show_in_rest' => array( 'name' => 'email' ) ),
		'default_category' => array( 'show_in_rest' => true ),
		'use_smilies'      => array( 'show_in_rest' => true ),
		'posts_per_page'   => array( 'show_in_rest' => true ),
		'hidden_option'    => array(),
	);
}
function rest_authorization_required_code() {
	return 403;
}
class WP_REST_Request {
	public $route;
	public $method;
	public $params;
	public function __construct( $method, $route, $params = array() ) {
		$this->method = $method;
		$this->route  = $route;
		$this->params = $params;
	}
	public function get_route() {
		return $this->route;
	}
	public function get_method() {
		return $this->method;
	}
	public function get_param( $key ) {
		return $this->params[ $key ] ?? null;
	}
}

function add_filter() {}
function add_action() {}
function sanitize_key( $key ) {
	return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) );
}
function wp_unslash( $value ) {
	return $value;
}

require dirname( __DIR__, 2 ) . '/includes/client-admin.php';

/**
 * Adds a user to the pretend site.
 */
function make_user( $id, $roles, $allcaps = array() ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $roles, $allcaps );

	return $GLOBALS['users'][ $id ];
}

$boss     = make_user( 1, array( 'administrator' ) );
$client   = make_user( 2, array( 'blueworx_client_admin' ) );
$other    = make_user( 3, array( 'blueworx_client_admin' ) );
$editor   = make_user( 4, array( 'editor' ) );
$shop     = make_user( 5, array( 'sc_shop_manager' ) );
$mixed    = make_user( 6, array( 'blueworx_client_admin', 'administrator' ) );
$sub      = make_user( 7, array( 'subscriber' ) );
$support  = make_user( 8, array( 'blueworx_support' ) );
$external = make_user( 9, array( 'blueworx_external' ) );
$author   = make_user( 10, array( 'author' ) );
$powered  = make_user( 11, array( 'author' ), array( 'edit_posts' => true, 'manage_options' => true ) );
$rawhtml  = make_user( 12, array( 'subscriber' ), array( 'read' => true, 'unfiltered_html' => true ) );

check( 'an administrator is not a Client Admin', blueworx_user_is_client_admin( $boss ), false );
check( 'a Client Admin is one', blueworx_user_is_client_admin( $client ), true );
check( 'one is found by id too', blueworx_user_is_client_admin( 2 ), true );
check( 'someone who is both is treated as an administrator', blueworx_user_is_client_admin( $mixed ), false );
check( 'nobody signed in is not one', blueworx_user_is_client_admin( new WP_User( 0, array() ) ), false );
$GLOBALS['current_user'] = $client;
check( 'the signed-in user is the default', blueworx_user_is_client_admin(), true );
$GLOBALS['current_user'] = $boss;
check( 'the signed-in administrator is not', blueworx_user_is_client_admin(), false );

// The staff capability.
$staff = blueworx_staff_capability();
$ask   = function ( $user, $caps ) use ( $staff ) {
	$allcaps = array( 'manage_options' => in_array( 'manage_options', array( 'manage_options' ), true ) );

	return blueworx_staff_grant_capability( $allcaps, array( $staff ), array(), $user )[ $staff ];
};
check( 'an administrator is staff', $ask( $boss, array() ), true );
check( 'a Client Admin is not', $ask( $client, array() ), false );
check( 'both roles is staff', $ask( $mixed, array() ), true );
check( 'someone without manage_options is not', blueworx_staff_grant_capability( array(), array( $staff ), array(), $boss )[ $staff ], false );
check( 'other capabilities are left alone', blueworx_staff_grant_capability( array( 'read' => true ), array( 'read' ), array(), $client ), array( 'read' => true ) );

// Denied capabilities.
$caps = blueworx_client_admin_deny_capabilities( array( 'install_plugins' => true, 'edit_themes' => true, 'unfiltered_html' => true, 'edit_posts' => true, 'import' => true, 'export' => true ), array(), array(), $client );
check( 'plugins cannot be installed', $caps['install_plugins'], false );
check( 'theme files cannot be edited', $caps['edit_themes'], false );
check( 'unfiltered HTML is refused', $caps['unfiltered_html'], false );
check( 'import and export are refused', array( $caps['import'], $caps['export'] ), array( false, false ) );
check( 'editing posts is untouched', $caps['edit_posts'], true );
$caps = blueworx_client_admin_deny_capabilities( array( 'install_plugins' => true ), array(), array(), $boss );
check( 'an administrator keeps every capability', $caps['install_plugins'], true );

// What the role holds.
$held = blueworx_client_admin_caps();
check( 'it can edit posts and pages', in_array( 'edit_posts', $held, true ) && in_array( 'edit_pages', $held, true ), true );
check( 'it can upload media', in_array( 'upload_files', $held, true ), true );
check( 'it can manage users and menus', in_array( 'edit_users', $held, true ) && in_array( 'edit_theme_options', $held, true ), true );
check( 'it can change settings', in_array( 'manage_options', $held, true ), true );
check( 'it takes the shop capabilities the administrator has', in_array( 'edit_sc_products', $held, true ) && in_array( 'edit_sc_orders', $held, true ), true );
check( 'it takes the SEO capabilities the administrator has', in_array( 'surerank_settings', $held, true ), true );
check( 'it never takes a plugin capability', in_array( 'install_plugins', $held, true ), false );
check( 'it never holds unfiltered HTML', in_array( 'unfiltered_html', $held, true ), false );
check( 'it never holds a theme capability', in_array( 'edit_themes', $held, true ) || in_array( 'switch_themes', $held, true ), false );

// Roles and users a Client Admin may manage.
check( 'not the administrator role', blueworx_client_admin_may_manage_role( 'administrator' ), false );
check( 'not the Client Admin role', blueworx_client_admin_may_manage_role( 'blueworx_client_admin' ), false );
check( 'not the support role, whose rights are only added while a page loads', blueworx_client_admin_may_manage_role( 'blueworx_support' ), false );
check( 'nor the external-viewer role', blueworx_client_admin_may_manage_role( 'blueworx_external' ), false );
check( 'not an editor, who can post unfiltered HTML', blueworx_client_admin_may_manage_role( 'editor' ), false );
check( 'an author', blueworx_client_admin_may_manage_role( 'author' ), true );
check( 'a shop manager', blueworx_client_admin_may_manage_role( 'sc_shop_manager' ), true );
check( 'a subscriber', blueworx_client_admin_may_manage_role( 'subscriber' ), true );

$GLOBALS['current_user'] = $client;
$offered = blueworx_client_admin_editable_roles( array( 'administrator' => 1, 'blueworx_client_admin' => 1, 'blueworx_support' => 1, 'blueworx_external' => 1, 'editor' => 1, 'author' => 1, 'subscriber' => 1, 'sc_shop_manager' => 1 ) );
check( 'the role list offers only what may be given', array_keys( $offered ), array( 'author', 'subscriber', 'sc_shop_manager' ) );
$GLOBALS['current_user'] = $boss;
check( 'an administrator is offered every role', count( blueworx_client_admin_editable_roles( array( 'administrator' => 1, 'editor' => 1 ) ) ), 2 );

check( 'a Client Admin cannot manage an administrator', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 1 ) ), array( 'do_not_allow' ) );
check( 'or delete one', blueworx_client_admin_map_user_caps( array( 'delete_users' ), 'delete_user', 2, array( 1 ) ), array( 'do_not_allow' ) );
check( 'or promote one', blueworx_client_admin_map_user_caps( array( 'promote_users' ), 'promote_user', 2, array( 1 ) ), array( 'do_not_allow' ) );
check( 'or remove one', blueworx_client_admin_map_user_caps( array( 'remove_users' ), 'remove_user', 2, array( 1 ) ), array( 'do_not_allow' ) );
check( 'or manage another Client Admin', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 3 ) ), array( 'do_not_allow' ) );
check( 'or someone who is both', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 6 ) ), array( 'do_not_allow' ) );
check( 'or the support account', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 8 ) ), array( 'do_not_allow' ) );
check( 'or an editor, who can post unfiltered HTML', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 4 ) ), array( 'do_not_allow' ) );
check( 'or delete the external viewer', blueworx_client_admin_map_user_caps( array( 'delete_users' ), 'delete_user', 2, array( 9 ) ), array( 'do_not_allow' ) );
check( 'or an author who was given manage_options on their own account', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 11 ) ), array( 'do_not_allow' ) );
check( 'or a subscriber who was given unfiltered HTML', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 12 ) ), array( 'do_not_allow' ) );
check( 'but can manage an author', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 10 ) ), array( 'edit_users' ) );
check( 'and a subscriber', blueworx_client_admin_map_user_caps( array( 'delete_users' ), 'delete_user', 2, array( 7 ) ), array( 'delete_users' ) );
check( 'and themselves', blueworx_client_admin_map_user_caps( array(), 'edit_user', 2, array( 2 ) ), array() );
check( 'an administrator can manage anyone', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 1, array( 3 ) ), array( 'edit_users' ) );
$GLOBALS['supers'] = array( 7 );
check( 'nobody can touch a network administrator', blueworx_client_admin_map_user_caps( array( 'edit_users' ), 'edit_user', 2, array( 7 ) ), array( 'do_not_allow' ) );
$GLOBALS['supers'] = array();
check( 'other capabilities are not looked at', blueworx_client_admin_map_user_caps( array( 'read' ), 'read', 2, array( 1 ) ), array( 'read' ) );

// Settings.
$GLOBALS['current_user'] = $client;
$groups = array( 'general' => 1, 'reading' => 1, 'discussion' => 1, 'writing' => 1, 'media' => 1, 'permalink' => 1, 'options' => 1, 'surerank' => 1 );
check( 'a Client Admin saves General, Reading and Discussion only', array_keys( blueworx_client_admin_allowed_options( $groups ) ), array( 'general', 'reading', 'discussion' ) );
check( 'the site address stays as it was', blueworx_client_admin_keep_address( 'https://elsewhere.test', 'https://site.test' ), 'https://site.test' );
check( 'a new-user role of Administrator is refused', blueworx_client_admin_keep_default_role( 'administrator', 'subscriber' ), 'subscriber' );
check( 'the admin email stays as it was for a Client Admin', blueworx_client_admin_keep_admin_email( 'new@example.test', 'old@example.test' ), 'old@example.test' );
check( 'one of Client Admin too', blueworx_client_admin_keep_default_role( 'blueworx_client_admin', 'subscriber' ), 'subscriber' );
check( 'the support role is refused', blueworx_client_admin_keep_default_role( 'blueworx_support', 'subscriber' ), 'subscriber' );
check( 'so is the external-viewer role', blueworx_client_admin_keep_default_role( 'blueworx_external', 'subscriber' ), 'subscriber' );
check( 'and an editor', blueworx_client_admin_keep_default_role( 'editor', 'subscriber' ), 'subscriber' );
check( 'but an author is fine', blueworx_client_admin_keep_default_role( 'author', 'subscriber' ), 'author' );
$GLOBALS['current_user'] = $boss;
check( 'an administrator saves every group', count( blueworx_client_admin_allowed_options( $groups ) ), 8 );
check( 'and may change the address', blueworx_client_admin_keep_address( 'https://elsewhere.test', 'https://site.test' ), 'https://elsewhere.test' );
check( 'and may change the admin email', blueworx_client_admin_keep_admin_email( 'new@example.test', 'old@example.test' ), 'new@example.test' );
check( 'and the new-user role', blueworx_client_admin_keep_default_role( 'administrator', 'subscriber' ), 'administrator' );

// The REST settings route.
$GLOBALS['current_user'] = $client;
$guard = function ( $method, $params ) {
	$out = blueworx_client_admin_guard_rest_settings( null, array(), new WP_REST_Request( $method, '/wp/v2/settings', $params ) );

	return is_wp_error( $out ) ? $out->get_error_code() : 'allowed';
};
$guard_route = function ( $method, $route, $params ) {
	$out = blueworx_client_admin_guard_rest_settings( null, array(), new WP_REST_Request( $method, $route, $params ) );

	return is_wp_error( $out ) ? $out->get_error_code() : 'allowed';
};
check( 'a Client Admin may change the title', $guard( 'POST', array( 'title' => 'x' ) ), 'allowed' );
check( 'and the posts per page', $guard( 'POST', array( 'posts_per_page' => 5 ) ), 'allowed' );
check( 'but not the admin email', $guard( 'POST', array( 'email' => 'a@b.test' ) ), 'rest_cannot_edit' );
check( 'nor the default category', $guard( 'PUT', array( 'title' => 'x', 'default_category' => 3 ) ), 'rest_cannot_edit' );
check( 'nor smilies', $guard( 'PATCH', array( 'use_smilies' => false ) ), 'rest_cannot_edit' );
check( 'reading settings is not blocked', $guard( 'GET', array( 'email' => 'a@b.test' ) ), 'allowed' );
check( 'the route in another case is still guarded', $guard_route( 'POST', '/wp/v2/Settings', array( 'email' => 'a@b.test' ) ), 'rest_cannot_edit' );
check( 'so is one with a slash at the end', $guard_route( 'POST', '/WP/V2/SETTINGS/', array( 'use_smilies' => true ) ), 'rest_cannot_edit' );
check( 'other routes are left alone', blueworx_client_admin_guard_rest_settings( null, array(), new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'email' => 'x' ) ) ), null );
$GLOBALS['current_user'] = $boss;
check( 'an administrator changes any of them', $guard( 'POST', array( 'email' => 'a@b.test' ) ), 'allowed' );

// Screens.
$screens = blueworx_client_admin_denied_screens();
foreach ( array( 'plugins.php', 'plugin-install.php', 'themes.php', 'theme-editor.php', 'plugin-editor.php', 'customize.php', 'tools.php', 'import.php', 'export.php', 'site-health.php', 'options-permalink.php' ) as $screen ) {
	check( $screen . ' is closed', in_array( $screen, $screens, true ), true );
}
foreach ( array( 'options-general.php', 'options-reading.php', 'options-discussion.php', 'nav-menus.php', 'users.php', 'upload.php', 'edit.php' ) as $screen ) {
	check( $screen . ' is open', in_array( $screen, $screens, true ), false );
}

// Blocks and the code view.
$GLOBALS['current_user'] = $client;
check( 'the Custom HTML block is taken away', in_array( 'core/html', blueworx_client_admin_allowed_blocks( array( 'core/paragraph', 'core/html' ) ), true ), false );
check( 'the others stay', blueworx_client_admin_allowed_blocks( array( 'core/paragraph', 'core/html' ) ), array( 'core/paragraph' ) );
// On pages and posts the editor guard handles Custom HTML (it lets an existing block be pasted back).
function blueworx_editor_clients_apply( $context ) {
	return ! empty( $context->post->post_type );
}
check( 'on a page the list is left for the editor guard', blueworx_client_admin_allowed_blocks( array( 'core/paragraph', 'core/html' ), (object) array( 'post' => (object) array( 'post_type' => 'page' ) ) ), array( 'core/paragraph', 'core/html' ) );
check( 'in a synced pattern the block is still taken away', blueworx_client_admin_allowed_blocks( array( 'core/paragraph', 'core/html' ), (object) array( 'post' => null ) ), array( 'core/paragraph' ) );
check( 'the code view is closed', blueworx_client_admin_editor_settings( array( 'codeEditingEnabled' => true ) )['codeEditingEnabled'], false );
$GLOBALS['current_user'] = $boss;
check( 'an administrator keeps the Custom HTML block', blueworx_client_admin_allowed_blocks( array( 'core/html' ) ), array( 'core/html' ) );
check( 'and the code view', blueworx_client_admin_editor_settings( array( 'codeEditingEnabled' => true ) )['codeEditingEnabled'], true );

// The switch.
check( 'only the two roles can be switched to', array_keys( blueworx_client_admin_switch_roles() ), array( 'administrator', 'client-admin' ) );
check( 'the page lock follows staff', blueworx_client_admin_page_lock_capability(), 'blueworx_manage_site' );

finish();
