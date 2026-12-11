<?php
/**
 * The page frame: the header and footer around every public page.
 *
 * One header, one footer, on every page the theme draws, so a site looks like
 * one site whether the page is a plain WordPress page, a blog post or a page a
 * plugin fills. The header carries the brand, the primary menu and up to a
 * couple of actions; the footer the brand again, a second menu, the social
 * links from the Design screen, the legal pages and the copyright line.
 *
 * Drawn only with the Site styles switch on, for the same reason the base
 * styles are: a site that had the theme before this existed must not grow a
 * header the day it updates. New sites start with it on. A plugin that draws
 * its own chrome, the way Clubhouse does, says so through the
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

/** The width below which the menu folds into the drawer. Mirrored in frame.css. */
define( 'BLUEWORX_FRAME_PHONE_WIDTH', 900 );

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

	$enabled = true;

	if ( class_exists( 'Blueworx_Clubhouse_External_Chrome' ) && is_callable( array( 'Blueworx_Clubhouse_External_Chrome', 'applies' ) ) && Blueworx_Clubhouse_External_Chrome::applies() ) {
		$enabled = false;
	}

	/**
	 * Whether the theme draws its header and footer on this request.
	 *
	 * A plugin that renders a complete page of its own returns false.
	 *
	 * @param bool $enabled True to draw the frame.
	 */
	return (bool) apply_filters( 'blueworx_site_frame', $enabled );
}

/**
 * Which layout the header or the footer uses, from the Design screen.
 *
 * @param string $part 'header' or 'footer'.
 * @return string 'standard', or the layout's name: 'bold' for the header,
 *                'logo' for the footer.
 */
function blueworx_frame_layout( $part ) {
	$settings = function_exists( 'blueworx_design_settings' ) ? blueworx_design_settings() : array();
	$layout   = isset( $settings[ $part ] ) && is_string( $settings[ $part ] ) ? $settings[ $part ] : 'standard';

	/**
	 * Filters the layout of the header or the footer on this request.
	 *
	 * @param string $layout The layout's name.
	 * @param string $part   'header' or 'footer'.
	 */
	return (string) apply_filters( 'blueworx_frame_layout', $layout, $part );
}

/**
 * Whether the header sits see-through over the page's top photo.
 *
 * Only the bold header does this. The Design screen turns it on for the home
 * page; a plugin that knows which of its pages open with a photo says so for
 * those through the filter.
 *
 * @return bool
 */
function blueworx_frame_header_over_photo() {
	if ( 'bold' !== blueworx_frame_layout( 'header' ) ) {
		return false;
	}

	$settings = function_exists( 'blueworx_design_settings' ) ? blueworx_design_settings() : array();
	$over     = isset( $settings['header_photo'] ) && 'home' === $settings['header_photo'] && is_front_page();

	/**
	 * Filters whether the header sits over the page's top photo.
	 *
	 * @param bool $over True for a see-through header with light text.
	 */
	return (bool) apply_filters( 'blueworx_header_over_photo', $over );
}

/**
 * The header element's classes. Pure.
 *
 * @param string $layout     The header layout.
 * @param bool   $over_photo Whether it sits over the top photo.
 * @return string
 */
function blueworx_frame_header_classes( $layout, $over_photo ) {
	if ( 'bold' !== $layout ) {
		return 'blueworx-header';
	}

	return 'blueworx-header blueworx-header--bold' . ( $over_photo ? ' blueworx-header--photo' : '' );
}

/**
 * Adds a menu item's description inside its link. Pure.
 *
 * Inside the link, so the whole block in the drop-down is one target.
 *
 * @param string $item_output The item's markup.
 * @param string $description The description.
 * @return string
 */
function blueworx_frame_described_link( $item_output, $description ) {
	$description = trim( (string) $description );
	$end         = strrpos( (string) $item_output, '</a>' );

	if ( '' === $description || false === $end ) {
		return (string) $item_output;
	}

	return substr( $item_output, 0, $end ) . '<span class="blueworx-nav__desc">' . blueworx_frame_e( $description ) . '</span>' . substr( $item_output, $end );
}

