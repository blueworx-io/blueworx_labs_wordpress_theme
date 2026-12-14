<?php
/**
 * Saves a site's existing comments to a file, then removes them, once.
 *
 * Comments are off on every site that runs this theme, so the comments already
 * there are of no use. The first time an administrator opens the admin after the
 * theme (or this version of it) is on a site with "Comments disabled" switched
 * on, every comment on a post that is not left alone is written to a CSV file in
 * the uploads folder, and only then deleted. The file name carries a random part
 * and the folder refuses direct web access, because the file holds names, email
 * addresses and IP addresses; an administrator gets it through a download link
 * in the admin notice.
 *
 * It happens once per site. The record in blueworx_comments_removed is what
 * stops it: later updates, and switching the setting off and on, never delete
 * anything again. If the file cannot be written nothing is deleted, an error
 * notice says so, and the next admin visit tries again.
 *
 * Comments on the post types left alone (SureDash's community content) are not
 * touched; see blueworx_comments_allowed_post_types().
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This removal is a one-time bulk job on the comments tables, which WordPress has no function for, and a large file written a batch at a time. Nothing here is worth caching.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Every query here puts only a run of %s or %d placeholders into the SQL text; values go through prepare().

/**
 * Option recording the one removal: count, file name, time, and whether dismissed.
 */
const BLUEWORX_COMMENTS_REMOVED_OPTION = 'blueworx_comments_removed';

/**
 * Transient holding why the last attempt could not save the file.
 */
const BLUEWORX_COMMENTS_REMOVAL_ERROR = 'blueworx_comments_removal_error';

/**
 * Option held while one request is doing the removal, so a second cannot start.
 */
const BLUEWORX_COMMENTS_REMOVAL_LOCK = 'blueworx_comments_removal_lock';

/**
 * The columns of the saved file, in order.
 *
 * @return string[] Column names.
 */
function blueworx_comments_removal_columns() {
	return array(
		'comment_ID',
		'post_ID',
		'post_title',
		'comment_type',
		'comment_approved',
		'comment_date',
		'comment_author',
		'comment_author_email',
		'comment_author_url',
		'comment_author_IP',
		'comment_parent',
		'comment_content',
	);
}

/**
 * Makes one value safe to open in a spreadsheet.
 *
 * A cell that starts with = + - @ (or a tab or return) can run as a formula when
 * the file is opened. A comment is written by a stranger, so such a cell gets a
 * leading apostrophe, the way spreadsheets show text.
 *
 * @param mixed $value Cell value.
 * @return string
 */
function blueworx_comments_removal_cell( $value ) {
	$value = (string) $value;

	if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
		return "'" . $value;
	}

	return $value;
}

/**
 * Turns one comment row into one CSV line.
 *
 * @param object|array $row A comment row, with post_title joined on.
 * @return string The line, ending in a newline.
 */
function blueworx_comments_removal_line( $row ) {
	$row  = (array) $row;
	$cols = array();

	foreach ( blueworx_comments_removal_columns() as $name ) {
		$cols[] = blueworx_comments_removal_cell( isset( $row[ $name ] ) ? $row[ $name ] : '' );
	}

	$stream = fopen( 'php://memory', 'w+' );
	fputcsv( $stream, $cols, ',', '"', '' );
	rewind( $stream );
	$line = stream_get_contents( $stream );
	fclose( $stream );

	return (string) $line;
}

/**
 * Whether the one removal has already happened on this site.
 *
 * @return bool
 */
function blueworx_comments_removal_done() {
	return false !== get_option( BLUEWORX_COMMENTS_REMOVED_OPTION, false );
}

/**
 * The folder the file goes in, made and closed to direct web access.
 *
 * @return string|false Folder path without a trailing slash, or false.
 */
