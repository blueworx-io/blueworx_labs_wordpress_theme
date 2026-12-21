<?php
/**
 * Guest page cache: tells the server's page cache (Varnish on Cloudways) that a
 * signed-out visitor's page may be kept and served again.
 *
 * WordPress sends no cache headers to a guest, so a page cache that waits for
 * them (Cloudways Varnish does) never kept the page and every visit built it
 * from scratch, 3 to 7 seconds on a slow home page. This sends one
 * Cache-Control header, and only when it is certain the page is the same for
 * everybody:
 *
 * - never for a signed-in user, or a visitor with a comment, password or cart cookie;
 * - never on the cart, checkout and account pages (WooCommerce and SureCart), nor
 *   anywhere on a site that shows WooCommerce's "Recently Viewed Products" widget;
 * - never for a search, a login, a preview, a form post or a page that already
 *   said "do not cache" (nocache_headers(), DONOTCACHEPAGE, its own Cache-Control).
 *
 * A page with a SureForms form is kept too, for a signed-out visitor (cache-never.php
 * decides, and the checks above still apply). If SureForms itself sent WordPress's
 * usual no-cache headers, they are replaced here by the public ones, kept for one hour
 * at most so the form's nonce, good for twelve to twenty-four, is still valid when a
 * kept copy is shown. Any other plugin's no-cache is never overridden. Breeze, which
 * keeps pages for a day, is always told not to store such a page.
 *
 * The page cache is emptied by the cache refresh (cache-refresh.php) when a
 * post, comment, menu, widget, theme or plugin changes, and this
 * only runs while that automatic refresh (cache_auto) is on. A change the
 * refresh cannot see (a plugin's own settings) shows once the lifetime, one
 * hour, is up (a product's stock falling when an order is placed is one: a
 * purge per order would empty the cache all day). The visitor's own browser is not allowed to keep a page: it does
 * not notice signing in, and would show the signed-out copy.
 *
 * Tracking tags (utm_*, fbclid and friends) do not stop a page being cached, but
 * Varnish keeps one copy per address, so every different tag is its own copy.
 * A plugin cannot change how Varnish names a copy; that is the Cloudways
 * Varnish "ignore query string" setting, switched on by a person.
 *
 * Which visitor a kept copy is shown to is the page cache's decision, made before
 * WordPress runs: Cloudways Varnish passes a request with a sign-in, cart or
 * session cookie straight to WordPress. The cookie checks here cover the pages
 * WordPress does build. No Vary: Cookie is sent, because it would give every
 * visitor with a different analytics cookie a copy of their own and the cache
 * would stop saving anything. On a page cache that does not bypass on those
 * cookies, leave this switch off.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How long the server's page cache may keep a page, in seconds.
 *
 * Never more than twelve hours: the nonces inside a signed-out page (forms,
 * guest REST and AJAX calls) stop working after twelve to twenty-four.
 *
 * @return int Seconds, 60 to twelve hours.
 */
function blueworx_guest_cache_ttl() {
	$ttl = (int) apply_filters( 'blueworx_guest_cache_ttl', HOUR_IN_SECONDS );

	return max( 60, min( 12 * HOUR_IN_SECONDS, $ttl ) );
}

/**
 * How long a visitor's own browser may keep a page, in seconds.
 *
 * None by default: a purge empties the server's cache but not a browser's, and
 * a browser does not notice its user signing in.
 *
 * @return int Seconds, 0 to ten minutes.
 */
function blueworx_guest_cache_browser_ttl() {
	return max( 0, min( 600, (int) apply_filters( 'blueworx_guest_cache_browser_ttl', 0 ) ) );
}

/**
 * The Cache-Control value a cacheable guest page is sent.
 *
 * @param bool $form_page True for a page with a form: kept for one hour at most.
 * @return string Header value.
 */
function blueworx_guest_cache_control_value( $form_page = false ) {
	$ttl = blueworx_guest_cache_ttl();

	if ( $form_page ) {
		$ttl = min( $ttl, HOUR_IN_SECONDS );
	}

	return sprintf( 'public, max-age=%d, s-maxage=%d', blueworx_guest_cache_browser_ttl(), $ttl );
}

