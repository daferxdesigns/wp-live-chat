<?php
/**
 * Uninstall routine. Data is only removed when the site owner opted in.
 *
 * @package WP_Live_Chat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wplc_settings = get_option( 'wplc_settings', array() );

if ( ! is_array( $wplc_settings ) || empty( $wplc_settings['delete_data'] ) ) {
	return;
}

global $wpdb;

$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wplc_messages' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wplc_conversations' );

delete_option( 'wplc_settings' );
delete_option( 'wplc_db_version' );
delete_option( 'wplc_license' );
delete_option( 'wplc_agents' );
delete_transient( 'wplc_agents_online' );

$wplc_role = get_role( 'administrator' );
if ( $wplc_role ) {
	$wplc_role->remove_cap( 'wplc_manage_chats' );
}
