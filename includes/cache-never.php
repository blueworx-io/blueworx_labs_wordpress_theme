<?php
/**
 * Pages no page cache may keep: the ones that carry their own security token or
 * belong to one person.
 *
 * A LatePoint form carries a one-time token (a nonce) written into the page. A
 * kept copy holds a token that stops working after twelve hours or so, and a
 * visitor submitting it is told the form failed. SureCart's checkout, account and
 * order pages show one person's own details. So when a page holds one of these,
 * it is marked "do not cache" while it is built:
 *
 * - DONOTCACHEPAGE, the standard sign Breeze, other page caches and the theme's
 *   own guest page cache all read, so none of them keeps the page;
 * - the usual no-cache headers, so Cloudways Varnish and the browser do not keep
 *   it either, when the page can still be given headers.
 *
 * A SureForms form is the one exception, and only for a signed-out visitor on a
 * page the theme's guest page cache is allowed to keep (guest-page-cache.php).
 * Its nonce lasts twelve to twenty-four hours and the page is kept for one hour
 * at most, so the token in a kept copy is still good when it is shown. Anybody
 * signed in, and any page the guest cache refuses, is marked "do not cache" as
 * before. A SureForms form with a schedule or an entry limit is never kept either:
 * it can open, close or fill up while a copy is held. Breeze is still told not to
 * store such a page (the guest cache does it), because Breeze keeps pages for a day.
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
 * Block name starts of forms a signed-out visitor's page may be kept with.
 *
 * @return string[] Name starts, e.g. 'srfm/'.
 */
function blueworx_cache_never_guest_block_starts() {
	return (array) apply_filters( 'blueworx_cache_never_guest_blocks', array( 'srfm/' ) );
}

/**
 * Shortcode name starts of forms a signed-out visitor's page may be kept with.
 *
 * @return string[] Name starts, e.g. 'sureforms'.
 */
