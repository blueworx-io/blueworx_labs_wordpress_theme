<?php
/**
 * Pages no page cache may keep: the ones that carry their own security token or
 * belong to one person.
 *
 * A SureForms or LatePoint form carries a one-time token (a nonce) written into
 * the page. A kept copy holds a token that stops working after twelve hours or
 * so, and a visitor submitting it is told the form failed. SureCart's checkout,
 * account and order pages show one person's own details. So when a page holds
 * one of these, it is marked "do not cache" while it is built:
 *
 * - DONOTCACHEPAGE, the standard sign Breeze, other page caches and the theme's
 *   own guest page cache all read, so none of them keeps the page;
 * - the usual no-cache headers, so Cloudways Varnish and the browser do not keep
 *   it either, when the page can still be given headers.
 *
 * The page is found two ways: early from its own content, so the headers can still
 * be sent, and as each block or shortcode is drawn, which also finds a form placed
 * in a template or a widget. The Breeze side of the SureCart pages (its own list)
 * is in cache-setup.php. The rule is in docs/caching-standard.md.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block name starts that mark a page as never to be cached.
 *
 * @return string[] Name starts, e.g. 'srfm/'.
 */
function blueworx_cache_never_block_starts() {
	return (array) apply_filters(
		'blueworx_cache_never_blocks',
		array( 'srfm/', 'surecart/checkout', 'surecart/form', 'surecart/dashboard', 'surecart/customer', 'surecart/order' )
	);
}

/**
 * Shortcode name starts that mark a page as never to be cached.
 *
 * @return string[] Name starts, e.g. 'latepoint'.
 */
function blueworx_cache_never_shortcode_starts() {
	return (array) apply_filters( 'blueworx_cache_never_shortcodes', array( 'sureforms', 'latepoint', 'sc_form', 'sc_checkout', 'sc_customer' ) );
}

/**
 * Whether a name starts with any of a list of starts.
 *
 * @param string   $name   Block or shortcode name.
 * @param string[] $starts Name starts.
 * @return bool True when one matches.
 */
function blueworx_cache_never_starts_with( $name, $starts ) {
	$name = strtolower( (string) $name );

	if ( '' === $name ) {
		return false;
	}

	foreach ( $starts as $start ) {
		if ( '' !== $start && 0 === strpos( $name, strtolower( (string) $start ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether a block is one that carries a form or a person's own details.
 *
 * @param string|null $name Block name, e.g. 'srfm/form'.
 * @return bool True when pages holding it must not be cached.
 */
function blueworx_cache_never_block( $name ) {
	return blueworx_cache_never_starts_with( (string) $name, blueworx_cache_never_block_starts() );
}

/**
 * Whether a shortcode is one that carries a form.
 *
 * @param string $tag Shortcode tag.
 * @return bool True when pages holding it must not be cached.
 */
function blueworx_cache_never_shortcode( $tag ) {
	return blueworx_cache_never_starts_with( (string) $tag, blueworx_cache_never_shortcode_starts() );
}

/**
 * Whether a page's own content holds one of those blocks or shortcodes.
 *
 * @param string $content Raw post content.
 * @return bool True when it does.
 */
function blueworx_cache_never_content( $content ) {
	$content = (string) $content;

	foreach ( blueworx_cache_never_block_starts() as $start ) {
		if ( '' !== $start && false !== stripos( $content, '<!-- wp:' . $start ) ) {
			return true;
		}
	}

	foreach ( blueworx_cache_never_shortcode_starts() as $start ) {
		if ( '' !== $start && false !== stripos( $content, '[' . $start ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Tells every page cache this page must not be kept.
 *
 * @return void
 */
function blueworx_cache_never_mark() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache opt-out constant.
	}

	if ( ! headers_sent() ) {
		nocache_headers();
	}
}

/**
 * Whether the request is a visitor's page view, not admin, REST or AJAX.
 *
 * @return bool True for a page being built for a browser.
 */
function blueworx_cache_never_is_page_view() {
	return ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! ( defined( 'DOING_CRON' ) && DOING_CRON );
}

/**
 * Marks the page early, from its own content, while headers can still be sent.
 *
 * @return void
 */
function blueworx_cache_never_check_request() {
	if ( ! blueworx_cache_never_is_page_view() || ! is_singular() ) {
		return;
	}

	$post = get_queried_object();

	if ( $post instanceof WP_Post && blueworx_cache_never_content( $post->post_content ) ) {
		blueworx_cache_never_mark();
	}
}

/**
 * Marks the page when one of those blocks is drawn, wherever it was placed.
 *
 * @param string $content The block's output.
 * @param array  $block   The parsed block.
 * @return string The output, unchanged.
 */
function blueworx_cache_never_on_block( $content, $block ) {
	if ( is_array( $block ) && isset( $block['blockName'] ) && blueworx_cache_never_block( $block['blockName'] ) && blueworx_cache_never_is_page_view() ) {
		blueworx_cache_never_mark();
	}

	return $content;
}

/**
 * Marks the page when one of those shortcodes is drawn, wherever it was placed.
 *
 * @param string $output The shortcode's output.
 * @param string $tag    The shortcode tag.
 * @return string The output, unchanged.
 */
function blueworx_cache_never_on_shortcode( $output, $tag ) {
	if ( blueworx_cache_never_shortcode( $tag ) && blueworx_cache_never_is_page_view() ) {
		blueworx_cache_never_mark();
	}

	return $output;
}

if ( blueworx_feature_enabled( 'cache_setup' ) ) {
	add_action( 'template_redirect', 'blueworx_cache_never_check_request', 5 );
	add_filter( 'render_block', 'blueworx_cache_never_on_block', 10, 2 );
	add_filter( 'do_shortcode_tag', 'blueworx_cache_never_on_shortcode', 10, 2 );
}