/**
 * Whether a query-string name only tags a visit and changes nothing on the page.
 *
 * @param string $name Parameter name.
 * @return bool True for utm_*, fbclid and the other ad and email click tags.
 */
function blueworx_guest_cache_is_tracking_arg( $name ) {
	$name = strtolower( (string) $name );

	if ( 0 === strpos( $name, 'utm_' ) ) {
		return true;
	}

	$tags = (array) apply_filters(
		'blueworx_guest_cache_tracking_args',
		array( 'fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'twclid', 'ttclid', 'li_fat_id', 'yclid', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl', 'gad_source', 'srsltid' )
	);

	return in_array( $name, array_map( 'strtolower', array_map( 'strval', $tags ) ), true );
}

/**
 * Whether a query-string name is one that leaves a page the same for everybody.
 *
 * Anything not named here is left uncached, as it is today, so a page that
 * reads some other name (a token, a coupon, a form's own state) is never kept.
 *
 * @param string $name Parameter name.
 * @return bool True for a paging, language or shop filter name.
 */
function blueworx_guest_cache_is_safe_arg( $name ) {
	$name = strtolower( (string) $name );

	if ( 0 === strpos( $name, 'filter_' ) || 0 === strpos( $name, 'query_type_' ) ) {
		return true;
	}

	$safe = (array) apply_filters(
		'blueworx_guest_cache_query_args',
		array( 'paged', 'page', 'cpage', 'p', 'page_id', 'cat', 'tag', 'lang', 'orderby', 'order', 'min_price', 'max_price', 'product_cat', 'product_tag', 'rating_filter', 'product-page' )
	);

	return in_array( $name, array_map( 'strtolower', array_map( 'strval', $safe ) ), true );
}

/**
 * Whether a request's query string allows the page to be cached.
 *
 * @param array $query The request's query-string values, name => value.
 * @return bool True when it is empty, only tags, or only paging and filter names.
 */
function blueworx_guest_cache_query_ok( $query ) {
	foreach ( array_keys( (array) $query ) as $name ) {
		if ( blueworx_guest_cache_is_tracking_arg( (string) $name ) || blueworx_guest_cache_is_safe_arg( (string) $name ) ) {
			continue;
		}

		return false;
	}

	return true;
}

/**
 * Whether a cookie name says this visitor sees something of their own.
 *
 * @param string $name Cookie name, any case.
 * @return bool True for a sign-in, comment, password, cart or browsing-history cookie.
 */
