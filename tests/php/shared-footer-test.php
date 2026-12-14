<?php
/**
 * The shared footer and the Spectra headers: the blocks they are built from,
 * what carries across from the old Theme > Header and Theme > Footer screens,
 * and that nothing a site has built is overwritten.
 *
 * Run with: php tests/php/shared-footer-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

define( 'BLUEWORX_LABS_VERSION', '2.40.0' );

$GLOBALS['posts']                       = array();
$GLOBALS['theme_mods']                  = array();
$GLOBALS['post_types']                  = array( 'wp_block' => true );
$GLOBALS['menus']                       = array(
	7 => 'Main',
	9 => 'Foot',
);
$GLOBALS['post_types']['wp_navigation'] = true;
$GLOBALS['feature_on']                  = true;
$GLOBALS['next_id']                     = 100;

/**
 * A post, as far as these checks need one.
 */
class WP_Post {
	/**
	 * The post id.
	 *
	 * @var int
	 */
	public $ID;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_shortcode( $tag, $callback ) {}
function esc_html__( $text, $domain = '' ) {
	return $text;
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES );
}
function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub stands in for it.
}
function home_url( $path = '' ) {
	return 'https://site.test' . $path;
}
function absint( $n ) {
	return abs( (int) $n );
}
function wp_slash( $value ) {
	return $value;
}
/**
 * The options table, as far as the install lock needs it.
 */
class Fake_Wpdb {
	/**
	 * The options table's name.
	 *
	 * @var string
	 */
	public $options = 'wp_options';

	public function suppress_errors( $on = true ) {
		return false;
	}

	public function insert( $table, $row, $formats ) {
		if ( array_key_exists( $row['option_name'], $GLOBALS['options'] ) ) {
			return false;
		}

		$GLOBALS['options'][ $row['option_name'] ] = $row['option_value'];

		return 1;
	}

	public function prepare( $query, $name ) {
		return $name;
	}

	public function get_var( $name ) {
		return $GLOBALS['options'][ $name ] ?? null;
	}

	public function delete( $table, $where, $formats ) {
		if ( ( $GLOBALS['options'][ $where['option_name'] ] ?? null ) !== $where['option_value'] ) {
			return 0;
		}

		unset( $GLOBALS['options'][ $where['option_name'] ] );

		return 1;
	}
}
$GLOBALS['wpdb'] = new Fake_Wpdb();
function wp_cache_delete( $key, $group = '' ) {
	return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = true ) {
	if ( array_key_exists( $key, $GLOBALS['options'] ) ) {
		return false;
	}

	$GLOBALS['options'][ $key ] = $value;

	return true;
}
function wp_load_alloptions( $force = false ) {
	return $GLOBALS['options'];
}
function delete_option( $key ) {
	unset( $GLOBALS['options'][ $key ] );
}
function get_theme_mod( $name, $default = false ) {
	return $GLOBALS['theme_mods'][ $name ] ?? $default;
}
function blueworx_feature_enabled( $key ) {
	return $GLOBALS['feature_on'];
}
function is_nav_menu( $id ) {
	return isset( $GLOBALS['menus'][ $id ] );
}
function wp_get_nav_menu_object( $id ) {
	return isset( $GLOBALS['menus'][ $id ] ) ? (object) array(
		'term_id' => $id,
		'name'    => $GLOBALS['menus'][ $id ],
	) : false;
}
function post_type_exists( $type ) {
	return ! empty( $GLOBALS['post_types'][ $type ] );
}
function get_post_type( $id ) {
	return $GLOBALS['posts'][ $id ]['post_type'] ?? false;
}
function get_posts( $args ) {
	$ids = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( $post['post_type'] !== $args['post_type'] ) {
			continue;
		}

		if ( isset( $args['post_status'] ) && 'publish' === $args['post_status'] && 'publish' !== ( $post['post_status'] ?? 'publish' ) ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) && ( $post['meta_input'][ $args['meta_key'] ] ?? null ) !== $args['meta_value'] ) {
			continue;
		}

		$ids[] = $id;
	}

	return $ids;
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['posts'][ $id ]['meta_input'][ $key ] = $value;
	return true;
}
function shortcode_exists( $tag ) {
	return ! empty( $GLOBALS['shortcodes'][ $tag ] );
}
function do_shortcode( $content ) {
	return 'SHORTCODE:' . $content;
}
function wp_insert_post( $post ) {
	if ( ! empty( $GLOBALS['insert_fails'] ) ) {
		return new WP_Error( 'db', 'Could not save' );
	}

	$id                      = ++$GLOBALS['next_id'];
	$GLOBALS['posts'][ $id ] = $post;

	return $id;
}

