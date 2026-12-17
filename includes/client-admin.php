<?php
/**
 * The Client Admin role: the role a client gets, next to BlueWorx staff's own
 * Administrator.
 *
 * BlueWorx staff keep WordPress's normal Administrator role, unchanged. A
 * client who looks after their own site gets Client Admin instead: they can
 * edit content, users, menus, the everyday site settings, SEO, the shop, forms
 * and the BlueWorx pages that belong to them, and they cannot reach anything
 * that could break the site or open it up (plugins, themes, code, the theme's
 * own settings, tools, permalinks).
 *
 * How it holds together:
 *
 * - The role carries manage_options, because WordPress's Settings screens and
 *   most plugins (SureRank, SureForms, SureCart) ask for exactly that. So that
 *   cannot be what separates a client from staff.
 * - What separates them is one capability of the theme's own,
 *   blueworx_manage_site ("staff"). Anyone with manage_options has it, except
 *   somebody who is a Client Admin and not an Administrator. Every screen and
 *   action of the theme that a client must not use asks for it (see
 *   blueworx_staff_capability()), and so does the page lock, which is why a
 *   page the lock holds stays held for a Client Admin.
 * - The things WordPress itself would otherwise allow a Client Admin are shut
 *   with capabilities (never granted, and forced off in case a plugin grants
 *   them), the screens that are left, the users they may manage and the
 *   settings they may save.
 * - Claude works with the rights of the person who connected it, so none of
 *   this needs repeating for the Claude connection. Deletes through it are the
 *   one thing that is closed to a Client Admin outright (includes/mcp/).
 *
 * Existing users are never changed automatically. An Administrator becomes a
 * Client Admin only when staff switch them, from the Users list or with WP-CLI.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/client-admin-core.php';

/**
 * Works out the staff capability for whoever is being asked about.
 *
 * @param array   $allcaps All capabilities of the user.
 * @param array   $caps    Primitive capabilities being checked.
 * @param array   $args    Arguments of the check.
 * @param WP_User $user    The user.
 * @return array
 */
function blueworx_staff_grant_capability( $allcaps, $caps, $args, $user ) {
	$cap = blueworx_staff_capability();

	if ( ! in_array( $cap, (array) $caps, true ) ) {
		return $allcaps;
	}

	$allcaps[ $cap ] = ! empty( $allcaps['manage_options'] ) && ! blueworx_user_is_client_admin( $user );

	return $allcaps;
}
add_filter( 'user_has_cap', 'blueworx_staff_grant_capability', 10, 4 );

/**
 * The capabilities a Client Admin never has, whatever else grants them.
 *
 * Plugins and themes, their files, code and unfiltered HTML, WordPress's
 * updates, import and export, and the personal data tools and site health that
 * sit under Tools.
 *
 * @return string[]
 */
function blueworx_client_admin_denied_caps() {
	/**
	 * Filters the capabilities a Client Admin never has.
	 *
	 * @param string[] $caps Capability names.
	 */
	return (array) apply_filters(
		'blueworx_client_admin_denied_caps',
		array(
			'install_plugins',
			'activate_plugins',
			'update_plugins',
			'delete_plugins',
			'edit_plugins',
			'install_themes',
			'switch_themes',
			'update_themes',
			'delete_themes',
			'edit_themes',
			'update_core',
			'unfiltered_html',
			'unfiltered_upload',
			'import',
			'export',
			'customize',
			'edit_css',
			'view_site_health_checks',
			'export_others_personal_data',
			'erase_others_personal_data',
			'manage_privacy_options',
			'manage_network',
			'manage_network_options',
			'manage_network_plugins',
			'manage_network_themes',
			'manage_network_users',
			'manage_sites',
			'setup_network',
		)
	);
}

