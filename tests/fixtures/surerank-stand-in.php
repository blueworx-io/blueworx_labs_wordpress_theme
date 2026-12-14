<?php
/**
 * Plugin Name: BlueWorx SureRank stand-in
 * Description: Pretends to be SureRank's settings saver, under its real class name, so tests/surerank-ai-search.spec.js can check what the theme saves. Test fixture only.
 *
 * @package BlueWorxLabs
 */

// phpcs:disable -- Test fixture: stands in for third-party code under its real names.

namespace {
	define( 'SURERANK_VERSION', '1.11.3' );
}

namespace SureRank\Inc\API {
	class Admin {
		public static function save_admin_settings( array $data ): array {
			update_option( 'bw_fake_surerank_saves', (int) get_option( 'bw_fake_surerank_saves', 0 ) + 1 );
			update_option( 'surerank_settings', array_merge( (array) get_option( 'surerank_settings', array() ), $data ) );

			return array(
				'success' => true,
				'message' => 'Settings updated',
			);
		}
	}
}

namespace {
	// Reads back what the theme did, or plays the site owner: ?bw_fake_surerank_probe=read|reset|owner_off.
	add_action(
		'wp_loaded',
		static function () {
			if ( empty( $_GET['bw_fake_surerank_probe'] ) ) {
				return;
			}

			$action = sanitize_key( $_GET['bw_fake_surerank_probe'] );

			if ( 'reset' === $action ) {
				delete_option( 'surerank_settings' );
				delete_option( 'bw_fake_surerank_saves' );
				delete_option( 'blueworx_surerank_ai_search_applied' );
			}

			if ( 'owner_off' === $action ) {
				update_option( 'surerank_settings', array_merge( (array) get_option( 'surerank_settings', array() ), array( 'enable_geo_features' => false ) ) );
			}

			$settings = (array) get_option( 'surerank_settings', array() );

			wp_send_json(
				array(
					'geo'   => ! empty( $settings['enable_geo_features'] ),
					'saves' => (int) get_option( 'bw_fake_surerank_saves', 0 ),
				)
			);
		},
		99
	);
}
