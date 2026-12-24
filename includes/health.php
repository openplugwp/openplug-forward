<?php
/**
 * What the redirects say elsewhere: in Site Health, in the summary of the week, in the privacy policy.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_filter( 'site_status_tests', __NAMESPACE__ . '\\register_health_test' );
add_filter( 'openplug_weekly', __NAMESPACE__ . '\\weekly' );
add_action( 'admin_init', __NAMESPACE__ . '\\suggest_policy' );

/**
 * Adds our check to Site Health. Without the list of addresses not found there is nothing to say.
 *
 * @param array $tests Checks.
 * @return array
 */
function register_health_test( $tests ) {
	if ( settings()->get( 'log_missing' ) && get_option( 'openplug_forward_db' ) ) {
		$tests['direct']['openplug_forward'] = array(
			'label' => __( 'Redirects', 'openplug-forward' ),
			'test'  => __NAMESPACE__ . '\\health_test',
		);
	}
	return $tests;
}

/**
 * Redirects that lead to an address of this site where visitors found nothing, and those that lead to each other.
 * Somebody must have been there: only then it is told.
 *
 * @return object[] Rules by ID. Those that go in circles have "circle".
 */
function broken() {
	global $wpdb;
	static $broken = null;
	if ( null !== $broken ) {
		return $broken;
	}
	$broken = array();
	$found  = array();
	// phpcs:disable WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
	$days = in_its_days();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE enabled = 1 AND code < 400 AND kind <> 'regex' AND target NOT LIKE %s AND $days ORDER BY hits DESC LIMIT 5000", table( 'rules' ), '%*%' ) ) as $rule ) {
		if ( '/' === $rule->target[0] || is_here( $rule->target ) ) {
			$found[ md5( as_listed( normalize( $rule->target ) ) ) ][] = array( $rule, false );
			if ( 'exact' === $rule->kind ) {
				$found[ md5( as_listed( $rule->source ) ) ][] = array( $rule, true ); // A circle is stopped where it starts.
			}
		}
	}
	foreach ( array_chunk( array_keys( $found ), 500 ) as $some ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT hash, last_hit, plain FROM %i WHERE ignored = 0 AND hash IN (' . implode( ',', array_fill( 0, count( $some ), '%s' ) ) . ')', array_merge( array( table( 'missing' ) ), $some ) ) ) as $row ) {
			foreach ( $found[ $row->hash ] as list( $rule, $start ) ) {
				if ( $rule->last_hit && $row->last_hit < $rule->last_hit ) {
					continue; // Used again after that, and not lost: the page is back.
				}
				if ( $rule->auto && 'exact' === $rule->kind && something_at( $rule->source ) ) {
					continue; // It acts only where there is nothing, and now there is a page.
				}
				if ( in_circles( $rule ) ) {
					$rule->circle        = true;
					$broken[ $rule->id ] = $rule;
				} elseif ( ! $start && ( $row->plain || false !== strpos( $rule->target, '?' ) ) && ! something_at( $rule->target ) && ! next_stop( $rule->target ) ) {
					$broken[ $rule->id ] = $rule; // Asked for as it is: what follows a question mark can be anything.
				}
			}
		}
	}
	// phpcs:enable
	return $broken;
}

/**
 * Says whether a redirect takes visitors where there is nothing.
 *
 * @return array
 */
function health_test() {
	$count = count( broken() );
	return array(
		'test'        => 'openplug_forward',
		'status'      => $count ? 'recommended' : 'good',
		'badge'       => array(
			'label' => __( 'Redirects', 'openplug-forward' ),
			'color' => 'blue',
		),
		/* translators: %s: number of redirects. */
		'label'       => $count ? sprintf( _n( '%s redirect takes visitors to a page that is not there', '%s redirects take visitors to pages that are not there', $count, 'openplug-forward' ), number_format_i18n( $count ) ) : __( 'No redirect was seen taking visitors to a missing page', 'openplug-forward' ),
		'description' => '<p>' . esc_html( $count ? __( 'They follow the redirect and read “not found”. Choose another page for it.', 'openplug-forward' ) : __( 'When somebody follows a redirect and finds nothing, you are told here.', 'openplug-forward' ) ) . '</p>',
		'actions'     => $count ? '<p><a href="' . esc_url( admin_url( 'admin.php?page=openplug-forward&tab=rules' ) ) . '">' . esc_html__( 'See the redirects', 'openplug-forward' ) . '</a></p>' : '',
	);
}

/**
 * Says how the week went.
 *
 * @param array[] $parts Parts of the summary.
 * @return array[]
 */
function weekly( $parts ) {
	global $wpdb;
	if ( ! get_option( 'openplug_forward_db' ) ) {
		return $parts;
	}
	$lines = array();
	$since = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
	// phpcs:disable WordPress.DB
	$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_hit > %s', table( 'rules' ), $since ) );
	$lost = $wpdb->get_results( $wpdb->prepare( 'SELECT url, people FROM %i WHERE ignored = 0 AND people > 2 AND last_hit > %s ORDER BY people DESC LIMIT 100', table( 'missing' ), $since ) );
	// phpcs:enable
	$ask   = count( deleted() );
	$links = count_links()['lost'];
	if ( $used ) {
		/* translators: %s: number of redirects. */
		$lines[] = sprintf( _n( '%s redirect was used.', '%s redirects were used.', $used, 'openplug-forward' ), number_format_i18n( $used ) );
	}
	if ( $lost ) {
		/* translators: 1: number of addresses, 2: the address asked for most, 3: how many times. */
		$lines[] = sprintf( _n( 'People look for %1$s address that is not there: %2$s, %3$s times so far.', 'People look for %1$s addresses that are not there. The first is %2$s, %3$s times so far.', count( $lost ), 'openplug-forward' ), number_format_i18n( count( $lost ) ), mb_substr( $lost[0]->url, 0, 80 ), number_format_i18n( $lost[0]->people ) );
	}
	if ( $links ) {
		/* translators: %s: number of links. */
		$lines[] = sprintf( _n( '%s link in your pages leads to nothing.', '%s links in your pages lead to nothing.', $links, 'openplug-forward' ), number_format_i18n( $links ) );
	}
	if ( $ask ) {
		/* translators: %s: number of pages. */
		$lines[] = sprintf( _n( '%s page was deleted: choose where its visitors go.', '%s pages were deleted: choose where their visitors go.', $ask, 'openplug-forward' ), number_format_i18n( $ask ) );
	}
	$parts['openplug-forward'] = array(
		'name'       => __( 'Redirects', 'openplug-forward' ),
		'url'        => admin_url( 'admin.php?page=openplug-forward' ),
		'capability' => 'manage_options',
		'lines'      => $lines,
	);
	return $parts;
}

/**
 * Suggests a text for the privacy policy.
 */
function suggest_policy() {
	if ( function_exists( 'wp_add_privacy_policy_content' ) && settings()->get( 'log_missing' ) ) {
		wp_add_privacy_policy_content( 'OPForward', '<p>' . esc_html__( 'When you open an address that does not exist, we count it, together with the page that led you there, to repair the link. We do not keep who you are, your IP address or your browser.', 'openplug-forward' ) . '</p>' );
	}
}
