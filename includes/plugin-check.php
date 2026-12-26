<?php
/**
 * Plugin check: flags installed plugins that are not on the BlueWorx approved list.
 *
 * The list lives in the foundation repo (approved-plugins.json) so it is edited
 * in one place, and each site fetches it once a day. An unapproved plugin is
 * only reported: nothing is deactivated, removed or blocked, because it is
 * something for a person to look at, not something to break a site over.
 *
 * Two things do act. Approved plugins the site lacks can be ticked and
 * installed from the screen, and Hello Dolly, WordPress's sample plugin, is
 * removed while it is switched off everywhere.
 *
 * Clubhouse V1 is deliberately absent from the list, so a V1 install on a site
 * running this theme is flagged and never ends up there by mistake.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the approved list is fetched from.
 *
 * The v1 tag rather than main, so the list a site reads only changes when the
 * foundation moves the tag. A test can point it elsewhere with the filter.
 *
 * @return string
 */
function blueworx_plugin_check_url() {
	return (string) apply_filters( 'blueworx_approved_plugins_url', 'https://raw.githubusercontent.com/blueworx-io/bluegroup_core_foundation/v1/approved-plugins.json' );
}

/**
 * The slug of an installed plugin: its folder, or for a single-file plugin its
 * file name without .php.
 *
 * @param string $file Key from get_plugins(), e.g. "surecart/surecart.php".
 * @return string
 */
function blueworx_plugin_check_slug( $file ) {
	$file = (string) $file;

	if ( false !== strpos( $file, '/' ) ) {
		return substr( $file, 0, strpos( $file, '/' ) );
	}

	return preg_replace( '/\.php$/', '', $file );
}

/**
 * Reads the list file's text into slug => entry, or null when it is not a list.
 *
 * @param string $body Response body.
 * @return array|null
 */
function blueworx_plugin_check_parse( $body ) {
	$data = json_decode( (string) $body, true );

	if ( ! is_array( $data ) || ! isset( $data['plugins'] ) || ! is_array( $data['plugins'] ) ) {
		return null;
	}

	$plugins = array();

	foreach ( $data['plugins'] as $slug => $entry ) {
		$plugins[ (string) $slug ] = is_array( $entry ) ? $entry : array();
	}

	return $plugins;
}

/**
 * Reads the list's rules beyond its named plugins: slug prefixes that approve a
 * whole family (every plugin of ours starts with blueworx-), and plugins that
 * stay unapproved whatever a prefix says (Clubhouse V1).
 *
 * @param string $body Response body.
 * @return array {
 *     @type string[] $prefixes Approving prefixes.
 *     @type string[] $blocked  Slugs that are never approved.
 * }
 */
function blueworx_plugin_check_parse_rules( $body ) {
	$data  = json_decode( (string) $body, true );
	$rules = array(
		'prefixes' => array(),
		'blocked'  => array(),
	);

	if ( ! is_array( $data ) ) {
		return $rules;
	}

	foreach ( array(
		'approved_prefixes' => 'prefixes',
		'not_approved'      => 'blocked',
	) as $key => $into ) {
		if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
			$rules[ $into ] = array_values( array_filter( array_map( 'strval', array_keys( $data[ $key ] ) ) ) );
		}
	}

	return $rules;
}

/**
 * Whether a plugin is approved: named on the list, or matching an approving
 * prefix, and never when the list names it as not approved.
 *
 * @param string $slug     Plugin slug.
 * @param array  $approved Approved list keyed by slug.
 * @param array  $rules    From blueworx_plugin_check_parse_rules().
 * @return bool
 */
