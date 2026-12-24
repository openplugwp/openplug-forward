<?php
/**
 * Says what happened, with the way to take it back.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_forward_undo', __NAMESPACE__ . '\\handle_undo' );

/**
 * Keeps a message for the next page this person opens, ours or the list where the page was deleted.
 *
 * @param string  $html Message, already escaped.
 * @param string  $type success, warning or error.
 * @param array[] $done What can be taken back: each with what put_back() knows, found (addresses that were taken off
 *                      the list of those not found) and deleted (a page that waits for an answer), if there are.
 * @param string  $back Tab to go back to after Undo.
 */
function tell( $html, $type = 'success', array $done = array(), $back = 'rules' ) {
	if ( $done ) {
		$key  = keep_undo( $done, $back );
		$text = Settings::plain( preg_replace( '~<(a|button)\b.*?</\\1>~s', '', $html ) );
		$says = preg_split( '/(?<=[.:])\s+/u', $text, 2 );
		$id   = History::note( rtrim( $says[0], '.:' ), null, array( 'detail' => isset( $says[1] ) ? $says[1] : '', 'url' => settings()->url( $back ) ) );
		$url  = $id ? History::address( $id ) : wp_nonce_url( admin_url( 'admin-post.php?action=openplug_forward_undo&key=' . $key ), 'openplug_forward_undo' );
		$html .= '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Undo', 'openplug-forward' ) . '</a></p>';
	}
	set_transient( 'openplug_forward_told_' . get_current_user_id(), array( $html, $type ), 5 * MINUTE_IN_SECONDS );
}

/**
 * Prints the message kept by tell(), once.
 */
function show_told() {
	$name = 'openplug_forward_told_' . get_current_user_id();
	$told = get_transient( $name );
	if ( is_array( $told ) ) {
		delete_transient( $name );
		echo '<div class="notice notice-' . esc_attr( $told[1] ) . ' is-dismissible openplug-forward-told">' . wp_kses_post( $told[0] ) . '</div>';
	}
}

/**
 * Takes back the last thing done.
 */
