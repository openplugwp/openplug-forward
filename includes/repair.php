<?php
/**
 * Repairs the links inside the pages: how each is now, how it would be, and the button that writes it.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

/** Links shown together, at most. The others appear as these are repaired. */
const MOST_LINKS = 200;

add_action( 'admin_post_openplug_forward_repair', __NAMESPACE__ . '\\handle_repair' );
add_action( 'admin_post_openplug_forward_look', __NAMESPACE__ . '\\handle_look' );

/**
 * The links to repair as they are now, by page. Those that are right meanwhile leave the list.
 *
 * @return array[] By post ID: links, each a row with fix (see fix_for()).
 */
function links_to_repair() {
	global $wpdb;
	$pages = array();
	$right = array();
	rules_at_hand( true );
	// phpcs:disable WordPress.DB
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY state = 'lost' DESC, post_id, id LIMIT %d", table( 'links' ), MOST_LINKS ) ) as $row ) {
		$row->fix = 'publish' === get_post_status( (int) $row->post_id ) ? fix_for( $row->address ) : null;
		if ( ! $row->fix ) {
			$right[] = (int) $row->id;
			continue;
		}
		$row->state                       = $row->fix['state'];
		$pages[ (int) $row->post_id ][] = $row;
	}
	rules_at_hand( false );
	if ( $right ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', $right ) . ')', table( 'links' ) ) );
	}
	// phpcs:enable
	return $pages;
}

/**
 * Name of what holds a link, its kind, and where to change it by hand.
 *
 * @param int $id Post ID.
 * @return array{0:string,1:string,2:string} Name, kind, address of the editor (empty when this person can't).
 */
function place_of( $id ) {
	$type = get_post_type( $id );
	if ( 'nav_menu_item' === $type ) {
		$menus = wp_get_object_terms( $id, 'nav_menu' );
		$menu  = is_array( $menus ) && $menus ? $menus[0] : null;
		$label = get_the_title( $id );
		return array( '' === $label ? __( '(no title)', 'openplug-forward' ) : plain( $label ), $menu ? sprintf( /* translators: %s: name of a menu. */ __( 'Menu %s', 'openplug-forward' ), $menu->name ) : __( 'Menu', 'openplug-forward' ), current_user_can( 'edit_theme_options' ) ? admin_url( 'nav-menus.php' . ( $menu ? '?menu=' . $menu->term_id : '' ) ) : '' );
	}
	$object = get_post_type_object( $type );
	return array( plain( get_the_title( $id ) ), $object ? $object->labels->singular_name : '', (string) get_edit_post_link( $id, 'raw' ) );
}

/**
 * Prints the links to repair.
 */
