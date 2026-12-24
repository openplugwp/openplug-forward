<?php
/**
 * The pages of the site by name: to choose one, to say where an address leads, to suggest the right one.
 *
 * A page is written as a short mark: p12 is a post, t5 a category or another term, a-product the list of a
 * kind of content, home the home page.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'wp_ajax_openplug_forward_pages', __NAMESPACE__ . '\\ajax_pages' );

/**
 * Kinds of content with pages that visitors can open.
 *
 * @return string[]
 */
function types() {
	return array_values( array_filter( get_post_types( array( 'public' => true ) ), __NAMESPACE__ . '\\has_pages' ) );
}

/**
 * Kinds of groups, such as categories, with a page of their own.
 *
 * @return string[]
 */
function groups() {
	$types = types();
	return array_values(
		array_filter(
			get_taxonomies( array( 'public' => true ) ),
			static function ( $group ) use ( $types ) {
				return is_taxonomy_viewable( $group ) && array_intersect( get_taxonomy( $group )->object_type, $types );
			}
		)
	);
}

/**
 * Plain text of a title.
 *
 * @param string $title Title, with HTML.
 * @return string
 */
function plain( $title ) {
	$title = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );
	return '' === $title ? __( '(no title)', 'openplug-forward' ) : $title;
}

/**
 * What a mark stands for, when visitors can open it.
 *
 * @param string $mark Mark of a page.
 * @return array|null mark, name, kind and path.
 */
function page_of( $mark ) {
	$url = '';
	if ( 'home' === $mark ) {
		return array(
			'mark' => $mark,
			'name' => __( 'Home page', 'openplug-forward' ),
			'kind' => '',
			'path' => path_of( home_url( '/' ) ),
		);
	}
	if ( preg_match( '/^p(\d+)$/', $mark, $found ) ) {
		$post = get_post( (int) $found[1] );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, types(), true ) ) {
			return null;
		}
		$url  = get_permalink( $post );
		$name = get_the_title( $post );
		$kind = get_post_type_object( $post->post_type )->labels->singular_name;
		$lang = language_of( $post->ID );
	} elseif ( preg_match( '/^t(\d+)$/', $mark, $found ) ) {
		$term = get_term( (int) $found[1] );
		if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, groups(), true ) ) {
			return null;
		}
		$url  = get_term_link( $term );
		$name = $term->name;
		$kind = get_taxonomy( $term->taxonomy )->labels->singular_name;
		$lang = language_of( $term->term_id, 'term', $term->taxonomy );
	} elseif ( preg_match( '/^a-([\w-]+)$/', $mark, $found ) && in_array( $found[1], types(), true ) ) {
		$url  = get_post_type_archive_link( $found[1] );
		$name = get_post_type_object( $found[1] )->labels->name;
		$kind = __( 'List', 'openplug-forward' );
		$lang = '';
	}
	if ( ! is_string( $url ) || '' === $url ) {
		return null;
	}
	$all = '' !== $lang ? languages() : array();
	return array(
		'mark' => $mark,
		'name' => plain( $name ),
		'kind' => isset( $all[ $lang ] ) ? $kind . ', ' . $all[ $lang ] : $kind,
		'path' => path_of( $url ),
	);
}

/**
 * Finds pages by name, the closest first.
 *
 * @param string $words What was typed.
 * @param int    $limit How many.
 * @return array[] See page_of().
 */
