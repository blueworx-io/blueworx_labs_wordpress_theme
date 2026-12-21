<?php
/**
 * Saves a site's existing comments to a file, then removes them, once.
 *
 * Comments are off on every site that runs this theme, so the comments already
 * there are of no use. The first time an administrator opens the admin after the
 * theme is on a site with "Comments disabled" switched on, every comment on a
 * post that is not left alone is written to a CSV file in a private folder on
 * the server, and deleted only once the whole file is safely saved and checked.
 * The file holds names, email addresses and IP addresses, so it is kept outside
 * the website's public files, where no web server or CDN can send it by address:
 * by default a folder beside the site's own (Cloudways's private_html where there
 * is one), or the folder named by BLUEWORX_COMMENTS_BACKUP_DIR. When no such
 * folder can be made, nothing is saved or deleted, and comments simply stay
 * hidden. As a second guard the folder refuses direct web access (Apache) and the
 * file starts with a line of PHP that stops it ever being sent as text. A copy an
 * earlier version left in the uploads folder is moved into the private folder the
 * next time it is used. An administrator gets the copy, with that line taken off,
 * through a download link that checks who is asking.
 *
 * It happens once per site. The record in blueworx_comments_removed is what
 * stops it: once it is marked complete, later updates, and switching the setting
 * off and on, never delete anything again.
 *
 * The order is fixed, and each step is short, so a site with a great many
 * comments never has one request that runs for long. The work goes on at the next
 * admin visit and, in between, from WordPress's own scheduled tasks:
 * 1. The copy is written a batch at a time, the progress kept in the record. A
 *    request that dies loses nothing: the next one cuts the file back to what the
 *    record says is whole and carries on. Nothing is deleted in this step, so
 *    anything odd just starts the copy again.
 * 2. The finished file is read back from the disk, a thousand comments at a time,
 *    and checked to hold every comment that should be in it, and to be as long
 *    as it was saved. If it does not, nothing is deleted, an error notice says
 *    so, and the next visit starts again.
 * 3. Comments are deleted a batch at a time, in a transaction: the batch is
 *    locked, each comment is compared with the file, and only those still in
 *    scope and still exactly as saved are deleted. One that was edited since is
 *    left. The file must be whole at every batch and at its end.
 * 4. The comment counts of the posts are brought up to date, a few at a time.
 *
 * One request does the work at a time, held by a lock a request that stalled
 * cannot take back: ownership is confirmed again before every batch, so a
 * request whose lock was taken over stops.
 *
 * Comments on the post types left alone (SureDash's community content) are not
 * touched; see blueworx_comments_allowed_post_types(). The block editor's private
 * notes are not comments on a page and are never touched either.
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
 * Option recording the one removal: where it has got to, count, file name, time, and whether dismissed.
 */
const BLUEWORX_COMMENTS_REMOVED_OPTION = 'blueworx_comments_removed';

/**
 * Transient holding why the last attempt could not go on.
 */
const BLUEWORX_COMMENTS_REMOVAL_ERROR = 'blueworx_comments_removal_error';

/**
 * Option held while one request is doing the removal, so a second cannot start.
 */
const BLUEWORX_COMMENTS_REMOVAL_LOCK = 'blueworx_comments_removal_lock';

/**
 * The scheduled task that carries the removal on between admin visits.
 */
const BLUEWORX_COMMENTS_REMOVAL_CRON = 'blueworx_comments_removal_continue';

/**
 * The admin screen that always offers the saved copy.
 */
const BLUEWORX_COMMENTS_BACKUP_PAGE = 'blueworx-comments-backup';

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
		'checksum',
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
 * A fingerprint of one comment exactly as it is, apart from the spreadsheet-safe changes.
 *
 * The cells of the file have a leading apostrophe added where a spreadsheet would
 * run them as a formula, so "-draft" and "'-draft" read the same there. The
 * fingerprint is taken of the values as they are in the database, so a comment
 * that has changed since the copy is told from one that has not.
 *
 * @param object|array $row A comment row, with post_title joined on.
 * @return string
 */
function blueworx_comments_removal_fingerprint( $row ) {
	$row    = (array) $row;
	$values = array();

	foreach ( blueworx_comments_removal_columns() as $name ) {
		if ( 'checksum' !== $name ) {
			$values[] = isset( $row[ $name ] ) ? (string) $row[ $name ] : '';
		}
	}

	return hash( 'sha256', (string) wp_json_encode( $values ) );
}

/**
 * The cells of one comment, as they go in the file.
 *
 * @param object|array $row A comment row, with post_title joined on.
 * @return string[] One safe cell per column, the last being the fingerprint.
 */
function blueworx_comments_removal_cells( $row ) {
	$row   = (array) $row;
	$cells = array();

	foreach ( blueworx_comments_removal_columns() as $name ) {
		if ( 'checksum' !== $name ) {
			$cells[] = blueworx_comments_removal_cell( isset( $row[ $name ] ) ? $row[ $name ] : '' );
		}
	}

	$cells[] = blueworx_comments_removal_fingerprint( $row );

	return $cells;
}

/**
 * Turns a list of cells into one CSV line.
 *
 * @param string[] $cells The cells.
 * @return string The line, ending in a newline.
 */
function blueworx_comments_removal_csv( $cells ) {
	$stream = fopen( 'php://memory', 'w+' );
	fputcsv( $stream, $cells, ',', '"', '' );
	rewind( $stream );
	$line = stream_get_contents( $stream );
	fclose( $stream );

	return (string) $line;
}

/**
 * Turns one comment row into one CSV line.
 *
 * @param object|array $row A comment row, with post_title joined on.
 * @return string The line, ending in a newline.
 */
function blueworx_comments_removal_line( $row ) {
	return blueworx_comments_removal_csv( blueworx_comments_removal_cells( $row ) );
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
 * Deletes comments, and their meta.
 *
 * One statement does both. WordPress can run a statement again on a new
 * connection when the first one drops, outside the transaction, and two
 * statements could then be split: the meta gone for good and the comments back.
 * One statement runs whole or not at all, however often it is run. It also
 * carries the mark that the connection which locked and checked the comments
 * holds (see blueworx_comments_removal_mark_connection()), so run again on any
 * other connection, where the locks are gone and the mark is not, it matches
 * nothing, even one the server happens to give the same number. The comment
 * cache is cleared by the caller, once the delete is final.
 *
 * @param int[]  $ids  Comment ids.
 * @param string $mark The mark of the connection the comments were checked on; not used on SQLite.
 * @return true|WP_Error True when the delete ran.
 */
function blueworx_comments_removal_delete( $ids, $mark ) {
	global $wpdb;

	$ids   = array_values( array_map( 'intval', $ids ) );
	$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

	if ( blueworx_comments_removal_is_sqlite() ) {
		// SQLite is in the same process, so a statement is never run again on a new connection,
		// and some versions of its WordPress driver cannot do the joined delete. Two statements
		// in the transaction are all or nothing there.
		$failed = false === $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->comments} WHERE comment_ID IN ({$marks})", $ids ) ) || false === $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ({$marks})", $ids ) );
	} else {
		$failed = false === $wpdb->query( $wpdb->prepare( "DELETE c, m FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID WHERE c.comment_ID IN ({$marks}) AND @blueworx_comments_removal = %s", array_merge( $ids, array( (string) $mark ) ) ) );
	}

	if ( $failed ) {
		return new WP_Error( 'not_deleted', __( 'The saved comments could not be removed from the database yet.', 'blueworx-labs-wordpress' ) );
	}

	return true;
}

