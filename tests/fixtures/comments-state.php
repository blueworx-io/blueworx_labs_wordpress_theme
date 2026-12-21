<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Puts the test site into the states tests/comments-off.spec.js needs: a site
 * that still has comments and has never had them removed, and a way to read
 * back what the removal did.
 *
 * Usage: php comments-state.php /absolute/path/to/wp-load.php <command> [post id]
 *
 * Commands:
 *   seed         switches "Comments disabled" on, sets the site's own saved backup,
 *                removal record and "Comments disabled" setting aside (clean puts them back), forgets the
 *                one-time removal, clears the fixture's own saved file, sets aside any comments the site already
 *                has (so the start is a known one) and gives the first post two
 *   add          adds one more comment to the first post
 *   state        prints "<comments on posts>|<count recorded>|<saved files>"
 *   post-id      prints the id of the first post (seed makes one if there is none)
 *   file         prints the saved file's name, or nothing
 *   where        prints "private" when the saved file is outside WordPress's folder and
 *                the uploads folder, and "public" when it is not
 *   make-post    makes a published post whose own setting is comments open and
 *                pings closed, and prints its id
 *   rename-post  <id> saves the post under a new title, the way any save does, and
 *                prints its comment and ping setting afterwards
 *   post-status  <id> prints the post's comment and ping setting
 *   new-page     makes a page with no comment setting and prints its status
 *   clean        puts the site back: the fixture's own record and saved file gone
 *                and the site's own put back, the posts made by make-post gone, the
 *                comments set aside by seed returned
 *
 * @package BlueWorxLabsTests
 */

// This is a throwaway script for a disposable test site; it reads and moves comment rows directly, in the order the test needs.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

// See tests/fixtures/count-posts.php for why the CLI context is declared first.
define( 'WP_CLI', true );
define( 'WP_USE_THEMES', false );
require $wp_load;

global $wpdb;

// The private folder outside the website that the theme keeps the copy in.
$dir = blueworx_comments_removal_folder();

/**
 * Deletes the saved files and their folder.
 *
 * @param string $dir Folder.
 * @return void
 */
function bw_fixture_remove_dir( $dir ) {
	foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $file ) {
		if ( is_file( $file ) ) {
			unlink( $file );
		}
	}
	if ( is_dir( $dir ) ) {
		rmdir( $dir );
	}
}

/**
 * Adds a comment to the first post.
 *
 * @param string $text Comment text.
 * @return void
 */
function bw_fixture_comment( $text ) {
	$post = get_posts(
		array(
			'post_type'   => 'post',
			'post_status' => 'any',
			'numberposts' => 1,
		)
	);
	if ( ! $post ) {
		$id = wp_insert_post(
			array(
				'post_title'  => 'Fixture post',
				'post_status' => 'publish',
			)
		);
	} else {
		$id = $post[0]->ID;
	}
	$comment_id = wp_insert_comment(
		array(
			'comment_post_ID'      => $id,
			'comment_content'      => $text,
			'comment_author'       => 'Fixture Person',
			'comment_author_email' => 'fixture@example.com',
			'comment_approved'     => 1,
		)
	);

	$own   = (array) get_option( 'bw_fixture_own', array() );
	$own[] = (int) $comment_id;
	update_option( 'bw_fixture_own', $own, false );
}

/**
 * The kinds of comment the removal covers.
 *
 * @return string[]
 */
function bw_fixture_kinds() {
	return array( 'comment', 'pingback', 'trackback', '' );
}

/**
 * Sets aside the comments the site already has, so a test starts from none.
 *
 * They are not deleted: each is given a type the removal does not cover, with
 * its id, replies and meta untouched, and its own type is kept to put back. Done
 * the first time only, so a second seed does not set aside the fixture's own.
 *
 * @return void
 */
