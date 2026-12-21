<?php
/**
 * Hiding private and thank-you pages from Google: which pages are hidden, what
 * the robots tags and the sitemaps are told, and that SureRank's own choice is
 * respected.
 *
 * Run with: php tests/php/search-visibility-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

require __DIR__ . '/stubs.php';

$GLOBALS['filters']  = array();
$GLOBALS['singular'] = 0;
$GLOBALS['meta']     = array();
$GLOBALS['paths']    = array();
$GLOBALS['parents']  = array();
$GLOBALS['marked']   = array();
$GLOBALS['missing']  = array();
$GLOBALS['types']    = array();

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return true;
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][ $hook ] = $callback;
	return true;
}

function sanitize_title( $title ) {
	return strtolower( trim( preg_replace( '/[^A-Za-z0-9-]+/', '-', (string) $title ), '-' ) );
}

function wp_parse_id_list( $list ) {
	if ( ! is_array( $list ) ) {
		$list = preg_split( '/[\s,]+/', (string) $list );
	}

	return array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) );
}

function absint( $value ) {
	return abs( (int) $value );
}

function is_singular() {
	return $GLOBALS['singular'] > 0;
}

function is_home() {
	return ! empty( $GLOBALS['home'] );
}

function is_front_page() {
	return ! empty( $GLOBALS['front'] );
}

function get_queried_object_id() {
	return $GLOBALS['singular'];
}

function get_post_types( $args = array() ) {
	return array(
		'post'       => 'post',
		'page'       => 'page',
		'attachment' => 'attachment',
	);
}

function get_post_meta( $post_id, $key, $single = false ) {
	return isset( $GLOBALS['meta'][ $post_id ] ) ? $GLOBALS['meta'][ $post_id ] : '';
}

function get_post_type( $post_id ) {
	if ( in_array( $post_id, $GLOBALS['missing'], true ) ) {
		return false;
	}

	return isset( $GLOBALS['types'][ $post_id ] ) ? $GLOBALS['types'][ $post_id ] : 'page';
}

function get_post_stati() {
	return array( 'publish', 'draft', 'trash', 'auto-draft' );
}

function get_post_ancestors( $post_id ) {
	return isset( $GLOBALS['parents'][ $post_id ] ) ? $GLOBALS['parents'][ $post_id ] : array();
}

function get_page_by_path( $path ) {
	return isset( $GLOBALS['paths'][ $path ] ) ? (object) array( 'ID' => $GLOBALS['paths'][ $path ] ) : null;
}

/**
 * Stands in for the page query: children of the given parents, or the marked pages.
 *
 * @param array $args The query.
 * @return array
 */
function get_posts( $args ) {
	if ( isset( $args['post_parent__in'] ) ) {
		$found = array();

		foreach ( $GLOBALS['parents'] as $id => $ancestors ) {
			if ( $ancestors && in_array( $ancestors[0], $args['post_parent__in'], true ) ) {
				$found[] = $id;
			}
		}

		return $found;
	}

	return $GLOBALS['marked'];
}

require dirname( __DIR__, 2 ) . '/includes/search-visibility.php';

$GLOBALS['options']['surecart_checkout_page_id']           = 11;
$GLOBALS['options']['surecart_cart_page_id']               = 12;
$GLOBALS['options']['surecart_dashboard_page_id']          = 13;
$GLOBALS['options']['surecart_order-confirmation_page_id'] = 14;
$GLOBALS['options']['surecart_saved_items_page_id']        = 16;
$GLOBALS['paths']['saved-items']                           = 15;
$GLOBALS['parents']                                        = array(
	21 => array( 13 ),
	22 => array( 21, 13 ),
	23 => array( 22, 21, 13 ),
	24 => array( 23, 22, 21, 13 ),
	25 => array( 24, 23, 22, 21, 13 ),
	26 => array( 25, 24, 23, 22, 21, 13 ),
	27 => array( 26, 25, 24, 23, 22, 21, 13 ),
	40 => array( 11 ),
	30 => array(),
);

// --- A saved choice is only ever one of the known ones ---------------------------------

check( 'hide is kept', blueworx_search_visibility_clean( 'hide' ), 'hide' );
check( 'thank-you is kept', blueworx_search_visibility_clean( 'thank-you' ), 'thank-you' );
check( 'anything else is the default', blueworx_search_visibility_clean( 'nonsense' ), '' );
check( 'an array is the default', blueworx_search_visibility_clean( array( 'hide' ) ), '' );
check( 'attachments cannot be marked', blueworx_search_visibility_post_types(), array( 'post', 'page' ) );