/**
 * Whether the database WordPress is running on is SQLite.
 *
 * Judged by the database object in use, not by a file the SQLite plugin may
 * have left behind: a site can fall back to MySQL with that file still there.
 *
 * @return bool
 */
function blueworx_comments_removal_is_sqlite() {
	global $wpdb;

	/**
	 * Filters whether the database is SQLite.
	 *
	 * @param bool $is_sqlite Whether it is.
	 */
	return (bool) apply_filters( 'blueworx_comments_removal_is_sqlite', $wpdb instanceof WP_SQLite_DB );
}

/**
 * Whether the comment tables can take a transaction back.
 *
 * Checking and deleting a batch as one step needs it. A table that cannot (the
 * old MyISAM kind) holds no lock and rolls nothing back, so nothing is deleted
 * from it. Both tables must be shown to be InnoDB: a check that fails, or that
 * misses a table, is not a yes. SQLite, which has no engines, is transactional
 * throughout and needs no check.
 *
 * @return bool
 */
function blueworx_comments_removal_tables_safe() {
	global $wpdb;

	if ( blueworx_comments_removal_is_sqlite() ) {
		return true;
	}

	$suppressed = $wpdb->suppress_errors( true );
	$engines    = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)', $wpdb->comments, $wpdb->commentmeta ) );
	$failed     = '' !== $wpdb->last_error;
	$wpdb->suppress_errors( $suppressed );

	if ( $failed || 2 !== count( $engines ) ) {
		return false;
	}

	foreach ( $engines as $engine ) {
		if ( 'innodb' !== strtolower( (string) $engine ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Gives the database connection this request is on a mark of its own, and says what it is.
 *
 * A transaction belongs to one connection. If WordPress reconnects, after a
 * connection that dropped, the locks and the half-done work are gone. The mark is
 * a random value kept in a session variable, which only this connection holds: a
 * new connection starts without it, even one the server gives the same number to,
 * as it can after a restart.
 *
 * @return string The mark, or an empty string when the connection could not be shown to hold it.
 */
function blueworx_comments_removal_mark_connection() {
	global $wpdb;

	$mark       = wp_generate_password( 32, false );
	$suppressed = $wpdb->suppress_errors( true );
	$wpdb->query( $wpdb->prepare( 'SET @blueworx_comments_removal = %s', $mark ) );
	$failed = '' !== $wpdb->last_error;
	$wpdb->suppress_errors( $suppressed );

	return ( ! $failed && blueworx_comments_removal_on_connection( $mark ) ) ? $mark : '';
}

/**
 * Whether this request is still on the connection that holds a mark.
 *
 * @param string $mark From blueworx_comments_removal_mark_connection().
 * @return bool
 */
function blueworx_comments_removal_on_connection( $mark ) {
	global $wpdb;

	if ( '' === $mark ) {
		return false;
	}

	$suppressed = $wpdb->suppress_errors( true );
	$held       = $wpdb->get_var( 'SELECT @blueworx_comments_removal' );
	$failed     = '' !== $wpdb->last_error;
	$wpdb->suppress_errors( $suppressed );

	return ! $failed && is_string( $held ) && hash_equals( $mark, $held );
}

/**
 * Takes the open transaction back, and makes sure it is over.
 *
 * A rollback that fails can leave the transaction open on this connection, and
 * anything read on it afterwards (a cache hook, say) would see the half-done
 * delete as if it were real. Then the connection is closed, which ends the
 * transaction on the server and takes back what it did, and a new one is opened.
 *
 * @return bool True when the transaction is over for certain.
 */
function blueworx_comments_removal_roll_back() {
	global $wpdb;

	if ( false !== $wpdb->query( 'ROLLBACK' ) ) {
		return true;
	}

	// SQLite runs in this process, with no connection to close: its transaction may still be open.
	if ( blueworx_comments_removal_is_sqlite() || ! $wpdb->close() ) {
		return false;
	}

	$wpdb->check_connection( false );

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
 * The private folder the copy is kept in, whether or not it exists yet.
 *
 * Outside the website's public files: a folder beside the site's own folder, in
 * Cloudways's private_html where the host gives one, unless the site names one
 * with the BLUEWORX_COMMENTS_BACKUP_DIR constant or the filter below. Worked out
 * the same way on every request, so the copy is always found again.
 *
 * @return string Folder path without a trailing slash.
 */
function blueworx_comments_removal_folder() {
	if ( defined( 'BLUEWORX_COMMENTS_BACKUP_DIR' ) && is_string( BLUEWORX_COMMENTS_BACKUP_DIR ) && '' !== BLUEWORX_COMMENTS_BACKUP_DIR ) {
		$folder = BLUEWORX_COMMENTS_BACKUP_DIR;
	} else {
		$above  = dirname( blueworx_comments_removal_slashes( ABSPATH ) );
		$folder = ( is_dir( $above . '/private_html' ) ? $above . '/private_html' : $above ) . '/blueworx-comments-backup';
	}

	/**
	 * Filters the private folder the comments copy is kept in.
	 *
	 * It must be outside the website's public files, or no copy is made there.
	 *
	 * @param string $folder Folder path.
	 */
	return blueworx_comments_removal_slashes( (string) apply_filters( 'blueworx_comments_backup_dir', $folder ) );
}

/**
 * A path with forward slashes and no slash at the end.
 *
 * @param string $path A path.
 * @return string
 */
function blueworx_comments_removal_slashes( $path ) {
	return rtrim( str_replace( '\\', '/', (string) $path ), '/' );
}

/**
 * The folder an earlier version kept the copy in, inside the uploads folder.
 *
 * @return string Folder path, or an empty string when there is no uploads folder.
 */
function blueworx_comments_removal_legacy_folder() {
	$uploads = wp_upload_dir( null, false );

	return empty( $uploads['basedir'] ) ? '' : blueworx_comments_removal_slashes( $uploads['basedir'] ) . '/blueworx-comments-backup';
}

/**
 * A path as the file system has it, links followed, for comparing one folder with another.
 *
 * @param string $path A path, which need not exist yet.
 * @return string
 */
function blueworx_comments_removal_real( $path ) {
	$path = blueworx_comments_removal_slashes( $path );
	$real = realpath( $path );

	if ( false === $real ) {
		$parent = realpath( dirname( $path ) );
		$real   = false === $parent ? $path : $parent . '/' . basename( $path );
	}

	$real = blueworx_comments_removal_slashes( $real );

	return 'Windows' === PHP_OS_FAMILY ? strtolower( $real ) : $real;
}

/**
 * Whether a folder is outside every folder the website serves.
 *
 * It must not be in or under WordPress's own folder, wp-content, the uploads
 * folder or the web server's document root. Where the document root is not known
 * (a command-line run) that cannot be shown, so only a folder the site named
 * itself, with BLUEWORX_COMMENTS_BACKUP_DIR, is taken.
 *
 * @param string $folder Folder path.
 * @return bool
 */
function blueworx_comments_removal_is_private( $folder ) {
	$docroot = isset( $_SERVER['DOCUMENT_ROOT'] ) ? (string) $_SERVER['DOCUMENT_ROOT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- A path the web server sets, only compared and never shown.

	if ( '' === $folder || ( '' === $docroot && ! defined( 'BLUEWORX_COMMENTS_BACKUP_DIR' ) ) ) {
		return false;
	}

	$uploads = wp_upload_dir( null, false );
	$public  = array( ABSPATH, $docroot, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '', empty( $uploads['basedir'] ) ? '' : $uploads['basedir'] );
	$folder  = blueworx_comments_removal_real( $folder );

	foreach ( $public as $root ) {
		if ( '' === (string) $root ) {
			continue;
		}

		$root = blueworx_comments_removal_real( $root );

		if ( $folder === $root || 0 === strpos( $folder . '/', $root . '/' ) ) {
			return false;
		}
	}

	return true;
}

/**
 * The private folder, made and closed to direct web access, for a copy.
 *
 * @return string|false Folder path without a trailing slash, or false when no private folder can be had.
 */
function blueworx_comments_removal_dir() {
	$dir = blueworx_comments_removal_folder();

	// Checked before the folder is made, and again after, when every link in its path can be followed.
	if ( ! blueworx_comments_removal_is_private( $dir ) || ! wp_mkdir_p( $dir ) || ! blueworx_comments_removal_is_private( $dir ) ) {
		return false;
	}

	$guards = array(
		'index.php' => "<?php\n// Silence is golden.\n",
		'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
	);

	foreach ( $guards as $name => $contents ) {
		if ( ! file_exists( $dir . '/' . $name ) ) {
			file_put_contents( $dir . '/' . $name, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A two-line guard file in our own folder.
		}
	}

	return $dir;
}

/**
 * Moves a copy an earlier version left in the uploads folder into the private folder.
 *
 * Copied under a temporary name, checked to be the same to the byte, given its
 * own name in one step, and only then taken out of the uploads folder. A move cut
 * off part way leaves the original where it was, so nothing is lost.
 *
 * @param string $old  The copy in the uploads folder.
 * @param string $name Its file name.
 * @return string Where the copy is now: the private folder, or where it was when it could not be moved.
 */
function blueworx_comments_removal_move_in( $old, $name ) {
	$dir = blueworx_comments_removal_dir();

	if ( ! $dir ) {
		return $old;
	}

	$new  = $dir . '/' . $name;
	$part = $dir . '/.' . $name . '.part';

	if ( ! copy( $old, $part ) || hash_file( 'sha256', $old ) !== hash_file( 'sha256', $part ) || ! rename( $part, $new ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Within our own folder.
		if ( file_exists( $part ) ) {
			wp_delete_file( $part );
		}

		return $old;
	}

	wp_delete_file( $old );

	return $new;
}

/**
 * The kinds of comment the removal covers.
 *
 * Only what people write on a post. Other plugins keep their own records as
 * comments (WooCommerce order notes and product reviews, logs and notes), and
 * the block editor keeps its private notes there too. Those are not comments on
 * a page and must not be deleted.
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
 * How many comments are handled at a time. They are read and saved, or checked and deleted, together.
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
 * How many seconds one request works at the removal before it hands on.
 *
 * Short on purpose: a host that cuts a long request off never gets one.
 *
 * @return int
 */
function blueworx_comments_removal_time_budget() {
	/**
	 * Filters how many seconds one request spends on the removal.
	 *
	 * @param int $seconds Seconds.
	 */
	return max( 0, (int) apply_filters( 'blueworx_comments_removal_time_budget', 10 ) );
}

/**
 * The size of the saved file now, never from a size looked up earlier in the same request.
 *
 * @param string $path File path.
 * @return int
 */
function blueworx_comments_removal_size( $path ) {
	clearstatcache( true, $path );

	return (int) filesize( $path );
}

/**
 * Opens the saved file for reading at a byte position.
 *
 * @param string $path   File path.
 * @param int    $offset Where to start.
 * @return resource|false
 */
function blueworx_comments_removal_open( $path, $offset ) {
	clearstatcache( true, $path );

	$handle = fopen( $path, 'r' );

	if ( ! $handle ) {
		return false;
	}

	if ( 0 !== fseek( $handle, $offset ) ) {
		fclose( $handle );
		return false;
	}

	return $handle;
}

/**
 * Reads the start of a saved file: the guard line, then the header row.
 *
 * A copy made by an earlier version has every column but the last, the
 * fingerprint. Its deleting is carried on all the same: see
 * blueworx_comments_removal_matches().
 *
 * @param string $path File path.
 * @return array|false [ how many columns, the byte where the comments start ], or false when it is not a file this code wrote.
 */
function blueworx_comments_removal_head( $path ) {
	$handle = blueworx_comments_removal_open( $path, 0 );

	if ( ! $handle ) {
		return false;
	}

	$head = false;

	if ( BLUEWORX_COMMENTS_REMOVAL_GUARD === fread( $handle, strlen( BLUEWORX_COMMENTS_REMOVAL_GUARD ) ) ) {
		$header = fgetcsv( $handle, 0, ',', '"', '' );
		$names  = blueworx_comments_removal_columns();

		// The header starts with the byte-order mark that makes a spreadsheet read it as UTF-8.
		$names[0] = "\xEF\xBB\xBF" . $names[0];

		if ( $names === $header || array_slice( $names, 0, -1 ) === $header ) {
			$head = array( count( $header ), (int) ftell( $handle ) );
		}
	}

	fclose( $handle );

	return $head;
}

/**
 * Whether the start of the saved file is as this version writes it: the guard line, then the header row.
 *
 * @param string $path File path.
 * @return bool
 */
function blueworx_comments_removal_head_ok( $path ) {
	$head = blueworx_comments_removal_head( $path );

	return $head && count( blueworx_comments_removal_columns() ) === $head[0];
}

/**
 * Whether a comment as it is now is exactly the one in the saved file.
 *
 * A row this version wrote carries a fingerprint of the comment as it was in the
 * database, so the match is exact. A row an earlier version wrote has no
 * fingerprint, and its spreadsheet-safe cells read "-draft" and "'-draft" the
 * same. Such a row matches only when every cell is the same and none could stand
 * for two different values, so an edit made since can never be taken for no edit.
 *
 * @param object $now   The comment, read now, with its post's title.
 * @param array  $cells The comment's row in the file.
 * @return bool
 */
function blueworx_comments_removal_matches( $now, $cells ) {
	$current = blueworx_comments_removal_cells( $now );

	if ( count( $cells ) === count( $current ) ) {
		return $current === $cells;
	}

	array_pop( $current );

	if ( $current !== $cells ) {
		return false;
	}

	foreach ( $cells as $cell ) {
		$cell = (string) $cell;

		if ( strlen( $cell ) > 1 && "'" === $cell[0] && false !== strpos( "=+-@\t\r", $cell[1] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Carries on a removal the first version of this code began, in today's steps.
 *
 * That version checked its whole copy, marked the record "saved" with the
 * file's fingerprint, and began deleting. Its copy is checked against that
 * fingerprint again, and the deleting goes on from the start of the file, where
 * comments already gone are passed over. A record it left before the copy was
 * checked has deleted nothing, and is begun again by the saving step.
 *
 * @param array $record The stored record.
 * @return array|WP_Error The record, in today's steps, or why no more will be deleted.
 */
function blueworx_comments_removal_upgrade( $record ) {
	if ( isset( $record['stage'] ) || empty( $record['saved'] ) || blueworx_comments_removal_record_complete( $record ) ) {
		return $record;
	}

	$path = blueworx_comments_removal_path( isset( $record['file'] ) ? $record['file'] : '' );
	$head = '' === $path ? false : blueworx_comments_removal_head( $path );

	if ( ! $head || empty( $record['hash'] ) || ! hash_equals( (string) $record['hash'], (string) hash_file( 'sha256', $path ) ) ) {
		return new WP_Error( 'not_verified', __( 'The saved copy of the comments does not match what was saved, so no more were deleted.', 'blueworx-labs-wordpress' ) );
	}

	$record = array_merge(
		$record,
		array(
			'stage'   => 'deleting',
			'start'   => $head[1],
			'offset'  => $head[1],
			'bytes'   => blueworx_comments_removal_size( $path ),
			'last'    => 0,
			'written' => (int) $record['count'],
			'kept'    => 0,
		)
	);
	unset( $record['saved'], $record['hash'] );

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	return $record;
}

/**
 * Reads the ids of the next comments from the saved file, holding one row at a time.
 *
 * @param resource $handle Handle from blueworx_comments_removal_open().
 * @param int      $max    The most to read.
 * @return int[]|false The ids; false when a row is not the shape this code writes.
 */
function blueworx_comments_removal_read_ids( $handle, $max ) {
	$ids   = array();
	$width = count( blueworx_comments_removal_columns() );
	$taken = 0;

	while ( $taken < $max ) {
		$cells = fgetcsv( $handle, 0, ',', '"', '' );

		if ( false === $cells ) {
			break;
		}

		if ( array( null ) === $cells ) {
			continue;
		}

		if ( count( $cells ) !== $width ) {
			return false;
		}

		$ids[] = (int) $cells[0];
		++$taken;
		unset( $cells );
	}

	return $ids;
}

/**
 * Reads the next comments from the saved file.
 *
 * @param resource $handle Handle from blueworx_comments_removal_open().
 * @param int      $max    The most to read.
 * @param int      $width  How many cells a row has: see blueworx_comments_removal_head(). Today's width when not given.
 * @return array[]|false A list of rows, each a list of cells; false when a row is not that shape.
 */
function blueworx_comments_removal_read_rows( $handle, $max, $width = 0 ) {
	$rows  = array();
	$width = $width ? (int) $width : count( blueworx_comments_removal_columns() );
	$taken = 0;

	while ( $taken < $max ) {
		$cells = fgetcsv( $handle, 0, ',', '"', '' );

		if ( false === $cells ) {
			break;
		}

		if ( array( null ) === $cells ) {
			continue;
		}

		if ( count( $cells ) !== $width ) {
			return false;
		}

		$rows[] = $cells;
		++$taken;
	}

	return $rows;
}

/**
 * Reads one comment, with its post's title, for the file.
 *
 * @param int $id Comment id.
 * @return object|null The comment, with its post's title and id; null when it is gone or could not be read (see $wpdb->last_error).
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
 * Of some comment ids, which are still in scope for the removal.
 *
 * @param int[] $ids  Comment ids.
 * @param bool  $lock Whether to lock the rows until the transaction ends.
 * @return array|false The ids that are, as the keys of an array; false when the database could not be read.
 */
function blueworx_comments_removal_in_scope( $ids, $lock = false ) {
	global $wpdb;

	list( $where, $values ) = blueworx_comments_removal_scope();

	$ids   = array_values( array_map( 'intval', $ids ) );
	$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$found = $wpdb->get_col( $wpdb->prepare( "SELECT c.comment_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID IN ({$marks}) AND {$where}" . ( $lock ? ' FOR UPDATE' : '' ), array_merge( $ids, $values ) ) );

	if ( '' !== $wpdb->last_error ) {
		return false;
	}

	return array_flip( array_map( 'intval', (array) $found ) );
}

/**
 * Removes a copy that was never finished, so no half of one is left lying about.
 *
 * @param array $record The stored record.
 * @return void
 */
function blueworx_comments_removal_forget_file( $record ) {
	$path = isset( $record['file'] ) ? blueworx_comments_removal_path( $record['file'], false ) : '';

	if ( '' !== $path ) {
		wp_delete_file( $path );
	}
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
 * Gets a copy that failed its check out of the way, so the next visit starts again.
 *
 * @param array $record The stored record.
 * @return WP_Error
 */
function blueworx_comments_removal_not_verified( $record ) {
	blueworx_comments_removal_forget_file( $record );
	delete_option( BLUEWORX_COMMENTS_REMOVED_OPTION );

	return new WP_Error( 'not_verified', __( 'The saved copy of the comments could not be checked against the comments, so none were deleted.', 'blueworx-labs-wordpress' ) );
}

/**
 * Step 1: writes the copy, a batch at a time, until the time is up or every comment is in it.
 *
 * @param array  $record   The stored record, or an empty array when there is none.
 * @param string $token    Lock token; empty to skip the lock check.
 * @param float  $deadline When to hand on, as microtime(true).
 * @return array|WP_Error The record, still going or ready to check, or why it stopped.
 */
function blueworx_comments_removal_save_step( $record, $token, $deadline ) {
	global $wpdb;

	$path = '';

	// A copy an earlier request began: cut back to what the record says is whole. Nothing has been
	// deleted yet, so a copy that is not as the record says is thrown away and begun again.
	if ( ! empty( $record['file'] ) && isset( $record['stage'] ) && 'saving' === $record['stage'] ) {
		$path  = blueworx_comments_removal_path( $record['file'] );
		$bytes = isset( $record['bytes'] ) ? (int) $record['bytes'] : -1;

		if ( '' !== $path ) {
			clearstatcache( true, $path );
			$size = (int) filesize( $path );

			if ( $bytes < 0 || $size < $bytes ) {
				$path = '';
			} elseif ( $size > $bytes ) {
				$cut = fopen( $path, 'r+' );
				$ok  = $cut && ftruncate( $cut, $bytes );

				if ( $cut ) {
					fclose( $cut );
				}

				clearstatcache( true, $path );
				$path = ( $ok && blueworx_comments_removal_size( $path ) === $bytes ) ? $path : '';
			}

			// A copy an earlier version began has the columns of that version: begun again in today's.
			$path = ( '' !== $path && blueworx_comments_removal_head_ok( $path ) ) ? $path : '';
		}
	}

	if ( '' === $path ) {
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
			return new WP_Error( 'no_folder', __( 'No private folder outside the website could be made for the copy of the comments, so none were removed and comments stay hidden. Name one with the BLUEWORX_COMMENTS_BACKUP_DIR constant in wp-config.php.', 'blueworx-labs-wordpress' ) );
		}

		$name = 'comments-' . gmdate( 'Y-m-d-His' ) . '-' . wp_generate_password( 16, false ) . '.csv.php';
		$path = $dir . '/' . $name;
		$head = BLUEWORX_COMMENTS_REMOVAL_GUARD . "\xEF\xBB\xBF" . blueworx_comments_removal_csv( blueworx_comments_removal_columns() );

		if ( strlen( $head ) !== file_put_contents( $path, $head ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Our own file in our own uploads folder.
			wp_delete_file( $path );
			return new WP_Error( 'no_file', __( 'The comments file could not be created.', 'blueworx-labs-wordpress' ) );
		}

		$record = array(
			'count'     => 0,
			'file'      => $name,
			'time'      => time(),
			'dismissed' => false,
			'complete'  => false,
			'stage'     => 'saving',
			'start'     => strlen( $head ),
			'bytes'     => strlen( $head ),
			'last'      => 0,
			'written'   => 0,
		);

		if ( ! blueworx_comments_removal_store( $record ) ) {
			wp_delete_file( $path );
			return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
		}
	}

	$file = fopen( $path, 'a' );

	if ( ! $file ) {
		return new WP_Error( 'no_file', __( 'The comments file could not be opened.', 'blueworx-labs-wordpress' ) );
	}

	list( $where, $values ) = blueworx_comments_removal_scope();

	$sql = "SELECT c.comment_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID > %d AND {$where} ORDER BY c.comment_ID ASC LIMIT " . blueworx_comments_removal_batch_size();

	while ( true ) {
		if ( ! blueworx_comments_removal_still_mine( $token ) ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
		}

		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( (int) $record['last'] ), $values ) ) ) );

		// A list that could not be read is not an empty list: stop, and try again next visit.
		if ( '' !== $wpdb->last_error ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'not_read', __( 'The comments could not be listed from the database.', 'blueworx-labs-wordpress' ) );
		}

		// Every comment is in the file: it is ready to be checked.
		if ( ! $ids ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.

			// Every comment gone between the count and the copy: nothing to save.
			if ( ! (int) $record['written'] ) {
				wp_delete_file( $path );
				return blueworx_comments_removal_finish_empty();
			}

			$record['stage']         = 'verifying';
			$record['verify_offset'] = (int) $record['start'];
			$record['verify_after']  = 0;
			$record['verified']      = 0;

			if ( ! blueworx_comments_removal_store( $record ) ) {
				return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
			}

			return $record;
		}

		$chunk   = '';
		$written = 0;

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

			$chunk .= blueworx_comments_removal_line( $row );
			++$written;
			unset( $row );
		}

		// Whole batches only: what is not written and flushed in full is cut off again.
		if ( '' !== $chunk && ( strlen( $chunk ) !== fwrite( $file, $chunk ) || ! fflush( $file ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See above.
			ftruncate( $file, (int) $record['bytes'] );
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'not_saved', __( 'The comments could not be saved to the file.', 'blueworx-labs-wordpress' ) );
		}

		$record['last']    = max( $ids );
		$record['bytes']   = (int) $record['bytes'] + strlen( $chunk );
		$record['written'] = (int) $record['written'] + $written;
		$record['time']    = time();
		unset( $chunk );

		if ( ! blueworx_comments_removal_store( $record ) ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
		}

		if ( microtime( true ) >= $deadline ) {
			fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
			return $record;
		}
	}
}

/**
 * Step 2: reads the finished file back from the disk and checks every comment is in it.
 *
 * Done a thousand comments at a time, the place kept in the record, so a site with
 * a great many comments never has one request that must read them all. File and
 * database are walked together in id order: every comment in scope, up to the last
 * one saved, must be in the file, and the file must hold what was saved and nothing else.
 *
 * @param array  $record   The stored record.
 * @param string $token    Lock token; empty to skip the lock check.
 * @param float  $deadline When to hand on, as microtime(true).
 * @return array|WP_Error The record, still checking or ready for deleting, or why nothing will be deleted.
 */
function blueworx_comments_removal_verify_step( $record, $token, $deadline ) {
	global $wpdb;

	$path   = blueworx_comments_removal_path( isset( $record['file'] ) ? $record['file'] : '' );
	$handle = ( '' !== $path && blueworx_comments_removal_size( $path ) === (int) $record['bytes'] && blueworx_comments_removal_head_ok( $path ) ) ? blueworx_comments_removal_open( $path, (int) $record['verify_offset'] ) : false;

	if ( ! $handle ) {
		return blueworx_comments_removal_not_verified( $record );
	}

	list( $where, $values ) = blueworx_comments_removal_scope();

	$sql = "SELECT c.comment_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE c.comment_ID > %d AND c.comment_ID <= %d AND {$where} ORDER BY c.comment_ID ASC LIMIT 1000";

	while ( true ) {
		if ( ! blueworx_comments_removal_still_mine( $token ) ) {
			fclose( $handle );
			return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
		}

		$read   = blueworx_comments_removal_read_ids( $handle, 1000 );
		$offset = ftell( $handle );
		$from   = (int) $record['verify_after'];
		$ids    = array();
		$prev   = $from;

		// Each comment once, and in the order they were written.
		foreach ( (array) $read as $id ) {
			if ( $id <= $prev ) {
				$read = false;
				break;
			}

			$prev  = $id;
			$ids[] = $id;
		}

		if ( false === $read ) {
			fclose( $handle );
			return blueworx_comments_removal_not_verified( $record );
		}

		// Every comment in scope between the last place checked and the last one in this part of the file is in it.
		// At the end of the file that is everything up to the last one saved.
		$upper = $ids ? $prev : (int) $record['last'];
		$known = array_flip( $ids );

		while ( $from < $upper ) {
			$listed = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $from, $upper ), $values ) ) ) );

			if ( '' !== $wpdb->last_error ) {
				fclose( $handle );
				return new WP_Error( 'not_read', __( 'The comments could not be listed from the database.', 'blueworx-labs-wordpress' ) );
			}

			if ( ! $listed ) {
				break;
			}

			foreach ( $listed as $id ) {
				if ( ! isset( $known[ $id ] ) ) {
					fclose( $handle );
					return blueworx_comments_removal_not_verified( $record );
				}
			}

			$from = max( $listed );
		}

		$record['verify_after']  = max( $upper, (int) $record['verify_after'] );
		$record['verify_offset'] = $offset;
		$record['verified']      = (int) $record['verified'] + count( $ids );

		// The end of the file: it must be the end that was saved, with every comment that was saved.
		if ( ! $ids ) {
			fclose( $handle );

			if ( $offset !== (int) $record['bytes'] || (int) $record['verified'] !== (int) $record['written'] ) {
				return blueworx_comments_removal_not_verified( $record );
			}

			// Checked. From here the copy is the one thing the deleting goes by.
			$record['stage']  = 'deleting';
			$record['offset'] = (int) $record['start'];
			$record['kept']   = 0;
			unset( $record['verify_offset'], $record['verify_after'], $record['verified'] );

			if ( ! blueworx_comments_removal_store( $record ) ) {
				return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
			}

			return $record;
		}

		if ( ! blueworx_comments_removal_store( $record ) ) {
			fclose( $handle );
			return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
		}

		if ( microtime( true ) >= $deadline ) {
			fclose( $handle );
			return $record;
		}
	}
}

/**
 * Checks and deletes one batch of comments, as one transaction.
 *
 * The comments are locked first, then each is read as it is now and compared with
 * the copy, then the ones that still match are deleted, and only then is it all
 * made final. Nothing can change a comment between the check and the delete, and
 * a failed delete takes the whole batch back, comments and their meta together.
 *
 * @param array[] $rows The batch from the file: cells by comment id.
 * @return int|WP_Error How many were left because they changed or left the scope, or why nothing was deleted.
 */
function blueworx_comments_removal_delete_batch( $rows ) {
	global $wpdb;

	$ids   = array_keys( $rows );
	$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$fail  = new WP_Error( 'not_read', __( 'The comments could not be read from the database.', 'blueworx-labs-wordpress' ) );

	// SQLite runs in this process, with no connection to lose or replace, and no session variables to mark one with.
	$sqlite = blueworx_comments_removal_is_sqlite();

	// Marked before the transaction begins, so a connection replaced at any point after this is noticed.
	$mark = $sqlite ? '' : blueworx_comments_removal_mark_connection();

	// Without the mark a replaced connection would go unseen.
	if ( '' === $mark && ! $sqlite ) {
		return new WP_Error( 'not_deleted', __( 'The saved comments could not be removed from the database yet.', 'blueworx-labs-wordpress' ) );
	}

	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return new WP_Error( 'not_deleted', __( 'The saved comments could not be removed from the database yet.', 'blueworx-labs-wordpress' ) );
	}

	$in_scope = blueworx_comments_removal_in_scope( $ids, true );

	// Locks the comments' meta too, so nothing is added to a comment that is about to go.
	$wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->commentmeta} WHERE comment_id IN ({$marks}) FOR UPDATE", $ids ) );

	if ( false === $in_scope || '' !== $wpdb->last_error ) {
		blueworx_comments_removal_roll_back();
		return $fail;
	}

	$delete = array();
	$kept   = 0;

	foreach ( $rows as $id => $cells ) {
		$now = blueworx_comments_removal_fetch( $id );

		if ( ! $now ) {
			// A read that failed is not a comment that is gone.
			if ( '' !== $wpdb->last_error ) {
				blueworx_comments_removal_roll_back();
				return $fail;
			}

			continue;
		}

		if ( isset( $in_scope[ $id ] ) && blueworx_comments_removal_matches( $now, $cells ) ) {
			$delete[] = $id;
		} else {
			++$kept;
		}
	}

	// A connection that was replaced since the comments were locked has lost the locks: nothing is deleted on it.
	// Taken back all the same, in case the check failed on the same connection and the transaction is still open.
	if ( ! $sqlite && ! blueworx_comments_removal_on_connection( $mark ) ) {
		blueworx_comments_removal_roll_back();
		return new WP_Error( 'not_deleted', __( 'The database connection changed part way, so nothing was deleted yet.', 'blueworx-labs-wordpress' ) );
	}

	if ( $delete ) {
		$deleted = blueworx_comments_removal_delete( $delete, $mark );

		if ( is_wp_error( $deleted ) ) {
			blueworx_comments_removal_roll_back();
			return $deleted;
		}
	}

	if ( false === $wpdb->query( 'COMMIT' ) ) {
		// Over for certain first, so nothing the cache clearing sets off can read, and keep, a list with the
		// delete half done. A commit whose reply was lost may have gone through: the comments then leave the
		// cache either way. Should the transaction still be open, the cache is left alone: nothing was made final.
		if ( blueworx_comments_removal_roll_back() ) {
			clean_comment_cache( $delete );
		}

		return new WP_Error( 'not_deleted', __( 'The saved comments could not be removed from the database yet.', 'blueworx-labs-wordpress' ) );
	}

	// The commit went through, so the comments may be gone: out of the cache, whatever else happens next.
	clean_comment_cache( $delete );

	// A connection replaced by now may have lost the delete. The batch is looked at again next time,
	// and a comment that is gone is passed over, so nothing is lost or counted twice.
	if ( ! $sqlite && ! blueworx_comments_removal_on_connection( $mark ) ) {
		return new WP_Error( 'not_deleted', __( 'The database connection changed part way, so the removal is checked again at the next visit.', 'blueworx-labs-wordpress' ) );
	}

	return $kept;
}