function blueworx_plugin_check_is_approved( $slug, $approved, $rules = array() ) {
	$slug = (string) $slug;

	if ( ! empty( $rules['blocked'] ) && in_array( $slug, (array) $rules['blocked'], true ) ) {
		return false;
	}

	if ( isset( $approved[ $slug ] ) ) {
		return true;
	}

	foreach ( isset( $rules['prefixes'] ) ? (array) $rules['prefixes'] : array() as $prefix ) {
		if ( '' !== $prefix && 0 === strpos( $slug, $prefix ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The installed plugins that are not approved, active or not.
 *
 * @param array $installed As get_plugins() returns it, keyed by "folder/file.php".
 * @param array $approved  Approved list keyed by slug.
 * @param array $rules     From blueworx_plugin_check_parse_rules().
 * @return array The flagged entries of $installed, same keys.
 */
function blueworx_plugin_check_flagged( $installed, $approved, $rules = array() ) {
	$flagged = array();

	foreach ( (array) $installed as $file => $data ) {
		if ( ! blueworx_plugin_check_is_approved( blueworx_plugin_check_slug( $file ), $approved, $rules ) ) {
			$flagged[ $file ] = $data;
		}
	}

	return $flagged;
}

/**
 * The approved plugins that are not installed, so the screen can offer them.
 *
 * @param array $installed As get_plugins() returns it.
 * @param array $approved  Approved list keyed by slug.
 * @return array Slug => entry, the approved list's own order.
 */
function blueworx_plugin_check_missing( $installed, $approved ) {
	$have = array();

	foreach ( array_keys( (array) $installed ) as $file ) {
		$have[ blueworx_plugin_check_slug( $file ) ] = true;
	}

	return array_diff_key( (array) $approved, $have );
}

/**
 * Whether a list entry can be installed from this screen. Only plugins the list
 * marks as coming from wordpress.org: a paid plugin, or one of ours, comes from
 * somewhere a site cannot fetch on its own.
 *
 * @param array $entry One entry of the approved list.
 * @return bool
 */
function blueworx_plugin_check_installable( $entry ) {
	return is_array( $entry ) && isset( $entry['install'] ) && 'wordpress.org' === $entry['install'];
}

/**
 * Narrows what was ticked to plugins that are missing and installable, so a
 * forged request can never install anything that is not on the list.
 *
 * @param mixed $requested Ticked slugs, as posted.
 * @param array $missing   From blueworx_plugin_check_missing().
 * @return string[]
 */
function blueworx_plugin_check_install_request( $requested, $missing ) {
	if ( ! is_array( $requested ) ) {
		return array();
	}

	$slugs = array();

	foreach ( $requested as $slug ) {
		$slug = (string) $slug;

		if ( isset( $missing[ $slug ] ) && blueworx_plugin_check_installable( $missing[ $slug ] ) ) {
			$slugs[] = $slug;
		}
	}

	return array_values( array_unique( $slugs ) );
}

/**
 * Where a plugin's zip is downloaded from. A test can point it at a local file.
 *
 * @param string $slug Plugin slug.
 * @return string
 */
function blueworx_plugin_check_package( $slug ) {
	return (string) apply_filters( 'blueworx_plugin_check_package', 'https://downloads.wordpress.org/plugin/' . rawurlencode( $slug ) . '.latest-stable.zip', $slug );
}

/**
 * The Hello Dolly files to remove: WordPress's bundled copy and the
 * wordpress.org one, unless it is switched on somewhere.
 *
 * @param array    $installed As get_plugins() returns it.
 * @param string[] $active    Plugin files switched on anywhere on the install.
 * @return string[]
 */
function blueworx_plugin_check_hello_files( $installed, $active ) {
	$remove = array();

	foreach ( array( 'hello.php', 'hello-dolly/hello.php' ) as $file ) {
		if ( isset( $installed[ $file ] ) && ! in_array( $file, (array) $active, true ) ) {
			$remove[] = $file;
		}
	}

	return $remove;
}

/**
 * Fetches the list from GitHub.
 *
 * @return array|null {
 *     @type array $plugins Slug => entry.
 *     @type array $rules   From blueworx_plugin_check_parse_rules().
 * } Or null when it could not be fetched.
 */
function blueworx_plugin_check_fetch() {
	$url = blueworx_plugin_check_url();

	if ( '' === $url ) {
		return null;
	}

	$response = wp_remote_get( $url, array( 'timeout' => 5 ) );

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}

	$body    = wp_remote_retrieve_body( $response );
	$plugins = blueworx_plugin_check_parse( $body );

	return null === $plugins ? null : array(
		'plugins' => $plugins,
		'rules'   => blueworx_plugin_check_parse_rules( $body ),
	);
}

/**
 * The approved list, fetched at most once a day.
 *
 * A failed fetch keeps the last good list (stored in an option) and is not
 * retried for an hour, so a GitHub outage does not slow every admin page.
 *
 * @param bool $force Fetch now, ignoring the cache.
 * @return array {
 *     @type array|null $plugins Slug => entry, or null when no list is known.
 *     @type array      $rules   Prefixes and never-approved slugs.
 *     @type int        $fetched When the list was last fetched, 0 if never.
 * }
 */
function blueworx_plugin_check_list( $force = false ) {
	$cached = $force ? false : get_transient( 'blueworx_approved_plugins_cache' );

	if ( ! is_array( $cached ) ) {
		$fresh = blueworx_plugin_check_fetch();

		if ( null !== $fresh ) {
			$cached = array(
				'plugins' => $fresh['plugins'],
				'rules'   => $fresh['rules'],
				'fetched' => time(),
			);
			update_option( 'blueworx_approved_plugins_last_good', $cached, false );
			set_transient( 'blueworx_approved_plugins_cache', $cached, DAY_IN_SECONDS );
		} else {
			$last   = get_option( 'blueworx_approved_plugins_last_good', array() );
			$cached = array(
				'plugins' => isset( $last['plugins'] ) && is_array( $last['plugins'] ) ? $last['plugins'] : null,
				'rules'   => isset( $last['rules'] ) && is_array( $last['rules'] ) ? $last['rules'] : array(),
				'fetched' => isset( $last['fetched'] ) ? (int) $last['fetched'] : 0,
			);
			set_transient( 'blueworx_approved_plugins_cache', $cached, HOUR_IN_SECONDS );
		}
	}

	// SureRank, SureForms Pro and Forge are always on it. Added here, before the filter,
	// so a list supplied through the filter is taken exactly as given.
	$cached['plugins'] = blueworx_plugin_check_with_baseline( $cached['plugins'] );
	// Lets a test, or a site with a reason, supply its own list. Null in means
	// no list is known; an array out means there is one.
	$cached['plugins'] = apply_filters( 'blueworx_approved_plugins', $cached['plugins'] );
	// A list cached by an older version of the theme has no rules.
	$cached['rules'] = apply_filters( 'blueworx_approved_plugin_rules', isset( $cached['rules'] ) && is_array( $cached['rules'] ) ? $cached['rules'] : array() );

	return $cached;
}

/**
 * Plugins the check always knows about, whatever the fetched list says.
 *
 * SureRank is the SEO standard for every page and is free on wordpress.org, so
 * it can be installed from the screen. SureForms Pro is paid: it is approved
 * and listed, but a site installs it by hand, its licence being handled
 * elsewhere. Forge, our project tracker, and its client plugin are ours and
 * installed by hand too; naming them means they are offered here rather than
 * only passed by the blueworx- prefix. The fetched list wins on name and note;
 * this only fills in what it leaves out, such as how to install.
 *
 * @return array Slug => entry.
 */
function blueworx_plugin_check_baseline() {
	return array(
		'surerank'              => array(
			'name'    => 'SureRank',
			'note'    => 'SEO. The standard for every page.',
			'install' => 'wordpress.org',
		),
		'sureforms-pro'         => array(
			'name' => 'SureForms Pro',
			'note' => 'Forms Builder. Paid: install it by hand and add its licence.',
		),
		'blueworx-forge'        => array(
			'name' => 'Forge',
			'note' => 'Our project tracker. Install it by hand.',
		),
		'blueworx-forge-client' => array(
			'name' => 'Forge Client',
			'note' => 'Connects a client site to Forge. Install it by hand.',
		),
	);
}

/**
 * The approved list with the baseline filled in.
 *
 * @param array|null $plugins Slug => entry as fetched, or null when no list is known.
 * @return array|null Null stays null, so a site that cannot reach the list is not told every plugin is unapproved.
 */
function blueworx_plugin_check_with_baseline( $plugins ) {
	if ( ! is_array( $plugins ) ) {
		return null;
	}

	foreach ( blueworx_plugin_check_baseline() as $slug => $entry ) {
		$plugins[ $slug ] = array_merge( $entry, isset( $plugins[ $slug ] ) && is_array( $plugins[ $slug ] ) ? $plugins[ $slug ] : array() );
	}

	return $plugins;
}

/**
 * Every installed plugin, with whether it is flagged. Null when no list is known,
 * so a site that cannot reach GitHub is not told every plugin is unapproved.
 *
 * @param bool $force Fetch the list now.
 * @return array|null {
 *     @type array $installed get_plugins().
 *     @type array $flagged   Subset of installed.
 *     @type array $missing   Approved but not installed, slug => entry.
 *     @type int   $fetched   When the list was last fetched.
 * }
 */
function blueworx_plugin_check_result( $force = false ) {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$list      = blueworx_plugin_check_list( $force );
	$installed = get_plugins();

	if ( ! is_array( $list['plugins'] ) ) {
		return array(
			'installed' => $installed,
			'flagged'   => null,
			'missing'   => array(),
			'fetched'   => $list['fetched'],
		);
	}

	return array(
		'installed' => $installed,
		'flagged'   => blueworx_plugin_check_flagged( $installed, $list['plugins'], $list['rules'] ),
		'missing'   => blueworx_plugin_check_missing( $installed, $list['plugins'] ),
		'fetched'   => $list['fetched'],
	);
}

/**
 * The notice markup. Pure, so it can be checked without WordPress.
 *
 * @param int    $count Number of flagged plugins.
 * @param string $url   The Plugin check screen.
 * @return string
 */
function blueworx_plugin_check_notice_html( $count, $url ) {
	if ( $count < 1 ) {
		return '';
	}

	$title = sprintf(
		/* translators: %d: number of plugins. */
		_n( '%d plugin not on the BlueWorx approved list', '%d plugins not on the BlueWorx approved list', $count, 'blueworx-labs-wordpress' ),
		$count
	);

	// .notice keeps core's placement; .bw-admin inside it is what the design
	// system styles, the same pairing the store notice uses.
	return sprintf(
		'<div class="notice blueworx-plugin-check-notice"><div class="bw-admin">%s</div></div>',
		blueworx_ds_notice(
			array(
				'tone'    => 'warning',
				'title'   => $title,
				'actions' => blueworx_ds_button(
					array(
						'label'   => __( 'Open Plugin check', 'blueworx-labs-wordpress' ),
						'variant' => 'primary',
						'href'    => $url,
					)
				),
			)
		)
	);
}

/**
 * Prints the notice on every admin screen except the check itself.
 *
 * @return void
 */
function blueworx_plugin_check_render_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which screen this is.
	if ( isset( $_GET['page'] ) && 'blueworx-plugin-check' === $_GET['page'] ) {
		return;
	}

	$result = blueworx_plugin_check_result();

	if ( empty( $result['flagged'] ) ) {
		return;
	}

	echo wp_kses(
		blueworx_plugin_check_notice_html( count( $result['flagged'] ), admin_url( 'admin.php?page=blueworx-plugin-check' ) ),
		blueworx_ds_allowed_html()
	);
}
add_action( 'admin_notices', 'blueworx_plugin_check_render_notice' );

/**
 * Fetches the list again when "Check again" is pressed.
 *
 * @return void
 */
function blueworx_plugin_check_handle_refresh() {
	blueworx_require_post_request();

	if ( ! current_user_can( blueworx_staff_capability() ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'blueworx-labs-wordpress' ) );
	}

	check_admin_referer( 'blueworx_plugin_check_refresh' );

	blueworx_plugin_check_list( true );

	wp_safe_redirect( admin_url( 'admin.php?page=blueworx-plugin-check&checked=1' ) );
	exit;
}
add_action( 'admin_post_blueworx_plugin_check_refresh', 'blueworx_plugin_check_handle_refresh' );

/**
 * Installs and switches on the ticked approved plugins when "Install selected"
 * is pressed.
 *
 * Only plugins on the list, missing from the site and marked as coming from
 * wordpress.org can be installed, whatever the request says. Each one is
 * switched on for this site only, never across a network.
 *
 * @return void
 */
function blueworx_plugin_check_handle_install() {
	blueworx_require_post_request();

	if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'blueworx-labs-wordpress' ) );
	}

	check_admin_referer( 'blueworx_plugin_check_install', '_bw_install_nonce' );

	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$list    = blueworx_plugin_check_list();
	$missing = is_array( $list['plugins'] ) ? blueworx_plugin_check_missing( get_plugins(), $list['plugins'] ) : array();
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Narrowed to slugs on the list by blueworx_plugin_check_install_request().
	$requested = isset( $_POST['bw_install'] ) ? wp_unslash( $_POST['bw_install'] ) : null;
	$slugs     = blueworx_plugin_check_install_request( $requested, $missing );

	$installed = array();
	$failed    = array();

	foreach ( $slugs as $slug ) {
		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( blueworx_plugin_check_package( $slug ) );
		$file     = true === $result ? $upgrader->plugin_info() : false;

		if ( ! $file || is_wp_error( activate_plugin( $file ) ) ) {
			$failed[] = $slug;
			continue;
		}

		$installed[] = $slug;
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'      => 'blueworx-plugin-check',
				'installed' => implode( ',', $installed ),
				'failed'    => implode( ',', $failed ),
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}
add_action( 'admin_post_blueworx_plugin_check_install', 'blueworx_plugin_check_handle_install' );

