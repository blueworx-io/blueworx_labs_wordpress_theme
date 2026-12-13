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
	// WordPress passes the ability to the hooks only from 7.1; before that it
	// is looked up by name.
	if ( ! is_object( $ability ) && function_exists( 'wp_get_ability' ) ) {
		$ability = wp_get_ability( (string) $name );
	}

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
		foreach ( array( 'id', 'ids', 'slug' ) as $field ) {
			if ( isset( $input[ $field ] ) && is_scalar( $input[ $field ] ) && ! blueworx_mcp_is_secret_key( $field ) ) {
				return $target . ' (' . $field . ' ' . blueworx_mcp_changelog_cut( (string) $input[ $field ], 100 ) . ')';
			}
		}
	}

	return $target;
}

/**
 * Keeps only the short, plain facts of an ability's input or answer.
 *
 * A secret can sit inside any free-text field (a message, some text, a
 * reply), where no check by field name can find it. So only fields that say
 * what was deleted or whether it worked are kept: the id, the slug and
 * the outcome. Everything else is left out. Never throws: a value
 * that cannot be read is not kept.
 *
 * @param mixed $value Input or answer.
 * @return mixed
 */
function blueworx_mcp_changelog_ability_plain( $value ) {
	if ( ! is_object( $value ) && ! is_array( $value ) ) {
		return is_string( $value ) ? '[text not shown]' : $value;
	}

	try {
		$decoded = json_decode( (string) wp_json_encode( $value ), true );
	} catch ( Throwable $error ) {
		return null;
	}

	if ( ! is_array( $decoded ) ) {
		return null;
	}

	$kept = array();

	foreach ( array( 'success', 'deleted', 'count', 'force' ) as $field ) {
		if ( isset( $decoded[ $field ] ) && is_scalar( $decoded[ $field ] ) ) {
			$kept[ $field ] = is_string( $decoded[ $field ] ) ? blueworx_mcp_changelog_cut( $decoded[ $field ], 10 ) : $decoded[ $field ];
		}
	}

	foreach ( array( 'id', 'slug' ) as $field ) {
		if ( isset( $decoded[ $field ] ) && is_scalar( $decoded[ $field ] ) ) {
			$kept[ $field ] = is_string( $decoded[ $field ] ) ? blueworx_mcp_changelog_cut( $decoded[ $field ], 100 ) : $decoded[ $field ];
		}
	}

	if ( isset( $decoded['ids'] ) && is_array( $decoded['ids'] ) ) {
		$kept['ids'] = array_slice( array_values( array_filter( $decoded['ids'], 'is_int' ) ), 0, 100 );
	}

	return $kept;
}

/**
 * Whether an ability's answer says the delete did not happen.
 *
 * Some plugins answer a refused or empty delete with success false, or with
 * nothing deleted, without raising an error.
 *
 * @param mixed $result What the ability answered.
 * @return bool
 */
function blueworx_mcp_changelog_ability_result_failed( $result ) {
	$result = blueworx_mcp_changelog_ability_plain( $result );

	if ( ! is_array( $result ) ) {
		return false;
	}

	if ( array_key_exists( 'success', $result ) && ( false === $result['success'] || 0 === $result['success'] || '0' === $result['success'] || 'false' === $result['success'] ) ) {
		return true;
	}

	return array_key_exists( 'deleted', $result ) && ( false === $result['deleted'] || 0 === $result['deleted'] || '0' === $result['deleted'] );
}

/**
 * Writes the record of one delete made through an ability.
 *
 * @param string $name    Ability name.
 * @param mixed  $input   The ability's input.
 * @param bool   $worked  Whether it finished.
 * @param mixed  $result  What it answered, when it finished.
 * @param string $message Why it failed, when it did.
 * @return void
 */
function blueworx_mcp_changelog_ability_record( $name, $input, $worked, $result = null, $message = '' ) {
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
			'message' => $worked ? '' : ( '' !== $message ? $message : 'The ability did not finish, so the delete may not have happened.' ),
			'action'  => $worked ? 'deleted' : 'tried to delete',
			'target'  => blueworx_mcp_changelog_ability_target( $name, $input ),
			'before'  => array(
				'ability' => (string) $name,
				'input'   => blueworx_mcp_changelog_ability_plain( $input ),
			),
			'after'   => null === $result ? null : array( 'result' => blueworx_mcp_changelog_ability_plain( $result ) ),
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
	try {
		if ( null === blueworx_mcp_changelog_ability_grant() || ! blueworx_mcp_changelog_ability_is_delete( $name, $ability ) ) {
			return;
		}

		blueworx_mcp_changelog_ability_state( 'start', (string) $name, $input );
	} catch ( Throwable $error ) {
		// The record must never stop the delete.
		unset( $error );
	}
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
	try {
		if ( null === blueworx_mcp_changelog_ability_grant() || ! blueworx_mcp_changelog_ability_is_delete( $name, $ability ) ) {
			return;
		}

		blueworx_mcp_changelog_ability_state( 'finish', (string) $name );

		// A reply that cannot be read may say the delete failed, so success is
		// not claimed for it.
		if ( ( is_object( $result ) || is_array( $result ) ) && null === blueworx_mcp_changelog_ability_plain( $result ) ) {
			blueworx_mcp_changelog_ability_record( $name, $input, false, null, 'The answer from the plugin could not be read, so it is not known whether the delete happened.' );

			return;
		}

		if ( blueworx_mcp_changelog_ability_result_failed( $result ) ) {
			blueworx_mcp_changelog_ability_record( $name, $input, false, $result, 'The plugin answered that nothing was deleted.' );

			return;
		}

		blueworx_mcp_changelog_ability_record( $name, $input, true, $result );
	} catch ( Throwable $error ) {
		// The record must never turn a finished delete into an error.
		unset( $error );
	}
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
		try {
			blueworx_mcp_changelog_ability_record( $item[0], $item[1], false );
		} catch ( Throwable $error ) {
			unset( $error );
		}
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
