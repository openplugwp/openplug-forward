<?php
/**
 * Redirects that work only in some days: an offer, a season. Before and after them everything is as if they were not there.
 *
 * The moments are kept in UTC: "starts" is the midnight, in the time of the site, that begins the first day; "ends" the
 * one that follows the last.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'openplug_forward_moment', __NAMESPACE__ . '\\moment' );

/**
 * Condition for the rules whose days are these.
 *
 * @return string SQL.
 */
function in_its_days() {
	global $wpdb;
	$now = current_time( 'mysql', true );
	return $wpdb->prepare( '( starts IS NULL OR starts <= %s ) AND ( ends IS NULL OR ends > %s )', $now, $now );
}

/**
 * Whether a rule works only in some days.
 *
 * @param object|array $rule Rule.
 * @return bool
 */
function is_timed( $rule ) {
	$rule = (array) $rule;
	return ! empty( $rule['starts'] ) || ! empty( $rule['ends'] );
}

/**
 * Where a rule is with its days.
 *
 * @param object|array $rule Rule.
 * @return string always, before, now or over.
 */
function days_of( $rule ) {
	$rule = (array) $rule;
	if ( ! is_timed( $rule ) ) {
		return 'always';
	}
	$now = current_time( 'mysql', true );
	if ( ! empty( $rule['ends'] ) && $rule['ends'] <= $now ) {
		return 'over';
	}
	return ! empty( $rule['starts'] ) && $rule['starts'] > $now ? 'before' : 'now';
}

/**
 * The moment when a day starts or ends, from what a date field sends.
 *
 * @param string $day Such as 2026-12-24.
 * @param bool   $end Whether the whole day counts.
 * @return string|null UTC, as in the database. Null when it is not a day.
 */
function moment_of( $day, $end = false ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $day ), $part ) || ! checkdate( (int) $part[2], (int) $part[3], (int) $part[1] ) ) {
		return null;
	}
	$date = new \DateTimeImmutable( trim( $day ) . ' 00:00:00', wp_timezone() );
	return ( $end ? $date->modify( '+1 day' ) : $date )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
}

/**
 * The day of a moment of the database, in the time of the site.
 *
 * @param string|null $utc    Moment, or a day, which stays as it is.
 * @param bool        $end    Whether it is the end of the last day.
 * @param string      $format Format of the date.
 * @return string Empty when there is none.
 */
function day_of( $utc, $end = false, $format = 'Y-m-d' ) {
	if ( ! $utc || strlen( $utc ) <= 10 ) {
		return (string) $utc;
	}
	return (string) wp_date( $format, (int) strtotime( $utc . ' UTC' ) - ( $end ? 1 : 0 ) );
}

/**
 * The days of a rule, in words.
 *
 * @param object|array $rule Rule.
 * @return string Empty when it always works.
 */
function days_text( $rule ) {
	$rule = (array) $rule;
	$date = (string) get_option( 'date_format' );
	$from = day_of( isset( $rule['starts'] ) ? $rule['starts'] : null, false, $date );
	$to   = day_of( isset( $rule['ends'] ) ? $rule['ends'] : null, true, $date );
	if ( '' !== $from && '' !== $to ) {
		/* translators: 1: first day, 2: last day. */
		return sprintf( __( 'From %1$s to %2$s', 'openplug-forward' ), $from, $to );
	}
	if ( '' !== $from ) {
		/* translators: %s: a day. */
		return sprintf( __( 'From %s', 'openplug-forward' ), $from );
	}
	/* translators: %s: a day. */
	return '' === $to ? '' : sprintf( __( 'Until %s', 'openplug-forward' ), $to );
}

/**
 * The rule that would be in the way of another: the one with the same old address and, for those that work in some
 * days, with some days in common.
 *
 * @param string $source Old address, normalized, or regular expression.
 * @param string $kind   Kind of rule.
 * @param array  $dates  starts and ends.
 * @param int    $id     Rule that does not count.
 * @return object|null
 */
function in_the_way( $source, $kind, array $dates, $id = 0 ) {
	if ( ! is_timed( $dates ) ) {
		return existing( $source, $kind );
	}
	foreach ( all_with( $source, $kind ) as $rule ) {
		if ( is_timed( $rule ) && (int) $rule->id !== $id && ( ! $rule->ends || ! $dates['starts'] || $rule->ends > $dates['starts'] ) && ( ! $dates['ends'] || ! $rule->starts || $dates['ends'] > $rule->starts ) ) {
			return $rule;
		}
	}
	return null;
}

/**
 * Plans the next time a rule starts or ends: page caches must know.
 */
function plan_moment() {
	global $wpdb;
	if ( TABLES !== get_option( 'openplug_forward_db' ) ) {
		return;
	}
	$now  = current_time( 'mysql', true );
	$next = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(moment) FROM ( SELECT starts AS moment FROM %i WHERE enabled = 1 AND starts > %s UNION ALL SELECT ends FROM %i WHERE enabled = 1 AND ends > %s ) AS moments', table( 'rules' ), $now, table( 'rules' ), $now ) ); // phpcs:ignore WordPress.DB
	$time = $next ? (int) strtotime( $next . ' UTC' ) : 0;
	if ( (int) wp_next_scheduled( 'openplug_forward_moment' ) === $time ) {
		return;
	}
	wp_clear_scheduled_hook( 'openplug_forward_moment' );
	if ( $time ) {
		wp_schedule_single_event( $time, 'openplug_forward_moment' );
	}
}

/**
 * A rule started or ended.
 */
function moment() {
	changed();
	plan_moment();
}
