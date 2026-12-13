<?php
/**
 * Connect Claude changelog: a delete made through a plugin's ability is recorded.
 *
 * WordPress runs an ability between two hooks. These checks drive those hooks
 * the way the abilities API does and look at what reaches the changelog: a
 * delete made inside Claude's connection is written down (worked or failed),
 * a read or an edit is not, and a person using the same ability from the
 * dashboard is not logged as Claude.
 *
 * Run with: php tests/php/mcp-changelog-abilities-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.

require __DIR__ . '/stubs.php';

$GLOBALS['rows']  = array();
$GLOBALS['hooks'] = array();

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ] = $callback;
	return true;
}
function blueworx_mcp_is_secret_key( $key ) {
	return 1 === preg_match( '/secret|token|password/i', (string) $key );
}
function blueworx_mcp_changelog_cut( $text, $bytes ) {
	return substr( (string) $text, 0, $bytes );
}
function blueworx_mcp_changelog_record( $row ) {
	$GLOBALS['rows'][] = $row;
}

/**
 * A stand-in for WP_Ability: only what the hooks read.
 */
class Fake_Ability {
	/**
	 * Meta.
	 *
	 * @var array
	 */
	private $meta;

	/**
	 * Keeps the meta.
	 *
	 * @param array $meta Meta.
	 */
	public function __construct( $meta = array() ) {
		$this->meta = $meta;
	}

	/**
	 * Gives the meta back.
	 *
	 * @return array
	 */
	public function get_meta() {
		return $this->meta;
	}
}

require __DIR__ . '/../../includes/mcp/changelog-abilities.php';

/**
 * Runs an ability through the two hooks, as WordPress does.
 *
 * @param string $name    Name.
 * @param mixed  $input   Input.
 * @param bool   $finish  Whether it finishes (false: it errored, no after hook).
 * @param array  $meta    Meta.
 * @param mixed  $answer  What it answers.
 * @return void
 */
function run_ability( $name, $input, $finish = true, $meta = array(), $answer = array( 'deleted' => true ) ) {
	$ability = new Fake_Ability( $meta );
	call_user_func( $GLOBALS['hooks']['wp_before_execute_ability'], $name, $input, $ability );

	if ( $finish ) {
		call_user_func( $GLOBALS['hooks']['wp_after_execute_ability'], $name, $input, $answer, $ability );
	}
}

echo "The hooks are registered\n";
check( 'before an ability runs', isset( $GLOBALS['hooks']['wp_before_execute_ability'] ), true );
check( 'after an ability runs', isset( $GLOBALS['hooks']['wp_after_execute_ability'] ), true );

echo "\nWhich abilities delete\n";
check( 'one named delete', blueworx_mcp_changelog_ability_is_delete( 'surecart/delete-product' ), true );
check( 'one named remove', blueworx_mcp_changelog_ability_is_delete( 'latepoint/remove-booking' ), true );
check( 'one named trash', blueworx_mcp_changelog_ability_is_delete( 'sureforms/trash-form' ), true );
check( 'one that says it is destructive', blueworx_mcp_changelog_ability_is_delete( 'surerank/reset-things', new Fake_Ability( array( 'annotations' => array( 'destructive' => true ) ) ) ), true );
check( 'one that says so the connection way', blueworx_mcp_changelog_ability_is_delete( 'x/reset', new Fake_Ability( array( 'annotations' => array( 'destructiveHint' => true ) ) ) ), true );
check( 'a read is not a delete', blueworx_mcp_changelog_ability_is_delete( 'surecart/list-products' ), false );
check( 'an update is not a delete', blueworx_mcp_changelog_ability_is_delete( 'surecart/update-product' ), false );
check( 'a read-only ability is never a delete, whatever its name says', blueworx_mcp_changelog_ability_is_delete( 'x/delete-preview', new Fake_Ability( array( 'annotations' => array( 'readonly' => true ) ) ) ), false );
check( 'a word that only contains the verb is not one', blueworx_mcp_changelog_ability_is_delete( 'x/undeleted-count' ), false );

echo "\nThe answer decides whether it worked\n";
check(
	'success false is a failure',
	blueworx_mcp_changelog_ability_result_failed(
		array(
			'success' => false,
			'deleted' => 0,
		)
	),
	true
);
check( 'nothing deleted is a failure', blueworx_mcp_changelog_ability_result_failed( array( 'deleted' => 0 ) ), true );
check( 'an object answer is read the same way', blueworx_mcp_changelog_ability_result_failed( (object) array( 'success' => false ) ), true );
check(
	'a deleted answer is not a failure',
	blueworx_mcp_changelog_ability_result_failed(
		array(
			'success' => true,
			'deleted' => 1,
		)
	),
	false
);
check( 'an answer with neither field is not a failure', blueworx_mcp_changelog_ability_result_failed( array( 'id' => 3 ) ), false );
check( 'an answer of false is a failure', blueworx_mcp_changelog_ability_result_failed( false ), true );

