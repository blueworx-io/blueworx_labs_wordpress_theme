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
 * Returns a short id or slug that is safe to write down, or null.
 *
 * A secret can pass for an id, so only a short run of letters, digits, dashes
 * and underscores is kept. Anything that starts like a key or token is left out,
 * and so is a long run that looks random (mixed case with digits, or a long run
 * of hex). Ordinary slugs such as skincare are kept.
 *
 * @param mixed $value The id or slug.
 * @return string|int|null
 */
function blueworx_mcp_changelog_ability_safe_id( $value ) {
	if ( is_int( $value ) ) {
		return $value;
	}

	if ( ! is_string( $value ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $value ) ) {
		return null;
	}

	if ( 1 === preg_match( '/^((sk|pk|rk|whsec|ghp|gho|ghs|github_pat|xox[a-z]|bearer)[-_]|eyJ)/i', $value ) ) {
		return null;
	}

	$looks_random = 1 === preg_match( '/[0-9]/', $value ) && 1 === preg_match( '/[A-Z]/', $value ) && 1 === preg_match( '/[a-z]/', $value );

	if ( strlen( $value ) >= 20 && ( $looks_random || 1 === preg_match( '/^[a-f0-9]+$/i', $value ) ) ) {
		return null;
	}

	return $value;
}

/**
 * Says what an ability call was about, for the record.
 *
 * @param string $name  Ability name.
 * @param mixed  $input The ability's input, as blueworx_mcp_changelog_ability_plain() gives it.
 * @return string
 */
function blueworx_mcp_changelog_ability_target( $name, $input ) {
	$target = 'Ability ' . preg_replace( '/[^A-Za-z0-9_\/.-]/', '', (string) $name );

	if ( is_array( $input ) ) {
		foreach ( array( 'id', 'slug' ) as $field ) {
			$safe = isset( $input[ $field ] ) ? blueworx_mcp_changelog_ability_safe_id( $input[ $field ] ) : null;

			if ( null !== $safe ) {
				return $target . ' (' . $field . ' ' . $safe . ')';
			}
		}
	}

	return $target;
}

/**
 * Reads an ability's input or answer once, keeping only short, plain facts.
 *
 * A secret can sit inside any free-text field (a message, some text, a
 * reply), where no check by field name can find it. So only fields that say
 * what was deleted or whether it worked are kept: the id, the slug and the
 * outcome. Everything else is left out. Never throws.
 *
 * @param mixed $value Input or answer.
 * @return array Two items: whether it could be read, and what is kept of it.
 */
function blueworx_mcp_changelog_ability_read( $value ) {
	if ( ! is_object( $value ) && ! is_array( $value ) ) {
		return array( true, is_string( $value ) ? '[text not shown]' : $value );
	}

	try {
		$json = wp_json_encode( $value );

		if ( ! is_string( $json ) || '' === $json ) {
			return array( false, null );
		}

		$decoded = json_decode( $json, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return array( false, null );
		}
	} catch ( Throwable $error ) {
		return array( false, null );
	}

	// An answer that is a single value, such as true.
	if ( ! is_array( $decoded ) ) {
		return array( true, is_string( $decoded ) ? '[text not shown]' : $decoded );
	}

	$kept = array();

	foreach ( array( 'success', 'deleted', 'count', 'force' ) as $field ) {
		if ( isset( $decoded[ $field ] ) && is_scalar( $decoded[ $field ] ) ) {
			$kept[ $field ] = is_string( $decoded[ $field ] ) ? blueworx_mcp_changelog_ability_short( $decoded[ $field ] ) : $decoded[ $field ];
		}
	}

	foreach ( array( 'id', 'slug' ) as $field ) {
		$safe = isset( $decoded[ $field ] ) ? blueworx_mcp_changelog_ability_safe_id( $decoded[ $field ] ) : null;

		if ( null !== $safe ) {
			$kept[ $field ] = $safe;
		}
	}

	if ( isset( $decoded['ids'] ) && is_array( $decoded['ids'] ) ) {
		$kept['ids'] = array_slice( array_values( array_filter( $decoded['ids'], 'is_int' ) ), 0, 100 );
	}

	return array( true, $kept );
}

