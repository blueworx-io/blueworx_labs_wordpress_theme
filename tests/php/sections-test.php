<?php
/**
 * Starting sections: the list, the markup, and what Claude can list and insert.
 *
 * Checks the sections exist, every block comment in each is opened and closed
 * in order, none types in a colour, font or size, what happens where a site
 * cannot use them, and that list_sections and insert_section answer as they
 * should. Whether the editor accepts each section's markup is
 * tests/sections.spec.js.
 *
 * Run with: php tests/php/sections-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.ClassComment.Missing, Generic.Files.OneObjectStructurePerFile.MultipleFound, WordPress.NamingConventions.PrefixAllGlobals -- Test stand-ins.

require __DIR__ . '/stubs.php';

define( 'BLUEWORX_LABS_PATH', dirname( __DIR__, 2 ) . '/' );
define( 'BLUEWORX_LABS_URL', 'https://example.test/wp-content/themes/blueworx/' );

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function _x( $text, $context, $domain = '' ) {
	return $text;
}
function esc_html_x( $text, $context, $domain = '' ) {
	return htmlspecialchars( $text );
}
function esc_attr_x( $text, $context, $domain = '' ) {
	return htmlspecialchars( $text );
}
function esc_url( $url ) {
	return $url;
}
function esc_attr( $text ) {
	return htmlspecialchars( $text );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function absint( $value ) {
	return abs( (int) $value );
}
function blueworx_feature_enabled( $key ) {
	return $GLOBALS['site_styles'];
}
function blueworx_frame_shows_title( $is_front ) {
	return ! $is_front;
}
function get_page_template_slug( $id ) {
	return $GLOBALS['template'][ $id ] ?? '';
}
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['meta'][ $id ][ $key ] ?? '';
}

class WP_Block_Type_Registry {
	public static function get_instance() {
		return new self();
	}
	public function is_registered( $name ) {
		return ! in_array( $name, $GLOBALS['missing_blocks'], true );
	}
}

define( 'BLUEWORX_LEGAL_TEMPLATE', 'template-legal.php' );

$GLOBALS['template']       = array();
$GLOBALS['site_styles']    = true;
$GLOBALS['missing_blocks'] = array();
$GLOBALS['meta']           = array();
$GLOBALS['pages']          = array();
$GLOBALS['saved']          = array();

function blueworx_mcp_surecart_page_locked_error( $id ) {
	return null;
}
function blueworx_mcp_rest( $method, $route, $params = array() ) {
	$id = (int) substr( $route, strrpos( $route, '/' ) + 1 );

	if ( ! isset( $GLOBALS['pages'][ $id ] ) ) {
		return new WP_Error( 'rest_post_invalid_id', 'Invalid post ID.' );
	}

	if ( 'POST' === $method ) {
		$GLOBALS['pages'][ $id ]['content']['raw'] = $params['content'];
		$GLOBALS['saved'][]                        = $params['content'];
	}

	return $GLOBALS['pages'][ $id ];
}
function blueworx_mcp_shape_item( $item, $full ) {
	return array(
		'id'    => $item['id'],
		'title' => 'A page',
	);
}

require __DIR__ . '/../../includes/sections.php';
require __DIR__ . '/../../includes/mcp/sections.php';

$names = array( 'hero', 'hero-home', 'card-grid', 'faqs', 'call-to-action', 'logo-strip' );

echo "The sections\n";
check( 'five sections and the home page hero, in order', array_keys( blueworx_sections() ), $names );
check( 'a name that is not a section has no markup', blueworx_section_markup( 'carousel' ), '' );
check( 'a path is not a section', blueworx_section_markup( '../sections' ), '' );

foreach ( $names as $name ) {
	$markup = blueworx_section_markup( $name );

	// Every block comment opens and closes in order.
	preg_match_all( '/<!--\s+(\/?)wp:([a-z0-9\/-]+)(?:\s+(\{.*?\}))?\s+(\/?)-->/s', $markup, $found, PREG_SET_ORDER );
	$stack = array();
	$ok    = ! empty( $found );

	foreach ( $found as $comment ) {
		if ( '/' === $comment[4] ) {
			continue; // Self-closing.
		}
		if ( '/' === $comment[1] ) {
			$ok = $ok && array_pop( $stack ) === $comment[2];
		} else {
			$stack[] = $comment[2];
		}
	}

	check( "$name: every block opened is closed", $ok && empty( $stack ), true );
	check( "$name: standard blocks only", count( array_filter( $found, fn( $c ) => false !== strpos( $c[2], '/' ) ) ), 0 );
	check( "$name: no colour typed in", 1 === preg_match( '/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $markup ), false );
	check( "$name: no font or size typed in", 1 === preg_match( '/font-family\s*:|font-size\s*:|"fontSize":"?\d/i', $markup ), false );
	check( "$name: no raw PHP left in the markup", false !== strpos( $markup, '<?php' ), false );
}

$hero = blueworx_section_markup( 'hero' );
$home = blueworx_section_markup( 'hero-home' );

check( 'only the home page hero has a main heading', array_map( fn( $n ) => false !== strpos( blueworx_section_markup( $n ), '<h1' ), $names ), array( false, true, false, false, false, false ) );
check( 'the hero under a page title is an H2', 1 === preg_match( '/<h2 class="wp-block-heading[^>]*has-h1-font-size/', $hero ) && false === strpos( $hero, '"level":1' ), true );
check( 'the home page hero is the H1', false !== strpos( $home, '<!-- wp:heading {"level":1,' ), true );
check( 'the logo strip points at the theme\'s own placeholder', false !== strpos( blueworx_section_markup( 'logo-strip' ), BLUEWORX_LABS_URL . 'assets/img/logo-placeholder.svg' ), true );
check( 'the placeholder logo is in the theme', is_file( BLUEWORX_LABS_PATH . 'assets/img/logo-placeholder.svg' ), true );

echo "\nlist_sections\n";
$list = blueworx_mcp_tool_list_sections( array() );
check( 'lists them all', array_column( $list['sections'], 'name' ), $names );
check( 'no markup unless asked', array_filter( $list['sections'], fn( $s ) => isset( $s['content'] ) ), array() );
$one = blueworx_mcp_tool_list_sections( array( 'names' => array( 'faqs' ) ) );
check( 'markup for the one asked for', isset( $one['sections'][3]['content'] ) && false !== strpos( $one['sections'][3]['content'], 'wp:details' ), true );
check( 'and for no other', isset( $one['sections'][0]['content'] ), false );
check( 'an unknown name is refused', is_wp_error( blueworx_mcp_tool_list_sections( array( 'names' => array( 'carousel' ) ) ) ), true );

echo "\nWhat a site cannot use\n";
$GLOBALS['missing_blocks'] = array( 'core/details' );
check( 'without the Details block the FAQs are left out', array_keys( blueworx_sections() ), array( 'hero', 'hero-home', 'card-grid', 'call-to-action', 'logo-strip' ) );
check( 'and cannot be asked for', is_wp_error( blueworx_mcp_tool_list_sections( array( 'names' => array( 'faqs' ) ) ) ), true );
$GLOBALS['missing_blocks'] = array();
$GLOBALS['site_styles']    = false;
check( 'with Site styles off, no sections', blueworx_sections(), array() );
check( 'and no markup', blueworx_section_markup( 'hero' ), '' );
$off = blueworx_mcp_tool_list_sections( array() );
check( 'Claude is told why', is_wp_error( $off ) && 'sections_unavailable' === $off->get_error_code() && false !== strpos( $off->get_error_message(), 'Site styles' ), true );
$off = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 7,
		'sections' => array( 'hero' ),
	)
);
check( 'and cannot insert', is_wp_error( $off ) && 'sections_unavailable' === $off->get_error_code(), true );
$GLOBALS['site_styles'] = true;

echo "\ninsert_section\n";
$GLOBALS['pages'][7] = array(
	'id'      => 7,
	'content' => array( 'raw' => '' ),
);
$out                 = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 7,
		'sections' => array( 'hero', 'faqs' ),
	)
);
check( 'inserted, in order', $out['inserted'], array( 'hero', 'faqs' ) );
check( 'an empty page is just the sections', $GLOBALS['pages'][7]['content']['raw'], blueworx_section_markup( 'hero' ) . "\n\n" . blueworx_section_markup( 'faqs' ) );
check( 'the answer says what was done, for the changelog', $out['_log'], array( 'updated', 'page #7 A page (added hero, faqs)' ) );
check( 'a normal page gets no warning', isset( $out['warning'] ), false );

blueworx_mcp_tool_insert_section(
	array(
		'id'       => 7,
		'sections' => array( 'call-to-action' ),
	)
);
check( 'added after what is there by default', 0 === strpos( $GLOBALS['pages'][7]['content']['raw'], blueworx_section_markup( 'hero' ) ) && substr( $GLOBALS['pages'][7]['content']['raw'], -strlen( blueworx_section_markup( 'call-to-action' ) ) ) === blueworx_section_markup( 'call-to-action' ), true );

blueworx_mcp_tool_insert_section(
	array(
		'id'       => 7,
		'sections' => array( 'logo-strip' ),
		'position' => 'start',
	)
);
check( 'or before it', 0 === strpos( $GLOBALS['pages'][7]['content']['raw'], blueworx_section_markup( 'logo-strip' ) ), true );

$before   = count( $GLOBALS['saved'] );
$refusals = array(
	'no sections given'                            => array( 7, array() ),
	'an unknown section'                           => array( 7, array( 'hero', 'carousel' ) ),
	'a page that is not there'                     => array( 99, array( 'hero' ) ),
	'a negative ID (not page 7)'                   => array( -7, array( 'hero' ) ),
	'an ID of zero'                                => array( 0, array( 'hero' ) ),
	'an ID that is not a number'                   => array( 'seven', array( 'hero' ) ),
	'a fractional ID (not page 7)'                 => array( 7.9, array( 'hero' ) ),
	'a fractional ID as text'                      => array( '7.9', array( 'hero' ) ),
	'an ID in scientific form'                     => array( '7e0', array( 'hero' ) ),
	'the home hero twice'                          => array( 8, array( 'hero-home', 'hero-home' ) ),
	'the hero twice'                               => array( 7, array( 'hero', 'hero' ) ),
	'both heroes'                                  => array( 7, array( 'hero', 'hero-home' ) ),
	'an ID too big for a number'                   => array( '9223372036854775808', array( 'hero' ) ),
	'a huge number as a float'                     => array( 1.0e30, array( 'hero' ) ),
	'the home hero on a page that shows its title' => array( 7, array( 'hero-home' ) ),
);

foreach ( $refusals as $label => $call ) {
	$refused = blueworx_mcp_tool_insert_section(
		array(
			'id'       => $call[0],
			'sections' => $call[1],
		)
	);
	check( "$label is refused", is_wp_error( $refused ), true );
}

check( 'nothing was saved by the refusals', count( $GLOBALS['saved'] ), $before );

echo "\nThe hero that fits the page\n";
$GLOBALS['pages'][8]                 = array(
	'id'      => 8,
	'content' => array( 'raw' => '' ),
);
$GLOBALS['options']['show_on_front'] = 'page';
$GLOBALS['options']['page_on_front'] = 8;
$home_page                           = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 8,
		'sections' => array( 'hero-home', 'card-grid' ),
	)
);
check( 'the front page takes the home hero', $home_page['inserted'] ?? null, array( 'hero-home', 'card-grid' ) );
$GLOBALS['pages'][8]['content']['raw'] = '';
$plain_hero                            = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 8,
		'sections' => array( 'hero' ),
	)
);
check( 'and not the plain one, which would leave it without a main heading', is_wp_error( $plain_hero ) && 'hero_needs_home' === $plain_hero->get_error_code(), true );
$GLOBALS['pages'][9]                 = array(
	'id'      => 9,
	'content' => array( 'raw' => '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Already here</h1><!-- /wp:heading -->' ),
);
$GLOBALS['options']['page_on_front'] = 9;
$has_h1                              = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 9,
		'sections' => array( 'hero' ),
	)
);
check( 'a front page that already has a main heading takes the plain hero', $has_h1['inserted'] ?? null, array( 'hero' ) );
$second_h1 = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 9,
		'sections' => array( 'hero-home' ),
	)
);
check( 'and is refused the home hero, which would be a second', is_wp_error( $second_h1 ) && 'hero_home_not_here' === $second_h1->get_error_code(), true );

$GLOBALS['pages'][10]                = array(
	'id'      => 10,
	'content' => array( 'raw' => '' ),
);
$GLOBALS['options']['page_on_front'] = 10;
$GLOBALS['template'][10]             = 'template-legal.php';
$legal                               = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 10,
		'sections' => array( 'hero-home' ),
	)
);
check( 'the Legal template draws its title even on the front page, so no home hero', is_wp_error( $legal ) && 'hero_home_not_here' === $legal->get_error_code(), true );
$GLOBALS['options']['page_on_front'] = 8;

$saved_before = count( $GLOBALS['saved'] );
$twice        = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 8,
		'sections' => array( 'hero-home', 'hero-home' ),
	)
);
check( 'two heroes in one request are refused, even on a page that has no main heading', is_wp_error( $twice ) && 'one_hero' === $twice->get_error_code() && count( $GLOBALS['saved'] ) === $saved_before, true );

check( 'a whole number as text is a page ID', blueworx_mcp_sections_page_id( ' 7 ' ), 7 );
check( 'and a whole number as a float', blueworx_mcp_sections_page_id( 7.0 ), 7 );

echo "\nAn Elementor page\n";
$GLOBALS['meta'][7]['_elementor_edit_mode'] = 'builder';
$elementor                                  = blueworx_mcp_tool_insert_section(
	array(
		'id'       => 7,
		'sections' => array( 'faqs' ),
	)
);
check( 'is warned that visitors will not see the sections', isset( $elementor['warning'] ) && false !== strpos( $elementor['warning'], 'Elementor' ), true );

$tools                     = array_column( blueworx_mcp_sections_tool_definitions(), 'name' );
$GLOBALS['missing_blocks'] = array( 'core/details' );
$offered                   = blueworx_mcp_sections_tool_definitions()[1]['inputSchema']['properties']['sections']['items']['enum'];
check( 'a section this site cannot use is not offered to Claude', in_array( 'faqs', $offered, true ), false );
$example = blueworx_mcp_sections_tool_definitions()[1]['inputSchema']['properties']['sections']['description'];
check( 'and the example does not name it', false !== strpos( $example, 'faqs' ), false );
$GLOBALS['missing_blocks'] = array();
$GLOBALS['site_styles']    = false;
$none                      = blueworx_mcp_sections_tool_definitions()[1]['inputSchema']['properties']['sections']['items'];
check( 'with Site styles off no section names are offered', isset( $none['enum'] ), false );
$GLOBALS['site_styles'] = true;

check( 'both tools are described', $tools, array( 'list_sections', 'insert_section' ) );
check( 'and both have a handler', array_keys( blueworx_mcp_sections_tool_handlers() ), $tools );

finish();
