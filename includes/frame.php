<?php
/**
 * The page frame: what the theme still draws around every public page.
 *
 * The header is not drawn here any more. Headers are built in Spectra Pro's
 * header builder, from blocks, and the theme only creates its own layouts
 * there (includes/spectra-headers.php). The footer is one shared (synced)
 * block section, built once in the block editor and shown on every page
 * (includes/shared-footer.php). What stays here is what both lean on: the
 * switch that says whether the frame belongs on this request, the skip link's
 * styles, the small pure helpers that build the footer's dynamic parts, and the
 * list of pages a site with no menu yet shows.
 *
 * Drawn only with the Site styles switch on, for the same reason the base
 * styles are: a site that had the theme before this existed must not grow a
 * header or footer the day it updates. New sites start with it on. A plugin
 * that draws its own chrome, the way Clubhouse does, says so through the
 * blueworx_site_frame filter and the frame steps aside.
 *
 * Every piece of markup is built by a pure function that takes what it draws
 * as arguments, so tests/php/site-frame-test.php can check it without a site.
 * Nothing here styles anything: assets/css/frame.css does, from the named
 * styles alone, so changing the design on BlueWorx > Design restyles the frame
 * with everything else.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The class that marks a page-list block as an automatic menu. */
define( 'BLUEWORX_AUTO_MENU_CLASS', 'blueworx-auto-pages' );

/**
 * Escapes text for HTML, decoding first so escaping twice changes nothing.
 *
 * The same rule the store shell follows: some of what arrives here is built by
 * WordPress's own helpers with ampersands already written as entities.
 *
 * @param string $value Value to escape.
 * @return string
 */
