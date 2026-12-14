<?php
/**
 * SureRank's AI search features: switched on once for a site with SureRank, left
 * alone when the theme's switch is off, and never forced back on after the site
 * owner switches them off in SureRank.
 *
 * Run with: php tests/php/surerank-ai-search-test.php
 *
 * @package BlueWorxLabs
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.ClassComment.Missing, Squiz.Commenting.VariableComment.Missing -- Test stubs mirror core and plugin signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter, Generic.Files.OneObjectStructurePerFile.MultipleFound

namespace SureRank\Inc\API {
	/**
	 * Stands in for SureRank's own settings saver, which merges what it is given
	 * into the saved settings, as the real one does.
	 */
	class Admin {
		public static function save_admin_settings( array $data ): array {
			++$GLOBALS['surerank_saves'];

			if ( empty( $GLOBALS['surerank_fails'] ) ) {
				$GLOBALS['options']['surerank_settings'] = array_merge( (array) get_option( 'surerank_settings', array() ), $data );
			}

			return array(
				'success' => true,
				'message' => 'Settings updated',
			);
		}
	}
}

namespace {
	require __DIR__ . '/stubs.php';

	define( 'SURERANK_VERSION', '1.11.3' );

	$GLOBALS['hooks']          = array();
	$GLOBALS['enabled']        = true;
	$GLOBALS['can']            = true;
	$GLOBALS['surerank_saves'] = 0;
	$GLOBALS['surerank_fails'] = false;

	function blueworx_feature_enabled( $key ) {
		return 'surerank_ai_search' === $key && $GLOBALS['enabled'];
	}
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['hooks'][ $hook ][] = $callback;
	}
	function current_user_can( $cap ) {
		return $GLOBALS['can'] && 'manage_options' === $cap;
	}
	function is_blog_admin() {
		return empty( $GLOBALS['network_admin'] );
	}
	function delete_option( $key ) {
		unset( $GLOBALS['options'][ $key ] );
		return true;
	}

	require dirname( __DIR__, 2 ) . '/includes/surerank-ai-search.php';

	/**
	 * Resets the site to a fresh one with SureRank saved the way its defaults are.
	 *
	 * @param array $settings What SureRank has saved.
	 * @return void
	 */
	function fresh_site( $settings ) {
		$GLOBALS['options']        = array( 'surerank_settings' => $settings );
		$GLOBALS['enabled']        = true;
		$GLOBALS['can']            = true;
		$GLOBALS['surerank_saves'] = 0;
	}

	function geo_on() {
		$saved = get_option( 'surerank_settings', array() );

		return ! empty( $saved['enable_geo_features'] );
	}

	echo "Hooked in\n";
	check( 'runs from the dashboard page only', in_array( 'blueworx_surerank_ai_search_maybe_apply', $GLOBALS['hooks']['load-index.php'] ?? array(), true ), true );
	check( 'not from every admin request', isset( $GLOBALS['hooks']['admin_init'] ), false );

	echo "\nA site with SureRank and the switch on\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	blueworx_surerank_ai_search_maybe_apply();
	check( 'AI search features are on', geo_on(), true );
	check( 'saved once, through SureRank', $GLOBALS['surerank_saves'], 1 );

	fresh_site( array() );
	blueworx_surerank_ai_search_maybe_apply();
	check( 'on when SureRank has saved nothing for it', geo_on(), true );

	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['options']['surerank_settings']['enable_schemas'] = false;
	blueworx_surerank_ai_search_maybe_apply();
	check( "SureRank's other settings are kept", get_option( 'surerank_settings' )['enable_schemas'], false );

	echo "\nOnly once\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	blueworx_surerank_ai_search_maybe_apply();
	$GLOBALS['options']['surerank_settings']['enable_geo_features'] = false; // The site owner switches them off in SureRank.
	blueworx_surerank_ai_search_maybe_apply();
	check( 'a site that switches them off keeps them off', geo_on(), false );
	check( 'no second save', $GLOBALS['surerank_saves'], 1 );

	fresh_site( array( 'enable_geo_features' => true ) );
	blueworx_surerank_ai_search_maybe_apply();
	check( 'already on: nothing saved', $GLOBALS['surerank_saves'], 0 );
	check( 'already on: remembered, so a later off is respected', get_option( 'blueworx_surerank_ai_search_applied' ), '1' );

	echo "\nThe theme's switch off\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['enabled'] = false;
	blueworx_surerank_ai_search_maybe_apply();
	check( 'they stay off', geo_on(), false );
	check( 'nothing saved', $GLOBALS['surerank_saves'], 0 );
	check( 'nothing remembered', get_option( 'blueworx_surerank_ai_search_applied', 'none' ), 'none' );

	echo "\nSwitched back on\n";
	blueworx_surerank_ai_search_on_switched_on();
	check( 'still nothing while the switch reads off', geo_on(), false );
	$GLOBALS['enabled'] = true;
	blueworx_surerank_ai_search_on_switched_on();
	check( 'on again', geo_on(), true );

	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['options']['blueworx_surerank_ai_search_applied'] = '1';
	blueworx_surerank_ai_search_on_switched_on();
	check( 'switching it on afresh applies it even after an earlier run', geo_on(), true );

	echo "\nA save SureRank reports but did not make\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['surerank_fails'] = true;
	blueworx_surerank_ai_search_maybe_apply();
	check( 'not remembered, so the next visit tries again', get_option( 'blueworx_surerank_ai_search_applied', 'none' ), 'none' );
	$GLOBALS['surerank_fails'] = false;
	blueworx_surerank_ai_search_maybe_apply();
	check( 'on at the next visit', geo_on(), true );

	echo "\nSwitched back on before it can be applied\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['options']['blueworx_surerank_ai_search_applied'] = '1';
	$GLOBALS['enabled']                                        = false;
	blueworx_surerank_ai_search_on_switched_on();
	check( 'the old done mark is cleared even when nothing could be applied', get_option( 'blueworx_surerank_ai_search_applied', 'none' ), 'none' );
	$GLOBALS['enabled'] = true;
	blueworx_surerank_ai_search_maybe_apply();
	check( 'applied at the next dashboard visit', geo_on(), true );

	echo "\nThe Network Admin dashboard\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['network_admin'] = true;
	blueworx_surerank_ai_search_maybe_apply();
	check( 'changes nothing', geo_on(), false );
	$GLOBALS['network_admin'] = false;

	echo "\nWho can trigger it\n";
	fresh_site( array( 'enable_geo_features' => false ) );
	$GLOBALS['can'] = false;
	blueworx_surerank_ai_search_maybe_apply();
	check( 'someone who is not an administrator changes nothing', geo_on(), false );

	echo "\nThe SureRank this theme can reach\n";
	check( 'its own saver is found', blueworx_surerank_ai_search_available(), true );
	check( 'the setting name is the plugin\'s', blueworx_surerank_ai_search_setting(), 'enable_geo_features' );

	finish();
}