// --- Which pages are hidden by themselves ----------------------------------------------

$system = blueworx_search_system_pages();
check( 'the store pages and the saved items page from the SureCart setting are found', array_keys( $system ), array( 11, 12, 13, 14, 16 ) );
check( 'an unrelated page that has the saved items address is not hidden', isset( $system[15] ), false );
$GLOBALS['types'][16] = 'post';
check( 'a post named as the saved items page is not it, so the address is used', isset( blueworx_search_system_pages()[15] ) && ! isset( blueworx_search_system_pages()[16] ), true );
$GLOBALS['types']                                   = array();
$GLOBALS['paths']['my-own-page']                    = 17;
$GLOBALS['filters']['blueworx_search_system_slugs'] = static function ( $slugs ) {
	return array_merge( $slugs, array( 'my-own-page' ) );
};
check( 'an address a site added itself still counts when the setting names a page', isset( blueworx_search_system_pages()[17] ) && ! isset( blueworx_search_system_pages()[15] ), true );
unset( $GLOBALS['filters']['blueworx_search_system_slugs'], $GLOBALS['paths']['my-own-page'] );
$GLOBALS['missing'] = array( 16 );
check( 'when the setting names a page that is gone, the address is the fallback', isset( blueworx_search_system_pages()[15] ), true );
$GLOBALS['missing'] = array();
$saved_option       = $GLOBALS['options']['surecart_saved_items_page_id'];
unset( $GLOBALS['options']['surecart_saved_items_page_id'] );
check( 'and so it is when the setting is empty', isset( blueworx_search_system_pages()[15] ), true );
$GLOBALS['options']['surecart_saved_items_page_id'] = $saved_option;
$deep = array( 13 );
for ( $level = 100; $level < 260; $level++ ) {
	$GLOBALS['parents'][ $level ] = array_merge( array( $level > 100 ? $level - 1 : 13 ), array( 13 ) );
}
check( 'the sub-pages are found however many levels there are', count( blueworx_search_descendants( array( 13 ) ) ), 167 );
for ( $level = 100; $level < 260; $level++ ) {
	unset( $GLOBALS['parents'][ $level ] );
}
check( 'a page below the account page is hidden too, however deep', blueworx_search_descendants( array( 13 ) ), array( 21, 22, 23, 24, 25, 26, 27 ) );

$GLOBALS['marked'] = array( 30, 31 );
$hidden            = blueworx_search_hidden_ids();
sort( $hidden );
check( 'the sitemap list holds the store pages, the sub-pages of the account and the marked pages, and not a page below the checkout', $hidden, array( 11, 12, 13, 14, 16, 21, 22, 23, 24, 25, 26, 27, 30, 31 ) );

$GLOBALS['options'] = array();
$GLOBALS['paths']   = array();
check( 'a site without SureCart hides nothing by itself', blueworx_search_system_pages(), array() );
check( 'and only the marked pages are listed', blueworx_search_hidden_ids(), array( 30, 31 ) );
$GLOBALS['options']['surecart_checkout_page_id']           = 11;
$GLOBALS['options']['surecart_dashboard_page_id']          = 13;
$GLOBALS['options']['surecart_order-confirmation_page_id'] = 14;
$GLOBALS['marked'] = array();

// --- The page being viewed -------------------------------------------------------------

$GLOBALS['singular'] = 11;
check( 'the checkout is hidden', blueworx_search_current_is_hidden(), true );
check( 'with a reason a person can read', blueworx_search_hidden_reason( 11 ), 'This is the checkout page, so it is always hidden from Google.' );
$GLOBALS['singular'] = 22;
check( 'a page deep below the account page is hidden', blueworx_search_current_is_hidden(), true );
$GLOBALS['singular'] = 27;
check( 'and so is one more than five levels down', blueworx_search_current_is_hidden(), true );
$GLOBALS['singular'] = 40;
check( 'a page below the checkout is an ordinary page', blueworx_search_current_is_hidden(), false );
$GLOBALS['meta'][40] = 'hide';
check( 'and can be hidden by its own choice', blueworx_search_current_is_hidden(), true );
$GLOBALS['meta'][40] = '';
$GLOBALS['singular'] = 22;
check( 'and says why', blueworx_search_hidden_reason( 22 ), 'This page is part of the customer account page, so it is always hidden from Google.' );
$GLOBALS['singular'] = 14;
check( 'the order confirmation is hidden', blueworx_search_current_is_hidden(), true );

