<?php
/**
 * Lists the addresses that visitors ask for and don't exist, with robots and attacks apart.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', __NAMESPACE__ . '\\log_missing', 99 );
add_action( 'openplug_forward_daily', __NAMESPACE__ . '\\prune' );
add_action( 'openplug_forward_daily', __NAMESPACE__ . '\\forget_solved' );
add_action( 'transition_post_status', __NAMESPACE__ . '\\forget_found', 10, 3 );

/**
 * Counts a "not found" answer. Stores no data about the visitor: queries can hold names,
 * addresses and keys, so they are kept only when they say which page was asked for. The name of
 * the browser is looked at now, to tell people from robots, and never written down.
 */
function log_missing() {
	global $wpdb;
	if ( ! is_404() || ! settings()->get( 'log_missing' ) || empty( $_SERVER['REQUEST_URI'] ) || ! get_option( 'openplug_forward_db' ) || is_trial() ) {
		return;
	}
	$full  = normalize( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
	$path  = strtok( $full, '?' );
	$url   = as_listed( $full );
	$plain = '' === without_tracking( substr( $full, strlen( $path ) + 1 ) ) ? 1 : 0; // The address itself, without anything that asks for something else.
	if ( strlen( $url ) > 2000 || ( settings()->get( 'skip_files' ) && preg_match( '~\.(?:php|js|css|map|ico|png|jpe?g|gif|webp|avif|svg|woff2?|txt|xml|env|zip|sql|bak)$~i', $path ) ) ) {
		return;
	}
	if ( ! $plain && $url === $path && something_at( $path ) ) {
		return; // The page is there: what is not is its page 99, or whatever was asked for after it.
	}
	$referrer = esc_url_raw( substr( (string) strtok( (string) wp_get_raw_referer(), '?#' ), 0, 2000 ) );
	$agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
	$linked   = '' !== $referrer && is_here( $referrer ) && normalize( $referrer ) !== normalize( $path ) ? 1 : 0; // A page of this site leads there.
	$people   = ! is_attack( $url ) && ( $linked || ! is_robot( $agent ) ) ? 1 : 0;
	$engine   = preg_match( '~googlebot|bingbot|duckduckbot|applebot|yandexbot|baiduspider|qwantbot~i', $agent ) ? 1 : 0;
	$now      = current_time( 'mysql', true );
	$table    = table( 'missing' );
	// phpcs:ignore WordPress.DB
	$rows = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (hash, url, referrer, hits, people, engine, plain, last_hit) VALUES (%s, %s, %s, 1, %d, %d, %d, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, people = people + %d, engine = GREATEST(engine, %d), plain = GREATEST(plain, %d), referrer = IF(%d OR referrer = \'\', %s, referrer), last_hit = %s', $table, md5( $url ), $url, $referrer, $people, $engine, $plain, $now, $people, $engine, $plain, $linked, $referrer, $now ) );
	if ( 1 === $rows && 1 === wp_rand( 1, 100 ) ) {
		prune(); // A program that tries thousands of addresses must not fill the database before tonight.
	}
}

/**
 * How an address is written in the list: without what follows the question mark, which can be personal, unless
 * it says which page was asked for.
 *
 * @param string $address Address, normalized.
 * @return string
 */
function as_listed( $address ) {
	$path  = (string) strtok( $address, '?' );
	$query = without_tracking( substr( $address, strlen( $path ) + 1 ) );
	return $path . ( '' !== $query && ( normalize( base() . '/' ) === $path || preg_match( '~^/$|\.\w+$~', $path ) ) ? '?' . $query : '' ); // Such as /?p=12 and /page.asp?id=12.
}

/**
 * Whether who asks is a program and not a person with a browser. When in doubt, it is a person.
 *
 * @param string $agent Name the browser gives itself.
 * @return bool
 */
function is_robot( $agent ) {
	return ! preg_match( '~^(?:Mozilla|Opera)/~', $agent ) // Every browser starts like this.
		|| preg_match( '~(?<!cu)bot\b|crawl|spider|slurp|headless|lighthouse|pagespeed|monitor|scanner|preview|facebookexternalhit|bytespider|python|curl|compatible; \w*(?:seo|check|index|search)~i', $agent )
		|| ( empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) && empty( $_SERVER['HTTP_SEC_FETCH_MODE'] ) && empty( $_SERVER['HTTP_REFERER'] ) ); // Browsers always say at least one.
}

/**
 * Whether an address is one of those tried to break into sites, or asked for by programs only.
 *
 * @param string $url Address, normalized.
 * @return bool
 */
