<?php
/**
 * Looks in the background for the links inside the pages that lead to an old address, or to nothing.
 *
 * What it finds is in a table of its own. Nothing is changed here: repair.php does it, when somebody asks.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

const SCAN = 'openplug_forward_scan';

add_action( 'openplug_forward_links', __NAMESPACE__ . '\\scan' );
add_action( 'openplug_forward_daily', __NAMESPACE__ . '\\plan_scan' );
add_action( 'save_post', __NAMESPACE__ . '\\check_saved' );

/**
 * Kinds of content where links are looked for: pages, and the parts that many pages share.
 *
 * @return string[]
 */
function link_types() {
	return array_merge(
		array_values( array_filter( get_post_types( array( 'public' => true ) ), __NAMESPACE__ . '\\has_pages' ) ),
		array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'nav_menu_item' )
	);
}

/**
 * Starts looking from the first page again, soon: many redirects can be added in a row.
 */
function plan_scan() {
	static $planned = false;
	if ( $planned || ! get_option( 'openplug_forward_db' ) ) {
		return;
	}
	$planned        = true;
	add_action( 'shutdown', __NAMESPACE__ . '\\plan_moment' ); // Once the rules are as they will be.
	$state          = scan_state();
	$state['at']    = 0;
	$state['asked'] = microtime( true );
	update_option( SCAN, $state, false );
	if ( ! wp_next_scheduled( 'openplug_forward_links' ) ) {
		wp_schedule_single_event( time() + 30, 'openplug_forward_links' );
	}
}

/**
 * How far the search is.
 *
 * @return array{at:int,seen:int,all:int,done:int,asked:float} Last page looked at (0 when it starts), how many so far, how many the last whole time, when that ended, and when somebody last asked for it.
 */
function scan_state() {
	$state = get_option( SCAN );
	return ( is_array( $state ) ? $state : array() ) + array(
		'at'    => 0,
		'seen'  => 0,
		'all'   => 0,
		'done'  => 0,
		'asked' => 0,
	);
}

/**
 * Looks at some pages, for ten seconds at most, and plans the others.
 *
 * @return bool Whether all of them were seen.
 */
function scan() {
	global $wpdb;
	$state = scan_state();
	$end   = microtime( true ) + 10;
	$types = link_types();
	$seen  = $state['at'] ? $state['seen'] : 0;
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	rules_at_hand( true );
	do {
		// phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_content FROM $wpdb->posts WHERE ID > %d AND post_status = 'publish' AND post_type IN ($in) ORDER BY ID LIMIT 50", array_merge( array( $state['at'] ), $types ) ) );
		if ( $rows ) {
			check_posts( $rows );
			$state['at'] = (int) end( $rows )->ID;
			$seen       += count( $rows );
		}
	} while ( $rows && microtime( true ) < $end );
	rules_at_hand( false );
	$state['seen'] = $seen;
	wp_cache_delete( SCAN, 'options' );
	if ( scan_state()['asked'] !== $state['asked'] ) { // The redirects changed meanwhile: from the first page again.
		$state['asked'] = scan_state()['asked'];
		$state['at']    = 0;
		$rows           = true;
	}
	if ( $rows ) {
		update_option( SCAN, $state, false );
		if ( ! wp_next_scheduled( 'openplug_forward_links' ) ) {
			wp_schedule_single_event( time() + 5, 'openplug_forward_links' );
		}
		return false;
	}
	// phpcs:ignore WordPress.DB
	$wpdb->query( $wpdb->prepare( "DELETE l FROM %i l LEFT JOIN $wpdb->posts p ON p.ID = l.post_id AND p.post_status = 'publish' WHERE p.ID IS NULL", table( 'links' ) ) );
	update_option(
		SCAN,
		array(
			'at'    => 0,
			'seen'  => 0,
			'all'   => $seen,
			'done'  => time(),
			'asked' => $state['asked'],
		),
		false
	);
	return true;
}

/**
 * A page that had links to repair was saved: it is looked at again when the request ends, with all its fields in place.
 *
 * @param int $id Post ID.
 */
function check_saved( $id ) {
	global $wpdb;
	static $again = array();
	if ( isset( $again[ $id ] ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || TABLES !== get_option( 'openplug_forward_db' ) ) {
		return;
	}
	// phpcs:ignore WordPress.DB
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d LIMIT 1', table( 'links' ), $id ) ) ) {
		return;
	}
	$again[ $id ] = true;
	add_action(
		'shutdown',
		static function () use ( $id ) {
			$post = get_post( $id );
			check_posts( $post && 'publish' === $post->post_status ? array( $post ) : array(), array( $id ) );
		}
	);
}