/**
 * Stands in for the converter WordPress ships: a menu becomes block markup.
 */
class WP_Classic_To_Block_Menu_Converter {
	public static function convert( $menu ) {
		return '<!-- wp:navigation-link {"label":"Item ' . (int) $menu->term_id . '"} /-->';
	}
}

require __DIR__ . '/../../includes/frame.php';
require __DIR__ . '/../../includes/frame-migration.php';
require __DIR__ . '/../../includes/shared-footer.php';
require __DIR__ . '/../../includes/spectra-headers.php';

/**
 * A yes-or-no check.
 *
 * @param string $label What is being checked.
 * @param bool   $cond  Whether it held.
 * @return void
 */
function ok( $label, $cond ) {
	check( $label, (bool) $cond, true );
}

// ── The footer's blocks ───────────────────────────────────────────────────

$standard = blueworx_footer_blocks( 'standard', true, 509 );
ok( 'the standard footer holds the site name and tagline', false !== strpos( $standard, '<!-- wp:site-title {"level":0} /-->' ) && false !== strpos( $standard, 'wp:site-tagline' ) );
ok( 'the standard footer has its menu', false !== strpos( $standard, '<!-- wp:navigation {"ref":509,"overlayMenu":"never","className":"blueworx-footer__menu"} /-->' ) );
ok( 'the standard footer has the BlueWorx credit', false !== strpos( $standard, '<a href="https://blueworx.io/">Website by BlueWorx</a>' ) );
ok( 'the standard footer draws its changing parts by shortcode', false !== strpos( $standard, '[blueworx_copyright]' ) && false !== strpos( $standard, '[blueworx_legal_links]' ) && false !== strpos( $standard, '[blueworx_social_links]' ) );
ok( 'every group is opened and closed', substr_count( $standard, '<!-- wp:group' ) === substr_count( $standard, '<!-- /wp:group -->' ) );
ok( 'no menu means the site\'s pages', false !== strpos( blueworx_footer_blocks( 'standard', true, 0 ), '<!-- wp:page-list {"className":"blueworx-auto-pages"} /-->' ) );
ok( 'credit off leaves no credit', false === strpos( blueworx_footer_blocks( 'standard', false, 0 ), 'blueworx.io' ) );

$logo = blueworx_footer_blocks( 'logo', true, 0 );
ok( 'the big logo footer is marked', false !== strpos( $logo, 'blueworx-footer blueworx-footer--logo' ) );
ok( 'the big logo footer draws the logo by shortcode', false !== strpos( $logo, '[blueworx_footer_brand]' ) );
ok( 'the big logo footer has the credit and no menu', false !== strpos( $logo, 'blueworx.io' ) && false === strpos( $logo, 'wp:navigation' ) );
ok( 'the big logo footer says all rights reserved', false !== strpos( $logo, '[blueworx_copyright rights="yes"]' ) );

// ── Installing the footer ─────────────────────────────────────────────────

$id = blueworx_footer_install( blueworx_frame_legacy_defaults() );
check( 'a new site gets a footer', $id > 0, true );
check( 'it is a synced pattern', $GLOBALS['posts'][ $id ]['post_type'], 'wp_block' );
check( 'it is published', $GLOBALS['posts'][ $id ]['post_status'], 'publish' );
check( 'its id is kept', blueworx_footer_block_id(), $id );
ok( 'the credit is on by default', false !== strpos( $GLOBALS['posts'][ $id ]['post_content'], 'blueworx.io' ) );

$count = count( $GLOBALS['posts'] );
check( 'a site\'s footer is never overwritten', blueworx_footer_install( array( 'footer_layout' => 'logo' ) ), $id );
check( 'nothing new is made', count( $GLOBALS['posts'] ), $count );

$nav = blueworx_frame_navigation_for_menu( 9 );
check( 'a classic menu becomes one block menu', $nav > 0 && get_post_type( $nav ) === 'wp_navigation', true );
check( 'asking again gives the same one', blueworx_frame_navigation_for_menu( 9 ), $nav );
check( 'no such menu, no block menu', blueworx_frame_navigation_for_menu( 99 ), 0 );