/**
 * The first ten characters of a short text, never cut inside a character.
 *
 * @param string $text Text.
 * @return string
 */
function blueworx_mcp_changelog_ability_short( $text ) {
	if ( function_exists( 'mb_substr' ) ) {
		return (string) mb_substr( (string) $text, 0, 10, 'UTF-8' );
	}

	return (string) preg_replace( '/^(.{0,10}).*$/us', '$1', (string) $text );
}

/**
 * What is kept of an ability's input or answer, or null when it cannot be read.
 *
 * @param mixed $value Input or answer.
 * @return mixed
 */
function blueworx_mcp_changelog_ability_plain( $value ) {
	return blueworx_mcp_changelog_ability_read( $value )[1];
}

/**
 * Whether what is kept of an answer says the delete did not happen.
 *
 * Some plugins answer a refused or empty delete with success false, or with
 * nothing deleted, without raising an error.
 *
 * @param mixed $plain An answer, as blueworx_mcp_changelog_ability_plain() gives it.
 * @return bool
 */
function blueworx_mcp_changelog_ability_plain_failed( $plain ) {
	// A plain false answer means the plugin refused or found nothing.
	if ( false === $plain ) {
		return true;
	}

	if ( ! is_array( $plain ) ) {
		return false;
	}

	if ( array_key_exists( 'success', $plain ) && ( false === $plain['success'] || 0 === $plain['success'] || '0' === $plain['success'] || 'false' === $plain['success'] ) ) {
		return true;
	}

	return array_key_exists( 'deleted', $plain ) && ( false === $plain['deleted'] || 0 === $plain['deleted'] || '0' === $plain['deleted'] );
}

/**
 * Whether an ability's answer says the delete did not happen.
 *
 * @param mixed $result What the ability answered.
 * @return bool
 */
function blueworx_mcp_changelog_ability_result_failed( $result ) {
	return blueworx_mcp_changelog_ability_plain_failed( blueworx_mcp_changelog_ability_plain( $result ) );
}

/**
 * Writes the record of one delete made through an ability.
 *
 * Takes the input and answer already read once, so what is checked and what is
 * written are the same.
 *
 * @param string     $name    Ability name.
 * @param mixed      $input   The input, as blueworx_mcp_changelog_ability_plain() gives it.
 * @param bool       $worked  Whether it finished.
 * @param array|null $after   What to keep of the answer, or null.
 * @param string     $message Why it failed, when it did.
 * @return void
 */
function blueworx_mcp_changelog_ability_record( $name, $input, $worked, $after = null, $message = '' ) {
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
				'input'   => $input,
			),
			'after'   => $after,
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

		// Each side is read once, and that one reading decides the outcome and
		// is what is written.
		$plain_input = blueworx_mcp_changelog_ability_plain( $input );

		list( $readable, $plain ) = blueworx_mcp_changelog_ability_read( $result );

		// A reply that cannot be read may say the delete failed, so success is
		// not claimed for it.
		if ( ! $readable ) {
			blueworx_mcp_changelog_ability_record( $name, $plain_input, false, null, 'The answer from the plugin could not be read, so it is not known whether the delete happened.' );

			return;
		}

		$after = array( 'result' => $plain );

		if ( blueworx_mcp_changelog_ability_plain_failed( $plain ) ) {
			blueworx_mcp_changelog_ability_record( $name, $plain_input, false, $after, 'The plugin answered that nothing was deleted.' );

			return;
		}

		blueworx_mcp_changelog_ability_record( $name, $plain_input, true, $after );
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
			blueworx_mcp_changelog_ability_record( $item[0], blueworx_mcp_changelog_ability_plain( $item[1] ), false );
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
