<?php
/**
 * The bottom bar on a phone.
 *
 * Below the width where the sidebar becomes a drawer, a row of icons along the
 * foot of the screen takes you straight to the places people use most: forms,
 * SEO, the Dashboard, the Guides and Support access. Icons only, each the same
 * icon its row has in the sidebar, each with its name for a screen reader.
 *
 * Built from the admin menu as it stands for the person looking at it, so an
 * item whose plugin is not running, or whose screen they cannot open, is not
 * there. With fewer than two items left there is nothing worth a bar, and none
 * is drawn.
 *
 * Part of the admin re-skin: drawn only while that is on, because the drawer it
 * sits beside, and the icons it borrows, are the re-skin's. Shell chrome like
 * the top bar's site switcher, so its classes are blueworx- ones: the shared
 * design system has no tab bar pattern yet.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The menu rows the bar links to, in the order they appear.
 *
 * Top-level menu slugs: SureForms, SureRank, the Dashboard, BlueWorx Guides and
 * BlueWorx Support access.
 *
 * @return string[] Menu slugs.
 */
function blueworx_mobile_bar_slugs() {
	/**
	 * Filters the menu rows the phone's bottom bar links to, in order.
	 *
	 * @param string[] $slugs Top-level menu slugs.
	 */
	return (array) apply_filters(
		'blueworx_mobile_bar_slugs',
		array( 'sureforms_menu', 'surerank', 'index.php', 'blueworx-guides', 'blueworx-support' )
	);
}

/**
 * Whether the bar can be drawn on this screen at all.
 *
 * Not in the block editor: on a phone it has a toolbar of its own pinned to the
 * foot of the screen, and the bar would sit on top of it.
 *
 * @return bool True when it can.
 */
function blueworx_mobile_bar_allowed() {
	if ( ! is_admin() || wp_doing_ajax() || ! blueworx_admin_theme_enabled() ) {
		return false;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
		return false;
	}

	return true;
}

/**
 * Where a menu row's link goes.
 *
 * The same rule the sidebar follows: a row with a submenu opens its first item.
 *
 * @param array $row A top-level row of the admin menu.
 * @return string Admin URL.
 */
function blueworx_mobile_bar_url( $row ) {
	global $submenu;

	$file = (string) $row[2];

	if ( ! empty( $submenu[ $file ] ) ) {
		$first = reset( $submenu[ $file ] );

		if ( isset( $first[2] ) && '' !== (string) $first[2] ) {
			$file = (string) $first[2];
		}
	}

	if ( false !== strpos( $file, '.php' ) ) {
		return admin_url( $file );
	}

	return add_query_arg( 'page', $file, admin_url( 'admin.php' ) );
}

/**
 * A menu row's name, without the count bubble some rows carry.
 *
 * @param array $row A top-level row of the admin menu.
 * @return string Plain name.
 */
function blueworx_mobile_bar_label( $row ) {
	$label = isset( $row[0] ) ? (string) $row[0] : '';
	$label = preg_replace( '#<span[^>]*>.*?</span>#s', '', $label );

	return trim( wp_strip_all_tags( (string) $label ) );
}

/**
 * The icon a menu row has in the sidebar, for the bar.
 *
 * Four kinds of icon reach the sidebar, and each is drawn the same way here:
 * the design's own line icon on a row the re-skin has given one, a Dashicon, an
 * SVG handed over as a data address (drawn as a mask, so it takes the bar's
 * colour as the sidebar's does), or a picture. A plugin that draws its icon
 * with a stylesheet of its own instead (SureRank does) leaves nothing here to
 * read, so the bar's script copies it from the sidebar row once the page is
 * up, over a plain placeholder icon.
 *
 * @param array $row A top-level row of the admin menu.
 * @return string HTML.
 */
function blueworx_mobile_bar_icon( $row ) {
	$slug    = (string) $row[2];
	$classes = isset( $row[4] ) ? (string) $row[4] : '';
	$icon    = isset( $row[6] ) ? (string) $row[6] : '';

	if ( false !== strpos( $classes, 'bw-has-icon' ) ) {
		$svg = blueworx_get_admin_menu_icon( $slug, 22 );

		if ( '' !== $svg ) {
			return '<span class="blueworx-mobilebar__glyph" aria-hidden="true">' . wp_kses( $svg, blueworx_get_svg_kses_allowlist() ) . '</span>';
		}
	}

	if ( 0 === strpos( $icon, 'dashicons-' ) ) {
		return sprintf( '<span class="blueworx-mobilebar__glyph dashicons %s" aria-hidden="true"></span>', esc_attr( $icon ) );
	}

	// The address itself goes into a rule printed beside the bar; see
	// blueworx_mobile_bar_mask().
	if ( '' !== blueworx_mobile_bar_mask( $icon ) ) {
		return '<span class="blueworx-mobilebar__glyph blueworx-mobilebar__glyph--mask" aria-hidden="true"></span>';
	}

	if ( 1 === preg_match( '#^https?://#i', $icon ) ) {
		return sprintf( '<img class="blueworx-mobilebar__glyph" src="%s" alt="" aria-hidden="true" />', esc_url( $icon ) );
	}

	$row_id = isset( $row[5] ) ? blueworx_sanitize_admin_menu_id( $row[5] ) : '';

	return sprintf(
		'<span class="blueworx-mobilebar__glyph" data-bw-copy-icon="%1$s" aria-hidden="true">%2$s</span>',
		esc_attr( $row_id ),
		blueworx_ds_icon( 'layout-grid', 22 )
	);
}

