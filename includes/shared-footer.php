<?php
/**
 * The site footer: one shared (synced) block section, shown on every page.
 *
 * The footer is not a screen any more. The theme makes it once, as a synced
 * pattern (a wp_block post) built from ordinary blocks, and from then on it is
 * the site's own: edit it in the block editor and every page changes. The theme
 * never writes to it again, so a footer a site has built is never overwritten.
 *
 * It is made from the theme's footer layouts, with the BlueWorx credit, and
 * styled by assets/css/frame.css from the design's named styles, so it follows
 * the colours and fonts of the Design screen. What changes over time (the year,
 * the legal pages, the social links, the logo for dark backgrounds) is drawn by
 * four small shortcodes inside the blocks, so the footer never goes stale.
 *
 * Sites that had the old Theme > Footer screen carry across: the layout, the
 * menu and the credit on or off were noted by blueworx_frame_legacy_snapshot()
 * (includes/frame-migration.php) and are used once, to build the first footer.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option holding the footer's wp_block post id. */
define( 'BLUEWORX_FOOTER_OPTION', 'blueworx_footer_block' );

/**
 * The footer layouts the theme builds from.
 *
 * @return array<string,string> Layout => label.
 */
function blueworx_footer_layouts() {
	return array(
		'standard' => __( 'Standard: the site name, a menu and the social links', 'blueworx-labs-wordpress' ),
		'logo'     => __( 'Big logo on a dark band', 'blueworx-labs-wordpress' ),
	);
}

/**
 * A group block, as block markup. Pure.
 *
 * Only a class and what is inside: the saved markup of such a group is just a
 * div with the group's class, so the editor never reports it as changed.
 *
 * @param string $class_name Class on the group (no wp-block-group: the block adds it).
 * @param string $inner      Block markup inside.
 * @return string
 */
function blueworx_block_group( $class_name, $inner ) {
	return '<!-- wp:group {"className":"' . $class_name . '"} -->' . "\n"
		. '<div class="wp-block-group ' . $class_name . '">' . $inner . '</div>' . "\n"
		. '<!-- /wp:group -->' . "\n";
}

/**
 * A shortcode block, as block markup. Pure.
 *
 * @param string $shortcode The shortcode, with its brackets.
 * @return string
 */
function blueworx_block_shortcode( $shortcode ) {
	return "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->\n";
}

/**
 * A custom HTML block holding a shortcode, as block markup. Pure.
 *
 * Not the shortcode block: that one wraps what it draws in a paragraph, and a
 * nav inside a paragraph is not valid. The footer is drawn by
 * blueworx_footer_content(), which runs the shortcodes itself.
 *
 * @param string $shortcode The shortcode, with its brackets.
 * @return string
 */
function blueworx_block_html( $shortcode ) {
	return '<!-- wp:html -->
' . $shortcode . '
<!-- /wp:html -->
';
}

/**
 * A navigation block, as block markup. Pure.
 *
 * A menu when there is one. With none, the site's own pages, the same as the
 * old header and footer showed for a site with no menu yet: not the front page,
 * and never the store's own pages (see blueworx_frame_auto_menu_start()).
 *
 * @param int    $navigation_id A wp_navigation post id, or 0 for the site's pages.
 * @param string $overlay       'mobile' folds into a button on a phone; 'never' stays open.
 * @param string $class_name    Class on the navigation.
 * @return string
 */
function blueworx_block_navigation( $navigation_id, $overlay, $class_name ) {
	$attrs = array(
		'overlayMenu' => 'mobile' === $overlay ? 'mobile' : 'never',
		'className'   => $class_name,
	);

	if ( $navigation_id > 0 ) {
		return '<!-- wp:navigation ' . wp_json_encode( array_merge( array( 'ref' => (int) $navigation_id ), $attrs ) ) . " /-->\n";
	}

	return '<!-- wp:navigation ' . wp_json_encode( $attrs ) . " -->\n<!-- wp:page-list " . wp_json_encode( array( 'className' => BLUEWORX_AUTO_MENU_CLASS ) ) . " /-->\n<!-- /wp:navigation -->\n";
}