/**
 * Notes the links to repair of some pages, in place of those noted before.
 *
 * @param object[] $posts Posts, with ID, post_type and post_content.
 * @param int[]    $ids   Their IDs, when some are not there any more.
 */
function check_posts( array $posts, array $ids = array() ) {
	global $wpdb;
	$ids  = $ids ? $ids : array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );
	$list = implode( ',', $ids );
	$keys = array_merge( array( '_menu_item_url', '_menu_item_type' ), array_keys( builders() ), array_filter( array_values( builders() ) ) );
	$meta = array();
	// phpcs:disable WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
	foreach ( $posts ? $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id IN ($list) AND meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', $keys ) ) : array() as $row ) {
		$meta[ (int) $row->post_id ][ $row->meta_key ] = (string) $row->meta_value;
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE post_id IN ($list)", table( 'links' ) ) );
	foreach ( $posts as $post ) {
		$fields = isset( $meta[ (int) $post->ID ] ) ? $meta[ (int) $post->ID ] : array();
		foreach ( links_of( $post, $fields ) as $url => $place ) {
			$address = address_of_link( (string) $url );
			$fix     = '' === $address ? null : fix_for( $address );
			if ( $fix && strlen( $url ) <= 2000 && strlen( $address ) <= 2000 ) {
				$wpdb->insert(
					table( 'links' ),
					array(
						'post_id' => (int) $post->ID,
						'place'   => $place,
						'url'     => $url,
						'address' => $address,
						'state'   => $fix['state'],
					)
				);
			}
		}
	}
	// phpcs:enable
}

/**
 * Fields that say that a page is made with a page builder, and the field where that keeps the page. Empty when it is
 * in the content, in a form of its own.
 *
 * @return string[]
 */
function builders() {
	return array(
		'_elementor_edit_mode'         => '_elementor_data',
		'_fl_builder_enabled'          => '_fl_builder_data',
		'_bricks_page_content_2'       => '_bricks_page_content_2',
		'_breakdance_data'             => '_breakdance_data',
		'_ct_builder_json'             => '_ct_builder_json',
		'ct_builder_shortcodes'        => 'ct_builder_shortcodes',
		'_themify_builder_settings_json' => '_themify_builder_settings_json',
		'_cornerstone_data'            => '_cornerstone_data',
		'_et_pb_use_builder'           => '',
		'_wpb_vc_js_status'            => '',
	);
}

/**
 * Whether a page builder makes a page, given its fields.
 *
 * @param string[] $fields Fields by name.
 * @return bool
 */
