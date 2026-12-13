<?php
/**
 * Keeps plugin sales pitches out of the dashboard.
 *
 * The approved plugins (SureCart, SureCookie, SureRank, Breeze, LatePoint,
 * SureForms, Spectra, Object Cache Pro) ask for reviews, announce sales and
 * push their Pro versions from the dashboard. A client sees those and asks
 * whether they should be paying for something. This takes them away.
 *
 * Genuine warnings stay: errors, file permission problems, required updates,
 * a Pro version that is out of date. Nothing here hides notices in general; it
 * names the pitches one by one, so an unrecognised notice always shows.
 *
 * Three ways in, cheapest first:
 * - the plugin's own off switch (a filter it provides), where there is one;
 * - the plugins built on the shared Brainstorm Force notice library read
 *   whether a notice was dismissed from the user's meta, so a pitch is answered
 *   "already dismissed" without writing anything;
 * - anything else is unhooked from the notice actions just before they run.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugins' own switches for their pitches, and the value that turns each off.
 *
 * @return array Values keyed by filter name.
 */
function blueworx_plugin_marketing_filters() {
	return array(
		// SureForms: one switch for its promotions, plus each notice.
		'srfm_hide_promotions'                        => true,
		'srfm_show_rating_notice'                     => false,
		'srfm_show_festive_notice'                    => false,
		'srfm_show_festive_popup'                     => false,
		'srfm_show_getting_started_notice'            => false,
		// SureRank and SureCookie: the review request.
		'surerank_show_rating_notice'                 => false,
		'surecookie_show_rating_notice'               => false,
		// LatePoint: the Upgrade menu item, the Get Pro link and the top bar link.
		'latepoint_show_upgrade_link_in_admin_menu'   => false,
		'latepoint_show_upgrade_link_on_plugins_page' => false,
		'latepoint_upgrade_top_bar_link_html'         => '',
	);
}

/**
 * Notice callbacks that only ever sell something, as "Class::method".
 *
 * @return array Callback names.
 */
function blueworx_plugin_marketing_callbacks() {
	return array(
		// "If Breeze has made your website faster, we would appreciate a review".
		'Breeze_Review_Notice::display_notice',
		// Offers SureRank Pro's redirects whenever a permalink changes.
		'SureRank\Inc\Admin\Admin_Notice::render_notice',
		// SureForms' sale banner, in case a version ignores its own switch.
		'SRFM\Admin\Admin::render_festive_notice',
	);
}

/**
 * Names a hooked callback as "Class::method".
 *
 * @param mixed $callback A callback as stored on a hook.
 * @return string The name, or '' for a closure or a plain function.
 */
function blueworx_plugin_marketing_callback_name( $callback ) {
	if ( is_string( $callback ) ) {
		return false !== strpos( $callback, '::' ) ? ltrim( $callback, '\\' ) : '';
	}

	if ( is_array( $callback ) && 2 === count( $callback ) && is_string( $callback[1] ) ) {
		$class = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];

		return ltrim( $class, '\\' ) . '::' . $callback[1];
	}

	return '';
}

/**
 * Whether a hooked callback is one of the pitches.
 *
 * @param mixed $callback A callback as stored on a hook.
 * @return bool True for a pitch.
 */
function blueworx_is_plugin_marketing_callback( $callback ) {
	$name = blueworx_plugin_marketing_callback_name( $callback );

	return '' !== $name && in_array( $name, blueworx_plugin_marketing_callbacks(), true );
}

/**
 * Whether a shared-library notice id is a pitch.
 *
 * @param string $id Notice id, which the library also uses as the user meta key.
 * @return bool True for a pitch.
 */
function blueworx_is_plugin_marketing_notice_id( $id ) {
	$id = (string) $id;

	$ids = array(
		'latepoint_first_booking_payment_nudge',
		'uagb-spectra-pro-popup-note',
		'surerank-rating-notice',
		'surecookie-rating-notice',
		'srfm-plugin-review-notice',
		'srfm-getting-started-notice',
	);

	if ( in_array( $id, $ids, true ) ) {
		return true;
	}

	// SureForms names its sale banner by year.
	if ( 0 === strpos( $id, 'srfm-festive-notice' ) ) {
		return true;
	}

	// "Help us improve by sharing usage data", one per plugin.
	return '-optin-notice' === substr( $id, -13 );
}

/**
 * Answers "already dismissed" when the notice library asks about a pitch.
 *
 * The library shows a notice unless the user's meta under the notice id says
 * it was dismissed. Answering here, rather than writing the meta, leaves no
 * trace and stops the moment this function is switched off.
 *
 * @param mixed  $value     Null, or a value from an earlier filter.
 * @param int    $object_id User id.
 * @param string $meta_key  Meta key asked for.
 * @param bool   $single    Whether one value was asked for.
 * @return mixed The dismissed marker for a pitch, otherwise $value unchanged.
 */
