<?php
/**
 * Keeps private and thank-you pages out of Google on every site.
 *
 * A checkout, a cart, a customer's account, an order confirmation, a thank-you
 * page and the saved items page are no use in search results, and some show
 * what one customer bought. Every page of that kind gets a "noindex" robots
 * tag and is left out of the sitemap, with nothing to set up page by page:
 *
 * - SureCart's own page settings name the checkout, cart, dashboard (the
 *   customer's account) and order confirmation pages, and anything below the
 *   dashboard counts with it.
 * - A page called "saved-items" is hidden the same way.
 * - Any page can also be marked in the editor's sidebar: "Hide from Google",
 *   or "Thank-you page", which hides it too.
 *
 * It works with SureRank rather than around it. The tag goes through SureRank's
 * own robots list, so a page SureRank already marks noindex is left as it is
 * and no second tag is written, and the pages are kept out of SureRank's sitemap
 * through the filter SureRank gives for it. Core WordPress's own robots tag and
 * sitemap get the same treatment, for a site without SureRank.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The meta key a page's choice is kept in. Empty means the page is shown.
 */
const BLUEWORX_SEARCH_VISIBILITY_META = '_blueworx_search_visibility';

/**
 * Which set of rules the sitemap was last built under. Raised when what is left out changes, so a
 * site that already has a sitemap is told to rebuild it once even when its store pages are the same.
 */
const BLUEWORX_SEARCH_RULES_VERSION = '3';

/**
 * The choices a page can be marked with, besides the default of being shown.
 *
 * @return string[]
 */
function blueworx_search_visibility_choices() {
	return array( 'hide', 'thank-you' );
}

/**
 * Tidies a saved choice: one of the known values, or empty.
 *
 * @param mixed $value What was sent.
 * @return string
 */
function blueworx_search_visibility_clean( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';

	return in_array( $value, blueworx_search_visibility_choices(), true ) ? $value : '';
}

/**
 * The post types that can be marked: every public one but attachments.
 *
 * @return string[]
 */
function blueworx_search_visibility_post_types() {
	$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );

	/**
	 * The post types that get the "Hide from Google" choice.
	 *
	 * @param string[] $types Post type names. Every public type but attachments by default.
	 */
	return array_values( array_unique( array_filter( array_map( 'strval', (array) apply_filters( 'blueworx_search_visibility_post_types', $types ) ) ) ) );
}

/**
 * SureCart's own settings for the pages that are always private, with what to call each.
 *
 * @return array Page setting key => plain name.
 */
function blueworx_search_system_page_labels() {
	return array(
		'checkout'           => __( 'the checkout page', 'blueworx-labs-wordpress' ),
		'cart'               => __( 'the cart page', 'blueworx-labs-wordpress' ),
		'dashboard'          => __( 'the customer account page', 'blueworx-labs-wordpress' ),
		'order-confirmation' => __( 'the order confirmation page', 'blueworx-labs-wordpress' ),
		'saved_items'        => __( 'the saved items page', 'blueworx-labs-wordpress' ),
	);
}

/**
 * The customer account page SureCart is set up with, or 0. Only what sits below it is hidden with it.
 *
 * @return int
 */
function blueworx_search_account_page_id() {
	return max( 0, (int) get_option( 'surecart_dashboard_page_id', 0 ) );
}

/**
 * Slugs of pages that are hidden whatever the site calls them.
 *
 * @return string[]
 */
function blueworx_search_system_slugs() {
	/**
	 * Page slugs that are always hidden from Google.
	 *
	 * @param string[] $slugs Top-level page slugs. The saved items page by default, for a site
	 *                        where SureCart's own setting for it is not set.
	 */
	return array_values( array_filter( array_map( 'sanitize_title', (array) apply_filters( 'blueworx_search_system_slugs', array( 'saved-items' ) ) ) ) );
}

/**
 * The pages the theme hides by itself, and why. Pages only; no query for the marked ones.
 *
 * @return array Page ID => plain reason.
 */
function blueworx_search_system_pages() {
	$pages = array();

	foreach ( blueworx_search_system_page_labels() as $key => $label ) {
		$id = (int) get_option( 'surecart_' . $key . '_page_id', 0 );

		// The saved items setting could name anything, so it counts only when it names a page.
		if ( $id > 0 && ( 'saved_items' !== $key || 'page' === get_post_type( $id ) ) ) {
			$pages[ $id ] = $label;
		}
	}

	// The saved items address is only a fallback, for a site where SureCart's own setting
	// names no page that exists. When it does, a page that merely has that address is not it.
	$saved = (int) get_option( 'surecart_saved_items_page_id', 0 );
	$slugs = blueworx_search_system_slugs();

	if ( $saved > 0 && 'page' === get_post_type( $saved ) ) {
		// Only the built-in address steps aside. Addresses a site added itself always count.
		$slugs = array_values( array_diff( $slugs, array( 'saved-items' ) ) );
	}

	foreach ( $slugs as $slug ) {
		$page = get_page_by_path( $slug );

		if ( $page && isset( $page->ID ) && ! isset( $pages[ (int) $page->ID ] ) ) {
			$pages[ (int) $page->ID ] = __( 'the saved items page', 'blueworx-labs-wordpress' );
		}
	}

	return $pages;
}