/**
 * Step 3: deletes the comments in the checked copy, a batch at a time.
 *
 * A comment goes only if it is still in scope and still exactly as it is in the
 * file. One that was edited, or moved to a kept post type, since the copy was
 * made is left, because the file does not hold what it is now. The file must be
 * whole, as long as it was when it was checked, at every step and at its end.
 *
 * @param array  $record   The stored record.
 * @param string $token    Lock token; empty to skip the lock check.
 * @param float  $deadline When to hand on, as microtime(true).
 * @return array|WP_Error The record, still going or ready for the recount, or why it stopped.
 */
function blueworx_comments_removal_delete_step( $record, $token, $deadline ) {
	$path   = blueworx_comments_removal_path( isset( $record['file'] ) ? $record['file'] : '' );
	$bytes  = (int) $record['bytes'];
	$head   = '' === $path ? false : blueworx_comments_removal_head( $path );
	$handle = ( $head && blueworx_comments_removal_size( $path ) === $bytes ) ? blueworx_comments_removal_open( $path, (int) $record['offset'] ) : false;
	$short  = new WP_Error( 'not_verified', __( 'The saved copy of the comments cannot be found, or is not whole, so no more were deleted.', 'blueworx-labs-wordpress' ) );

	if ( ! $handle ) {
		return $short;
	}

	if ( ! blueworx_comments_removal_tables_safe() ) {
		fclose( $handle );
		return new WP_Error( 'not_safe', __( 'The comment tables of this database cannot take a change back, so no comments were deleted. Comments stay hidden.', 'blueworx-labs-wordpress' ) );
	}

	while ( true ) {
		if ( ! blueworx_comments_removal_still_mine( $token ) ) {
			fclose( $handle );
			return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
		}

		$list   = blueworx_comments_removal_read_rows( $handle, blueworx_comments_removal_batch_size(), $head[0] );
		$offset = ftell( $handle );

		if ( false === $list ) {
			fclose( $handle );
			return $short;
		}

		// The end of the file must be the end that was checked: a file cut short is not a finished one.
		if ( ! $list ) {
			fclose( $handle );

			if ( $offset !== $bytes ) {
				return $short;
			}

			break;
		}

		$rows = array();

		foreach ( $list as $cells ) {
			$rows[ (int) $cells[0] ] = $cells;
		}

		$kept = blueworx_comments_removal_delete_batch( $rows );

		if ( is_wp_error( $kept ) ) {
			fclose( $handle );
			return $kept;
		}

		$record['kept']   = (int) $record['kept'] + $kept;
		$record['offset'] = $offset;

		if ( ! blueworx_comments_removal_store( $record ) ) {
			fclose( $handle );
			return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
		}

		if ( microtime( true ) >= $deadline ) {
			fclose( $handle );
			return $record;
		}
	}

	$record['stage']         = 'recounting';
	$record['recount_after'] = 0;

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	return $record;
}

