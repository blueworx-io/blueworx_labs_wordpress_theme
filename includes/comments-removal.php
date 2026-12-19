<?php
/**
 * Saves a site's existing comments to a file, then removes them, once.
 *
 * Comments are off on every site that runs this theme, so the comments already
 * there are of no use. The first time an administrator opens the admin after the
 * theme is on a site with "Comments disabled" switched on, every comment on a
 * post that is not left alone is written to a CSV file in the uploads folder,
 * and deleted only once the whole file is safely saved and checked. The file holds names, email addresses and IP addresses,
 * so it is never left readable by address: its name carries a random part, the
 * folder refuses direct web access (Apache), and the file itself starts with a
 * line of PHP that stops the server from ever sending it when asked for by
 * address (Nginx, which ignores .htaccess). An administrator gets the copy, with
 * that line taken off, through a download link in the admin notice.
 *
 * It happens once per site. The record in blueworx_comments_removed is what
 * stops it: once it is marked complete, later updates, and switching the setting
 * off and on, never delete anything again.
 *
 * The order is fixed: the whole copy is written first, then read back from the
 * disk and checked to hold every comment it should, and only then is anything
 * deleted. If the file cannot be written or the check fails, nothing is deleted,
 * an error notice says so, and the next admin visit starts again. One request does
 * the work at a time, held by a lock a request that stalled cannot take back: it
 * is asked for before every batch, so a request whose lock was taken over stops.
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
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Every query here puts only a run of %s or %d placeholders into the SQL text; values go through prepare().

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
 * The first line of the saved file.
 *
 * A web server that is asked for the file by address runs it as PHP, which stops
 * at once and sends nothing, so the comments inside are never readable that way.
 * The download handler leaves this line off.
 */
const BLUEWORX_COMMENTS_REMOVAL_GUARD = "<?php __halt_compiler();\n";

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
		'user_id',
		'comment_date_gmt',
		'comment_agent',
		'comment_karma',
		'comment_meta',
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
 * The stored record, read from the database and never from a cache.
 *
 * @return mixed The record, or false when there is none.
 */
function blueworx_comments_removal_stored() {
	global $wpdb;

	$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", BLUEWORX_COMMENTS_REMOVED_OPTION ) );

	return null === $raw ? false : maybe_unserialize( $raw );
}

/**
 * Saves the record and checks the database now holds it.
 *
 * The removal deletes comments only on the strength of a saved record, so a save
 * that did not land must stop it.
 *
 * @param array $record The record.
 * @return bool True when the database holds exactly this record.
 */
function blueworx_comments_removal_store( $record ) {
	update_option( BLUEWORX_COMMENTS_REMOVED_OPTION, $record, false );

	return blueworx_comments_removal_stored() === $record;
}

/**
 * Deletes comments, and their meta, that are safely in the file.
 *
 * @param int[] $ids Comment ids.
 * @return true|WP_Error True when both deletes ran.
 */
function blueworx_comments_removal_delete( $ids ) {
	global $wpdb;

	$ids   = array_values( array_map( 'intval', $ids ) );
	$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

	if ( false === $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ({$marks})", $ids ) ) || false === $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->comments} WHERE comment_ID IN ({$marks})", $ids ) ) ) {
		return new WP_Error( 'not_deleted', __( 'The saved comments could not be removed from the database yet.', 'blueworx-labs-wordpress' ) );
	}

	clean_comment_cache( $ids );

	return true;
}

/**
 * Whether the one removal has already happened on this site.
 *
 * @return bool
 */
function blueworx_comments_removal_done() {
	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION, false );

	return blueworx_comments_removal_record_complete( $record );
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
 * @return int|false The number, or false when the database could not be read.
 */
function blueworx_comments_removal_count() {
	global $wpdb;

	list( $where, $values ) = blueworx_comments_removal_scope();

	$sql = "SELECT COUNT(*) FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE {$where}";

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The only variable part is a run of %s placeholders built above; no value is interpolated.
	$count = $wpdb->get_var( $values ? $wpdb->prepare( $sql, $values ) : $sql );

	// A count that could not be read is not a count of nothing.
	return ( null === $count || '' !== $wpdb->last_error ) ? false : (int) $count;
}

/**
 * Whether a stored record says the removal finished.
 *
 * @param mixed $record Stored record.
 * @return bool
 */
