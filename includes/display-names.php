<?php
/**
 * Friendlier names for roles.
 *
 * Display only, and deliberately so. Nothing here touches a role slug, a
 * capability or a single row in the database: it changes what is written on
 * the screen and stops there. Switching the feature off puts every original
 * name back, because nothing was ever stored under the new one.
 *
 * Plugins keep the names their makers gave them. Renaming them (SureCart to
 * "Commerce" and so on) was dropped: people look a plugin up by its real
 * name, in its own docs and support.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The role names to rewrite, old name to new.
 *
 * Keyed by the role's registered English name rather than its slug, because
 * that is what WordPress hands the display filter and what a plugin's own
 * screens print.
 *
 * Every name says which part of the site it belongs to before it says what the
 * person does, so a list of them groups itself and "Editor" is never ambiguous
 * between the site and the shop. A plugin's roles start with the plugin's own
 * name. Administrator is the exception: there is only one of those and it runs
 * the lot.
 *
 * @return array New names keyed by the name being replaced.
 */
function blueworx_role_display_names() {
	$names = array(
		'Author'                => __( 'Site: Author', 'blueworx-labs-wordpress' ),
		'Contributor'           => __( 'Site: Contributor', 'blueworx-labs-wordpress' ),
		'Editor'                => __( 'Site: Editor', 'blueworx-labs-wordpress' ),
		'Subscriber'            => __( 'Site: Basic User', 'blueworx-labs-wordpress' ),
		'LatePoint Agent'       => __( 'LatePoint: Agent', 'blueworx-labs-wordpress' ),
		'SureCart Accountant'   => __( 'SureCart: Accountant', 'blueworx-labs-wordpress' ),
		'SureCart Customer'     => __( 'SureCart: Customer', 'blueworx-labs-wordpress' ),
		'SureCart Shop Manager' => __( 'SureCart: Manager', 'blueworx-labs-wordpress' ),
		'SureCart Shop Worker'  => __( 'SureCart: Editor', 'blueworx-labs-wordpress' ),
	);

	/**
	 * Filters the role names shown on the admin screens.
	 *
	 * @param array $names New names keyed by the name being replaced.
	 */
	return apply_filters( 'blueworx_role_display_names', $names );
}

/**
 * Rewrites one piece of text against a name map.
 *
 * Matches the whole string, or the first word of it, so "Editor" is renamed
 * and so is a name that starts "Editor ". It deliberately does not replace a
 * name mid-sentence.
 *
 * @param string $text Text as registered.
 * @param array  $map  New names keyed by the name being replaced.
 * @return string|null The new text, or null when nothing matched.
 */
function blueworx_rename_display_text( $text, $map ) {
	$text = (string) $text;

	if ( '' === $text ) {
		return null;
	}

	if ( isset( $map[ $text ] ) ) {
		return $map[ $text ];
	}

	foreach ( $map as $old => $new ) {
		if ( 0 === strpos( $text, $old . ' ' ) ) {
			return $new . substr( $text, strlen( $old ) );
		}
	}

	return null;
}

/**
 * Renames a role wherever WordPress prints one.
 *
 * Every screen that shows a role name — the users list, the role dropdowns, the
 * profile screen, this plugin's own pages and its view-as menu — reaches it
 * through translate_user_role(), which is this filter with this context. One
 * hook therefore covers the lot, and anything that bypasses it is printing a
 * raw slug rather than a name.
 *
 * @param string $translation Translated name.
 * @param string $text        Name as registered.
 * @param string $context     Gettext context.
 * @return string Name to display.
 */
function blueworx_rename_role_name( $translation, $text, $context ) {
	if ( 'User role' !== $context ) {
		return $translation;
	}

	// Held for the request. This filter runs on every translated string that
	// carries a context, which on an admin page is thousands of them, and
	// rebuilding the map each time would put a filter pass behind every one.
	static $map = null;

	if ( null === $map ) {
		$map = blueworx_role_display_names();
	}

	// The registered name first, then whatever the translation made of it, so a
	// site running in another language still matches on one of the two.
	$renamed = blueworx_rename_display_text( $text, $map );

	if ( null === $renamed ) {
		$renamed = blueworx_rename_display_text( $translation, $map );
	}

	return ( null === $renamed ) ? $translation : $renamed;
}

if ( blueworx_feature_enabled( 'display_names' ) ) {
	add_filter( 'gettext_with_context', 'blueworx_rename_role_name', 10, 3 );
}
