<?php
/**
 * Theme > Header and Theme > Footer: where the page frame is set up.
 *
 * The layouts are part of the site's look, so they are kept with the rest of
 * the design (blueworx_design) and a preset can set them. What the header and
 * footer say — the button, the credit — is the site's own content and is kept
 * apart, in blueworx_frame, so a preset never changes it. The menus are
 * WordPress's own menu locations; these screens only pick which menu goes where.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the header and footer say, before anyone has set anything.
 *
 * @return array
 */
function blueworx_frame_settings_defaults() {
	return array(
		'button_label' => '',
		'button_url'   => '',
		'credit'       => true,
	);
}

/**
 * Cleans the header and footer's content. Every key comes back.
 *
 * @param array $raw From the form or the database.
 * @return array
 */
function blueworx_frame_settings_sanitize( $raw ) {
	$raw   = is_array( $raw ) ? $raw : array();
	$clean = blueworx_frame_settings_defaults();

	if ( isset( $raw['button_label'] ) && is_string( $raw['button_label'] ) ) {
		$clean['button_label'] = sanitize_text_field( $raw['button_label'] );
	}

	if ( isset( $raw['button_url'] ) && is_string( $raw['button_url'] ) ) {
		$url    = esc_url_raw( trim( $raw['button_url'] ) );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		// A web address, or a path on this site.
		if ( in_array( $scheme, array( 'http', 'https' ), true ) || 0 === strpos( $url, '/' ) ) {
			$clean['button_url'] = $url;
		}
	}

	if ( array_key_exists( 'credit', $raw ) ) {
		$clean['credit'] = (bool) $raw['credit'];
	}

	return $clean;
}

/**
 * The header and footer's content, clean.
 *
 * @return array
 */
function blueworx_frame_settings() {
	return blueworx_frame_settings_sanitize( get_option( 'blueworx_frame', array() ) );
}

/**
 * The header button from Theme > Header, as an action, or null when unset.
 *
 * @param array $settings From blueworx_frame_settings().
 * @return array{label:string,href:string,variant:string}|null
 */
function blueworx_frame_button_action( $settings ) {
	$label = trim( (string) ( $settings['button_label'] ?? '' ) );
	$href  = trim( (string) ( $settings['button_url'] ?? '' ) );

	if ( '' === $label || '' === $href ) {
		return null;
	}

	return array(
		'label'   => $label,
		'href'    => 0 === strpos( $href, '/' ) ? home_url( $href ) : $href,
		'variant' => 'primary',
	);
}

/**
 * Adds the header button after the theme's own actions.
 *
 * Early, so a plugin's own filter still sees it and can move or drop it.
 *
 * @param array $actions The header's actions.
 * @return array
 */
function blueworx_frame_add_button( $actions ) {
	$button = blueworx_frame_button_action( blueworx_frame_settings() );

	if ( null !== $button ) {
		$actions[] = $button;
	}

	return $actions;
}
add_filter( 'blueworx_header_actions', 'blueworx_frame_add_button', 5 );

/**
 * Drops the footer credit when Theme > Footer says so.
 *
 * @param array $credit The credit.
 * @return array
 */
function blueworx_frame_credit_setting( $credit ) {
	return blueworx_frame_settings()['credit'] ? $credit : array();
}
add_filter( 'blueworx_footer_credit', 'blueworx_frame_credit_setting', 5 );

/**
 * The menus a location can show, for a select: none first.
 *
 * @return array Menu id => name.
 */
function blueworx_frame_menu_options() {
	$options = array( '0' => __( 'None yet: list the site\'s pages', 'blueworx-labs-wordpress' ) );

	foreach ( (array) wp_get_nav_menus() as $menu ) {
		$options[ (string) $menu->term_id ] = $menu->name;
	}

	return $options;
}

/**
 * Puts a menu in a location, or takes it out with 0.
 *
 * @param string $location Menu location.
 * @param int    $menu_id  Menu id, or 0.
 * @return void
 */
function blueworx_frame_set_menu( $location, $menu_id ) {
	$locations = get_theme_mod( 'nav_menu_locations' );
	$locations = is_array( $locations ) ? $locations : array();
	$menu_id   = absint( $menu_id );

	if ( $menu_id > 0 && is_nav_menu( $menu_id ) ) {
		$locations[ $location ] = $menu_id;
	} else {
		unset( $locations[ $location ] );
	}

	set_theme_mod( 'nav_menu_locations', $locations );
}

