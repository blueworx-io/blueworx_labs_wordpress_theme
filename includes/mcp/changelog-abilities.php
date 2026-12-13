<?php
/**
 * BlueWorx: Connect Claude — deletes made through a plugin's abilities.
 *
 * Every delete made through the Claude connection is in the Claude changelog.
 * Most go through the connection's own tools, which record themselves. A delete
 * can also run through an ability a plugin registered (the WordPress Abilities
 * API: SureCart, SureForms, LatePoint and others), reached by site_request on
 * the abilities route. That never passes through the tool that knows about the
 * change, so it is recorded here, from WordPress's own before and after hooks
 * around every ability.
 *
 * Only calls made inside the connection are recorded, so a person using the
 * same ability from the dashboard is not logged as an AI call.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remembers, for this request, the connection's grant while a tool runs.
 *
 * Set by the connection when a request arrives, so an ability that runs during
 * it is known to be Claude's. Passing null reads it; passing false clears it.
 *
 * @param array|false|null $set The grant, false to clear, or null to read.
 * @return array|null The grant, or null when this request is not Claude's.
 */
function blueworx_mcp_changelog_ability_grant( $set = null ) {
	static $grant = null;

	if ( false === $set ) {
		$grant = null;
	} elseif ( is_array( $set ) ) {
		$grant = $set;
	}

	return $grant;
}

/**
 * Deletes started and not yet finished, and rows written, for this request.
 *
 * @param string|null $action 'start', 'finish', 'take_failed', 'logged' (count, and reset), 'reset', or null to read.
 * @param string      $name   Ability name, for start and finish.
 * @param mixed       $input  The ability's input, for start.
 * @return mixed
 */
function blueworx_mcp_changelog_ability_state( $action = null, $name = '', $input = null ) {
	static $pending = array();
	static $logged  = 0;

	switch ( $action ) {
		case 'start':
			$pending[] = array( $name, $input );
			break;

		case 'finish':
			// The oldest unfinished call of this name is the one that finished.
			foreach ( $pending as $index => $item ) {
				if ( $item[0] === $name ) {
					unset( $pending[ $index ] );
					$pending = array_values( $pending );
					break;
				}
			}
			++$logged;
			break;

		case 'take_failed':
			$taken   = $pending;
			$pending = array();
			$logged += count( $taken );

			return $taken;

		case 'logged':
			$count  = $logged;
			$logged = 0;

			return $count;

		case 'reset':
			$pending = array();
			$logged  = 0;
			break;
	}

	return null;
}

/**
 * Whether an ability deletes something.
 *
 * It does when it says so (the abilities API's "destructive" note, or the
 * connection standard's "destructiveHint") or when its name says so
 * ("surecart/delete-product", "latepoint/remove-booking"). A read-only
 * ability never does. Leaning towards "delete" is deliberate: a delete that
 * is missing from the record is worse than an edit listed as a delete.
 *
 * @param string $name    Ability name.
 * @param mixed  $ability The ability object, when there is one.
 * @return bool
 */
function blueworx_mcp_changelog_ability_is_delete( $name, $ability = null ) {
	$meta        = is_object( $ability ) && method_exists( $ability, 'get_meta' ) ? $ability->get_meta() : array();
	$annotations = is_array( $meta ) && isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();

	if ( ! empty( $annotations['readonly'] ) || ! empty( $annotations['readOnlyHint'] ) ) {
		return false;
	}

	if ( ! empty( $annotations['destructive'] ) || ! empty( $annotations['destructiveHint'] ) ) {
		return true;
	}

	$last = (string) substr( (string) strrchr( '/' . (string) $name, '/' ), 1 );

	return 1 === preg_match( '/(^|[-_.])(delete|remove|trash|destroy|purge)([-_.]|$)/i', $last );
}

/**
 * Says what an ability call was about, for the record.
 *
 * @param string $name  Ability name.
 * @param mixed  $input The ability's input.
 * @return string
 */
