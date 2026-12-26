<?php
/**
 * Admin menu semantic groups.
 *
 * The v2 design groups the sidebar by meaning (Overview / Custom Content /
 * Content / Features / Site) rather than by user preference. This module owns the group
 * vocabulary and the rules that assign a menu slug to a group. It computes
 * only — it renders nothing and mutates no globals.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gets the sidebar groups, in render order.
 *
 * @return array Translated labels keyed by group key.
 */
function blueworx_get_admin_menu_groups() {
	return array(
		'overview' => __( 'Overview', 'blueworx-labs-wordpress' ),
		'custom'   => __( 'Custom Content', 'blueworx-labs-wordpress' ),
		'content'  => __( 'Content', 'blueworx-labs-wordpress' ),
		'features' => __( 'Features', 'blueworx-labs-wordpress' ),
		'site'     => __( 'Site', 'blueworx-labs-wordpress' ),
	);
}

/**
 * Gets the fallback group for anything not matched by a rule.
 *
 * Unrecognised third-party menus land here. They are never dropped.
 *
 * Features: a plugin's own top-level menu is a feature the site has switched
 * on — Commerce, Bookings, Forms Builder, SureRank, Clubhouse's Sports — and
 * they read best together in one section of their own, between Content and
 * Site. Custom Content is kept for post types a site registers top-level,
 * which reach it through the edit.php?post_type= rule, not this fallback.
 *
 * @return string Group key.
 */
function blueworx_get_default_admin_menu_group_fallback() {
	return 'features';
}

/**
 * Gets the static slug => group map for core menus.
 *
 * Key order is load-bearing: blueworx_sort_admin_menu_group_by_design()
 * (includes/admin-menu-order.php) reads it as the intended order within a group,
 * so BlueWorx must sit directly after Dashboard here to render directly below it.
 *
 * @return array Group keys by slug.
 */
function blueworx_get_admin_menu_group_rules() {
	return array(
		'index.php'               => 'overview',
		// Overview, not Site. BlueWorx is this plugin's own console and belongs
		// beside the Dashboard it extends, not at the bottom of the sidebar.
		'blueworx-labs-wordpress' => 'overview',
		// The theme's own screens, directly below BlueWorx.
		'blueworx-theme'          => 'overview',
		// Overview, directly after BlueWorx. Guides is a top-level row of its
		// own (see blueworx_register_guides_page()) because it explains the
		// whole site rather than one plugin's screens.
		'blueworx-guides'         => 'overview',
		// The functions with a row of their own (see includes/feature-pages.php).
		// They are BlueWorx's own screens, so they stay in Overview and leave
		// Features to the plugins it is for. Support access is the exception, in
		// Site below. The speed check is listed under BlueWorx for staff; this
		// places the row a Client Admin gets instead.
		'blueworx-mcp'            => 'overview',
		'blueworx-tracking'       => 'overview',
		'blueworx-translation'    => 'overview',
		'blueworx-email-log'      => 'overview',
		'blueworx-speed-check'    => 'overview',
		'edit.php'                => 'content',
		'upload.php'              => 'content',
		'edit.php?post_type=page' => 'content',
		'edit-comments.php'       => 'content',
		// Core's Links manager. Its row is in the menu even on sites that never
		// switched Links on, where nothing is drawn, so as a "plugin" it would
		// take the Features heading and the heading would vanish with it. Its
		// category screen is caught by the edit-tags.php rule below.
		'link-manager.php'        => 'content',
		'themes.php'              => 'site',
		// Menus editor, promoted to a top-level Site row by
		// blueworx_register_menus_shortcut(). Sits directly after Appearance,
		// where WordPress nests it as a submenu.
		'nav-menus.php'           => 'site',
		'plugins.php'             => 'site',
		'users.php'               => 'site',
		// Who else can get into the site, so beside Users.
		'blueworx-support'        => 'site',
		'tools.php'               => 'site',
		'options-general.php'     => 'site',
		// Only users who cannot list users see Profile as a top-level row. It
		// is WordPress's own screen, not a plugin feature.
		'profile.php'             => 'site',
	);
}

/**
 * Resolves the rule-based group for a menu slug.
 *
 * Custom post type menus (edit.php?post_type=X where X is neither post nor
 * page) are detected dynamically, so any CPT a site registers lands in Custom
 * Content without needing to be listed.
 *
 * @param string $slug Top-level menu slug.
 * @return string Group key.
 */
function blueworx_get_default_admin_menu_group( $slug ) {
	$slug  = (string) $slug;
	$rules = blueworx_get_admin_menu_group_rules();

	if ( isset( $rules[ $slug ] ) ) {
		return $rules[ $slug ];
	}

	if ( 0 === strpos( $slug, 'edit.php?post_type=' ) ) {
		return 'custom';
	}

	// A taxonomy screen as a top-level row is content, never a plugin feature.
	if ( 0 === strpos( $slug, 'edit-tags.php' ) ) {
		return 'content';
	}

	return blueworx_get_default_admin_menu_group_fallback();
}

