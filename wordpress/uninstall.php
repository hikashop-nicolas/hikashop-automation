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
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'hikashop_automation_' . $hikashop_automation_tbl ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
}
delete_option( 'hikashop_automation_settings' );
wp_clear_scheduled_hook( 'hikashop_automation_cron' );