/**
 * A menu icon given as an SVG data address, or an empty string if it is not one.
 *
 * Only a plain base64 address is taken, so what is printed into a stylesheet
 * can never be anything but one.
 *
 * @param string $icon The row's icon field.
 * @return string The address, or an empty string.
 */
function blueworx_mobile_bar_mask( $icon ) {
	return 1 === preg_match( '#^data:image/svg\+xml;base64,[A-Za-z0-9+/=]+$#', (string) $icon ) ? (string) $icon : '';
}

/**
 * The bar's items for the person looking at the screen.
 *
 * Read from the admin menu, which WordPress has already trimmed to what this
 * person may open; the capability is checked again anyway, rather than trusting
 * that nothing edited the list after it was built. A row hidden with the menu
 * editor is still in the list and still opens, so it stays in the bar.
 *
 * @return array[] Each with slug, label, url, icon and active.
 */
function blueworx_mobile_bar_items() {
	global $menu;

	if ( ! blueworx_mobile_bar_allowed() ) {
		return array();
	}

	$rows = array();

	foreach ( (array) $menu as $row ) {
		if ( isset( $row[1], $row[2] ) && ! isset( $rows[ (string) $row[2] ] ) ) {
			$rows[ (string) $row[2] ] = $row;
		}
	}

	$parent = function_exists( 'get_admin_page_parent' ) ? (string) get_admin_page_parent() : '';
	$items  = array();

	foreach ( blueworx_mobile_bar_slugs() as $slug ) {
		$slug = (string) $slug;

		if ( ! isset( $rows[ $slug ] ) || ! current_user_can( $rows[ $slug ][1] ) ) {
			continue;
		}

		$label = blueworx_mobile_bar_label( $rows[ $slug ] );

		if ( '' === $label ) {
			continue;
		}

		$items[] = array(
			'slug'   => $slug,
			'label'  => $label,
			'url'    => blueworx_mobile_bar_url( $rows[ $slug ] ),
			'icon'   => blueworx_mobile_bar_icon( $rows[ $slug ] ),
			'mask'   => blueworx_mobile_bar_mask( isset( $rows[ $slug ][6] ) ? $rows[ $slug ][6] : '' ),
			'active' => $parent === $slug,
		);
	}

	return count( $items ) >= 2 ? $items : array();
}

/**
 * Marks the page as having the bar, so the page can leave room for it.
 *
 * @param string $classes Space-separated body classes.
 * @return string Body classes.
 */
function blueworx_mobile_bar_body_class( $classes ) {
	if ( empty( blueworx_mobile_bar_items() ) ) {
		return $classes;
	}

	return trim( $classes . ' blueworx-has-mobilebar' );
}
add_filter( 'admin_body_class', 'blueworx_mobile_bar_body_class' );

/**
 * Loads the bar's stylesheet and its script, on screens that have the bar.
 *
 * @return void
 */
function blueworx_enqueue_mobile_bar() {
	if ( empty( blueworx_mobile_bar_items() ) ) {
		return;
	}

	blueworx_enqueue_admin_design_style();

	wp_enqueue_style(
		'blueworx-admin-mobile-bar',
		BLUEWORX_LABS_URL . 'assets/css/admin-mobile-bar.css',
		array( 'blueworx-admin-design', 'dashicons' ),
		blueworx_get_admin_asset_version( 'assets/css/admin-mobile-bar.css' )
	);

	wp_enqueue_script(
		'blueworx-admin-mobile-bar',
		BLUEWORX_LABS_URL . 'assets/js/admin-mobile-bar.js',
		array(),
		blueworx_get_admin_asset_version( 'assets/js/admin-mobile-bar.js' ),
		true
	);
}
add_action( 'admin_enqueue_scripts', 'blueworx_enqueue_mobile_bar', 20 );

/**
 * Prints the bar.
 *
 * Hidden by its stylesheet above the phone width, so the desktop never shows it.
 *
 * @return void
 */
function blueworx_render_mobile_bar() {
	$items = blueworx_mobile_bar_items();

	if ( empty( $items ) ) {
		return;
	}

	$links = '';
	$masks = '';

	foreach ( $items as $item ) {
		if ( '' !== $item['mask'] && false !== strpos( $item['icon'], 'blueworx-mobilebar__glyph--mask' ) ) {
			$masks .= sprintf(
				'.blueworx-mobilebar [data-bw-mobilebar-item="%1$s"] .blueworx-mobilebar__glyph--mask{--blueworx-mobilebar-mask:url("%2$s")}',
				esc_attr( $item['slug'] ),
				$item['mask'] // Only ever a base64 data address; see blueworx_mobile_bar_mask().
			);
		}

		$links .= sprintf(
			'<li class="blueworx-mobilebar__item"><a class="blueworx-mobilebar__link%1$s" href="%2$s" aria-label="%3$s" title="%3$s" data-bw-mobilebar-item="%4$s"%5$s>%6$s</a></li>',
			$item['active'] ? ' is-active' : '',
			esc_url( $item['url'] ),
			esc_attr( $item['label'] ),
			esc_attr( $item['slug'] ),
			$item['active'] ? ' aria-current="page"' : '',
			$item['icon'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by blueworx_mobile_bar_icon().
		);
	}

	if ( '' !== $masks ) {
		echo '<style id="blueworx-admin-mobile-bar-icons">' . $masks . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from checked values above.
	}

	printf(
		'<nav class="blueworx-mobilebar" data-testid="bw-mobilebar" aria-label="%1$s"><ul class="blueworx-mobilebar__list">%2$s</ul></nav>',
		esc_attr__( 'Quick links', 'blueworx-labs-wordpress' ),
		$links // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped piece by piece above.
	);
}
add_action( 'admin_footer', 'blueworx_render_mobile_bar' );