/**
 * Gets the saved slug => group overrides.
 *
 * @return array Group keys by slug.
 */
function blueworx_get_saved_admin_menu_group_assignments() {
	$saved = get_option( 'blueworx_admin_menu_groups', array() );

	if ( ! is_array( $saved ) ) {
		return array();
	}

	$groups = blueworx_get_admin_menu_groups();
	$valid  = array();

	foreach ( $saved as $slug => $group ) {
		$slug  = sanitize_text_field( (string) $slug );
		$group = sanitize_key( (string) $group );

		if ( '' !== $slug && isset( $groups[ $group ] ) ) {
			$valid[ $slug ] = $group;
		}
	}

	return $valid;
}

/**
 * Gets the effective slug => group map for the live menu.
 *
 * Rule-based defaults, with the admin's saved overrides layered on top. The
 * overrides are only honoured when the menu editor feature is on: grouping is
 * owned by admin_theme, customisation of it by menu_editor.
 *
 * @return array Group keys by slug.
 */
function blueworx_get_admin_menu_group_assignments() {
	global $menu;

	$assignments = array();

	foreach ( (array) $menu as $menu_item ) {
		$slug = isset( $menu_item[2] ) ? (string) $menu_item[2] : '';

		if ( '' === $slug || 0 === strpos( $slug, 'separator' ) ) {
			continue;
		}

		$assignments[ $slug ] = blueworx_get_default_admin_menu_group( $slug );
	}

	if ( blueworx_feature_enabled( 'menu_editor' ) ) {
		foreach ( blueworx_get_saved_admin_menu_group_assignments() as $slug => $group ) {
			if ( isset( $assignments[ $slug ] ) ) {
				$assignments[ $slug ] = $group;
			}
		}
	}

	return $assignments;
}

/**
 * Gets the effective group for one slug.
 *
 * @param string $slug Top-level menu slug.
 * @return string Group key.
 */
function blueworx_get_admin_menu_group_for_slug( $slug ) {
	$assignments = blueworx_get_admin_menu_group_assignments();

	return isset( $assignments[ $slug ] ) ? $assignments[ $slug ] : blueworx_get_default_admin_menu_group( $slug );
}

/**
 * Moves plugin menus a site has saved in the old sections into Features.
 *
 * Sites that ran the group migration have every menu they had then saved with
 * its old section, which for a plugin's own menu was Custom Content (or
 * Overview on older sites). Saved sections win over the defaults, so without
 * this the new Features section would stay empty on exactly the sites it is
 * for. Anything somebody moved somewhere else on purpose (Site, Content) is
 * left where they put it.
 *
 * @param array $saved Group keys by slug, as saved.
 * @return array Group keys by slug.
 */
function blueworx_admin_menu_groups_move_plugins_to_features( $saved ) {
	$moved = array();

	foreach ( (array) $saved as $slug => $group ) {
		$is_plugin = 'features' === blueworx_get_default_admin_menu_group( $slug );

		$moved[ $slug ] = ( $is_plugin && in_array( $group, array( 'custom', 'overview' ), true ) ) ? 'features' : $group;
	}

	return $moved;
}

/**
 * Moves Support access into Site on a site that saved it in Overview.
 *
 * Saving Edit Menu stores every row's section, and saved sections win over the
 * defaults, so Support access sat in Overview, its old default, on every site
 * that ever saved. Only that old default moves; anywhere else was a choice.
 *
 * @param array $saved Group keys by slug, as saved.
 * @return array Group keys by slug.
 */
function blueworx_admin_menu_groups_move_support_to_site( $saved ) {
	$saved = (array) $saved;

	if ( isset( $saved['blueworx-support'] ) && 'overview' === $saved['blueworx-support'] ) {
		$saved['blueworx-support'] = 'site';
	}

	return $saved;
}

/**
 * Puts Support access directly after Users in a saved menu order.
 *
 * Within a section a saved order wins, and Support access was saved near the
 * top, among Overview's rows. Moved into Site as it is, it would lead the
 * section; this puts it where the default puts it. Left alone unless both rows
 * are in the order.
 *
 * @param array $order Slugs, as saved.
 * @return array Slugs.
 */
function blueworx_admin_menu_order_place_support( $order ) {
	$order = array_values( (array) $order );

	if ( ! in_array( 'blueworx-support', $order, true ) || ! in_array( 'users.php', $order, true ) ) {
		return $order;
	}

	$order = array_values( array_diff( $order, array( 'blueworx-support' ) ) );
	$at    = array_search( 'users.php', $order, true );

	array_splice( $order, $at + 1, 0, array( 'blueworx-support' ) );

	return $order;
}