function blueworx_guest_cache_is_personal_cookie( $name ) {
	$low = strtolower( (string) $name );

	foreach ( array( 'wordpress_logged_in', 'wordpress_sec_', 'wp-postpass_', 'comment_author_', 'wp_woocommerce_session_', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'woocommerce_recently_viewed', 'edd_wp_session', 'sc_cart', 'surecart_cart' ) as $start ) {
		if ( 0 === strpos( $low, $start ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether any cookie of the request says this visitor sees something of their own.
 *
 * @param array $cookies Cookie names as keys, as in $_COOKIE.
 * @return bool True when one is personal, or the store's own cart check finds one.
 */
function blueworx_guest_cache_cookie_blocks( $cookies ) {
	foreach ( array_keys( (array) $cookies ) as $name ) {
		if ( blueworx_guest_cache_is_personal_cookie( (string) $name ) ) {
			return true;
		}
	}

	return function_exists( 'blueworx_visitor_has_cart_cookie' ) && blueworx_visitor_has_cart_cookie();
}

/**
 * Whether this is a store page that belongs to one person.
 *
 * The cart, checkout and account pages of WooCommerce, and the checkout,
 * dashboard and order pages SureCart is set up with.
 *
 * @return bool True on one of them.
 */
function blueworx_guest_cache_is_personal_page() {
	if ( function_exists( 'is_cart' ) && is_cart() ) {
		return true;
	}

	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return true;
	}

	if ( function_exists( 'is_account_page' ) && is_account_page() ) {
		return true;
	}

	if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
		return true;
	}

	if ( function_exists( 'is_page' ) && is_page() ) {
		$id = (int) get_queried_object_id();

		foreach ( array( 'checkout', 'dashboard', 'order-confirmation', 'cart' ) as $key ) {
			if ( $id > 0 && (int) get_option( 'surecart_' . $key . '_page_id', 0 ) === $id ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether the site shows each visitor what they looked at.
 *
 * WooCommerce's "Recently Viewed Products" widget builds from a cookie that no
 * page cache is told to look for (Cloudways' own list leaves it out), so a kept
 * copy would show one shopper's history to the next. A site that does not use the
 * widget has nothing of the sort, and its pages are kept as before.
 *
 * @return bool True when that widget is in use.
 */
function blueworx_guest_cache_shows_browsing_history() {
	// WordPress keeps a sidebar's widget entry after the plugin that made it is switched
	// off, so the widget's own class has to be there too, or a leftover would count.
	return class_exists( 'WC_Widget_Recently_Viewed', false ) && function_exists( 'is_active_widget' ) && (bool) is_active_widget( false, false, 'woocommerce_recently_viewed_products', true );
}

/**
 * The Cache-Control value WordPress's nocache_headers() sends.
 *
 * @return string Header value.
 */
function blueworx_guest_cache_wp_nocache_value() {
	// Reading the headers runs the nocache_headers filter; that is not somebody asking for them.
	blueworx_guest_cache_nocache_origin( 'pause' );
	$headers = function_exists( 'wp_get_nocache_headers' ) ? wp_get_nocache_headers() : array();
	blueworx_guest_cache_nocache_origin( 'resume' );

	return isset( $headers['Cache-Control'] ) ? (string) $headers['Cache-Control'] : 'no-cache, must-revalidate, max-age=0, no-store, private';
}

/**
 * Which plugins have called nocache_headers() on this request.
 *
 * @param string $note 'sureforms' or 'other' to record a call; 'pause' and 'resume' to stop and start recording; empty to only read.
 * @return array Whether SureForms called it ('sureforms'), whether anything else did ('other'), and whether recording is paused ('paused').
 */
function blueworx_guest_cache_nocache_origin( $note = '' ) {
	static $seen = array(
		'sureforms' => false,
		'other'     => false,
		'paused'    => false,
	);

	if ( 'pause' === $note || 'resume' === $note ) {
		$seen['paused'] = 'pause' === $note;
	} elseif ( '' !== $note && isset( $seen[ $note ] ) && ! $seen['paused'] ) {
		$seen[ $note ] = true;
	}

	return $seen;
}

/**
 * Keeps the headers as WordPress made them, before any plugin changed them.
 *
 * @param array|null $set Headers to keep; null to take what was kept (and forget it).
 * @return array|null The kept headers when taking, null when none.
 */
function blueworx_guest_cache_nocache_snapshot( $set = null ) {
	static $kept = null;

	if ( null !== $set ) {
		$kept = $set;
		return null;
	}

	$was  = $kept;
	$kept = null;

	return $was;
}

/**
 * Runs first on the nocache_headers filter, to remember the headers as WordPress made them.
 *
 * @param array $headers The headers WordPress is about to send.
 * @return array The same headers.
 */
function blueworx_guest_cache_on_nocache_headers_first( $headers ) {
	blueworx_guest_cache_nocache_snapshot( (array) $headers );

	return $headers;
}

/**
 * Notes who asked for the no-cache headers, so only SureForms' own are replaced.
 *
 * Runs last on the nocache_headers filter. Headers that a plugin changed on the way
 * (private, no-store, say) are that plugin's own wish and are never replaced.
 *
 * @param array $headers The headers WordPress is about to send.
 * @return array The same headers.
 */
function blueworx_guest_cache_on_nocache_headers( $headers ) {
	$from = 'other';
	$made = blueworx_guest_cache_nocache_snapshot();

	// The file that called nocache_headers() itself; a callback of another plugin that
	// SureForms happens to run is not SureForms. Only the plugin's own folders count
	// (sureforms and sureforms-pro), not a plugin whose name merely starts the same.
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 15 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Reads which plugin called, nothing is logged.
		if ( isset( $frame['function'] ) && 'nocache_headers' === $frame['function'] ) {
			$file = isset( $frame['file'] ) ? str_replace( '\\', '/', (string) $frame['file'] ) : '';

			if ( ( null === $made || $made === $headers ) && 1 === preg_match( '#/plugins/sureforms(-pro)?/#i', $file ) ) {
				$from = 'sureforms';
			}

			break;
		}
	}

	blueworx_guest_cache_nocache_origin( $from );

	return $headers;
}

/**
 * Whether the no-cache headers on this page are SureForms' own, and nobody else's.
 *
 * @return bool True when SureForms asked for them and no other plugin did.
 */
function blueworx_guest_cache_nocache_is_sureforms() {
	$seen = blueworx_guest_cache_nocache_origin();

	return $seen['sureforms'] && ! $seen['other'];
}

/**
 * Whether a header list already carries a Cache-Control line.
 *
 * @param string[] $headers   Lines such as "Cache-Control: no-store", from headers_list().
 * @param bool     $form_page True on a page with a SureForms form, where SureForms' own no-cache line does not count.
 * @return bool True when something has already said how the page may be cached.
 */
function blueworx_guest_cache_has_cache_control( $headers, $form_page = false ) {
	foreach ( (array) $headers as $line ) {
		$line = ltrim( (string) $line );

		if ( 0 !== stripos( $line, 'cache-control:' ) ) {
			continue;
		}

		if ( $form_page && blueworx_guest_cache_nocache_is_sureforms() && strtolower( trim( substr( $line, 14 ) ) ) === strtolower( blueworx_guest_cache_wp_nocache_value() ) ) {
			continue;
		}

		return true;
	}

	return false;
}

/**
 * Takes WordPress's no-cache headers off a page so the public one can go out.
 *
 * @return void
 */
function blueworx_guest_cache_drop_nocache_headers() {
	foreach ( array( 'Cache-Control', 'Expires', 'Pragma' ) as $name ) {
		header_remove( $name );
	}
}

/**
 * Whether a header list sets a cookie.
 *
 * A page that starts a session for this visitor is theirs, whatever else it says.
 *
 * @param string[] $headers Lines such as "Set-Cookie: a=b", from headers_list().
 * @return bool True when one is a Set-Cookie line.
 */
function blueworx_guest_cache_sets_cookie( $headers ) {
	foreach ( (array) $headers as $line ) {
		if ( 0 === stripos( ltrim( (string) $line ), 'set-cookie:' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the page being built may be kept by the page cache for guests.
 *
 * Read on template_redirect, when WordPress knows which page it is.
 *
 * @return bool True when the page is the same for every signed-out visitor.
 */
function blueworx_guest_cache_allowed() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		return false;
	}

	if ( is_user_logged_in() || is_admin() || is_feed() || is_search() || is_404() || is_preview() || is_customize_preview() || is_robots() || is_embed() ) {
		return false;
	}

	if ( ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return false;
	}

	// False on the command line, where there is no response to read.
	$status = http_response_code();

	if ( false !== $status && 200 !== $status ) {
		return false;
	}

	// A page behind a post password, or one that asks for sign-in, is personal.
	if ( function_exists( 'post_password_required' ) && is_singular() && post_password_required() ) {
		return false;
	}

	// Cookies and the query string are read for their names only.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Names are compared; no value is read or output.
	if ( ! blueworx_guest_cache_query_ok( $_GET ) || blueworx_guest_cache_cookie_blocks( $_COOKIE ) ) {
		return false;
	}

	if ( blueworx_guest_cache_is_personal_page() || blueworx_guest_cache_shows_browsing_history() ) {
		return false;
	}

	return (bool) apply_filters( 'blueworx_guest_cache_allowed', true );
}

/**
 * Sends the cache header as the page is finished, if it is still cacheable.
 *
 * A shortcode or block can say "do not cache" (DONOTCACHEPAGE, or its own
 * Cache-Control) while the page is being built, long after template_redirect.
 * The page is held until it is done and asked again, before anything is sent.
 *
 * @param string $buffer The finished page.
 * @return string The page, unchanged.
 */
function blueworx_guest_cache_finish( $buffer ) {
	$form_page = function_exists( 'blueworx_cache_never_guest_form_page' ) && blueworx_cache_never_guest_form_page();

	if ( blueworx_guest_cache_finish_wants_header( headers_sent(), headers_list(), http_response_code(), $form_page ) ) {
		if ( $form_page ) {
			blueworx_guest_cache_drop_nocache_headers();
		}

		header( 'Cache-Control: ' . blueworx_guest_cache_control_value( $form_page ) );
	}

	// Whether or not Varnish may keep it, Breeze (a day) must not: a form's nonce does not
	// last that long. Breeze reads this as its own buffer closes, after this one.
	if ( $form_page ) {
		blueworx_guest_cache_keep_breeze_out();
	}

	return $buffer;
}

/**
 * Tells Breeze and other page caches not to store this page.
 *
 * @return void
 */
function blueworx_guest_cache_keep_breeze_out() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache opt-out constant.
	}
}

/**
 * Whether the guest cache's own buffer is holding this page, or it has decided not to.
 *
 * @param string $set 'started' once the buffer is open, 'decided' once it chose not to.
 * @return string Empty until the guest cache has made up its mind on this request.
 */
function blueworx_guest_cache_buffer_state( $set = '' ) {
	static $state = '';

	if ( '' !== $set ) {
		$state = $set;
	}

	return $state;
}

/**
 * Called when a SureForms page is found after the guest cache has looked at the request.
 *
 * If the guest cache is not holding the page (another plugin had already given a
 * Cache-Control line), nobody would tell Breeze to leave it out, so it is done here.
 *
 * @return void
 */
function blueworx_guest_cache_form_found() {
	if ( 'decided' === blueworx_guest_cache_buffer_state() ) {
		blueworx_guest_cache_keep_breeze_out();
	}
}

/**
 * Whether a finished page is still to be sent the cache header.
 *
 * @param bool      $headers_sent Whether output has already started.
 * @param string[]  $headers      Header lines so far.
 * @param int|false $status       Response status; false on the command line.
 * @param bool      $form_page    True on a page with a SureForms form, where WordPress's own no-cache line is replaced.
 * @return bool False when the page said "do not cache" or set a cookie while it was built, or has gone out already.
 */
function blueworx_guest_cache_finish_wants_header( $headers_sent, $headers, $status, $form_page = false ) {
	if ( $headers_sent || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) || blueworx_guest_cache_has_cache_control( $headers, $form_page ) || blueworx_guest_cache_sets_cookie( $headers ) ) {
		return false;
	}

	return false === $status || 200 === $status;
}

/**
 * Starts holding a page that may be kept, so the header can be decided last.
 *
 * Late on template_redirect, so a plugin that has already said the page must
 * not be cached (WooCommerce, a membership plugin) is believed, and so a page
 * that redirected never gets here.
 *
 * @return void
 */
function blueworx_guest_cache_send() {
	$form_page = function_exists( 'blueworx_cache_never_guest_form_page' ) && blueworx_cache_never_guest_form_page();

	if ( headers_sent() || blueworx_guest_cache_has_cache_control( headers_list(), $form_page ) || ! blueworx_guest_cache_allowed() ) {
		blueworx_guest_cache_buffer_state( 'decided' );

		// A SureForms page that Varnish will not keep still must stay out of Breeze.
		if ( $form_page ) {
			blueworx_guest_cache_keep_breeze_out();
		}

		return;
	}

	blueworx_guest_cache_buffer_state( 'started' );
	ob_start( 'blueworx_guest_cache_finish' );
}

/**
 * Hooks the guest page cache when its switch is on.
 *
 * Also needs the automatic cache refresh: without it nothing empties the
 * server's cache when the site changes, and a page would stay out of date.
 *
 * @return void
 */
function blueworx_guest_page_cache_hooks() {
	if ( blueworx_feature_enabled( 'guest_page_cache' ) && blueworx_feature_enabled( 'cache_auto' ) ) {
		add_action( 'template_redirect', 'blueworx_guest_cache_send', 9999 );
		add_filter( 'nocache_headers', 'blueworx_guest_cache_on_nocache_headers_first', PHP_INT_MIN );
		add_filter( 'nocache_headers', 'blueworx_guest_cache_on_nocache_headers', PHP_INT_MAX );
	}
}
blueworx_guest_page_cache_hooks();
