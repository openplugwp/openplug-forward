<?php
/**
 * Plugin Name:       OPForward
 * Description:       Takes visitors from old addresses to the right page, and shows which ones they look for in vain.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-forward
 * Update URI:        https://openplugwp.com/plugins/openplug-forward/
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';

/** Changes with the tables: a new one makes install() run again. */
const TABLES = '1.1.0.3';

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/language.php';
require_once __DIR__ . '/includes/rules.php';
require_once __DIR__ . '/includes/dates.php';
require_once __DIR__ . '/includes/moved.php';
require_once __DIR__ . '/includes/missing.php';
require_once __DIR__ . '/includes/deleted.php';
require_once __DIR__ . '/includes/links.php';
require_once __DIR__ . '/includes/health.php';
require_once __DIR__ . '/includes/alert.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/pages.php';
	require_once __DIR__ . '/includes/undo.php';
	require_once __DIR__ . '/includes/form.php';
	require_once __DIR__ . '/includes/lists.php';
	require_once __DIR__ . '/includes/repair.php';
	require_once __DIR__ . '/includes/others.php';
	require_once __DIR__ . '/includes/transfer.php';
	require_once __DIR__ . '/includes/setup.php';
	require_once __DIR__ . '/includes/admin.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_forward',
			array(
				'follow_slugs' => 1,
				'code'         => '301',
				'ask_deleted'  => 1,
				'languages'    => '',
				'alert'        => 0,
				'log_missing'  => 1,
				'skip_files'   => 1,
				'days'         => 30,
			),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

/**
 * Name of one of the tables.
 *
 * @param string $name rules, missing or links.
 * @return string
 */
function table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'openplug_forward_' . $name;
}

/**
 * Creates or updates the tables.
 */
function install() {
	global $wpdb;
	$before = get_option( 'openplug_forward_db' );
	if ( false === $before ) {
		settings()->begin(); // It was never here: the first steps.
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$collate = $wpdb->get_charset_collate();
	$rules   = table( 'rules' );
	$missing = table( 'missing' );
	$links   = table( 'links' );
	dbDelta(
		"CREATE TABLE $rules (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(2000) NOT NULL,
			kind varchar(10) NOT NULL DEFAULT 'exact',
			target varchar(2000) NOT NULL DEFAULT '',
			code smallint(5) unsigned NOT NULL DEFAULT 301,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			auto tinyint(1) NOT NULL DEFAULT 0,
			lang tinyint(1) NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime DEFAULT NULL,
			starts datetime DEFAULT NULL,
			ends datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY source (source(191)),
			KEY kind (kind)
		) $collate;"
	);
	dbDelta(
		"CREATE TABLE $missing (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hash char(32) NOT NULL,
			url varchar(2000) NOT NULL,
			referrer varchar(2000) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			people bigint(20) unsigned NOT NULL DEFAULT 0,
			engine tinyint(1) NOT NULL DEFAULT 0,
			plain tinyint(1) NOT NULL DEFAULT 0,
			ignored tinyint(1) NOT NULL DEFAULT 0,
			last_hit datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash),
			KEY last_hit (last_hit)
		) $collate;"
	);
	dbDelta(
		"CREATE TABLE $links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			place varchar(10) NOT NULL DEFAULT 'content',
			url varchar(2000) NOT NULL,
			address varchar(2000) NOT NULL,
			state varchar(10) NOT NULL DEFAULT 'moved',
			PRIMARY KEY  (id),
			KEY post_id (post_id)
		) $collate;"
	);
	if ( $before && version_compare( $before, '1.1.0', '<' ) ) {
		sort_old_rows();
	}
	if ( $before ) {
		forget_solved(); // Older versions left in the list what a redirect answers already.
	}
	if ( ! wp_next_scheduled( 'openplug_forward_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'openplug_forward_daily' );
	}
	update_option( 'openplug_forward_db', TABLES );
	plan_scan();
}

// On every request and not only in the admin: after an automatic update, visitors come first.
add_action(
	'init',
	function () {
		if ( TABLES !== get_option( 'openplug_forward_db' ) ) {
			install();
		}
	},
	0
);
register_activation_hook( __FILE__, __NAMESPACE__ . '\\install' );
register_deactivation_hook(
	__FILE__,
	function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			wp_clear_scheduled_hook( 'openplug_forward_daily' );
			wp_clear_scheduled_hook( 'openplug_forward_links' );
			wp_clear_scheduled_hook( 'openplug_forward_moment' );
			$site && restore_current_blog();
		}
	}
);
