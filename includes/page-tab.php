<?php
/**
 * A tidy Page tab in the block editor, for clients.
 *
 * A client edits a page's title, featured image, excerpt and publish settings
 * (status and date). The template, discussion, author, slug and page order
 * are for administrators: they are hidden from everyone who cannot manage the
 * site's options, and shown in full to those who can.
 *
 * WordPress describes these controls by name, and has done it two ways, so
 * both are used:
 *
 * - WordPress 7.1 and newer draws the Page tab from a form the server hands
 *   to the editor. The `get_entity_view_config_posttype_page` filter takes the
 *   fields out of that form.
 * - "Order" is an item in the page's Actions menu. WordPress 7.2 and newer
 *   take it from a registry, which is edited here; assets/js/editor-page-tab.js
 *   hides it by its label in the editors before that.
 *
 * - Earlier editors draw one panel per control, each with a fixed name, and
 *   some controls (template, author, slug) as rows of the Summary panel.
 *   assets/js/editor-page-tab.js removes the panels by name and hides the rows
 *   by their label.
 *
 * Only the page editor is tidied: the Site Editor's Pages list, which shares
 * the form and the actions, is left as it is.
 *
 * Supported: WordPress 7.1 and newer, and the Summary-panel editors of 6.5 to
 * 7.0 as far as the rows can be found. Older editors are not covered.
 *
 * The lists below are the names. tests/page-tab.spec.js opens the editor as a
 * client and as an administrator and checks the controls on screen, so a name
 * that WordPress renames is caught there rather than found by a client.
 *
 * This only tidies the screen. It does not take the right to change the
 * fields away: the page lock decides what a client may change in the content.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fields of the Page tab's form that clients do not see (WordPress 7.1+).
 *
 * @return string[] Field ids.
 */
function blueworx_page_tab_hidden_fields() {
	return array( 'template', 'discussion', 'author', 'slug', 'parent' );
}

/**
 * The panels of the Page tab that clients do not see (earlier editors).
 *
 * @return string[] Editor panel names.
 */
function blueworx_page_tab_hidden_panels() {
	return array( 'template', 'discussion-panel', 'post-link', 'page-attributes' );
}

/**
 * The labels of the Summary panel rows that clients do not see (earlier editors).
 *
 * Rows have no name of their own, so they are found by the label WordPress
 * shows, in the person's language. The words are WordPress's, so they are
 * translated with WordPress's own text domain.
 *
 * @return string[] Row labels.
 */