function blueworx_comments_removal_record_complete( $record ) {
	return is_array( $record ) && ! empty( $record['complete'] );
}

/**
 * The lock's stored value, read from the database, never from a cache.
 *
 * A site with a persistent object cache can hand a stale copy of an option to a
 * request that has stalled; the lock must be read as it is.
 *
 * @return string "time:token", or an empty string.
 */
function blueworx_comments_removal_lock_value() {
	global $wpdb;

	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", BLUEWORX_COMMENTS_REMOVAL_LOCK ) );
}

/**
 * Whether this request still holds the lock it took.
 *
 * @param string $token The token blueworx_comments_removal_lock() gave out; empty for none.
 * @return bool
 */
function blueworx_comments_removal_holds_lock( $token ) {
	if ( '' === $token ) {
		return true;
	}

	$value = blueworx_comments_removal_lock_value();

	return false !== strpos( $value, ':' ) && substr( $value, strpos( $value, ':' ) + 1 ) === $token;
}

/**
 * How many comments are deleted at a time. They are read and saved one by one.
 *
 * @return int
 */
function blueworx_comments_removal_batch_size() {
	/**
	 * Filters how many comments one batch of the removal covers.
	 *
	 * @param int $size Batch size.
	 */
	return max( 1, (int) apply_filters( 'blueworx_comments_removal_batch_size', 100 ) );
}

/**
 * The ids of the comments in the saved file, read back from the disk.
 *
 * Also checks the start of the file: the guard line, then the header row.
 *
 * @param string $path File path.
 * @return int[]|false The ids in the order they are in the file, or false when the file cannot be read as the one this code wrote.
 */
function blueworx_comments_removal_file_ids( $path ) {
	clearstatcache( true, $path );

	$handle = fopen( $path, 'r' );

	if ( ! $handle ) {
		return false;
	}

	if ( BLUEWORX_COMMENTS_REMOVAL_GUARD !== fread( $handle, strlen( BLUEWORX_COMMENTS_REMOVAL_GUARD ) ) ) {
		fclose( $handle );
		return false;
	}

	$header = fgetcsv( $handle, 0, ',', '"', '' );

	// The header starts with the byte-order mark that makes a spreadsheet read it as UTF-8.
	if ( ! is_array( $header ) || array_merge( array( "\xEF\xBB\xBF" . 'comment_ID' ), array_slice( blueworx_comments_removal_columns(), 1 ) ) !== $header ) {
		fclose( $handle );
		return false;
	}

	$ids = array();

	while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
		if ( array( null ) === $row ) {
			continue;
		}

		$ids[] = (int) $row[0];
	}

	fclose( $handle );

	return $ids;
}

/**
 * Reads one comment, with its post's title, for the file.
 *
 * One comment at a time is held, so the most any one step needs is the biggest
 * single comment.
 *
 * @param int $id Comment id.
 * @return object|null The comment, with its post's title and id.
 */
function blueworx_comments_removal_fetch( $id ) {
	global $wpdb;

	$row = $wpdb->get_row( $wpdb->prepare( "SELECT c.*, p.post_title AS post_title, c.comment_post_ID AS post_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID = %d", $id ) );

	if ( ! $row ) {
		return null;
	}

	// What other plugins keep on the comment goes in the file too, so it could be put back.
	$meta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->commentmeta} WHERE comment_id = %d ORDER BY meta_id ASC", $id ), ARRAY_A );

	if ( '' !== $wpdb->last_error ) {
		return null;
	}

	$row->comment_meta = $meta ? wp_json_encode( $meta ) : '';

	return $row;
}

/**
 * Whether this request still holds the lock, and a sign that it is still working.
 *
 * Asked before every batch, so a request that stalled, and had its lock taken
 * over, stops the moment it wakes instead of carrying on beside the new one.
 *
 * @param string $token Token from blueworx_comments_removal_lock(); empty for none.
 * @return bool
 */
function blueworx_comments_removal_still_mine( $token ) {
	if ( ! blueworx_comments_removal_holds_lock( $token ) ) {
		return false;
	}

	blueworx_comments_removal_touch_lock( $token );

	return true;
}

/**
 * Removes a copy that was never finished, so no half of one is left lying about.
 *
 * @param array $record The stored record.
 * @return void
 */