/**
 * The BlueWorx credit, as block markup. Pure.
 *
 * @return string
 */
function blueworx_footer_credit_block() {
	return '<!-- wp:paragraph {"className":"blueworx-footer__credit"} -->' . "\n"
		. '<p class="blueworx-footer__credit"><a href="https://blueworx.io/">' . esc_html__( 'Website by BlueWorx', 'blueworx-labs-wordpress' ) . '</a></p>' . "\n"
		. '<!-- /wp:paragraph -->' . "\n";
}

/**
 * The footer, as block markup. Pure.
 *
 * @param string $layout        'standard' or 'logo'.
 * @param bool   $credit        Whether the BlueWorx credit is in it.
 * @param int    $navigation_id The footer menu's wp_navigation post id, or 0.
 * @return string
 */
function blueworx_footer_blocks( $layout, $credit, $navigation_id ) {
	$credit_block = $credit ? blueworx_footer_credit_block() : '';

	if ( 'logo' === $layout ) {
		$row = blueworx_block_html( '[blueworx_copyright rights="yes"]' )
			. blueworx_block_group( 'blueworx-footer__end', blueworx_block_html( '[blueworx_legal_links]' ) . $credit_block );

		return blueworx_block_group(
			'blueworx-footer blueworx-footer--logo',
			blueworx_block_group(
				'blueworx-footer__inner',
				blueworx_block_group( 'blueworx-footer__logo', blueworx_block_html( '[blueworx_footer_brand]' ) )
				. blueworx_block_group( 'blueworx-footer__row', $row )
			)
		);
	}

	$brand = "<!-- wp:site-title {\"level\":0} /-->\n<!-- wp:site-tagline {\"className\":\"blueworx-footer__tagline\"} /-->\n"
		. blueworx_block_html( '[blueworx_social_links]' );

	$bottom = blueworx_block_html( '[blueworx_copyright]' )
		. blueworx_block_html( '[blueworx_legal_links]' )
		. $credit_block;

	return blueworx_block_group(
		'blueworx-footer',
		blueworx_block_group(
			'blueworx-footer__inner',
			blueworx_block_group( 'blueworx-footer__brand', $brand ) . blueworx_block_navigation( $navigation_id, 'never', 'blueworx-footer__menu' )
		)
		. blueworx_block_group( 'blueworx-footer__bottom', $bottom )
	);
}

/**
 * The classic menu as a block menu (a wp_navigation post), or 0.
 *
 * The block editor's menu is a post of its own. WordPress converts a classic
 * menu's items into block markup; this puts that markup in a post, once: asked
 * again for the same menu, it returns the post it made.
 *
 * @param int $menu_id A classic menu's id, or 0.
 * @return int The wp_navigation post id, or 0 when there is no such menu or it has no items.
 */
