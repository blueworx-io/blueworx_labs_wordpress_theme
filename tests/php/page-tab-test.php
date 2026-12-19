<?php
/**
 * The page editor's Page tab, tidied for clients.
 *
 * Run with: php tests/php/page-tab-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

$GLOBALS['can_manage']   = false;
$GLOBALS['client_admin'] = false;
$GLOBALS['signed_in']    = true;
$GLOBALS['pagenow']      = 'admin-ajax.php';
$GLOBALS['unregistered'] = array();

$_GET['blueworx_page_editor'] = '1';

function is_user_logged_in() {
	return $GLOBALS['signed_in'];
}
function current_user_can( $cap ) {
	// A Client Admin holds manage_options too, but is not staff.
	if ( 'manage_options' === $cap ) {
		return $GLOBALS['can_manage'] || $GLOBALS['client_admin'];
	}
	return 'blueworx_manage_site' === $cap && $GLOBALS['can_manage'];
}
function blueworx_staff_capability() {
	return 'blueworx_manage_site';
}
function wp_unslash( $value ) {
	return $value;
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function wp_unregister_entity_actions( $kind, $name, $ids = null ) {
	$GLOBALS['unregistered'][] = array( $kind, $name, $ids );
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

/**
 * Records what the filter asks the container to remove.
 */
class Fake_View_Config {
	/**
	 * What the filter asked to remove, and at which schema version.
	 *
	 * @var array|null
	 */
	public $removed = null;
	public function remove( array $spec, int $version ) {
		$this->removed = array( $spec, $version );
		return $this;
	}
}

require __DIR__ . '/../../includes/page-tab.php';

echo "What clients do not see\n";
check( 'fields', blueworx_page_tab_hidden_fields(), array( 'template', 'discussion', 'author', 'slug', 'parent' ) );
check( 'panels', blueworx_page_tab_hidden_panels(), array( 'template', 'discussion-panel', 'post-link', 'page-attributes' ) );
check( 'featured image and excerpt are never hidden', array_intersect( array( 'featured_media', 'excerpt', 'status', 'date', 'featured-image', 'post-excerpt', 'post-status' ), array_merge( blueworx_page_tab_hidden_fields(), blueworx_page_tab_hidden_panels() ) ), array() );

check( 'the slug row is found as Slug, URL and Link (the name WordPress 6.6 to 7.0 use on the front page)', array_values( array_intersect( array( 'Slug', 'URL', 'Link' ), blueworx_page_tab_hidden_row_labels() ) ), array( 'Slug', 'URL', 'Link' ) );
check( 'the Order menu item is hidden by its label', blueworx_page_tab_hidden_menu_items(), array( 'Order' ) );

echo "\nA client\n";
$data = new Fake_View_Config();
check( 'gets the tidy tab', blueworx_page_tab_applies(), true );
check( 'the form is handed back', blueworx_page_tab_filter_form( $data ), $data );
check( 'the hidden fields are removed, at schema version 1', $data->removed, array( array( 'form' => array( 'fields' => blueworx_page_tab_hidden_fields() ) ), 1 ) );

blueworx_page_tab_filter_actions();
check( 'the Order action is unregistered', $GLOBALS['unregistered'], array( array( 'postType', 'page', array( 'order-pages' ) ) ) );