function blueworx_comments_removal_forget_file( $record ) {
	$path = isset( $record['file'] ) ? blueworx_comments_removal_path( $record['file'] ) : '';

	if ( '' !== $path ) {
		wp_delete_file( $path );
	}
}

/**
 * Deletes the comments that are in the verified copy, a batch at a time.
 *
 * @param array $record The stored record, with the copy marked as saved.
 * @param int[] $ids    The comments the copy holds.
 * @param string $token Lock token; empty to skip the lock check.
 * @return array|WP_Error The finished record, or why it stopped.
 */
function blueworx_comments_removal_delete_saved( $record, $ids, $token ) {
	foreach ( array_chunk( $ids, blueworx_comments_removal_batch_size() ) as $batch ) {
		if ( ! blueworx_comments_removal_still_mine( $token ) ) {
			return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
		}

		$deleted = blueworx_comments_removal_delete( $batch );

		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
	}

	blueworx_comments_removal_recount_posts();

	$record['time']     = time();
	$record['complete'] = true;
	unset( $record['saved'], $record['hash'] );

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	return $record;
}

/**
 * Saves every comment in scope to a file, checks the file, then deletes them.
 *
 * In this order, and no other:
 * 1. The whole copy is written, one comment at a time, to a new file. The record
 *    names the file first, so a copy left half-written by a request that died is
 *    found and thrown away at the next visit. Nothing is deleted yet.
 * 2. The file is read back from the disk. It must hold exactly the comments
 *    written, byte for byte. If it does not, nothing is deleted.
 * 3. Only then is the record marked as saved, and the comments in the file deleted.
 *    A request that dies here carries on at the next visit from the same file,
 *    after the file is checked again.
 *
 * @param string $token Lock token from blueworx_comments_removal_lock(); empty to skip the lock check.
 * @return array|WP_Error The finished record, or why it stopped.
 */