function blueworx_comments_removal_dir() {
	$uploads = wp_upload_dir( null, false );

	if ( empty( $uploads['basedir'] ) ) {
		return false;
	}

	$dir = $uploads['basedir'] . '/blueworx-comments-backup';

	if ( ! wp_mkdir_p( $dir ) ) {
		return false;
	}

	$guards = array(
		'index.php' => "<?php\n// Silence is golden.\n",
		'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
	);

	foreach ( $guards as $name => $contents ) {
		if ( ! file_exists( $dir . '/' . $name ) ) {
			file_put_contents( $dir . '/' . $name, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A two-line guard file in our own uploads folder.
		}
	}

	return $dir;
}

/**
 * The kinds of comment the removal covers.
 *
 * Only what people write on a post. Other plugins keep their own records as
 * comments (WooCommerce order notes and product reviews, logs and notes), and
 * those are not comments on a page and must not be deleted.
 *
 * @return string[] Comment types; an empty string is WordPress's plain comment.
 */
function blueworx_comments_removal_types() {
	return array( 'comment', 'pingback', 'trackback', '' );
}

/**
 * Post types whose comments the removal never touches.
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
 * The SQL that picks the comments to remove, and its values.
 *
 * Ordinary comments, pingbacks and trackbacks (spam and trash included) on a
 * post type that is not kept, or on a post that is gone.
 *
 * @return array [ where clause with %s placeholders, values ].
 */
function blueworx_comments_removal_scope() {
	$kinds = blueworx_comments_removal_types();
	$keep  = blueworx_comments_removal_keep_post_types();
	$where = 'c.comment_type IN (' . implode( ',', array_fill( 0, count( $kinds ), '%s' ) ) . ')';
	$where = $keep
		? $where . ' AND ( p.ID IS NULL OR p.post_type NOT IN (' . implode( ',', array_fill( 0, count( $keep ), '%s' ) ) . ') )'
		: $where;

	return array( $where, array_merge( $kinds, $keep ) );
}

/**
 * Counts the comments that would be removed.
 *
 * @return int
 */
function blueworx_comments_removal_count() {
	global $wpdb;

	list( $where, $values ) = blueworx_comments_removal_scope();

	$sql = "SELECT COUNT(*) FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE {$where}";

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The only variable part is a run of %s placeholders built above; no value is interpolated.
	return (int) $wpdb->get_var( $values ? $wpdb->prepare( $sql, $values ) : $sql );
}

/**
 * Saves every comment in scope to a file, then deletes them.
 *
 * @return array|WP_Error The record that was stored, or why nothing was deleted.
 */
function blueworx_comments_removal_run() {
	global $wpdb;

	list( $where, $values ) = blueworx_comments_removal_scope();

	$total = blueworx_comments_removal_count();

	if ( 0 === $total ) {
		$record = array(
			'count'     => 0,
			'file'      => '',
			'time'      => time(),
			'dismissed' => true,
		);
		update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );
		return $record;
	}

	$dir = blueworx_comments_removal_dir();

	if ( ! $dir ) {
		return new WP_Error( 'no_folder', __( 'The uploads folder could not be written to.', 'blueworx-labs-wordpress' ) );
	}

	$name = 'comments-' . gmdate( 'Y-m-d-His' ) . '-' . wp_generate_password( 16, false ) . '.csv';
	$path = $dir . '/' . $name;
	$file = fopen( $path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a large file a batch at a time.

	if ( ! $file ) {
		return new WP_Error( 'no_file', __( 'The comments file could not be created.', 'blueworx-labs-wordpress' ) );
	}

	// A request that dies part way (out of time or memory) must not leave a half
	// file of personal data behind, or a lock that holds the next attempt off.
	$finished = false;
	register_shutdown_function(
		static function () use ( $path, &$finished ) {
			if ( ! $finished ) {
				if ( is_file( $path ) ) {
					wp_delete_file( $path );
				}
				blueworx_comments_removal_unlock();
			}
		}
	);

	$ok   = false !== fwrite( $file, "\xEF\xBB\xBF" . blueworx_comments_removal_line( array_combine( blueworx_comments_removal_columns(), blueworx_comments_removal_columns() ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See above.
	$ids  = array();
	$last = 0;
	$sql  = "SELECT c.*, p.post_title AS post_title, c.comment_post_ID AS post_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID > %d AND {$where} ORDER BY c.comment_ID ASC LIMIT 500";

	while ( $ok ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The only variable part is a run of %s placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $last ), $values ) ) );

		if ( ! $rows ) {
			break;
		}

		foreach ( $rows as $row ) {
			$ok    = $ok && false !== fwrite( $file, blueworx_comments_removal_line( $row ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See above.
			$ids[] = (int) $row->comment_ID;
			$last  = (int) $row->comment_ID;
		}
	}

	$ok = fclose( $file ) && $ok; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.

	// Nothing is deleted unless every comment is safely in the file.
	if ( ! $ok ) {
		wp_delete_file( $path );
		$finished = true;
		return new WP_Error( 'not_saved', __( 'The comments could not be saved to a file, so none were removed.', 'blueworx-labs-wordpress' ) );
	}

	foreach ( array_chunk( $ids, 500 ) as $chunk ) {
		$marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ({$marks})", $chunk ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->comments} WHERE comment_ID IN ({$marks})", $chunk ) );

		clean_comment_cache( $chunk );
	}

	blueworx_comments_removal_close_posts();

	$record = array(
		'count'     => count( $ids ),
		'file'      => $name,
		'time'      => time(),
		'dismissed' => false,
	);
	update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );
	$finished = true;

	return $record;
}

