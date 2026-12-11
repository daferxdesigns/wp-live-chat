<?php
/**
 * Plugin Name:       Live Chat for WordPress
 * Plugin URI:        https://example.com/wp-live-chat
 * Description:       A self-hosted live chat widget with an agent dashboard. No third-party service or account required.
 * Version:           1.8.10
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            DaferX
 * License:           Proprietary
 * Text Domain:       wp-live-chat
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

define( 'WPLC_VERSION', '1.8.10' );
define( 'WPLC_FILE', __FILE__ );
define( 'WPLC_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPLC_URL', plugin_dir_url( __FILE__ ) );

require_once WPLC_PATH . 'includes/class-wplc-license.php';
require_once WPLC_PATH . 'includes/class-wplc-db.php';
require_once WPLC_PATH . 'includes/class-wplc-hours.php';
require_once WPLC_PATH . 'includes/class-wplc-presence.php';
require_once WPLC_PATH . 'includes/class-wplc-ajax.php';
require_once WPLC_PATH . 'includes/class-wplc-frontend.php';
require_once WPLC_PATH . 'includes/class-wplc-admin.php';
require_once WPLC_PATH . 'includes/class-wplc-inbox.php';

register_activation_hook( __FILE__, array( 'WPLC_DB', 'install' ) );

/**
 * Boot the plugin after all active plugins are loaded.
 *
 * @return void
 */
function wplc_boot() {
	load_plugin_textdomain( 'wp-live-chat', false, dirname( plugin_basename( WPLC_FILE ) ) . '/languages' );

	WPLC_DB::maybe_upgrade();

	WPLC_Ajax::init();
	WPLC_Frontend::init();
	WPLC_Admin::init();
	WPLC_Inbox::init();
}
add_action( 'plugins_loaded', 'wplc_boot' );