function blueworx_comments_removal_run( $token = '' ) {
	global $wpdb;

	$record = blueworx_comments_removal_stored();
	$record = is_array( $record ) ? $record : array();

	wp_raise_memory_limit( 'admin' );

	// A copy that was checked at an earlier visit, whose deleting did not finish.
	if ( ! empty( $record['saved'] ) ) {
		$path = blueworx_comments_removal_path( isset( $record['file'] ) ? $record['file'] : '' );
		$ids  = '' === $path ? false : blueworx_comments_removal_file_ids( $path );

		if ( false === $ids || empty( $record['hash'] ) || hash_file( 'sha256', $path ) !== $record['hash'] ) {
			return new WP_Error( 'not_verified', __( 'The saved copy of the comments does not match what was saved, so none were deleted.', 'blueworx-labs-wordpress' ) );
		}

		return blueworx_comments_removal_delete_saved( $record, $ids, $token );
	}

	// Anything an earlier try left behind is not trusted: it is thrown away and started again.
	blueworx_comments_removal_forget_file( $record );

	$total = blueworx_comments_removal_count();

	if ( false === $total ) {
		return new WP_Error( 'not_read', __( 'The comments could not be counted yet.', 'blueworx-labs-wordpress' ) );
	}

	if ( 0 === $total ) {
		return blueworx_comments_removal_finish_empty();
	}

	$dir = blueworx_comments_removal_dir();

	if ( ! $dir ) {
		return new WP_Error( 'no_folder', __( 'The uploads folder could not be written to.', 'blueworx-labs-wordpress' ) );
	}

	$name = 'comments-' . gmdate( 'Y-m-d-His' ) . '-' . wp_generate_password( 16, false ) . '.csv.php';
	$path = $dir . '/' . $name;
	$head = BLUEWORX_COMMENTS_REMOVAL_GUARD . "\xEF\xBB\xBF" . blueworx_comments_removal_line( array_combine( blueworx_comments_removal_columns(), blueworx_comments_removal_columns() ) );

	// The record names the file before anything is written to it.
	$record = array(
		'count'     => 0,
		'file'      => $name,
		'time'      => time(),
		'dismissed' => false,
		'complete'  => false,
		'saved'     => false,
	);

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	$file = fopen( $path, 'w' );

	if ( ! $file || strlen( $head ) !== fwrite( $file, $head ) ) {
		return new WP_Error( 'no_file', __( 'The comments file could not be created.', 'blueworx-labs-wordpress' ) );
	}

	$context = hash_init( 'sha256' );
	hash_update( $context, $head );

	list( $where, $values ) = blueworx_comments_removal_scope();

	$written = array();
	$last    = 0;
	$sql     = "SELECT c.comment_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID > %d AND {$where} ORDER BY c.comment_ID ASC LIMIT " . blueworx_comments_removal_batch_size();

	while ( true ) {
		if ( ! blueworx_comments_removal_still_mine( $token ) ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
		}

		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $last ), $values ) ) ) );

		// A list that could not be read is not an empty list: stop, and try again next visit.
		if ( '' !== $wpdb->last_error ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'not_read', __( 'The comments could not be listed from the database.', 'blueworx-labs-wordpress' ) );
		}

		if ( ! $ids ) {
			break;
		}

		$last = max( $ids );

		foreach ( $ids as $id ) {
			$row = blueworx_comments_removal_fetch( $id );

			if ( ! $row ) {
				// A read that failed is not a comment that is gone. Only one that is truly gone is passed over.
				if ( '' !== $wpdb->last_error ) {
					fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
					return new WP_Error( 'not_read', __( 'A comment could not be read from the database.', 'blueworx-labs-wordpress' ) );
				}

				continue;
			}

			$line = blueworx_comments_removal_line( $row );
			unset( $row );

			if ( strlen( $line ) !== fwrite( $file, $line ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See above.
				fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
				return new WP_Error( 'not_saved', __( 'The comments could not be saved to the file.', 'blueworx-labs-wordpress' ) );
			}

			hash_update( $context, $line );
			$written[] = $id;
		}
	}

	// A full disk can fail on the last flush, so the close is checked as well.
	$flushed = fflush( $file );
	$closed  = fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.

	if ( ! $flushed || ! $closed ) {
		return new WP_Error( 'not_saved', __( 'The comments could not be saved to the file.', 'blueworx-labs-wordpress' ) );
	}

	// Every comment gone between the count and the copy: nothing to save.
	if ( ! $written ) {
		wp_delete_file( $path );
		return blueworx_comments_removal_finish_empty();
	}

	// Read back from the disk: the file must hold exactly the comments written, and nothing else.
	$disk = hash_file( 'sha256', $path );
	$read = blueworx_comments_removal_file_ids( $path );

	if ( hash_final( $context ) !== $disk || $read !== $written ) {
		return new WP_Error( 'not_verified', __( 'The saved copy of the comments could not be checked against the comments, so none were deleted.', 'blueworx-labs-wordpress' ) );
	}

	if ( ! blueworx_comments_removal_still_mine( $token ) ) {
		return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
	}

	// Nothing is deleted unless the database is shown to hold this record.
	$record['count'] = count( $written );
	$record['saved'] = true;
	$record['hash']  = $disk;

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	return blueworx_comments_removal_delete_saved( $record, $written, $token );
}

/**
 * Records that there was nothing to remove.
 *
 * @return array|WP_Error The record, or why it could not be saved.
 */
function blueworx_comments_removal_finish_empty() {
	$record = array(
		'count'     => 0,
		'file'      => '',
		'time'      => time(),
		'dismissed' => true,
		'complete'  => true,
	);

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	return $record;
}

/**
 * Brings the comment counts of existing posts up to date.
 *
 * The posts' own comment setting is left as it is, so turning "Comments
 * disabled" off puts them back as they were: while it is on, comments are held
 * closed on the way out, not by rewriting every post. Posts of the types whose
 * comments are kept (SureDash's, the shop's) are not touched.
 *
 * @return void
 */
function blueworx_comments_removal_recount_posts() {
	global $wpdb;

	$types = blueworx_comments_removal_keep_post_types();

	// Each post's count is worked out by WordPress itself, from the comments that
	// remain, by its own rules.
	$post_sql = "SELECT ID FROM {$wpdb->posts} WHERE comment_count > 0 AND ID > %d";
	$args     = array();

	if ( $types ) {
		$post_sql .= ' AND post_type NOT IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$args      = $types;
	}

	$last = 0;

	do {
		$post_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $post_sql . ' ORDER BY ID ASC LIMIT 200', array_merge( array( $last ), $args ) ) ) );

		foreach ( $post_ids as $post_id ) {
			wp_update_comment_count_now( $post_id );
			$last = $post_id;
		}
	} while ( $post_ids );

	wp_cache_delete( 'comments-0', 'counts' );
}

