<?php
/**
 * Test fixture — NOT part of the plugin.
 *
 * Seeds two accounts for the merge users spec, runs the merge engine directly,
 * and reports what each account holds afterwards. Everything it makes is named
 * merge_* so cleanup finds it without a list.
 *
 * Usage: php merge-users.php /absolute/path/to/wp-load.php <command> [args]
 *
 *   seed [variant]                          Prints {"kept":id,"spare":id}. Variants:
 *                                           surecart-both (both customers have purchases),
 *                                           surecart-spare-buys, surecart-kept-buys,
 *                                           surecart-neither-buys, surecart-unknown,
 *                                           surecart-empty, surecart-off (SureCart not
 *                                           running), surecart-off-kept-only, support,
 *                                           readonly-kept, manager, no-url, cpt,
 *                                           admin-spare, learndash.
 *   run <kept> <spare> <kept|spare> [actor] Prints {"ok":true} or {"error":code}.
 *   claim <email>                           Gives a third account that address, straight in the table.
 *   set-email                               Asks the stand-in SureCart to change two customers' emails, one of which it cancels.
 *   blind <on|off>                          Switches whether the stand-in SureCart can be asked what email a customer holds.
 *   legacy-mark <kept>                      Leaves the old-style pending SureCart mark (1) on an account.
 *   sync <on|off>                           Switches the stand-in SureCart's copying of an account's email to its customers.
 *   preview <kept> <spare>                  Prints which SureCart customer the merge keeps and lets go.
 *   inspect <kept> <spare>                Prints the state both accounts are in.
 *   placeholder <id>                        Gives an account the address a half-finished merge leaves.
 *   delete <id>                             Deletes one account, as another tab would.
 *   feature <on|off>                        Switches the function on or off.
 *   cleanup                                 Removes every merge_* account, post and test table.
 *
 * @package BlueWorxLabsTests
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A fixture: it seeds and reads the tables directly on purpose.

$wp_load = isset( $argv[1] ) ? $argv[1] : null;
$command = isset( $argv[2] ) ? $argv[2] : '';

if ( ! $wp_load || ! is_file( $wp_load ) ) {
	fwrite( STDERR, 'wp-load.php not found: ' . var_export( $wp_load, true ) . "\n" );
	exit( 1 );
}

// See tests/fixtures/impostor-support-user.php for why this comes before
// wp-load: Site Protection wp_die()s an anonymous request as soon as WordPress
// finishes loading.
define( 'WP_CLI', true );
define( 'WP_USE_THEMES', false );
require $wp_load;
require_once ABSPATH . 'wp-admin/includes/user.php';

$keys = array(
	'first_name',
	'last_name',
	'bw_shared',
	'bw_only_spare',
	'session_tokens',
	'_application_passwords',
	'sc_customer_ids',
	'blueworx_merge_log',
	'blueworx_merge_sc_pending',
	'_sfwd-course_progress',
	'_sfwd-quizzes',
	'course_202_access_from',
	'course_101_access_from',
	'learndash_course_expired_101',
	'learndash_course_expired_303',
	'_new_email',
	$GLOBALS['wpdb']->prefix . '_blueworx_view_as_role',
);

/**
 * The LearnDash tables the fixture stands in for, when LearnDash is not there.
 *
 * @return string[] Table names.
 */
function merge_fixture_tables() {
	global $wpdb;

	return array(
		$wpdb->prefix . 'learndash_user_activity',
		$wpdb->prefix . 'learndash_user_activity_meta',
		$wpdb->prefix . 'wp_pro_quiz_statistic_ref',
	);
}

/**
 * Where the fixture's stand-in for SureCart's purchase lookup lives.
 *
 * SureCart is not on the test site, and its purchases are on its own servers.
 * A must-use file answers the merge's question from an option the fixture sets.
 *
 * @return string Path.
 */
function merge_fixture_mu_file() {
	return WPMU_PLUGIN_DIR . '/merge-fixture-surecart.php';
}

