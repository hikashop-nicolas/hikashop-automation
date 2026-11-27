<?php
/**
 * Removes the plugin's tables, settings and cron.
 *
 * @package HikashopAutomation
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
foreach ( array( 'webhook', 'queue', 'stock' ) as $hikashop_automation_tbl ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'hikashop_automation_' . $hikashop_automation_tbl ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'hikashop_automation_settings' );
wp_clear_scheduled_hook( 'hikashop_automation_cron' );