// ── What carries across ───────────────────────────────────────────────────

$GLOBALS['options']                          = array();
$GLOBALS['posts']                            = array();
$GLOBALS['options']['blueworx_design']       = array(
	'header' => 'bold',
	'footer' => 'logo',
);
$GLOBALS['options']['blueworx_frame']        = array(
	'button_label' => 'Book now',
	'button_url'   => '/book/',
	'credit'       => false,
);
$GLOBALS['theme_mods']['nav_menu_locations'] = array(
	'primary' => 7,
	'footer'  => 9,
);

blueworx_frame_legacy_snapshot();
$legacy = blueworx_frame_legacy();
check( 'the header layout carries across', $legacy['header_layout'], 'bold' );
check( 'the footer layout carries across', $legacy['footer_layout'], 'logo' );
check( 'the button carries across', array( $legacy['button_label'], $legacy['button_url'] ), array( 'Book now', '/book/' ) );
check( 'the credit setting carries across', $legacy['credit'], false );
check( 'the menus carry across', array( $legacy['menu_primary'], $legacy['menu_footer'] ), array( 7, 9 ) );

$GLOBALS['options']['blueworx_frame'] = array( 'button_label' => 'Changed' );
blueworx_frame_legacy_snapshot();
check( 'the note is made once', blueworx_frame_legacy()['button_label'], 'Book now' );

$footer_id = blueworx_footer_install( $legacy );
$content   = $GLOBALS['posts'][ $footer_id ]['post_content'];
ok( 'the footer takes the old layout', false !== strpos( $content, 'blueworx-footer--logo' ) );
ok( 'the footer takes the old credit setting', false === strpos( $content, 'blueworx.io' ) );

$GLOBALS['options']['blueworx_frame'] = array(
	'button_label' => 'x',
	'button_url'   => 'javascript:alert(1)',
);
$unsafe                               = blueworx_frame_legacy_read( true );
check( 'an unsafe button link is not carried across', $unsafe['button_url'], '' );

// ── The headers ───────────────────────────────────────────────────────────

$bold = blueworx_spectra_header_blocks( 'bold', 507, 'Book now', 'https://site.test/book/' );
ok( 'the bold header is marked', false !== strpos( $bold, 'blueworx-header blueworx-header--bold' ) );
ok( 'the header has its menu, folding on a phone', false !== strpos( $bold, '<!-- wp:navigation {"ref":507,"overlayMenu":"mobile","className":"blueworx-header__nav"} /-->' ) );
ok( 'the header has its button', false !== strpos( $bold, '<a class="wp-block-button__link wp-element-button" href="https://site.test/book/">Book now</a>' ) );
ok( 'the header carries the shop buttons, as a block', false !== strpos( $bold, '<!-- wp:blueworx/header-actions /-->' ) && false === strpos( $bold, '[blueworx_header_actions]' ) );
ok( 'no button when none is set', false === strpos( blueworx_spectra_header_blocks( 'standard', 0, '', '' ), 'wp:buttons' ) );
ok( 'the standard header is not bold', false === strpos( blueworx_spectra_header_blocks( 'standard', 0, '', '' ), '--bold' ) );

// Without Spectra Pro nothing is made, and it is tried again later.
$GLOBALS['posts'] = array();
check( 'no Spectra Pro: nothing made', blueworx_spectra_headers_install( $legacy ), false );
check( 'no Spectra Pro: no posts', count( $GLOBALS['posts'] ), 0 );
check( 'no Spectra Pro: not marked done', blueworx_spectra_headers_done(), false );

// With it: both layouts, the old one the default.
$GLOBALS['post_types']['spectra_header'] = true;
$GLOBALS['feature_on']                   = true;
check( 'with Spectra Pro: made', blueworx_spectra_headers_install( $legacy ), true );
check( 'both layouts are made', count( get_posts( array( 'post_type' => 'spectra_header' ) ) ), 2 );
check( 'marked done', blueworx_spectra_headers_done(), true );
$default = (int) get_option( BLUEWORX_SPECTRA_DEFAULT_OPTION, 0 );
check( 'the old layout is the default', $GLOBALS['posts'][ $default ]['meta_input'][ BLUEWORX_SPECTRA_LAYOUT_META ], 'bold' );
ok( 'the old button and menu are in it', false !== strpos( $GLOBALS['posts'][ $default ]['post_content'], 'Book now' ) && 1 === preg_match( '/"ref":[0-9]+,"overlayMenu":"mobile"/', $GLOBALS['posts'][ $default ]['post_content'] ) );
check( 'the default flag Spectra reads is set', $GLOBALS['posts'][ $default ]['meta_input'][ BLUEWORX_SPECTRA_DEFAULT_META ], '1' );
check( 'the default header is found', blueworx_spectra_default_header_id(), $default );
check( 'the Spectra Pro listener is told', end( $GLOBALS['actions'] ), array( 'blueworx_spectra_default_header', $default ) );