function blueworx_frame_navigation_for_menu( $menu_id ) {
	$menu_id = absint( $menu_id );

	if ( $menu_id <= 0 || ! is_nav_menu( $menu_id ) || ! class_exists( 'WP_Classic_To_Block_Menu_Converter' ) ) {
		return 0;
	}

	$made = get_posts(
		array(
			'post_type'      => 'wp_navigation',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_blueworx_classic_menu', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup, once.
			'meta_value'     => (string) $menu_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One lookup, once.
		)
	);

	if ( ! empty( $made ) ) {
		return (int) $made[0];
	}

	$menu = wp_get_nav_menu_object( $menu_id );

	if ( ! $menu ) {
		return 0;
	}

	$blocks = WP_Classic_To_Block_Menu_Converter::convert( $menu );

	if ( ! is_string( $blocks ) || '' === trim( $blocks ) ) {
		return 0;
	}

	$id = wp_insert_post(
		array(
			'post_type'    => 'wp_navigation',
			'post_status'  => 'publish',
			'post_title'   => $menu->name,
			'post_content' => wp_slash( $blocks ),
			'meta_input'   => array( '_blueworx_classic_menu' => (string) $menu_id ),
		)
	);

	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * The footer's post id, or 0 when the theme has not made one.
 *
 * @return int
 */
function blueworx_footer_block_id() {
	return absint( get_option( BLUEWORX_FOOTER_OPTION, 0 ) );
}

/**
 * Makes the shared footer, once.
 *
 * Never overwrites: once the site has a footer, built here or by hand, this
 * does nothing, so nothing a site has built is lost. The site's own pick of a
 * footer is the option; point it at another synced pattern to use that one.
 *
 * @param array $legacy What the old screens held: layout, credit, menu. See blueworx_frame_legacy().
 * @return int The footer's post id, or 0 when it could not be made.
 */
function blueworx_footer_install( $legacy ) {
	$existing = blueworx_footer_block_id();

	if ( $existing > 0 ) {
		return $existing;
	}

	// Two requests can arrive together just after an update: only one makes the footer.
	$lock = blueworx_install_lock( 'blueworx_footer_lock' );

	if ( '' === $lock ) {
		return 0;
	}

	// Read afresh: the other request may have finished while this one waited.
	$existing = absint( blueworx_option_fresh( BLUEWORX_FOOTER_OPTION, 0 ) );

	if ( $existing > 0 ) {
		blueworx_install_unlock( 'blueworx_footer_lock', $lock );

		return $existing;
	}

	$layout  = isset( $legacy['footer_layout'] ) && 'logo' === $legacy['footer_layout'] ? 'logo' : 'standard';
	$credit  = ! isset( $legacy['credit'] ) || (bool) $legacy['credit'];
	$content = blueworx_footer_blocks( $layout, $credit, blueworx_frame_navigation_for_menu( (int) ( $legacy['menu_footer'] ?? 0 ) ) );

	$id = wp_insert_post(
		array(
			'post_type'    => 'wp_block',
			'post_status'  => 'publish',
			'post_title'   => __( 'Site footer', 'blueworx-labs-wordpress' ),
			'post_content' => wp_slash( $content ),
		)
	);

	if ( ! is_wp_error( $id ) && (int) $id > 0 ) {
		update_option( BLUEWORX_FOOTER_OPTION, (int) $id );
	}

	blueworx_install_unlock( 'blueworx_footer_lock', $lock );

	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * Makes the footer on the first load that needs one.
 *
 * On init, once post types exist. Cheap afterwards: one option read.
 *
 * @return void
 */
function blueworx_footer_maybe_install() {
	if ( blueworx_footer_block_id() > 0 ) {
		return;
	}

	blueworx_footer_install( blueworx_frame_legacy() );
	blueworx_frame_legacy_maybe_clear();
}
add_action( 'init', 'blueworx_footer_maybe_install', 20 );

/**
 * The footer's content, drawn, or '' when the site has none.
 *
 * Blocks first, then the shortcodes the blocks carry.
 *
 * @return string
 */
function blueworx_footer_content() {
	$id = blueworx_footer_block_id();

	if ( $id <= 0 || 'wp_block' !== get_post_type( $id ) ) {
		return '';
	}

	return do_shortcode( do_blocks( '<!-- wp:block {"ref":' . $id . '} /-->' ) );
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

	$content = blueworx_footer_content();

	if ( '' === trim( $content ) ) {
		return;
	}

	/**
	 * Fires before the theme's footer, after the page's content.
	 */
	do_action( 'blueworx_footer_before' );

	echo '<footer class="blueworx-site-footer">' . $content . '</footer>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks and shortcodes: each escapes its own output.

	/**
	 * Fires after the theme's footer.
	 */
	do_action( 'blueworx_footer_after' );
}

/**
 * [blueworx_copyright]: the copyright line, with this year and the site's name.
 *
 * @param array|string $atts Shortcode attributes: rights="yes" adds "All rights reserved.".
 * @return string
 */
function blueworx_copyright_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'rights' => 'no' ), (array) $atts );
	$line = blueworx_frame_copyright( (int) current_time( 'Y' ), get_bloginfo( 'name' ) );

	if ( 'yes' === $atts['rights'] ) {
		/* translators: %s: the copyright, e.g. "© 2026 Site name". */
		$line = sprintf( __( '%s. All rights reserved.', 'blueworx-labs-wordpress' ), $line );
	}

	return '<span class="blueworx-footer__copyright">' . blueworx_frame_e( $line ) . '</span>';
}
add_shortcode( 'blueworx_copyright', 'blueworx_copyright_shortcode' );