/**
 * Shows menu descriptions in the bold header's drop-downs.
 *
 * WordPress keeps a description on every menu item but prints none. Only
 * sub-menu items of the header menu get one, and only in the bold header, so
 * a site on the standard header sees no change.
 *
 * @param string   $item_output The item's markup.
 * @param WP_Post  $item        The menu item.
 * @param int      $depth       How deep the item sits; 0 is the top row.
 * @param stdClass $args        The menu's arguments.
 * @return string
 */
function blueworx_frame_menu_description( $item_output, $item, $depth, $args ) {
	if ( $depth < 1 || ! isset( $args->theme_location ) || 'primary' !== $args->theme_location || 'bold' !== blueworx_frame_layout( 'header' ) ) {
		return $item_output;
	}

	return blueworx_frame_described_link( $item_output, isset( $item->description ) ? $item->description : '' );
}
add_filter( 'walker_nav_menu_start_el', 'blueworx_frame_menu_description', 10, 4 );

/**
 * Registers the two menu locations.
 *
 * @return void
 */
function blueworx_frame_register_menus() {
	register_nav_menus(
		array(
			'primary' => __( 'Header menu', 'blueworx-labs-wordpress' ),
			'footer'  => __( 'Footer menu', 'blueworx-labs-wordpress' ),
		)
	);
}
add_action( 'after_setup_theme', 'blueworx_frame_register_menus' );

/**
 * Loads the frame's stylesheet and the small script behind the phone menu.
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
	wp_enqueue_script( 'blueworx-frame', BLUEWORX_LABS_URL . 'assets/js/frame.js', array(), blueworx_get_admin_asset_version( 'assets/js/frame.js' ), true );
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

		// So a page's opening section can tell the header is laid over it.
		if ( blueworx_frame_header_over_photo() ) {
			$classes[] = 'blueworx-header-over-photo';
		}
	}

	return $classes;
}
add_filter( 'body_class', 'blueworx_frame_body_class' );

/**
 * Drops WordPress's per-item ids from the theme's menus.
 *
 * The header menu is drawn twice, once in the bar and once in the phone
 * drawer, and an id may only appear once in a document.
 *
 * @param string   $id   The id WordPress would print.
 * @param WP_Post  $item The menu item.
 * @param stdClass $args The menu's arguments.
 * @return string
 */
function blueworx_frame_menu_item_id( $id, $item, $args ) {
	return isset( $args->theme_location ) && in_array( $args->theme_location, array( 'primary', 'footer' ), true ) ? '' : $id;
}
add_filter( 'nav_menu_item_id', 'blueworx_frame_menu_item_id', 10, 3 );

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
 * The site's logo for the header, or '' when none is set.
 *
 * The custom logo WordPress keeps, which the Design screen also shows as the
 * site's main logo. The site icon is not used here: it is a square mark made
 * for a browser tab, and the header has room for the full logo.
 *
 * @return string
 */