function blueworx_frame_e( $value ) {
	return htmlspecialchars( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Whether a plugin that draws its own header and footer leaves the frame on.
 *
 * Clubhouse's chrome is recognised directly, because that plugin predates the
 * filter; any other plugin says so through blueworx_site_frame.
 *
 * @return bool
 */
function blueworx_frame_plugin_allows() {
	$enabled = true;

	if ( class_exists( 'Blueworx_Clubhouse_External_Chrome' ) && is_callable( array( 'Blueworx_Clubhouse_External_Chrome', 'applies' ) ) && Blueworx_Clubhouse_External_Chrome::applies() ) {
		$enabled = false;
	}

	/**
	 * Whether the theme draws its footer, and its skip link, on this request.
	 *
	 * A plugin that renders a complete page of its own returns false.
	 *
	 * @param bool $enabled True to draw the frame.
	 */
	return (bool) apply_filters( 'blueworx_site_frame', $enabled );
}

/**
 * Whether the frame belongs on this request.
 *
 * With Site styles on, unless a plugin that draws its own header and footer
 * has said so. Clubhouse's chrome is recognised directly, because that plugin
 * predates the filter.
 *
 * @return bool
 */
function blueworx_frame_enabled() {
	if ( ! function_exists( 'blueworx_feature_enabled' ) || ! blueworx_feature_enabled( 'site_styles' ) ) {
		return false;
	}

	return blueworx_frame_plugin_allows();
}

/**
 * Prints the skip link, first thing in the body.
 *
 * Early on wp_body_open, after the tracking code's noscript fallback (which
 * Google wants straight after the body opens) and before a Spectra header that
 * prints there at the normal priority: a keyboard visitor reaches it before the
 * menu.
 *
 * @return void
 */
function blueworx_frame_skip_link() {
	// Only on the theme's own pages (header.php arms it): the store's pages and
	// the others that call wp_body_open have no #content to skip to.
	if ( ! empty( $GLOBALS['blueworx_frame_skip_armed'] ) && blueworx_frame_enabled() ) {
		echo '<a class="blueworx-skip" href="#content">' . esc_html__( 'Skip to content', 'blueworx-labs-wordpress' ) . '</a>' . "\n";
	}
}
add_action( 'wp_body_open', 'blueworx_frame_skip_link', -5 );

/**
 * Says this page is drawn by the theme's header.php, so it gets the skip link.
 *
 * @return void
 */
function blueworx_frame_arm_skip_link() {
	$GLOBALS['blueworx_frame_skip_armed'] = true;
}

/**
 * The ids of the pages an automatic menu never offers: the front page and the
 * store's own pages (checkout, the thank-you page, the dashboard), which are
 * places a visitor is sent, not places to browse to.
 *
 * @return int[]
 */
function blueworx_frame_excluded_page_ids() {
	$ids = array( (int) get_option( 'page_on_front', 0 ) );

	if ( function_exists( 'blueworx_store_pages' ) && function_exists( 'blueworx_store_page_id' ) ) {
		foreach ( array_keys( blueworx_store_pages() ) as $key ) {
			$ids[] = (int) blueworx_store_page_id( $key );
		}
	}

	return array_values( array_filter( $ids ) );
}

/**
 * Takes the excluded pages out of a list of pages. Pure.
 *
 * @param array $pages    Page objects.
 * @param int[] $excluded Ids to drop.
 * @return array
 */
function blueworx_frame_without_pages( $pages, $excluded ) {
	return array_values(
		array_filter(
			(array) $pages,
			static function ( $page ) use ( $excluded ) {
				return ! is_object( $page ) || ! in_array( (int) $page->ID, $excluded, true );
			}
		)
	);
}

/**
 * Filters get_pages() while an automatic menu is drawn.
 *
 * @param array $pages The pages.
 * @return array
 */
function blueworx_frame_auto_menu_pages( $pages ) {
	return blueworx_frame_without_pages( $pages, blueworx_frame_excluded_page_ids() );
}

/**
 * Whether a block is an automatic menu: a page list the theme marked, or the
 * navigation that holds one. Pure.
 *
 * The navigation counts too: it asks for the pages more than once while it
 * draws, so the exclusion has to cover the whole navigation, not just the list.
 *
 * @param array $block A parsed block.
 * @return bool
 */
function blueworx_frame_is_auto_menu( $block ) {
	if ( ! is_array( $block ) || empty( $block['blockName'] ) ) {
		return false;
	}

	if ( 'core/page-list' === $block['blockName'] ) {
		return isset( $block['attrs']['className'] ) && false !== strpos( (string) $block['attrs']['className'], BLUEWORX_AUTO_MENU_CLASS );
	}

	if ( 'core/navigation' === $block['blockName'] ) {
		foreach ( (array) ( $block['innerBlocks'] ?? array() ) as $inner ) {
			if ( blueworx_frame_is_auto_menu( $inner ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Starts hiding the excluded pages when an automatic menu begins drawing.
 *
 * Hooked on pre_render_block, which every block passes through as it starts to
 * draw, including the blocks a navigation draws itself.
 *
 * @param string|null $pre          The pre-rendered content, which this leaves alone.
 * @param array       $parsed_block The block about to be drawn.
 * @return string|null
 */
function blueworx_frame_auto_menu_start( $pre, $parsed_block ) {
	if ( blueworx_frame_is_auto_menu( $parsed_block ) ) {
		// Counted: a list inside a navigation ends before the navigation does.
		$GLOBALS['blueworx_frame_auto_menus'] = (int) ( $GLOBALS['blueworx_frame_auto_menus'] ?? 0 ) + 1;
		add_filter( 'get_pages', 'blueworx_frame_auto_menu_pages' );
	}

	return $pre;
}
add_filter( 'pre_render_block', 'blueworx_frame_auto_menu_start', 10, 2 );

/**
 * Stops hiding them when that block has been drawn.
 *
 * @param string $content The block's markup.
 * @param array  $block   The block.
 * @return string
 */
function blueworx_frame_auto_menu_end( $content, $block ) {
	if ( blueworx_frame_is_auto_menu( $block ) ) {
		$GLOBALS['blueworx_frame_auto_menus'] = max( 0, (int) ( $GLOBALS['blueworx_frame_auto_menus'] ?? 0 ) - 1 );

		if ( 0 === $GLOBALS['blueworx_frame_auto_menus'] ) {
			remove_filter( 'get_pages', 'blueworx_frame_auto_menu_pages' );
		}
	}

	return $content;
}
add_filter( 'render_block', 'blueworx_frame_auto_menu_end', 10, 2 );

/**
 * Takes a one-request lock, so only one request does a first-time job.
 *
 * A row in the options table, inserted directly: the table's unique option name
 * makes the insert fail for every request but the first, which add_option()'s
 * check-then-write does not. The row holds a token of this request's own, and
 * only a delete that names that token lets go, so a request can never remove a
 * lock another request has taken. A lock older than two minutes belonged to a
 * request that died, and is taken over the same way: removed by its own token,
 * so two requests taking over the same dead lock cannot both succeed.
 *
 * @param string $name Lock name (an option name).
 * @return string The token to give blueworx_install_unlock(), or '' when another request holds the lock.
 */
function blueworx_install_lock( $name ) {
	global $wpdb;

	$token = time() . ':' . wp_generate_password( 12, false );

	for ( $try = 0; $try < 2; $try++ ) {
		$suppress = $wpdb->suppress_errors( true );
		$taken    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is a row of its own, written to the database directly.
			$wpdb->options,
			array(
				'option_name'  => $name,
				'option_value' => $token,
				'autoload'     => 'no',
			),
			array( '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );

		if ( 1 === (int) $taken ) {
			return $token;
		}

		$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must be read from the database itself, never a cache.

		// Held by a live request, or gone in the moment between the two queries: try again once, then give up.
		if ( '' !== $held && (int) $held >= time() - 120 ) {
			return '';
		}

		if ( '' !== $held ) {
			blueworx_install_unlock( $name, $held );
		}
	}

	return '';
}

/**
 * Lets go of a lock, if it is still the one with this token.
 *
 * @param string $name  Lock name.
 * @param string $token What blueworx_install_lock() returned.
 * @return void
 */
function blueworx_install_unlock( $name, $token ) {
	global $wpdb;

	// Pairs with the insert in blueworx_install_lock().
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete(
		$wpdb->options,
		array(
			'option_name'  => $name,
			'option_value' => $token,
		),
		array( '%s', '%s' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Reads an option from the database, never from a cache.
 *
 * For the moment after taking a lock, when another request may have just
 * written what this one is about to make.
 *
 * @param string $name     Option name.
 * @param mixed  $fallback Value when there is none.
 * @return mixed
 */
function blueworx_option_fresh( $name, $fallback = false ) {
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	return get_option( $name, $fallback );
}

/**
 * Loads the frame's stylesheet: the footer, the header layouts and the pages.
 *
 * After the design system's own enqueue at 5, which the stylesheet depends on.
 *
 * @return void
 */
function blueworx_frame_enqueue() {
	if ( ! blueworx_frame_enabled() ) {
		return;
	}

	wp_enqueue_style( 'blueworx-frame', BLUEWORX_LABS_URL . 'assets/css/frame.css', array( 'blueworx-design' ), blueworx_get_admin_asset_version( 'assets/css/frame.css' ) );
}
add_action( 'wp_enqueue_scripts', 'blueworx_frame_enqueue', 6 );

/**
 * Marks the body while the frame is drawn, so a plugin's styles can tell.
 *
 * @param array $classes Body classes.
 * @return array
 */
function blueworx_frame_body_class( $classes ) {
	if ( blueworx_frame_enabled() ) {
		$classes[] = 'blueworx-frame';
	}

	return $classes;
}
add_filter( 'body_class', 'blueworx_frame_body_class' );

/**
 * The brand: the site's logo when it has one, its name when it has not.
 *
 * Always a link home. The logo image carries the site's name as its text, so
 * a screen reader hears the same thing either way.
 *
 * @param string $name     Site name.
 * @param string $logo_url Logo image address, or '' for none.
 * @param string $home_url Address to link to.
 * @return string
 */
function blueworx_frame_brand_html( $name, $logo_url, $home_url ) {
	$name     = trim( (string) $name );
	$logo_url = trim( (string) $logo_url );

	$body = '' !== $logo_url
		? '<img class="blueworx-brand__logo" src="' . blueworx_frame_e( $logo_url ) . '" alt="' . blueworx_frame_e( $name ) . '">'
		: '<span class="blueworx-brand__name">' . blueworx_frame_e( $name ) . '</span>';

	return '<a class="blueworx-brand" href="' . blueworx_frame_e( $home_url ) . '" rel="home">' . $body . '</a>';
}

/**
 * The logo for dark backgrounds, from the Design screen, or '' when none is set.
 *
 * @param string $size Image size: the big logo footer wants it full size.
 * @return string
 */
function blueworx_frame_dark_logo_url( $size = 'medium' ) {
	$settings = function_exists( 'blueworx_design_settings' ) ? blueworx_design_settings() : array();
	$logo_id  = isset( $settings['logo_dark'] ) ? (int) $settings['logo_dark'] : 0;

	if ( $logo_id <= 0 ) {
		return '';
	}

	$url = wp_get_attachment_image_url( $logo_id, $size );

	return is_string( $url ) ? trim( $url ) : '';
}

/**
 * The pages a site with no menu yet shows: its top-level published pages.
 *
 * Never the store's own pages: checkout, the thank-you page and the dashboard
 * are places a visitor is sent, not places to browse to.
 *
 * @return array<int,array{label:string,href:string,current:bool}>
 */
function blueworx_frame_fallback_pages() {
	$pages = get_pages(
		array(
			'parent'      => 0,
			'sort_column' => 'menu_order,post_title',
			'number'      => 8,
			'post_status' => 'publish',
		)
	);

	if ( ! is_array( $pages ) ) {
		return array();
	}

	$excluded = blueworx_frame_excluded_page_ids();
	$current  = (int) get_queried_object_id();
	$out      = array();

	foreach ( $pages as $page ) {
		$id = (int) $page->ID;

		if ( in_array( $id, $excluded, true ) ) {
			continue;
		}

		$out[] = array(
			'label'   => (string) get_the_title( $page ),
			'href'    => (string) get_permalink( $page ),
			'current' => $id === $current,
		);
	}

	return $out;
}

/**
 * The header's actions: a button or two at the right of the bar.
 *
 * The theme offers one of its own, a link to the member area on a site with
 * a shop; a plugin adds more through the filter, or takes that one away. The
 * header layouts print them through the [blueworx_header_actions] shortcode,
 * so they follow the visitor: Sign in, then My account.
 *
 * @return array<int,array{label:string,href:string,variant:string}>
 */
function blueworx_frame_actions() {
	$actions = array();

	if ( function_exists( 'blueworx_feature_enabled' ) && blueworx_feature_enabled( 'store_pages' )
		&& function_exists( 'blueworx_store_surecart_active' ) && blueworx_store_surecart_active()
		&& function_exists( 'blueworx_store_page_url' ) ) {
		$dashboard = blueworx_store_page_url( 'dashboard' );

		if ( '' !== $dashboard ) {
			$actions[] = array(
				'label'   => is_user_logged_in() ? __( 'My account', 'blueworx-labs-wordpress' ) : __( 'Sign in', 'blueworx-labs-wordpress' ),
				'href'    => is_user_logged_in() ? $dashboard : wp_login_url( $dashboard ),
				'variant' => 'secondary',
			);
		}
	}

	/**
	 * Filters the header's actions.
	 *
	 * @param array $actions Each a label, an href and a variant: 'primary' or 'secondary'.
	 */
	return (array) apply_filters( 'blueworx_header_actions', $actions );
}

/**
 * The actions as buttons.
 *
 * @param array<int,array{label:string,href:string,variant?:string}> $actions Actions.
 * @param string                                                     $extra   Extra class on each button.
 * @return string
 */
function blueworx_frame_actions_html( $actions, $extra = '' ) {
	$out = '';

	foreach ( (array) $actions as $action ) {
		$label = trim( (string) ( $action['label'] ?? '' ) );
		$href  = trim( (string) ( $action['href'] ?? '' ) );

		if ( '' === $label || '' === $href ) {
			continue;
		}

		$variant    = 'primary' === ( $action['variant'] ?? '' ) ? 'primary' : 'secondary';
		$list_class = 'blueworx-btn blueworx-btn--' . $variant . ( '' !== $extra ? ' ' . $extra : '' );
		$out       .= '<a class="' . blueworx_frame_e( $list_class ) . '" href="' . blueworx_frame_e( $href ) . '">' . blueworx_frame_e( $label ) . '</a>';
	}

	return $out;
}

/**
 * The social links the Design screen holds, as label and address pairs.
 *
 * Text, not icons: the names are short, every reader knows them, and a row
 * of words needs no icon file to ship or to describe.
 *
 * @param array<string,string> $social Addresses keyed by network.
 * @param array<string,string> $labels Labels keyed by network.
 * @return array<int,array{label:string,href:string}>
 */
function blueworx_frame_social_links( $social, $labels ) {
	$out = array();

	foreach ( (array) $labels as $network => $label ) {
		$href = isset( $social[ $network ] ) ? trim( (string) $social[ $network ] ) : '';

		if ( '' === $href ) {
			continue;
		}

		$out[] = array(
			'label' => (string) $label,
			'href'  => $href,
		);
	}

	return $out;
}

/**
 * The legal pages linked at the foot of every page.
 *
 * WordPress's own privacy policy page when it is published. The cookies page
 * and the terms join it through the filter, from the module that owns them.
 *
 * @return array<int,array{label:string,href:string}>
 */
function blueworx_frame_legal_links() {
	$links   = array();
	$privacy = (int) get_option( 'wp_page_for_privacy_policy', 0 );

	if ( $privacy > 0 && 'publish' === get_post_status( $privacy ) ) {
		$links[] = array(
			'label' => (string) get_the_title( $privacy ),
			'href'  => (string) get_permalink( $privacy ),
		);
	}

	/**
	 * Filters the legal links in the footer.
	 *
	 * @param array $links Each a label and an href.
	 */
	return (array) apply_filters( 'blueworx_footer_legal_links', $links );
}

/**
 * The copyright line.
 *
 * @param int    $year Current year.
 * @param string $name Site name.
 * @return string
 */
function blueworx_frame_copyright( $year, $name ) {
	$name = trim( (string) $name );

	return '' === $name ? sprintf( '© %d', (int) $year ) : sprintf( '© %d %s', (int) $year, $name );
}

/**
 * A row of plain links, or '' when there are none.
 *
 * A link may carry attrs: a role and data attributes, nothing else.
 *
 * @param array<int,array{label:string,href:string,attrs?:array<string,string>}> $links Links.
 * @param string                                                                 $list_class Class on each link.
 * @return string
 */
function blueworx_frame_links_html( $links, $list_class ) {
	$out = '';

	foreach ( (array) $links as $link ) {
		$label = trim( (string) ( $link['label'] ?? '' ) );
		$href  = trim( (string) ( $link['href'] ?? '' ) );

		if ( '' === $label || '' === $href ) {
			continue;
		}

		$attrs = '';

		// Only a role and data attributes: enough for a link a script picks up
		// (the cookie settings link), never an event handler or a style.
		foreach ( (array) ( $link['attrs'] ?? array() ) as $name => $value ) {
			if ( is_string( $name ) && preg_match( '/^(role|data-[a-z0-9-]+)$/', $name ) ) {
				$attrs .= ' ' . $name . '="' . blueworx_frame_e( $value ) . '"';
			}
		}

		$out .= '<a class="' . blueworx_frame_e( $list_class ) . '" href="' . blueworx_frame_e( $href ) . '"' . $attrs . '>' . blueworx_frame_e( $label ) . '</a>';
	}

	return $out;
}

/**
 * Whether a page shows its title above its content.
 *
 * Every page but the front page: a home page is almost always led by a hero
 * block that carries its own heading, and a second one above it reads as a
 * mistake.
 *
 * @param bool $is_front Whether this is the site's front page.
 * @return bool
 */
function blueworx_frame_shows_title( $is_front ) {
	/**
	 * Filters whether the page title is drawn above the content.
	 *
	 * @param bool $shown True to draw it.
	 */
	return (bool) apply_filters( 'blueworx_page_title_shown', ! $is_front );
}