// Never overwritten, never a second copy.
blueworx_spectra_headers_install( $legacy );
check( 'running again makes nothing new', count( get_posts( array( 'post_type' => 'spectra_header' ) ) ), 2 );

// A site with a published default header of its own keeps it.
$GLOBALS['posts']   = array(
	50 => array(
		'post_type'   => 'spectra_header',
		'post_status' => 'publish',
		'meta_input'  => array( BLUEWORX_SPECTRA_DEFAULT_META => '1' ),
	),
);
$GLOBALS['options'] = array();
blueworx_spectra_headers_install( $legacy );
check( 'a site\'s own header is kept', count( get_posts( array( 'post_type' => 'spectra_header' ) ) ), 3 );
check( 'a site with a default header keeps it', get_option( BLUEWORX_SPECTRA_DEFAULT_OPTION, 0 ), 0 );
check( 'and its default is still its own', blueworx_spectra_default_header_id(), 50 );

// A draft, or a header used on a few pages only, leaves the site-wide slot empty.
$GLOBALS['posts']   = array(
	51 => array(
		'post_type'   => 'spectra_header',
		'post_status' => 'draft',
		'meta_input'  => array( BLUEWORX_SPECTRA_DEFAULT_META => '1' ),
	),
	52 => array(
		'post_type'   => 'spectra_header',
		'post_status' => 'publish',
		'meta_input'  => array(),
	),
);
$GLOBALS['options'] = array();
blueworx_spectra_headers_install( $legacy );
check( 'with only a draft and a page header, the theme\'s header becomes the default', (int) get_option( BLUEWORX_SPECTRA_DEFAULT_OPTION, 0 ) > 0, true );

// A save that fails is tried again, and the old settings are kept until it works.
$GLOBALS['posts']        = array();
$GLOBALS['options']      = array( 'blueworx_frame_legacy' => $legacy );
$GLOBALS['insert_fails'] = true;
check( 'a failed save is not marked done', blueworx_spectra_headers_install( $legacy ), false );
check( 'and is not done', blueworx_spectra_headers_done(), false );
check( 'the lock is let go', array_key_exists( 'blueworx_headers_lock', $GLOBALS['options'] ), false );
$GLOBALS['insert_fails'] = false;
check( 'the next try makes them', blueworx_spectra_headers_install( $legacy ), true );
check( 'with the default set', (int) get_option( BLUEWORX_SPECTRA_DEFAULT_OPTION, 0 ) > 0, true );

// A site that never had the header drawn does not grow one.
$GLOBALS['posts']   = array();
$GLOBALS['options'] = array();
blueworx_spectra_headers_install( array_merge( $legacy, array( 'frame_on' => false ) ) );
check( 'Site styles off: headers made', count( get_posts( array( 'post_type' => 'spectra_header' ) ) ), 2 );
check( 'Site styles off: none is the default', get_option( BLUEWORX_SPECTRA_DEFAULT_OPTION, 0 ), 0 );

// The old settings go once both are made.
$GLOBALS['options']['blueworx_frame_legacy'] = $legacy;
$GLOBALS['options']['blueworx_frame']        = array( 'credit' => true );
blueworx_footer_install( $legacy );
blueworx_frame_legacy_maybe_clear();
check( 'the note is forgotten when both are made', get_option( BLUEWORX_FRAME_LEGACY_OPTION, 'gone' ), 'gone' );
check( 'the old screens\' option goes with it', get_option( 'blueworx_frame', 'gone' ), 'gone' );

// ── One request makes the footer ─────────────────────────────────────────

$GLOBALS['options'] = array( 'blueworx_footer_lock' => (string) time() );
check( 'a request that finds the lock held makes nothing', blueworx_footer_install( array() ), 0 );
$GLOBALS['options'] = array( 'blueworx_footer_lock' => (string) ( time() - 600 ) );
check( 'a lock left by a request that died is taken over', blueworx_footer_install( array() ) > 0, true );
check( 'and let go', array_key_exists( 'blueworx_footer_lock', $GLOBALS['options'] ), false );