function blueworx_mcp_changelog_ability_target( $name, $input ) {
	$target = 'Ability ' . preg_replace( '/[^A-Za-z0-9_\/.-]/', '', (string) $name );

	if ( is_array( $input ) ) {
		foreach ( array( 'id', 'ids', 'slug', 'name' ) as $field ) {
			if ( isset( $input[ $field ] ) && is_scalar( $input[ $field ] ) && ! blueworx_mcp_is_secret_key( $field ) ) {
				return $target . ' (' . $field . ' ' . blueworx_mcp_changelog_cut( (string) $input[ $field ], 100 ) . ')';
			}
		}
	}

	return $target;
}

/**
 * Writes the record of one delete made through an ability.
 *
 * @param string $name    Ability name.
 * @param mixed  $input   The ability's input.
 * @param bool   $worked  Whether it finished.
 * @param mixed  $result  What it answered, when it finished.
 * @return void
 */
function blueworx_mcp_changelog_ability_record( $name, $input, $worked, $result = null ) {
	$grant = blueworx_mcp_changelog_ability_grant();

	if ( null === $grant ) {
		return;
	}

	blueworx_mcp_changelog_record(
		array(
			'grant'   => $grant,
			'tool'    => 'ability',
			'args'    => array(),
			'kind'    => 'delete',
			'outcome' => $worked ? 'worked' : 'failed',
			'message' => $worked ? '' : 'The ability did not finish, so the delete may not have happened.',
			'action'  => $worked ? 'deleted' : 'tried to delete',
			'target'  => blueworx_mcp_changelog_ability_target( $name, $input ),
			'before'  => array(
				'ability' => (string) $name,
				'input'   => $input,
			),
			'after'   => $worked ? array( 'result' => $result ) : null,
		)
	);
}

/**
 * Notes that a delete ability is about to run for Claude.
 *
 * @param string $name    Ability name.
 * @param mixed  $input   The prepared input.
 * @param mixed  $ability The ability object.
 * @return void
 */
function blueworx_mcp_changelog_ability_before( $name, $input = null, $ability = null ) {
	if ( null === blueworx_mcp_changelog_ability_grant() || ! blueworx_mcp_changelog_ability_is_delete( $name, $ability ) ) {
		return;
	}

	blueworx_mcp_changelog_ability_state( 'start', (string) $name, $input );
}

/**
 * Records a delete ability that finished, for Claude.
 *
 * @param string $name    Ability name.
 * @param mixed  $input   The prepared input.
 * @param mixed  $result  What it answered.
 * @param mixed  $ability The ability object.
 * @return void
 */
function blueworx_mcp_changelog_ability_after( $name, $input = null, $result = null, $ability = null ) {
	if ( null === blueworx_mcp_changelog_ability_grant() || ! blueworx_mcp_changelog_ability_is_delete( $name, $ability ) ) {
		return;
	}

	blueworx_mcp_changelog_ability_state( 'finish', (string) $name );
	blueworx_mcp_changelog_ability_record( $name, $input, true, $result );
}

/**
 * Records the delete abilities that started and never finished.
 *
 * WordPress does not announce an ability that failed, so the connection asks
 * after each tool call. Those are written as failed.
 *
 * @return int How many were written.
 */
function blueworx_mcp_changelog_ability_flush_failed() {
	$failed = blueworx_mcp_changelog_ability_state( 'take_failed' );

	foreach ( (array) $failed as $item ) {
		blueworx_mcp_changelog_ability_record( $item[0], $item[1], false );
	}

	return count( (array) $failed );
}

/**
 * Whether a tool call's own record would only repeat what was recorded here.
 *
 * A site_request to the abilities route that ran a delete ability already has a
 * record from the ability itself, so the tool's is left out, not doubled.
 *
 * @param string $name Tool name.
 * @param array  $args Tool arguments.
 * @param int    $rows Rows written by abilities during the call.
 * @return bool
 */
function blueworx_mcp_changelog_ability_covers_tool( $name, $args, $rows ) {
	return $rows > 0
		&& 'site_request' === $name
		&& false !== stripos( (string) ( $args['path'] ?? '' ), '/wp-abilities/' );
}

add_action( 'wp_before_execute_ability', 'blueworx_mcp_changelog_ability_before', 10, 3 );
add_action( 'wp_after_execute_ability', 'blueworx_mcp_changelog_ability_after', 10, 4 );