function blueworx_dismiss_plugin_marketing_notice( $value, $object_id, $meta_key, $single ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature of the get_user_metadata filter.
	if ( null !== $value || ! is_string( $meta_key ) || '' === $meta_key ) {
		return $value;
	}

	if ( ! blueworx_is_plugin_marketing_notice_id( $meta_key ) ) {
		return $value;
	}

	return array( 'notice-dismissed' );
}

/**
 * Whether a menu item or plugin row link is a Pro sales link.
 *
 * Matches the whole label ("Upgrade", "Get LatePoint Pro") or a link to a
 * pricing page, never a word inside a longer label: SureCart's "Upgrade Groups"
 * and "Dynamic Pricing" are real screens.
 *
 * @param string $html Link markup or plain label.
 * @return bool True for a sales link.
 */
function blueworx_is_upsell_link( $html ) {
	$html = (string) $html;

	if ( preg_match( '#href=["\'][^"\']*/(pricing|upgrade|go-pro)\b#i', $html ) ) {
		return true;
	}

	$text = strtolower( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) ) );

	return 1 === preg_match( '/^(upgrade|upgrade now|upgrade to pro|go pro|get pro|unlock pro|get [a-z ]*\b(pro|business|premium)|buy [a-z ]*\bpro)$/', $text );
}

/**
 * Plugin folders whose rows on the Plugins screen are tidied.
 *
 * @return array Folder names.
 */
function blueworx_plugin_marketing_plugin_folders() {
	return array( 'surecart', 'surecookie', 'surerank', 'breeze', 'latepoint', 'sureforms', 'spectra-blocks', 'spectra-blocks-pro', 'ultimate-addons-for-gutenberg', 'object-cache-pro' );
}

/**
 * Takes the Get Pro links off an approved plugin's row on the Plugins screen.
 *
 * @param array  $links       Action links.
 * @param string $plugin_file Plugin basename.
 * @return array Action links.
 */
function blueworx_remove_plugin_upsell_links( $links, $plugin_file ) {
	$folder = strtok( (string) $plugin_file, '/' );

	if ( ! in_array( $folder, blueworx_plugin_marketing_plugin_folders(), true ) ) {
		return $links;
	}

	foreach ( (array) $links as $key => $link ) {
		if ( blueworx_is_upsell_link( $link ) ) {
			unset( $links[ $key ] );
		}
	}

	return $links;
}

/**
 * Turns the pitches off through the plugins' own filters.
 *
 * @return void
 */
function blueworx_register_plugin_marketing_filters() {
	foreach ( blueworx_plugin_marketing_filters() as $hook => $value ) {
		add_filter(
			$hook,
			static function () use ( $value ) {
				return $value;
			},
			999
		);
	}
}

/**
 * Unhooks the pitches from the notice actions, just before they run.
 *
 * Runs on in_admin_header, which core fires immediately before the notice
 * actions, so every plugin has hooked its notices by then.
 *
 * @return void
 */
function blueworx_remove_plugin_marketing_notices() {
	global $wp_filter;

	foreach ( array( 'admin_notices', 'network_admin_notices', 'user_admin_notices', 'all_admin_notices' ) as $hook ) {
		if ( empty( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) ) {
			continue;
		}

		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( blueworx_is_plugin_marketing_callback( $callback['function'] ) ) {
					remove_action( $hook, $callback['function'], $priority );
				}
			}
		}
	}
}

/**
 * Takes Upgrade items out of every plugin's submenu.
 *
 * @return void
 */
function blueworx_remove_plugin_upsell_menu_items() {
	global $submenu;

	foreach ( (array) $submenu as $parent => $items ) {
		foreach ( (array) $items as $index => $item ) {
			if ( isset( $item[0] ) && blueworx_is_upsell_link( $item[0] ) ) {
				unset( $submenu[ $parent ][ $index ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Removing a row from the submenu global inside admin_menu is how menu items are taken away; remove_submenu_page() cannot match the external URLs these use.
			}
		}
	}
}

if ( blueworx_feature_enabled( 'plugin_marketing' ) ) {
	blueworx_register_plugin_marketing_filters();
	add_filter( 'get_user_metadata', 'blueworx_dismiss_plugin_marketing_notice', 10, 4 );
	add_action( 'in_admin_header', 'blueworx_remove_plugin_marketing_notices', 999 );
	add_action( 'admin_menu', 'blueworx_remove_plugin_upsell_menu_items', 9999 );
	add_filter( 'plugin_action_links', 'blueworx_remove_plugin_upsell_links', 999, 2 );
	add_filter( 'network_admin_plugin_action_links', 'blueworx_remove_plugin_upsell_links', 999, 2 );
}
