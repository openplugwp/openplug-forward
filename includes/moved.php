<?php
/**
 * Addresses that change many at a time: the slug of a category or a tag, and the permalinks of the site.
 *
 * A category gets a redirect for its whole folder. When the permalinks change there are as many old addresses as
 * pages: instead of a redirect for each, the old form is remembered, and the page is looked for only when somebody
 * opens an address that is not there.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

const STRUCTURES = 'openplug_forward_structures';

/** Old forms of the permalinks that are remembered, at most. */
const MOST_STRUCTURES = 30;

add_action( 'edit_terms', __NAMESPACE__ . '\\remember_term', 10, 2 );
add_action( 'edited_term', __NAMESPACE__ . '\\follow_term', 10, 3 );
add_action( 'wp_loaded', __NAMESPACE__ . '\\compare_structures', 99 );

/**
 * Notes the address of a category, a tag or another term before it changes.
 *
 * @param int         $id       Term ID.
 * @param string      $taxonomy Taxonomy.
 * @param string|bool $write    False to read what was noted.
 * @return string[] Old addresses, by name: the one of the term, and those of the posts that have it in theirs.
 */
function remember_term( $id, $taxonomy, $write = true ) {
	static $addresses = array();
	if ( false !== $write && settings()->get( 'follow_slugs' ) && is_taxonomy_viewable( $taxonomy ) ) {
		$addresses[ $id ] = addresses_with( $id, $taxonomy );
	}
	return isset( $addresses[ $id ] ) ? $addresses[ $id ] : array();
}

/**
 * Addresses that have the slug of a term: its own page and, where the permalinks hold it, the folder of its posts.
 *
 * @param int    $id       Term ID.
 * @param string $taxonomy Taxonomy.
 * @return string[]
 */
function addresses_with( $id, $taxonomy ) {
	$link = get_term_link( (int) $id, $taxonomy );
	if ( ! is_string( $link ) || false !== strpos( $link, '?' ) ) {
		return array();
	}
	$list  = array( 'term' => path_of( $link ) );
	$chain = get_term_parents_list(
		$id,
		$taxonomy,
		array(
			'format'    => 'slug',
			'separator' => '/',
			'link'      => false,
		)
	);
	foreach ( is_string( $chain ) && '' !== $chain ? current_structures() : array() as $key => $structure ) {
		$place = strpos( $structure, '%' . $taxonomy . '%' );
		if ( 0 !== strpos( $key, 'group:' ) && $place && false === strpos( substr( $structure, 0, $place ), '%' ) ) {
			$list[ $key ] = path_of( home_url( substr( $structure, 0, $place ) . $chain ) );
		}
	}
	return $list;
}

/**
 * Adds a redirect when a category, a tag or another term gets a new address. What is under it follows: its pages
 * 2 and 3, the categories inside, the posts that have its name in their address.
 *
 * @param int    $id       Term ID.
 * @param int    $relation Not used.
 * @param string $taxonomy Taxonomy.
 */
function follow_term( $id, $relation, $taxonomy ) {
	$before = remember_term( $id, $taxonomy, false );
	if ( ! $before || ! get_option( 'openplug_forward_db' ) ) {
		return;
	}
	$after = addresses_with( $id, $taxonomy );
	$seen  = array();
	foreach ( $before as $name => $old ) {
		$from = normalize( $old );
		if ( ! isset( $after[ $name ] ) || isset( $seen[ $from ] ) || normalize( $after[ $name ] ) === $from ) {
			continue;
		}
		$seen[ $from ] = true;
		address_moved( $old, $after[ $name ], array( 'prefix' ) );
	}
}

/**
 * Forms of the permalinks as they are now.
 *
 * @return string[] post, type:name or group:name => form, such as /%year%/%postname%/. Empty where addresses are plain.
 */
function current_structures() {
	global $wp_rewrite;
	$list = array( 'post' => (string) $wp_rewrite->permalink_structure );
	foreach ( get_post_types( array( 'public' => true, '_builtin' => false ) ) as $type ) {
		if ( is_post_type_viewable( $type ) ) {
			$list[ 'type:' . $type ] = (string) $wp_rewrite->get_extra_permastruct( $type );
		}
	}
	foreach ( get_taxonomies( array( 'public' => true ) ) as $group ) {
		if ( is_taxonomy_viewable( $group ) ) {
			$list[ 'group:' . $group ] = (string) $wp_rewrite->get_extra_permastruct( $group );
		}
	}
	return $list;
}

/**
 * What is remembered about the permalinks.
 *
 * @return array{now:string[],old:array[]} old: each with key, form and time, the latest first.
 */
function structures() {
	$kept = get_option( STRUCTURES );
	return ( is_array( $kept ) ? $kept : array() ) + array(
		'now' => array(),
		'old' => array(),
	);
}