/**
 * [blueworx_legal_links]: the legal pages, from the modules that own them.
 *
 * @return string '' when there are none: an empty nav is a landmark holding nothing.
 */
function blueworx_legal_links_shortcode() {
	$links = blueworx_frame_links_html( blueworx_frame_legal_links(), 'blueworx-footer__legal-link' );

	if ( '' === $links ) {
		return '';
	}

	return '<nav class="blueworx-footer__legal" aria-label="' . blueworx_frame_e( __( 'Legal', 'blueworx-labs-wordpress' ) ) . '">' . $links . '</nav>';
}
add_shortcode( 'blueworx_legal_links', 'blueworx_legal_links_shortcode' );

/**
 * [blueworx_social_links]: the social links from the Design screen.
 *
 * @return string '' when none are set.
 */
function blueworx_social_links_shortcode() {
	$settings = function_exists( 'blueworx_design_settings' ) ? blueworx_design_settings() : array();
	$labels   = function_exists( 'blueworx_design_social_networks' ) ? blueworx_design_social_networks() : array();
	$links    = blueworx_frame_links_html(
		blueworx_frame_social_links( isset( $settings['social'] ) ? (array) $settings['social'] : array(), $labels ),
		'blueworx-footer__social-link'
	);

	if ( '' === $links ) {
		return '';
	}

	return '<nav class="blueworx-footer__social" aria-label="' . blueworx_frame_e( __( 'Social links', 'blueworx-labs-wordpress' ) ) . '">' . $links . '</nav>';
}
add_shortcode( 'blueworx_social_links', 'blueworx_social_links_shortcode' );

/**
 * [blueworx_footer_brand]: the logo for dark backgrounds, large, or the site's name.
 *
 * @return string
 */
function blueworx_footer_brand_shortcode() {
	return blueworx_frame_brand_html( get_bloginfo( 'name' ), blueworx_frame_dark_logo_url( 'full' ), home_url( '/' ) );
}
add_shortcode( 'blueworx_footer_brand', 'blueworx_footer_brand_shortcode' );

/**
 * [blueworx_header_actions]: the buttons a plugin or the shop adds to the header.
 *
 * Sign in, then My account, on a site with a shop. Nothing otherwise.
 *
 * @return string
 */
function blueworx_header_actions_shortcode() {
	return blueworx_frame_actions_html( blueworx_frame_actions() );
}
add_shortcode( 'blueworx_header_actions', 'blueworx_header_actions_shortcode' );

/**
 * Adds "Edit footer" to the admin bar on the public site.
 *
 * The footer has no screen of its own: this is the way in, for anyone who may
 * edit it.
 *
 * @param WP_Admin_Bar $bar The admin bar.
 * @return void
 */
function blueworx_footer_admin_bar( $bar ) {
	$id = blueworx_footer_block_id();

	if ( is_admin() || $id <= 0 || ! blueworx_frame_enabled() || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}

	$bar->add_node(
		array(
			'id'    => 'blueworx-edit-footer',
			'title' => __( 'Edit footer', 'blueworx-labs-wordpress' ),
			'href'  => get_edit_post_link( $id, 'raw' ),
		)
	);
}
add_action( 'admin_bar_menu', 'blueworx_footer_admin_bar', 90 );
