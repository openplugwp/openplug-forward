<?php
/**
 * When somebody deletes a page, asks where its visitors should go.
 *
 * What was asked and has no answer yet is in one option. What was done is noted on the page in the
 * trash, to take it back if the page returns.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

const DELETED = 'openplug_forward_deleted';
const TRACE   = '_openplug_forward_deleted';

/** Pages that wait for an answer, at most. */
const MOST_DELETED = 200;

add_action( 'wp_trash_post', __NAMESPACE__ . '\\note_deleted' );
add_action( 'before_delete_post', __NAMESPACE__ . '\\note_deleted' );
add_action( 'trashed_post', __NAMESPACE__ . '\\ask_deleted' );
add_action( 'deleted_post', __NAMESPACE__ . '\\ask_deleted' );
add_action( 'untrashed_post', __NAMESPACE__ . '\\forget_deleted' );
add_action( 'transition_post_status', __NAMESPACE__ . '\\take_back', 10, 3 );

/**
 * Whether people open what is in this type of content. Files are not pages, nor are the templates of page builders:
 * they have an address, but neither the search nor the menus of the site know them.
 *
 * @param string $type Type of content.
 * @return bool
 */
function has_pages( $type ) {
	$object = get_post_type_object( $type );
	return $object && 'attachment' !== $type && is_post_type_viewable( $object ) && ( ! $object->exclude_from_search || $object->show_in_nav_menus );
}

/**
 * Pages deleted by somebody, still without an answer.
 *
 * @return array[] Each with id, name, address, time and user.
 */
function deleted() {
	$list = get_option( DELETED );
	return is_array( $list ) ? $list : array();
}

/**
 * Notes a page that is about to be deleted, while it still has its address.
 *
 * @param int       $id   Post ID.
 * @param bool|null $take Whether to give the note back instead.
 * @return array|null
 */
function note_deleted( $id, $take = null ) {
	static $notes = array();
	if ( true === $take ) {
		$note = isset( $notes[ $id ] ) ? $notes[ $id ] : null;
		unset( $notes[ $id ] );
		return $note;
	}
	// What programs delete by themselves, such as old events, is not a question for a person.
	$person = is_user_logged_in() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI );
	$post   = get_post( $id );
	if ( ! $person || ! $post || 'publish' !== $post->post_status || ! has_pages( $post->post_type ) || ! settings()->get( 'ask_deleted' ) || ! get_option( 'openplug_forward_db' ) ) {
		return null;
	}
	$address = normalize( path_of( (string) get_permalink( $post ) ) );
	$now     = find( $address );
	if ( normalize( base() . '/' ) === $address || ( $now && ! is_timed( $now['rule'] ) ) ) {
		return null; // Who opens it goes somewhere already.
	}
	$next = find( $address, 1 ); // One that slept under the page, and works again without it.
	if ( $next && ( $next['rule']->code >= 400 || ( normalize( absolute( $next['target'] ) ) !== $address && ! endless( $address, $next['target'] ) && ( ! is_here( $next['target'] ) || something_at( $next['target'] ) ) ) ) ) {
		return null;
	}
	$notes[ $id ] = array(
		'id'      => (int) $id,
		'name'    => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
		'address' => $address,
		'time'    => time(),
		'user'    => get_current_user_id(),
	);
	return null;
}

/**
 * The page is really deleted: the question can be asked.
 *
 * @param int $id Post ID.
 */
function ask_deleted( $id ) {
	$note = note_deleted( $id, true );
	if ( $note ) {
		update_option( DELETED, array_slice( array( $id => $note ) + deleted(), 0, MOST_DELETED, true ), false );
	}
}

/**
 * The page is not in the trash any more: nothing to ask.
 *
 * @param int $id Post ID.
 */
function forget_deleted( $id ) {
	$list = deleted();
	if ( isset( $list[ $id ] ) ) {
		unset( $list[ $id ] );
		update_option( DELETED, $list, false );
	}
}

/**
 * Does what somebody answered.
 *
 * @param array  $page   One of deleted().
 * @param string $answer page, gone or nothing.
 * @param string $target Where visitors go, for page.
 * @return array|\WP_Error What was done, for undo().
 */