/**
 * Notes the old form when the permalinks are not those of the last time. Only in the dashboard, where they change.
 */
function compare_structures() {
	if ( ! ( is_admin() || wp_doing_cron() ) || wp_doing_ajax() || ! get_option( 'openplug_forward_db' ) ) {
		return;
	}
	$kept  = structures();
	$now   = current_structures();
	$moved = array();
	foreach ( $now as $key => $form ) {
		$was = isset( $kept['now'][ $key ] ) ? $kept['now'][ $key ] : $form;
		if ( rtrim( $was, '/' ) === rtrim( $form, '/' ) ) {
			continue;
		}
		if ( '' !== $was && settings()->get( 'follow_slugs' ) ) {
			$moved[ $key ] = array(
				'key'  => $key,
				'form' => $was,
				'time' => time(),
			);
		}
	}
	// A kind that is not there now, because its plugin is off, keeps its place.
	$all = $now + $kept['now'];
	if ( ! $moved && $all === $kept['now'] ) {
		return;
	}
	$old = array_filter(
		array_merge( array_values( $moved ), $kept['old'] ),
		static function ( $one ) use ( $all ) {
			return ! isset( $all[ $one['key'] ] ) || rtrim( $all[ $one['key'] ], '/' ) !== rtrim( $one['form'], '/' ); // It is the one in use again.
		}
	);
	$seen = array();
	foreach ( $old as $place => $one ) {
		$name = $one['key'] . ' ' . rtrim( $one['form'], '/' );
		if ( isset( $seen[ $name ] ) ) {
			unset( $old[ $place ] );
		}
		$seen[ $name ] = true;
	}
	update_option(
		STRUCTURES,
		array(
			'now' => $all,
			'old' => array_slice( array_values( $old ), 0, MOST_STRUCTURES ),
		)
	);
	if ( $moved ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\say_moved' );
	}
}

/**
 * Says on the page of the permalinks that the old ones keep working.
 */
function say_moved() {
	$screen = get_current_screen();
	if ( $screen && 'options-permalink' === $screen->id && current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'The old addresses keep working: who opens one arrives at the same page, at its new address.', 'openplug-forward' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=openplug-forward&tab=rules#openplug-forward-structures' ) ) . '">' . esc_html__( 'See them', 'openplug-forward' ) . '</a></p></div>';
	}
}

/**
 * Finds the page that had an address when the permalinks were different.
 *
 * @param string $request Path and query, as requested.
 * @return array{rule:object,target:string}|null The rule is not in the list: its ID is 0.
 */
function find_in_structures( $request ) {
	$old = structures()['old'];
	if ( ! $old || ! settings()->get( 'follow_slugs' ) ) {
		return null;
	}
	$full                  = normalize( $request );
	$path                  = (string) strtok( $full, '?' );
	$query                 = (string) substr( $full, strlen( $path ) + 1 );
	list( $language, $in ) = split_language( $path );
	$base                  = base();
	$in                    = '' === $language && '' !== $base && 0 === strpos( $in, $base . '/' ) ? substr( $in, strlen( $base ) ) : $in;
	foreach ( $old as $one ) {
		$found = page_with_form( $one['key'], $one['form'], $in, $language );
		if ( ! $found ) {
			continue;
		}
		$link = 'term' === $found[0] ? get_term_link( $found[1] ) : get_permalink( $found[1] );
		if ( ! is_string( $link ) ) {
			continue;
		}
		$target = path_of( $link );
		if ( '' !== $found[2] && false === strpos( $target, '?' ) ) {
			$target = user_trailingslashit( rtrim( $target, '/' ) . $found[2] );
		}
		$target = '' !== $language && ! languages() ? with_language( $target, $language ) : $target;
		if ( normalize( $target ) === $path ) {
			continue; // It lives there.
		}
		return array(
			'rule'   => (object) array(
				'id'      => 0,
				'source'  => $path,
				'kind'    => 'form',
				'target'  => $target,
				'code'    => (int) settings()->get( 'code' ),
				'enabled' => 1,
				'auto'    => 1,
				'lang'    => 0,
			),
			'target' => '' === $query ? $target : append_query( $target, $query ),
		);
	}
	return null;
}

/**
 * The published post, or the term, that an address named with an old form of the permalinks.
 *
 * @param string $key      post, type:name or group:name.
 * @param string $form     Old form, such as /%year%/%postname%/.
 * @param string $path     Path, without the folder of the site and the language.
 * @param string $language Language that was in the address, or empty.
 * @return array|null post or term, its ID, and what followed its address, such as /page/2. Null when none, or more than one, fits.
 */