/**
 * Removes Hello Dolly, the sample plugin WordPress installs on every new site,
 * unless it is switched on somewhere. WordPress updates do not put it back once
 * it is gone. Looks once a day, on an admin screen, for someone who could have
 * deleted it by hand.
 *
 * @return void
 */
function blueworx_plugin_check_remove_hello_dolly() {
	if ( wp_doing_ajax() || ! current_user_can( 'delete_plugins' ) || get_site_transient( 'blueworx_hello_dolly_checked' ) ) {
		return;
	}

	set_site_transient( 'blueworx_hello_dolly_checked', 1, DAY_IN_SECONDS );

	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';

	$active = (array) get_option( 'active_plugins', array() );

	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );

		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			$active = array_merge( $active, (array) get_blog_option( $site_id, 'active_plugins', array() ) );
		}
	}

	$remove = blueworx_plugin_check_hello_files( get_plugins(), $active );

	// Only where files can be written directly: otherwise WordPress would ask
	// for FTP details in the middle of whatever screen was being opened.
	if ( $remove && 'direct' === get_filesystem_method() ) {
		delete_plugins( $remove );
	}
}
add_action( 'admin_init', 'blueworx_plugin_check_remove_hello_dolly' );

/**
 * The names of the plugins in a comma list of slugs, as the install handler
 * sends them back, taken from the approved list.
 *
 * @param string $slugs Comma-separated slugs.
 * @return string Names joined with commas, or '' when there are none.
 */