// A lock is only let go by the request that holds it.
$mine  = blueworx_install_lock( 'blueworx_test_lock' );
$other = blueworx_install_lock( 'blueworx_test_lock' );
check( 'a held lock is not given twice', array( '' !== $mine, $other ), array( true, '' ) );
blueworx_install_unlock( 'blueworx_test_lock', 'someone-elses-token' );
check( 'a wrong token does not let go', array_key_exists( 'blueworx_test_lock', $GLOBALS['options'] ), true );
blueworx_install_unlock( 'blueworx_test_lock', $mine );
check( 'the holder lets go', array_key_exists( 'blueworx_test_lock', $GLOBALS['options'] ), false );

// ── Automatic menus leave the store out ──────────────────────────────────

$pages = array( (object) array( 'ID' => 1 ), (object) array( 'ID' => 2 ), (object) array( 'ID' => 3 ) );
check( 'the excluded pages are dropped', array_column( blueworx_frame_without_pages( $pages, array( 1, 3 ) ), 'ID' ), array( 2 ) );

$auto_list = array(
	'blockName' => 'core/page-list',
	'attrs'     => array( 'className' => 'blueworx-auto-pages' ),
);
check( 'a marked page list is an automatic menu', blueworx_frame_is_auto_menu( $auto_list ), true );
check(
	'and so is the navigation that holds it',
	blueworx_frame_is_auto_menu(
		array(
			'blockName'   => 'core/navigation',
			'innerBlocks' => array( $auto_list ),
		)
	),
	true
);
check(
	'a page list a site made itself is left alone',
	blueworx_frame_is_auto_menu(
		array(
			'blockName' => 'core/page-list',
			'attrs'     => array(),
		)
	),
	false
);
check(
	'a navigation with a menu is left alone',
	blueworx_frame_is_auto_menu(
		array(
			'blockName' => 'core/navigation',
			'attrs'     => array( 'ref' => 5 ),
		)
	),
	false
);

// ── Spectra's header steps aside when the frame is off ───────────────────

$spectra   = array( new WP_Post(), 'render_spectra_header' );
$callbacks = array(
	10 => array(
		'a' => array( 'function' => $spectra ),
		'b' => array( 'function' => 'blueworx_sso_render_failure_notice' ),
		'c' => array( 'function' => 'spectra_pro_print_header' ),
		'd' => array( 'function' => array( 'Other_Plugin', 'print_banner' ) ),
	),
);
check( 'only Spectra\'s header callbacks are picked out', array_column( blueworx_spectra_header_callbacks( $callbacks ), 1 ), array( $spectra, 'spectra_pro_print_header' ) );

// The callback Spectra Blocks Pro 1.0.9 really adds, by name: an
// SpectraBlocksPro\Extensions\AdvancedMenu object, on wp_body_open at priority 1.
$real = array(
	1  => array( 'r' => array( 'function' => array( 'SpectraBlocksPro\\Extensions\\AdvancedMenu', 'render_frontend_header' ) ) ),
	10 => array( 'f' => array( 'function' => array( 'SpectraBlocksPro\\Extensions\\AdvancedMenu', 'add_body_open_fallback' ) ) ),
);
check( 'the real Spectra Pro header callback is picked out, at its own priority', blueworx_spectra_header_callbacks( $real ), array( array( 1, $real[1]['r']['function'] ) ) );

// ── The footer's changing parts ───────────────────────────────────────────

/**
 * The year, fixed for the checks.
 *
 * @param string $type Format.
 * @return string
 */
function current_time( $type ) {
	return '2026';
}
function get_bloginfo( $what ) {
	return 'Fixture & Co';
}
function shortcode_atts( $pairs, $atts ) {
	return array_merge( $pairs, array_intersect_key( $atts, $pairs ) );
}
check( 'the copyright line', blueworx_copyright_shortcode( array() ), '<span class="blueworx-footer__copyright">© 2026 Fixture &amp; Co</span>' );
check( 'the copyright line with rights', blueworx_copyright_shortcode( array( 'rights' => 'yes' ) ), '<span class="blueworx-footer__copyright">© 2026 Fixture &amp; Co. All rights reserved.</span>' );

finish();
