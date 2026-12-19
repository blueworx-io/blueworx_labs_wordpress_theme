<?php
/**
 * Comment disabling behavior.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types that keep their own comment setting while comments are off.
 *
 * SureDash runs its community on these: spaces, feed posts and lesson content.
 * Its own "Allow Comments" switch decides there.
 *
 * @return string[] Post type names.
 */
function blueworx_comments_allowed_post_types() {
	/**
	 * Filters the post types left alone by "Comments disabled".
	 *
	 * @param string[] $post_types Post type names.
	 */
	return (array) apply_filters( 'blueworx_comments_allowed_post_types', array( 'portal', 'community-post', 'community-content' ) );
}

/**
 * Post types whose comments are never touched, by the removal or the closing on save.
 *
 * The ones SureDash owns, plus the shop's: an order's notes and a product's
 * reviews (with their star ratings) are shop data.
 *
 * @return string[] Post type names.
 */
function blueworx_comments_removal_keep_post_types() {
	$keep = array_merge(
		blueworx_comments_allowed_post_types(),
		array( 'product', 'product_variation', 'shop_order', 'shop_order_placehold', 'shop_order_refund', 'shop_subscription' )
	);

	/**
	 * Filters the post types whose comments the one-time removal keeps.
	 *
	 * @param string[] $post_types Post type names.
	 */
	return array_values( array_unique( (array) apply_filters( 'blueworx_comments_removal_keep_post_types', $keep ) ) );
}

/**
 * Whether a post keeps its own comment setting.
 *
 * @param int|WP_Post|null $post Post ID or object.
 * @return bool
 */
function blueworx_comments_allowed_for( $post ) {
	$post_type = $post ? get_post_type( $post ) : false;
	return $post_type && in_array( $post_type, blueworx_comments_allowed_post_types(), true );
}

/**
 * The comment types the block editor uses for private notes on a page, and the reactions to them.
 *
 * Visitors never see them, and "Comments disabled" leaves them working.
 *
 * @return string[] Comment types.
 */
function blueworx_comments_note_types() {
	return array( 'note', 'reaction' );
}

/**
 * Closes comments on the front end, except where they are left alone.
 *
 * @param bool             $open    Whether comments are open.
 * @param int|WP_Post|null $post_id Post ID or object.
 * @return bool
 */
function blueworx_disable_comments_status( $open, $post_id = null ) {
	return blueworx_comments_allowed_for( $post_id ) ? $open : false;
}

/**
 * Closes trackbacks and pingbacks everywhere.
 *
 * @param bool $open Whether pings are open.
 * @return bool Always false.
 */
function blueworx_disable_comments_pings( $open ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- $open is required by the "pings_open" filter callback signature.
	return false;
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'comments_open', 'blueworx_disable_comments_status', 20, 2 );
	add_filter( 'pings_open', 'blueworx_disable_comments_pings', 20 );
}

/**
 * Hides existing comments, except where comments are left alone.
 *
 * @param array $comments Existing comments.
 * @param int   $post_id  Post ID.
 * @return array
 */
function blueworx_disable_comments_hide_existing( $comments, $post_id = 0 ) {
	return blueworx_comments_allowed_for( $post_id ) ? $comments : array();
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'comments_array', 'blueworx_disable_comments_hide_existing', 10, 2 );
}

/**
 * Removes comment-related items from the admin menu.
 *
 * @return void
 */
function blueworx_disable_comments_admin_menu() {
	remove_menu_page( 'edit-comments.php' );
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_menu', 'blueworx_disable_comments_admin_menu' );
}

/**
 * Removes Settings > Discussion, which holds only comment settings.
 *
 * @return void
 */
function blueworx_disable_comments_discussion_menu() {
	remove_submenu_page( 'options-general.php', 'options-discussion.php' );
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_menu', 'blueworx_disable_comments_discussion_menu' );
}

/**
 * Redirects any direct attempt to reach a comments admin page.
 *
 * @return void
 */
function blueworx_disable_comments_admin_redirect() {
	global $pagenow;
	if ( in_array( $pagenow, array( 'edit-comments.php', 'options-discussion.php' ), true ) ) {
		wp_safe_redirect( admin_url() );
		exit;
	}
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_init', 'blueworx_disable_comments_admin_redirect' );
}

/**
 * Removes comment-related dashboard widgets.
 *
 * @return void
 */
