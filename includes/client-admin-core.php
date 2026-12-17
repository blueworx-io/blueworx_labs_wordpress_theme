<?php
/**
 * The Client Admin role: the few plain rules every other file asks about.
 *
 * Kept apart from includes/client-admin.php, which hooks the role into
 * WordPress, so that a file that only needs to know who a Client Admin is can
 * load these without loading the rest. No hooks are added here.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The role's slug.
 *
 * @return string
 */
function blueworx_client_admin_role_slug() {
	return 'blueworx_client_admin';
}

/**
 * The capability that stands for BlueWorx staff.
 *
 * Every screen and action of the theme a client must not use asks for this one
 * instead of manage_options. It is never stored on a role: it is worked out each
 * time (blueworx_staff_grant_capability()), so nothing has to be migrated and no
 * administrator can be missed.
 *
 * @return string
 */
function blueworx_staff_capability() {
	return 'blueworx_manage_site';
}

/**
 * Whether a user is a Client Admin: holds the role and is not also an Administrator.
 *
 * @param WP_User|int|null $user User object or id. Null is the signed-in user.
 * @return bool
 */
function blueworx_user_is_client_admin( $user = null ) {
	if ( null === $user ) {
		$user = wp_get_current_user();
	} elseif ( ! $user instanceof WP_User ) {
		$user = get_userdata( (int) $user );
	}

	if ( ! $user instanceof WP_User || empty( $user->ID ) ) {
		return false;
	}

	$roles = (array) $user->roles;

	return in_array( blueworx_client_admin_role_slug(), $roles, true ) && ! in_array( 'administrator', $roles, true );
}

/**
 * Whether the signed-in user may have Claude delete things for them.
 *
 * Claude works with the rights of the person who connected it, so a Client Admin
 * gets none of what a Client Admin cannot do. A delete is the one thing held
 * back from them even where their own rights would allow it: deletes through
 * Claude stay with BlueWorx's Administrators.
 *
 * @return bool
 */
function blueworx_mcp_user_may_delete() {
	return current_user_can( blueworx_staff_capability() );
}

/**
 * The refusal for a delete Claude was asked to make for a user who may not.
 *
 * @return WP_Error|null Null when the user may.
 */
function blueworx_mcp_delete_refusal() {
	if ( blueworx_mcp_user_may_delete() ) {
		return null;
	}

	return new WP_Error( 'delete_not_allowed', 'Claude cannot delete anything for a Client Admin. Only an administrator from BlueWorx can have Claude delete things. Ask them, or do it yourself in WordPress.' );
}