/**
 * Stands in for SureCart: which customers have purchases, and what email each holds.
 *
 * The must-use file answers the merge's questions from options set here, and
 * copies a saved account's email onto its customers the way SureCart does,
 * including refusing an address another customer already holds.
 *
 * @param array $customers Customer ID => true (has purchases) or false (has none). Missing means SureCart cannot say.
 * @param array $emails    Customer ID => email SureCart holds.
 * @param array $flags     'blind' (SureCart cannot be asked what email a customer holds), 'fail_restore_on' (a customer ID whose original email it will not give back), 'fail_rename' (SureCart refuses to change any customer's email), 'fail_on' (a customer ID whose email it refuses to change) or 'sync_off' (an account save is not copied to its customers).
 * @return void
 */
function merge_fixture_surecart( $customers, $emails = array(), $flags = array() ) {
	if ( ! is_dir( WPMU_PLUGIN_DIR ) ) {
		mkdir( WPMU_PLUGIN_DIR, 0777, true );
	}

	update_option( 'merge_fixture_sc_purchases', $customers, false );
	update_option( 'merge_fixture_sc_emails', $emails, false );
	update_option( 'merge_fixture_sc_flags', $flags, false );

	$code = <<<'MU'
<?php
add_filter( 'blueworx_merge_users_surecart_has_purchases', static function ( $pre, $id ) {
	$map = get_option( 'merge_fixture_sc_purchases', array() );
	return isset( $map[ $id ] ) ? (bool) $map[ $id ] : $pre;
}, 10, 2 );

add_filter( 'blueworx_merge_users_surecart_customer_email', static function ( $pre, $id ) {
	$flags = get_option( 'merge_fixture_sc_flags', array() );
	if ( ! empty( $flags['blind'] ) ) {
		return $pre;
	}
	$emails = get_option( 'merge_fixture_sc_emails', array() );
	return isset( $emails[ $id ] ) ? $emails[ $id ] : $pre;
}, 10, 2 );

add_filter( 'blueworx_merge_users_surecart_set_customer_email', static function ( $pre, $id, $email ) {
	$flags = get_option( 'merge_fixture_sc_flags', array() );
	if ( ! empty( $flags['fail_restore_on'] ) && $flags['fail_restore_on'] === $id && 0 !== strpos( $email, 'merged-' ) ) {
		return new WP_Error( 'sc_refused', 'SureCart would not restore it.' );
	}
	if ( ! empty( $flags['fail_rename'] ) || ( ! empty( $flags['fail_on'] ) && $flags['fail_on'] === $id ) ) {
		return new WP_Error( 'sc_refused', 'SureCart refused.' );
	}
	$emails        = get_option( 'merge_fixture_sc_emails', array() );
	$emails[ $id ] = $email;
	update_option( 'merge_fixture_sc_emails', $emails, false );
	return true;
}, 10, 3 );

// SureCart copies a saved account's email onto its customers, and does not
// say when another customer already holds that address.
add_action( 'profile_update', static function ( $user_id ) {
	$flags = get_option( 'merge_fixture_sc_flags', array() );
	if ( ! empty( $flags['sync_off'] ) ) {
		return;
	}
	$emails = get_option( 'merge_fixture_sc_emails', array() );
	$user   = get_userdata( $user_id );
	$ids    = get_user_meta( $user_id, 'sc_customer_ids', true );
	foreach ( is_array( $ids ) ? $ids : array() as $customer ) {
		$taken = false;
		foreach ( $emails as $other => $held ) {
			if ( $other !== $customer && strtolower( $held ) === strtolower( $user->user_email ) ) {
				$taken = true;
			}
		}
		if ( ! $taken ) {
			$emails[ $customer ] = $user->user_email;
		}
	}
	update_option( 'merge_fixture_sc_emails', $emails, false );
} );
MU;

	file_put_contents( merge_fixture_mu_file(), $code . "\n" );
}

/**
 * Removes every account and post this fixture made.
 *
 * @return void
 */