function blueworx_disable_comments_dashboard() {
	remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_init', 'blueworx_disable_comments_dashboard' );
}

/**
 * Removes the Comments link from the admin bar.
 *
 * @param WP_Admin_Bar $wp_admin_bar The admin bar instance.
 * @return void
 */
function blueworx_disable_comments_admin_bar( $wp_admin_bar ) {
	$wp_admin_bar->remove_node( 'comments' );
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_bar_menu', 'blueworx_disable_comments_admin_bar', 999 );
}

/**
 * Removes the Comments column from post/page list tables.
 *
 * @param array $columns Existing columns.
 * @return array Filtered columns.
 */
function blueworx_disable_comments_remove_column( $columns ) {
	unset( $columns['comments'] );
	return $columns;
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'manage_posts_columns', 'blueworx_disable_comments_remove_column' );
	add_filter( 'manage_pages_columns', 'blueworx_disable_comments_remove_column' );
}

/**
 * Removes comment support from every post type except those left alone and the shop's.
 *
 * @return void
 */
function blueworx_disable_comments_post_types_support() {
	// The shop's types keep their support too: their review settings are shop data, and a product made
	// without one by an importer must still get the default it would have had.
	$post_types = array_diff( get_post_types(), blueworx_comments_removal_keep_post_types() );
	foreach ( $post_types as $post_type ) {
		if ( post_type_supports( $post_type, 'comments' ) ) {
			remove_post_type_support( $post_type, 'comments' );
			remove_post_type_support( $post_type, 'trackbacks' );
		}
	}
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_init', 'blueworx_disable_comments_post_types_support' );
}

/**
 * Makes every new post start with comments closed.
 *
 * This is the default a new post is given before anyone touches it.
 *
 * @param string $status    Default comment status.
 * @param string $post_type Post type being created.
 * @return string
 */
function blueworx_disable_comments_default_status( $status, $post_type = '' ) {
	// The post types left alone, and the shop's, keep the default they would have had: a product made
	// without a setting by an importer must still have its reviews on when this switch is turned off.
	return in_array( $post_type, blueworx_comments_removal_keep_post_types(), true ) ? $status : 'closed';
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'get_default_comment_status', 'blueworx_disable_comments_default_status', 20, 2 );
}

/**
 * Starts every new post, apart from those left alone, with comments and pings closed.
 *
 * Covers posts made by a tool that sets its own comment status (an import, the
 * REST API, a connected assistant), not only the editor. A post that already
 * exists is left as it is, so a deliberate change made to it by a plugin or the
 * REST API stands. The one exception is Quick Edit, which has no comment fields
 * to send while this is on and would save every post it touches as closed: it
 * gets the post's stored setting back, for each field it does not show. The post
 * types left alone, and the shop's, keep their fields (the shop's while its
 * reviews are on), and what is chosen there is saved.
 *
 * @param array $data    Post data about to be saved.
 * @param array $postarr The post as it was given, with its ID when it already exists.
 * @return array
 */
function blueworx_disable_comments_close_on_save( $data, $postarr = array() ) {
	$type = isset( $data['post_type'] ) ? (string) $data['post_type'] : '';

	if ( ! empty( $postarr['ID'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which screen is saving; the save itself is checked by WordPress.
		$quick_edit = isset( $_REQUEST['action'] ) && 'inline-save' === $_REQUEST['action'];
		$stored     = $quick_edit ? get_post( (int) $postarr['ID'] ) : null;

		// Quick Edit sends a field only when it shows it, and shows it only when the post type supports it.
		// Where the field is shown (SureDash's types, the shop's while reviews are on) what was chosen is
		// saved. Where it is not (every other type, and a shop with reviews off storewide) the post gets
		// the setting it had back, so a change of price does not close its reviews for good.
		if ( $stored ) {
			if ( ! post_type_supports( $type, 'comments' ) ) {
				$data['comment_status'] = $stored->comment_status;
			}

			if ( ! post_type_supports( $type, 'trackbacks' ) ) {
				$data['ping_status'] = $stored->ping_status;
			}
		}

		return $data;
	}

	// The shop's post types keep their own setting too: a product's reviews are
	// shop data, and closing them on save would outlast this switch being turned off.
	if ( in_array( $type, blueworx_comments_removal_keep_post_types(), true ) ) {
		return $data;
	}

	$data['comment_status'] = 'closed';
	$data['ping_status']    = 'closed';

	return $data;
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'wp_insert_post_data', 'blueworx_disable_comments_close_on_save', 20, 2 );
}

/**
 * Takes the comment feeds away.
 *
 * @return void
 */
function blueworx_disable_comments_feeds() {
	if ( ! is_comment_feed() ) {
		return;
	}

	if ( is_singular() && blueworx_comments_allowed_for( get_queried_object_id() ) ) {
		return;
	}

	wp_die(
		esc_html__( 'Comments are switched off on this site.', 'blueworx-labs-wordpress' ),
		'',
		array( 'response' => 404 )
	);
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'feed_links_show_comments_feed', '__return_false' );
	add_action( 'template_redirect', 'blueworx_disable_comments_feeds', 1 );
}