function handle_undo() {
	settings()->verify( 'openplug_forward_undo' );
	$key  = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_key( $_GET['key'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by verify().
	$back = take_back_last( $key );
	if ( ! $back ) {
		settings()->finish( 'rules', __( 'This was already undone, or something else was done after it. Nothing has changed: you can edit or delete the redirect in the list.', 'openplug-forward' ), 'warning' );
	}
	$stay = $back['stay'];
	if ( $back['links'] ) {
		if ( $stay ) {
			/* translators: %s: names of pages. */
			settings()->finish( 'rules', sprintf( __( 'The links are as they were, but not in these, which somebody changed or is editing: %s. Open them to change the links by hand.', 'openplug-forward' ), esc_html( implode( ', ', array_slice( $stay, 0, 20 ) ) ) ), 'warning', array( 'links' => 1 ) );
		}
		settings()->finish( 'rules', __( 'Undone. The links are as they were before.', 'openplug-forward' ), 'success', array( 'links' => 1 ) );
	}
	$left = $back['left'];
	if ( $left ) {
		/* translators: %s: number of addresses. */
		settings()->finish( $back['tab'], sprintf( __( 'Undone. The redirects are as they were. Of the addresses not found, the %s with fewest visits are not back in the list: each returns when somebody asks for it.', 'openplug-forward' ), number_format_i18n( $left ) ), 'warning' );
	}
	settings()->finish( $back['tab'], __( 'Undone. Everything is as it was before.', 'openplug-forward' ) );
}

/**
 * What a redirect does, in a sentence.
 *
 * @param string $source Old address.
 * @param string $target Where it leads.
 * @param int    $code   Status code.
 * @param string $kind   Kind of rule.
 * @return string HTML.
 */
function sentence( $source, $target, $code = 301, $kind = 'exact' ) {
	if ( 'regex' === $kind ) {
		return '';
	}
	$from = '<code>' . esc_html( 'prefix' === $kind ? rtrim( $source, '/' ) . '/…' : $source ) . '</code>';
	if ( $code >= 400 ) {
		/* translators: %s: an address. */
		return sprintf( esc_html__( 'Who opens %s reads that the page is gone.', 'openplug-forward' ), $from );
	}
	$name = name_at( $target );
	/* translators: 1: an address, 2: name of a page, or another address. */
	return sprintf( esc_html__( 'Who opens %1$s arrives at %2$s.', 'openplug-forward' ), $from, '' !== $name ? '<strong>' . esc_html( $name ) . '</strong>' : '<code>' . esc_html( $target ) . '</code>' );
}

/**
 * A link to try a redirect. The browser tries it by itself and says how it went.
 *
 * @param string $source Old address.
 * @param string $target Where it should lead.
 * @param int    $code   Status code.
 * @return string HTML.
 */
function trial( $source, $target, $code = 301 ) {
	return ' <span data-openplug-forward-try="' . esc_attr( encode( $source ) ) . '" data-to="' . esc_attr( $code < 400 ? absolute( $target ) : '' ) . '" data-code="' . (int) $code . '"><a href="' . esc_url( absolute( encode( $source ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Try it', 'openplug-forward' ) . '</a></span>';
}

/**
 * Keeps what was done, so that this person can take it back. Only the last thing.
 *
 * @param array  $done What was done: see put_back().
 * @param string $back Tab where Undo leads.
 * @return string Key that takes it back.
 */
function keep_undo( array $done, $back = 'rules' ) {
	foreach ( $done as $place => $one ) {
		if ( isset( $one['found'] ) && count( $one['found'] ) > 1000 ) { // The most asked for. Undo tells about the others.
			$done[ $place ]['left']  = count( $one['found'] ) - 1000;
			$done[ $place ]['found'] = array_slice( $one['found'], 0, 1000 );
		}
	}
	$key = wp_generate_password( 12, false );
	set_transient( 'openplug_forward_undo_' . get_current_user_id(), array( $key, $done, $back ), DAY_IN_SECONDS );
	History::way( 'openplug-forward/put-back', array( 'done' => $done ), array(), names_of( $done ) );
	return $key;
}

/**
 * What some changes write on, for the history.
 *
 * @param array[] $done What was done.
 * @return string[] The old address of each redirect, by its number.
 */
function names_of( array $done ) {
	global $wpdb;
	$names = array();
	foreach ( $done as $one ) {
		$ids = array_merge( isset( $one['rule'] ) ? array( $one['rule'] ) : array(), isset( $one['added'] ) ? $one['added'] : array(), array_keys( isset( $one['set'] ) ? $one['set'] : array() ), array_keys( isset( $one['moved'] ) ? $one['moved'] : array() ) );
		foreach ( array_filter( $ids ) as $id ) {
			$names[ 'rule-' . (int) $id ] = '';
		}
		foreach ( isset( $one['removed'] ) ? $one['removed'] : array() as $rule ) {
			$names[ 'rule-' . $rule['id'] ] = $rule['source'];
		}
	}
	$names = array_slice( $names, 0, 200 );
	$ids   = array();
	foreach ( array_keys( $names, '', true ) as $key ) {
		$ids[] = (int) substr( $key, 5 );
	}
	if ( $ids ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, source FROM %i WHERE id IN (' . implode( ',', $ids ) . ')', table( 'rules' ) ) ) as $row ) { // phpcs:ignore WordPress.DB -- Only whole numbers.
			$names[ 'rule-' . $row->id ] = $row->source;
		}
	}
	return $names;
}

/**
 * How to do again what is about to be taken back, when it is only about redirects.
 *
 * @param array[] $all What was done.
 * @return array[]
 */
function forward_again( array $all ) {
	global $wpdb;
	$again = array();
	foreach ( $all as $one ) {
		if ( array_diff( array_keys( array_filter( $one ) ), array( 'rule', 'before', 'added', 'removed', 'set', 'found', 'left' ) ) ) {
			return array(); // Pages were changed too.
		}
		$rows = static function ( array $ids ) use ( $wpdb ) {
			$ids = implode( ',', array_filter( array_map( 'intval', $ids ) ) );
			return '' === $ids ? array() : $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ($ids)", table( 'rules' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB -- Only whole numbers.
		};
		$set  = array();
		foreach ( empty( $one['set'] ) ? array() : $rows( array_keys( $one['set'] ) ) as $row ) {
			$set[ $row['id'] ] = array_intersect_key( $row, $one['set'][ $row['id'] ] );
		}
		$again[] = array(
			'added'   => array_column( array_filter( array_merge( array( empty( $one['before'] ) ? null : $one['before'] ), empty( $one['removed'] ) ? array() : $one['removed'] ) ), 'id' ),
			'removed' => $rows( array_merge( empty( $one['rule'] ) ? array() : array( $one['rule'] ), empty( $one['added'] ) ? array() : $one['added'] ) ),
			'set'     => $set,
		);
	}
	return array_reverse( $again );
}

/**
 * Takes back the last thing this person did, if it is still the one with this key.
 *
 * @param string $key Key given by keep_undo().
 * @return array|null tab, stay (names of the pages where links could not go back), links (whether it was about links)
 *                    and left (addresses not found that are not back). Null when there is nothing to take back.
 */
function take_back_last( $key ) {
	$name = 'openplug_forward_undo_' . get_current_user_id();
	$kept = get_transient( $name );
	if ( ! is_array( $kept ) || strtolower( $kept[0] ) !== strtolower( $key ) ) {
		return null;
	}
	delete_transient( $name );
	return array( 'tab' => $kept[2] ) + take_all_back( $kept[1] );
}

/**
 * Takes back what was done.
 *
 * @param array[] $all What was done: see put_back().
 * @return array stay, links and left: see take_back_last().
 */
function take_all_back( array $all ) {
	global $wpdb;
	$list  = deleted();
	$stay  = array();
	$links = false;
	foreach ( array_reverse( $all ) as $done ) {
		put_back( $done );
		foreach ( empty( $done['found'] ) ? array() : $done['found'] as $row ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE hash = %s', table( 'missing' ), $row['hash'] ) ) ) { // phpcs:ignore WordPress.DB
				unset( $row['id'] );
				$wpdb->insert( table( 'missing' ), $row ); // phpcs:ignore WordPress.DB
			}
		}
		foreach ( empty( $done['links'] ) ? array() : $done['links'] as $page ) {
			if ( ! undo_links( $page ) ) {
				$stay[] = place_of( $page['post'] )[0];
			}
			$links = true;
		}
		if ( ! empty( $done['form'] ) ) { // One of the permalinks of before.
			$forms          = structures();
			$forms['old'][] = $done['form'];
			update_option( STRUCTURES, $forms );
		}
		if ( ! empty( $done['deleted'] ) ) {
			$id = $done['deleted']['id'];
			delete_post_meta( $id, TRACE );
			if ( 'publish' !== get_post_status( $id ) ) {
				$list[ $id ] = $done['deleted'];
			}
		}
	}
	if ( deleted() !== $list ) {
		update_option( DELETED, $list, false );
	}
	if ( $links ) {
		plan_scan();
	}
	return array(
		'stay'  => $stay,
		'links' => $links,
		'left'  => array_sum( array_column( $all, 'left' ) ),
	);
}