echo "\nIds and slugs that are safe to write down\n";
check( 'an ordinary slug starting sk is kept', blueworx_mcp_changelog_ability_safe_id( 'skincare' ), 'skincare' );
check( 'an ordinary id is kept', blueworx_mcp_changelog_ability_safe_id( 'prod_2' ), 'prod_2' );
check( 'a prefixed key is dropped', blueworx_mcp_changelog_ability_safe_id( 'sk_live_abc123' ), null );
check( 'a long unprefixed token is dropped', blueworx_mcp_changelog_ability_safe_id( 'a8F3kQ9zL2mX7vB4nR6tY1wE5' ), null );
check( 'a long plain slug is kept', blueworx_mcp_changelog_ability_safe_id( 'summer-skincare-range-for-dry-skin' ), 'summer-skincare-range-for-dry-skin' );

echo "\nShort text is cut on a whole character\n";
check( 'an accented word is not split', blueworx_mcp_changelog_ability_plain( array( 'success' => 'ééééééé' ) ), array( 'success' => 'ééééééé' ) );
check( 'text is left alone', blueworx_mcp_changelog_ability_result_failed( 'done' ), false );

echo "\nWhat is kept of an answer\n";
$plain = blueworx_mcp_changelog_ability_plain(
	(object) array(
		'api_token' => 'abc',
		'message'   => 'Deleted. Your key is sk-live-123',
		'text'      => 'sk-live-456',
		'id'        => 4,
		'deleted'   => 1,
	)
);
check(
	'only the id and the outcome are kept, so a secret in free text is not',
	$plain,
	array(
		'deleted' => 1,
		'id'      => 4,
	)
);
check( 'text that cannot be checked by field name is not kept', blueworx_mcp_changelog_ability_plain( 'secret-token-abc' ), '[text not shown]' );

/**
 * An answer that encodes to the single value true.
 */
class Fake_True implements JsonSerializable {
	/**
	 * The one value.
	 *
	 * @return mixed
	 */
	public function jsonSerialize(): mixed {
		return true;
	}
}

/**
 * An answer that cannot be turned into text.
 */
class Fake_Unreadable implements JsonSerializable {
	/**
	 * Always fails.
	 *
	 * @return mixed
	 * @throws RuntimeException Always.
	 */
	public function jsonSerialize(): mixed {
		throw new RuntimeException( 'no' );
	}
}

echo "\nA record that fails never stops a delete\n";
blueworx_mcp_changelog_ability_grant(
	array(
		'user_id'     => 3,
		'grant_id'    => 'g9',
		'client_name' => 'Claude',
	)
);
$GLOBALS['rows'] = array();
$threw           = false;
try {
	run_ability( 'surecart/delete-product', array( 'id' => 1 ), true, array(), new Fake_Unreadable() );
} catch ( Throwable $error ) {
	$threw = true;
}
check( 'an answer that cannot be read does not raise an error', $threw, false );
check( 'and it is not kept', blueworx_mcp_changelog_ability_plain( new Fake_Unreadable() ), null );
check( 'the delete is not recorded as a success', array( $GLOBALS['rows'][0]['outcome'], $GLOBALS['rows'][0]['action'] ), array( 'failed', 'tried to delete' ) );
check(
	'names and statuses are not kept either',
	blueworx_mcp_changelog_ability_plain(
		array(
			'name'   => 'token sk-live-1',
			'status' => 'sk-live-2',
			'id'     => 7,
		)
	),
	array( 'id' => 7 )
);
check(
	'an id that looks like a key is not kept',
	blueworx_mcp_changelog_ability_plain(
		array(
			'id'   => 'sk-live-abcdef123456',
			'slug' => 'whsec_abcdef123456',
		)
	),
	array()
);
check( 'a long free-text id is not kept', blueworx_mcp_changelog_ability_plain( array( 'id' => str_repeat( 'a', 90 ) ) ), array() );
check( 'a plain id is', blueworx_mcp_changelog_ability_plain( array( 'id' => 'prod_9Zk' ) ), array( 'id' => 'prod_9Zk' ) );
check( 'and a number', blueworx_mcp_changelog_ability_plain( array( 'id' => 12 ) ), array( 'id' => 12 ) );

$GLOBALS['rows'] = array();
run_ability( 'surecart/delete-product', array( 'id' => 'sk-live-abcdef123456' ) );
check( 'the target does not show a key passed as an id', $GLOBALS['rows'][0]['target'], 'Ability surecart/delete-product' );