/**
 * Keeps comments on posts that are not left alone out of the REST API.
 *
 * A single comment on any other post type is reported as not found, and posting
 * one is refused. (Lists are narrowed by blueworx_disable_comments_rest_query.)
 *
 * @param mixed           $result  Response so far; anything but null stops the request.
 * @param WP_REST_Server  $server  The REST server.
 * @param WP_REST_Request $request The request.
 * @return mixed
 */
function blueworx_disable_comments_rest_guard( $result, $server, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- $server is required by the "rest_pre_dispatch" signature.
	if ( null !== $result ) {
		return $result;
	}

	if ( ! preg_match( '#^/wp/v2/comments(?:/(\d+))?/?$#i', (string) $request->get_route(), $found ) ) {
		return $result;
	}

	$id = isset( $found[1] ) ? (int) $found[1] : 0;

	// The block editor's private notes (and the reactions to them) are kept in the comments table,
	// but are not comments on the page. WordPress checks who may write and read them.
	if ( 0 === $id && in_array( $request->get_param( 'type' ), blueworx_comments_note_types(), true ) ) {
		return $result;
	}

	if ( 0 === $id && 'POST' === $request->get_method() ) {
		if ( ! blueworx_comments_allowed_for( (int) $request->get_param( 'post' ) ) ) {
			return new WP_Error( 'rest_comment_closed', __( 'Comments are switched off on this site.', 'blueworx-labs-wordpress' ), array( 'status' => 403 ) );
		}

		return $result;
	}

	if ( $id > 0 ) {
		$comment = get_comment( $id );

		if ( $comment && ! in_array( $comment->comment_type, blueworx_comments_note_types(), true ) && ! blueworx_comments_allowed_for( (int) $comment->comment_post_ID ) ) {
			return new WP_Error( 'rest_comment_invalid_id', __( 'Invalid comment ID.', 'blueworx-labs-wordpress' ), array( 'status' => 404 ) );
		}
	}

	return $result;
}

/**
 * Narrows a REST comment list to the post types left alone.
 *
 * @param array $args Comment query arguments.
 * @return array
 */
function blueworx_disable_comments_rest_query( $args ) {
	// A list of the editor's private notes is not a list of comments: WordPress decides who may see it.
	if ( ! empty( $args['type'] ) && ! array_diff( (array) $args['type'], blueworx_comments_note_types() ) ) {
		return $args;
	}

	$types = blueworx_comments_allowed_post_types();

	$args['post_type'] = $types ? $types : array( 'blueworx-no-such-type' );

	return $args;
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'rest_pre_dispatch', 'blueworx_disable_comments_rest_guard', 10, 3 );
	add_filter( 'rest_comment_query', 'blueworx_disable_comments_rest_query' );
}

/**
 * Takes the comment and pingback methods out of XML-RPC.
 *
 * @param array $methods XML-RPC methods.
 * @return array
 */
function blueworx_disable_comments_xmlrpc( $methods ) {
	foreach ( array( 'wp.newComment', 'wp.getComment', 'wp.getComments', 'wp.getCommentCount', 'wp.editComment', 'wp.deleteComment', 'wp.getCommentStatusList', 'pingback.ping', 'pingback.extensions.getPingbacks' ) as $method ) {
		unset( $methods[ $method ] );
	}

	return $methods;
}
if ( blueworx_feature_enabled( 'comments' ) ) {
	add_filter( 'xmlrpc_methods', 'blueworx_disable_comments_xmlrpc' );
}