/**
 * Forces the denied capabilities off for a Client Admin.
 *
 * Runs last, so a plugin that grants one of them to anybody who manages options
 * cannot undo it.
 *
 * @param array   $allcaps All capabilities of the user.
 * @param array   $caps    Primitive capabilities being checked.
 * @param array   $args    Arguments of the check.
 * @param WP_User $user    The user.
 * @return array
 */
function blueworx_client_admin_deny_capabilities( $allcaps, $caps, $args, $user ) {
	if ( ! blueworx_user_is_client_admin( $user ) ) {
		return $allcaps;
	}

	foreach ( blueworx_client_admin_denied_caps() as $cap ) {
		$allcaps[ $cap ] = false;
	}

	return $allcaps;
}
add_filter( 'user_has_cap', 'blueworx_client_admin_deny_capabilities', PHP_INT_MAX, 4 );

/**
 * The capabilities a Client Admin holds from WordPress itself.
 *
 * @return string[]
 */
function blueworx_client_admin_core_caps() {
	return array(
		'read',

		// Posts.
		'edit_posts',
		'edit_others_posts',
		'edit_published_posts',
		'edit_private_posts',
		'publish_posts',
		'read_private_posts',
		'delete_posts',
		'delete_others_posts',
		'delete_published_posts',
		'delete_private_posts',

		// Pages. The page lock still holds the pages it holds (see blueworx_client_admin_page_lock_capability()).
		'edit_pages',
		'edit_others_pages',
		'edit_published_pages',
		'edit_private_pages',
		'publish_pages',
		'read_private_pages',
		'delete_pages',
		'delete_others_pages',
		'delete_published_pages',
		'delete_private_pages',

		// Media, categories and comments.
		'upload_files',
		'manage_categories',
		'moderate_comments',

		// Menus. This is also what opens Appearance, so the other Appearance
		// screens are closed separately (blueworx_client_admin_denied_screens()).
		'edit_theme_options',

		// Users. Which users and roles is decided by blueworx_client_admin_map_user_caps().
		'list_users',
		'create_users',
		'edit_users',
		'delete_users',
		'promote_users',
		'remove_users',

		// Site settings. The Settings screens left open are General, Reading
		// and Discussion. The rest of what manage_options opens is closed below.
		'manage_options',
	);
}

/**
 * The capabilities of the shop, forms, SEO and popup plugins that a Client Admin shares with Administrator.
 *
 * Read off the Administrator role instead of listed by hand: the plugins add
 * their capabilities to it themselves, in versions of their own, and a list kept
 * here would be a version behind. A capability is taken when its name says it
 * belongs to SureCart (sc_), SureForms, SureRank or Spectra.
 *
 * @return string[]
 */
function blueworx_client_admin_plugin_caps() {
	$admin = get_role( 'administrator' );

	if ( ! $admin ) {
		return array();
	}

	$denied = blueworx_client_admin_denied_caps();
	$caps   = array();

	foreach ( array_keys( array_filter( (array) $admin->capabilities ) ) as $cap ) {
		if ( in_array( $cap, $denied, true ) ) {
			continue;
		}

		if ( 1 === preg_match( '/(^|_)sc_|surecart|sureforms|srfm|surerank|spectra|uagb/i', $cap ) ) {
			$caps[] = $cap;
		}
	}

	return $caps;
}

/**
 * The full set of capabilities the role should hold.
 *
 * @return string[] Sorted capability names.
 */
function blueworx_client_admin_caps() {
	$caps = array_unique( array_merge( blueworx_client_admin_core_caps(), blueworx_client_admin_plugin_caps() ) );

	sort( $caps );

	return $caps;
}

/**
 * Puts the role in place and keeps its capabilities up to date.
 *
 * Does nothing, and writes nothing, while what the role should hold is what it
 * already holds: that is one remembered fingerprint compared on each request. A
 * plugin that adds its capabilities to Administrator later is picked up the
 * next time somebody loads the site.
 *
 * @return void
 */