$GLOBALS['rows'] = array();
run_ability( 'surecart/delete-product', array( 'id' => 3 ), true, array(), new Fake_True() );
check( 'an answer that encodes to a single true is a success', array( $GLOBALS['rows'][0]['outcome'], $GLOBALS['rows'][0]['action'] ), array( 'worked', 'deleted' ) );
blueworx_mcp_changelog_ability_grant( false );
$GLOBALS['rows'] = array();

echo "\nNot inside Claude's connection: nothing is recorded\n";
run_ability( 'surecart/delete-product', array( 'id' => 'prod_1' ) );
check( 'a person using the ability from the dashboard', $GLOBALS['rows'], array() );

echo "\nInside Claude's connection\n";
$grant = array(
	'user_id'     => 3,
	'grant_id'    => 'g1',
	'client_name' => 'Claude',
);
blueworx_mcp_changelog_ability_grant( $grant );
blueworx_mcp_changelog_ability_state( 'reset' );

run_ability( 'surecart/delete-product', array( 'id' => 'prod_1' ) );
check( 'a delete is recorded', count( $GLOBALS['rows'] ), 1 );
$row = $GLOBALS['rows'][0];
check( 'as a delete', $row['kind'], 'delete' );
check( 'under the session that made it', $row['grant']['grant_id'], 'g1' );
check( 'that worked', $row['outcome'], 'worked' );
check( 'and says what it was done to', $row['target'], 'Ability surecart/delete-product (id prod_1)' );
check( 'with what it was asked and what it answered', array( $row['before']['input'], $row['after']['result'] ), array( array( 'id' => 'prod_1' ), array( 'deleted' => true ) ) );

$GLOBALS['rows'] = array();
run_ability( 'surecart/list-products', array() );
run_ability( 'surecart/update-product', array( 'id' => 'prod_1' ) );
check( 'a read and an edit are not recorded here', $GLOBALS['rows'], array() );

run_ability( 'latepoint/delete-booking', array( 'id' => 9 ), false );
check( 'a delete that never finished is not recorded yet', $GLOBALS['rows'], array() );
check( 'it is written down as failed when the call ends', blueworx_mcp_changelog_ability_flush_failed(), 1 );
check( 'with the outcome failed', array( $GLOBALS['rows'][0]['outcome'], $GLOBALS['rows'][0]['kind'] ), array( 'failed', 'delete' ) );
check( 'and nothing is written twice', blueworx_mcp_changelog_ability_flush_failed(), 0 );

$GLOBALS['rows'] = array();
run_ability(
	'sureforms/delete-form',
	array( 'id' => 5 ),
	true,
	array(),
	array(
		'success' => false,
		'deleted' => 0,
	)
);
check( 'a delete the plugin says did not happen is a failure', array( $GLOBALS['rows'][0]['outcome'], $GLOBALS['rows'][0]['action'] ), array( 'failed', 'tried to delete' ) );

echo "\nA key in the input is not written down\n";
$GLOBALS['rows'] = array();
run_ability( 'surecart/delete-webhook', array( 'id' => 'wh_1' ) );
check( 'the target never shows a secret field', false === strpos( $GLOBALS['rows'][0]['target'], 'secret' ), true );
check( 'a target with no id is just the ability', blueworx_mcp_changelog_ability_target( 'x/delete-all', array( 'api_secret' => 'zzz' ) ), 'Ability x/delete-all' );

echo "\nThe tool's own record is not doubled\n";
blueworx_mcp_changelog_ability_state( 'reset' );
$GLOBALS['rows'] = array();
run_ability( 'surecart/delete-product', array( 'id' => 'prod_2' ) );
$rows = blueworx_mcp_changelog_ability_state( 'logged' );
check( 'one row came from the ability', $rows, 1 );
check( 'site_request on the abilities route is covered', blueworx_mcp_changelog_ability_covers_tool( 'site_request', array( 'path' => '/wp-abilities/v1/abilities/surecart/delete-product/run' ), $rows ), true );
check( 'site_request on another route is not', blueworx_mcp_changelog_ability_covers_tool( 'site_request', array( 'path' => '/wp/v2/pages/4' ), $rows ), false );
check( 'another tool is not', blueworx_mcp_changelog_ability_covers_tool( 'trash_content', array(), $rows ), false );
check( 'with no ability row nothing is covered', blueworx_mcp_changelog_ability_covers_tool( 'site_request', array( 'path' => '/wp-abilities/v1/x' ), 0 ), false );
check( 'the count starts again', blueworx_mcp_changelog_ability_state( 'logged' ), 0 );

finish();