function blueworx_frame_logo_url() {
	$logo_id = (int) get_theme_mod( 'custom_logo', 0 );

	if ( $logo_id <= 0 ) {
		return '';
	}

	$url = wp_get_attachment_image_url( $logo_id, 'medium' );

	return is_string( $url ) ? trim( $url ) : '';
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
 * A menu, as a list of links.
 *
 * Nested lists for sub-menus, with the classes WordPress gives them, so the
 * same markup serves the bar, the drawer and the footer.
 *
 * @param string $location   Menu location.
 * @param string $list_class      Class for the list.
 * @param string $aria_label What the nav is for.
 * @return string
 */
function blueworx_frame_menu_html( $location, $list_class, $aria_label ) {
	$menu = wp_nav_menu(
		array(
			'theme_location' => $location,
			'container'      => false,
			'menu_class'     => $list_class,
			'items_wrap'     => '<ul class="%2$s">%3$s</ul>',
			'fallback_cb'    => false,
			'echo'           => false,
			'depth'          => 'footer' === $location ? 1 : 2,
		)
	);

	if ( ! is_string( $menu ) || '' === trim( $menu ) ) {
		$menu = blueworx_frame_pages_html( blueworx_frame_fallback_pages(), $list_class );
	}

	if ( '' === $menu ) {
		return '';
	}

	return '<nav class="blueworx-nav" aria-label="' . blueworx_frame_e( $aria_label ) . '">' . $menu . '</nav>';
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

	$front = (int) get_option( 'page_on_front', 0 );
	$store = array();

	if ( function_exists( 'blueworx_store_pages' ) && function_exists( 'blueworx_store_page_id' ) ) {
		foreach ( array_keys( blueworx_store_pages() ) as $key ) {
			$store[] = (int) blueworx_store_page_id( $key );
		}
	}

	$current = (int) get_queried_object_id();
	$out     = array();

	foreach ( $pages as $page ) {
		$id = (int) $page->ID;

		if ( $id === $front || in_array( $id, $store, true ) ) {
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
 * A list of pages as menu markup, with the classes a real menu gets.
 *
 * @param array<int,array{label:string,href:string,current?:bool}> $pages Pages.
 * @param string                                                   $list_class Class for the list.
 * @return string '' when there are no pages.
 */
function blueworx_frame_pages_html( $pages, $list_class ) {
	$items = '';

	foreach ( (array) $pages as $page ) {
		$label = trim( (string) ( $page['label'] ?? '' ) );
		$href  = trim( (string) ( $page['href'] ?? '' ) );

		if ( '' === $label || '' === $href ) {
			continue;
		}

		$current = ! empty( $page['current'] );
		$items  .= '<li class="menu-item' . ( $current ? ' current-menu-item' : '' ) . '">'
			. '<a href="' . blueworx_frame_e( $href ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>'
			. blueworx_frame_e( $label ) . '</a></li>';
	}

	return '' === $items ? '' : '<ul class="' . blueworx_frame_e( $list_class ) . '">' . $items . '</ul>';
}

/**
 * The header's actions: a button or two at the right of the bar.
 *
 * The theme offers one of its own, a link to the member area on a site with
 * a shop; a plugin adds more through the filter, or takes that one away.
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
 * @param string                                                     $extra   Extra class on each button, e.g. for the drawer.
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
 * The header, as markup.
 *
 * Pure: the brand, the menu and the actions arrive built.
 *
 * On a phone the menu and the actions move into a drawer under a menu button.
 * The drawer is a details element, so it opens with no script at all; the
 * script only closes it when the visitor taps elsewhere or presses Escape.
 *
 * @param string $brand   From blueworx_frame_brand_html().
 * @param string $menu    From blueworx_frame_menu_html(), or ''.
 * @param string $actions From blueworx_frame_actions_html(), for the bar.
 * @param string $drawer  The same actions for the drawer, or ''.
 * @param string $classes From blueworx_frame_header_classes().
 * @return string
 */
function blueworx_frame_header_html( $brand, $menu, $actions, $drawer = '', $classes = 'blueworx-header' ) {
	$drawer_body = $drawer . $menu;

	$out = '<header class="' . blueworx_frame_e( $classes ) . '"><div class="blueworx-header__inner">'
		. $brand
		. '<div class="blueworx-header__nav">' . $menu . '</div>'
		. '<div class="blueworx-header__actions">' . $actions;

	if ( '' !== trim( $drawer_body ) ) {
		$out .= '<details class="blueworx-menu">'
			. '<summary class="blueworx-menu__button" aria-label="' . blueworx_frame_e( __( 'Menu', 'blueworx-labs-wordpress' ) ) . '">'
			. '<span class="blueworx-menu__bars" aria-hidden="true"></span></summary>'
			. '<div class="blueworx-menu__drawer">' . $drawer_body . '</div>'
			. '</details>';
	}

	return $out . '</div></div></header>';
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
 * The footer, as markup. Pure.
 *
 * Every part is drawn only when there is something to draw: an empty nav
 * announces a landmark holding nothing, which is worse than no nav.
 *
 * @param array<string,mixed> $args brand, tagline, menu, social (links), legal (links), copyright.
 * @return string
 */
function blueworx_frame_footer_html( $args ) {
	$brand     = (string) ( $args['brand'] ?? '' );
	$tagline   = trim( (string) ( $args['tagline'] ?? '' ) );
	$menu      = (string) ( $args['menu'] ?? '' );
	$social    = blueworx_frame_links_html( $args['social'] ?? array(), 'blueworx-footer__social-link' );
	$legal     = blueworx_frame_links_html( $args['legal'] ?? array(), 'blueworx-footer__legal-link' );
	$copyright = trim( (string) ( $args['copyright'] ?? '' ) );

	$out = '<footer class="blueworx-footer"><div class="blueworx-footer__inner">'
		. '<div class="blueworx-footer__brand">' . $brand;

	if ( '' !== $tagline ) {
		$out .= '<p class="blueworx-footer__tagline">' . blueworx_frame_e( $tagline ) . '</p>';
	}

	if ( '' !== $social ) {
		$out .= '<nav class="blueworx-footer__social" aria-label="' . blueworx_frame_e( __( 'Social links', 'blueworx-labs-wordpress' ) ) . '">' . $social . '</nav>';
	}

	$out .= '</div>';

	if ( '' !== trim( $menu ) ) {
		$out .= '<div class="blueworx-footer__menu">' . $menu . '</div>';
	}

	$out .= '</div>';

	if ( '' !== $copyright || '' !== $legal ) {
		$out .= '<div class="blueworx-footer__bottom">';

		if ( '' !== $copyright ) {
			$out .= '<span class="blueworx-footer__copyright">' . blueworx_frame_e( $copyright ) . '</span>';
		}

		if ( '' !== $legal ) {
			$out .= '<nav class="blueworx-footer__legal" aria-label="' . blueworx_frame_e( __( 'Legal', 'blueworx-labs-wordpress' ) ) . '">' . $legal . '</nav>';
		}

		$out .= '</div>';
	}

	return $out . '</footer>';
}

/**
 * Who built the site, credited in the big logo footer.
 *
 * @return array{label?:string,href?:string} Empty for no credit.
 */
function blueworx_frame_credit() {
	/**
	 * Filters the credit in the big logo footer.
	 *
	 * @param array $credit A label and an href; an empty array for none.
	 */
	return (array) apply_filters(
		'blueworx_footer_credit',
		array(
			'label' => __( 'Website by BlueWorx', 'blueworx-labs-wordpress' ),
			'href'  => 'https://blueworx.io/',
		)
	);
}

/**
 * The big logo footer, as markup. Pure.
 *
 * A dark band with the logo large in the middle, then one line under a rule:
 * the copyright on the left, the legal pages and the credit on the right.
 *
 * @param array<string,mixed> $args brand, copyright, legal (links), credit (one link).
 * @return string
 */
function blueworx_frame_footer_logo_html( $args ) {
	$brand     = (string) ( $args['brand'] ?? '' );
	$copyright = trim( (string) ( $args['copyright'] ?? '' ) );
	$legal     = blueworx_frame_links_html( $args['legal'] ?? array(), 'blueworx-footer__legal-link' );
	$credit    = ! empty( $args['credit'] ) && is_array( $args['credit'] ) ? blueworx_frame_links_html( array( $args['credit'] ), 'blueworx-footer__credit' ) : '';

	$out = '<footer class="blueworx-footer blueworx-footer--logo"><div class="blueworx-footer__inner">';

	if ( '' !== $brand ) {
		$out .= '<div class="blueworx-footer__logo">' . $brand . '</div>';
	}

	if ( '' !== $copyright || '' !== $legal || '' !== $credit ) {
		$out .= '<div class="blueworx-footer__row">';

		if ( '' !== $copyright ) {
			$out .= '<span class="blueworx-footer__copyright">' . blueworx_frame_e( $copyright ) . '</span>';
		}

		if ( '' !== $legal || '' !== $credit ) {
			$out .= '<div class="blueworx-footer__end">';

			if ( '' !== $legal ) {
				$out .= '<nav class="blueworx-footer__legal" aria-label="' . blueworx_frame_e( __( 'Legal', 'blueworx-labs-wordpress' ) ) . '">' . $legal . '</nav>';
			}

			$out .= $credit . '</div>';
		}

		$out .= '</div>';
	}

	return $out . '</div></footer>';
}

/**
 * Prints the header. Nothing at all when the frame is off.
 *
 * @return void
 */
function blueworx_frame_header() {
	if ( ! blueworx_frame_enabled() ) {
		return;
	}

	/**
	 * Fires before the theme's header. For a banner above it.
	 */
	do_action( 'blueworx_header_before' );

	$over_photo = blueworx_frame_header_over_photo();

	// Over a photo the light logo reads; the main one is made for light backgrounds.
	$logo = $over_photo ? blueworx_frame_dark_logo_url() : '';
	$logo = '' !== $logo ? $logo : blueworx_frame_logo_url();

	$brand   = blueworx_frame_brand_html( get_bloginfo( 'name' ), $logo, home_url( '/' ) );
	$menu    = blueworx_frame_menu_html( 'primary', 'blueworx-nav__list', __( 'Primary', 'blueworx-labs-wordpress' ) );
	$actions = blueworx_frame_actions();
	$classes = blueworx_frame_header_classes( blueworx_frame_layout( 'header' ), $over_photo );

	echo blueworx_frame_header_html( $brand, $menu, blueworx_frame_actions_html( $actions ), blueworx_frame_actions_html( $actions, 'blueworx-menu__action' ), $classes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.

	/**
	 * Fires after the theme's header, before the page's content.
	 */
	do_action( 'blueworx_header_after' );
}

/**
 * Prints the footer. Nothing at all when the frame is off.
 *
 * @return void
 */
function blueworx_frame_footer() {
	if ( ! blueworx_frame_enabled() ) {
		return;
	}

	/**
	 * Fires before the theme's footer, after the page's content.
	 */
	do_action( 'blueworx_footer_before' );

	if ( 'logo' === blueworx_frame_layout( 'footer' ) ) {
		echo blueworx_frame_footer_logo_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			array(
				'brand'     => blueworx_frame_brand_html( get_bloginfo( 'name' ), blueworx_frame_dark_logo_url( 'full' ), home_url( '/' ) ),
				/* translators: %s: the copyright, e.g. "© 2026 Site name". */
				'copyright' => sprintf( __( '%s. All rights reserved.', 'blueworx-labs-wordpress' ), blueworx_frame_copyright( (int) current_time( 'Y' ), get_bloginfo( 'name' ) ) ),
				'legal'     => blueworx_frame_legal_links(),
				'credit'    => blueworx_frame_credit(),
			)
		);

		/** This action is documented below. */
		do_action( 'blueworx_footer_after' );

		return;
	}

	$settings = function_exists( 'blueworx_design_settings' ) ? blueworx_design_settings() : array();
	$labels   = function_exists( 'blueworx_design_social_networks' ) ? blueworx_design_social_networks() : array();

	echo blueworx_frame_footer_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		array(
			'brand'     => blueworx_frame_brand_html( get_bloginfo( 'name' ), '', home_url( '/' ) ),
			'tagline'   => get_bloginfo( 'description' ),
			'menu'      => blueworx_frame_menu_html( 'footer', 'blueworx-footer__list', __( 'Footer', 'blueworx-labs-wordpress' ) ),
			'social'    => blueworx_frame_social_links( isset( $settings['social'] ) ? (array) $settings['social'] : array(), $labels ),
			'legal'     => blueworx_frame_legal_links(),
			'copyright' => blueworx_frame_copyright( (int) current_time( 'Y' ), get_bloginfo( 'name' ) ),
		)
	);

	/**
	 * Fires after the theme's footer.
	 */
	do_action( 'blueworx_footer_after' );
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
