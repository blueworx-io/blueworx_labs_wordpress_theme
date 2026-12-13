<?php
/**
 * Plugin sales pitches stay out of the dashboard; real warnings stay in.
 *
 * Run with: php tests/php/plugin-marketing-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Test stubs mirror core signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing

namespace SureRank\Inc\Admin {
	class Admin_Notice {
		public function render_notice() {}
	}
}

namespace {
	require __DIR__ . '/stubs.php';

	function blueworx_feature_enabled( $key ) {
		return true;
	}
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stand-in for core.
	}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['hooked'][ $hook ] = $callback;
	}
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['hooked'][ $hook ] = $callback;
	}

	class Breeze_Review_Notice {
		public function display_notice() {}
	}
	class Breeze_File_Permissions {
		public function display_the_errors() {}
	}

	require __DIR__ . '/../../includes/plugin-marketing.php';

	echo "The plugins' own off switches\n";
	$filters = blueworx_plugin_marketing_filters();
	check( 'SureForms hides its promotions', $filters['srfm_hide_promotions'], true );
	check( 'SureForms review request off', $filters['srfm_show_rating_notice'], false );
	check( 'SureForms sale banner off', $filters['srfm_show_festive_notice'], false );
	check( 'SureRank review request off', $filters['surerank_show_rating_notice'], false );
	check( 'SureCookie review request off', $filters['surecookie_show_rating_notice'], false );
	check( 'LatePoint Upgrade menu item off', $filters['latepoint_show_upgrade_link_in_admin_menu'], false );
	check( 'LatePoint Get Pro link off', $filters['latepoint_show_upgrade_link_on_plugins_page'], false );

	echo "\nNotices taken off the dashboard\n";
	check( 'Breeze review request', blueworx_is_plugin_marketing_callback( array( new Breeze_Review_Notice(), 'display_notice' ) ), true );
	check( 'SureRank Pro redirect pitch', blueworx_is_plugin_marketing_callback( array( new SureRank\Inc\Admin\Admin_Notice(), 'render_notice' ) ), true );
	check( 'named as a string too', blueworx_is_plugin_marketing_callback( 'Breeze_Review_Notice::display_notice' ), true );
	check( 'Breeze file permission errors stay', blueworx_is_plugin_marketing_callback( array( new Breeze_File_Permissions(), 'display_the_errors' ) ), false );
	check( 'a plain function stays', blueworx_is_plugin_marketing_callback( 'update_nag' ), false );
	check( 'a closure stays', blueworx_is_plugin_marketing_callback( function () {} ), false );

	echo "\nShared notice library: pitches count as dismissed\n";
	check( 'LatePoint payment nudge', blueworx_is_plugin_marketing_notice_id( 'latepoint_first_booking_payment_nudge' ), true );
	check( 'Spectra Pro popup pitch', blueworx_is_plugin_marketing_notice_id( 'uagb-spectra-pro-popup-note' ), true );
	check( 'SureRank review request', blueworx_is_plugin_marketing_notice_id( 'surerank-rating-notice' ), true );
	check( 'SureForms review request', blueworx_is_plugin_marketing_notice_id( 'srfm-plugin-review-notice' ), true );
	check( 'any year of the SureForms sale', blueworx_is_plugin_marketing_notice_id( 'srfm-festive-notice-2027' ), true );
	check( 'usage-sharing requests', blueworx_is_plugin_marketing_notice_id( 'surerank-optin-notice' ), true );
	check( 'Spectra migration progress stays', blueworx_is_plugin_marketing_notice_id( 'uag_migration_in_progress' ), false );
	check( 'an ordinary user setting stays', blueworx_is_plugin_marketing_notice_id( 'show_welcome_panel' ), false );
	check( 'dismissed answer for a pitch', blueworx_dismiss_plugin_marketing_notice( null, 1, 'surecookie-rating-notice', true ), array( 'notice-dismissed' ) );
	check( 'no answer for anything else', blueworx_dismiss_plugin_marketing_notice( null, 1, 'nickname', true ), null );

	echo "\nUpgrade links\n";
	check( 'Upgrade', blueworx_is_upsell_link( 'Upgrade' ), true );
	check( 'Get LatePoint Pro', blueworx_is_upsell_link( '<a href="https://latepoint.com/x">Get LatePoint Pro</a>' ), true );
	check( 'Get SureForms Business', blueworx_is_upsell_link( '<a href="#">Get SureForms Business</a>' ), true );
	check( 'a link to a pricing page', blueworx_is_upsell_link( '<a href="https://surerank.com/pricing/?utm_source=x">Something</a>' ), true );
	check( 'SureCart Upgrade Groups is a real screen', blueworx_is_upsell_link( '↳ Upgrade Groups' ), false );
	check( 'SureCart Dynamic Pricing is a real screen', blueworx_is_upsell_link( 'Dynamic Pricing' ), false );
	check( 'Settings', blueworx_is_upsell_link( '<a href="admin.php?page=x">Settings</a>' ), false );
	check( 'Deactivate', blueworx_is_upsell_link( 'Deactivate' ), false );

	$links = array(
		'settings' => '<a href="admin.php?page=surerank">Settings</a>',
		0          => '<a href="https://surerank.com/pricing/">Get SureRank Pro</a>',
	);
	check( 'plugin row keeps Settings, drops the pitch', blueworx_remove_plugin_upsell_links( $links, 'surerank/surerank.php' ), array( 'settings' => '<a href="admin.php?page=surerank">Settings</a>' ) );
	check( 'a plugin that is not on the list is left alone', blueworx_remove_plugin_upsell_links( $links, 'other/other.php' ), $links );
	foreach ( array( 'spectra-blocks', 'spectra-blocks-pro', 'ultimate-addons-for-gutenberg' ) as $folder ) {
		check( "Spectra's row is tidied: $folder", blueworx_remove_plugin_upsell_links( $links, "$folder/$folder.php" ), array( 'settings' => '<a href="admin.php?page=surerank">Settings</a>' ) );
	}

	finish();
}
