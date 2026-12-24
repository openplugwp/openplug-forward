<?php
/**
 * Removes settings, redirects, and the lists of missing pages and of links to repair.
 *
 * @package OpenPlug\Forward
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	$sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sites as $site ) {
		$site && switch_to_blog( $site );
		global $wpdb;
		delete_option( 'openplug_forward' );
		delete_option( 'openplug_forward_db' );
		delete_option( 'openplug_forward_deleted' );
		delete_option( 'openplug_forward_structures' );
		delete_option( 'openplug_forward_scan' );
		delete_option( 'openplug_forward_alerted' );
		delete_post_meta_by_key( '_openplug_forward_deleted' );
		// phpcs:disable WordPress.DB
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_forward_rules, {$wpdb->prefix}openplug_forward_missing, {$wpdb->prefix}openplug_forward_links" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%openplug\_forward\_%'" );
		// phpcs:enable
		wp_clear_scheduled_hook( 'openplug_forward_daily' );
		wp_clear_scheduled_hook( 'openplug_forward_links' );
		wp_clear_scheduled_hook( 'openplug_forward_moment' );
		$site && restore_current_blog();
	}
} )();