echo "\nThe preloaded answers\n";
$paths   = array( '/wp/v2/types', '/wp/v2/view-config?kind=postType&name=page&_fields=form', array( '/wp/v2/pages', 'OPTIONS' ), '/wp/v2/entity-actions?kind=postType&name=page' );
$context = (object) array( 'post' => (object) array( 'post_type' => 'page' ) );
check(
	'a client gets the form and actions paths marked, once each',
	blueworx_page_tab_preload_paths( $paths, $context ),
	array( '/wp/v2/types', '/wp/v2/view-config?kind=postType&name=page&_fields=form&blueworx_page_editor=1', array( '/wp/v2/pages', 'OPTIONS' ), '/wp/v2/entity-actions?kind=postType&name=page&blueworx_page_editor=1' )
);
check( 'a path with no query gets the marker started', blueworx_page_tab_preload_paths( array( '/wp/v2/entity-actions' ), $context ), array( '/wp/v2/entity-actions?blueworx_page_editor=1' ) );
check( 'a post is left alone', blueworx_page_tab_preload_paths( $paths, (object) array( 'post' => (object) array( 'post_type' => 'post' ) ) ), $paths );
check( 'no post, no change', blueworx_page_tab_preload_paths( $paths, null ), $paths );
$GLOBALS['can_manage'] = true;
check( 'an administrator gets the paths as they are', blueworx_page_tab_preload_paths( $paths, $context ), $paths );
$GLOBALS['can_manage'] = false;

echo "\nA client in the Site Editor\n";
// The Site Editor's script never adds the header, and a referrer is not used.
unset( $_GET['blueworx_page_editor'] );
$_SERVER['HTTP_REFERER'] = 'http://example.test/wp-admin/post.php?post=4&action=edit';
$data                    = new Fake_View_Config();
$GLOBALS['unregistered'] = array();
blueworx_page_tab_filter_form( $data );
blueworx_page_tab_filter_actions();
check( 'keeps Quick Edit fields, whatever the referrer says', $data->removed, null );
check( 'keeps the Order action', $GLOBALS['unregistered'], array() );
unset( $_SERVER['HTTP_REFERER'] );
blueworx_page_tab_filter_actions();
check( 'a request with no referrer is not taken for the page editor', $GLOBALS['unregistered'], array() );
$GLOBALS['pagenow'] = 'site-editor.php';
blueworx_page_tab_filter_actions();
check( 'the Site Editor page load is left alone', $GLOBALS['unregistered'], array() );
$GLOBALS['pagenow'] = 'post.php';
blueworx_page_tab_filter_actions();
check( 'the editor page load itself counts as the page editor', count( $GLOBALS['unregistered'] ), 1 );
$GLOBALS['unregistered'] = array();
$GLOBALS['pagenow']      = 'admin-ajax.php';

$_GET['blueworx_page_editor'] = '1';
blueworx_page_tab_filter_actions();
check( 'a request the page editor marks is tidied', count( $GLOBALS['unregistered'] ), 1 );

echo "\nA Client Admin\n";
// Holds manage_options, but is not staff: gets the tidy tab like any client.
$GLOBALS['can_manage']   = false;
$GLOBALS['client_admin'] = true;
$GLOBALS['unregistered'] = array();
$data                    = new Fake_View_Config();
check( 'gets the tidy tab', blueworx_page_tab_applies(), true );
blueworx_page_tab_filter_form( $data );
check( 'the hidden fields are removed', $data->removed, array( array( 'form' => array( 'fields' => blueworx_page_tab_hidden_fields() ) ), 1 ) );
blueworx_page_tab_filter_actions();
check( 'the Order action is unregistered', $GLOBALS['unregistered'], array( array( 'postType', 'page', array( 'order-pages' ) ) ) );
$GLOBALS['client_admin'] = false;
$GLOBALS['unregistered'] = array();

echo "\nAn administrator\n";
$GLOBALS['can_manage'] = true;
$data                  = new Fake_View_Config();
check( 'sees everything', blueworx_page_tab_applies(), false );
blueworx_page_tab_filter_form( $data );
check( 'nothing is removed', $data->removed, null );

echo "\nNobody signed in\n";
$GLOBALS['can_manage'] = false;
$GLOBALS['signed_in']  = false;
check( 'nothing to tidy', blueworx_page_tab_applies(), false );

echo "\nAn older WordPress\n";
$GLOBALS['signed_in'] = true;
check( 'a value that is not the container passes through', blueworx_page_tab_filter_form( array( 'form' => array() ) ), array( 'form' => array() ) );

finish();