/**
 * Closes comments on existing posts and resets their comment counts.
 *
 * Posts of the types whose comments are kept (SureDash's, the shop's) are not
 * touched.
 *
 * @return void
 */
function blueworx_comments_removal_close_posts() {
	global $wpdb;

	$types = blueworx_comments_removal_keep_post_types();
	$sql   = "UPDATE {$wpdb->posts} SET comment_status = 'closed', ping_status = 'closed', comment_count = 0";

	if ( $types ) {
		$sql .= ' WHERE post_type NOT IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$sql  = $wpdb->prepare( $sql, $types ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The only variable part is a run of %s placeholders.
	}

	$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above, or has no values.
	wp_cache_delete( 'comments-0', 'counts' );
}

/**
 * Takes the lock that keeps two requests from running the removal at once.
 *
 * A lock older than fifteen minutes is from a request that died, and is taken over.
 *
 * @return bool Whether this request now holds it.
 */
function blueworx_comments_removal_lock() {
	if ( add_option( BLUEWORX_COMMENTS_REMOVAL_LOCK, time(), '', false ) ) {
		return true;
	}

	$since = (int) get_option( BLUEWORX_COMMENTS_REMOVAL_LOCK );

	if ( $since && time() - $since > 15 * MINUTE_IN_SECONDS ) {
		delete_option( BLUEWORX_COMMENTS_REMOVAL_LOCK );
		return add_option( BLUEWORX_COMMENTS_REMOVAL_LOCK, time(), '', false );
	}

	return false;
}

/**
 * Lets go of the removal lock.
 *
 * @return void
 */
function blueworx_comments_removal_unlock() {
	delete_option( BLUEWORX_COMMENTS_REMOVAL_LOCK );
}

/**
 * Runs the one removal on the first administrator visit to the admin.
 *
 * @return void
 */
function blueworx_comments_removal_maybe_run() {
	if ( blueworx_comments_removal_done() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Not on a background request (a heartbeat beat, a scheduled task): only a
	// person opening a screen starts it, and only one request at a time.
	if ( wp_doing_ajax() || wp_doing_cron() || ! blueworx_comments_removal_lock() ) {
		return;
	}

	ignore_user_abort( true );
	set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit -- A site with a great many comments needs longer than the default, once.

	$result = blueworx_comments_removal_run();

	blueworx_comments_removal_unlock();

	if ( is_wp_error( $result ) ) {
		set_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR, $result->get_error_message(), DAY_IN_SECONDS );
		return;
	}

	delete_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR );
}

/**
 * The address that downloads the saved file.
 *
 * @return string
 */
function blueworx_comments_removal_download_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=blueworx_comments_backup_download' ), 'blueworx_comments_backup_download' );
}

/**
 * The folder-and-file path for a recorded file name, or an empty string.
 *
 * Only a name this code made is accepted, so the download cannot be pointed at
 * another file.
 *
 * @param mixed $name Recorded file name.
 * @return string Path, or '' when the name or the file is not valid.
 */
