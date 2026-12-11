<?php
/**
 * Uninstall routine for VOS Discount Badge.
 *
 * Only deletes data if "Delete all data when the plugin is uninstalled" is checked in the settings.
 * By default the data is kept, so reinstalling the plugin does not lose campaigns or statistics.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Cleans up the data of the current site.
 */
function vos_db_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'vos_db_settings' );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return;
	}

	// Ribbon campaigns (the post type is not registered during uninstall).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: one-off read.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'vos_db_campaign' ) );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}

	// Statistics table.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table name.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}vos_db_stats" );

	// Options and scheduled tasks.
	delete_option( 'vos_db_settings' );
	delete_option( 'vos_db_db_version' );
	wp_clear_scheduled_hook( 'vos_db_purge_stats' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $site_id ) {
		switch_to_blog( $site_id );
		vos_db_uninstall_site();
		restore_current_blog();
	}
} else {
	vos_db_uninstall_site();
}