/**
 * Pages that sit below the given ones, however deep, so the account's own sub-pages go with it.
 *
 * @param int[] $parents Page IDs.
 * @return int[] The children found, however many levels down.
 */
function blueworx_search_descendants( $parents ) {
	$found = array();

	// Until no new page turns up. A page already found is never looked at again, so a loop
	// of pages that point at each other ends too.
	while ( $parents ) {
		$children = get_posts(
			array(
				'post_type'        => 'page',
				// Every status: a page in the bin still has children, and they are still on the site.
				'post_status'      => get_post_stati(),
				'post_parent__in'  => array_values( $parents ),
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);
		$children = array_values( array_diff( array_map( 'intval', (array) $children ), $found ) );
		$found    = array_merge( $found, $children );
		$parents  = $children;
	}

	return $found;
}

/**
 * Every page that is hidden from Google: the store's own, those below the account page, and the marked ones.
 *
 * @return int[]
 */
function blueworx_search_hidden_ids() {
	$system  = array_keys( blueworx_search_system_pages() );
	$account = blueworx_search_account_page_id();
	$ids     = array_merge( $system, $account > 0 ? blueworx_search_descendants( array( $account ) ) : array() );

	$marked = get_posts(
		array(
			'post_type'        => blueworx_search_visibility_post_types(),
			'post_status'      => 'any',
			'fields'           => 'ids',
			'numberposts'      => -1,
			'suppress_filters' => true,
			'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only pages somebody marked, read when a sitemap is built.
				array(
					'key'     => BLUEWORX_SEARCH_VISIBILITY_META,
					'value'   => blueworx_search_visibility_choices(),
					'compare' => 'IN',
				),
			),
		)
	);

	$ids = array_merge( $ids, array_map( 'intval', (array) $marked ) );

	return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

/**
 * Why the theme hides this page by itself, or an empty string when it does not.
 *
 * @param int $post_id The post.
 * @return string
 */
function blueworx_search_automatic_reason( $post_id ) {
	$system = blueworx_search_system_pages();

	if ( isset( $system[ $post_id ] ) ) {
		/* translators: %s: which page it is, such as "the checkout page". */
		return sprintf( __( 'This is %s, so it is always hidden from Google.', 'blueworx-labs-wordpress' ), $system[ $post_id ] );
	}

	// Only the account page takes its sub-pages with it: /checkout/help/ is an ordinary page.
	$account = blueworx_search_account_page_id();

	if ( $account > 0 && isset( $system[ $account ] ) && in_array( $account, array_map( 'intval', (array) get_post_ancestors( $post_id ) ), true ) ) {
		/* translators: %s: which page it sits below, such as "the customer account page". */
		return sprintf( __( 'This page is part of %s, so it is always hidden from Google.', 'blueworx-labs-wordpress' ), $system[ $account ] );
	}

	return '';
}

/**
 * Why a post is hidden from Google, in plain words, or an empty string when it is shown.
 *
 * @param int $post_id The post.
 * @return string
 */
function blueworx_search_hidden_reason( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 ) {
		return '';
	}

	$reason = blueworx_search_automatic_reason( $post_id );

	if ( '' !== $reason ) {
		return $reason;
	}

	$choice = blueworx_search_visibility_clean( get_post_meta( $post_id, BLUEWORX_SEARCH_VISIBILITY_META, true ) );

	if ( 'thank-you' === $choice ) {
		return __( 'This page is marked as a thank-you page, so it is hidden from Google.', 'blueworx-labs-wordpress' );
	}

	if ( 'hide' === $choice ) {
		return __( 'This page is marked "Hide from Google".', 'blueworx-labs-wordpress' );
	}

	return '';
}

/**
 * Whether the page being viewed is hidden from Google.
 *
 * @return bool
 */
function blueworx_search_current_is_hidden() {
	if ( is_singular() ) {
		return '' !== blueworx_search_hidden_reason( (int) get_queried_object_id() );
	}

	// The page chosen under Settings > Reading as the posts page is not a single page to
	// WordPress, but it is still the page somebody marked.
	if ( is_home() && ! is_front_page() ) {
		return '' !== blueworx_search_hidden_reason( (int) get_option( 'page_for_posts', 0 ) );
	}

	return false;
}

