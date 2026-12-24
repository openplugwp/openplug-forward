<?php
/**
 * A short email when something breaks: a redirect that leads to nothing, an address many people look for, a link in
 * the pages that leads nowhere. Each is told once. When there is nothing new, nothing leaves.
 *
 * Off until somebody turns it on. It goes to the address chosen in Home for all the plugins.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

const TOLD = 'openplug_forward_alerted';

add_action( 'openplug_forward_daily', __NAMESPACE__ . '\\alert', 20 );
add_action( 'update_option_openplug_forward', __NAMESPACE__ . '\\alert_turned_on', 10, 2 );

/**
 * What is broken now.
 *
 * @return array[] Each with text (a sentence) and, where a page says more, url. By a name that stays the same while it lasts.
 */
function what_is_broken() {
	global $wpdb;
	$list = array();
	foreach ( broken() as $rule ) {
		$list[ 'rule ' . $rule->id . ' ' . $rule->target ] = array(
			/* translators: 1: old address, 2: new address. */
			'text' => sprintf( empty( $rule->circle ) ? __( 'Who opens %1$s is sent to %2$s, and finds nothing.', 'openplug-forward' ) : __( '%1$s leads to %2$s, which leads back to it: nobody arrives.', 'openplug-forward' ), $rule->source, $rule->target ),
			'url'  => admin_url( 'admin.php?page=openplug-forward&tab=rules&edit=' . (int) $rule->id ),
		);
	}
	// phpcs:disable WordPress.DB
	if ( settings()->get( 'log_missing' ) ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT url, people FROM %i WHERE ' . where( 'worth' ) . ' AND people > 4 AND last_hit > %s ORDER BY people DESC LIMIT 200', table( 'missing' ), gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) ) as $row ) {
			$list[ 'missing ' . $row->url ] = array(
				/* translators: 1: an address, 2: how many times. */
				'text' => sprintf( _n( '%1$s is not there, and people opened it %2$s time.', '%1$s is not there, and people opened it %2$s times.', (int) $row->people, 'openplug-forward' ), $row->url, number_format_i18n( $row->people ) ),
				'url'  => admin_url( 'admin.php?page=openplug-forward&tab=missing' ),
			);
		}
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, address FROM %i WHERE state = 'lost' ORDER BY id LIMIT 200", table( 'links' ) ) ) as $row ) {
		if ( isset( $list[ 'missing ' . as_listed( normalize( $row->address ) ) ] ) ) {
			continue; // Told already, as an address.
		}
		$list[ 'link ' . $row->post_id . ' ' . $row->address ] = array(
			/* translators: 1: name of a page, 2: an address. */
			'text' => sprintf( __( 'In “%1$s” a link leads to %2$s, where there is nothing.', 'openplug-forward' ), html_entity_decode( wp_strip_all_tags( get_the_title( (int) $row->post_id ) ), ENT_QUOTES, 'UTF-8' ), $row->address ),
			'url'  => admin_url( 'admin.php?page=openplug-forward&tab=rules&links=1' ),
		);
	}
	// phpcs:enable
	return $list;
}

/**
 * Who turns the email on sees on the page what is broken today: the first email is about what breaks from now on.
 *
 * @param mixed $old Old settings.
 * @param mixed $new New settings.
 */
function alert_turned_on( $old, $new ) {
	if ( empty( $old['alert'] ) && ! empty( $new['alert'] ) && get_option( 'openplug_forward_db' ) ) {
		update_option( TOLD, array_map( 'md5', array_keys( what_is_broken() ) ), false );
	}
}

/**
 * Writes the email, when something broke since the last one.
 */
function alert() {
	if ( ! settings()->get( 'alert' ) ) {
		delete_option( TOLD );
		return;
	}
	$told = get_option( TOLD );
	$told = is_array( $told ) ? $told : array();
	$now  = what_is_broken();
	$all  = array_map( 'md5', array_keys( $now ) );
	$new  = array();
	foreach ( $now as $name => $one ) {
		if ( ! in_array( md5( $name ), $told, true ) ) {
			$new[] = $one;
		}
	}
	if ( ! $new ) {
		update_option( TOLD, $all, false ); // What was repaired can be told again, if it breaks again.
		return;
	}
	$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	/* translators: 1: number of things, 2: name of the site. */
	$subject = sprintf( _n( '%1$s address to repair on %2$s', '%1$s addresses to repair on %2$s', count( $new ), 'openplug-forward' ), number_format_i18n( count( $new ) ), $site );
	$html    = '<ul style="margin:0;padding-left:20px">';
	foreach ( array_slice( $new, 0, 5 ) as $one ) {
		$html .= '<li style="margin:0 0 8px">' . esc_html( $one['text'] ) . ' <a href="' . esc_url( $one['url'] ) . '">' . esc_html__( 'Repair', 'openplug-forward' ) . '</a></li>';
	}
	$html .= '</ul>';
	if ( count( $new ) > 5 ) {
		/* translators: %s: number of addresses. */
		$html .= '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-forward' ), number_format_i18n( count( $new ) - 5 ) ) ) . '</p>';
	}
	$html .= '<p style="color:#646970">' . esc_html__( 'You read this once for each address. If you do not want these messages, turn them off in the settings of Redirects.', 'openplug-forward' ) . '</p>';
	if ( Suite::tell( $subject, $html, admin_url( 'admin.php?page=openplug-forward' ), __( 'See the redirects', 'openplug-forward' ) ) ) {
		update_option( TOLD, $all, false );
	} // Otherwise it is tried again tomorrow.
}