function is_attack( $url ) {
	return (bool) preg_match(
		'~/\.|/wp-(?:admin|includes|config|login|json|content/(?!uploads/))|xmlrpc|/(?:phpmyadmin|pma|myadmin|adminer|cgi-bin|phpunit|eval-stdin|boaform|solr|actuator|hnap1|autodiscover|telescope|_profiler|_ignition|server-status|jenkins|struts2?|webshell|owa|geoserver|manager/html|vendor/phpunit)(?:[/.?]|$)|[?&]author=\d|\.\.[/\\\\]|[<>]|%3c|%00|\$\{|\bunion\b.+\bselect\b|/etc/passwd|base64_|\.(?:env|sql|bak|cgi|jsp|action)(?:[?/]|$)~i',
		$url
	);
}

/**
 * Condition for the rows of a view of the list.
 *
 * @param string $view worth (asked for by people, or linked from the site), robots, or ignored.
 * @return string SQL.
 */
function where( $view ) {
	$all = array(
		'worth'   => 'ignored = 0 AND people > 0',
		'robots'  => 'ignored = 0 AND people = 0',
		'ignored' => 'ignored = 1',
	);
	return isset( $all[ $view ] ) ? $all[ $view ] : $all['worth'];
}

/**
 * How many addresses there are in each view, and how many were asked for more than twice.
 *
 * @return array{worth:int,robots:int,ignored:int,often:int}
 */
function count_missing() {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(ignored = 0 AND people > 0) AS worth, SUM(ignored = 0 AND people = 0) AS robots, SUM(ignored = 1) AS ignored, SUM(ignored = 0 AND people > 2) AS often FROM %i', table( 'missing' ) ), ARRAY_A );
	return array_map( 'intval', array_merge( array( 'worth' => 0, 'robots' => 0, 'ignored' => 0, 'often' => 0 ), (array) $row ) );
}

/**
 * Something was published: its address is found again.
 *
 * @param string   $after  Status now.
 * @param string   $before Status before.
 * @param \WP_Post $post   Post.
 */
function forget_found( $after, $before, $post ) {
	global $wpdb;
	if ( 'publish' === $after && 'publish' !== $before && is_post_type_viewable( $post->post_type ) && get_option( 'openplug_forward_db' ) ) {
		$wpdb->delete( table( 'missing' ), array( 'hash' => md5( normalize( path_of( (string) get_permalink( $post ) ) ) ) ) ); // phpcs:ignore WordPress.DB
	}
}

/**
 * Takes off the list the addresses that a redirect answers now: also those in a folder, or in another language.
 * The ignored ones stay, or they would come back when the redirect goes.
 *
 * @return array[] What was taken off, to put it back.
 */
function forget_solved() {
	global $wpdb;
	if ( ! get_option( 'openplug_forward_db' ) ) {
		return array();
	}
	$table = table( 'missing' );
	$gone  = array();
	rules_at_hand( true );
	// phpcs:disable WordPress.DB
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ignored = 0 ORDER BY people DESC, hits DESC LIMIT 10000', $table ), ARRAY_A ) as $row ) {
		$found = find( $row['url'], 0 );
		$found = $found ? $found : find( $row['url'], 1 );
		$found = $found ? $found : find_in_language( $row['url'] );
		// One that goes in circles is not followed, and one that leads to itself neither.
		if ( $found && ! is_protected( $row['url'] ) && ( $found['rule']->code >= 400 || ! endless( $row['url'], $found['target'] ) ) ) {
			$gone[] = $row;
		}
	}
	rules_at_hand( false );
	foreach ( array_chunk( array_map( 'intval', array_column( $gone, 'id' ) ), 500 ) as $some ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', $some ) . ')', $table ) );
	}
	// phpcs:enable
	return $gone;
}

/**
 * Deletes old rows and keeps the list under 5000: robots go first. What somebody chose to ignore
 * stays, or it would come back.
 */
function prune() {
	global $wpdb;
	$table = table( 'missing' );
	$days  = (int) settings()->get( 'days' );
	// phpcs:disable WordPress.DB
	if ( $days > 0 ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ignored = 0 AND last_hit < %s', $table, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
	$extra = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ignored = 0', $table ) ) - 5000;
	if ( $extra > 0 ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ignored = 0 ORDER BY people > 0, hits, last_hit LIMIT %d', $table, $extra ) );
	}
	// phpcs:enable
}

/**
 * Tells people from robots in a list kept before there was a difference: what is not known to be
 * an attack stays in sight.
 */
function sort_old_rows() {
	global $wpdb;
	$table = table( 'missing' );
	$ids   = array();
	// phpcs:disable WordPress.DB
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, url FROM %i LIMIT 10000', $table ) ) as $row ) {
		if ( is_attack( $row->url ) ) {
			$ids[] = (int) $row->id;
		}
	}
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET people = hits WHERE people = 0', $table ) );
	foreach ( array_chunk( $ids, 500 ) as $some ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET people = 0 WHERE id IN (' . implode( ',', $some ) . ')', $table ) );
	}
	// phpcs:enable
}
