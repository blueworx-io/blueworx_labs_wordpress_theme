<?php
/**
 * The theme keeps itself up to date.
 *
 * The update checker bootstrapped in includes/bootstrap.php tells WordPress that a
 * newer version exists. This is what decides that WordPress should go ahead and
 * install it, rather than leaving the offer on the Themes screen for somebody to
 * press. Together they are the whole of "nobody uploads a zip".
 *
 * Forced rather than a setting, deliberately. There is one answer for every site
 * this theme is on, so there is nothing to keep in sync and nothing to forget on
 * a site nobody has logged into for a year. The cost is real and worth naming: a
 * bad release reaches every site within about twelve hours, with no human in the
 * loop. What stands in its way is the CI that guards every merge, and a release
 * that refuses to publish when the tag and the theme's own version disagree.
 * There is no downgrade — a bad version is answered by releasing a better one.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns automatic updates on for this theme, and this theme only.
 *
 * Every theme on the site passes through this filter, so the incoming decision
 * is returned untouched for all the others — including a deliberate "no" that
 * some other plugin or the site owner has set, which this has no business
 * overturning.
 *
 * Matched on the theme's folder, not on whichever theme is active: with a
 * child theme active, the update on offer is still the parent's.
 *
 * @param bool|null $update Whether to update, as decided so far. Null means
 *                          nobody has an opinion yet.
 * @param object    $item   The update offer. Themes carry a `theme` property
 *                          holding the folder name, e.g. `blueworx`.
 * @return bool|null True for this theme, otherwise the decision as it arrived.
 */
function blueworx_force_own_auto_update( $update, $item ) {
	if ( ! is_object( $item ) || ! isset( $item->theme ) ) {
		return $update;
	}

	if ( BLUEWORX_THEME_SLUG !== $item->theme ) {
		return $update;
	}

	return true;
}
add_filter( 'auto_update_theme', 'blueworx_force_own_auto_update', 10, 2 );

/**
 * The names to switch auto-updates on for: everything installed that has not
 * been seen before.
 *
 * "Seen" is the whole of what keeps a person's choice. The first time this
 * runs, everything installed is new and gets switched on. After that only
 * something newly installed does, so turning "Enable auto-updates" off for a
 * plugin or theme by hand sticks. An update never takes anything off the seen
 * list: a plugin that is briefly missing while WordPress swaps in its update
 * must not come back as new, and so be switched on again against somebody's
 * choice. Only deleting a plugin or theme does, see blueworx_auto_update_forget(),
 * so a copy installed again later is new.
 *
 * Nobody recorded a choice made before this ran. But a site where somebody has
 * already used the Enable and Disable auto-updates links has a list of its own,
 * and that list is a sign of choices, including ones to leave something off. On
 * such a site the first run only notes what is installed, and switches on
 * nothing that was there; only what is installed afterwards is switched on.
 *
 * @param string[] $installed   Plugin files or theme folders now installed.
 * @param string[] $enabled     The ones with auto-updates already on.
 * @param string[] $seen        The ones this has already dealt with.
 * @param bool     $has_choices Whether this is the first look at a site that
 *                              already had a list of its own. Decided by the
 *                              caller from whether the seen list has ever been
 *                              written, not from it being empty: it is empty
 *                              again whenever the last plugin is deleted.
 * @return array {
 *     @type string[] $enabled What the enabled list becomes.
 *     @type string[] $seen    What the seen list becomes.
 * }
 */
function blueworx_auto_update_plan( $installed, $enabled, $seen, $has_choices = false ) {
	$installed = array_values( array_unique( array_map( 'strval', (array) $installed ) ) );
	$enabled   = array_values( array_unique( array_map( 'strval', (array) $enabled ) ) );
	$seen      = array_values( array_unique( array_map( 'strval', (array) $seen ) ) );
	$new       = $has_choices ? array() : array_diff( $installed, $seen );

	return array(
		'enabled' => array_values( array_unique( array_merge( $enabled, $new ) ) ),
		'seen'    => array_values( array_unique( array_merge( $seen, $installed ) ) ),
	);
}

/**
 * Whether this request is one that should look for new plugins and themes.
 *
 * Only the screens where somebody is looking at plugins, themes, updates or the
 * dashboard. Background requests are left out: the heartbeat and other AJAX
 * calls fire constantly, and one that lands while WordPress is swapping a plugin
 * for its update would see it missing.
 *
 * @return bool
 */