function merge_fixture_cleanup() {
	global $wpdb;

	foreach ( get_users(
		array(
			'search'         => 'merge_*',
			'search_columns' => array( 'user_login' ),
		)
	) as $user ) {
		wp_delete_user( $user->ID );
	}

	delete_option( 'merge_fixture_sc_purchases' );
	delete_option( 'merge_fixture_sc_emails' );
	delete_option( 'merge_fixture_sc_flags' );
	if ( is_file( merge_fixture_mu_file() ) ) {
		unlink( merge_fixture_mu_file() );
	}

	// Straight from the table, so posts of a type nobody registered go too.
	foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'merge\\_fixture%'" ) as $post_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_delete_post( (int) $post_id, true );
	}

	$wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_content = 'merge_fixture comment'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Only ever the fixture's own: a site with LearnDash keeps its tables.
	if ( ! defined( 'LEARNDASH_VERSION' ) ) {
		foreach ( merge_fixture_tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore
		}
	}
}

if ( 'cleanup' === $command ) {
	merge_fixture_cleanup();
	echo "cleaned\n";
	exit( 0 );
}

if ( 'feature' === $command ) {
	update_option( 'blueworx_feature_merge_users', 'on' === ( $argv[3] ?? '' ) ? '1' : '0' );
	echo 'ok
';
	exit( 0 );
}