function render_links() {
	$pages = links_to_repair();
	$state = scan_state();
	$busy  = $state['at'] || wp_next_scheduled( 'openplug_forward_links' );
	echo '<p><a href="' . esc_url( settings()->url( 'rules' ) ) . '">' . esc_html__( 'Back to the redirects', 'openplug-forward' ) . '</a></p>';
	$look = static function () {
		settings()->open_form( 'openplug_forward_look' );
		echo '<button type="submit" class="button">' . esc_html__( 'Look again', 'openplug-forward' ) . '</button></form>';
	};
	if ( $busy ) {
		/* translators: %s: number of pages. */
		$when = __( 'The pages are being looked at now: others may appear.', 'openplug-forward' );
	} elseif ( $state['done'] ) {
		/* translators: 1: number of pages, 2: how long ago, such as 3 hours. */
		$when = sprintf( _n( '%1$s page was looked at %2$s ago.', '%1$s pages were looked at %2$s ago.', $state['all'], 'openplug-forward' ), number_format_i18n( $state['all'] ), human_time_diff( $state['done'] ) );
	} else {
		$when = __( 'The pages were not looked at yet.', 'openplug-forward' );
	}
	if ( ! $pages ) {
		settings()->status( $state['done'] && ! $busy ? 'good' : 'off', $state['done'] && ! $busy ? __( 'No link to repair', 'openplug-forward' ) : __( 'No link to repair so far', 'openplug-forward' ), esc_html( $when ), array(), $look );
		return;
	}
	$lost = array();
	$can  = 0;
	foreach ( $pages as $rows ) {
		foreach ( $rows as $row ) {
			if ( 'lost' === $row->state ) {
				$lost[] = normalize( $row->address );
			} elseif ( 'builder' !== $row->place ) {
				++$can;
			}
		}
	}
	$found = $lost ? suggestions( array_values( array_unique( $lost ) ) ) : array();
	$all   = array_sum( array_map( 'count', $pages ) );
	settings()->status(
		$lost ? 'warning' : 'off',
		/* translators: %s: number of links. */
		sprintf( _n( '%s link to repair in your pages', '%s links to repair in your pages', $all, 'openplug-forward' ), number_format_i18n( $all ) ),
		esc_html( $when . ' ' . __( 'You see each link as it is, and as it would be. Nothing changes until you press Update.', 'openplug-forward' ) ),
		array(),
		$look
	);
	settings()->open_form( 'openplug_forward_repair' );
	if ( $can ) {
		echo '<p class="openplug-forward-go"><button type="submit" class="button button-primary">' . esc_html__( 'Update the chosen links', 'openplug-forward' ) . '</button><span>' . esc_html__( 'Those that already have a redirect are chosen for you.', 'openplug-forward' ) . '</span></p>';
	}
	$some = $can > 0;
	foreach ( $pages as $id => $rows ) {
		list( $name, $kind, $edit ) = place_of( $id );
		$built                      = 'builder' === $rows[0]->place;
		settings()->open_panel( $name, esc_html( $kind ) . ( $built ? '. ' . esc_html__( 'This page is made with a page builder: open it there and change these links.', 'openplug-forward' ) : '' ) . ( '' !== $edit ? ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Open it', 'openplug-forward' ) . '</a>' : '' ) );
		echo '<div class="openplug-body"><ul class="openplug-forward-pairs">';
		foreach ( $rows as $row ) {
			$guess  = 'lost' === $row->state && isset( $found[ normalize( $row->address ) ] ) ? $found[ normalize( $row->address ) ] : null;
			$target = 'moved' === $row->state ? $row->fix['target'] : ( $guess ? $guess['page']['path'] : '' );
			$some   = $some || ( '' !== $target && ! $built );
			render_link( $row, $target, $guess, $built );
		}
		echo '</ul></div>';
		settings()->close_panel();
	}
	if ( $some ) {
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Update the chosen links', 'openplug-forward' ) . '</button></p>';
	}
	echo '</form>';
	$more = array_sum( count_links() ) - $all;
	if ( $more > 0 ) {
		/* translators: %s: number of links. */
		echo '<p>' . esc_html( sprintf( __( 'And %s more: they appear as you repair these.', 'openplug-forward' ), number_format_i18n( $more ) ) ) . '</p>';
	}
}

/**
 * Prints one link: before and after.
 *
 * @param object     $row    Link.
 * @param string     $target Where it would lead, or empty when nobody knows.
 * @param array|null $guess  Suggestion, see suggestions().
 * @param bool       $built  Whether only a page builder can change it.
 */
function render_link( $row, $target, $guess, $built ) {
	$field = 'openplug-forward-link-' . (int) $row->id;
	$name  = '' !== $target ? name_at( $target ) : '';
	echo '<li class="openplug-forward-link">';
	if ( '' !== $target && ! $built ) {
		printf( '<input type="checkbox" id="%1$s" name="link[]" value="%2$d"%3$s><input type="hidden" name="to[%2$d]" value="%4$s">', esc_attr( $field ), (int) $row->id, checked( 'moved' === $row->state, true, false ), esc_attr( $target ) );
	}
	echo '<div><label' . ( '' !== $target && ! $built ? ' for="' . esc_attr( $field ) . '"' : '' ) . '><span class="openplug-forward-before">' . esc_html__( 'Now', 'openplug-forward' ) . ' <code>' . esc_html( $row->url ) . '</code>' . ( 'lost' === $row->state ? ' <span class="openplug-mood openplug-bad">' . esc_html__( 'Nothing is there', 'openplug-forward' ) . '</span>' : '' ) . '</span>';
	if ( '' !== $target ) {
		$word = $guess ? ( $guess['sure'] ? __( 'Probably', 'openplug-forward' ) : __( 'Perhaps', 'openplug-forward' ) ) : __( 'After', 'openplug-forward' );
		echo '<span class="openplug-forward-after">' . esc_html( $word ) . ' <code>' . esc_html( link_like( $row->url, $target ) ) . '</code>' . ( '' !== $name ? ' <strong>' . esc_html( $name ) . '</strong>' : '' ) . '</span>';
	}
	echo '</label>';
	if ( 'lost' === $row->state ) {
		$choose = settings()->url(
			'rules',
			array(
				'add'    => 1,
				'from'   => 'missing',
				'source' => rawurlencode( normalize( $row->address ) ),
			)
		);
		echo '<p><a class="button button-small" href="' . esc_url( $choose ) . '">' . esc_html( $guess ? __( 'Choose another page', 'openplug-forward' ) : __( 'Choose a page', 'openplug-forward' ) ) . '</a></p>';
	}
	echo '</div></li>';
}

/**
 * Looks at the pages now, as far as a request can go. The rest goes on in the background.
 */
function handle_look() {
	settings()->verify( 'openplug_forward_look' );
	plan_scan();
	$all = scan();
	$all && wp_clear_scheduled_hook( 'openplug_forward_links' );
	settings()->finish( 'rules', $all ? __( 'Every page was looked at.', 'openplug-forward' ) : __( 'They are many: the others are looked at in the background, in the next minutes. You can leave this page.', 'openplug-forward' ), $all ? 'success' : 'info', array( 'links' => 1 ) );
}

/**
 * How a new address is written in a page: with the domain if it had it, with the same anchor.
 *
 * @param string $old    Link as it is.
 * @param string $target Path, or full address of another site.
 * @return string
 */
function link_like( $old, $target ) {
	$new    = preg_match( '~^(?:https?:)?//~i', $old ) ? absolute( $target ) : $target;
	$anchor = strstr( $old, '#' );
	return false !== $anchor && false === strpos( $new, '#' ) ? $new . $anchor : $new;
}

/**
 * Writes a new address in a text, in the way HTML or the blocks want it.
 *
 * @param string $url  Address.
 * @param bool   $json Whether it is among the attributes of a block.
 * @return string
 */
function written( $url, $json ) {
	$url = esc_url_raw( $url );
	if ( ! $json ) {
		return str_replace( array( '&', "'" ), array( '&amp;', '&#039;' ), $url );
	}
	// As serialize_block_attributes() does.
	return str_replace( array( '--', '<', '>', '&' ), array( '\\u002d\\u002d', '\\u003c', '\\u003e', '\\u0026' ), substr( (string) wp_json_encode( $url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 1, -1 ) );
}

/**
 * Saves the content of a post, when nothing else of it would change.
 *
 * @param \WP_Post $post    Post.
 * @param string   $content New content.
 * @return string What went wrong, or empty.
 */
function save_content( $post, $content ) {
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return __( 'you can\'t edit it.', 'openplug-forward' );
	}
	$editor = function_exists( 'wp_check_post_lock' ) ? wp_check_post_lock( $post->ID ) : 0;
	if ( $editor ) {
		$user = get_userdata( $editor );
		/* translators: %s: name of a person. */
		return sprintf( __( '%s is editing it now. Try again later.', 'openplug-forward' ), $user ? $user->display_name : __( 'Somebody', 'openplug-forward' ) );
	}
	// Who can't write every HTML would lose some of it by saving.
	if ( ! current_user_can( 'unfiltered_html' ) && wp_unslash( wp_filter_post_kses( wp_slash( $content ) ) ) !== $content ) {
		return __( 'it has HTML that you can\'t save. Ask who manages the site.', 'openplug-forward' );
	}
	$saved = wp_update_post(
		wp_slash(
			array(
				'ID'           => $post->ID,
				'post_content' => $content,
			)
		),
		true
	);
	return is_wp_error( $saved ) ? $saved->get_error_message() : '';
}

/**
 * Updates the chosen links of a page.
 *
 * @param int   $id      Post ID.
 * @param array $changes Link as it is now => where it must lead.
 * @return array|string What was done, for undo_links(), or what went wrong.
 */
function repair_links( $id, array $changes ) {
	$post = get_post( $id );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return __( 'it is not there any more.', 'openplug-forward' );
	}
	if ( 'nav_menu_item' === $post->post_type ) {
		$old = (string) get_post_meta( $id, '_menu_item_url', true );
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return __( 'you can\'t edit it.', 'openplug-forward' );
		}
		if ( ! isset( $changes[ $old ] ) ) {
			return __( 'it was changed meanwhile.', 'openplug-forward' );
		}
		$new = esc_url_raw( link_like( $old, $changes[ $old ] ) );
		update_post_meta( $id, '_menu_item_url', wp_slash( $new ) );
		clean_post_cache( $id );
		return array(
			'post' => $id,
			'menu' => array( $old, $new ),
			'many' => 1,
		);
	}
	$pieces  = array();
	$content = each_link(
		$post->post_content,
		static function ( $number, $url, $piece, $json ) use ( $changes, &$pieces ) {
			if ( ! isset( $changes[ $url ] ) ) {
				return null;
			}
			$pieces[ $number ] = $piece;
			return written( link_like( $url, $changes[ $url ] ), $json );
		}
	);
	if ( ! $pieces ) {
		return __( 'it was changed meanwhile.', 'openplug-forward' );
	}
	$wrong = save_content( $post, $content );
	if ( '' !== $wrong ) {
		return $wrong;
	}
	return array(
		'post'   => $id,
		'pieces' => $pieces,
		'sum'    => md5( (string) get_post_field( 'post_content', $id, 'raw' ) ),
		'many'   => count( $changes ),
	);
}

