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
 * - WordPress 7.2 also lists "Order" among the page's actions. It is a core
 *   action with a fixed id, and is taken out of the actions registry.
 * - Earlier editors draw one panel per control, each with a fixed name, and
 *   some controls (template, author, slug) as rows of the Summary panel.
 *   assets/js/editor-page-tab.js removes the panels by name and hides the rows
 *   by their label.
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
		__( 'Parent' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own label.
	);
}

/**
 * The page actions that clients do not get (WordPress 7.2+).
 *
 * @return string[] Action ids.
 */
function blueworx_page_tab_hidden_actions() {
	return array( 'order-pages' );
}

/**
 * Whether the signed-in person gets the tidy Page tab.
 *
 * Anyone who cannot manage the site's options. Administrators see everything.
 *
 * @return bool
 */
function blueworx_page_tab_applies() {
	return is_user_logged_in() && ! current_user_can( 'manage_options' );
}

/**
 * Takes the hidden fields out of the page editor's form, for clients.
 *
 * @param object $data The view configuration container (WP_View_Config_Data).
 * @return object The same container.
 */
function blueworx_page_tab_filter_form( $data ) {
	if ( ! blueworx_page_tab_applies() || ! is_object( $data ) || ! method_exists( $data, 'remove' ) ) {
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
 * Only exists in WordPress 7.2 and newer, which fires the action.
 *
 * @return void
 */
function blueworx_page_tab_filter_actions() {
	if ( ! blueworx_page_tab_applies() || ! function_exists( 'wp_unregister_entity_actions' ) ) {
		return;
	}

	wp_unregister_entity_actions( 'postType', 'page', blueworx_page_tab_hidden_actions() );
}
add_action( 'wp_entity_actions_api_init', 'blueworx_page_tab_filter_actions', 20 );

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
		array( 'wp-data', 'wp-dom-ready', 'wp-editor' ),
		blueworx_get_admin_asset_version( 'assets/js/editor-page-tab.js' ),
		true
	);

	wp_localize_script(
		'blueworx-editor-page-tab',
		'blueworxPageTab',
		array(
			'panels' => blueworx_page_tab_hidden_panels(),
			'rows'   => blueworx_page_tab_hidden_row_labels(),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_page_tab_enqueue' );