function page_with_form( $key, $form, $path, $language = '' ) {
	list( $kind, $name ) = array_pad( explode( ':', $key, 2 ), 2, 'post' );
	$names = array();
	$marks = array(
		'post_id'  => '\d+',
		'year'     => '\d{4}',
		'monthnum' => '\d{1,2}',
		'day'      => '\d{1,2}',
		'hour'     => '\d{1,2}',
		'minute'   => '\d{1,2}',
		'second'   => '\d{1,2}',
		'postname' => '[^/]+',
		'author'   => '[^/]+',
	);
	if ( 'post' !== $kind && ! ( 'type' === $kind ? is_post_type_hierarchical( $name ) : is_taxonomy_hierarchical( $name ) ) ) {
		$marks[ $name ] = '[^/]+';
	}
	$expression = '';
	foreach ( preg_split( '~(%[^%/]+%)~', rtrim( '/' . ltrim( $form, '/' ), '/' ), -1, PREG_SPLIT_DELIM_CAPTURE ) as $piece ) {
		if ( ! preg_match( '~^%([^%/]+)%$~', $piece, $mark ) ) {
			$expression .= preg_quote( rawurldecode( $piece ), '~' );
			continue;
		}
		$names[]     = $mark[1];
		$expression .= '(' . ( isset( $marks[ $mark[1] ] ) ? $marks[ $mark[1] ] : '.+?' ) . ')';
	}
	if ( ! $names || ! preg_match( '~^' . $expression . '((?:/page/\d+|/feed(?:/\w+)?|/embed|/comment-page-\d+)?)$~iu', $path, $parts ) ) {
		return null;
	}
	$tail   = $parts[ count( $names ) + 1 ];
	$values = array_combine( $names, array_slice( $parts, 1, count( $names ) ) );
	$own    = 'group' === $kind || 'type' === $kind ? $name : 'postname';
	$pieces = isset( $values[ $own ] ) ? explode( '/', $values[ $own ] ) : array();
	$slug   = $pieces ? sanitize_title_for_query( end( $pieces ) ) : '';
	if ( 'group' === $kind ) {
		$terms = '' === $slug || ! taxonomy_exists( $name ) ? array() : get_terms(
			array(
				'taxonomy'   => $name,
				'slug'       => $slug,
				'hide_empty' => false,
				'fields'     => 'ids',
				'lang'       => '', // Every language.
			)
		);
		$id = one_of( is_array( $terms ) ? $terms : array(), 'term', $language );
		return $id ? array( 'term', $id, $tail ) : null;
	}
	$tail = ''; // The parts of a post are seldom the same after a move: its first page is always right.
	if ( isset( $values['post_id'] ) ) {
		$post = get_post( (int) $values['post_id'] );
		return $post && 'publish' === $post->post_status && $name === $post->post_type ? array( 'post', $post->ID, $tail ) : null;
	}
	if ( '' === $slug || ! post_type_exists( $name ) ) {
		return null;
	}
	$id = one_of( posts_called( $slug, $name, $values ), 'post', $language );
	return $id ? array( 'post', $id, $tail ) : null;
}

/**
 * Published posts with a slug, or that had it before.
 *
 * @param string   $slug   Slug.
 * @param string   $type   Type of post.
 * @param string[] $values What the address said: year, monthnum and day count, if they are there.
 * @return int[]
 */
function posts_called( $slug, $type, array $values ) {
	global $wpdb;
	$when = '';
	foreach ( array( 'year' => 'YEAR', 'monthnum' => 'MONTH', 'day' => 'DAYOFMONTH' ) as $name => $function ) {
		if ( isset( $values[ $name ] ) ) {
			$when .= $wpdb->prepare( " AND $function(p.post_date) = %d", (int) $values[ $name ] ); // phpcs:ignore WordPress.DB.PreparedSQL -- The names are those above.
		}
	}
	// phpcs:disable WordPress.DB
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM $wpdb->posts p WHERE p.post_name = %s AND p.post_type = %s AND p.post_status = 'publish' $when LIMIT 20", $slug, $type ) );
	if ( ! $ids ) {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s AND p.post_type = %s AND p.post_status = 'publish' $when LIMIT 20", $slug, $type ) );
	}
	// phpcs:enable
	return array_map( 'intval', $ids );
}

/**
 * The only one that fits. With two we would have to guess, and a wrong page is worse than none.
 *
 * @param int[]  $ids      Posts or terms.
 * @param string $kind     post or term.
 * @param string $language Language that was in the address, or empty.
 * @return int 0 when there is none, or more than one.
 */
function one_of( array $ids, $kind, $language ) {
	if ( count( $ids ) > 1 && languages() ) {
		$wanted = '' === $language ? (string) array_key_first( languages() ) : $language;
		$ids    = array_filter(
			$ids,
			static function ( $id ) use ( $kind, $wanted ) {
				return language_of( $id, $kind ) === $wanted;
			}
		);
	}
	return 1 === count( $ids ) ? (int) reset( $ids ) : 0;
}