/**
 * Puts back the links of a page, unless somebody changed the page since.
 *
 * @param array $done See repair_links().
 * @return bool
 */
function undo_links( array $done ) {
	$post = get_post( $done['post'] );
	if ( ! $post ) {
		return false;
	}
	if ( isset( $done['menu'] ) ) {
		if ( ! current_user_can( 'edit_theme_options' ) || get_post_meta( $post->ID, '_menu_item_url', true ) !== $done['menu'][1] ) {
			return false;
		}
		update_post_meta( $post->ID, '_menu_item_url', wp_slash( $done['menu'][0] ) );
		clean_post_cache( $post->ID );
		return true;
	}
	if ( md5( $post->post_content ) !== $done['sum'] ) {
		return false;
	}
	$content = each_link(
		$post->post_content,
		static function ( $number ) use ( $done ) {
			return isset( $done['pieces'][ $number ] ) ? $done['pieces'][ $number ] : null;
		}
	);
	return '' === save_content( $post, $content );
}

/**
 * Updates the links somebody chose.
 */
function handle_repair() {
	global $wpdb;
	settings()->verify( 'openplug_forward_repair' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); the addresses are compared with those we would write, and cleaned by written().
	$ids = isset( $_POST['link'] ) && is_array( $_POST['link'] ) ? array_map( 'absint', array_filter( $_POST['link'], 'is_scalar' ) ) : array();
	$to  = isset( $_POST['to'] ) && is_array( $_POST['to'] ) ? array_filter( wp_unslash( $_POST['to'] ), 'is_string' ) : array();
	// phpcs:enable
	$back = array( 'links' => 1 );
	if ( ! $ids ) {
		settings()->finish( 'rules', __( 'No link was chosen. Nothing has changed.', 'openplug-forward' ), 'info', $back );
	}
	$pages = array();
	$rows  = array();
	foreach ( rows_of( 'links', array_filter( $ids ) ) as $row ) {
		$target = isset( $to[ (int) $row['id'] ] ) ? $to[ (int) $row['id'] ] : '';
		if ( 'builder' === $row['place'] || '' === $target || ! is_seen_right( $row, $target ) ) {
			continue; // Not what was on the screen: it is shown again as it is now.
		}
		$pages[ (int) $row['post_id'] ][ $row['url'] ] = $target;
		$rows[ (int) $row['post_id'] ][]               = (int) $row['id'];
	}
	$end   = microtime( true ) + 15;
	$done  = array();
	$wrong = array();
	$left  = 0;
	foreach ( $pages as $id => $changes ) {
		if ( microtime( true ) > $end ) {
			$left += count( $changes );
			continue;
		}
		$result = repair_links( $id, $changes );
		if ( is_array( $result ) ) {
			$done[] = $result;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', $rows[ $id ] ) . ')', table( 'links' ) ) ); // phpcs:ignore WordPress.DB
		} else {
			$wrong[] = '<strong>' . esc_html( place_of( $id )[0] ) . '</strong>: ' . esc_html( $result );
		}
	}
	$html = '';
	if ( $done ) {
		$many = array_sum( array_column( $done, 'many' ) );
		/* translators: %s: number of links. */
		$html = '<p><strong>' . esc_html( sprintf( _n( '%s link updated', '%s links updated', $many, 'openplug-forward' ), number_format_i18n( $many ) ) ) . '</strong> ' . esc_html( sprintf( /* translators: %s: number of pages. */ _n( 'in %s place.', 'in %s places.', count( $done ), 'openplug-forward' ), number_format_i18n( count( $done ) ) ) ) . '</p>';
	} elseif ( ! $wrong ) {
		$html = '<p>' . esc_html__( 'These links changed meanwhile, so nothing was updated. Look at them as they are now.', 'openplug-forward' ) . '</p>';
	}
	if ( $left ) {
		/* translators: %s: number of links. */
		$html .= '<p>' . esc_html( sprintf( _n( '%s is left, because it was taking long: press Update again.', '%s are left, because it was taking long: press Update again.', $left, 'openplug-forward' ), number_format_i18n( $left ) ) ) . '</p>';
	}
	if ( $wrong ) {
		$html .= '<p><strong>' . esc_html__( 'Not updated:', 'openplug-forward' ) . '</strong></p><ul><li>' . implode( '</li><li>', $wrong ) . '</li></ul>';
	}
	tell( $html, $wrong || $left || ! $done ? 'warning' : 'success', $done ? array( array( 'links' => $done ) ) : array() );
	settings()->finish( 'rules', '', 'success', $back );
}

/**
 * Whether an address sent with the form is one we would propose for a link: a page of the site, or where a redirect leads.
 *
 * @param array  $row    Link.
 * @param string $target Address that was on the screen.
 * @return bool
 */
function is_seen_right( array $row, $target ) {
	$fix = fix_for( $row['address'] );
	if ( ! $fix ) {
		return false;
	}
	return 'moved' === $fix['state'] ? $fix['target'] === $target : is_here( $target ) && something_at( $target );
}
