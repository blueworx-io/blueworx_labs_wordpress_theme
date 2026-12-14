<?php
/**
 * Plugin Name: BlueWorx approved plugin stand-ins
 * Description: Pretends to be the approved plugins' menus, sales notices, Breeze and MCP switches, using their real names, so tests/approved-plugins.spec.js can check what the theme does to them. Test fixture only.
 *
 * @package BlueWorxLabs
 */

// phpcs:disable -- Test fixture: stands in for third-party code under its real names.

// Breeze is "switched on". Its config writer records what it was asked to do.
if ( ! defined( 'BREEZE_VERSION' ) ) {
	define( 'BREEZE_VERSION', '0.0.0-test' );
}

class Breeze_ConfigCache {
	public static function factory() {
		return new self();
	}
	private function record( $call ) {
		$calls   = (array) get_option( 'bw_fake_breeze_calls', array() );
		$calls[] = $call;
		update_option( 'bw_fake_breeze_calls', $calls );
	}
	public function write() {
		$this->record( 'write' );
	}
	public static function write_config_cache() {
		( new self() )->record( 'write_config_cache' );
	}
	public function toggle_caching( $status ) {
		$this->record( 'toggle_caching:' . ( $status ? 'on' : 'off' ) );
	}
}

// A sales notice, and a real warning, under the names Breeze uses.
class Breeze_Review_Notice {
	public function display_notice() {
		echo '<div class="notice" id="bw-fake-review"><p>If Breeze has made your website faster, please review it.</p></div>';
	}
}
class Breeze_File_Permissions {
	public function display_the_errors() {
		echo '<div class="notice notice-error" id="bw-fake-error"><p>Breeze cannot write to its cache folder.</p></div>';
	}
}
add_action( 'admin_notices', array( new Breeze_Review_Notice(), 'display_notice' ) );
add_action( 'admin_notices', array( new Breeze_File_Permissions(), 'display_the_errors' ) );

// SureRank's review request, through the shared notice library's dismissed check.
add_action(
	'admin_notices',
	static function () {
		if ( 'notice-dismissed' !== get_user_meta( get_current_user_id(), 'surerank-rating-notice', true ) ) {
			echo '<div class="notice" id="bw-fake-rating"><p>Rate SureRank.</p></div>';
		}
	}
);

// SureForms' review request, behind its own switch.
add_action(
	'admin_notices',
	static function () {
		if ( apply_filters( 'srfm_show_rating_notice', true ) ) {
			echo '<div class="notice" id="bw-fake-srfm"><p>Rate SureForms.</p></div>';
		}
	}
);

// A plugin's own top-level menu, with an Upgrade item and a real screen.
add_action(
	'admin_menu',
	static function () {
		add_menu_page( 'Fake Commerce', 'Fake Commerce', 'manage_options', 'bw-fake-commerce', static function () {
			echo '<div class="wrap"><h1>Fake Commerce</h1></div>';
		} );
		add_submenu_page( 'bw-fake-commerce', 'Upgrade Groups', 'Upgrade Groups', 'manage_options', 'bw-fake-upgrade-groups', '__return_null' );
		add_submenu_page( 'bw-fake-commerce', 'Upgrade', 'Upgrade', 'manage_options', 'bw-fake-upgrade', '__return_null' );
	}
);

// LatePoint keeps its switches in its own table. Here, one option.
class OsSettingsHelper {
	public static function is_on( $setting, $default = false ) {
		$saved = (array) get_option( 'bw_fake_latepoint', array() );
		return isset( $saved[ $setting ] ) && 'on' === $saved[ $setting ];
	}
	public static function save_setting_by_name( $name, $value ) {
		$saved          = (array) get_option( 'bw_fake_latepoint', array() );
		$saved[ $name ] = $value;
		update_option( 'bw_fake_latepoint', $saved );
	}
}

// One SureCart ability that lets anyone in, to see the theme fence it.
add_action(
	'wp_abilities_api_categories_init',
	static function () {
		wp_register_ability_category( 'surecart', array( 'label' => 'SureCart', 'description' => 'Test.' ) );
	}
);
add_action(
	'wp_abilities_api_init',
	static function () {
		wp_register_ability(
			'surecart/bw-fake-list-products',
			array(
				'label'               => 'List products',
				'description'         => 'Test.',
				'category'            => 'surecart',
				'execute_callback'    => static function () {
					return array();
				},
				'permission_callback' => '__return_true',
			)
		);

		// One that deletes, reachable over REST, to see the delete recorded in the Claude changelog.
		wp_register_ability(
			'surecart/bw-fake-delete-thing',
			array(
				'label'               => 'Delete a thing',
				'description'         => 'Test.',
				'category'            => 'surecart',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'string' ) ),
				),
				'execute_callback'    => static function ( $input = null ) {
					return array( 'deleted' => is_array( $input ) && isset( $input['id'] ) ? $input['id'] : '' );
				},
				'permission_callback' => '__return_true',
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);
	}
);

