<?php
/**
 * Guest page cache: a signed-out visitor's page gets a cache header, and a
 * signed-in user, a cart, checkout or account page, a cart cookie, a search,
 * a form post and a page that already said "do not cache" never do.
 *
 * Run with: php tests/php/guest-page-cache-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter

require __DIR__ . '/stubs.php';

define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['page'] = array();

/**
 * Whether a conditional tag is true for the page a check set up.
 *
 * @param string $tag Tag name.
 * @return bool
 */
function page_is( $tag ) {
	return in_array( $tag, $GLOBALS['page'], true );
}
function is_user_logged_in() {
	return page_is( 'logged_in' );
}
function is_admin() {
	return page_is( 'admin' );
}
function is_feed() {
	return page_is( 'feed' );
}
function is_search() {
	return page_is( 'search' );
}
function is_404() {
	return page_is( '404' );
}
function is_preview() {
	return page_is( 'preview' );
}
function is_active_widget( $callback = false, $widget_id = false, $id_base = false, $skip_inactive = true ) {
	return page_is( 'recently_viewed_widget' ) && 'woocommerce_recently_viewed_products' === $id_base;
}
function is_customize_preview() {
	return false;
}
function is_robots() {
	return false;
}
function is_embed() {
	return false;
}
function is_singular() {
	return page_is( 'singular' );
}
function post_password_required() {
	return page_is( 'password' );
}
function is_cart() {
	return page_is( 'cart' );
}
function is_checkout() {
	return page_is( 'checkout' );
}
function is_account_page() {
	return page_is( 'account' );
}
function is_wc_endpoint_url() {
	return page_is( 'endpoint' );
}
function is_page() {
	return page_is( 'surecart_checkout' );
}
function get_queried_object_id() {
	return 42;
}
$GLOBALS['hooks'] = array();
function blueworx_feature_enabled( $key ) {
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = array( $callback, $priority );
}
function hooked( $hook, $callback ) {
	foreach ( isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ] : array() as $entry ) {
		if ( $entry[0] === $callback ) {
			return true;
		}
	}
	return false;
}
function wp_unslash( $value ) {
	return $value;
}

require __DIR__ . '/../../includes/guest-page-cache.php';

/**
 * Decides for one request.
 *
 * @param string[] $tags    True conditional tags.
 * @param array    $query   Query string values.
 * @param array    $cookies Cookies.
 * @param string   $method  Request method.
 * @return bool
 */
function decide( $tags, $query = array(), $cookies = array(), $method = 'GET' ) {
	$GLOBALS['page']           = $tags;
	$_GET                      = $query;
	$_COOKIE                   = $cookies;
	$_SERVER['REQUEST_METHOD'] = $method;
	$GLOBALS['options']['surecart_checkout_page_id'] = 42;
	return blueworx_guest_cache_allowed();
}