/**
 * Step 4: brings the comment counts of existing posts up to date, a few at a time, and finishes.
 *
 * The posts' own comment setting is left as it is, so turning "Comments
 * disabled" off puts them back as they were: while it is on, comments are held
 * closed on the way out, not by rewriting every post. Posts of the types whose
 * comments are kept (SureDash's, the shop's) are not touched. Each post's count
 * is worked out by WordPress itself, from the comments that remain.
 *
 * @param array  $record   The stored record.
 * @param string $token    Lock token; empty to skip the lock check.
 * @param float  $deadline When to hand on, as microtime(true).
 * @return array|WP_Error The record, still recounting or finished, or why it stopped.
 */
function blueworx_comments_removal_recount_step( $record, $token, $deadline ) {
	global $wpdb;

	$types    = blueworx_comments_removal_keep_post_types();
	$post_sql = "SELECT ID FROM {$wpdb->posts} WHERE comment_count > 0 AND ID > %d";
	$args     = array();

	if ( $types ) {
		$post_sql .= ' AND post_type NOT IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$args      = $types;
	}

	while ( true ) {
		if ( ! blueworx_comments_removal_still_mine( $token ) ) {
			return new WP_Error( 'lock_lost', __( 'Another request took over the removal.', 'blueworx-labs-wordpress' ) );
		}

		$post_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $post_sql . ' ORDER BY ID ASC LIMIT ' . blueworx_comments_removal_batch_size(), array_merge( array( (int) $record['recount_after'] ), $args ) ) ) );

		if ( '' !== $wpdb->last_error ) {
			return new WP_Error( 'not_read', __( 'The posts could not be listed from the database.', 'blueworx-labs-wordpress' ) );
		}

		if ( ! $post_ids ) {
			break;
		}

		foreach ( $post_ids as $post_id ) {
			wp_update_comment_count_now( $post_id );
		}

		$record['recount_after'] = max( $post_ids );

		if ( ! blueworx_comments_removal_store( $record ) ) {
			return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
		}

		if ( microtime( true ) >= $deadline ) {
			return $record;
		}
	}

	wp_cache_delete( 'comments-0', 'counts' );

	// The copy is what the notice and the download offer: it must still be the one that was checked.
	$path = blueworx_comments_removal_path( isset( $record['file'] ) ? $record['file'] : '' );

	if ( '' === $path || blueworx_comments_removal_size( $path ) !== (int) $record['bytes'] ) {
		return new WP_Error( 'not_verified', __( 'The saved copy of the comments cannot be found, or is not whole, so the removal was not marked as finished.', 'blueworx-labs-wordpress' ) );
	}

	$record['count']    = max( 0, (int) $record['written'] - (int) $record['kept'] );
	$record['time']     = time();
	$record['complete'] = true;
	unset( $record['stage'], $record['start'], $record['bytes'], $record['last'], $record['written'], $record['offset'], $record['kept'], $record['recount_after'] );

	if ( ! blueworx_comments_removal_store( $record ) ) {
		return new WP_Error( 'not_saved', __( 'The removal could not be recorded.', 'blueworx-labs-wordpress' ) );
	}

	return $record;
}