// Reads back what the theme did, as admin, a member or a visitor.
add_action(
	'wp_loaded',
	static function () {
		if ( empty( $_GET['bw_fake_plugins_probe'] ) ) {
			return;
		}

		// The pages the form test makes, taken away on reset and before they are made again.
		$bw_remove_pages = static function () {
			foreach ( array( 'bw-form-page', 'bw-plain-page' ) as $slug ) {
				foreach ( get_posts( array( 'name' => $slug, 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1 ) ) as $old ) {
					wp_delete_post( $old->ID, true );
				}
			}
		};

		if ( 'reset' === $_GET['bw_fake_plugins_probe'] ) {
			delete_option( 'blueworx_cache_setup_applied' );
			delete_option( 'bw_fake_breeze_calls' );
			delete_option( 'bw_fake_latepoint' );
			update_option( 'breeze_basic_settings', array( 'breeze-active' => '0', 'breeze-lazy-load' => '1' ) );
			delete_option( 'breeze_varnish_cache' );
			delete_option( 'breeze_advanced_settings' );
			$bw_remove_pages();
			wp_send_json( array( 'reset' => true ) );
		}

		// A page that holds a SureForms form block, and a plain one.
		if ( 'seed_pages' === $_GET['bw_fake_plugins_probe'] ) {
			$bw_remove_pages();
			$form  = wp_insert_post( array( 'post_title' => 'BW Form Page', 'post_name' => 'bw-form-page', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => "<!-- wp:paragraph --><p>Write to us</p><!-- /wp:paragraph -->
<!-- wp:srfm/form {\"id\":1} /-->" ) );
			$plain = wp_insert_post( array( 'post_title' => 'BW Plain Page', 'post_name' => 'bw-plain-page', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' ) );
			wp_send_json( array( 'form' => $form, 'plain' => $plain ) );
		}

		// Somebody changes the safety settings by hand in Breeze.
		if ( 'drift' === $_GET['bw_fake_plugins_probe'] ) {
			$basic = get_option( 'breeze_basic_settings', array() );
			$basic['breeze-disable-admin'] = array( 'administrator' => 1 );
			update_option( 'breeze_basic_settings', $basic );
			update_option( 'breeze_advanced_settings', array( 'breeze-exclude-urls' => array() ) );
			wp_send_json( array( 'drifted' => true ) );
		}

		$as = isset( $_GET['as'] ) ? sanitize_key( $_GET['as'] ) : 'admin';
		if ( 'member' === $as ) {
			$member = get_user_by( 'login', 'member' );
			wp_set_current_user( $member ? $member->ID : 0 );
		} elseif ( 'visitor' === $as ) {
			wp_set_current_user( 0 );
		} else {
			$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
			wp_set_current_user( $admins ? $admins[0]->ID : 0 );
		}

		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'surecart/bw-fake-list-products' ) : null;

		wp_send_json(
			array(
				'breeze_basic'      => get_option( 'breeze_basic_settings' ),
				'breeze_varnish'    => get_option( 'breeze_varnish_cache' ),
				'breeze_advanced'   => get_option( 'breeze_advanced_settings' ),
				'breeze_calls'      => get_option( 'bw_fake_breeze_calls', array() ),
				'applied'           => get_option( 'blueworx_cache_setup_applied' ),
				'surecart_edit'     => get_option( 'surecart_mcp_edit_abilities_enabled', false ),
				'srfm_mcp_server'   => get_option( 'srfm_mcp_server', false ),
				'srfm_grouped'      => get_option( 'srfm_mcp_settings_options', array() ),
				'surerank'          => apply_filters( 'surerank_abilities_api_enabled', false ),
				'surerank_server'   => apply_filters( 'surerank_mcp_server_enabled', false ),
				'surecookie'        => apply_filters( 'surecookie_abilities_api_enabled', false ),
				'latepoint'         => get_option( 'bw_fake_latepoint', array() ),
				'ability_found'     => (bool) $ability,
				'ability_allowed'   => $ability ? true === $ability->check_permissions() : null,
			)
		);
	},
	99
);