function pages_named( $words, $limit = 12 ) {
	global $wpdb;
	$words = trim( $words );
	$types = types();
	if ( '' === $words || ! $types ) {
		return array();
	}
	$marks = array();
	$home  = __( 'Home page', 'openplug-forward' );
	if ( false !== stripos( $home, $words ) ) {
		$marks[] = 'home';
	}
	$like = '%' . $wpdb->esc_like( $words ) . '%';
	$html = '%' . $wpdb->esc_like( esc_html( $words ) ) . '%'; // Titles written by who can't use every HTML have &amp; for &.
	$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:disable WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
	$posts = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ($in) AND (post_title LIKE %s OR post_title LIKE %s) ORDER BY post_title = %s DESC, post_title LIKE %s DESC, post_type = 'page' DESC, CHAR_LENGTH(post_title), ID DESC LIMIT %d", array_merge( $types, array( $like, $html, $words, $wpdb->esc_like( $words ) . '%', $limit ) ) ) );
	// phpcs:enable
	foreach ( $posts as $id ) {
		$marks[] = 'p' . $id;
	}
	$terms = get_terms(
		array(
			'taxonomy'   => groups(),
			'name__like' => $words,
			'number'     => 4,
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'fields'     => 'ids',
			'lang'       => '', // Every language.
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $id ) {
		$marks[] = 't' . $id;
	}
	foreach ( $types as $type ) {
		if ( get_post_type_archive_link( $type ) && false !== stripos( get_post_type_object( $type )->labels->name, $words ) ) {
			$marks[] = 'a-' . $type;
		}
	}
	return array_values( array_filter( array_map( __NAMESPACE__ . '\\page_of', $marks ) ) );
}

/**
 * Name of the page at an address of this site.
 *
 * @param string $target Path or full address.
 * @return string Empty when we can't tell.
 */
function name_at( $target ) {
	if ( '' === $target || false !== strpos( $target, '$' ) || false !== strpos( $target, '*' ) || ! is_here( $target ) ) {
		return '';
	}
	if ( normalize( $target ) === normalize( base() . '/' ) ) {
		return __( 'Home page', 'openplug-forward' );
	}
	$id = post_at( $target );
	return $id ? plain( get_the_title( $id ) ) : '';
}

/**
 * Name of the page whose address is this one and nothing more. Without the name of a page, or with something after
 * its address, such as #prices or ?color=red, people must see the address.
 *
 * @param string $target Path or full address.
 * @return string
 */
function name_of_exactly( $target ) {
	$name = false === strpos( $target, '#' ) ? name_at( $target ) : '';
	if ( '' !== $name && false !== strpos( $target, '?' ) ) {
		$id   = post_at( $target );
		$name = $id && normalize( path_of( (string) get_permalink( $id ) ) ) === normalize( path_of( absolute( $target ) ) ) ? $name : ''; // On some sites the address is /?p=12.
	}
	return $name;
}

/**
 * Splits an address or a title into the words that say what it is about.
 *
 * @param string $text Address without its folders, slug or title.
 * @return string[]
 */
function words_of( $text ) {
	$small = array( 'the', 'a', 'an', 'of', 'and', 'or', 'to', 'in', 'for', 'our', 'my', 'us', 'we', 'il', 'lo', 'la', 'i', 'gli', 'le', 'un', 'una', 'di', 'del', 'della', 'e', 'ed', 'per', 'der', 'die', 'das', 'und', 'von', 'les', 'des', 'du', 'de', 'et', 'el', 'los', 'las', 'y', 'html', 'htm', 'php', 'asp', 'aspx', 'index', 'page', 'pagina' );
	$words = preg_split( '~[-_+.\s]+~', sanitize_title( str_replace( array( '_', '+', '.' ), '-', $text ) ), -1, PREG_SPLIT_NO_EMPTY );
	$rest  = array_diff( $words, $small );
	return array_slice( array_values( array_unique( $rest ? $rest : $words ) ), 0, 12 );
}

/**
 * How close two words are, from 0 to 1. One letter wrong, or one more as in a plural, is almost the same.
 *
 * @param string $a Word.
 * @param string $b Word.
 * @return float
 */
function word_likeness( $a, $b ) {
	if ( $a === $b ) {
		return 1;
	}
	$short = min( strlen( $a ), strlen( $b ) );
	if ( $short < 4 || $a[0] !== $b[0] || ctype_digit( $a ) || ctype_digit( $b ) || strlen( $a ) > 60 || strlen( $b ) > 60 ) {
		return 0;
	}
	if ( abs( strlen( $a ) - strlen( $b ) ) > 2 ) {
		return 0 === strncmp( $a, $b, $short ) ? 0.6 : 0; // More than two letters apart already.
	}
	$steps = levenshtein( $a, $b );
	if ( 1 === $steps ) {
		return $short > 4 || strlen( $a ) !== strlen( $b ) ? 0.9 : 0.7; // "Wine" and "wind" are two things.
	}
	if ( 2 === $steps && ( $short > 6 || count_chars( $a, 1 ) === count_chars( $b, 1 ) ) ) {
		return $short > 5 ? 0.9 : 0.8; // Two letters in the wrong order.
	}
	return 0 === strncmp( $a, $b, $short ) ? 0.6 : 0;
}

/**
 * How much a word counts: a number, such as a year, less than the others.
 *
 * @param string $word Word.
 * @return float
 */
function weight( $word ) {
	return ctype_digit( (string) $word ) ? 0.4 : 1;
}

/**
 * How close each page is to each list of words, from 0 to 1. Every word is compared once with every other, however
 * many pages have it: somebody may have asked for many long addresses.
 *
 * @param array[] $wanted Lists of words, by address.
 * @param array[] $pool   Pages, see candidates().
 * @return array[] For each address, the pages that share at least half of the words: place in the pool => how close.
 */
function closest( array $wanted, array $pool ) {
	$where = array(); // Word => lists that have it. Two lists for each page: its slug and its title.
	$size  = array();
	foreach ( $pool as $place => $page ) {
		foreach ( $page['lists'] as $which => $words ) {
			$list          = 2 * $place + $which;
			$size[ $list ] = array_sum( array_map( __NAMESPACE__ . '\\weight', $words ) );
			foreach ( $words as $word ) {
				$where[ $word ][] = $list;
			}
		}
	}
	$letters = array(); // Two words alike start with the same letter.
	foreach ( array_keys( $where ) as $word ) {
		$letters[ substr( (string) $word, 0, 1 ) ][] = (string) $word;
	}
	$near = array();
	$all  = array();
	foreach ( $wanted as $address => $words ) {
		$points = array();
		foreach ( $words as $word ) {
			if ( ! isset( $near[ $word ] ) ) {
				$near[ $word ] = array();
				foreach ( isset( $letters[ $word[0] ] ) ? $letters[ $word[0] ] : array() as $other ) {
					$near[ $word ][ $other ] = word_likeness( $word, $other );
				}
				$near[ $word ] = array_filter( $near[ $word ] );
				arsort( $near[ $word ] );
			}
			$seen = array();
			foreach ( $near[ $word ] as $other => $point ) { // The closest first: for each list, only the best word counts.
				foreach ( $where[ $other ] as $list ) {
					if ( ! isset( $seen[ $list ] ) ) {
						$seen[ $list ]   = true;
						$points[ $list ] = ( isset( $points[ $list ] ) ? $points[ $list ] : 0 ) + $point * weight( $word );
					}
				}
			}
		}
		$total = array_sum( array_map( __NAMESPACE__ . '\\weight', $words ) );
		$best  = array();
		foreach ( $points as $list => $point ) {
			$point = min( 1, 2 * $point / ( $total + $size[ $list ] ) );
			$place = intdiv( $list, 2 );
			if ( $point >= 0.5 && ( ! isset( $best[ $place ] ) || $best[ $place ] < $point ) ) {
				$best[ $place ] = $point;
			}
		}
		ksort( $best );
		arsort( $best );
		$all[ $address ] = $best;
	}
	return $all;
}

/**
 * Pages to look among: all of them on most sites, those that share the start of a word on the large ones.
 *
 * @param string[] $words Words of the addresses.
 * @return array[] Each with mark and lists (words of the slug, words of the title).
 */
function candidates( array $words ) {
	global $wpdb;
	$types = types();
	if ( ! $types || ! $words ) {
		return array();
	}
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$where = "post_status = 'publish' AND post_type IN ($in)";
	$value = $types;
	// phpcs:disable WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE $where", $value ) ) > 2000 ) {
		$starts = array();
		foreach ( $words as $word ) {
			$start = preg_replace( '~[^a-z0-9%]~', '', substr( $word, 0, 3 ) );
			if ( strlen( $start ) > 2 && ! ctype_digit( $start ) ) {
				$starts[] = $start;
			}
		}
		if ( ! $starts ) {
			return array();
		}
		$where  .= ' AND post_name REGEXP %s';
		$value[] = '(^|-)(' . implode( '|', array_unique( array_slice( $starts, 0, 80 ) ) ) . ')';
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_title FROM $wpdb->posts WHERE $where ORDER BY post_type = 'page' DESC, ID DESC LIMIT 2000", $value ) );
	// phpcs:enable
	$front = (int) get_option( 'page_on_front' );
	$list  = array();
	foreach ( $rows as $row ) {
		if ( (int) $row->ID !== $front ) { // The home page is never the answer to a lost address.
			$list[] = array(
				'mark'  => 'p' . $row->ID,
				'lists' => array( words_of( $row->post_name ), words_of( $row->post_title ) ),
			);
		}
	}
	$terms = get_terms(
		array(
			'taxonomy'   => groups(),
			'hide_empty' => true,
			'number'     => 1000,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'lang'       => '',
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		$list[] = array(
			'mark'  => 't' . $term->term_id,
			'lists' => array( words_of( $term->slug ), words_of( $term->name ) ),
		);
	}
	foreach ( $types as $type ) {
		if ( get_post_type_archive_link( $type ) && 'post' !== $type ) {
			$object = get_post_type_object( $type );
			$list[] = array(
				'mark'  => 'a-' . $type,
				'lists' => array( words_of( is_string( $object->has_archive ) ? $object->has_archive : $type ), words_of( $object->labels->name ) ),
			);
		}
	}
	return $list;
}

/**
 * Suggests a page for each address: the one with almost the same words. Only a suggestion, for somebody to accept.
 *
 * @param string[] $addresses Addresses, normalized.
 * @return array[] For each address that has one: page (see page_of()), sure (whether no other page is as
 *                 close) and others (more pages, less close).
 */
function suggestions( array $addresses ) {
	$wanted = array();
	$every  = array();
	foreach ( $addresses as $address ) {
		list( $language, $rest ) = split_language( $address );
		$path  = '' === $language ? substr( $rest, strlen( base() ) ) : $rest;
		$parts = array_values( array_filter( explode( '/', (string) strtok( $path, '?' ) ), 'strlen' ) );
		$last  = array();
		while ( $parts && ( ! $last || ! preg_grep( '/\D/', $last ) ) ) { // The last piece that is not only a number.
			$last = words_of( array_pop( $parts ) );
		}
		if ( $last && preg_grep( '/[^\d%]/', $last ) ) {
			$wanted[ $address ] = array( $last, $parts, $language );
			$every              = array_merge( $every, $last );
		}
	}
	$found = array();
	$pool  = candidates( array_unique( $every ) );
	$alike = closest( array_combine( array_keys( $wanted ), array_column( $wanted, 0 ) ), $pool );
	foreach ( $wanted as $address => $ask ) {
		$close = array();
		foreach ( array_slice( $alike[ $address ], 0, 6, true ) as $place => $point ) {
			$page = page_of( $pool[ $place ]['mark'] );
			if ( ! $page ) {
				continue;
			}
			if ( '' !== $ask[2] ) {
				list( $page, $point ) = page_in_language( $page, $point, $ask[2] );
			}
			$stop = find( $page['path'] );
			if ( normalize( $page['path'] ) === $address || ( $stop && $stop['rule']->code >= 400 ) ) {
				continue; // It is the address itself, or a page that a redirect says is gone.
			}
			// The same folder as before tells apart two pages with the same name.
			$folder = array_filter( explode( '/', (string) strtok( $page['path'], '?' ) ), 'strlen' );
			$point += array_intersect( array_map( 'strtolower', $ask[1] ), array_map( 'strtolower', $folder ) ) ? 0.12 : 0;
			if ( ! isset( $close[ $page['mark'] ] ) || $close[ $page['mark'] ]['point'] < $point ) {
				$close[ $page['mark'] ] = array( 'point' => $point ) + $page;
			}
		}
		if ( ! $close ) {
			continue;
		}
		$close = array_values( $close );
		usort(
			$close,
			static function ( $a, $b ) {
				return $b['point'] <=> $a['point'];
			}
		);
		$found[ $address ] = array(
			'page'   => $close[0],
			'sure'   => $close[0]['point'] >= 0.85 && ( ! isset( $close[1] ) || $close[0]['point'] - $close[1]['point'] >= 0.1 ),
			'others' => array_slice( $close, 1, 4 ),
		);
	}
	return $found;
}

/**
 * The page to suggest to who asked in another language: its translation, or the same with less trust.
 *
 * @param array  $page     Page, see page_of().
 * @param float  $point    How close it is.
 * @param string $language Language asked for.
 * @return array{0:array,1:float}
 */
function page_in_language( array $page, $point, $language ) {
	if ( ! languages() ) {
		$page['path'] = with_language( $page['path'], $language );
		return array( $page, $point );
	}
	$kind = 't' === $page['mark'][0] ? 'term' : 'post';
	$id   = (int) substr( $page['mark'], 1 );
	if ( ! preg_match( '/^[pt]\d+$/', $page['mark'] ) || language_of( $id, $kind ) === $language ) {
		return array( $page, $point );
	}
	$others = translations_of( $id, $kind );
	$other  = isset( $others[ $language ] ) ? page_of( $page['mark'][0] . $others[ $language ] ) : null;
	return $other ? array( $other, $point ) : array( $page, $point - 0.2 );
}

/**
 * Answers the field where a page is chosen.
 */
function ajax_pages() {
	check_ajax_referer( 'openplug_forward_pages' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( null, 403 );
	}
	$words   = isset( $_POST['words'] ) && is_string( $_POST['words'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['words'] ) ) ) : '';
	$address = isset( $_POST['address'] ) && is_string( $_POST['address'] ) ? wp_check_invalid_utf8( substr( wp_unslash( $_POST['address'] ), 0, 2000 ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared with the names of the pages.
	if ( is_address( $words ) ) {
		wp_send_json_success( array( 'name' => name_at( $words ) ) );
	}
	$pages = array();
	if ( '' === $words && '' !== $address ) {
		$address = normalize( $address );
		$found   = suggestions( array( $address ) );
		$pages   = isset( $found[ $address ] ) ? array_merge( array( $found[ $address ]['page'] ), $found[ $address ]['others'] ) : array();
	} elseif ( '' !== $words ) {
		$pages = pages_named( $words );
	}
	wp_send_json_success( array( 'pages' => $pages ) );
}

/**
 * Whether what was typed is an address, and not the name of a page.
 *
 * @param string $text Text.
 * @return bool
 */
function is_address( $text ) {
	return (bool) preg_match( '~^(?:/|https?://|www\.|\$|\?)|^\S*[/*]\S*$~i', $text ) && '' !== $text;
}

/**
 * Path for what somebody wrote or chose in the field of the page.
 *
 * @param string $typed  Name or address.
 * @param string $mark   Mark of the page chosen from the list, if any.
 * @param string $was    Address that the field showed as a name, if nobody touched it.
 * @param bool   $groups Whether it can have groups of a regular expression. Then it is taken as it is written.
 * @return string|\WP_Error
 */
function address_of( $typed, $mark = '', $was = '', $groups = false ) {
	$typed = trim( $typed );
	$page  = '' !== $mark ? page_of( $mark ) : null;
	if ( $page ) {
		return $page['path'];
	}
	if ( '' !== $was && name_at( $was ) === $typed ) {
		return $was;
	}
	if ( $groups && ( is_address( $typed ) || preg_match( '~[$\\\\]~', $typed ) ) ) {
		return $typed;
	}
	if ( '' === $typed || is_address( $typed ) ) {
		return with_base( $typed );
	}
	$same = array_values(
		array_filter(
			pages_named( $typed ),
			static function ( $page ) use ( $typed ) {
				return same( $page['name'], $typed );
			}
		)
	);
	if ( 1 === count( $same ) ) {
		return $same[0]['path'];
	}
	return new \WP_Error(
		'target',
		sprintf(
			/* translators: %s: what was typed. */
			$same ? __( 'More than one page is called “%s”. Choose one from the list that opens while you type, or write its address: it starts with /.', 'openplug-forward' ) : __( 'No published page is called “%s”. Choose one from the list that opens while you type, or write an address: it starts with /.', 'openplug-forward' ),
			esc_html( $typed )
		)
	);
}