function answer_deleted( array $page, $answer, $target = '' ) {
	global $wpdb;
	$done = array(
		'deleted' => $page,
		'moved'   => array(),
		'removed' => array(),
	);
	if ( 'nothing' !== $answer ) {
		$from   = $page['address'];
		$target = 'page' === $answer ? last_stop( $target, $from ) : '';
		$saved  = save_rule(
			array(
				'source'  => $from,
				'target'  => $target,
				'code'    => 'gone' === $answer ? 410 : (int) settings()->get( 'code' ),
				'enabled' => 1,
				'auto'    => 2, // A page published here again must be seen.
				'lang'    => 1,
			),
			0,
			$id,
			$before
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$done['rule']   = $id;
		$done['before'] = $before;
		if ( 'page' === $answer ) {
			// The redirects that led to the page lead to the new one too: no chains.
			foreach ( rules_to( $from ) as $rule ) {
				if ( $rule->auto && 'exact' === $rule->kind && same( normalize( absolute( $target ) ), $rule->source ) ) {
					// It brought the visitors of the new page here, before that page was there: one day it would send them round and round.
					$done['removed'][] = (array) $rule;
					$wpdb->delete( table( 'rules' ), array( 'id' => $rule->id ) ); // phpcs:ignore WordPress.DB
				} elseif ( (int) $rule->id !== $id && normalize( absolute( $target ) ) !== $rule->source ) {
					$done['moved'][ $rule->id ] = $rule->target;
					$wpdb->update( table( 'rules' ), array( 'target' => $target ), array( 'id' => $rule->id ) ); // phpcs:ignore WordPress.DB
				}
			}
			$done['to'] = $target;
			$done['moved'] && changed();
		}
		if ( get_post( $page['id'] ) ) {
			update_post_meta( $page['id'], TRACE, wp_slash( array_diff_key( $done, array( 'deleted' => 1 ) ) ) );
		}
	}
	forget_deleted( $page['id'] );
	return $done;
}

/**
 * Rules that lead to an address of this site.
 *
 * @param string $address Address, normalized.
 * @return object[]
 */
function rules_to( $address ) {
	global $wpdb;
	$path = encode( $address );
	$all  = array();
	foreach ( array_unique( array( $address, $path, implode( '/', array_map( 'rawurlencode', explode( '/', $address ) ) ) ) ) as $form ) {
		$all[] = $form;
		$all[] = trailingslashit( $form );
		$all[] = absolute( $form );
		$all[] = absolute( trailingslashit( $form ) );
	}
	$all = array_values( array_unique( array_merge( $all, array_map( 'strtolower', $all ) ) ) );
	// phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE BINARY target IN (' . implode( ',', array_fill( 0, count( $all ), '%s' ) ) . ')', array_merge( array( table( 'rules' ) ), $all ) ) );
}

/**
 * A deleted page is published again at its address: its redirect goes, and those that were moved go back.
 *
 * @param string   $after  Status now.
 * @param string   $before Status before.
 * @param \WP_Post $post   Post.
 */
function take_back( $after, $before, $post ) {
	if ( 'publish' !== $after || 'publish' === $before || ! is_post_type_viewable( $post->post_type ) ) {
		return;
	}
	$done = get_post_meta( $post->ID, TRACE, true );
	if ( ! is_array( $done ) ) {
		return;
	}
	delete_post_meta( $post->ID, TRACE );
	$rule = existing( normalize( path_of( (string) get_permalink( $post ) ) ), 'exact' );
	if ( $rule && isset( $done['rule'] ) && (int) $rule->id === (int) $done['rule'] ) {
		put_back( $done );
	}
}

/**
 * Undoes what was done to the rules.
 *
 * @param array $done rule (one that was added or changed), before (what it was), moved and to (rules that led to a
 *                    page), removed (rules that were deleted), set (values of others, by ID) and added (IDs of many).
 */
function put_back( array $done ) {
	global $wpdb;
	$table = table( 'rules' );
	// phpcs:disable WordPress.DB
	if ( ! empty( $done['rule'] ) ) {
		$wpdb->delete( $table, array( 'id' => $done['rule'] ) );
	}
	foreach ( array_chunk( empty( $done['added'] ) ? array() : array_map( 'intval', $done['added'] ), 500 ) as $some ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', $some ) . ')', $table ) );
	}
	foreach ( array_filter( array_merge( array( empty( $done['before'] ) ? null : $done['before'] ), empty( $done['removed'] ) ? array() : $done['removed'] ) ) as $rule ) {
		if ( ! in_the_way( $rule['source'], $rule['kind'], $rule + array( 'starts' => null, 'ends' => null ) ) ) { // Nobody wrote another one since.
			$wpdb->insert( $table, array_filter( $rule, static function ( $value ) {
				return null !== $value;
			} ) );
		}
	}
	foreach ( empty( $done['set'] ) ? array() : $done['set'] as $id => $values ) {
		$wpdb->update( $table, $values, array( 'id' => (int) $id ) );
	}
	foreach ( empty( $done['moved'] ) ? array() : $done['moved'] as $id => $target ) {
		$wpdb->update( $table, array( 'target' => $target ), array( 'id' => (int) $id, 'target' => $done['to'] ) ); // Only if nobody changed it since.
	}
	// phpcs:enable
	if ( array_filter( array_intersect_key( $done, array_flip( array( 'rule', 'before', 'removed', 'moved', 'set', 'added' ) ) ) ) ) {
		plan_scan();
		changed();
	}
}