if ( 'seed' === $command ) {
	global $wpdb;

	merge_fixture_cleanup();
	$variant = isset( $argv[3] ) ? $argv[3] : '';

	$kept = wp_insert_user(
		array(
			'user_login' => 'merge_kept',
			'user_pass'  => wp_generate_password(),
			'user_email' => 'merge-kept@example.invalid',
			'first_name' => 'Kept',
			'role'       => 'subscriber',
		)
	);

	$spare = wp_insert_user(
		array(
			'user_login' => 'merge_spare',
			'user_pass'  => wp_generate_password(),
			'user_email' => 'merge-spare@example.invalid',
			'first_name' => 'Spare',
			'last_name'  => 'Person',
			'user_url'   => 'https://spare.example.invalid',
			'role'       => 'subscriber',
		)
	);

	( new WP_User( $spare ) )->add_role( 'author' );

	update_user_meta( $kept, 'bw_shared', 'kept' );
	update_user_meta( $spare, 'bw_shared', 'spare' );
	update_user_meta( $spare, 'bw_only_spare', 'yes' );
	update_user_meta( $spare, 'session_tokens', array( 'abc' => array( 'expiration' => time() + 3600 ) ) );
	update_user_meta( $spare, '_application_passwords', array( array( 'uuid' => 'merge-fixture' ) ) );
	update_user_meta( $spare, 'sc_customer_ids', array( 'live' => 'cus_spare' ) );
	update_user_meta( $spare, $wpdb->prefix . '_blueworx_view_as_role', 'editor' );
	update_user_meta(
		$spare,
		'_new_email',
		array(
			'hash'     => 'x',
			'newemail' => 'someone-else@example.invalid',
		)
	);
	add_user_meta( $spare, 'blueworx_merge_log', array( 'spare_login' => 'merge_older' ) );

	// Two customers, and which of them has purchases. "unknown" is a SureCart
	// that cannot be asked.
	$buys = array(
		'surecart-both'         => array(
			'cus_kept'  => true,
			'cus_spare' => true,
		),
		'surecart-spare-buys'   => array(
			'cus_kept'  => false,
			'cus_spare' => true,
		),
		'surecart-kept-buys'    => array(
			'cus_kept'  => true,
			'cus_spare' => false,
		),
		'surecart-neither-buys' => array(
			'cus_kept'  => false,
			'cus_spare' => false,
		),
		'surecart-unknown'      => array(),
	);

	// Each customer holds the email of the account it belongs to.
	$sc_emails = array(
		'cus_kept'  => 'merge-kept@example.invalid',
		'cus_spare' => 'merge-spare@example.invalid',
	);

	$buys['surecart-spare-buys-rename-refused'] = $buys['surecart-spare-buys'];
	$buys['surecart-spare-buys-sync-off']       = $buys['surecart-spare-buys'];
	$buys['surecart-kept-buys-sync-off']        = $buys['surecart-kept-buys'];
	$buys['surecart-two-modes-restore-fails']   = $buys['surecart-kept-buys-sync-off'];
	$buys['surecart-two-modes-second-refused']  = array(
		'cus_kept'    => false,
		'cus_kept_t'  => false,
		'cus_spare'   => true,
		'cus_spare_t' => true,
	);

	if ( isset( $buys[ $variant ] ) ) {
		update_user_meta( $kept, 'sc_customer_ids', array( 'live' => 'cus_kept' ) );

		// A second customer in test mode on each account.
		if ( 0 === strpos( $variant, 'surecart-two-modes-' ) ) {
			$buys[ $variant ] = $buys['surecart-two-modes-second-refused'];
		}

		if ( 0 === strpos( $variant, 'surecart-two-modes-' ) ) {
			update_user_meta(
				$kept,
				'sc_customer_ids',
				array(
					'live' => 'cus_kept',
					'test' => 'cus_kept_t',
				)
			);
			update_user_meta(
				$spare,
				'sc_customer_ids',
				array(
					'live' => 'cus_spare',
					'test' => 'cus_spare_t',
				)
			);
			$sc_emails['cus_kept_t']  = 'merge-kept@example.invalid';
			$sc_emails['cus_spare_t'] = 'merge-spare@example.invalid';
		}

		merge_fixture_surecart(
			$buys[ $variant ],
			$sc_emails,
			array(
				'fail_rename'     => 'surecart-spare-buys-rename-refused' === $variant,
				'fail_on'         => 0 === strpos( $variant, 'surecart-two-modes-' ) ? 'cus_kept_t' : '',
				'fail_restore_on' => 'surecart-two-modes-restore-fails' === $variant ? 'cus_kept' : '',
				'sync_off'        => in_array( $variant, array( 'surecart-spare-buys-sync-off', 'surecart-kept-buys-sync-off' ), true ),
			)
		);
	} elseif ( 0 === strpos( $variant, 'surecart-off' ) ) {
		// SureCart is not running. "kept-only": only the kept account has a customer.
		if ( 'surecart-off-kept-only' === $variant ) {
			update_user_meta( $kept, 'sc_customer_ids', array( 'live' => 'cus_kept' ) );
			delete_user_meta( $spare, 'sc_customer_ids' );
		}
	} else {
		// Everything else runs with SureCart on, and only the spare's customer.
		merge_fixture_surecart( array(), array( 'cus_spare' => $sc_emails['cus_spare'] ) );
	}

	if ( 'surecart-empty' === $variant ) {
		update_user_meta( $kept, 'sc_customer_ids', array( 'live' => '' ) );
	}

	if ( 'readonly-kept' === $variant && function_exists( 'blueworx_support_role_slug' ) ) {
		if ( ! get_role( blueworx_support_role_slug() ) ) {
			add_role( blueworx_support_role_slug(), 'Support (test)', array( 'read' => true ) );
		}

		( new WP_User( $kept ) )->add_role( blueworx_support_role_slug() );
	}

	if ( 'admin-spare' === $variant ) {
		( new WP_User( $spare ) )->add_role( 'administrator' );
	}

	if ( 'cpt' === $variant ) {
		wp_insert_post(
			array(
				'post_type'   => 'merge_fixture_cpt',
				'post_status' => 'publish',
				'post_title'  => 'merge_fixture cpt',
				'post_author' => $spare,
			)
		);
	}

	if ( 'support' === $variant && function_exists( 'blueworx_support_role_slug' ) ) {
		if ( ! get_role( blueworx_support_role_slug() ) ) {
			add_role( blueworx_support_role_slug(), 'Support (test)', array( 'read' => true ) );
		}

		( new WP_User( $spare ) )->add_role( blueworx_support_role_slug() );
	}

	if ( 'no-url' === $variant ) {
		wp_update_user(
			array(
				'ID'       => $spare,
				'user_url' => '',
			)
		);
	}

	$manager = 0;
	if ( 'manager' === $variant ) {
		remove_role( 'merge_user_manager' );
		add_role(
			'merge_user_manager',
			'User manager (test)',
			array(
				'read'         => true,
				'list_users'   => true,
				'edit_users'   => true,
				'delete_users' => true,
			)
		);
		$manager = wp_insert_user(
			array(
				'user_login' => 'merge_manager',
				'user_pass'  => wp_generate_password(),
				'user_email' => 'merge-manager@example.invalid',
				'role'       => 'merge_user_manager',
			)
		);
	}

	if ( 'learndash' === $variant ) {
		update_user_meta( $kept, 'course_101_access_from', 1600000000 );
		update_user_meta( $kept, 'learndash_course_expired_101', 1600000000 );
		update_user_meta( $spare, 'course_101_access_from', 1700000000 );
		update_user_meta( $kept, 'course_303_access_from', 1700000000 );
		update_user_meta( $spare, 'learndash_course_expired_303', 1600000000 );

		$group = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_title'  => 'merge_fixture group',
				'post_author' => $kept,
			)
		);
		update_user_meta( $spare, 'learndash_group_users_' . $group, $group );

		$legacy = $wpdb->prefix . 'wp_pro_quiz_statistic_ref';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$legacy} ( statistic_ref_id bigint(20) NOT NULL AUTO_INCREMENT, quiz_id bigint(20) NOT NULL DEFAULT 0, user_id bigint(20) NOT NULL DEFAULT 0, create_time bigint(20) NOT NULL DEFAULT 0, PRIMARY KEY (statistic_ref_id) )" ); // phpcs:ignore
		$wpdb->insert(
			$legacy,
			array(
				'quiz_id'     => 9,
				'user_id'     => $spare,
				'create_time' => time(),
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_user_meta(
			$kept,
			'_sfwd-course_progress',
			array(
				101 => array(
					'lessons'   => array( 11 => 1 ),
					'topics'    => array(),
					'completed' => 1,
					'total'     => 4,
				),
			)
		);
		update_user_meta(
			$spare,
			'_sfwd-course_progress',
			array(
				101 => array(
					'lessons'   => array(
						11 => 1,
						12 => 1,
						13 => 1,
					),
					'topics'    => array(),
					'completed' => 3,
					'total'     => 4,
				),
				202 => array(
					'lessons'   => array( 21 => 1 ),
					'topics'    => array(),
					'completed' => 1,
					'total'     => 2,
				),
			)
		);
		update_user_meta( $spare, 'course_202_access_from', 1700000000 );

		$table = $wpdb->prefix . 'learndash_user_activity';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$table} ( activity_id bigint(20) NOT NULL AUTO_INCREMENT, user_id bigint(20) NOT NULL DEFAULT 0, post_id bigint(20) NOT NULL DEFAULT 0, course_id bigint(20) NOT NULL DEFAULT 0, activity_type varchar(50) DEFAULT NULL, activity_status tinyint(1) DEFAULT NULL, PRIMARY KEY (activity_id) )" ); // phpcs:ignore
		$wpdb->insert(
			$table,
			array(
				'user_id'         => $spare,
				'post_id'         => 202,
				'course_id'       => 202,
				'activity_type'   => 'course',
				'activity_status' => 0,
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Both started course 101; only the spare finished it.
		$wpdb->insert(
			$table,
			array(
				'user_id'         => $kept,
				'post_id'         => 101,
				'course_id'       => 101,
				'activity_type'   => 'course',
				'activity_status' => 0,
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$kept_row = $wpdb->insert_id;
		$wpdb->insert(
			$table,
			array(
				'user_id'         => $spare,
				'post_id'         => 101,
				'course_id'       => 101,
				'activity_type'   => 'course',
				'activity_status' => 1,
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$meta_table = $table . '_meta';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$meta_table} ( activity_meta_id bigint(20) NOT NULL AUTO_INCREMENT, activity_id bigint(20) NOT NULL DEFAULT 0, activity_meta_key varchar(255) DEFAULT NULL, activity_meta_value mediumtext, PRIMARY KEY (activity_meta_id) )" ); // phpcs:ignore
		$wpdb->insert(
			$meta_table,
			array(
				'activity_id'         => $kept_row,
				'activity_meta_key'   => 'steps_completed',
				'activity_meta_value' => '1',
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	$page = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'merge_fixture page',
			'post_author' => $spare,
		)
	);
	$post = wp_insert_post(
		array(
			'post_type'   => 'post',
			'post_status' => 'draft',
			'post_title'  => 'merge_fixture post',
			'post_author' => $spare,
		)
	);

	wp_insert_comment(
		array(
			'comment_post_ID' => $page,
			'comment_content' => 'merge_fixture comment',
			'user_id'         => $spare,
			'comment_author'  => 'Spare',
		)
	);

	echo wp_json_encode(
		array(
			'kept'    => $kept,
			'spare'   => $spare,
			'manager' => $manager,
		)
	) . "\n";
	exit( 0 );
}

if ( 'run' === $command ) {
	$actor = isset( $argv[6] ) ? (int) $argv[6] : 1;
	wp_set_current_user( $actor );

	if ( ! function_exists( 'blueworx_merge_users_run' ) ) {
		echo wp_json_encode( array( 'error' => 'undefined' ) ) . "\n";
		exit( 0 );
	}

	// Records who SureCart would hear about, and any email WordPress tries to send.
	$updated = array();
	$mails   = 0;
	add_action(
		'profile_update',
		static function ( $id ) use ( &$updated ) {
			$updated[] = (int) $id;
		}
	);
	add_filter(
		'pre_wp_mail',
		static function () use ( &$mails ) {
			++$mails;
			return true;
		}
	);

	// Loads the spare's comments into the cache first, as a busy site would have
	// them, to see whether the cache hears that they moved.
	$comment_ids = get_comments(
		array(
			'user_id' => (int) $argv[4],
			'fields'  => 'ids',
		)
	);
	foreach ( $comment_ids as $comment_id ) {
		get_comment( $comment_id );
	}

	$result = blueworx_merge_users_run( (int) $argv[3], (int) $argv[4], (string) $argv[5], $actor );

	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		$out  = array( 'error' => $result->get_error_code() );

		if ( isset( $argv[7] ) && 'message' === $argv[7] ) {
			$out['message'] = $result->get_error_message();
		}

		if ( is_array( $data ) && ! empty( $data['started'] ) ) {
			$out['started'] = true;
		}
	} else {
		$out = array(
			'ok'            => true,
			'updated'       => array_values( array_unique( $updated ) ),
			'mails'         => $mails,
			'comment_owner' => $comment_ids ? (int) get_comment( $comment_ids[0] )->user_id : 0,
		);
	}

	echo wp_json_encode( $out ) . "\n";
	exit( 0 );
}

if ( 'claim' === $command ) {
	global $wpdb;
	$third = wp_insert_user(
		array(
			'user_login' => 'merge_third',
			'user_pass'  => wp_generate_password(),
			'user_email' => 'merge-third@example.invalid',
			'role'       => 'subscriber',
		)
	);
	$wpdb->update( $wpdb->users, array( 'user_email' => (string) $argv[3] ), array( 'ID' => $third ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	clean_user_cache( $third );
	echo wp_json_encode( array( 'third' => $third ) ) . "\n";
	exit( 0 );
}

if ( 'blind' === $command ) {
	$flags          = get_option( 'merge_fixture_sc_flags', array() );
	$flags['blind'] = 'on' === ( $argv[3] ?? '' );
	update_option( 'merge_fixture_sc_flags', $flags, false );
	echo "ok\n";
	exit( 0 );
}

if ( 'legacy-mark' === $command ) {
	// The mark the version before this one left after a failed sync: 1, not the spare's ID.
	delete_user_meta( (int) $argv[3], 'blueworx_merge_sc_pending' );
	add_user_meta( (int) $argv[3], 'blueworx_merge_sc_pending', 1 );
	echo "ok\n";
	exit( 0 );
}

if ( 'sync' === $command ) {
	$flags             = get_option( 'merge_fixture_sc_flags', array() );
	$flags['sync_off'] = 'off' === ( $argv[3] ?? '' );
	update_option( 'merge_fixture_sc_flags', $flags, false );
	echo "ok\n";
	exit( 0 );
}

if ( 'set-email' === $command ) {
	require __DIR__ . '/merge-users-surecart-fake.php';

	$out = array();
	foreach ( array( 'cus_ok', 'cus_cancelled' ) as $customer ) {
		$out[ $customer ] = is_wp_error( blueworx_merge_users_surecart_set_customer_email( $customer, 'new@example.invalid' ) ) ? 'error' : 'ok';
	}
	echo wp_json_encode( $out ) . '
';
	exit( 0 );
}

if ( 'has-purchases' === $command ) {
	require __DIR__ . '/merge-users-surecart-fake.php';

	$out = array();
	foreach ( array( 'cus_with_purchases', 'cus_credit', 'cus_credit_spent', 'cus_empty', 'cus_nobalances' ) as $customer ) {
		$GLOBALS['fake_sc_customer'] = $customer;
		$answer                      = blueworx_merge_users_surecart_has_purchases( $customer );
		$out[ $customer ]            = is_wp_error( $answer ) ? 'unknown' : $answer;
	}
	echo wp_json_encode( $out ) . "\n";
	exit( 0 );
}

if ( 'preview' === $command ) {
	wp_set_current_user( 1 );
	$plan = blueworx_merge_users_preview( (int) $argv[3], (int) $argv[4] );
	echo wp_json_encode(
		array(
			'surecart' => $plan['surecart'],
			'released' => $plan['surecart_released'],
			'reasons'  => $plan['surecart_reasons'],
		)
	) . "\n";
	exit( 0 );
}

if ( 'placeholder' === $command ) {
	global $wpdb;
	$wpdb->update( $wpdb->users, array( 'user_email' => 'merged-' . (int) $argv[3] . '@invalid' ), array( 'ID' => (int) $argv[3] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	clean_user_cache( (int) $argv[3] );
	echo "ok\n";
	exit( 0 );
}

if ( 'delete' === $command ) {
	wp_delete_user( (int) $argv[3] );
	echo "deleted\n";
	exit( 0 );
}

if ( 'inspect' === $command ) {
	global $wpdb;

	$kept_id  = (int) $argv[3];
	$spare_id = (int) $argv[4];
	$out      = array();

	foreach ( array(
		'kept'  => $kept_id,
		'spare' => $spare_id,
	) as $label => $id ) {
		clean_user_cache( $id );
		$user = get_userdata( $id );

		if ( ! $user ) {
			$out[ $label ] = null;
			continue;
		}

		$meta = array();
		foreach ( $keys as $key ) {
			$name          = $wpdb->prefix . '_blueworx_view_as_role' === $key ? 'view_as' : $key;
			$meta[ $name ] = get_user_meta( $id, $key, 'blueworx_merge_log' !== $key );
		}

		$out[ $label ] = array(
			'email'    => $user->user_email,
			'url'      => $user->user_url,
			'roles'    => array_values( $user->roles ),
			'meta'     => $meta,
			'posts'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d AND post_title LIKE %s", $id, $wpdb->esc_like( 'merge_fixture' ) . '%' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'comments' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE user_id = %d AND comment_content = 'merge_fixture comment'", $id ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
	}

	$out['sc_emails'] = get_option( 'merge_fixture_sc_emails', array() );

	$table = $wpdb->prefix . 'learndash_user_activity';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['activity_kept']       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $kept_id ) ); // phpcs:ignore
		$out['activity_101_status'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(activity_status) FROM {$table} WHERE user_id = %d AND course_id = 101", $kept_id ) ); // phpcs:ignore
	}

	$meta_table = $table . '_meta';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta_table ) ) === $meta_table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['activity_meta_orphans'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$meta_table} m LEFT JOIN {$table} a ON a.activity_id = m.activity_id WHERE a.activity_id IS NULL" ); // phpcs:ignore
	}

	$legacy = $wpdb->prefix . 'wp_pro_quiz_statistic_ref';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy ) ) === $legacy ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out['quiz_stats_kept'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$legacy} WHERE user_id = %d", $kept_id ) ); // phpcs:ignore
	}

	echo wp_json_encode( $out ) . "\n";
	exit( 0 );
}

fwrite( STDERR, "Unknown command: {$command}\n" );
exit( 1 );
