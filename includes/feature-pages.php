<?php
/**
 * Functions with a screen of their own, outside the BlueWorx menu.
 *
 * Support access, Connect Claude, Tracking codes, Translation and Email logs
 * each get their own row in the sidebar and their own page. The Google speed
 * check is listed under BlueWorx instead, for anyone who can open BlueWorx. They are still switched on and off from BlueWorx > Enhancements, which
 * keeps the switch and points at the page; nothing about a function's saved
 * settings changes when its screen moves.
 *
 * Each row is listed while its function is on, and registered under no parent
 * while it is off, so the address keeps working and the screen can explain
 * itself, as single sign-on and Tracking codes always did.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The functions that have a screen of their own.
 *
 * @return array[] Each keyed by feature key, with slug, capability, title, callback, icon,
 *                 always (listed even while the function is off) and, for a
 *                 page listed under another menu, parent. Support access is
 *                 staff's; the rest are for a Client Admin too.
 */
function blueworx_feature_pages() {
	return array(
		'support_access' => array(
			'slug'       => 'blueworx-support',
			'capability' => blueworx_staff_capability(),
			'title'      => __( 'Support access', 'blueworx-labs-wordpress' ),
			'callback'   => 'blueworx_render_support_page',
			'icon'       => 'dashicons-sos',
			'always'     => true,
		),
		'mcp'            => array(
			'slug'       => 'blueworx-mcp',
			'capability' => 'manage_options',
			'title'      => __( 'Connect Claude', 'blueworx-labs-wordpress' ),
			'callback'   => 'blueworx_render_mcp_page',
			'icon'       => 'dashicons-share',
			'always'     => false,
		),
		'tracking_codes' => array(
			'slug'       => 'blueworx-tracking',
			'capability' => 'manage_options',
			'title'      => __( 'Tracking codes', 'blueworx-labs-wordpress' ),
			'callback'   => 'blueworx_render_tracking_page',
			'icon'       => 'dashicons-chart-line',
			'always'     => false,
		),
		'translate'      => array(
			'slug'       => 'blueworx-translation',
			'capability' => 'manage_options',
			'title'      => __( 'Translation', 'blueworx-labs-wordpress' ),
			'callback'   => 'blueworx_render_translation_page',
			'icon'       => 'dashicons-translation',
			'always'     => false,
		),
		'email_log'      => array(
			'slug'       => 'blueworx-email-log',
			'capability' => 'manage_options',
			'title'      => __( 'Email logs', 'blueworx-labs-wordpress' ),
			'callback'   => 'blueworx_render_email_log_page',
			'icon'       => 'dashicons-email-alt',
			'always'     => false,
		),
		'pagespeed'      => array(
			'slug'       => 'blueworx-speed-check',
			'capability' => 'manage_options',
			'title'      => __( 'Google speed check', 'blueworx-labs-wordpress' ),
			'callback'   => 'blueworx_render_speed_check_page',
			'icon'       => 'dashicons-performance',
			'always'     => false,
			'parent'     => 'blueworx-labs-wordpress',
		),
	);
}

/**
 * Registers each function's own row and screen.
 *
 * @return void
 */