function blueworx_client_admin_sync_role() {
	$caps = blueworx_client_admin_caps();
	$hash = md5( wp_json_encode( $caps ) );
	$role = get_role( blueworx_client_admin_role_slug() );

	if ( $role && get_option( 'blueworx_client_admin_caps_hash' ) === $hash ) {
		return;
	}

	if ( ! $role ) {
		$role = add_role( blueworx_client_admin_role_slug(), __( 'Client Admin', 'blueworx-labs-wordpress' ), array() );
	}

	if ( ! $role ) {
		return;
	}

	foreach ( array_keys( (array) $role->capabilities ) as $held ) {
		if ( ! in_array( $held, $caps, true ) ) {
			$role->remove_cap( $held );
		}
	}

	foreach ( $caps as $cap ) {
		if ( empty( $role->capabilities[ $cap ] ) ) {
			$role->add_cap( $cap );
		}
	}

	update_option( 'blueworx_client_admin_caps_hash', $hash );
}
add_action( 'init', 'blueworx_client_admin_sync_role', 20 );

/**
 * Who may lock and unlock pages: staff only.
 *
 * The shared page lock lets whoever manages options past it. A Client Admin does
 * too, so without this a locked page would not be locked for the client it is
 * locked against.
 *
 * @return string
 */
function blueworx_client_admin_page_lock_capability() {
	return blueworx_staff_capability();
}
add_filter( 'blueworx_page_lock_capability', 'blueworx_client_admin_page_lock_capability' );

/*
 * Users.
 */

/**
 * The capabilities that make a role an administrator of something.
 *
 * A role that has any of them is out of a Client Admin's reach: they cannot
 * give it, and cannot touch a user who has it.
 *
 * @return string[]
 */
function blueworx_client_admin_privileged_caps() {
	return array(
		'manage_options',
		'install_plugins',
		'activate_plugins',
		'edit_plugins',
		'update_plugins',
		'delete_plugins',
		'install_themes',
		'switch_themes',
		'edit_themes',
		'update_themes',
		'delete_themes',
		'update_core',
		'create_users',
		'edit_users',
		'delete_users',
		'promote_users',
		'remove_users',

		// Raw HTML and script: a Client Admin has none, so they must not be able to
		// hand it to someone else (Editor has unfiltered_html on a single site).
		'unfiltered_html',
		'unfiltered_upload',
	);
}

/**
 * The roles of BlueWorx's own that a Client Admin may never give or touch.
 *
 * The support and external-viewer roles are stored with only "read": their real
 * rights are added while each page loads, so what is saved on the role says
 * nothing about them. They are named instead.
 *
 * @return string[] Role slugs.
 */
function blueworx_client_admin_staff_roles() {
	$roles = function_exists( 'blueworx_readonly_roles' ) ? (array) blueworx_readonly_roles() : array();

	if ( function_exists( 'blueworx_support_role_slug' ) ) {
		$roles[] = blueworx_support_role_slug();
	}

	if ( function_exists( 'blueworx_external_role_slug' ) ) {
		$roles[] = blueworx_external_role_slug();
	}

	return array_values( array_unique( array_filter( array_map( 'strval', $roles ) ) ) );
}

/**
 * Whether a Client Admin may give a role, or manage a user who holds it.
 *
 * Not Administrator, not Client Admin, not BlueWorx's support and external-viewer
 * roles (named, because their rights are only added while a page loads), and not
 * any role that carries a capability of an administrator or unfiltered HTML.
 *
 * @param string $slug Role slug.
 * @return bool
 */