$GLOBALS['singular'] = 30;
check( 'an ordinary page is shown', blueworx_search_current_is_hidden(), false );
$GLOBALS['meta'][30] = 'hide';
check( 'a page marked Hide from Google is hidden', blueworx_search_current_is_hidden(), true );
$GLOBALS['meta'][30] = 'thank-you';
check( 'a page marked as a thank-you page is hidden', blueworx_search_current_is_hidden(), true );
check( 'and says so', blueworx_search_hidden_reason( 30 ), 'This page is marked as a thank-you page, so it is hidden from Google.' );
$GLOBALS['meta'][30] = 'junk';
check( 'a bad saved value hides nothing', blueworx_search_current_is_hidden(), false );
$GLOBALS['meta'][30] = '';

$GLOBALS['singular'] = 0;
check( 'a page that is not one post is not hidden', blueworx_search_current_is_hidden(), false );

// The page chosen under Settings > Reading as the posts page.
$GLOBALS['home']                      = true;
$GLOBALS['options']['page_for_posts'] = 50;
check( 'a posts page nobody marked is shown', blueworx_search_current_is_hidden(), false );
$GLOBALS['meta'][50] = 'hide';
check( 'a posts page marked Hide from Google is hidden', blueworx_search_current_is_hidden(), true );
$GLOBALS['front'] = true;
check( 'a front page that lists the posts is not that page', blueworx_search_current_is_hidden(), false );
$GLOBALS['home']  = false;
$GLOBALS['front'] = false;
$GLOBALS['meta']  = array();
unset( $GLOBALS['options']['page_for_posts'] );

// --- WordPress's own robots tag --------------------------------------------------------

$default = array(
	'max-image-preview' => 'large',
);

$GLOBALS['singular'] = 11;
$tag                 = blueworx_search_robots( $default );
check( 'a hidden page is noindex', $tag['noindex'], true );
check( 'with no share-size promise', isset( $tag['max-image-preview'] ), false );
$GLOBALS['singular'] = 30;
check( 'a shown page keeps its tag as it was', blueworx_search_robots( $default ), $default );

// --- SureRank's robots tag -------------------------------------------------------------

$GLOBALS['singular'] = 14;
check( 'SureRank\'s index becomes noindex', blueworx_search_surerank_robots( array( 'index', 'follow' ) ), array( 'follow', 'noindex' ) );
check( 'a page SureRank already noindexes gets no second noindex', blueworx_search_surerank_robots( array( 'noindex', 'follow' ) ), array( 'noindex', 'follow' ) );
$GLOBALS['singular'] = 30;
check( 'a shown page keeps SureRank\'s tag', blueworx_search_surerank_robots( array( 'index', 'follow' ) ), array( 'index', 'follow' ) );

// --- The sitemaps ----------------------------------------------------------------------

$GLOBALS['marked'] = array( 30 );
$excluded          = blueworx_search_surerank_sitemap( array( 99 ) );
sort( $excluded );
check( 'SureRank\'s sitemap keeps what was excluded and adds the hidden pages', $excluded, array( 11, 13, 14, 21, 22, 23, 24, 25, 26, 27, 30, 99 ) );
check( 'a comma list from another plugin is understood', in_array( 7, blueworx_search_surerank_sitemap( '7,8' ), true ), true );

$args = blueworx_search_core_sitemap( array( 'post__not_in' => array( 5 ) ) );
sort( $args['post__not_in'] );
check( 'WordPress\'s sitemap leaves the same pages out', $args['post__not_in'], array( 5, 11, 13, 14, 21, 22, 23, 24, 25, 26, 27, 30 ) );
check( 'and works when nothing was excluded', in_array( 11, blueworx_search_core_sitemap( array() )['post__not_in'], true ), true );

// --- Wiring ----------------------------------------------------------------------------

check( 'WordPress\'s robots tag is hooked', isset( $GLOBALS['hooked']['wp_robots'] ), true );
check( 'SureRank\'s robots list is hooked', isset( $GLOBALS['hooked']['surerank_robots_meta_array'] ), true );
check( 'SureRank\'s sitemap is hooked', isset( $GLOBALS['hooked']['surerank_exclude_posts_from_sitemap'] ), true );
check( 'WordPress\'s sitemap is hooked', isset( $GLOBALS['hooked']['wp_sitemaps_posts_query_args'] ), true );

finish();
