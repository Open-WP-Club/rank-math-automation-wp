<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes its
 * settings and data, unless "Keep data when the plugin is deleted" is ticked
 * in its settings. On multisite every site is cleaned up.
 *
 * SEO titles, descriptions and focus keywords already written to Rank Math stay:
 * they are Rank Math data now. Use the plugin's Remove tools first to take them out.
 *
 * @package WooCommerce_RankMath_Sync
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function wrms_uninstall_site() {
	global $wpdb;

	if ( 'yes' === get_option( 'wrms_keep_data' ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wrms_' ) . '%' ) );
	wp_clear_scheduled_hook( 'wrms_daily_sync' );
	delete_post_meta_by_key( '_wrms_synced' );
	delete_metadata( 'term', 0, '_wrms_synced', '', true );

	delete_option( 'wrms_keep_data' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $wrms_site_id ) {
		switch_to_blog( $wrms_site_id );
		wrms_uninstall_site();
		restore_current_blog();
	}
} else {
	wrms_uninstall_site();
}