/**
 * Does one short piece of the removal, and says where it has got to.
 *
 * Call it again, from a later request, until the record it gives back is complete.
 * The steps follow one another in a fixed order: saving, checking, deleting, recounting.
 *
 * @param string $token Lock token from blueworx_comments_removal_lock(); empty to skip the lock check.
 * @return array|WP_Error The record, finished or not, or why it stopped.
 */
function blueworx_comments_removal_run( $token = '' ) {
	$record = blueworx_comments_removal_stored();
	$record = blueworx_comments_removal_upgrade( is_array( $record ) ? $record : array() );

	if ( is_wp_error( $record ) ) {
		return $record;
	}

	wp_raise_memory_limit( 'admin' );

	$deadline = microtime( true ) + blueworx_comments_removal_time_budget();
	$steps    = array(
		'saving'     => 'blueworx_comments_removal_save_step',
		'verifying'  => 'blueworx_comments_removal_verify_step',
		'deleting'   => 'blueworx_comments_removal_delete_step',
		'recounting' => 'blueworx_comments_removal_recount_step',
	);

	while ( true ) {
		$stage  = isset( $record['stage'] ) ? $record['stage'] : 'saving';
		$record = call_user_func( $steps[ isset( $steps[ $stage ] ) ? $stage : 'saving' ], $record, $token, $deadline );

		// Stopped, finished, or out of time part way through a step: hand on.
		if ( is_wp_error( $record ) || blueworx_comments_removal_record_complete( $record ) || ! isset( $record['stage'] ) || $stage === $record['stage'] ) {
			return $record;
		}
	}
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
 * Takes the lock that keeps two requests from running the removal at once.
 *
 * A lock that has not been renewed for fifteen minutes is from a request that
 * died, and is taken over.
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
 * Confirms this request still holds the lock, and shows it is still working.
 *
 * One statement does both, so there is no gap between looking and renewing for
 * another request to take the lock in. The new value always differs from the
 * old, so the database reports a change only when the lock is this request's.
 * Asked before every batch: a request that stalled, and had its lock taken over,
 * stops the moment it wakes instead of carrying on beside the new one.
 *
 * @param string $token Token from blueworx_comments_removal_lock(); empty for none.
 * @return bool True when the lock is still this request's.
 */
function blueworx_comments_removal_still_mine( $token ) {
	global $wpdb;

	if ( '' === $token ) {
		return true;
	}

	static $last_stamp = 0.0;

	$last_stamp = max( microtime( true ), $last_stamp + 0.000001 );

	return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", sprintf( '%F', $last_stamp ) . ':' . $token, BLUEWORX_COMMENTS_REMOVAL_LOCK, '%:' . $wpdb->esc_like( $token ) ) );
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
 * Does one short piece of the removal under the lock, and arranges for the next.
 *
 * @return void
 */
function blueworx_comments_removal_work() {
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

	// If this request is cut off, a scheduled task still picks the work up.
	wp_clear_scheduled_hook( BLUEWORX_COMMENTS_REMOVAL_CRON );
	wp_schedule_single_event( time() + 60, BLUEWORX_COMMENTS_REMOVAL_CRON );

	ignore_user_abort( true );

	$result = blueworx_comments_removal_run( $token );

	blueworx_comments_removal_unlock( $token );

	if ( is_wp_error( $result ) ) {
		if ( 'lock_lost' === $result->get_error_code() ) {
			return;
		}

		// A failure waits for the next admin visit, so it is not tried again every minute.
		wp_clear_scheduled_hook( BLUEWORX_COMMENTS_REMOVAL_CRON );
		set_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR, $result->get_error_message(), DAY_IN_SECONDS );
		return;
	}

	delete_transient( BLUEWORX_COMMENTS_REMOVAL_ERROR );

	wp_clear_scheduled_hook( BLUEWORX_COMMENTS_REMOVAL_CRON );

	// Not finished: the next piece follows soon.
	if ( ! blueworx_comments_removal_record_complete( $result ) ) {
		wp_schedule_single_event( time() + 10, BLUEWORX_COMMENTS_REMOVAL_CRON );
	}
}

/**
 * Runs the first piece of the removal when an administrator opens the admin.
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

	blueworx_comments_removal_work();
}

/**
 * Carries on a removal that an administrator started and a request did not finish.
 *
 * Never starts one: with no record, nothing happens.
 *
 * @return void
 */
function blueworx_comments_removal_cron() {
	$record = blueworx_comments_removal_stored();

	if ( ! is_array( $record ) || blueworx_comments_removal_record_complete( $record ) ) {
		return;
	}

	blueworx_comments_removal_work();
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
 * another file. A copy still in the uploads folder, where an earlier version kept
 * it, is moved into the private folder first.
 *
 * @param mixed $name Recorded file name.
 * @param bool  $move Whether to move a copy found in the uploads folder.
 * @return string Path, or '' when the name or the file is not valid.
 */
function blueworx_comments_removal_path( $name, $move = true ) {
	if ( ! is_string( $name ) || ! preg_match( '/^comments-\d{4}-\d{2}-\d{2}-\d{6}-[A-Za-z0-9]{16}\.csv\.php$/', $name ) ) {
		return '';
	}

	$path = blueworx_comments_removal_folder() . '/' . $name;

	if ( is_file( $path ) ) {
		return $path;
	}

	$legacy = blueworx_comments_removal_legacy_folder();
	$old    = '' === $legacy ? '' : $legacy . '/' . $name;

	if ( '' === $old || ! is_file( $old ) ) {
		return '';
	}

	return $move ? blueworx_comments_removal_move_in( $old, $name ) : $old;
}

/**
 * Whether a finished copy is there to download.
 *
 * @return bool
 */
function blueworx_comments_removal_has_copy() {
	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );

	return blueworx_comments_removal_record_complete( $record ) && isset( $record['file'] ) && '' !== blueworx_comments_removal_path( $record['file'] );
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
 * Lists the screen that always offers the saved copy, while there is one.
 *
 * Under Tools, for an administrator. It stays, whatever the notice or the
 * "Comments disabled" switch does, so the copy never ends up out of reach.
 *
 * @return void
 */
function blueworx_comments_removal_menu() {
	if ( ! blueworx_comments_removal_has_copy() ) {
		return;
	}

	add_management_page(
		__( 'Comments backup', 'blueworx-labs-wordpress' ),
		__( 'Comments backup', 'blueworx-labs-wordpress' ),
		'manage_options',
		BLUEWORX_COMMENTS_BACKUP_PAGE,
		'blueworx_comments_removal_render_page'
	);
}

/**
 * Draws the screen that offers the saved copy.
 *
 * @return void
 */
function blueworx_comments_removal_render_page() {
	$record = get_option( BLUEWORX_COMMENTS_REMOVED_OPTION );

	blueworx_open_admin_page(
		array(
			'title' => __( 'Comments backup', 'blueworx-labs-wordpress' ),
			'lede'  => __( 'A copy of the comments this site had before comments were switched off.', 'blueworx-labs-wordpress' ),
		)
	);

	$body = '<p>' . esc_html( blueworx_comments_removal_message( is_array( $record ) ? $record : array( 'count' => 0 ) ) ) . ' ' . esc_html__( 'It holds names, email addresses and IP addresses, so keep it somewhere private.', 'blueworx-labs-wordpress' ) . '</p>';

	// Not wp_kses(): the card and button are built by the design system helpers, which escape everything they emit.
	echo blueworx_ds_card( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array(
			'title'   => __( 'Saved copy', 'blueworx-labs-wordpress' ),
			'body'    => $body,
			'actions' => blueworx_ds_button(
				array(
					'label'   => __( 'Download the copy', 'blueworx-labs-wordpress' ),
					'variant' => 'primary',
					'size'    => 'sm',
					'icon'    => 'download',
					'href'    => blueworx_comments_removal_download_url(),
				)
			),
		)
	);

	blueworx_close_admin_page();
}

/**
 * What the notice says, as plain text.
 *
 * @param array $record The stored record.
 * @return string
 */
function blueworx_comments_removal_message( $record ) {
	$count = isset( $record['count'] ) ? (int) $record['count'] : 0;
	$where = isset( $record['file'] ) && '' !== $record['file'] ? blueworx_comments_removal_folder() . '/' . $record['file'] : '';

	return sprintf(
		/* translators: 1: number of comments, 2: where the file is on the server. */
		_n(
			'%1$s comment was removed because comments are switched off on this site. A copy is kept on the server, outside the website, in %2$s.',
			'%1$s comments were removed because comments are switched off on this site. A copy is kept on the server, outside the website, in %2$s.',
			$count,
			'blueworx-labs-wordpress'
		),
		number_format_i18n( $count ),
		$where
	);
}

/**
 * Shows the removal notice, the progress while it runs, or the error when it could not go on.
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
	} elseif ( is_array( $record ) && ! empty( $record['file'] ) ) {
		$tone    = 'info';
		$text    = __( 'Comments are switched off on this site. The comments it had are being saved to a file and removed, a few at a time. This notice goes when that is done.', 'blueworx-labs-wordpress' );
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

// The copy stays reachable whatever the switch is set to.
add_action( 'admin_post_blueworx_comments_backup_download', 'blueworx_comments_removal_download' );
add_action( 'admin_menu', 'blueworx_comments_removal_menu' );

if ( blueworx_feature_enabled( 'comments' ) ) {
	add_action( 'admin_init', 'blueworx_comments_removal_maybe_run', 20 );
	add_action( BLUEWORX_COMMENTS_REMOVAL_CRON, 'blueworx_comments_removal_cron' );
	add_action( 'admin_notices', 'blueworx_comments_removal_notice' );
	add_action( 'admin_post_blueworx_comments_removal_dismiss', 'blueworx_comments_removal_dismiss' );
}