function blueworx_cache_never_guest_shortcode_starts() {
	return (array) apply_filters( 'blueworx_cache_never_guest_shortcodes', array( 'sureforms' ) );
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
 * @param string $content    Raw post content.
 * @param bool   $skip_guest True to leave out the forms a signed-out visitor's page may be kept with (SureForms).
 * @return bool True when it does.
 */
function blueworx_cache_never_content( $content, $skip_guest = false ) {
	$content = (string) $content;
	$blocks  = blueworx_cache_never_block_starts();
	$codes   = blueworx_cache_never_shortcode_starts();

	if ( $skip_guest ) {
		$blocks = array_udiff( $blocks, blueworx_cache_never_guest_block_starts(), 'strcasecmp' );
		$codes  = array_udiff( $codes, blueworx_cache_never_guest_shortcode_starts(), 'strcasecmp' );
	}

	foreach ( $blocks as $start ) {
		if ( '' !== $start && false !== stripos( $content, '<!-- wp:' . $start ) ) {
			return true;
		}
	}

	foreach ( $codes as $start ) {
		if ( '' !== $start && false !== stripos( $content, '[' . $start ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The id of the SureForms form a block belongs to.
 *
 * The form block names itself with "id"; the field blocks inside a form (text,
 * email and so on) name their form with "formId". A field that names none is part
 * of a form block that does, which decides for the page.
 *
 * @param string $name  Block name, e.g. 'srfm/form'.
 * @param array  $attrs The block's attributes.
 * @return int|null The form id, 0 for a form block with none, null for a field with none.
 */
function blueworx_cache_never_block_form_id( $name, $attrs ) {
	if ( isset( $attrs['id'] ) ) {
		return absint( $attrs['id'] );
	}

	if ( isset( $attrs['formId'] ) ) {
		return absint( $attrs['formId'] );
	}

	return 'srfm/form' === strtolower( (string) $name ) ? 0 : null;
}

/**
 * The SureForms form ids a page's content names, 0 for one whose id cannot be read.
 *
 * @param string $content Raw post content.
 * @return int[] One entry per SureForms block or shortcode.
 */
function blueworx_cache_never_guest_form_ids( $content ) {
	$content = (string) $content;
	$ids     = array();

	if ( preg_match_all( '/<!--\s*wp:srfm\/([a-z0-9-]+)(\s+\{.*?\})?\s*\/?-->/is', $content, $blocks, PREG_SET_ORDER ) ) {
		foreach ( $blocks as $block ) {
			$attrs = json_decode( trim( isset( $block[2] ) ? (string) $block[2] : '' ), true );
			$id    = blueworx_cache_never_block_form_id( 'srfm/' . strtolower( $block[1] ), is_array( $attrs ) ? $attrs : array() );

			if ( null !== $id ) {
				$ids[] = $id;
			}
		}
	}

	if ( preg_match_all( '/\[sureforms\b([^\]]*)\]/i', $content, $codes ) ) {
		foreach ( $codes[1] as $atts ) {
			$ids[] = preg_match( '/\bid\s*=\s*["\']?(\d+)/i', (string) $atts, $id ) ? absint( $id[1] ) : 0;
		}
	}

	return $ids;
}

/**
 * Whether a SureForms form has a schedule or an entry limit, or cannot be checked.
 *
 * SureForms reads these as the page is built, so a kept copy could still say
 * "open" after the form has closed, or "closed" after it opened.
 *
 * @param int $form_id The form's post id; 0 when unknown.
 * @return bool True when a kept copy of a page holding it could be wrong.
 */
function blueworx_cache_never_form_restricted( $form_id ) {
	$form_id = absint( $form_id );

	if ( $form_id <= 0 ) {
		return true;
	}

	$meta = get_post_meta( $form_id, '_srfm_form_restriction', true );

	if ( '' === $meta || null === $meta || false === $meta ) {
		return false;
	}

	$settings = is_string( $meta ) ? json_decode( $meta, true ) : $meta;

	if ( ! is_array( $settings ) ) {
		return true;
	}

	return ! empty( $settings['status'] ) || ! empty( $settings['schedulingStatus'] );
}

/**
 * Whether none of the SureForms forms in a page's content is restricted.
 *
 * @param string $content Raw post content.
 * @return bool True when the page may be kept as far as its forms go.
 */
function blueworx_cache_never_guest_forms_ok( $content ) {
	foreach ( blueworx_cache_never_guest_form_ids( $content ) as $id ) {
		if ( blueworx_cache_never_form_restricted( $id ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether a block is a form that a signed-out visitor's page may be kept with.
 *
 * @param string|null $name Block name, e.g. 'srfm/form'.
 * @return bool True for a SureForms block.
 */
function blueworx_cache_never_guest_block( $name ) {
	return blueworx_cache_never_starts_with( (string) $name, blueworx_cache_never_guest_block_starts() );
}

/**
 * Whether a shortcode is a form that a signed-out visitor's page may be kept with.
 *
 * @param string $tag Shortcode tag.
 * @return bool True for the SureForms shortcode.
 */
function blueworx_cache_never_guest_shortcode( $tag ) {
	return blueworx_cache_never_starts_with( (string) $tag, blueworx_cache_never_guest_shortcode_starts() );
}

/**
 * Notes, or says, that this page holds a form its guest copy may be kept with.
 *
 * @param bool $set True to note it.
 * @return bool Whether the page holds one.
 */
function blueworx_cache_never_guest_form_page( $set = false ) {
	static $found = false;

	if ( $set ) {
		$found = true;

		if ( function_exists( 'blueworx_guest_cache_form_found' ) ) {
			blueworx_guest_cache_form_found();
		}
	}

	return $found;
}

/**
 * Whether the SureForms that is running tells page caches about per-visitor values.
 *
 * From 2.14.3 a field that shows something about the visitor (their IP address, a
 * cookie) marks the page "do not cache" itself. Before that it did not, and a kept
 * copy would show one visitor's address to the next. With SureForms not running
 * there is no form to draw, so nothing can leak.
 *
 * @param string|null $version SureForms' version; null reads it from SRFM_VER.
 * @return bool False for a SureForms older than 2.14.3.
 */
function blueworx_cache_never_sureforms_cache_safe( $version = null ) {
	if ( null === $version ) {
		$version = defined( 'SRFM_VER' ) ? (string) SRFM_VER : '';
	}

	return '' === $version || version_compare( $version, '2.14.3', '>=' );
}

/**
 * Whether the theme's guest page cache will keep this page for a signed-out visitor.
 *
 * @return bool True when its switches are on, the request qualifies and SureForms looks after per-visitor values.
 */
function blueworx_cache_never_guest_keepable() {
	return blueworx_cache_never_sureforms_cache_safe() && blueworx_feature_enabled( 'guest_page_cache' ) && blueworx_feature_enabled( 'cache_auto' ) && function_exists( 'blueworx_guest_cache_allowed' ) && blueworx_guest_cache_allowed();
}

/**
 * Tells every page cache this page must not be kept.
 *
 * @return void
 */
function blueworx_cache_never_mark() {
	if ( function_exists( 'blueworx_guest_cache_keep_breeze_out' ) ) {
		// Also keeps Breeze out where site code has already set DONOTCACHEPAGE to false.
		blueworx_guest_cache_keep_breeze_out();
	} elseif ( ! defined( 'DONOTCACHEPAGE' ) ) {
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

	if ( ! $post instanceof WP_Post || ! blueworx_cache_never_content( $post->post_content ) ) {
		return;
	}

	// Only SureForms forms, on a page the guest cache will keep: let it, for an hour.
	if ( ! blueworx_cache_never_content( $post->post_content, true ) && blueworx_cache_never_guest_forms_ok( $post->post_content ) && blueworx_cache_never_guest_keepable() ) {
		blueworx_cache_never_guest_form_page( true );
		return;
	}

	blueworx_cache_never_mark();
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
		$form_id = blueworx_cache_never_block_form_id( $block['blockName'], isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array() );

		if ( blueworx_cache_never_guest_block( $block['blockName'] ) && null === $form_id ) {
			// A field of a form that names no form: the form's own block decides for the page.
			return $content;
		}

		if ( blueworx_cache_never_guest_block( $block['blockName'] ) && ! blueworx_cache_never_form_restricted( (int) $form_id ) && blueworx_cache_never_guest_keepable() ) {
			blueworx_cache_never_guest_form_page( true );
		} else {
			blueworx_cache_never_mark();
		}
	}

	return $content;
}

/**
 * Marks the page when one of those shortcodes is drawn, wherever it was placed.
 *
 * @param string $output The shortcode's output.
 * @param string $tag    The shortcode tag.
 * @param mixed  $attr   The shortcode's attributes.
 * @return string The output, unchanged.
 */
function blueworx_cache_never_on_shortcode( $output, $tag, $attr = array() ) {
	if ( blueworx_cache_never_shortcode( $tag ) && blueworx_cache_never_is_page_view() ) {
		$form_id = is_array( $attr ) && isset( $attr['id'] ) ? absint( $attr['id'] ) : 0;

		if ( blueworx_cache_never_guest_shortcode( $tag ) && ! blueworx_cache_never_form_restricted( $form_id ) && blueworx_cache_never_guest_keepable() ) {
			blueworx_cache_never_guest_form_page( true );
		} else {
			blueworx_cache_never_mark();
		}
	}

	return $output;
}

if ( blueworx_feature_enabled( 'cache_setup' ) ) {
	add_action( 'template_redirect', 'blueworx_cache_never_check_request', 5 );
	add_filter( 'render_block', 'blueworx_cache_never_on_block', 10, 2 );
	add_filter( 'do_shortcode_tag', 'blueworx_cache_never_on_shortcode', 10, 3 );
}
