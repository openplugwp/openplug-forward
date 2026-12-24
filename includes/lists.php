<?php
/**
 * The two lists, redirects and addresses not found, and the questions about deleted pages.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_forward_deleted', __NAMESPACE__ . '\\handle_deleted' );
add_action( 'admin_post_openplug_forward_structure', __NAMESPACE__ . '\\handle_structure' );
add_action( 'admin_notices', __NAMESPACE__ . '\\ask_on_list' );

/**
 * View of the addresses not found that is open.
 *
 * @return string worth, robots or ignored.
 */
function current_view() {
	$view = isset( $_REQUEST['view'] ) ? sanitize_key( $_REQUEST['view'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	return in_array( $view, array( 'robots', 'ignored' ), true ) ? $view : 'worth';
}

/**
 * Address that runs an action on some rows. Not escaped, so that more can be added.
 *
 * @param string $url    Address of the page.
 * @param string $action Action name.
 * @param int[]  $ids    Rows.
 * @return string
 */
function action_link( $url, $action, array $ids ) {
	$args = array(
		'action'   => $action,
		'_wpnonce' => wp_create_nonce( 'bulk-items' ),
	);
	foreach ( array_values( $ids ) as $place => $id ) {
		$args[ 'item[' . $place . ']' ] = $id;
	}
	return add_query_arg( $args, $url );
}

/**
 * Runs the actions of the lists.
 */
function handle_list() {
	global $wpdb;
	require_once __DIR__ . '/table.php';
	$request = Table::bulk_request();
	if ( ! $request ) {
		return;
	}
	list( $action, $ids ) = $request;
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- bulk_request() checked it; page_of() takes only marks it knows.
	$tab   = isset( $_REQUEST['tab'] ) && 'missing' === $_REQUEST['tab'] ? 'missing' : 'rules';
	$known = isset( $_REQUEST['known'] ) && is_array( $_REQUEST['known'] ) ? array_filter( wp_unslash( $_REQUEST['known'] ), 'is_string' ) : array();
	// phpcs:enable
	$back = 'missing' === $tab && 'worth' !== current_view() ? array( 'view' => current_view() ) : array();
	if ( 'missing' === $tab && 'accept' === $action ) {
		accept( $ids, $known );
		settings()->finish( 'missing', '', 'success', $back );
	}
	if ( 'rules' === $tab ) {
		change_rules( $action, $ids );
		settings()->finish( 'rules' );
	}
	if ( 'delete' === $action ) {
		$rows = rows_of( 'missing', $ids );
		foreach ( $rows as $row ) {
			$wpdb->delete( table( 'missing' ), array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB
		}
		/* translators: %s: number of addresses. */
		$text = sprintf( _n( '%s address deleted from the list. If somebody asks for it again, it comes back.', '%s addresses deleted from the list. If somebody asks for them again, they come back.', count( $rows ), 'openplug-forward' ), number_format_i18n( count( $rows ) ) );
		if ( $rows ) {
			tell( '<p>' . esc_html( $text ) . '</p>', 'success', array( array( 'found' => $rows ) ), 'missing' );
		} else {
			tell( '<p>' . esc_html__( 'These addresses are no longer in the list. Nothing has changed.', 'openplug-forward' ) . '</p>', 'info' );
		}
		settings()->finish( 'missing', '', 'success', $back );
	}
	if ( ! in_array( $action, array( 'ignore', 'restore' ), true ) ) {
		return;
	}
	$done = 0;
	foreach ( $ids as $id ) {
		$done += (int) $wpdb->update( table( 'missing' ), array( 'ignored' => (int) ( 'ignore' === $action ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}
	$other = 'ignore' === $action ? 'restore' : 'ignore';
	$undo  = action_link( settings()->url( 'missing', $back ), $other, $ids );
	$text  = 'ignore' === $action
		/* translators: %s: number of addresses. */
		? sprintf( _n( '%s address ignored: it will not come back, even if somebody asks for it again.', '%s addresses ignored: they will not come back, even if somebody asks for them again.', $done, 'openplug-forward' ), number_format_i18n( $done ) )
		/* translators: %s: number of addresses. */
		: sprintf( _n( '%s address is in the list again.', '%s addresses are in the list again.', $done, 'openplug-forward' ), number_format_i18n( $done ) );
	if ( $done ) {
		tell( '<p>' . esc_html( $text ) . ' <a class="button button-small" href="' . esc_url( $undo ) . '">' . esc_html__( 'Undo', 'openplug-forward' ) . '</a></p>' );
	} else {
		tell( '<p>' . esc_html__( 'They were like this already. Nothing has changed.', 'openplug-forward' ) . '</p>', 'info' );
	}
	settings()->finish( 'missing', '', 'success', $back );
}

/**
 * Some rows of one of the lists, in the order they were made.
 *
 * @param string $name rules or missing.
 * @param int[]  $ids  Rows.
 * @return array[]
 */
function rows_of( $name, array $ids ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	return $ids ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ') ORDER BY id', table( $name ) ), ARRAY_A ) : array();
}

/**
 * Turns some redirects on or off, makes them work in every language, or deletes them.
 *
 * @param string $action enable, disable, every or delete.
 * @param int[]  $ids    Redirects.
 * @return array[] Those changed, those that would go in circles, and what was done, for keep_undo().
 */
function apply_to_rules( $action, array $ids ) {
	global $wpdb;
	$rows  = array();
	$wrong = array();
	$done  = array(
		'removed' => array(),
		'set'     => array(),
	);
	// phpcs:disable WordPress.DB
	foreach ( rows_of( 'rules', $ids ) as $row ) {
		$id = (int) $row['id'];
		if ( 'delete' === $action ) {
			$wpdb->delete( table( 'rules' ), array( 'id' => $id ) );
			$done['removed'][] = $row;
		} elseif ( 'every' === $action && ! $row['lang'] && 'regex' !== $row['kind'] ) {
			$wpdb->update( table( 'rules' ), array( 'lang' => 1 ), array( 'id' => $id ) );
			$done['set'][ $id ] = array( 'lang' => 0 );
		} elseif ( in_array( $action, array( 'enable', 'disable' ), true ) && (int) ( 'enable' === $action ) !== (int) $row['enabled'] ) {
			if ( 'enable' === $action && in_circles( (object) $row, true ) ) {
				$wrong[] = $row;
				continue;
			}
			$wpdb->update( table( 'rules' ), array( 'enabled' => (int) ( 'enable' === $action ) ), array( 'id' => $id ) );
			$done['set'][ $id ] = array( 'enabled' => (int) $row['enabled'] );
		} else {
			continue;
		}
		$rows[] = $row;
	}
	// phpcs:enable
	if ( $rows ) {
		plan_scan();
		changed();
		if ( in_array( $action, array( 'enable', 'every' ), true ) ) {
			$done['found'] = forget_solved();
		}
	}
	return array( $rows, $wrong, $done );
}

/**
 * Turns some redirects on or off, makes them work in every language, or deletes them. Then says what happens now.
 *
 * @param string $action enable, disable, every or delete.
 * @param int[]  $ids    Rows.
 */
function change_rules( $action, array $ids ) {
	list( $rows, $wrong, $done ) = apply_to_rules( $action, $ids );
	$html                        = '';
	if ( $rows ) {
		$html = '<p>' . what_changed( $action, $rows ) . '</p>';
	}
	foreach ( $wrong as $row ) {
		$html .= '<p>' . sprintf(
			/* translators: %s: an address. */
			esc_html__( '%s stays off: it would go in circles, because its new address leads back to the old one.', 'openplug-forward' ),
			'<code>' . esc_html( $row['source'] ) . '</code>'
		) . ' <a class="button button-small" href="' . esc_url( settings()->url( 'rules', array( 'edit' => $row['id'] ) ) ) . '">' . esc_html__( 'Choose another page', 'openplug-forward' ) . '</a></p>';
	}
	if ( '' === $html ) {
		$html = '<p>' . esc_html__( 'They were like this already. Nothing has changed.', 'openplug-forward' ) . '</p>';
	}
	tell( $html, $wrong ? 'warning' : ( $rows ? 'success' : 'info' ), $rows ? array( $done ) : array() );
}

/**
 * Says what was done to some redirects, and for one what its visitors find now.
 *
 * @param string  $action enable, disable, every or delete.
 * @param array[] $rows   Redirects, as they were.
 * @return string HTML.
 */
function what_changed( $action, array $rows ) {
	$count = count( $rows );
	if ( $count > 1 ) {
		$texts = array(
			/* translators: %s: number of redirects. */
			'delete'  => __( '%s redirects deleted.', 'openplug-forward' ),
			/* translators: %s: number of redirects. */
			'disable' => __( '%s redirects are off.', 'openplug-forward' ),
			/* translators: %s: number of redirects. */
			'enable'  => __( '%s redirects are on.', 'openplug-forward' ),
			/* translators: %s: number of redirects. */
			'every'   => __( '%s redirects work in every language now.', 'openplug-forward' ),
		);
		return esc_html( sprintf( $texts[ $action ], number_format_i18n( $count ) ) );
	}
	$row   = $rows[0];
	$texts = array(
		/* translators: %s: an address. */
		'delete'  => esc_html__( 'Redirect %s deleted.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'disable' => esc_html__( 'Redirect %s is off.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'enable'  => esc_html__( 'Redirect %s is on.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'every'   => esc_html__( 'Redirect %s works in every language now.', 'openplug-forward' ),
	);
	$text  = sprintf( $texts[ $action ], '<code>' . esc_html( $row['source'] ) . '</code>' );
	$days = days_of( $row );
	if ( 'enable' === $action && in_array( $days, array( 'before', 'over' ), true ) ) {
		return $text . ' ' . ( 'over' === $days ? esc_html__( 'But its days have passed: edit it, and choose others.', 'openplug-forward' ) : esc_html( days_text( $row ) . '.' ) );
	}
	if ( 'enable' === $action ) {
		$text .= ' ' . sentence( $row['source'], $row['target'], (int) $row['code'], $row['kind'] );
		return $text . ( 'exact' === $row['kind'] && ! outside( $row['source'] ) ? trial( $row['source'], $row['target'], (int) $row['code'] ) : '' );
	}
	if ( 'every' === $action || 'exact' !== $row['kind'] || ! $row['enabled'] || in_array( $days, array( 'before', 'over' ), true ) ) {
		return $text;
	}
	$next = next_stop( $row['source'] );
	if ( $next ) {
		return $text . ' ' . sentence( $row['source'], $next['target'], (int) $next['rule']->code );
	}
	return $text . ' ' . ( something_at( $row['source'] ) ? esc_html__( 'Who opens it sees the page that is there.', 'openplug-forward' ) : esc_html__( 'Who opens it will not find anything.', 'openplug-forward' ) );
}

/**
 * Redirects addresses not found to the pages suggested for them.
 *
 * @param int[]    $ids   Rows of the list.
 * @param string[] $known Marks of the pages that were shown, by row.
 */
function accept( array $ids, array $known ) {
	global $wpdb;
	$rows = array();
	foreach ( $ids as $id ) {
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table( 'missing' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( $row ) {
			$rows[ $id ] = $row;
		}
	}
	$done  = array();
	$lines = array();
	$left  = array();
	$wrong = array();
	foreach ( $rows as $id => $row ) {
		// Only what was on the screen: a page suggested later was not seen by anybody.
		$page = isset( $known[ $id ] ) ? page_of( $known[ $id ] ) : null;
		if ( ! $page || 'home' === $page['mark'] ) {
			$left[] = $row['url'];
			continue;
		}
		$saved  = 0;
		$before = null;
		$target = last_stop( languages() ? $page['path'] : with_language( $page['path'], split_language( $row['url'] )[0] ), $row['url'] );
		$result = save_rule(
			array(
				'source'  => $row['url'],
				'target'  => $target,
				'code'    => (int) settings()->get( 'code' ),
				'enabled' => 1,
				'auto'    => 2,
			),
			0,
			$saved,
			$before
		);
		if ( is_wp_error( $result ) ) {
			$wrong[] = '<code>' . esc_html( $row['url'] ) . '</code>: ' . $result->get_error_message();
			continue;
		}
		$done[]  = array(
			'rule'   => $saved,
			'before' => $before,
		);
		$lines[] = sentence( $row['url'], $target ) . trial( $row['url'], $target, (int) settings()->get( 'code' ) );
	}
	if ( $done ) {
		$done[0]['found'] = forget_solved();
	}
	$html = '';
	if ( $lines ) {
		/* translators: %s: number of addresses. */
		$html = '<p><strong>' . esc_html( sprintf( _n( '%s address redirected.', '%s addresses redirected.', count( $lines ), 'openplug-forward' ), number_format_i18n( count( $lines ) ) ) ) . '</strong></p><ul><li>' . implode( '</li><li>', $lines ) . '</li></ul>';
	}
	if ( $left ) {
		/* translators: %s: addresses. */
		$html .= '<p>' . sprintf( esc_html__( 'No page was suggested for %s: still in the list. Use “Choose a page” beside them.', 'openplug-forward' ), '<code>' . implode( '</code>, <code>', array_map( 'esc_html', array_slice( $left, 0, 5 ) ) ) . '</code>' . ( count( $left ) > 5 ? '…' : '' ) ) . '</p>';
	} elseif ( ! $lines && ! $wrong ) {
		$html = '<p>' . esc_html__( 'These addresses are no longer in the list. Nothing has changed.', 'openplug-forward' ) . '</p>';
	}
	if ( $wrong ) {
		$html .= '<p><strong>' . esc_html__( 'Not done, still in the list:', 'openplug-forward' ) . '</strong></p><ul><li>' . implode( '</li><li>', $wrong ) . '</li></ul>';
	}
	tell( $html, $lines && ! $left && ! $wrong ? 'success' : 'warning', $done, 'missing' );
}

/**
 * Prints the redirects, or the form of one of them.
 */
function render_rules() {
	global $wpdb;
	require_once __DIR__ . '/table.php';
	$url = settings()->url( 'rules' );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only fills the form.
	$id   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
	$rule = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table( 'rules' ), $id ) ) : null; // phpcs:ignore WordPress.DB
	if ( $rule || isset( $_GET['add'] ) ) {
		$typed = array();
		foreach ( array( 'source', 'target', 'target_page', 'kind', 'code', 'lang', 'starts', 'ends' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
				$typed[ $key ] = wp_check_invalid_utf8( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Escaped when printed. Cleaning would remove codes such as %20.
			}
		}
		$start = array(
			'source'  => '',
			'target'  => '',
			'kind'    => 'exact',
			'code'    => 301,
			'enabled' => 1,
			'lang'    => 1,
		);
		render_form( (object) array_merge( $rule ? (array) $rule : $start, $typed ), $rule ? $id : 0, isset( $_GET['from'] ) && 'missing' === $_GET['from'] ? 'missing' : '' );
		return;
	}
	if ( isset( $_GET['links'] ) ) {
		render_links();
		return;
	}
	if ( isset( $_GET['bring'] ) ) {
		render_bring( sanitize_key( $_GET['bring'] ) );
		return;
	}
	// phpcs:enable

	render_status();
	render_deleted();
	echo '<h2 class="openplug-list-title">' . esc_html__( 'Your redirects', 'openplug-forward' ) . '</h2>';
	$many   = (bool) tongues();
	$broken = broken();
	$bulk   = array(
		'enable'  => __( 'Turn on', 'openplug-forward' ),
		'disable' => __( 'Turn off', 'openplug-forward' ),
		'every'   => __( 'Follow in every language', 'openplug-forward' ),
		'delete'  => __( 'Delete', 'openplug-forward' ),
	);
	if ( ! $many ) {
		unset( $bulk['every'] );
	}
	$questions = array( 'delete' => array( __( 'Delete the chosen redirects? Who opens their old addresses will not find anything.', 'openplug-forward' ), __( 'Delete', 'openplug-forward' ) ) );
	echo '<div data-openplug-bulk="' . esc_attr( wp_json_encode( $questions ) ) . '">';
	$table = new Table(
		array(
			'table'    => table( 'rules' ),
			'url'      => $url,
			'columns'  => array(
				'source'   => __( 'Old address', 'openplug-forward' ),
				'target'   => __( 'Leads to', 'openplug-forward' ),
				'code'     => __( 'Type', 'openplug-forward' ),
				'hits'     => __( 'Visits', 'openplug-forward' ),
				'last_hit' => __( 'Last visit', 'openplug-forward' ),
			),
			'sortable' => array( 'source', 'target', 'code', 'hits', 'last_hit' ),
			'search'   => array( 'source', 'target' ),
			'bulk'     => $bulk,
			'empty'    => __( 'The addresses you redirect will be here. Add the first one with the button above.', 'openplug-forward' ),
			'cell'     => function ( $row, $column ) use ( $url, $many, $broken ) {
				if ( 'source' === $column ) {
					$edit   = add_query_arg( 'edit', $row->id, $url );
					$toggle = $row->enabled ? 'disable' : 'enable';
					$tags   = array_filter(
						array(
							'exact' === $row->kind ? '' : ( 'regex' === $row->kind ? kinds()['regex'] : __( 'Whole folder', 'openplug-forward' ) ),
							1 === (int) $row->auto ? __( 'Automatic', 'openplug-forward' ) : '',
							$many && $row->lang ? __( 'All languages', 'openplug-forward' ) : '',
							'over' === days_of( $row ) ? sprintf( /* translators: %s: days, such as From 1 December to 24 December. */ __( 'Over: %s', 'openplug-forward' ), days_text( $row ) ) : days_text( $row ),
							$row->enabled ? '' : __( 'Off', 'openplug-forward' ),
						)
					);
					$note   = $tags ? ' <span class="openplug-tag">' . implode( '</span> <span class="openplug-tag">', array_map( 'esc_html', $tags ) ) . '</span>' : '';
					$more   = array(
						'edit'   => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'openplug-forward' ) . '</a>',
						$toggle  => '<a href="' . esc_url( Table::action_url( $url, $toggle, $row->id ) ) . '">' . esc_html( $row->enabled ? __( 'Turn off', 'openplug-forward' ) : __( 'Turn on', 'openplug-forward' ) ) . '</a>',
						'open'   => '<a target="_blank" rel="noopener" href="' . esc_url( absolute( encode( $row->source ) ) ) . '">' . esc_html__( 'Try it', 'openplug-forward' ) . '</a>',
						'delete' => '<a class="submitdelete" data-openplug-confirm="' . esc_attr__( 'Delete this redirect? Who opens the old address will not find anything.', 'openplug-forward' ) . '" data-openplug-yes="' . esc_attr__( 'Delete', 'openplug-forward' ) . '" href="' . esc_url( Table::action_url( $url, 'delete', $row->id ) ) . '">' . esc_html__( 'Delete', 'openplug-forward' ) . '</a>',
					);
					if ( 'regex' !== $row->kind && ! $row->hits && outside( $row->source ) ) {
						/* translators: %s: folder of the site, such as /shop. */
						$note .= '<br><span class="openplug-mood openplug-warning">' . esc_html( sprintf( __( 'Outside the site: write it with %s in front', 'openplug-forward' ), base() ) ) . '</span>';
					}
					if ( ! $row->enabled || 'exact' !== $row->kind || outside( $row->source ) || ! in_array( days_of( $row ), array( 'always', 'now' ), true ) ) {
						unset( $more['open'] );
					}
					return array( '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $row->source ) . '</a></strong>' . $note, $more );
				}
				if ( 'target' === $column ) {
					if ( '' === $row->target ) {
						return '&mdash;';
					}
					$name = 'exact' === $row->kind ? name_at( $row->target ) : '';
					$text = '' !== $name ? '<strong>' . esc_html( $name ) . '</strong><br><span class="openplug-forward-path">' . esc_html( $row->target ) . '</span>' : esc_html( $row->target );
					return isset( $broken[ $row->id ] ) ? $text . '<br><span class="openplug-mood openplug-bad">' . esc_html( empty( $broken[ $row->id ]->circle ) ? __( 'Nothing is there', 'openplug-forward' ) : __( 'It leads back here', 'openplug-forward' ) ) . '</span>' : $text;
				}
				if ( 'code' === $column ) {
					$all = codes();
					return esc_html( isset( $all[ $row->code ] ) ? $all[ $row->code ] : $row->code );
				}
				return 'last_hit' === $column ? wp_kses_post( local_time( $row->last_hit ) ) : null;
			},
		)
	);
	$table->show();
	echo '</div>';
	render_structures();
	render_transfer();
}

/**
 * What the addresses of an old form belonged to, in words.
 *
 * @param string $key See current_structures().
 * @return string
 */
function what_moved( $key ) {
	list( $kind, $name ) = array_pad( explode( ':', $key, 2 ), 2, 'post' );
	$object              = 'group' === $kind ? get_taxonomy( $name ) : get_post_type_object( $name );
	return $object ? $object->labels->name : $name;
}

/**
 * Prints the permalinks of before, which are followed without a redirect for each page.
 */
function render_structures() {
	$old = structures()['old'];
	if ( ! $old ) {
		return;
	}
	$on = settings()->get( 'follow_slugs' );
	settings()->open_panel( __( 'Permalinks of before', 'openplug-forward' ), $on ? __( 'The addresses of these pages changed all together. Who opens an old one arrives at the same page, at its new address.', 'openplug-forward' ) : __( 'They are not followed now: “Changed addresses” is off in the settings.', 'openplug-forward' ), true, 'openplug-forward-structures' );
	echo '<div class="openplug-body"><ul class="openplug-forward-pairs">';
	foreach ( $old as $one ) {
		$what = what_moved( $one['key'] );
		echo '<li class="openplug-forward-found"><span><strong>' . esc_html( $what ) . '</strong> <code>' . esc_html( $one['form'] ) . '</code><br><span class="openplug-forward-path">' . esc_html( sprintf( /* translators: %s: a date. */ __( 'Until %s', 'openplug-forward' ), wp_date( get_option( 'date_format' ), $one['time'] ) ) ) . '</span></span>';
		settings()->open_form( 'openplug_forward_structure' );
		echo '<input type="hidden" name="key" value="' . esc_attr( $one['key'] ) . '"><input type="hidden" name="form" value="' . esc_attr( $one['form'] ) . '"><button type="submit" class="button" aria-label="' . esc_attr( sprintf( /* translators: 1: kind of content, such as Posts, 2: old form of its addresses. */ __( 'Stop following %1$s %2$s', 'openplug-forward' ), $what, $one['form'] ) ) . '">' . esc_html__( 'Stop following them', 'openplug-forward' ) . '</button></form></li>';
	}
	echo '</ul></div>';
	settings()->close_panel( true );
}

/**
 * Forgets an old form of the permalinks.
 */
function handle_structure() {
	settings()->verify( 'openplug_forward_structure' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); only compared.
	$key  = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? wp_unslash( $_POST['key'] ) : '';
	$form = isset( $_POST['form'] ) && is_string( $_POST['form'] ) ? wp_unslash( $_POST['form'] ) : '';
	// phpcs:enable
	$kept = structures();
	$gone = null;
	foreach ( $kept['old'] as $place => $one ) {
		if ( $one['key'] === $key && $one['form'] === $form ) {
			$gone = $one;
			unset( $kept['old'][ $place ] );
		}
	}
	if ( ! $gone ) {
		settings()->finish( 'rules', __( 'They were not followed any more. Nothing has changed.', 'openplug-forward' ), 'info' );
	}
	$kept['old'] = array_values( $kept['old'] );
	update_option( STRUCTURES, $kept );
	/* translators: 1: kind of content, such as Posts, 2: old form of its addresses. */
	tell( '<p>' . sprintf( esc_html__( '%1$s: who opens an old address such as %2$s will not find anything.', 'openplug-forward' ), esc_html( what_moved( $gone['key'] ) ), '<code>' . esc_html( $gone['form'] ) . '</code>' ) . '</p>', 'success', array( array( 'form' => $gone ) ) );
	settings()->finish( 'rules' );
}

/**
 * Prints the addresses that were not found.
 */
function render_missing() {
	require_once __DIR__ . '/table.php';
	$view   = current_view();
	$counts = count_missing();
	$url    = settings()->url( 'missing', 'worth' === $view ? array() : array( 'view' => $view ) );
	if ( ! settings()->get( 'log_missing' ) ) {
		settings()->status( 'off', __( 'The list is not kept', 'openplug-forward' ), esc_html__( 'Addresses that don\'t exist are no longer written down: what you see here is from before.', 'openplug-forward' ), array(), __NAMESPACE__ . '\\render_turn_on' );
	}
	$views = array(
		'worth'   => array( __( 'Worth a look', 'openplug-forward' ), __( 'Asked for by people, or linked from a page of yours. Those with more visits first.', 'openplug-forward' ) ),
		'robots'  => array( __( 'Robots and attacks', 'openplug-forward' ), __( 'Asked for only by programs: most try addresses at random, looking for a way in. Nothing to do here. The ones marked “Search engine” were perhaps pages once: if you remember them, send them to the new page.', 'openplug-forward' ) ),
		'ignored' => array( __( 'Ignored', 'openplug-forward' ), __( 'Addresses you chose to ignore. They do not come back to the list.', 'openplug-forward' ) ),
	);
	echo '<h2 class="openplug-list-title">' . esc_html__( 'Addresses visitors did not find', 'openplug-forward' ) . '</h2>';
	$pills = '';
	foreach ( $views as $name => $texts ) {
		$pills .= sprintf( '<li><a href="%s"%s>%s <span>%s</span></a></li>', esc_url( settings()->url( 'missing', 'worth' === $name ? array() : array( 'view' => $name ) ) ), $name === $view ? ' aria-current="page"' : '', esc_html( $texts[0] ), esc_html( number_format_i18n( $counts[ $name ] ) ) );
	}
	echo '<p class="openplug-forward-about">' . esc_html( $views[ $view ][1] ) . '</p>';

	$found = array();
	$bulk  = array(
		'accept'  => __( 'Redirect to the suggested page', 'openplug-forward' ),
		'ignore'  => __( 'Ignore', 'openplug-forward' ),
		'restore' => __( 'Put back in the list', 'openplug-forward' ),
		'delete'  => __( 'Delete', 'openplug-forward' ),
	);
	unset( $bulk[ 'ignored' === $view ? 'ignore' : 'restore' ] );
	$columns = array(
		'url'      => __( 'Address', 'openplug-forward' ),
		'page'     => __( 'Where it could go', 'openplug-forward' ),
		'referrer' => __( 'Page with the link', 'openplug-forward' ),
		'people'   => __( 'Visits', 'openplug-forward' ),
		'hits'     => __( 'Visits', 'openplug-forward' ),
		'last_hit' => __( 'Last visit', 'openplug-forward' ),
	);
	unset( $columns[ 'worth' === $view ? 'hits' : 'people' ] );
	if ( 'ignored' === $view ) {
		unset( $columns['page'], $bulk['accept'] );
	}
	$empty = array(
		'worth'   => settings()->get( 'log_missing' ) ? __( 'Nobody looked for a page in vain. When it happens, the address will be here, with the page to send it to.', 'openplug-forward' ) : __( 'Nothing here.', 'openplug-forward' ),
		'robots'  => __( 'No robots so far.', 'openplug-forward' ),
		'ignored' => __( 'Nothing is ignored. Use “Ignore” under an address that does not matter to you.', 'openplug-forward' ),
	);
	$table = new Table(
		array(
			'table'    => table( 'missing' ),
			'url'      => $url,
			'where'    => where( $view ),
			'columns'  => $columns,
			'sortable' => array_values( array_intersect( array( 'url', 'people', 'hits', 'last_hit' ), array_keys( $columns ) ) ),
			'search'   => array( 'url', 'referrer' ),
			'views'    => '<ul class="openplug-pills">' . $pills . '</ul>',
			'order'    => 'worth' === $view ? 'people' : 'hits',
			'bulk'     => $bulk,
			'empty'    => $empty[ $view ],
			'cell'     => function ( $row, $column ) use ( $url, $view, &$found ) {
				return missing_cell( $row, $column, $url, $view, isset( $found[ $row->url ] ) ? $found[ $row->url ] : null );
			},
		)
	);
	if ( 'ignored' !== $view ) {
		$table->prepare_items(); // To look for all the pages at once.
		$found = suggestions( array_column( $table->items, 'url' ) );
		$sure  = array();
		foreach ( $table->items as $row ) {
			if ( isset( $found[ $row->url ] ) && $found[ $row->url ]['sure'] ) {
				$sure[ (int) $row->id ] = $found[ $row->url ]['page']['mark'];
			}
		}
		if ( 'worth' === $view && $sure ) {
			render_accept_all( $sure, $url );
		}
	}
	$table->show();
}

/**
 * Prints the button that accepts together the suggestions without doubts.
 *
 * @param string[] $sure Marks of the pages, by row.
 * @param string   $url  Address of the page.
 */
function render_accept_all( array $sure, $url ) {
	$count = count( $sure );
	echo '<form method="post" action="' . esc_url( $url ) . '" class="openplug-forward-all"><input type="hidden" name="action" value="accept">';
	wp_nonce_field( 'bulk-items' );
	foreach ( $sure as $id => $mark ) {
		printf( '<input type="hidden" name="item[]" value="%1$d"><input type="hidden" name="known[%1$d]" value="%2$s">', (int) $id, esc_attr( $mark ) );
	}
	/* translators: %s: number of addresses. */
	echo '<p>' . esc_html( sprintf( _n( '%s address below has the name of a page of yours, or almost.', '%s addresses below have the name of a page of yours, or almost.', $count, 'openplug-forward' ), number_format_i18n( $count ) ) ) . '</p>';
	/* translators: %s: number of addresses. */
	echo '<button type="submit" class="button button-primary">' . esc_html( 1 === $count ? __( 'Redirect it there', 'openplug-forward' ) : sprintf( __( 'Redirect all %s', 'openplug-forward' ), number_format_i18n( $count ) ) ) . '</button></form>';
}

/**
 * One cell of the addresses not found.
 *
 * @param object     $row    Row.
 * @param string     $column Column.
 * @param string     $url    Address of the page.
 * @param string     $view   View that is open.
 * @param array|null $found  Suggestion for it, see suggestions().
 * @return string|array|null
 */
function missing_cell( $row, $column, $url, $view, $found ) {
	$choose = settings()->url(
		'rules',
		array(
			'add'    => 1,
			'from'   => 'missing',
			'source' => rawurlencode( $row->url ),
		)
	);
	if ( 'url' === $column ) {
		$more = array(
			'choose'  => '<a href="' . esc_url( $choose ) . '">' . esc_html( $found ? __( 'Choose another page', 'openplug-forward' ) : __( 'Choose a page', 'openplug-forward' ) ) . '</a>',
			'ignore'  => '<a href="' . esc_url( Table::action_url( $url, 'ignore', $row->id ) ) . '">' . esc_html__( 'Ignore', 'openplug-forward' ) . '</a>',
			'restore' => '<a href="' . esc_url( Table::action_url( $url, 'restore', $row->id ) ) . '">' . esc_html__( 'Put back in the list', 'openplug-forward' ) . '</a>',
		);
		unset( $more[ 'ignored' === $view ? 'ignore' : 'restore' ] );
		if ( ! $found && ( 'worth' === $view || $row->engine ) ) {
			unset( $more['choose'] ); // It is a button, in the next column.
		}
		return array( '<strong>' . esc_html( $row->url ) . '</strong>' . ( 'robots' === $view && $row->engine ? ' <span class="openplug-tag">' . esc_html__( 'Search engine', 'openplug-forward' ) . '</span>' : '' ), $more );
	}
	if ( 'page' === $column ) {
		if ( ! $found && 'worth' !== $view && ! $row->engine ) {
			return '&mdash;';
		}
		if ( ! $found ) {
			return '<a class="button button-small" href="' . esc_url( $choose ) . '">' . esc_html__( 'Choose a page', 'openplug-forward' ) . '</a>';
		}
		$page = $found['page'];
		$go   = add_query_arg( 'known[' . (int) $row->id . ']', $page['mark'], action_link( $url, 'accept', array( (int) $row->id ) ) );
		/* translators: %s: name of a page. */
		$text = sprintf( $found['sure'] ? esc_html__( 'Probably %s', 'openplug-forward' ) : esc_html__( 'Perhaps %s', 'openplug-forward' ), '<a href="' . esc_url( absolute( $page['path'] ) ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $page['name'] ) . '</strong></a>' );
		return '<span class="openplug-forward-guess">' . $text . '<br><span class="openplug-forward-path">' . esc_html( $page['path'] ) . '</span></span> <a class="button button-small" href="' . esc_url( $go ) . '" aria-label="' . esc_attr( sprintf( /* translators: 1: an address, 2: name of a page. */ __( 'Redirect %1$s here: %2$s', 'openplug-forward' ), $row->url, $page['name'] ) ) . '">' . esc_html__( 'Redirect here', 'openplug-forward' ) . '</a><input type="hidden" name="known[' . (int) $row->id . ']" value="' . esc_attr( $page['mark'] ) . '">';
	}
	if ( 'referrer' === $column ) {
		if ( '' === $row->referrer ) {
			return '&mdash;';
		}
		$id   = is_here( $row->referrer ) ? post_at( $row->referrer ) : 0;
		$edit = $id ? get_edit_post_link( $id ) : '';
		$link = '<a rel="noopener noreferrer" href="' . esc_url( $row->referrer ) . '">' . esc_html( $id ? plain( get_the_title( $id ) ) : $row->referrer ) . '</a>';
		return $edit ? $link . '<br><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Correct the link', 'openplug-forward' ) . '</a>' : $link;
	}
	return 'last_hit' === $column ? esc_html( local_time( $row->last_hit ) ) : ( in_array( $column, array( 'people', 'hits' ), true ) ? esc_html( number_format_i18n( $row->$column ) ) : null );
}

/**
 * Button that starts the list of addresses not found.
 */
function render_turn_on() {
	settings()->open_form( 'openplug-forward-switch' );
	echo '<input type="hidden" name="key" value="log_missing"><input type="hidden" name="on" value="1"><button type="submit" class="button button-primary">' . esc_html__( 'Keep the list', 'openplug-forward' ) . '</button></form>';
}

/**
 * Prints the question about one or more deleted pages.
 *
 * @param array[]|string $pages Some of deleted(), or all.
 * @param string         $type  Kind of content of the list to go back to, if it is asked there.
 */
function render_question( array $pages, $type = '' ) {
	$all  = count( $pages ) > 1;
	$page = reset( $pages );
	$id   = 'openplug-forward-to-' . ( $all ? 'all' : $page['id'] );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="openplug-forward-ask"><input type="hidden" name="action" value="openplug_forward_deleted"><input type="hidden" name="back" value="' . esc_attr( $type ) . '">';
	wp_nonce_field( 'openplug_forward_deleted', '_wpnonce', false );
	foreach ( $pages as $one ) {
		echo '<input type="hidden" name="ids[]" value="' . (int) $one['id'] . '">';
	}
	if ( $all ) {
		/* translators: %s: number of pages. */
		echo '<p><strong>' . esc_html( sprintf( __( 'The same for all %s', 'openplug-forward' ), number_format_i18n( count( $pages ) ) ) ) . '</strong></p>';
	} elseif ( '' === $type ) {
		echo '<p><strong>' . esc_html( '' === $page['name'] ? __( '(no title)', 'openplug-forward' ) : $page['name'] ) . '</strong> <span class="openplug-forward-path">' . esc_html( $page['address'] ) . '</span></p>';
	}
	echo '<div class="openplug-forward-answers">';
	/* translators: %s: name of a page. */
	$label = $all ? __( 'Page to send all of them to', 'openplug-forward' ) : sprintf( __( 'Page to send the visitors of %s to', 'openplug-forward' ), $page['name'] );
	render_picker(
		$id,
		array(
			'address' => $all ? '' : $page['address'],
			'label'   => $label,
		)
	);
	echo '<button type="submit" class="button" name="answer" value="page">' . esc_html__( 'Send them there', 'openplug-forward' ) . '</button>';
	echo '<button type="submit" class="button-link" name="answer" value="gone">' . esc_html( $all ? __( 'They are gone for good', 'openplug-forward' ) : __( 'It is gone for good', 'openplug-forward' ) ) . '</button>';
	echo '<button type="submit" class="button-link" name="answer" value="nothing">' . esc_html__( 'Do nothing', 'openplug-forward' ) . '</button></div></form>';
}

/**
 * Prints the questions about deleted pages, on our page.
 */
function render_deleted() {
	$pages = deleted();
	if ( ! $pages ) {
		return;
	}
	settings()->open_panel( __( 'Where should the visitors of these pages go?', 'openplug-forward' ), __( 'They were deleted, and people may still open them from a link or from Google. “Gone for good” tells search engines to forget the page. If you do nothing, visitors read “not found”.', 'openplug-forward' ), false, 'openplug-forward-deleted' );
	echo '<div class="openplug-body">';
	if ( count( $pages ) >= MOST_DELETED ) {
		/* translators: %s: number of pages. */
		echo '<p>' . esc_html( sprintf( __( 'These are the last %s: no more are kept at a time. If somebody looks for one of the others, you find it under “Not found”.', 'openplug-forward' ), number_format_i18n( MOST_DELETED ) ) ) . '</p>';
	}
	if ( count( $pages ) > 1 ) {
		render_question( $pages );
	}
	foreach ( array_slice( $pages, 0, 20, true ) as $page ) {
		render_question( array( $page ) );
	}
	if ( count( $pages ) > 20 ) {
		/* translators: %s: number of pages. */
		echo '<p>' . esc_html( sprintf( __( 'And %s more: they appear as you answer.', 'openplug-forward' ), number_format_i18n( count( $pages ) - 20 ) ) ) . '</p>';
	}
	echo '</div>';
	settings()->close_panel();
}

/**
 * Pages this person deleted a moment ago, in the list of posts or pages where they are now.
 *
 * @return array[]
 */
function just_deleted() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses whether to ask.
	if ( ! ( isset( $_GET['trashed'] ) || isset( $_GET['deleted'] ) ) || ! current_user_can( 'manage_options' ) ) {
		return array();
	}
	return array_filter(
		deleted(),
		static function ( $page ) {
			return get_current_user_id() === $page['user'] && time() - $page['time'] < 5 * MINUTE_IN_SECONDS;
		}
	);
}

/**
 * Asks right after a page is deleted, where it was deleted.
 */
function ask_on_list() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit' !== $screen->base || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	show_told();
	$pages = just_deleted();
	if ( ! $pages ) {
		return;
	}
	echo '<div class="notice notice-info openplug-forward-notice">';
	if ( count( $pages ) > 1 ) {
		/* translators: %s: number of pages. */
		echo '<p>' . esc_html( sprintf( __( 'Visitors who open these %s addresses will not find them any more. Do you want to send them to other pages?', 'openplug-forward' ), number_format_i18n( count( $pages ) ) ) ) . ' <a class="button" href="' . esc_url( settings()->url( 'rules' ) . '#openplug-forward-deleted' ) . '">' . esc_html__( 'Choose where they go', 'openplug-forward' ) . '</a></p></div>';
		return;
	}
	$page = reset( $pages );
	/* translators: 1: name of a page, 2: its address. */
	echo '<p>' . wp_kses_post( sprintf( __( 'Visitors who open <strong>%1$s</strong> (%2$s) will not find it any more. Where should they go?', 'openplug-forward' ), esc_html( '' === $page['name'] ? __( '(no title)', 'openplug-forward' ) : $page['name'] ), esc_html( $page['address'] ) ) ) . '</p>';
	render_question( $pages, $screen->post_type );
	echo '</div>';
}

/**
 * Takes the answers.
 */
function handle_deleted() {
	settings()->verify( 'openplug_forward_deleted' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); the target is cleaned by save_rule().
	$post   = array_filter( wp_unslash( $_POST ), 'is_string' ) + array_fill_keys( array( 'answer', 'target', 'target_page', 'back' ), '' );
	$ids    = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', array_filter( $_POST['ids'], 'is_scalar' ) ) : array();
	// phpcs:enable
	$answer = in_array( $post['answer'], array( 'gone', 'nothing' ), true ) ? $post['answer'] : 'page';
	$pages  = array_intersect_key( deleted(), array_flip( $ids ) );
	$back   = post_type_exists( $post['back'] ) ? add_query_arg( 'post_type', $post['back'], admin_url( 'edit.php' ) ) : settings()->url( 'rules' );
	$leave  = static function ( $where ) {
		wp_safe_redirect( $where );
		exit;
	};
	if ( ! $pages ) {
		tell( '<p>' . esc_html__( 'This was answered already, or the page is back. Nothing has changed.', 'openplug-forward' ) . '</p>', 'info' );
		$leave( $back );
	}
	$target = 'page' === $answer ? address_of( $post['target'], $post['target_page'] ) : '';
	if ( 'page' === $answer && ( '' === $target || is_wp_error( $target ) ) ) {
		tell( '<p>' . ( is_wp_error( $target ) ? $target->get_error_message() : esc_html__( 'Choose a page first: type its name and take it from the list.', 'openplug-forward' ) ) . ' ' . esc_html__( 'Nothing has changed.', 'openplug-forward' ) . '</p>', 'error' );
		$leave( settings()->url( 'rules' ) . '#openplug-forward-deleted' );
	}
	$done  = array();
	$lines = array();
	$wrong = array();
	$moved = 0;
	foreach ( $pages as $page ) {
		$result = answer_deleted( $page, $answer, $target );
		if ( is_wp_error( $result ) ) {
			$wrong[] = esc_html( $page['name'] ) . ': ' . $result->get_error_message();
			continue;
		}
		$done[]  = $result;
		$moved  += count( $result['moved'] );
		$code    = 'gone' === $answer ? 410 : (int) settings()->get( 'code' );
		$to      = isset( $result['to'] ) ? $result['to'] : '';
		$lines[] = 'nothing' === $answer ? '' : sentence( $page['address'], $to, $code ) . trial( $page['address'], $to, $code );
	}
	$html = '';
	if ( $done && 'nothing' !== $answer ) {
		$done[0]['found'] = forget_solved();
	}
	if ( $done && 'nothing' === $answer ) {
		$html = '<p>' . esc_html__( 'Nothing was added. Visitors who open the old address read “not found”.', 'openplug-forward' ) . '</p>';
		foreach ( array_slice( $pages, 0, 20, true ) as $page ) {
			$to = count( wp_list_filter( rules_to( $page['address'] ), array( 'enabled' => '1' ) ) );
			if ( $to ) {
				/* translators: 1: number of redirects, 2: an address. */
				$html .= '<p>' . sprintf( esc_html( _n( '%1$s redirect leads to %2$s: its visitors will not find anything either.', '%1$s redirects lead to %2$s: their visitors will not find anything either.', $to, 'openplug-forward' ) ), esc_html( number_format_i18n( $to ) ), '<code>' . esc_html( $page['address'] ) . '</code>' ) . ' <a class="button button-small" href="' . esc_url( settings()->url( 'rules', array( 's' => rawurlencode( $page['address'] ) ) ) ) . '">' . esc_html__( 'See them', 'openplug-forward' ) . '</a></p>';
			}
		}
	} elseif ( $done ) {
		$html = 1 === count( $lines ) ? '<p>' . $lines[0] . '</p>' : '<ul><li>' . implode( '</li><li>', array_slice( $lines, 0, 20 ) ) . '</li></ul>';
		/* translators: %s: number of pages. */
		$html .= count( $lines ) > 20 ? '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-forward' ), number_format_i18n( count( $lines ) - 20 ) ) ) . '</p>' : '';
	}
	if ( $moved ) {
		/* translators: %s: number of redirects. */
		$html .= '<p>' . esc_html( sprintf( _n( '%s redirect that led to it leads there too.', '%s redirects that led there were moved too.', $moved, 'openplug-forward' ), number_format_i18n( $moved ) ) ) . '</p>';
	}
	if ( $wrong ) {
		$html .= '<p><strong>' . esc_html__( 'Not done, still waiting for an answer:', 'openplug-forward' ) . '</strong></p><ul><li>' . implode( '</li><li>', $wrong ) . '</li></ul>';
	}
	tell( $html, $wrong ? 'warning' : 'success', $done );
	$leave( $wrong ? settings()->url( 'rules' ) : $back );
}
