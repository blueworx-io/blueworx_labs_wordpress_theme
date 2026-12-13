<?php
/**
 * Switches on SureRank's AI search features, so AI tools can find and read the site.
 *
 * SureRank keeps its AI search ("AI Ready", also called GEO) features behind one
 * setting, enable_geo_features, which is off by default. They are the llms.txt
 * file, Markdown copies of pages for AI crawlers, the AI Ready site checks and
 * Content Signals in robots.txt. The theme builds none of that itself: it only
 * flips SureRank's own setting.
 *
 * SureRank 1.11 ships the setting and the screens. The features behind them
 * (llms.txt, Markdown, AI Ready Checks, Content Signals) come from SureRank Pro,
 * so on a site with only the free SureRank the setting is on and the screens say
 * the feature needs Pro.
 *
 * The setting is saved once through SureRank's own saver, never forced with a
 * filter: SureRank rewrites its whole settings array on every save, so a filter
 * would be written into the database too and the theme's switch could no longer
 * turn it off. Saved once, a site owner who switches the features off inside
 * SureRank keeps them off. Switching this theme's switch off and on again
 * applies it afresh.
 *
 * @package BlueWorxLabs
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SureRank's setting for its AI search features.
 *
 * @return string The key in SureRank's saved settings.
 */
function blueworx_surerank_ai_search_setting() {
	return 'enable_geo_features';
}

/**
 * Whether SureRank is running and has the saver this needs.
 *
 * @return bool
 */
function blueworx_surerank_ai_search_available() {
	return class_exists( '\SureRank\Inc\API\Admin' ) && method_exists( '\SureRank\Inc\API\Admin', 'save_admin_settings' );
}

/**
 * Whether SureRank has its AI search features on.
 *
 * @return bool
 */
function blueworx_surerank_ai_search_is_on() {
	$saved = get_option( 'surerank_settings', array() );

	return is_array( $saved ) && ! empty( $saved[ blueworx_surerank_ai_search_setting() ] );
}

/**
 * Switches the features on in SureRank, once.
 *
 * @param bool $again True to apply it even if it has been applied before.
 * @return bool True when the features are on after this call.
 */
function blueworx_surerank_ai_search_apply( $again = false ) {
	if ( ! blueworx_feature_enabled( 'surerank_ai_search' ) || ! blueworx_surerank_ai_search_available() ) {
		return false;
	}

	if ( ! $again && '1' === get_option( 'blueworx_surerank_ai_search_applied', '' ) ) {
		return false;
	}

	if ( ! blueworx_surerank_ai_search_is_on() ) {
		$result = \SureRank\Inc\API\Admin::save_admin_settings( array( blueworx_surerank_ai_search_setting() => true ) );

		// Not remembered on a failure, so the next dashboard visit tries again.
		if ( empty( $result['success'] ) ) {
			return false;
		}
	}

	update_option( 'blueworx_surerank_ai_search_applied', '1' );

	return true;
}

/**
 * Applies it from an administrator's dashboard visit.
 *
 * Only an administrator's, as the Breeze set-up is: every other request reads
 * one option and goes on.
 *
 * @return void
 */
function blueworx_surerank_ai_search_maybe_apply() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	blueworx_surerank_ai_search_apply();
}
add_action( 'admin_init', 'blueworx_surerank_ai_search_maybe_apply' );

/**
 * Applies it afresh when the theme's switch goes from off to on.
 *
 * @return void
 */
function blueworx_surerank_ai_search_on_switched_on() {
	blueworx_surerank_ai_search_apply( true );
}