function blueworx_register_feature_pages() {
	$position = 58.2;

	foreach ( blueworx_feature_pages() as $key => $page ) {
		$position += 0.01;

		if ( $page['always'] || blueworx_feature_enabled( $key ) ) {
			// Under its parent menu for whoever can open that menu. A Client
			// Admin cannot open BlueWorx, so for them it keeps a row of its own
			// rather than turning up as a BlueWorx row that leads somewhere else.
			if ( ! empty( $page['parent'] ) && current_user_can( blueworx_staff_capability() ) ) {
				add_submenu_page(
					$page['parent'],
					esc_html( $page['title'] ),
					esc_html( $page['title'] ),
					$page['capability'],
					$page['slug'],
					$page['callback']
				);

				continue;
			}

			add_menu_page(
				esc_html( $page['title'] ),
				esc_html( $page['title'] ),
				$page['capability'],
				$page['slug'],
				$page['callback'],
				$page['icon'],
				$position
			);

			continue;
		}

		add_submenu_page(
			null,
			esc_html( $page['title'] ),
			esc_html( $page['title'] ),
			$page['capability'],
			$page['slug'],
			$page['callback']
		);
	}

	// Reached from Connect Claude's button rather than a row of its own.
	add_submenu_page(
		null,
		esc_html__( 'Claude changelog', 'blueworx-labs-wordpress' ),
		esc_html__( 'Claude changelog', 'blueworx-labs-wordpress' ),
		'manage_options',
		'blueworx-mcp-changelog',
		'blueworx_render_mcp_changelog_page'
	);
}
add_action( 'admin_menu', 'blueworx_register_feature_pages' );

/**
 * The hook suffixes these screens can have: a row of their own while the
 * function is on, no parent while it is off, and under BlueWorx for a page
 * listed there.
 *
 * @return string[]
 */
function blueworx_feature_page_hooks() {
	$hooks = array();

	foreach ( blueworx_feature_pages() as $page ) {
		$hooks[] = 'toplevel_page_' . $page['slug'];
		$hooks[] = 'admin_page_' . $page['slug'];

		if ( ! empty( $page['parent'] ) ) {
			$hooks[] = 'blueworx_page_' . $page['slug'];
		}
	}

	return $hooks;
}

/**
 * The note a screen shows when its function is switched off.
 *
 * @param string $key Feature key.
 * @return string HTML.
 */
function blueworx_feature_page_off_notice( $key ) {
	if ( blueworx_feature_enabled( $key ) ) {
		return '';
	}

	return blueworx_ds_notice(
		array(
			'tone'  => 'info',
			'title' => __( 'Switched off', 'blueworx-labs-wordpress' ),
			'text'  => __( 'This function is switched off, so nothing here is running. You can still change the settings. Switch it on in BlueWorx > Enhancements.', 'blueworx-labs-wordpress' ),
		)
	);
}

/**
 * The save bar a settings screen ends with, and the form's end.
 *
 * @return string HTML.
 */
function blueworx_feature_page_savebar() {
	return sprintf(
		'<div class="bw-savebar"><p class="bw-savebar__hint">%1$s</p>%2$s</div></form>',
		esc_html__( 'Nothing changes on the site until you save.', 'blueworx-labs-wordpress' ),
		blueworx_ds_button(
			array(
				'label'   => __( 'Save Changes', 'blueworx-labs-wordpress' ),
				'variant' => 'primary',
				'type'    => 'submit',
				'attrs'   => array( 'name' => 'submit' ),
			)
		)
	);
}

/**
 * The opening of a settings screen's form.
 *
 * @param string $action Name of the admin-post action that saves it, and of its nonce.
 * @return string HTML.
 */
function blueworx_feature_page_form_open( $action ) {
	return sprintf(
		'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" />%3$s',
		esc_url( admin_url( 'admin-post.php' ) ),
		esc_attr( $action ),
		wp_nonce_field( $action, '_wpnonce', true, false )
	);
}

/**
 * Renders a function's settings as a screen of its own.
 *
 * @param array $args {
 *     What the screen shows and saves.
 *
 *     @type string   $key    Feature key.
 *     @type string   $title  Screen title.
 *     @type string   $lede   One-sentence summary.
 *     @type string   $action Admin-post action that saves the form.
 *     @type callable $panel  Prints the settings.
 * }
 * @return void
 */