function blueworx_plugin_check_names( $slugs ) {
	$list  = blueworx_plugin_check_list();
	$names = array();

	foreach ( array_filter( explode( ',', (string) $slugs ) ) as $slug ) {
		$names[] = isset( $list['plugins'][ $slug ]['name'] ) ? (string) $list['plugins'][ $slug ]['name'] : $slug;
	}

	return implode( ', ', $names );
}

/**
 * What happened after "Install selected" was pressed.
 *
 * @return string HTML.
 */
function blueworx_plugin_check_install_notices() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads what the install handler reported back.
	if ( ! isset( $_GET['installed'], $_GET['failed'] ) ) {
		return '';
	}

	$installed = blueworx_plugin_check_names( sanitize_text_field( wp_unslash( $_GET['installed'] ) ) );
	$failed    = blueworx_plugin_check_names( sanitize_text_field( wp_unslash( $_GET['failed'] ) ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$html = '';

	if ( '' !== $installed ) {
		$html .= blueworx_ds_notice(
			array(
				'tone' => 'success',
				/* translators: %s: plugin names. */
				'text' => sprintf( __( 'Installed and switched on: %s.', 'blueworx-labs-wordpress' ), $installed ),
			)
		);
	}

	if ( '' !== $failed ) {
		$html .= blueworx_ds_notice(
			array(
				'tone'  => 'danger',
				/* translators: %s: plugin names. */
				'title' => sprintf( __( 'Could not install: %s', 'blueworx-labs-wordpress' ), $failed ),
				'text'  => __( 'Try again, or install it from Plugins > Add New.', 'blueworx-labs-wordpress' ),
			)
		);
	}

	if ( '' === $installed && '' === $failed ) {
		$html .= blueworx_ds_notice(
			array(
				'tone' => 'info',
				'text' => __( 'Nothing was ticked, so nothing was installed.', 'blueworx-labs-wordpress' ),
			)
		);
	}

	return $html;
}

/**
 * The card listing approved plugins this site does not have, with a tick box
 * for each one the screen can install.
 *
 * @param array $missing Slug => entry, from blueworx_plugin_check_missing().
 * @return string HTML.
 */
function blueworx_plugin_check_missing_card( $missing ) {
	$can_install = current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' );
	$any         = false;
	$rows        = '';

	foreach ( $missing as $slug => $entry ) {
		$name = isset( $entry['name'] ) ? (string) $entry['name'] : (string) $slug;
		$note = isset( $entry['note'] ) ? (string) $entry['note'] : '';

		if ( $can_install && blueworx_plugin_check_installable( $entry ) ) {
			$any     = true;
			$control = blueworx_ds_checkbox(
				array(
					'name'  => 'bw_install[]',
					'label' => $name,
					'value' => $slug,
					'help'  => $note,
				)
			);
			$how     = blueworx_ds_badge( __( 'wordpress.org', 'blueworx-labs-wordpress' ), 'neutral' );
		} else {
			$control = '<span class="bw-table__primary">' . esc_html( $name ) . '</span>' . ( '' !== $note ? '<span class="bw-table__sub">' . esc_html( $note ) . '</span>' : '' );
			$how     = blueworx_ds_badge( __( 'Install by hand', 'blueworx-labs-wordpress' ), 'neutral' );
		}

		$rows .= sprintf(
			'<tr data-testid="missing-row" data-slug="%1$s"><td>%2$s</td><td>%3$s</td></tr>',
			esc_attr( $slug ),
			$control,
			$how
		);
	}

	$table = sprintf(
		'<div class="bw-tablescroll"><table class="bw-table"><thead><tr><th scope="col">%1$s</th><th scope="col">%2$s</th></tr></thead><tbody>%3$s</tbody></table></div>',
		esc_html__( 'Plugin', 'blueworx-labs-wordpress' ),
		esc_html__( 'Installs from', 'blueworx-labs-wordpress' ),
		$rows
	);

	$footer = '';

	if ( $any ) {
		$footer = blueworx_ds_button(
			array(
				'label' => __( 'Install selected', 'blueworx-labs-wordpress' ),
				'icon'  => 'download',
				'type'  => 'submit',
				'attrs' => array(
					'name'  => 'action',
					'value' => 'blueworx_plugin_check_install',
				),
			)
		);
	}

	if ( $can_install ) {
		$note = __( 'Tick the ones this site needs. Each is installed and switched on for this site only. Paid plugins and our own have to be installed by hand.', 'blueworx-labs-wordpress' );
	} else {
		$note = __( 'Only an administrator who can install plugins can add these.', 'blueworx-labs-wordpress' );
	}

	return blueworx_ds_card(
		array(
			'title'  => __( 'Approved but not installed', 'blueworx-labs-wordpress' ),
			'note'   => $note,
			'body'   => $table,
			'footer' => $footer,
			'attrs'  => array( 'data-testid' => 'plugin-check-missing' ),
		)
	);
}

/**
 * Renders the Plugin check screen.
 *
 * @return void
 */
function blueworx_render_plugin_check_page() {
	$result  = blueworx_plugin_check_result();
	$flagged = $result['flagged'];
	$active  = (array) get_option( 'active_plugins', array() );

	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	// One form for the screen, so each button names its own action: "Check
	// again" in the save bar and "Install selected" on the missing card.
	$form = sprintf(
		'<form method="post" action="%1$s">%2$s%3$s',
		esc_url( admin_url( 'admin-post.php' ) ),
		wp_nonce_field( 'blueworx_plugin_check_refresh', '_wpnonce', true, false ),
		wp_nonce_field( 'blueworx_plugin_check_install', '_bw_install_nonce', false, false )
	);

	if ( null === $flagged ) {
		$badge = blueworx_ds_badge( __( 'No list', 'blueworx-labs-wordpress' ), 'neutral', true );
	} elseif ( $flagged ) {
		$badge = blueworx_ds_badge( __( 'Needs a look', 'blueworx-labs-wordpress' ), 'warning', true );
	} else {
		$badge = blueworx_ds_badge( __( 'All clear', 'blueworx-labs-wordpress' ), 'success', true );
	}

	blueworx_open_admin_page(
		array(
			'title'   => __( 'Plugin check', 'blueworx-labs-wordpress' ),
			'lede'    => __( 'Compares the plugins installed on this site with the BlueWorx approved list, and installs the approved ones you tick. Nothing is ever deactivated from here.', 'blueworx-labs-wordpress' ),
			'actions' => $badge,
			'form'    => $form,
		)
	);

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether to say the list was just refreshed.
	if ( isset( $_GET['checked'] ) ) {
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone' => 'success',
					'text' => __( 'Checked again.', 'blueworx-labs-wordpress' ),
				)
			),
			blueworx_ds_allowed_html()
		);
	}

	echo wp_kses( blueworx_plugin_check_install_notices(), blueworx_ds_allowed_html() );

	if ( null === $flagged ) {
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone'  => 'info',
					'title' => __( 'The approved list could not be fetched', 'blueworx-labs-wordpress' ),
					'text'  => __( 'No plugins are flagged until a list has been fetched. Try again in a moment.', 'blueworx-labs-wordpress' ),
				)
			),
			blueworx_ds_allowed_html()
		);
	} elseif ( ! $flagged ) {
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone' => 'success',
					'text' => __( 'All clear. Every installed plugin is on the approved list.', 'blueworx-labs-wordpress' ),
				)
			),
			blueworx_ds_allowed_html()
		);
	} else {
		echo wp_kses(
			blueworx_ds_notice(
				array(
					'tone'  => 'warning',
					'title' => sprintf(
						/* translators: %d: number of plugins. */
						_n( '%d plugin is not on the approved list', '%d plugins are not on the approved list', count( $flagged ), 'blueworx-labs-wordpress' ),
						count( $flagged )
					),
					'text'  => __( 'Nothing has been changed. Check whether each one is needed, and ask for it to be added to the list if so.', 'blueworx-labs-wordpress' ),
				)
			),
			blueworx_ds_allowed_html()
		);
	}

	$rows = '';

	foreach ( $result['installed'] as $file => $data ) {
		$is_active  = in_array( $file, $active, true );
		$is_flagged = is_array( $flagged ) && isset( $flagged[ $file ] );

		if ( null === $flagged ) {
			$status = blueworx_ds_badge( __( 'Unknown', 'blueworx-labs-wordpress' ), 'neutral' );
		} elseif ( $is_flagged ) {
			$status = blueworx_ds_badge( __( 'Not approved', 'blueworx-labs-wordpress' ), 'warning' );
		} else {
			$status = blueworx_ds_badge( __( 'Approved', 'blueworx-labs-wordpress' ), 'success' );
		}

		$rows .= sprintf(
			'<tr data-testid="plugin-row" data-slug="%1$s"><td class="bw-table__primary">%2$s<span class="bw-table__sub">%1$s</span></td><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
			esc_attr( blueworx_plugin_check_slug( $file ) ),
			esc_html( $data['Name'] ),
			esc_html( $data['Version'] ),
			esc_html( $is_active ? __( 'Active', 'blueworx-labs-wordpress' ) : __( 'Inactive', 'blueworx-labs-wordpress' ) ),
			$status
		);
	}

	if ( '' === $rows ) {
		$rows = '<tr><td colspan="4">' . esc_html__( 'No plugins are installed.', 'blueworx-labs-wordpress' ) . '</td></tr>';
	}

	$table = sprintf(
		'<div class="bw-tablescroll"><table class="bw-table"><thead><tr><th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th></tr></thead><tbody>%5$s</tbody></table></div>',
		esc_html__( 'Plugin', 'blueworx-labs-wordpress' ),
		esc_html__( 'Version', 'blueworx-labs-wordpress' ),
		esc_html__( 'Status', 'blueworx-labs-wordpress' ),
		esc_html__( 'Approved list', 'blueworx-labs-wordpress' ),
		$rows
	);

	echo wp_kses(
		blueworx_ds_card(
			array(
				'title' => __( 'Installed plugins', 'blueworx-labs-wordpress' ),
				'body'  => $table,
			)
		),
		blueworx_ds_allowed_html()
	);

	if ( ! empty( $result['missing'] ) ) {
		echo wp_kses( blueworx_plugin_check_missing_card( $result['missing'] ), blueworx_ds_allowed_html() );
	}

	if ( $result['fetched'] ) {
		$fetched = sprintf(
			/* translators: %s: date and time. */
			__( 'List last fetched %s.', 'blueworx-labs-wordpress' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $result['fetched'] )
		);
	} else {
		$fetched = __( 'The list has not been fetched yet.', 'blueworx-labs-wordpress' );
	}

	$bar = '<div class="bw-savebar"><span class="bw-savebar__hint" data-testid="plugin-check-fetched">'
		. esc_html( $fetched )
		. '</span>'
		. blueworx_ds_button(
			array(
				'label'   => __( 'Check again', 'blueworx-labs-wordpress' ),
				'variant' => 'primary',
				'icon'    => 'refresh-cw',
				'type'    => 'submit',
				'attrs'   => array(
					'name'  => 'action',
					'value' => 'blueworx_plugin_check_refresh',
				),
			)
		)
		. '</div></form>';

	blueworx_close_admin_page( $bar );
}
