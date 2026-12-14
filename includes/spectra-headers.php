<?php
/**
 * The theme's header layouts, made in Spectra Pro's header builder.
 *
 * The theme no longer draws a header. Headers are built in Spectra Pro's header
 * builder (the spectra_header post type), from blocks. When Spectra Pro is
 * there, the theme makes its own layouts there once, built from ordinary blocks
 * and styled by assets/css/frame.css from the design's named styles, so they
 * use the site's colours and fonts. It sets one as the site's default header
 * when the site has no header of its own.
 *
 * Never overwrites. A layout the theme already made is not made again, and a
 * site that already has headers keeps its own default.
 *
 * Whatever the old Theme > Header screen held carries across (see
 * includes/frame-migration.php): the layout becomes the default, the menu the
 * header's menu, and the button a button in the bar.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Spectra Pro's header post type. */
define( 'BLUEWORX_SPECTRA_HEADER_TYPE', 'spectra_header' );

/** The option saying the theme has made its headers. */
define( 'BLUEWORX_SPECTRA_HEADERS_OPTION', 'blueworx_spectra_headers' );

/** The option holding the post id of the header the theme set as the default. */
define( 'BLUEWORX_SPECTRA_DEFAULT_OPTION', 'blueworx_default_spectra_header' );

/** Spectra Blocks Pro's post meta flag for the default header. */
define( 'BLUEWORX_SPECTRA_DEFAULT_META', '_spectra_header_is_default' );

/** The post meta marking a header as the theme's own, holding its layout. */
define( 'BLUEWORX_SPECTRA_LAYOUT_META', '_blueworx_header_layout' );

/**
 * The header layouts the theme builds.
 *
 * @return array<string,string> Layout => title of the header in Spectra's list.
 */
function blueworx_spectra_header_layouts() {
	return array(
		'standard' => __( 'BlueWorx header: Standard', 'blueworx-labs-wordpress' ),
		'bold'     => __( 'BlueWorx header: Bold', 'blueworx-labs-wordpress' ),
	);
}

/**
 * A header button, as block markup. Pure.
 *
 * @param string $label The button's text.
 * @param string $href  Its link.
 * @return string '' when either is empty.
 */
function blueworx_block_button( $label, $href ) {
	$label = trim( (string) $label );
	$href  = trim( (string) $href );

	if ( '' === $label || '' === $href ) {
		return '';
	}

	return "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n"
		. '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a></div>' . "\n"
		. "<!-- /wp:button --></div>\n<!-- /wp:buttons -->\n";
}

/**
 * A header layout, as block markup. Pure.
 *
 * The logo when the site has one and its name when it has not (the stylesheet
 * hides the name beside a logo), the menu, and at the right the button and the
 * shop's Sign in and My account buttons (a server-drawn block, so they follow
 * the visitor and need no shortcode run).
 *
 * @param string $layout        'standard' or 'bold'.
 * @param int    $navigation_id The header menu's wp_navigation post id, or 0.
 * @param string $button_label  The button's text, or ''.
 * @param string $button_href   The button's link, or ''.
 * @return string
 */
function blueworx_spectra_header_blocks( $layout, $navigation_id, $button_label, $button_href ) {
	$class = 'bold' === $layout ? 'blueworx-header blueworx-header--bold' : 'blueworx-header';

	$brand   = "<!-- wp:site-logo {\"width\":160} /-->\n<!-- wp:site-title {\"level\":0} /-->\n";
	$actions = blueworx_block_button( $button_label, $button_href ) . "<!-- wp:blueworx/header-actions /-->\n";

	return blueworx_block_group(
		$class,
		blueworx_block_group(
			'blueworx-header__inner',
			blueworx_block_group( 'blueworx-header__brand', $brand )
			. blueworx_block_navigation( $navigation_id, 'mobile', 'blueworx-header__nav' )
			. blueworx_block_group( 'blueworx-header__actions', $actions )
		)
	);
}

/**
 * Whether the theme has made its headers.
 *
 * @return bool
 */
function blueworx_spectra_headers_done() {
	return '' !== (string) get_option( BLUEWORX_SPECTRA_HEADERS_OPTION, '' );
}

/**
 * The post ids of every header on the site, whatever made them.
 *
 * @param string $layout Only the theme's own header of this layout, or '' for all.
 * @return int[]
 */
