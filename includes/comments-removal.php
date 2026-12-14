<?php
/**
 * Saves a site's existing comments to a file, then removes them, once.
 *
 * Comments are off on every site that runs this theme, so the comments already
 * there are of no use. The first time an administrator opens the admin after the
 * theme (or this version of it) is on a site with "Comments disabled" switched
 * on, every comment on a post that is not left alone is written to a CSV file in
 * the uploads folder, a batch at a time, and each batch is deleted only after it
 * is safely in the file. The file name carries a random part
 * and the folder refuses direct web access, because the file holds names, email
 * addresses and IP addresses; an administrator gets it through a download link
 * in the admin notice.
 *
 * It happens once per site. The record in blueworx_comments_removed is what
 * stops it: once it is marked complete, later updates, and switching the setting
 * off and on, never delete anything again. The record is stored before the first
 * deletion. If a request dies part way, or the file cannot be written, the rest
 * waits, an error notice says so when there is a reason, and the next admin visit
 * carries on into the same file. One request does the work at a time.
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
	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION, false );

	return is_array( $record ) && ! empty( $record['complete'] );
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
 * Saves the comments in scope to a file and deletes them, a batch at a time.
 *
 * Each batch is written to the file, flushed, and only then deleted, so a
 * comment is never gone before it is in the file, and nothing is held in memory
 * beyond one batch. The record is stored before the first deletion and kept up
 * to date after every batch, so a request that dies part way leaves a file and a
 * record behind, and the next attempt carries on into the same file.
 *
 * @return array|WP_Error The finished record, or why it stopped.
 */
function blueworx_comments_removal_run() {
	global $wpdb;

	list( $where, $values ) = blueworx_comments_removal_scope();

	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );
	$path   = is_array( $record ) && isset( $record['file'] ) ? blueworx_comments_removal_path( $record['file'] ) : '';
	$fresh  = '' === $path;

	if ( $fresh ) {
		if ( 0 === blueworx_comments_removal_count() ) {
			$record = array(
				'count'     => 0,
				'file'      => '',
				'time'      => time(),
				'dismissed' => true,
				'complete'  => true,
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
		$head = "\xEF\xBB\xBF" . blueworx_comments_removal_line( array_combine( blueworx_comments_removal_columns(), blueworx_comments_removal_columns() ) );

		// The file and its first line are saved before anything is recorded or deleted.
		if ( false === file_put_contents( $path, $head ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Our own file in our own uploads folder.
			return new WP_Error( 'no_file', __( 'The comments file could not be created.', 'blueworx-labs-wordpress' ) );
		}

		$record = array(
			'count'     => 0,
			'file'      => $name,
			'time'      => time(),
			'dismissed' => false,
			'complete'  => false,
		);
		update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );
	}

	$file = fopen( $path, 'a' );

	if ( ! $file ) {
		return new WP_Error( 'no_file', __( 'The comments file could not be opened.', 'blueworx-labs-wordpress' ) );
	}

	// Whatever happens to this request, the lock does not outlive it.
	register_shutdown_function( 'blueworx_comments_removal_unlock' );

	$last    = 0;
	$written = isset( $record['written_to'] ) ? (int) $record['written_to'] : 0;
	$sql     = "SELECT c.*, p.post_title AS post_title, c.comment_post_ID AS post_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID > %d AND {$where} ORDER BY c.comment_ID ASC LIMIT 500";

	while ( true ) {
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $last ), $values ) ) );

		if ( ! $rows ) {
			break;
		}

		$lines = '';
		$ids   = array();

		foreach ( $rows as $row ) {
			// A comment already in the file (the request died before deleting it) is not written twice.
			if ( (int) $row->comment_ID > $written ) {
				$lines .= blueworx_comments_removal_line( $row );
			}

			$ids[] = (int) $row->comment_ID;
			$last  = (int) $row->comment_ID;
		}

		// Nothing in this batch is deleted unless all of it is safely in the file.
		if ( ( '' !== $lines && false === fwrite( $file, $lines ) ) || ! fflush( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See above.
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'not_saved', __( 'The comments could not be saved to a file, so the rest were not removed.', 'blueworx-labs-wordpress' ) );
		}

		$written              = max( $written, $last );
		$record['written_to'] = $written;
		update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );

		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ({$marks})", $ids ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->comments} WHERE comment_ID IN ({$marks})", $ids ) );

		clean_comment_cache( $ids );

		$record['count'] += count( $ids );
		update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );

		// Progress, so the lock is only ever stale when nothing has moved for a while.
		update_option( BLUEWORX_COMMENTS_REMOVAL_LOCK, time(), false );
	}

	fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.

	blueworx_comments_removal_close_posts();

	$record['time']     = time();
	$record['complete'] = true;
	update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );

	return $record;
}

/**
 * Closes comments on existing posts and brings their comment counts up to date.
 *
 * Posts of the types whose comments are kept (SureDash's, the shop's) are not
 * touched. A count is worked out from the comments that remain, not zeroed.
 *
 * @return void
 */
function blueworx_comments_removal_close_posts() {
	global $wpdb;

	$types = blueworx_comments_removal_keep_post_types();
	$sql   = "UPDATE {$wpdb->posts} SET comment_status = 'closed', ping_status = 'closed', comment_count = ( SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = {$wpdb->posts}.ID AND comment_approved = '1' AND comment_type <> 'note' )";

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
	// Some hosts switch this off; the removal then just works in the time it has,
	// and carries on at the next visit.
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit -- A site with a great many comments needs longer than the default, once.
	}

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

	if ( is_array( $record ) && ! empty( $record['complete'] ) ) {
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