/**
 * Takes the lock that keeps two requests from running the removal at once.
 *
 * A lock older than fifteen minutes is from a request that died, and is taken over.
 *
 * @return string|false A token for this request, or false when another holds it.
 */
function blueworx_comments_removal_lock() {
	global $wpdb;

	$token = wp_generate_password( 12, false );
	$value = time() . ':' . $token;

	// One statement decides who holds it, so two requests cannot both win.
	if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", BLUEWORX_COMMENTS_REMOVAL_LOCK, $value ) ) ) {
		return $token;
	}

	$held = blueworx_comments_removal_lock_value();

	if ( '' !== $held && (int) $held > 0 && time() - (int) $held > 15 * MINUTE_IN_SECONDS ) {
		// Taken over only if it is still the same stale lock.
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, BLUEWORX_COMMENTS_REMOVAL_LOCK, $held ) ) ) {
			return $token;
		}
	}

	return false;
}

/**
 * Shows the lock is still in use, if it is still this request's.
 *
 * @param string $token Token from blueworx_comments_removal_lock().
 * @return void
 */
function blueworx_comments_removal_touch_lock( $token ) {
	global $wpdb;

	if ( '' === $token ) {
		return;
	}

	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", time() . ':' . $token, BLUEWORX_COMMENTS_REMOVAL_LOCK, '%:' . $wpdb->esc_like( $token ) ) );
}

/**
 * Lets go of the removal lock, if it is still this request's.
 *
 * @param string $token Token from blueworx_comments_removal_lock().
 * @return void
 */
function blueworx_comments_removal_unlock( $token = '' ) {
	global $wpdb;

	if ( '' === $token ) {
		return;
	}

	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", BLUEWORX_COMMENTS_REMOVAL_LOCK, '%:' . $wpdb->esc_like( $token ) ) );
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

	// A read-only support account has the rights of an administrator on paper, and
	// only looks: it never starts a deletion.
	if ( function_exists( 'blueworx_readonly_current_user' ) && null !== blueworx_readonly_current_user() ) {
		return;
	}

	// Not on a background request (a heartbeat beat, a scheduled task): only a
	// person opening a screen starts it, and only one request at a time.
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	$token = blueworx_comments_removal_lock();

	if ( ! $token ) {
		return;
	}

	// Whatever happens to this request, the lock does not outlive it.
	register_shutdown_function( 'blueworx_comments_removal_unlock', $token );

	// Another request may have finished while this one waited for the lock. The
	// answer is read from the database now, not from what was read before.
	if ( blueworx_comments_removal_record_complete( blueworx_comments_removal_stored() ) ) {
		blueworx_comments_removal_unlock( $token );
		return;
	}

	ignore_user_abort( true );
	// Some hosts switch this off; the removal then just works in the time it has,
	// and carries on at the next visit.
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_time_limit -- A site with a great many comments needs longer than the default, once.
	}

	$result = blueworx_comments_removal_run( $token );

	blueworx_comments_removal_unlock( $token );

	if ( is_wp_error( $result ) ) {
		if ( 'lock_lost' === $result->get_error_code() ) {
			return;
		}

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
	if ( ! is_string( $name ) || ! preg_match( '/^comments-\d{4}-\d{2}-\d{2}-\d{6}-[A-Za-z0-9]{16}\.csv\.php$/', $name ) ) {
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

	$guard  = strlen( BLUEWORX_COMMENTS_REMOVAL_GUARD );
	$handle = fopen( $path, 'r' );

	if ( ! $handle || BLUEWORX_COMMENTS_REMOVAL_GUARD !== fread( $handle, $guard ) ) {
		wp_die( esc_html__( 'The saved comments file could not be read.', 'blueworx-labs-wordpress' ), '', array( 'response' => 500 ) );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . preg_replace( '/\.php$/', '', basename( $path ) ) . '"' );
	header( 'Content-Length: ' . ( filesize( $path ) - $guard ) );
	fpassthru( $handle ); // The file this code wrote, from just after its guard line.
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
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

	if ( blueworx_comments_removal_record_complete( $record ) ) {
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
		$text    = $error . ' ' . __( 'No comment is deleted unless the whole copy is saved and checked first, and the removal tries again on the next visit.', 'blueworx-labs-wordpress' );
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