/**
 * Adds noindex to WordPress's own robots tag on a hidden page.
 *
 * @param array $robots The directives, as name => value.
 * @return array
 */
function blueworx_search_robots( $robots ) {
	if ( ! blueworx_search_current_is_hidden() ) {
		return $robots;
	}

	$robots['noindex'] = true;
	unset( $robots['index'], $robots['max-image-preview'] );

	return $robots;
}
add_filter( 'wp_robots', 'blueworx_search_robots', 20 );

/**
 * Puts noindex in SureRank's robots list on a hidden page.
 *
 * A page SureRank already marks noindex comes out the same: nothing is added twice.
 *
 * @param array $directives SureRank's directives, such as index, follow.
 * @return array
 */
function blueworx_search_surerank_robots( $directives ) {
	$directives = (array) $directives;

	if ( ! blueworx_search_current_is_hidden() ) {
		return $directives;
	}

	$directives = array_values( array_diff( $directives, array( 'index' ) ) );

	if ( ! in_array( 'noindex', $directives, true ) ) {
		$directives[] = 'noindex';
	}

	return $directives;
}
add_filter( 'surerank_robots_meta_array', 'blueworx_search_surerank_robots', 20 );

/**
 * Leaves the hidden pages out of SureRank's sitemap.
 *
 * @param array|string $ids The IDs already excluded, as SureRank hands them over.
 * @return array
 */
function blueworx_search_surerank_sitemap( $ids ) {
	return array_values( array_unique( array_merge( wp_parse_id_list( $ids ), blueworx_search_hidden_ids() ) ) );
}
add_filter( 'surerank_exclude_posts_from_sitemap', 'blueworx_search_surerank_sitemap', 20 );

/**
 * Leaves the hidden pages out of WordPress's own sitemap, for a site without SureRank.
 *
 * @param array $args The sitemap's post query.
 * @return array
 */
function blueworx_search_core_sitemap( $args ) {
	$args                 = (array) $args;
	$args['post__not_in'] = array_values( array_unique( array_merge( wp_parse_id_list( isset( $args['post__not_in'] ) ? $args['post__not_in'] : array() ), blueworx_search_hidden_ids() ) ) );

	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'blueworx_search_core_sitemap', 20 );

/**
 * Tells SureRank its sitemap has changed, when the store's pages have.
 *
 * SureRank keeps the sitemap it built until a page is saved. The pages a site
 * marks are covered by that save. The store's own pages are set elsewhere, and
 * a site that already had a sitemap when this arrived has one that still lists
 * them, so a change in them asks SureRank to rebuild it, once. SureRank builds
 * on request by default, and from a scheduled job when a site has chosen that:
 * each is asked in its own way. A change that SureRank could not be told about
 * is not recorded, so the next try is made.
 *
 * @return bool Whether SureRank is up to date: true when it was told, or has nothing to be told.
 */
function blueworx_search_refresh_sitemap() {
	$ids       = array_keys( blueworx_search_system_pages() );
	$signature = md5( BLUEWORX_SEARCH_RULES_VERSION . ':' . implode( ',', $ids ) );

	if ( get_option( 'blueworx_search_hidden_signature', '' ) === $signature ) {
		return true;
	}

	// Without SureRank there is nothing to tell, and WordPress builds its own on request.
	if ( class_exists( 'SureRank\Inc\Sitemap\Invalidator' ) ) {
		$background = class_exists( 'SureRank\Inc\Sitemap\Generation_Mode' ) && method_exists( 'SureRank\Inc\Sitemap\Generation_Mode', 'is_background_generation' ) && \SureRank\Inc\Sitemap\Generation_Mode::is_background_generation();

		if ( $background ) {
			// SureRank's own scheduled rebuild, as it asks for one when its sitemap settings change.
			if ( ! defined( 'SureRank\Inc\Functions\Cron::SITEMAP_CRON_EVENT' ) ) {
				return false;
			}

			$event = constant( 'SureRank\Inc\Functions\Cron::SITEMAP_CRON_EVENT' );

			if ( ! wp_next_scheduled( $event, array( 'yes' ) ) && ! wp_schedule_single_event( time() + 10, $event, array( 'yes' ) ) ) {
				return false;
			}
		} else {
			// Any page that exists will do: SureRank rebuilds the whole kind. A setting that
			// still names a page that was deleted must not be the one picked.
			$page = 0;

			foreach ( $ids as $id ) {
				if ( 'page' === get_post_type( $id ) ) {
					$page = (int) $id;
					break;
				}
			}

			if ( $page <= 0 ) {
				$pages = get_posts(
					array(
						'post_type'   => 'page',
						'post_status' => 'publish',
						'fields'      => 'ids',
						'numberposts' => 1,
					)
				);
				$page  = $pages ? (int) reset( $pages ) : 0;
			}

			// With no page, or no way to ask, nothing is recorded, so it is tried again next time.
			if ( $page <= 0 || ! method_exists( 'SureRank\Inc\Sitemap\Invalidator', 'get_instance' ) || ! method_exists( 'SureRank\Inc\Sitemap\Invalidator', 'queue_post' ) ) {
				return false;
			}

			\SureRank\Inc\Sitemap\Invalidator::get_instance()->queue_post( $page );
		}
	}

	update_option( 'blueworx_search_hidden_signature', $signature );

	return true;
}