function blueworx_comments_removal_path( $name ) {
	if ( ! is_string( $name ) || ! preg_match( '/^comments-\d{4}-\d{2}-\d{2}-\d{6}-[A-Za-z0-9]{16}\.csv$/', $name ) ) {
		return '';
	}

	$uploads = wp_upload_dir( null, false );
	$path    = ( empty( $uploads['basedir'] ) ? '' : $uploads['basedir'] ) . '/blueworx-comments-backup/' . $name;

	return is_file( $path ) ? $path : '';
}

/**
 * Sends the saved file to an administrator.
 *
 * @return void
 */
function blueworx_comments_removal_download() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to download this file.', 'blueworx-labs-wordpress' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'blueworx_comments_backup_download' );

	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
	$path   = is_array( $record ) && isset( $record['file'] ) ? blueworx_comments_removal_path( $record['file'] ) : '';

	if ( '' === $path ) {
		wp_die( esc_html__( 'The saved comments file could not be found.', 'blueworx-labs-wordpress' ), '', array( 'response' => 404 ) );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
	header( 'Content-Length: ' . filesize( $path ) );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- A file this code wrote, name checked above.
	exit;
}

/**
 * Hides the removal notice once an administrator has read it.
 *
 * @return void
 */
function blueworx_comments_removal_dismiss() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'blueworx-labs-wordpress' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'blueworx_comments_removal_dismiss' );

	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );

	if ( is_array( $record ) ) {
		$record['dismissed'] = true;
		update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );
	}

	wp_safe_redirect( admin_url() );
	exit;
}

/**
 * What the notice says, as plain text.
 *
 * @param array $record The stored record.
 * @return string
 */
function blueworx_comments_removal_message( $record ) {
	return sprintf(
		/* translators: 1: number of comments, 2: file location inside the uploads folder. */
		_n(
			'%1$s comment was removed because comments are switched off on this site. A copy is saved in %2$s.',
			'%1$s comments were removed because comments are switched off on this site. A copy is saved in %2$s.',
			(int) $record['count'],
			'blueworx-labs-wordpress'
		),
		number_format_i18n( (int) $record['count'] ),
		'uploads/blueworx-comments-backup/' . $record['file']
	);
}

/**
 * Shows the removal notice, or the error when the file could not be saved.
 *
 * @return void
 */
function blueworx_comments_removal_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// On the dashboard, where an administrator lands, and not on every screen.
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'dashboard' !== $screen->id ) {
		return;
	}

	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
	$error  = get_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR );

	if ( is_array( $record ) ) {
		if ( ! empty( $record['dismissed'] ) || empty( $record['count'] ) ) {
			return;
		}

		$tone    = 'info';
		$text    = blueworx_comments_removal_message( $record );
		$actions = blueworx_ds_button(
			array(
				'label'   => __( 'Download the copy', 'blueworx-labs-wordpress' ),
				'variant' => 'primary',
				'size'    => 'sm',
				'icon'    => 'download',
				'href'    => blueworx_comments_removal_download_url(),
			)
		) . blueworx_ds_button(
			array(
				'label' => __( 'Dismiss', 'blueworx-labs-wordpress' ),
				'size'  => 'sm',
				'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=blueworx_comments_removal_dismiss' ), 'blueworx_comments_removal_dismiss' ),
			)
		);
	} elseif ( is_string( $error ) && '' !== $error ) {
		$tone    = 'danger';
		$text    = $error . ' ' . __( 'Nothing was deleted. Try again after checking the uploads folder can be written to.', 'blueworx-labs-wordpress' );
		$actions = '';
	} else {
		return;
	}

	printf(
		'<div class="notice"><div class="bw-admin">%s</div></div>',
		blueworx_ds_notice( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The helper escapes everything it emits.
			array(
				'tone'    => $tone,
				'text'    => $text,
				'actions' => $actions,
			)
		)
	);
}

if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_init', 'blueworx_comments_removal_maybe_run', 20 );
	add_action( 'admin_notices', 'blueworx_comments_removal_notice' );
	add_action( 'admin_post_blueworx_comments_backup_download', 'blueworx_comments_removal_download' );
	add_action( 'admin_post_blueworx_comments_removal_dismiss', 'blueworx_comments_removal_dismiss' );
}
