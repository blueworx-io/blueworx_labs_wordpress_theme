<?php
/**
 * Test fixture — NOT part of the theme.
 *
 * Puts the test site into the states tests/comments-off.spec.js needs: a site
 * that still has comments and has never had them removed, and a way to read
 * back what the removal did.
 *
 * Usage: php comments-state.php /absolute/path/to/wp-load.php <command>
 *
 * Commands:
 *   seed         switches "Comments disabled" on, forgets the one-time removal,
 *                clears any saved file, sets aside any comments the site already
 *                has (so the start is a known one) and gives the first post two
 *   add          adds one more comment to the first post
 *   state        prints "<comments on posts>|<count recorded>|<saved files>"
 *   post-id      prints the id of the first post (seed makes one if there is none)
 *   file         prints the saved file's name, or nothing
 *   new-page     makes a page with no comment setting and prints its status
 *   clean        puts the site back: no record, no saved file, the comments set
 *                aside by seed returned
 *
 * @package BlueWorxLabsTests
 */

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

$dir = wp_upload_dir( null, false )['basedir'] . '/blueworx-comments-backup';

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
	wp_insert_comment(
		array(
			'comment_post_ID'      => $id,
			'comment_content'      => $text,
			'comment_author'       => 'Fixture Person',
			'comment_author_email' => 'fixture@example.com',
			'comment_approved'     => 1,
		)
	);
}

/**
 * Sets aside every comment the site has, so a test starts from none.
 *
 * Kept in an option the first time only, so a second seed does not set aside
 * the fixture's own comments as if they were the site's.
 *
 * @return void
 */
function bw_fixture_set_aside() {
	if ( false !== get_option( 'bw_fixture_set_aside', false ) ) {
		return;
	}

	$saved = array();

	foreach ( get_comments( array( 'status' => 'all' ) ) as $comment ) {
		$saved[] = $comment->to_array();
	}

	update_option( 'bw_fixture_set_aside', $saved, false );
}

switch ( $command ) {
	case 'seed':
		bw_fixture_set_aside();
		foreach ( get_comments( array( 'status' => 'all' ) ) as $comment ) {
			wp_delete_comment( $comment->comment_ID, true );
		}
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
		echo (int) get_comments(
			array(
				'count'  => true,
				'status' => 'all',
			)
		), '|', is_array( $record ) ? (int) $record['count'] : 'none', '|', $files ? count( $files ) : 0, "\n";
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
		foreach ( get_comments( array( 'status' => 'all' ) ) as $comment ) {
			wp_delete_comment( $comment->comment_ID, true );
		}
		delete_option( 'blueworx_comments_removed' );
		delete_transient( 'blueworx_comments_removal_error' );
		bw_fixture_remove_dir( $dir );

		// Put back what the site had before the test set it aside.
		foreach ( (array) get_option( 'bw_fixture_set_aside', array() ) as $comment ) {
			unset( $comment['comment_ID'] );
			wp_insert_comment( $comment );
		}
		delete_option( 'bw_fixture_set_aside' );
		break;

	default:
		fwrite( STDERR, "Unknown command.\n" );
		exit( 1 );
}