check( 'a guest on the home page is cached', decide( array() ), true );
check( 'a guest on a single post is cached', decide( array( 'singular' ) ), true );
check( 'a HEAD request is cached', decide( array(), array(), array(), 'HEAD' ), true );
check( 'a form post is not', decide( array(), array(), array(), 'POST' ), false );
check( 'a signed-in user is not', decide( array( 'logged_in' ) ), false );
check( 'the admin is not', decide( array( 'admin' ) ), false );
check( 'a search is not', decide( array( 'search' ) ), false );
check( 'a feed is not', decide( array( 'feed' ) ), false );
check( 'a preview is not', decide( array( 'preview' ) ), false );
check( 'a missing page is not', decide( array( '404' ) ), false );
check( 'a password-protected post is not', decide( array( 'singular', 'password' ) ), false );
check( 'a leftover recently viewed widget entry, with WooCommerce gone, does not stop caching site-wide', decide( array( 'recently_viewed_widget' ) ), true );
eval( 'class WC_Widget_Recently_Viewed {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Stands in for the WooCommerce widget class.
check( 'a site showing WooCommerce recently viewed products is not, whatever cookie a visitor has', decide( array( 'recently_viewed_widget' ) ), false );
check( 'with the widget class there but no such widget in a sidebar, pages are kept', decide( array() ), true );
check( 'the cart is not', decide( array( 'cart' ) ), false );
check( 'the checkout is not', decide( array( 'checkout' ) ), false );
check( 'the account page is not', decide( array( 'account' ) ), false );
check( 'an account endpoint (orders, say) is not', decide( array( 'endpoint' ) ), false );
check( "SureCart's checkout page is not", decide( array( 'surecart_checkout' ) ), false );

check(
	'a utm tag does not stop it',
	decide(
		array(),
		array(
			'utm_source' => 'x',
			'utm_medium' => 'y',
		)
	),
	true
);
check( 'fbclid does not stop it', decide( array(), array( 'fbclid' => 'abc' ) ), true );
check( 'paging does not stop it', decide( array(), array( 'paged' => '2' ) ), true );
check(
	'a shop filter does not stop it',
	decide(
		array(),
		array(
			'filter_colour' => 'red',
			'orderby'       => 'price',
		)
	),
	true
);
check( 'add-to-cart does', decide( array(), array( 'add-to-cart' => '12' ) ), false );
check(
	'a name nobody has vouched for does, even beside a utm tag',
	decide(
		array(),
		array(
			'utm_source' => 'x',
			'token'      => 'abc',
		)
	),
	false
);

check( 'a WooCommerce cart cookie stops it', decide( array(), array(), array( 'woocommerce_items_in_cart' => '1' ) ), false );
check( 'a WooCommerce cart hash cookie stops it', decide( array(), array(), array( 'woocommerce_cart_hash' => 'x' ) ), false );
check( 'a WooCommerce session cookie stops it', decide( array(), array(), array( 'wp_woocommerce_session_abc' => 'x' ) ), false );
check( 'a WooCommerce recently viewed cookie stops it, as the page shows it', decide( array(), array(), array( 'woocommerce_recently_viewed' => '1|2' ) ), false );
check( 'a sign-in cookie stops it', decide( array(), array(), array( 'wordpress_logged_in_abc' => 'x' ) ), false );
check( 'a comment cookie stops it', decide( array(), array(), array( 'comment_author_abc' => 'x' ) ), false );
check( 'a post-password cookie stops it', decide( array(), array(), array( 'wp-postpass_abc' => 'x' ) ), false );
check(
	'an analytics cookie does not',
	decide(
		array(),
		array(),
		array(
			'_ga'          => 'x',
			'_fbp'         => 'y',
			'sbjs_session' => 'z',
		)
	),
	true
);

$GLOBALS['filters']['blueworx_guest_cache_allowed'] = function () {
	return false;
};
check( 'a site can still say no with the filter', decide( array() ), false );
unset( $GLOBALS['filters'] );
check( 'and without it the same page is cached', decide( array() ), true );

// A page that says so late, while it is built, is caught as it is finished.
check( 'a finished page with nothing against it is sent the header', blueworx_guest_cache_finish_wants_header( false, array( 'Content-Type: text/html' ), 200 ), true );
check( 'one that gave another Cache-Control while it was built is not', blueworx_guest_cache_finish_wants_header( false, array( 'Cache-Control: no-store' ), 200 ), false );
check( 'one that set a cookie while it was built is not', blueworx_guest_cache_finish_wants_header( false, array( 'Set-Cookie: session=abc; path=/' ), 200 ), false );
check( 'the header name is read in any case', blueworx_guest_cache_finish_wants_header( false, array( 'set-cookie: a=b' ), 200 ), false );
check( 'a header that only mentions cookie in its value is not a cookie', blueworx_guest_cache_finish_wants_header( false, array( 'X-Note: Set-Cookie: no' ), 200 ), true );
check( 'one already sent is not', blueworx_guest_cache_finish_wants_header( true, array(), 200 ), false );
check( 'one that turned into an error is not', blueworx_guest_cache_finish_wants_header( false, array(), 500 ), false );

// A page with a SureForms form: WordPress's own no-cache line is replaced, any other is not.
$wp_nocache = 'Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private';
/**
 * Stands in for core's own header list, which runs the same filter when it is read.
 *
 * @return array
 */
function wp_get_nocache_headers() {
	blueworx_guest_cache_on_nocache_headers( array() );
	return array( 'Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private' );
}
/**
 * Stands in for core: records who called, as the filter does when nocache_headers() runs.
 *
 * @return void
 */
function nocache_headers() {
	blueworx_guest_cache_on_nocache_headers( isset( $GLOBALS['filtered'] ) ? $GLOBALS['filtered'] : array() );
}
require __DIR__ . '/fixtures/plugins/sureforms/caller.php';
check( 'reading WordPress no-cache value does not count as somebody asking', ( blueworx_guest_cache_wp_nocache_value() && ! blueworx_guest_cache_nocache_origin()['other'] ), true );
check( 'WordPress no-cache headers stop an ordinary page', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 200 ), false );
check( 'a SureForms page is still stopped while nobody has said where the no-cache came from', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 200, true ), false );
sureforms_stand_in_nocache( array() );
check( 'a call from the SureForms plugin folder is noted as SureForms', blueworx_guest_cache_nocache_is_sureforms(), true );
check( 'when only SureForms asked, its no-cache line is replaced', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 200, true ), true );
check( 'but not on a page without a SureForms form', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 200 ), false );
check( 'the same line in another case and spacing counts as WordPress own line', blueworx_guest_cache_has_cache_control( array( 'cache-control:  No-Cache, Must-Revalidate, Max-Age=0, No-Store, Private' ), true ), false );
$GLOBALS['filtered'] = array( 'Cache-Control' => 'private, no-store' );
blueworx_guest_cache_on_nocache_headers_first( array( 'Cache-Control' => 'no-cache' ) );
sureforms_stand_in_nocache( array() );
check( 'a plugin changing the headers on the way is noted, even from the SureForms folder', blueworx_guest_cache_nocache_origin()['other'], true );
check( 'and its header is then never replaced', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 200, true ), false );
unset( $GLOBALS['filtered'] );
nocache_headers();
check( 'a call from anywhere else is noted as another plugin', blueworx_guest_cache_nocache_origin()['other'], true );
check( 'once another plugin asked as well, the opt-out stays', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 200, true ), false );
check( 'another plugin no-store still stops a form page', blueworx_guest_cache_finish_wants_header( false, array( 'Cache-Control: no-store' ), 200, true ), false );
check( 'a form page that set a cookie is not kept', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache, 'Set-Cookie: a=b' ), 200, true ), false );
check( 'a form page that turned into an error is not kept', blueworx_guest_cache_finish_wants_header( false, array( $wp_nocache ), 404, true ), false );
check( 'a form page is kept for an hour', blueworx_guest_cache_control_value( true ), 'public, max-age=0, s-maxage=3600' );
$GLOBALS['filters']['blueworx_guest_cache_ttl'] = function () {
	return 6 * 3600;
};
check( 'a site that lengthens the lifetime keeps an ordinary page longer', blueworx_guest_cache_control_value(), 'public, max-age=0, s-maxage=21600' );
check( 'but a form page never beyond an hour, so its nonce is safe', blueworx_guest_cache_control_value( true ), 'public, max-age=0, s-maxage=3600' );
unset( $GLOBALS['filters'] );

define( 'DONOTCACHEPAGE', true );
check( 'a page that said DONOTCACHEPAGE is not cacheable', decide( array() ), false );
check( 'and a finished page that said so late gets no header', blueworx_guest_cache_finish_wants_header( false, array(), 200 ), false );

check( 'a page that already has a Cache-Control line is left alone', blueworx_guest_cache_has_cache_control( array( 'X-A: 1', 'cache-control: no-store, no-cache' ) ), true );
check( 'no Cache-Control line means ours may go', blueworx_guest_cache_has_cache_control( array( 'X-A: 1', 'Content-Type: text/html' ) ), false );

check( 'the header lets Varnish keep it for an hour and the browser not at all', blueworx_guest_cache_control_value(), 'public, max-age=0, s-maxage=3600' );
$GLOBALS['filters']['blueworx_guest_cache_ttl'] = function () {
	return 999999999;
};
check( 'the server lifetime is capped at twelve hours, before nonces expire', blueworx_guest_cache_ttl(), 43200 );
unset( $GLOBALS['filters'] );

check( 'the header goes out on template_redirect, last', hooked( 'template_redirect', 'blueworx_guest_cache_send' ), true );

finish();