/**
 * Asks for the rebuild once per set of rules, on whatever request comes first.
 *
 * Not only from an admin screen: after an update a site may go days without one, and
 * SureRank would keep serving the old sitemap. The check is one saved value.
 *
 * @return void
 */
function blueworx_search_maybe_refresh_sitemap() {
	if ( get_option( 'blueworx_search_rules_applied', '' ) === BLUEWORX_SEARCH_RULES_VERSION ) {
		return;
	}

	if ( blueworx_search_refresh_sitemap() ) {
		update_option( 'blueworx_search_rules_applied', BLUEWORX_SEARCH_RULES_VERSION );
	}
}
add_action( 'wp_loaded', 'blueworx_search_maybe_refresh_sitemap' );
add_action( 'admin_init', 'blueworx_search_refresh_sitemap' );

/**
 * Runs the refresh the moment one of SureCart's page settings is set or changed, by any route.
 *
 * @return void
 */
function blueworx_search_watch_store_pages() {
	foreach ( array_keys( blueworx_search_system_page_labels() ) as $key ) {
		add_action( 'add_option_surecart_' . $key . '_page_id', 'blueworx_search_refresh_sitemap' );
		add_action( 'update_option_surecart_' . $key . '_page_id', 'blueworx_search_refresh_sitemap' );
		add_action( 'delete_option_surecart_' . $key . '_page_id', 'blueworx_search_refresh_sitemap' );
	}
}
add_action( 'init', 'blueworx_search_watch_store_pages' );

/**
 * Lets the editor read and write the choice, for anyone who can edit the page.
 *
 * @return void
 */
function blueworx_search_visibility_register_meta() {
	foreach ( blueworx_search_visibility_post_types() as $type ) {
		register_post_meta(
			$type,
			BLUEWORX_SEARCH_VISIBILITY_META,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => 'blueworx_search_visibility_clean',
				'auth_callback'     => 'blueworx_search_visibility_can_edit',
			)
		);
	}
}
add_action( 'init', 'blueworx_search_visibility_register_meta', 20 );

/**
 * Whether the current user may change the choice on this page: whoever can edit it.
 *
 * @param bool   $allowed  Whether the user can change the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The post.
 * @return bool
 */
function blueworx_search_visibility_can_edit( $allowed, $meta_key, $post_id ) {
	return current_user_can( 'edit_post', (int) $post_id );
}

/**
 * Adds the "Hide from Google" panel to the block editor's sidebar.
 *
 * @return void
 */
function blueworx_search_visibility_editor_assets() {
	$post = get_post();

	if ( ! $post || ! in_array( $post->post_type, blueworx_search_visibility_post_types(), true ) ) {
		return;
	}

	wp_enqueue_script(
		'blueworx-search-visibility',
		BLUEWORX_LABS_URL . 'assets/js/search-visibility.js',
		array( 'wp-plugins', 'wp-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n' ),
		BLUEWORX_LABS_VERSION,
		true
	);
	wp_localize_script(
		'blueworx-search-visibility',
		'blueworxSearchVisibility',
		array(
			'metaKey'   => BLUEWORX_SEARCH_VISIBILITY_META,
			'automatic' => blueworx_search_automatic_reason( (int) $post->ID ),
			'copy'      => array(
				'title'     => __( 'Google', 'blueworx-labs-wordpress' ),
				'label'     => __( 'Search results', 'blueworx-labs-wordpress' ),
				'help'      => __( 'A hidden page is kept out of Google and out of the sitemap. Visitors can still open it. The checkout, cart, account and order confirmation pages are hidden by themselves.', 'blueworx-labs-wordpress' ),
				'show'      => __( 'Show in Google', 'blueworx-labs-wordpress' ),
				'hide'      => __( 'Hide from Google', 'blueworx-labs-wordpress' ),
				'thank_you' => __( 'Thank-you page (hidden from Google)', 'blueworx-labs-wordpress' ),
			),
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'blueworx_search_visibility_editor_assets' );