function is_built( array $fields ) {
	foreach ( array_keys( builders() ) as $key ) {
		if ( isset( $fields[ $key ] ) && ! in_array( $fields[ $key ], array( '', '0', 'off', 'false', '[]', 'a:0:{}' ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Every link of a page, as it is written once the codes of HTML and JSON are read.
 *
 * @param object   $post   Post.
 * @param string[] $fields Its fields, see check_posts().
 * @return string[] Address => where it is: content, menu, or builder for what only a page builder can change.
 */
function links_of( $post, array $fields ) {
	$links = array();
	if ( 'nav_menu_item' === $post->post_type ) {
		$custom = isset( $fields['_menu_item_type'] ) && 'custom' === $fields['_menu_item_type'];
		return $custom && ! empty( $fields['_menu_item_url'] ) ? array( $fields['_menu_item_url'] => 'menu' ) : array();
	}
	if ( ! is_built( $fields ) ) {
		each_link(
			(string) $post->post_content,
			static function ( $place, $url ) use ( &$links ) {
				$links[ $url ] = 'content';
				return null;
			}
		);
		return $links;
	}
	// In any form they keep it, an address has quotes around, or something that ends it. The bars in between only escape.
	$text = (string) $post->post_content;
	foreach ( array_filter( builders() ) as $key ) {
		$text .= ' ' . ( isset( $fields[ $key ] ) ? $fields[ $key ] : '' );
	}
	$text = str_replace( array( '\\', '&quot;', '&amp;' ), array( '', '"', '&' ), $text );
	preg_match_all( '~(?:href=["\']|"(?:url|href|link)"\s*:\s*"|s:\d+:"(?=https?://|/)|\w*(?:url|link)\w*=["\'](?:url:)?)([^"\'|<>\s]+)~i', $text, $found );
	foreach ( $found[1] as $url ) {
		$links[ preg_match( '~^https?%3A~i', $url ) ? rawurldecode( $url ) : $url ] = 'builder';
	}
	return $links;
}

/**
 * Goes through the links of a text, and can change them.
 *
 * @param string   $text   Content of a post.
 * @param callable $change Gets the number of the link, its address, and how it is written (piece and json). Gives how
 *                         to write it instead, or null to leave it.
 * @return string
 */
function each_link( $text, $change ) {
	$number = -1;
	$new    = preg_replace_callback(
		'~(?<![\w-])(href\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')|("(?:url|href|link)"\s*:\s*")((?:[^"\\\\]|\\\\.)*)"~i',
		static function ( $found ) use ( $change, &$number ) {
			++$number;
			$json  = ! empty( $found[4] );
			$quote = $json || '"' === substr( $found[0], -1 ) ? '"' : "'";
			$piece = $json ? $found[5] : ( '"' === $quote ? $found[2] : $found[3] );
			$url   = $json ? json_decode( '"' . $piece . '"' ) : html_entity_decode( $piece, ENT_QUOTES, 'UTF-8' );
			$after = is_string( $url ) ? call_user_func( $change, $number, trim( $url ), $piece, $json ) : null;
			if ( null === $after ) {
				return $found[0];
			}
			return $json ? $found[4] . $after . '"' : $found[1] . $quote . $after . $quote;
		},
		$text
	);
	return null === $new ? $text : $new;
}

/**
 * Address of a link, when it leads to a page of this site.
 *
 * @param string $url As it is written.
 * @return string Path and query, or empty when it is not for us.
 */
function address_of_link( $url ) {
	$url = 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
	if ( ! preg_match( '~^(?:https?://|/)~i', $url ) || ! is_here( $url ) ) {
		return '';
	}
	$path = path_of( absolute( (string) strtok( $url, '#' ) ) );
	return outside( $path ) || is_protected( $path ) || preg_match( '~/wp-(?:admin|content|includes)(?:/|$)~', $path ) ? '' : $path;
}

/**
 * What to do with a link to an address: nothing, write the address where it leads, or choose a page.
 *
 * @param string $address Path and query.
 * @return array{state:string,target:string}|null state: moved, with the new address, or lost. Null when the link is right.
 */
function fix_for( $address ) {
	$now = $address;
	for ( $i = 0; $i < 10; $i++ ) {
		$next = is_here( $now ) ? next_stop( $now ) : null;
		if ( ! $next || is_timed( $next['rule'] ) ) {
			break; // In some days the page is back at this address.
		}
		if ( $next['rule']->code >= 400 ) {
			return array(
				'state'  => 'lost',
				'target' => '',
			);
		}
		if ( in_array( (int) $next['rule']->code, array( 302, 307 ), true ) ) {
			break; // One day the page is back at this address.
		}
		$now = $next['target'];
	}
	if ( $i < 10 && normalize( absolute( $now ) ) !== normalize( absolute( $address ) ) ) {
		return array(
			'state'  => 'moved',
			'target' => is_here( $now ) ? path_of( absolute( $now ) ) : $now,
		);
	}
	// Somebody was there and found nothing: only then we are sure.
	if ( isset( lost_addresses()[ md5( as_listed( normalize( $address ) ) ) ] ) && ! something_at( $address ) ) {
		return array(
			'state'  => 'lost',
			'target' => '',
		);
	}
	return null;
}

/**
 * The addresses that were not found, read once.
 *
 * @return array Hash => anything.
 */
function lost_addresses() {
	global $wpdb;
	static $lost = null;
	if ( null === $lost ) {
		$lost = array_flip( $wpdb->get_col( $wpdb->prepare( 'SELECT hash FROM %i WHERE ignored = 0 AND plain = 1 LIMIT 10000', table( 'missing' ) ) ) ); // phpcs:ignore WordPress.DB
	}
	return $lost;
}

/**
 * How many links there are to repair.
 *
 * @return array{moved:int,lost:int}
 */
function count_links() {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(state = 'moved') AS moved, SUM(state = 'lost') AS lost FROM %i", table( 'links' ) ), ARRAY_A );
	return array_map( 'intval', array_merge( array( 'moved' => 0, 'lost' => 0 ), (array) $row ) );
}