function blueworx_auto_update_should_run() {
	global $pagenow;

	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return false;
	}

	return in_array( $pagenow, array( 'index.php', 'plugins.php', 'plugin-install.php', 'themes.php', 'theme-install.php', 'update-core.php' ), true );
}

/**
 * Switches on "Enable auto-updates" for plugins and themes, by itself.
 *
 * Writes the same two lists the Enable auto-updates links write, so the
 * Plugins and Themes screens show the real state and anyone can still turn one
 * off. Done in the admin, for people who can update, on the screens where
 * plugins and themes are looked at.
 *
 * @return void
 */
function blueworx_auto_update_everything() {
	if ( ! blueworx_auto_update_should_run() ) {
		return;
	}

	if ( ! current_user_can( 'update_plugins' ) && ! current_user_can( 'update_themes' ) ) {
		return;
	}

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	// The same lists core's own links use. Site options, so a network keeps one.
	$kinds = array(
		'plugins' => array_keys( get_plugins() ),
		'themes'  => array_keys( wp_get_themes() ),
	);

	foreach ( $kinds as $kind => $installed ) {
		$plan = blueworx_auto_update_plan(
			$installed,
			get_site_option( 'auto_update_' . $kind, array() ),
			get_site_option( 'blueworx_auto_update_seen_' . $kind, array() ),
			// Only the very first look: the seen list has never been written, and the
			// site already had a list of its own.
			false === get_site_option( 'blueworx_auto_update_seen_' . $kind, false ) && false !== get_site_option( 'auto_update_' . $kind, false )
		);

		// update_site_option() leaves a value that has not changed alone.
		update_site_option( 'auto_update_' . $kind, $plan['enabled'] );
		update_site_option( 'blueworx_auto_update_seen_' . $kind, $plan['seen'] );
	}
}
add_action( 'admin_init', 'blueworx_auto_update_everything' );

/**
 * The seen list without one name, for something that has been deleted.
 *
 * WordPress takes a deleted plugin or theme off the auto-update list too, so
 * a copy installed again later is new, and is switched on like any other.
 *
 * @param string[] $seen The ones this has already dealt with.
 * @param string   $name The plugin file or theme folder that was deleted.
 * @return string[]
 */
function blueworx_auto_update_forget( $seen, $name ) {
	return array_values( array_diff( array_map( 'strval', (array) $seen ), array( (string) $name ) ) );
}

/**
 * Takes a deleted plugin or theme off the saved seen list.
 *
 * Does nothing while that list has never been written. Writing it here would
 * make the first look at the site think it had been made already, and the
 * site's own auto-update choices would be switched on over.
 *
 * @param string $kind    'plugins' or 'themes'.
 * @param string $name    The plugin file or theme folder.
 * @param bool   $deleted Whether the delete worked.
 * @return void
 */
function blueworx_auto_update_forget_in( $kind, $name, $deleted ) {
	$seen = get_site_option( 'blueworx_auto_update_seen_' . $kind, false );

	if ( $deleted && is_array( $seen ) ) {
		update_site_option( 'blueworx_auto_update_seen_' . $kind, blueworx_auto_update_forget( $seen, $name ) );
	}
}

/**
 * Forgets a deleted plugin.
 *
 * @param string $plugin_file Plugin file, e.g. "folder/file.php".
 * @param bool   $deleted     Whether the delete worked.
 * @return void
 */
function blueworx_auto_update_forget_plugin( $plugin_file, $deleted ) {
	blueworx_auto_update_forget_in( 'plugins', $plugin_file, $deleted );
}
add_action( 'deleted_plugin', 'blueworx_auto_update_forget_plugin', 10, 2 );

/**
 * Forgets a deleted theme.
 *
 * @param string $stylesheet Theme folder.
 * @param bool   $deleted    Whether the delete worked.
 * @return void
 */
function blueworx_auto_update_forget_theme( $stylesheet, $deleted ) {
	blueworx_auto_update_forget_in( 'themes', $stylesheet, $deleted );
}
add_action( 'deleted_theme', 'blueworx_auto_update_forget_theme', 10, 2 );