/**
 * The menu in a location, or 0.
 *
 * @param string $location Menu location.
 * @return int
 */
function blueworx_frame_menu_in( $location ) {
	$locations = get_theme_mod( 'nav_menu_locations' );

	return is_array( $locations ) && isset( $locations[ $location ] ) ? (int) $locations[ $location ] : 0;
}

/**
 * Saves Theme > Header or Theme > Footer.
 *
 * @return void
 */
function blueworx_frame_handle_save() {
	blueworx_require_post_request();

	if ( ! current_user_can( blueworx_design_capability() ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'blueworx-labs-wordpress' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by check_admin_referer() below, once the screen is known.
	$part = isset( $_POST['blueworx_frame_part'] ) && 'footer' === $_POST['blueworx_frame_part'] ? 'footer' : 'header';
	check_admin_referer( 'blueworx_save_' . $part );

	$raw    = isset( $_POST['blueworx_frame'] ) && is_array( $_POST['blueworx_frame'] ) ? wp_unslash( $_POST['blueworx_frame'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned key by key below.
	$design = blueworx_design_settings();
	$frame  = blueworx_frame_settings();

	if ( 'header' === $part ) {
		$design['header']       = isset( $raw['header'] ) ? (string) $raw['header'] : $design['header'];
		$design['header_photo'] = isset( $raw['header_photo'] ) ? (string) $raw['header_photo'] : $design['header_photo'];
		$frame['button_label']  = isset( $raw['button_label'] ) ? (string) $raw['button_label'] : '';
		$frame['button_url']    = isset( $raw['button_url'] ) ? (string) $raw['button_url'] : '';
		blueworx_frame_set_menu( 'primary', isset( $raw['menu'] ) ? (int) $raw['menu'] : 0 );
	} else {
		$design['footer'] = isset( $raw['footer'] ) ? (string) $raw['footer'] : $design['footer'];
		$frame['credit']  = ! empty( $raw['credit'] );
		blueworx_frame_set_menu( 'footer', isset( $raw['menu'] ) ? (int) $raw['menu'] : 0 );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	// Both are cleaned on the way in: a layout not on offer falls back.
	blueworx_design_save( $design );
	update_option( 'blueworx_frame', blueworx_frame_settings_sanitize( $frame ) );

	if ( function_exists( 'blueworx_purge_site_cache' ) ) {
		blueworx_purge_site_cache( 'design' );
	}

	set_transient( 'blueworx_frame_notice_' . get_current_user_id(), 'saved', 30 );

	wp_safe_redirect( admin_url( 'admin.php?page=blueworx-' . $part ) );
	exit;
}
add_action( 'admin_post_blueworx_save_frame', 'blueworx_frame_handle_save' );

/**
 * The notices at the top of either screen.
 *
 * @return string HTML.
 */
function blueworx_frame_screen_notices() {
	$key = 'blueworx_frame_notice_' . get_current_user_id();
	$out = '';

	if ( false !== get_transient( $key ) ) {
		delete_transient( $key );
		$out .= blueworx_ds_notice(
			array(
				'tone' => 'success',
				'text' => __( 'Saved. Every public page now uses these settings.', 'blueworx-labs-wordpress' ),
			)
		);
	}

	if ( ! blueworx_feature_enabled( 'site_styles' ) ) {
		$out .= blueworx_ds_notice(
			array(
				'tone' => 'info',
				'text' => __( 'Site styles are off, so the theme draws no header or footer yet. Switch on Site styles under Enhancements, Appearance, to show them.', 'blueworx-labs-wordpress' ),
			)
		);
	}

	return $out;
}

/**
 * Opens either screen: the page header and the start of its form.
 *
 * @param string $part  'header' or 'footer'.
 * @param string $title Screen title.
 * @param string $lede  One line under it.
 * @return void
 */
function blueworx_frame_open_screen( $part, $title, $lede ) {
	blueworx_open_admin_page(
		array(
			'title'   => $title,
			'lede'    => $lede,
			'actions' => blueworx_ds_button(
				array(
					'label' => __( 'View site', 'blueworx-labs-wordpress' ),
					'icon'  => 'eye',
					'href'  => home_url( '/' ),
				)
			),
			'form'    => sprintf(
				'<form method="post" action="%1$s" novalidate><input type="hidden" name="action" value="blueworx_save_frame" /><input type="hidden" name="blueworx_frame_part" value="%2$s" />%3$s',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( $part ),
				wp_nonce_field( 'blueworx_save_' . $part, '_wpnonce', true, false )
			),
		)
	);

	echo wp_kses( blueworx_frame_screen_notices(), blueworx_ds_allowed_html() );
}

/**
 * Closes either screen with its save bar.
 *
 * @return void
 */
function blueworx_frame_close_screen() {
	blueworx_close_admin_page(
		'<div class="bw-savebar"><span class="bw-savebar__hint">'
		. esc_html__( 'Nothing changes until you save.', 'blueworx-labs-wordpress' )
		. '</span>'
		. blueworx_ds_button(
			array(
				'label'   => __( 'Save changes', 'blueworx-labs-wordpress' ),
				'variant' => 'primary',
				'type'    => 'submit',
			)
		)
		. '</div></form>'
	);
}

/**
 * A select on either screen.
 *
 * @param string $key      Field name inside blueworx_frame[].
 * @param array  $options  Value => label.
 * @param string $selected Current value.
 * @return string HTML.
 */
function blueworx_frame_select( $key, $options, $selected ) {
	return blueworx_ds_select(
		array(
			'name'     => 'blueworx_frame[' . $key . ']',
			'id'       => 'blueworx_frame_' . $key,
			'options'  => $options,
			'selected' => (string) $selected,
		)
	);
}

/**
 * The menu card on either screen.
 *
 * @param string $location Menu location.
 * @param string $help     What the menu is for.
 * @return string HTML.
 */
function blueworx_frame_menu_card( $location, $help ) {
	return blueworx_ds_card(
		array(
			'title' => __( 'Menu', 'blueworx-labs-wordpress' ),
			'body'  => '<div class="bw-fields">'
				. blueworx_ds_field(
					array(
						'label'   => __( 'Menu', 'blueworx-labs-wordpress' ),
						'for'     => 'blueworx_frame_menu',
						'control' => blueworx_frame_select( 'menu', blueworx_frame_menu_options(), blueworx_frame_menu_in( $location ) ),
						'help'    => $help,
					)
				)
				. blueworx_ds_field(
					array(
						'label'   => __( 'Menus', 'blueworx-labs-wordpress' ),
						'control' => blueworx_ds_button(
							array(
								'label'   => __( 'Make or change menus under Appearance, Menus', 'blueworx-labs-wordpress' ),
								'variant' => 'link',
								'href'    => admin_url( 'nav-menus.php' ),
							)
						),
					)
				)
				. '</div>',
		)
	);
}

/**
 * Theme > Header.
 *
 * @return void
 */
function blueworx_render_header_page() {
	$design  = blueworx_design_settings();
	$frame   = blueworx_frame_settings();
	$choices = blueworx_design_choices();

	blueworx_frame_open_screen( 'header', __( 'Header', 'blueworx-labs-wordpress' ), __( 'The bar at the top of every public page: its layout, its menu and its button. The logo and colours come from the Design System.', 'blueworx-labs-wordpress' ) );

	$html = blueworx_ds_card(
		array(
			'title' => __( 'Layout', 'blueworx-labs-wordpress' ),
			'body'  => '<div class="bw-fields">'
				. blueworx_ds_field(
					array(
						'label'   => __( 'Layout', 'blueworx-labs-wordpress' ),
						'for'     => 'blueworx_frame_header',
						'control' => blueworx_frame_select( 'header', wp_list_pluck( $choices['header'], 'label' ), $design['header'] ),
						'help'    => __( 'Standard: logo, menu in the middle, buttons on the right. Bold: logo on the left, the menu in capitals on the right, drop-downs that show each page\'s description.', 'blueworx-labs-wordpress' ),
					)
				)
				. blueworx_ds_field(
					array(
						'label'   => __( 'Over the top photo', 'blueworx-labs-wordpress' ),
						'for'     => 'blueworx_frame_header_photo',
						'control' => blueworx_frame_select( 'header_photo', wp_list_pluck( $choices['header_photo'], 'label' ), $design['header_photo'] ),
						'help'    => __( 'Bold layout only. The header turns see-through with light text, and uses the logo for dark backgrounds. The page must open with a full-width photo.', 'blueworx-labs-wordpress' ),
					)
				)
				. '</div>',
		)
	);

	$html .= blueworx_frame_menu_card( 'primary', __( 'Drop-downs come from items placed under another item. In the bold layout each one shows its Description, which you can switch on under Screen Options on the Menus screen.', 'blueworx-labs-wordpress' ) );

	$html .= blueworx_ds_card(
		array(
			'title' => __( 'Button', 'blueworx-labs-wordpress' ),
			'note'  => __( 'One button at the right of the header, such as Book now. Leave either box empty for none.', 'blueworx-labs-wordpress' ),
			'body'  => '<div class="bw-fields">'
				. blueworx_ds_field(
					array(
						'label'   => __( 'Button text', 'blueworx-labs-wordpress' ),
						'for'     => 'blueworx_frame_button_label',
						'control' => blueworx_ds_input(
							array(
								'name'  => 'blueworx_frame[button_label]',
								'id'    => 'blueworx_frame_button_label',
								'value' => $frame['button_label'],
							)
						),
					)
				)
				. blueworx_ds_field(
					array(
						'label'   => __( 'Button link', 'blueworx-labs-wordpress' ),
						'for'     => 'blueworx_frame_button_url',
						'control' => blueworx_ds_input(
							array(
								'name'  => 'blueworx_frame[button_url]',
								'id'    => 'blueworx_frame_button_url',
								'value' => $frame['button_url'],
								'attrs' => array( 'placeholder' => 'https://' ),
							)
						),
						'help'    => __( 'A full web address, or a page on this site starting with /.', 'blueworx-labs-wordpress' ),
					)
				)
				. '</div>',
		)
	);

	echo wp_kses( $html, blueworx_ds_allowed_html() );

	blueworx_frame_close_screen();
}

/**
 * Theme > Footer.
 *
 * @return void
 */
function blueworx_render_footer_page() {
	$design  = blueworx_design_settings();
	$frame   = blueworx_frame_settings();
	$choices = blueworx_design_choices();

	blueworx_frame_open_screen( 'footer', __( 'Footer', 'blueworx-labs-wordpress' ), __( 'The band at the foot of every public page. The logo, colours and social links come from the Design System.', 'blueworx-labs-wordpress' ) );

	$html = blueworx_ds_card(
		array(
			'title' => __( 'Layout', 'blueworx-labs-wordpress' ),
			'body'  => '<div class="bw-fields">'
				. blueworx_ds_field(
					array(
						'label'   => __( 'Layout', 'blueworx-labs-wordpress' ),
						'for'     => 'blueworx_frame_footer',
						'control' => blueworx_frame_select( 'footer', wp_list_pluck( $choices['footer'], 'label' ), $design['footer'] ),
						'help'    => __( 'Standard: the site name, a menu and the social links. Big logo: the logo for dark backgrounds, large on a dark band, with the copyright under it.', 'blueworx-labs-wordpress' ),
					)
				)
				. '</div>',
		)
	);

	$html .= blueworx_frame_menu_card( 'footer', __( 'Shown in the standard layout. The big logo layout has no menu.', 'blueworx-labs-wordpress' ) );

	$html .= blueworx_ds_card(
		array(
			'title' => __( 'Credit', 'blueworx-labs-wordpress' ),
			'body'  => '<div class="bw-fields">'
				. blueworx_ds_field(
					array(
						'label'   => __( 'Credit', 'blueworx-labs-wordpress' ),
						'control' => blueworx_ds_checkbox(
							array(
								'name'    => 'blueworx_frame[credit]',
								'label'   => __( 'Show "Website by BlueWorx"', 'blueworx-labs-wordpress' ),
								'checked' => $frame['credit'],
								'help'    => __( 'In the big logo layout, beside the copyright.', 'blueworx-labs-wordpress' ),
							)
						),
					)
				)
				. '</div>',
		)
	);

	echo wp_kses( $html, blueworx_ds_allowed_html() );

	blueworx_frame_close_screen();
}