function blueworx_spectra_header_ids( $layout = '' ) {
	$args = array(
		'post_type'      => BLUEWORX_SPECTRA_HEADER_TYPE,
		'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'posts_per_page' => 50,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	);

	if ( '' !== $layout ) {
		$args['meta_key']   = BLUEWORX_SPECTRA_LAYOUT_META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A handful of posts, once.
		$args['meta_value'] = $layout; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A handful of posts, once.
	}

	return array_map( 'intval', (array) get_posts( $args ) );
}

/**
 * Makes one of the theme's headers, unless the site already has it.
 *
 * @param string $layout        'standard' or 'bold'.
 * @param array  $legacy        The noted settings: see blueworx_frame_legacy().
 * @param int    $navigation_id The header menu's wp_navigation post id, or 0.
 * @return int The header's post id (the existing one when there is one), or 0.
 */
function blueworx_spectra_header_make( $layout, $legacy, $navigation_id ) {
	$existing = blueworx_spectra_header_ids( $layout );

	if ( ! empty( $existing ) ) {
		return $existing[0];
	}

	$titles = blueworx_spectra_header_layouts();

	if ( ! isset( $titles[ $layout ] ) ) {
		return 0;
	}

	$href = (string) ( $legacy['button_url'] ?? '' );
	$href = 0 === strpos( $href, '/' ) ? home_url( $href ) : $href;

	$id = wp_insert_post(
		array(
			'post_type'    => BLUEWORX_SPECTRA_HEADER_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $titles[ $layout ],
			'post_content' => wp_slash( blueworx_spectra_header_blocks( $layout, $navigation_id, (string) ( $legacy['button_label'] ?? '' ), $href ) ),
			'meta_input'   => array( BLUEWORX_SPECTRA_LAYOUT_META => $layout ),
		)
	);

	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * Sets a header as the site's default.
 *
 * Spectra Blocks Pro marks its default with a post meta field. Saving it makes
 * Spectra's own hook clear the flag on every other header and show this one on
 * the whole site, so nothing else is needed here. The theme also keeps its own
 * note of what it set.
 *
 * @param int $post_id The header's post id.
 * @return void
 */
function blueworx_spectra_header_set_default( $post_id ) {
	update_post_meta( (int) $post_id, BLUEWORX_SPECTRA_DEFAULT_META, '1' );
	update_option( BLUEWORX_SPECTRA_DEFAULT_OPTION, (int) $post_id );

	/**
	 * Fires when the theme sets a Spectra Pro header as the site's default.
	 *
	 * @param int $post_id The header's post id.
	 */
	do_action( 'blueworx_spectra_default_header', (int) $post_id );
}

/**
 * The site's default header, or 0 when there is none.
 *
 * Reads the same flag Spectra's own get_default_header_id() reads, directly, so
 * nothing here depends on Spectra's class names.
 *
 * @return int The header's post id, or 0.
 */
function blueworx_spectra_default_header_id() {
	if ( ! post_type_exists( BLUEWORX_SPECTRA_HEADER_TYPE ) ) {
		return 0;
	}

	$ids = get_posts(
		array(
			'post_type'      => BLUEWORX_SPECTRA_HEADER_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => BLUEWORX_SPECTRA_DEFAULT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per page.
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One lookup per page.
		)
	);

	return empty( $ids ) ? 0 : (int) $ids[0];
}

/**
 * Draws the header buttons block: Sign in or My account on a site with a shop,
 * and whatever a plugin adds through blueworx_header_actions.
 *
 * @return string
 */
function blueworx_header_actions_block_render() {
	return blueworx_frame_actions_html( blueworx_frame_actions() );
}

/**
 * Registers the header buttons block.
 *
 * A block rather than a shortcode, because Spectra renders a header's blocks
 * but never runs the shortcodes inside them.
 *
 * @return void
 */
function blueworx_register_header_actions_block() {
	register_block_type(
		'blueworx/header-actions',
		array(
			'api_version'     => 3,
			'title'           => __( 'Header buttons', 'blueworx-labs-wordpress' ),
			'description'     => __( 'Sign in or My account, from the shop.', 'blueworx-labs-wordpress' ),
			'category'        => 'widgets',
			'supports'        => array( 'html' => false ),
			'render_callback' => 'blueworx_header_actions_block_render',
		)
	);
}
add_action( 'init', 'blueworx_register_header_actions_block' );

/**
 * Tells the block editor the header buttons block exists.
 *
 * A small script, because an editor that does not know a block shows it as
 * unsupported, and removing it would take the buttons away.
 *
 * @return void
 */
function blueworx_header_actions_block_editor_script() {
	wp_enqueue_script(
		'blueworx-header-actions-block',
		BLUEWORX_LABS_URL . 'assets/js/header-actions-block.js',
		array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor' ),
		blueworx_get_admin_asset_version( 'assets/js/header-actions-block.js' ),
		true
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_header_actions_block_editor_script' );

/**
 * What Spectra Blocks Pro hooks on wp_body_open to print the header: the
 * callbacks to remove when the theme's frame is off.
 *
 * Pure: matches by name only, so nothing else on the hook is touched.
 *
 * @param array $callbacks A hook's callbacks, by priority, then by id: each an array with a 'function'.
 * @return array<int,array{0:int,1:mixed}> Priority and callback pairs.
 */
function blueworx_spectra_header_callbacks( $callbacks ) {
	$found = array();

	foreach ( (array) $callbacks as $priority => $at_priority ) {
		foreach ( (array) $at_priority as $entry ) {
			$callback = is_array( $entry ) && isset( $entry['function'] ) ? $entry['function'] : null;
			$name     = '';

			if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
				$name = ( is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0] ) . '::' . $callback[1];
			} elseif ( is_string( $callback ) ) {
				$name = $callback;
			}

			if ( 1 === preg_match( '/spectra.*header/i', $name ) ) {
				$found[] = array( (int) $priority, $callback );
			}
		}
	}

	return $found;
}

/**
 * Keeps Spectra's header off a page where the theme's frame is off.
 *
 * A plugin that draws a complete page of its own (Clubhouse does) says so
 * through blueworx_site_frame, and the old theme header stepped aside for it.
 * Spectra prints its own header on wp_body_open, so the same switch is applied
 * there, before it runs. Site styles being off does not matter here: a site
 * that chose a Spectra header itself keeps it.
 *
 * @return void
 */
function blueworx_spectra_header_opt_out() {
	global $wp_filter;

	if ( blueworx_frame_plugin_allows() || empty( $wp_filter['wp_body_open']->callbacks ) ) {
		return;
	}

	foreach ( blueworx_spectra_header_callbacks( $wp_filter['wp_body_open']->callbacks ) as $pair ) {
		remove_action( 'wp_body_open', $pair[1], $pair[0] );
	}
}
add_action( 'wp_body_open', 'blueworx_spectra_header_opt_out', -100 );

/**
 * Makes the theme's headers and sets the default, once, when Spectra Pro is there.
 *
 * The site's own default is respected: the theme's header becomes the default
 * only on a site with no published default header of its own, and only where the old header was
 * drawn (Site styles on), so an update never gives a site a header it did not
 * have.
 *
 * @param array $legacy The noted settings: see blueworx_frame_legacy().
 * @return bool True when the headers are made, false when Spectra Pro is not there yet
 *              or something could not be saved (tried again on the next load).
 */
function blueworx_spectra_headers_install( $legacy ) {
	if ( ! post_type_exists( BLUEWORX_SPECTRA_HEADER_TYPE ) ) {
		return false;
	}

	$lock = blueworx_install_lock( 'blueworx_headers_lock' );

	if ( '' === $lock ) {
		return false;
	}

	// Another request may have finished while this one waited for the lock.
	if ( '' !== (string) blueworx_option_fresh( BLUEWORX_SPECTRA_HEADERS_OPTION, '' ) ) {
		blueworx_install_unlock( 'blueworx_headers_lock', $lock );

		return true;
	}

	// A site's own default is a published header already flagged, not any header at all:
	// drafts and headers used on a few pages leave the site-wide slot empty.
	$site_has_default = blueworx_spectra_default_header_id() > 0;
	$navigation_id    = blueworx_frame_navigation_for_menu( (int) ( $legacy['menu_primary'] ?? 0 ) );
	$made             = array();

	foreach ( array_keys( blueworx_spectra_header_layouts() ) as $layout ) {
		$made[ $layout ] = blueworx_spectra_header_make( $layout, $legacy, $navigation_id );
	}

	$wanted = isset( $legacy['header_layout'] ) && isset( $made[ $legacy['header_layout'] ] ) ? $legacy['header_layout'] : 'standard';

	$wants_default = ! $site_has_default && ! empty( $legacy['frame_on'] );

	if ( $wants_default && $made[ $wanted ] > 0 ) {
		blueworx_spectra_header_set_default( $made[ $wanted ] );
	}

	blueworx_install_unlock( 'blueworx_headers_lock', $lock );

	// Done only when every layout is saved and a wanted default is set; otherwise
	// the next load tries again, and the old settings are kept until then.
	if ( in_array( 0, $made, true ) || ( $wants_default && $made[ $wanted ] <= 0 ) ) {
		return false;
	}

	update_option( BLUEWORX_SPECTRA_HEADERS_OPTION, BLUEWORX_LABS_VERSION );

	return true;
}

/**
 * Makes the headers on the first load where Spectra Pro is active.
 *
 * Late on init, after Spectra registers its post type. Cheap afterwards: one
 * option read.
 *
 * @return void
 */
function blueworx_spectra_headers_maybe_install() {
	if ( blueworx_spectra_headers_done() ) {
		return;
	}

	if ( blueworx_spectra_headers_install( blueworx_frame_legacy() ) ) {
		blueworx_frame_legacy_maybe_clear();
	}
}
add_action( 'init', 'blueworx_spectra_headers_maybe_install', 30 );