function blueworx_page_tab_hidden_row_labels() {
	return array(
		__( 'Template' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
		__( 'Author' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
		__( 'Slug' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
		__( 'URL' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
		__( 'Link' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label: the slug row of WordPress 6.6, and of the front page in 6.7 to 7.0.
		__( 'Parent' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
	);
}

/**
 * The classes of Summary panel rows that have no label of their own (WordPress 6.5).
 *
 * @return string[] Class names.
 */
function blueworx_page_tab_hidden_row_classes() {
	return array( 'editor-post-author__panel' );
}

/**
 * The ids of the page actions that clients do not get (WordPress 7.2+).
 *
 * @return string[] Action ids.
 */
function blueworx_page_tab_hidden_actions() {
	return array( 'order-pages' );
}

/**
 * The labels of the page menu items that clients do not get.
 *
 * "Order" is an action in the page's Actions menu. Editors before 7.2 draw it
 * themselves, so the script hides it by its label there.
 *
 * @return string[] Menu item labels.
 */
function blueworx_page_tab_hidden_menu_items() {
	return array(
		__( 'Order' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
	);
}

/**
 * Whether the signed-in person gets the tidy Page tab.
 *
 * Anyone who is not BlueWorx staff, which includes a Client Admin: that role
 * holds the right to manage options too, so that right cannot tell a client
 * from staff. Administrators see everything.
 *
 * @return bool
 */
function blueworx_page_tab_applies() {
	$staff = function_exists( 'blueworx_staff_capability' ) ? blueworx_staff_capability() : 'manage_options';

	return is_user_logged_in() && ! current_user_can( $staff );
}

/**
 * The query argument the page editor's script puts on the requests that build the tab.
 *
 * A query argument, not a header: WordPress refuses unknown headers when the
 * admin and the REST API are on different domains.
 *
 * @return string Argument name.
 */
function blueworx_page_tab_request_arg() {
	return 'blueworx_page_editor';
}

/**
 * Whether this request is for the page editor, as opposed to the Site Editor.
 *
 * WordPress shares the page form and the page actions between the page editor
 * and the Site Editor's Pages list (Quick Edit, the actions menu). Only the
 * page editor is tidied. Its own page load is told by the screen's name; the
 * requests it makes after that (the form and the actions) carry a query argument added by
 * assets/js/editor-page-tab.js, which is only loaded in the page editor. The
 * browser's referrer is not used: a site can switch it off.
 *
 * @return bool
 */
function blueworx_page_tab_in_page_editor() {
	global $pagenow;

	if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
		return true;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared with a fixed value; it decides what is hidden from the screen, not what a person may do.
	return isset( $_GET[ blueworx_page_tab_request_arg() ] ) && '1' === $_GET[ blueworx_page_tab_request_arg() ];
}

/**
 * Takes the hidden fields out of the page editor's form, for clients.
 *
 * @param object $data The view configuration container (WP_View_Config_Data).
 * @return object The same container.
 */
function blueworx_page_tab_filter_form( $data ) {
	if ( ! blueworx_page_tab_applies() || ! blueworx_page_tab_in_page_editor() || ! is_object( $data ) || ! method_exists( $data, 'remove' ) ) {
		return $data;
	}

	$data->remove(
		array(
			'form' => array(
				'fields' => blueworx_page_tab_hidden_fields(),
			),
		),
		1
	);

	return $data;
}
add_filter( 'get_entity_view_config_posttype_page', 'blueworx_page_tab_filter_form', 20 );

/**
 * Takes the page actions that clients do not get out of the actions registry.
 *
 * WordPress 7.2 and newer. Earlier ones have the item hidden by the script.
 *
 * @return void
 */
function blueworx_page_tab_filter_actions() {
	if ( ! blueworx_page_tab_applies() || ! blueworx_page_tab_in_page_editor() || ! function_exists( 'wp_unregister_entity_actions' ) ) {
		return;
	}

	wp_unregister_entity_actions( 'postType', 'page', blueworx_page_tab_hidden_actions() );
}
add_action( 'wp_entity_actions_api_init', 'blueworx_page_tab_filter_actions', 20 );

/**
 * Preloads the page form and the page actions under the marked address.
 *
 * WordPress sends the answers with the page (a preload) under the plain
 * address. The script marks its requests, which is a different address, so
 * without this the editor would fetch the answers again. The marked address
 * replaces the plain one, so each answer is sent once. Only for the people who
 * get the tidy tab, and only for the page editor of the page post type.
 *
 * @param array  $paths   The paths WordPress preloads.
 * @param object $context The block editor context (WP_Block_Editor_Context).
 * @return array The paths, with the form and actions ones marked.
 */
function blueworx_page_tab_preload_paths( $paths, $context = null ) {
	$post = is_object( $context ) && isset( $context->post ) ? $context->post : null;

	if ( ! is_array( $paths ) || ! is_object( $post ) || 'page' !== $post->post_type || ! blueworx_page_tab_applies() || ! blueworx_page_tab_in_page_editor() ) {
		return $paths;
	}

	foreach ( $paths as $index => $path ) {
		if ( is_string( $path ) && preg_match( '#^/wp/v2/(view-config|entity-actions)(\?|$)#', $path ) ) {
			$paths[ $index ] = $path . ( false === strpos( $path, '?' ) ? '?' : '&' ) . blueworx_page_tab_request_arg() . '=1';
		}
	}

	return $paths;
}
add_filter( 'block_editor_rest_api_preload_paths', 'blueworx_page_tab_preload_paths', 20, 2 );

/**
 * Loads the script that removes the hidden panels, on the page editor only.
 *
 * @return void
 */
function blueworx_page_tab_enqueue() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'post' !== $screen->base || 'page' !== $screen->post_type || ! blueworx_page_tab_applies() ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-editor-page-tab',
		BLUEWORX_LABS_URL . 'assets/js/editor-page-tab.js',
		array( 'wp-api-fetch', 'wp-data', 'wp-dom-ready', 'wp-editor' ),
		blueworx_get_admin_asset_version( 'assets/js/editor-page-tab.js' ),
		true
	);

	wp_localize_script(
		'blueworx-editor-page-tab',
		'blueworxPageTab',
		array(
			'panels'     => blueworx_page_tab_hidden_panels(),
			'rows'       => blueworx_page_tab_hidden_row_labels(),
			'rowClasses' => blueworx_page_tab_hidden_row_classes(),
			'items'      => blueworx_page_tab_hidden_menu_items(),
			'arg'        => blueworx_page_tab_request_arg(),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_page_tab_enqueue' );