function blueworx_render_feature_settings_page( $args ) {
	$on = blueworx_feature_enabled( $args['key'] );

	blueworx_open_admin_page(
		array(
			'title'   => $args['title'],
			'lede'    => $args['lede'],
			'actions' => blueworx_ds_badge(
				$on ? __( 'On', 'blueworx-labs-wordpress' ) : __( 'Off', 'blueworx-labs-wordpress' ),
				$on ? 'success' : 'neutral',
				true
			),
			'form'    => blueworx_feature_page_form_open( $args['action'] ),
		)
	);

	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses whether to show a notice.
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone' => 'success',
					'text' => __( 'Settings saved.', 'blueworx-labs-wordpress' ),
				)
			),
			blueworx_ds_allowed_html()
		);
	}

	echo wp_kses( blueworx_feature_page_off_notice( $args['key'] ), blueworx_ds_allowed_html() );

	ob_start();
	call_user_func( $args['panel'] );
	$panel = (string) ob_get_clean();

	// Not wp_kses(): the panels are this theme's own markup and escape their own
	// values. An allow-list would drop the attributes it does not know about, as
	// the note on the Enhancements screen explains.
	echo blueworx_ds_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array(
			'eyebrow' => __( 'Settings', 'blueworx-labs-wordpress' ),
			'title'   => $args['title'],
			'body'    => '<div data-blueworx-detail="' . esc_attr( $args['key'] ) . '">' . $panel . '</div>',
		)
	);

	blueworx_close_admin_page( blueworx_feature_page_savebar() );
}

/**
 * Checks a request to save one of these screens, then lets it through.
 *
 * @param string $action The nonce action.
 * @return void
 */
function blueworx_feature_page_check_save( $action ) {
	blueworx_require_post_request();

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'blueworx-labs-wordpress' ) );
	}

	check_admin_referer( $action );
}

/**
 * Renders the Translation screen.
 *
 * @return void
 */
function blueworx_render_translation_page() {
	blueworx_render_feature_settings_page(
		array(
			'key'    => 'translate',
			'title'  => __( 'Translation', 'blueworx-labs-wordpress' ),
			'lede'   => __( 'A floating language button that translates the page on the visitor\'s own device. Chrome and Edge only; no effect on search engines.', 'blueworx-labs-wordpress' ),
			'action' => 'blueworx_save_translation_screen',
			'panel'  => 'blueworx_translate_render_detail',
		)
	);
}

/**
 * Saves the Translation screen.
 *
 * @return void
 */
function blueworx_handle_translation_screen_save() {
	blueworx_feature_page_check_save( 'blueworx_save_translation_screen' );

	blueworx_translate_save_settings( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() ran just above; the callee sanitizes every field.
	blueworx_feature_settings_refresh_cache();

	wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=blueworx-translation' ) ) );
	exit;
}
add_action( 'admin_post_blueworx_save_translation_screen', 'blueworx_handle_translation_screen_save' );

/**
 * Prints the Google speed check's settings.
 *
 * @return void
 */
function blueworx_speed_check_render_panel() {
	echo blueworx_psi_detail_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the design system helpers, which escape what they emit.
}

/**
 * Renders the Google speed check screen.
 *
 * @return void
 */
function blueworx_render_speed_check_page() {
	blueworx_render_feature_settings_page(
		array(
			'key'    => 'pagespeed',
			'title'  => __( 'Google speed check', 'blueworx-labs-wordpress' ),
			'lede'   => __( 'Once a week, asks Google to check the home page and a few key pages on a phone and a desktop, and flags any page below the level you set.', 'blueworx-labs-wordpress' ),
			'action' => 'blueworx_save_speed_check_screen',
			'panel'  => 'blueworx_speed_check_render_panel',
		)
	);
}

/**
 * Saves the Google speed check screen.
 *
 * @return void
 */
function blueworx_handle_speed_check_screen_save() {
	blueworx_feature_page_check_save( 'blueworx_save_speed_check_screen' );

	blueworx_save_pagespeed_settings();

	wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=blueworx-speed-check' ) ) );
	exit;
}
add_action( 'admin_post_blueworx_save_speed_check_screen', 'blueworx_handle_speed_check_screen_save' );