function bw_fixture_set_aside() {
	global $wpdb;

	// What each one was is saved, and checked to be saved, before any is changed, so a seed cut
	// short can still be put back. A seed that is run again finishes what is left, and never
	// replaces a type it already holds.
	$marks = implode( ',', array_fill( 0, count( bw_fixture_kinds() ), '%s' ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID, comment_type FROM {$wpdb->comments} WHERE comment_type IN ({$marks})", bw_fixture_kinds() ) );
	$saved = (array) get_option( 'bw_fixture_set_aside', array() );

	foreach ( $rows as $row ) {
		$saved += array( (int) $row->comment_ID => $row->comment_type );
	}

	update_option( 'bw_fixture_set_aside', $saved, false );

	if ( get_option( 'bw_fixture_set_aside' ) !== $saved ) {
		fwrite( STDERR, "Could not save the original comment types; nothing was changed.\n" );
		exit( 1 );
	}

	foreach ( $rows as $row ) {
		$wpdb->update( $wpdb->comments, array( 'comment_type' => 'bw_fixture_aside' ), array( 'comment_ID' => (int) $row->comment_ID ) );
		clean_comment_cache( (int) $row->comment_ID );
	}
}

/**
 * Deletes the comments the fixture made itself, and no others.
 *
 * @return void
 */
function bw_fixture_delete_own() {
	foreach ( (array) get_option( 'bw_fixture_own', array() ) as $id ) {
		wp_delete_comment( (int) $id, true );
	}
	delete_option( 'bw_fixture_own' );
}

/**
 * Puts the site's own saved comments backup, and its record, out of the way.
 *
 * A reused test site may hold a real backup of comments already removed from its
 * database, and the fixture must never delete it. Done the first time only: the
 * folder is renamed and the record kept, and "clean" puts both back.
 *
 * @param string $dir Backup folder.
 * @return void
 */
function bw_fixture_keep_backup( $dir ) {
	if ( false !== get_option( 'bw_fixture_orig_backup', false ) ) {
		return;
	}

	$orig_dir = $dir . '-original';

	// A folder left from an earlier, cut-short seed is the site's own: it is never replaced.
	if ( is_dir( $dir ) && is_dir( $orig_dir ) ) {
		fwrite( STDERR, "A saved backup is already set aside in $orig_dir; not touching it.\n" );
		exit( 1 );
	}

	$had_dir = is_dir( $dir );

	if ( $had_dir && ! rename( $dir, $orig_dir ) ) {
		fwrite( STDERR, "Could not set the site's own backup folder aside; nothing was changed.\n" );
		exit( 1 );
	}

	update_option(
		'bw_fixture_orig_backup',
		array(
			'record'  => get_option( 'blueworx_comments_removed', null ),
			'switch'  => get_option( 'blueworx_feature_comments', null ),
			'had_dir' => $had_dir,
		),
		false
	);

	if ( false === get_option( 'bw_fixture_orig_backup', false ) ) {
		fwrite( STDERR, "Could not save the site's own backup record; nothing was changed.\n" );
		if ( $had_dir ) {
			rename( $orig_dir, $dir );
		}
		exit( 1 );
	}
}

/**
 * Puts the site's own backup folder and record back after the fixture's own are gone.
 *
 * @param string $dir Backup folder.
 * @return void
 */
function bw_fixture_restore_backup( $dir ) {
	$orig = get_option( 'bw_fixture_orig_backup', false );

	if ( false === $orig ) {
		return;
	}

	bw_fixture_remove_dir( $dir );

	if ( ! empty( $orig['had_dir'] ) && is_dir( $dir . '-original' ) ) {
		rename( $dir . '-original', $dir );
	}

	if ( null === $orig['record'] ) {
		delete_option( 'blueworx_comments_removed' );
	} else {
		update_option( 'blueworx_comments_removed', $orig['record'], false );
	}

	// The "Comments disabled" switch goes back as the site had it, including not being set at all.
	if ( null === $orig['switch'] ) {
		delete_option( 'blueworx_feature_comments' );
	} else {
		update_option( 'blueworx_feature_comments', $orig['switch'] );
	}

	delete_option( 'bw_fixture_orig_backup' );
}

switch ( $command ) {
	case 'seed':
		bw_fixture_delete_own();
		bw_fixture_set_aside();
		bw_fixture_keep_backup( $dir );
		delete_option( 'blueworx_feature_comments' );
		delete_option( 'blueworx_comments_removed' );
		delete_transient( 'blueworx_comments_removal_error' );
		bw_fixture_remove_dir( $dir );
		bw_fixture_comment( 'seed-one' );
		bw_fixture_comment( '=seed-two' );
		break;

	case 'add':
		bw_fixture_comment( 'added-later' );
		break;

	case 'state':
		$record = get_option( 'blueworx_comments_removed' );
		$files  = glob( $dir . '/comments-*.csv.php' );
		$marks  = implode( ',', array_fill( 0, count( bw_fixture_kinds() ), '%s' ) );
		echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type IN ({$marks})", bw_fixture_kinds() ) ), '|', is_array( $record ) ? (int) $record['count'] : 'none', '|', $files ? count( $files ) : 0, "\n";
		break;

	case 'post-id':
		$posts = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'any',
				'numberposts' => 1,
			)
		);
		echo $posts ? $posts[0]->ID : 0, "\n";
		break;

	case 'file':
		$record = get_option( 'blueworx_comments_removed' );
		echo is_array( $record ) ? $record['file'] : '', "\n";
		break;

	case 'where':
		$record = get_option( 'blueworx_comments_removed' );
		$path   = is_array( $record ) ? realpath( $dir . '/' . $record['file'] ) : false;
		$inside = static fn( $root ) => 0 === strpos( wp_normalize_path( (string) $path ), trailingslashit( wp_normalize_path( (string) realpath( $root ) ) ) );
		echo ( $path && ! $inside( ABSPATH ) && ! $inside( wp_upload_dir( null, false )['basedir'] ) ) ? 'private' : 'public', "\n";
		break;

	case 'make-post':
		$id = wp_insert_post(
			array(
				'post_title'  => 'Comment setting fixture',
				'post_status' => 'publish',
			)
		);
		// Written straight in: a post that was made before comments went off has its own setting, and a new one is made closed.
		$wpdb->update(
			$wpdb->posts,
			array(
				'comment_status' => 'open',
				'ping_status'    => 'closed',
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );
		update_option( 'bw_fixture_posts', array_merge( (array) get_option( 'bw_fixture_posts', array() ), array( (int) $id ) ), false );
		echo $id, '
';
		break;

	case 'rename-post':
		wp_update_post(
			array(
				'ID'         => (int) ( isset( $argv[3] ) ? $argv[3] : 0 ),
				'post_title' => 'Renamed by a save',
			)
		);
		// Falls through to print the setting.
	case 'post-status':
		$saved = get_post( (int) ( isset( $argv[3] ) ? $argv[3] : 0 ) );
		echo $saved ? $saved->comment_status . '|' . $saved->ping_status : 'none', '
';
		break;

	case 'new-page':
		$id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Fixture page',
				'post_status' => 'draft',
			)
		);
		echo get_post( $id )->comment_status, '|', get_post( $id )->ping_status, "\n";
		wp_delete_post( $id, true );
		break;

	case 'clean':
		bw_fixture_delete_own();
		foreach ( (array) get_option( 'bw_fixture_posts', array() ) as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
		delete_option( 'bw_fixture_posts' );
		delete_transient( 'blueworx_comments_removal_error' );
		// Only when seed set the site's own aside: the fixture's own backup and record go, and the site's own come back.
		bw_fixture_restore_backup( $dir );

		// Put back what the site had before the test set it aside: the same comments, as they were.
		foreach ( (array) get_option( 'bw_fixture_set_aside', array() ) as $id => $type ) {
			$wpdb->update( $wpdb->comments, array( 'comment_type' => $type ), array( 'comment_ID' => (int) $id ) );
			clean_comment_cache( (int) $id );
		}
		delete_option( 'bw_fixture_set_aside' );
		break;

	default:
		fwrite( STDERR, "Unknown command.\n" );
		exit( 1 );
}