function blueworx_client_admin_may_manage_role( $slug ) {
	$slug = (string) $slug;

	if ( in_array( $slug, array( 'administrator', blueworx_client_admin_role_slug() ), true ) || in_array( $slug, blueworx_client_admin_staff_roles(), true ) ) {
		return false;
	}

	$role = get_role( $slug );

	if ( ! $role ) {
		return true;
	}

	foreach ( blueworx_client_admin_privileged_caps() as $cap ) {
		if ( ! empty( $role->capabilities[ $cap ] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether a Client Admin may manage a user at all.
 *
 * @param WP_User|false $target The user.
 * @return bool
 */
function blueworx_client_admin_may_manage_user( $target ) {
	if ( ! $target instanceof WP_User ) {
		return true;
	}

	if ( is_multisite() && is_super_admin( $target->ID ) ) {
		return false;
	}

	foreach ( (array) $target->roles as $slug ) {
		if ( ! blueworx_client_admin_may_manage_role( $slug ) ) {
			return false;
		}
	}

	// Rights given to the account itself, not through its role.
	foreach ( blueworx_client_admin_privileged_caps() as $cap ) {
		if ( ! empty( $target->allcaps[ $cap ] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Offers a Client Admin only the roles they may give.
 *
 * Both the Role control on the user screens and the check WordPress makes
 * before it saves a role read this list, so a hand-made request for a role that
 * was never offered is refused too.
 *
 * @param array $roles Editable roles keyed by slug.
 * @return array
 */
function blueworx_client_admin_editable_roles( $roles ) {
	if ( ! is_array( $roles ) || ! blueworx_user_is_client_admin() ) {
		return $roles;
	}

	foreach ( array_keys( $roles ) as $slug ) {
		if ( ! blueworx_client_admin_may_manage_role( $slug ) ) {
			unset( $roles[ $slug ] );
		}
	}

	return $roles;
}
add_filter( 'editable_roles', 'blueworx_client_admin_editable_roles', 20 );

/**
 * Refuses a Client Admin any change to an Administrator or another Client Admin.
 *
 * Editing, deleting, removing from the site and changing the role of a user all
 * go through these four checks, and so do application passwords and the REST API.
 *
 * @param string[] $caps    Primitive capabilities required.
 * @param string   $cap     Capability being asked about.
 * @param int      $user_id The user asking.
 * @param array    $args    Arguments; the first is the user being changed.
 * @return string[]
 */
function blueworx_client_admin_map_user_caps( $caps, $cap, $user_id, $args ) {
	if ( ! in_array( $cap, array( 'edit_user', 'delete_user', 'remove_user', 'promote_user' ), true ) ) {
		return $caps;
	}

	$target_id = isset( $args[0] ) ? (int) $args[0] : 0;

	if ( ! $target_id || $target_id === (int) $user_id || ! blueworx_user_is_client_admin( (int) $user_id ) ) {
		return $caps;
	}

	if ( ! blueworx_client_admin_may_manage_user( get_userdata( $target_id ) ) ) {
		return array( 'do_not_allow' );
	}

	return $caps;
}
add_filter( 'map_meta_cap', 'blueworx_client_admin_map_user_caps', 10, 4 );

/*
 * Settings.
 */

/**
 * The Settings screens a Client Admin may save: General, Reading and Discussion.
 *
 * @param array $options Option groups WordPress will save, keyed by group.
 * @return array
 */
function blueworx_client_admin_allowed_options( $options ) {
	if ( ! is_array( $options ) || ! blueworx_user_is_client_admin() ) {
		return $options;
	}

	return array_intersect_key( $options, array_flip( array( 'general', 'reading', 'discussion' ) ) );
}
add_filter( 'allowed_options', 'blueworx_client_admin_allowed_options', 20 );

/**
 * The settings a Client Admin may change through the REST API, by their REST names.
 *
 * The same ones the General, Reading and Discussion screens save, less the
 * site address and the admin email. Writing settings (default category, post
 * format, smilies) and anything a plugin adds are not on it.
 *
 * @return string[]
 */
function blueworx_client_admin_rest_settings() {
	return (array) apply_filters(
		'blueworx_client_admin_rest_settings',
		array(
			'title',
			'description',
			'site_icon',
			'timezone',
			'date_format',
			'time_format',
			'start_of_week',
			'language',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'posts_per_page',
			'default_ping_status',
			'default_comment_status',
		)
	);
}

/**
 * Refuses a Client Admin a change to a setting the Settings screens would not let them save.
 *
 * allowed_options only limits the Settings forms; /wp/v2/settings is a second
 * door to the same options, and Claude's site_request goes through it too. This
 * runs inside the REST dispatch, so batch and internal requests meet it as well.
 *
 * @param mixed           $response Response so far.
 * @param array           $handler  The route's handler.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function blueworx_client_admin_guard_rest_settings( $response, $handler, $request ) {
	unset( $handler );

	// WordPress matches a route without regard to case and to a slash at the end.
	if ( ! $request instanceof WP_REST_Request || '/wp/v2/settings' !== strtolower( untrailingslashit( $request->get_route() ) ) || 'GET' === $request->get_method() || ! blueworx_user_is_client_admin() ) {
		return $response;
	}

	$allowed = blueworx_client_admin_rest_settings();

	foreach ( get_registered_settings() as $option => $args ) {
		if ( empty( $args['show_in_rest'] ) ) {
			continue;
		}

		$name = is_array( $args['show_in_rest'] ) && ! empty( $args['show_in_rest']['name'] ) ? $args['show_in_rest']['name'] : $option;

		if ( null !== $request->get_param( $name ) && ! in_array( $name, $allowed, true ) ) {
			return new WP_Error( 'rest_cannot_edit', __( 'Sorry, you are not allowed to change that setting.', 'blueworx-labs-wordpress' ), array( 'status' => rest_authorization_required_code() ) );
		}
	}

	return $response;
}
add_filter( 'rest_request_before_callbacks', 'blueworx_client_admin_guard_rest_settings', 10, 3 );

/**
 * Keeps the site's address as it was when a Client Admin saves General settings.
 *
 * @param mixed $value Value being saved.
 * @param mixed $old   Value it has now.
 * @return mixed
 */
function blueworx_client_admin_keep_address( $value, $old ) {
	return blueworx_user_is_client_admin() ? $old : $value;
}
add_filter( 'pre_update_option_siteurl', 'blueworx_client_admin_keep_address', 10, 2 );
add_filter( 'pre_update_option_home', 'blueworx_client_admin_keep_address', 10, 2 );

/**
 * Keeps the admin email as it was when a Client Admin saves General settings.
 *
 * WordPress asks the new address to confirm by a link to options.php, which a
 * Client Admin cannot open (only staff may read that screen), so the change
 * would stay pending for ever. The admin email is staff's, as it is in the REST
 * API.
 *
 * @param mixed $value Value being saved.
 * @param mixed $old   Value it has now.
 * @return mixed
 */
function blueworx_client_admin_keep_admin_email( $value, $old ) {
	return blueworx_user_is_client_admin() ? $old : $value;
}
add_filter( 'pre_update_option_new_admin_email', 'blueworx_client_admin_keep_admin_email', 10, 2 );

/**
 * Lets a Client Admin set the new-user role only to a role they may give.
 *
 * Without this, "Anyone can register" plus a new-user role of Administrator
 * would be a way to make administrators from a General settings form.
 *
 * @param mixed $value Value being saved.
 * @param mixed $old   Value it has now.
 * @return mixed
 */
function blueworx_client_admin_keep_default_role( $value, $old ) {
	if ( ! blueworx_user_is_client_admin() ) {
		return $value;
	}

	return blueworx_client_admin_may_manage_role( (string) $value ) ? $value : $old;
}
add_filter( 'pre_update_option_default_role', 'blueworx_client_admin_keep_default_role', 10, 2 );

/*
 * Screens.
 */

/**
 * The admin screens a Client Admin is turned away from.
 *
 * Plugins, themes and their editors, the customiser, widgets and the site
 * editor, Tools and what sits under it, and the Settings screens that are not
 * General, Reading or Discussion (Writing, Media, Permalinks, Privacy).
 *
 * @return string[] $pagenow values.
 */
function blueworx_client_admin_denied_screens() {
	/**
	 * Filters the admin screens a Client Admin is turned away from.
	 *
	 * @param string[] $screens $pagenow values.
	 */
	return (array) apply_filters(
		'blueworx_client_admin_denied_screens',
		array(
			'plugins.php',
			'plugin-install.php',
			'plugin-editor.php',
			'themes.php',
			'theme-install.php',
			'theme-editor.php',
			'customize.php',
			'widgets.php',
			'site-editor.php',
			'update-core.php',
			'update.php',
			'tools.php',
			'import.php',
			'export.php',
			'site-health.php',
			'export-personal-data.php',
			'erase-personal-data.php',
			'options-writing.php',
			'options-media.php',
			'options-permalink.php',
			'options-privacy.php',
			'privacy.php',
		)
	);
}

/**
 * Whether the screen being asked for is closed to a Client Admin.
 *
 * @return bool
 */
function blueworx_client_admin_screen_is_denied() {
	global $pagenow;

	$screen = (string) $pagenow;

	if ( in_array( $screen, blueworx_client_admin_denied_screens(), true ) ) {
		return true;
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

	// The "All Settings" list. Saving a Settings screen posts to the same file,
	// and that is limited by blueworx_client_admin_allowed_options().
	if ( 'options.php' === $screen && 'POST' !== $method ) {
		return true;
	}

	// Spectra's own settings page (its dashboard is the same screen, so only the
	// settings view is closed).
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is authorised on the strength of this value.
	$path = isset( $_GET['path'] ) ? sanitize_key( wp_unslash( $_GET['path'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same.

	return 'admin.php' === $screen && 'spectra' === $page && 'settings' === $path;
}

/**
 * Turns a Client Admin away from the screens that are closed to them.
 *
 * @return void
 */
function blueworx_client_admin_guard_screens() {
	if ( ! blueworx_user_is_client_admin() || ! blueworx_client_admin_screen_is_denied() ) {
		return;
	}

	wp_die(
		esc_html__( 'Sorry, you are not allowed to access this page.', 'blueworx-labs-wordpress' ),
		'',
		array( 'response' => 403 )
	);
}
add_action( 'admin_init', 'blueworx_client_admin_guard_screens', 1 );

/**
 * Takes the closed screens out of the menu.
 *
 * Cosmetic: the screens are closed by blueworx_client_admin_guard_screens() and
 * the capabilities, this only stops the menu offering a door that is shut.
 *
 * @return void
 */
function blueworx_client_admin_trim_menu() {
	global $submenu;

	if ( ! blueworx_user_is_client_admin() ) {
		return;
	}

	foreach ( array( 'plugins.php', 'tools.php' ) as $top ) {
		remove_menu_page( $top );
	}

	foreach ( array( 'themes.php', 'widgets.php', 'site-editor.php', 'theme-editor.php' ) as $screen ) {
		remove_submenu_page( 'themes.php', $screen );
	}

	foreach ( array( 'options-writing.php', 'options-media.php', 'options-permalink.php', 'options-privacy.php' ) as $screen ) {
		remove_submenu_page( 'options-general.php', $screen );
	}

	// The customiser's row carries the page it returns to in its address.
	if ( isset( $submenu['themes.php'] ) && is_array( $submenu['themes.php'] ) ) {
		foreach ( $submenu['themes.php'] as $key => $item ) {
			if ( isset( $item[2] ) && 0 === strpos( (string) $item[2], 'customize.php' ) ) {
				unset( $submenu['themes.php'][ $key ] );
			}
		}
	}
}
add_action( 'admin_menu', 'blueworx_client_admin_trim_menu', 999 );

/*
 * The block editor.
 */

/**
 * Takes the Custom HTML block away from a Client Admin.
 *
 * @param bool|string[]                 $allowed Allowed block names, or true for all.
 * @param WP_Block_Editor_Context|null $context The editor.
 * @return bool|string[]
 */
function blueworx_client_admin_allowed_blocks( $allowed, $context = null ) {
	unset( $context );

	if ( ! blueworx_user_is_client_admin() ) {
		return $allowed;
	}

	if ( true === $allowed ) {
		$allowed = array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );
	}

	if ( ! is_array( $allowed ) ) {
		return $allowed;
	}

	return array_values( array_diff( $allowed, array( 'core/html' ) ) );
}
add_filter( 'allowed_block_types_all', 'blueworx_client_admin_allowed_blocks', 20, 2 );

/**
 * Closes the block editor's code view for a Client Admin.
 *
 * @param array $settings Editor settings.
 * @return array
 */
function blueworx_client_admin_editor_settings( $settings ) {
	if ( is_array( $settings ) && blueworx_user_is_client_admin() ) {
		$settings['codeEditingEnabled'] = false;
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', 'blueworx_client_admin_editor_settings', 20 );

/*
 * Switching a user between Administrator and Client Admin.
 */

/**
 * The two roles staff can switch a user between, by the name used on the command line.
 *
 * @return array Name => role slug.
 */
function blueworx_client_admin_switch_roles() {
	return array(
		'administrator' => 'administrator',
		'client-admin'  => blueworx_client_admin_role_slug(),
	);
}

/**
 * Makes a user an Administrator or a Client Admin, and nothing else about them.
 *
 * Other roles the user holds are left alone.
 *
 * @param int    $user_id User id.
 * @param string $to      'administrator' or 'client-admin'.
 * @return true|WP_Error
 */
function blueworx_client_admin_switch_user( $user_id, $to ) {
	$roles = blueworx_client_admin_switch_roles();
	$user  = get_userdata( (int) $user_id );

	if ( ! isset( $roles[ $to ] ) ) {
		return new WP_Error( 'blueworx_switch_role', __( 'Choose Administrator or Client Admin.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! $user instanceof WP_User ) {
		return new WP_Error( 'blueworx_switch_user', __( 'That user does not exist.', 'blueworx-labs-wordpress' ) );
	}

	if ( is_multisite() && is_super_admin( $user->ID ) ) {
		return new WP_Error( 'blueworx_switch_super', __( 'A network administrator cannot be switched here.', 'blueworx-labs-wordpress' ) );
	}

	// The role has to be there before anyone is put in it.
	blueworx_client_admin_sync_role();

	foreach ( $roles as $slug ) {
		if ( $slug !== $roles[ $to ] ) {
			$user->remove_role( $slug );
		}
	}

	$user->add_role( $roles[ $to ] );

	if ( blueworx_client_admin_role_slug() === $roles[ $to ] ) {
		blueworx_client_admin_allow_in_site_protection();
	}

	return true;
}

/**
 * Lets a Client Admin through Site Protection wherever Administrator is let through.
 *
 * A list that names roles would otherwise turn the first Client Admin away at
 * the door. A default, not an override: the role is in the Site Protection
 * pickers like any other and can be taken out again, and a list that is empty
 * (nobody is held back by role) is left alone.
 *
 * @return void
 */
function blueworx_client_admin_allow_in_site_protection() {
	foreach ( array( 'frontend', 'backend' ) as $area ) {
		$key   = 'blueworx_' . $area . '_protection_roles';
		$roles = get_option( $key, array() );

		if ( ! is_array( $roles ) || ! in_array( 'administrator', $roles, true ) || in_array( blueworx_client_admin_role_slug(), $roles, true ) ) {
			continue;
		}

		$roles[] = blueworx_client_admin_role_slug();

		update_option( $key, array_values( $roles ), false );
	}
}

/**
 * Adds "Make Client Admin" and "Make Administrator" to the Users list, for staff.
 *
 * @param array   $actions Row action links.
 * @param WP_User $user    The user of the row.
 * @return array
 */
function blueworx_client_admin_row_actions( $actions, $user ) {
	if ( ! $user instanceof WP_User || ! current_user_can( blueworx_staff_capability() ) || ! current_user_can( 'promote_user', $user->ID ) || get_current_user_id() === (int) $user->ID ) {
		return $actions;
	}

	$roles = (array) $user->roles;

	if ( in_array( 'administrator', $roles, true ) ) {
		$to    = 'client-admin';
		$label = __( 'Make Client Admin', 'blueworx-labs-wordpress' );
	} elseif ( in_array( blueworx_client_admin_role_slug(), $roles, true ) ) {
		$to    = 'administrator';
		$label = __( 'Make Administrator', 'blueworx-labs-wordpress' );
	} else {
		return $actions;
	}

	$url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'blueworx_client_admin_switch',
				'user'   => (int) $user->ID,
				'to'     => $to,
			),
			admin_url( 'admin-post.php' )
		),
		'blueworx_client_admin_switch_' . (int) $user->ID
	);

	$actions['blueworx_client_admin'] = sprintf( '<a href="%1$s" data-testid="bw-switch-%2$s">%3$s</a>', esc_url( $url ), esc_attr( $to ), esc_html( $label ) );

	return $actions;
}
add_filter( 'user_row_actions', 'blueworx_client_admin_row_actions', 10, 2 );

/**
 * Handles the switch from the Users list.
 *
 * @return void
 */
function blueworx_client_admin_handle_switch() {
	$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
	$to      = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : '';

	check_admin_referer( 'blueworx_client_admin_switch_' . $user_id );

	if ( ! current_user_can( blueworx_staff_capability() ) || ! current_user_can( 'promote_user', $user_id ) || get_current_user_id() === $user_id ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'blueworx-labs-wordpress' ), '', array( 'response' => 403 ) );
	}

	$done = blueworx_client_admin_switch_user( $user_id, $to );

	if ( is_wp_error( $done ) ) {
		wp_die( esc_html( $done->get_error_message() ), '', array( 'response' => 400 ) );
	}

	// WordPress's own "Changed roles." message on the Users list.
	wp_safe_redirect( add_query_arg( 'update', 'promote', admin_url( 'users.php' ) ) );
	exit;
}
add_action( 'admin_post_blueworx_client_admin_switch', 'blueworx_client_admin_handle_switch' );

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	/**
	 * Switches a user between Administrator and Client Admin.
	 */
	class Blueworx_Client_Admin_CLI {

		/**
		 * Makes a user an Administrator or a Client Admin.
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User id, login or email.
		 *
		 * <role>
		 * : administrator or client-admin.
		 *
		 * ## EXAMPLES
		 *
		 *     wp blueworx-client-admin set jane client-admin
		 *     wp blueworx-client-admin set jane administrator
		 *
		 * @param array $args Positional arguments.
		 * @return void
		 */
		public function set( $args ) {
			list( $who, $to ) = $args;

			$user = is_numeric( $who ) ? get_userdata( (int) $who ) : get_user_by( 'login', $who );

			if ( ! $user ) {
				$user = get_user_by( 'email', $who );
			}

			if ( ! $user ) {
				WP_CLI::error( 'No such user.' );
			}

			$done = blueworx_client_admin_switch_user( $user->ID, sanitize_key( $to ) );

			if ( is_wp_error( $done ) ) {
				WP_CLI::error( $done->get_error_message() );
			}

			WP_CLI::success( sprintf( '%s is now %s.', $user->user_login, 'client-admin' === $to ? 'a Client Admin' : 'an Administrator' ) );
		}
	}

	WP_CLI::add_command( 'blueworx-client-admin', 'Blueworx_Client_Admin_CLI' );
}
