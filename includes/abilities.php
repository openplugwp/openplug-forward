<?php
/**
 * What an AI, or any other program, can do with the plugin. How it is reached is in actions.php.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

/**
 * The actions of this plugin, besides those every plugin has.
 *
 * @return array[]
 */
function actions() {
	$ids   = array(
		'type'     => 'array',
		'minItems' => 1,
		'maxItems' => 500,
		'items'    => array( 'type' => 'integer' ),
	);
	$piece = array(
		'page' => array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'Which piece of the list, from 1.',
		),
		'size' => array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => 200,
			'description' => 'How many in each piece. 50 if you do not say.',
		),
	);
	$rule  = array(
		'type'                 => 'object',
		'required'             => array( 'from' ),
		'additionalProperties' => false,
		'properties'           => array(
			'id'             => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'ID of a redirect to change, from list-redirects. Without it, a new one.',
			),
			'from'           => array(
				'type'        => 'string',
				'description' => 'Old address, such as /old-page.',
			),
			'to'             => array(
				'type'        => 'string',
				'description' => 'New address, such as /new-page or https://example.com/. Use a page that exists: search it with find-page. Leave it out with 410 and 451.',
			),
			'match'          => array(
				'type'        => 'string',
				'enum'        => array_keys( kinds() ),
				'description' => 'exact: this address only, the usual choice. prefix: every address that starts with it; in "to", * stands for what follows. regex: a regular expression, with $1 in "to".',
			),
			'code'           => array(
				'type'        => 'integer',
				'enum'        => array_keys( codes() ),
				'description' => '301: moved for good, the usual choice. 302: moved for now. 307 and 308: the same two, for addresses that receive forms. 410: gone, with no new page. 451: removed for legal reasons.',
			),
			'on'             => array( 'type' => 'boolean' ),
			'only_if_empty'  => array(
				'type'        => 'boolean',
				'description' => 'true: works only while there is no page at the old address. The right choice for addresses not found. false: works always, also over a page of the site.',
			),
			'every_language' => array(
				'type'        => 'boolean',
				'description' => 'true: works also with a language in front, such as /de/old-page.',
			),
			'first_day'      => array(
				'type'        => 'string',
				'description' => 'For a redirect that works only for some days: the first one, such as 2027-12-01. Empty to take it off.',
			),
			'last_day'       => array(
				'type'        => 'string',
				'description' => 'The last one, included.',
			),
		),
	);
	return array(
		'list-redirects'   => array(
			'label'       => __( 'Redirects', 'openplug-forward' ),
			'description' => 'Lists the redirects, the newest first. Search an address here before adding a redirect for it.',
			'input'       => array(
				'search' => array(
					'type'        => 'string',
					'description' => 'Part of the old or new address.',
				),
				'show'   => array(
					'type'        => 'string',
					'enum'        => array( 'all', 'broken' ),
					'description' => 'broken: only those that lead where visitors find nothing, or in circles.',
				),
			) + $piece,
			'returns'     => 'total, page, more, and redirects: id, from, to, match, code, on, only_if_empty, made_by_itself (added when an address changed), every_language, first_day, last_day, visits, last_visit, problem.',
			'run'         => __NAMESPACE__ . '\\act_list_rules',
		),
		'try-address'      => array(
			'label'       => __( 'Where an address leads', 'openplug-forward' ),
			'description' => 'Says what a visitor finds at an address of this site: a page, a redirect and where it ends, or nothing.',
			'input'       => array( 'address' => array( 'type' => 'string' ) ),
			'required'    => array( 'address' ),
			'returns'     => 'address, finds (page, redirect, gone or nothing), redirect (id and code of the first one), ends_at, page_name. "nothing" can be wrong for addresses that another plugin answers by itself.',
			'run'         => __NAMESPACE__ . '\\act_try',
		),
		'find-page'        => array(
			'label'       => __( 'Find a page by name', 'openplug-forward' ),
			'description' => 'Finds the published pages, posts, products and categories with some words in their name, to know their address.',
			'input'       => array( 'words' => array( 'type' => 'string' ) ),
			'required'    => array( 'words' ),
			'returns'     => 'pages: name, kind, address.',
			'run'         => static function ( $input ) {
				$pages = array();
				foreach ( pages_named( $input['words'], 20 ) as $page ) {
					$pages[] = array(
						'name'    => $page['name'],
						'kind'    => $page['kind'],
						'address' => $page['path'],
					);
				}
				return array( 'pages' => $pages );
			},
		),
		'save-redirects'   => array(
			'label'       => __( 'Add or change redirects', 'openplug-forward' ),
			'told'        => __( 'Redirects added or changed', 'openplug-forward' ),
			'description' => 'Adds redirects, or changes those with an id. A new one takes the place of the one with the same old address. Each one is checked: those that would go in circles are refused. Send people to the page that has what they were looking for; if there is none, use 410 rather than sending everybody to the home page.',
			'kind'        => 'change',
			'input'       => array(
				'redirects' => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 500,
					'items'    => $rule,
				),
			),
			'required'    => array( 'redirects' ),
			'returns'     => 'done (how many), saved (id, from, to), refused (from and why), and undo.',
			'example'     => array(
				'redirects' => array(
					array(
						'from' => '/old-page',
						'to'   => '/new-page',
					),
				),
			),
			'run'         => __NAMESPACE__ . '\\act_save',
		),
		'change-redirects' => array(
			'label'       => __( 'Turn redirects on or off, or delete them', 'openplug-forward' ),
			'told'        => __( 'Redirects turned on, off or deleted', 'openplug-forward' ),
			'description' => 'Turns redirects on or off, makes them work in every language, or deletes them. All of it can be taken back.',
			'kind'        => 'change',
			'input'       => array(
				'ids' => array( 'description' => 'IDs from list-redirects.' ) + $ids,
				'to'  => array(
					'type' => 'string',
					'enum' => array( 'on', 'off', 'every_language', 'deleted' ),
				),
			),
			'required'    => array( 'ids', 'to' ),
			'returns'     => 'done (how many changed), refused (those that would go in circles), and undo.',
			'run'         => static function ( $input ) {
				$names                       = array(
					'on'             => 'enable',
					'off'            => 'disable',
					'every_language' => 'every',
					'deleted'        => 'delete',
				);
				list( $rows, $wrong, $done ) = apply_to_rules( $names[ $input['to'] ], $input['ids'] );
				return array(
					'done'    => count( $rows ),
					'refused' => array_column( $wrong, 'source' ),
					'undo'    => $rows ? way_back( array( $done ) ) : null,
				);
			},
		),
		'list-not-found'   => array(
			'label'       => __( 'Addresses not found', 'openplug-forward' ),
			'description' => 'Lists the addresses that people asked for and that are not there, the most asked for first, with the page that looks right for each. Then send the good ones to save-redirects, with only_if_empty true. Read "suggested" with your own judgement when "sure" is false.',
			'input'       => array(
				'show' => array(
					'type'        => 'string',
					'enum'        => array( 'worth', 'robots', 'ignored' ),
					'description' => 'worth: asked for by people, the first choice. robots: only by programs and attacks, better left alone. ignored: those somebody chose to ignore.',
				),
			) + $piece,
			'returns'     => 'recording (false when the list is off: turn it on in the settings), total, page, more, and addresses: id, address, people, times, last, from (page with the link), suggested (address and name), sure.',
			'run'         => __NAMESPACE__ . '\\act_missing',
		),
		'sort-not-found'   => array(
			'label'       => __( 'Ignore addresses not found', 'openplug-forward' ),
			'told'        => __( 'Addresses not found sorted', 'openplug-forward' ),
			'description' => 'Ignores addresses not found that need no redirect, or puts them back in the list.',
			'kind'        => 'change',
			'input'       => array(
				'ids' => array( 'description' => 'IDs from list-not-found.' ) + $ids,
				'as'  => array(
					'type' => 'string',
					'enum' => array( 'ignored', 'back' ),
				),
			),
			'required'    => array( 'ids', 'as' ),
			'returns'     => 'done (how many changed), and undo.',
			'run'         => static function ( $input ) {
				global $wpdb;
				$done = 0;
				foreach ( $input['ids'] as $id ) {
					$done += (int) $wpdb->update( table( 'missing' ), array( 'ignored' => (int) ( 'ignored' === $input['as'] ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
				}
				return array(
					'done' => $done,
					'undo' => $done ? array(
						'action' => 'openplug-forward/sort-not-found',
						'input'  => array(
							'ids' => $input['ids'],
							'as'  => 'ignored' === $input['as'] ? 'back' : 'ignored',
						),
					) : null,
				);
			},
		),
		'list-deleted'     => array(
			'label'       => __( 'Deleted pages', 'openplug-forward' ),
			'description' => 'Lists the pages that were deleted and for which nobody has said where their visitors go.',
			'returns'     => 'pages: id, name, address, deleted (when), suggested (address and name).',
			'run'         => static function () {
				$deleted = deleted();
				$close   = suggestions( array_column( $deleted, 'address' ) );
				$pages   = array();
				foreach ( $deleted as $page ) {
					$pages[] = array(
						'id'        => (int) $page['id'],
						'name'      => $page['name'],
						'address'   => $page['address'],
						'deleted'   => wp_date( 'Y-m-d H:i', (int) $page['time'] ),
						'suggested' => isset( $close[ $page['address'] ] ) ? outward_page( $close[ $page['address'] ]['page'] ) : null,
					);
				}
				return array( 'pages' => $pages );
			},
		),
		'answer-deleted'   => array(
			'label'       => __( 'Say where the visitors of a deleted page go', 'openplug-forward' ),
			'told'        => __( 'Visitors of deleted pages sent elsewhere', 'openplug-forward' ),
			'description' => 'Settles one of the pages given by list-deleted.',
			'kind'        => 'change',
			'input'       => array(
				'id'     => array(
					'type'        => 'integer',
					'description' => 'ID from list-deleted.',
				),
				'answer' => array(
					'type'        => 'string',
					'enum'        => array( 'page', 'gone', 'nothing' ),
					'description' => 'page: they go to the address in "to". gone: they read that it is not there any more, and search engines forget it. nothing: no redirect.',
				),
				'to'     => array(
					'type'        => 'string',
					'description' => 'Address of a page of this site.',
				),
			),
			'required'    => array( 'id', 'answer' ),
			'returns'     => 'done, and undo.',
			'run'         => static function ( $input ) {
				$page = isset( deleted()[ $input['id'] ] ) ? deleted()[ $input['id'] ] : null;
				if ( ! $page ) {
					return new \WP_Error( 'openplug_not_found', 'This page is not among those of list-deleted. Nothing has changed.', array( 'status' => 404 ) );
				}
				$to = 'page' === $input['answer'] ? address_of( isset( $input['to'] ) ? $input['to'] : '' ) : '';
				if ( 'page' === $input['answer'] && '' === $to ) {
					$to = new \WP_Error( 'target', __( 'Write the new address.', 'openplug-forward' ) );
				}
				$done = is_wp_error( $to ) ? $to : answer_deleted( $page, $input['answer'], $to );
				if ( is_wp_error( $done ) ) {
					return as_refusal( $done );
				}
				$done['found'] = 'nothing' === $input['answer'] ? array() : forget_solved();
				return array(
					'done' => true,
					'undo' => way_back( array( $done ) ),
				);
			},
		),
		'list-links'       => array(
			'label'       => __( 'Links to repair', 'openplug-forward' ),
			'description' => 'Lists the links inside the pages and menus that lead to an address that moved, or where there is nothing.',
			'returns'     => 'looking (true while the pages are still being read in the background), and links: id, link, in (name, kind and editor of the page), leads_to (the new address, or empty: choose a page), by_hand (true when it is in a page builder, and is changed there).',
			'run'         => static function () {
				$links = array();
				foreach ( links_to_repair() as $id => $rows ) {
					$place = place_of( $id );
					foreach ( $rows as $row ) {
						$links[] = array(
							'id'       => (int) $row->id,
							'link'     => $row->url,
							'in'       => array(
								'name'   => $place[0],
								'kind'   => $place[1],
								'editor' => $place[2],
							),
							'leads_to' => $row->fix['target'],
							'by_hand'  => 'builder' === $row->place,
						);
					}
				}
				return array(
					'looking' => (bool) wp_next_scheduled( 'openplug_forward_links' ),
					'links'   => $links,
				);
			},
		),
		'repair-links'     => array(
			'label'       => __( 'Repair links', 'openplug-forward' ),
			'told'        => __( 'Links repaired', 'openplug-forward' ),
			'description' => 'Writes the new address in links given by list-links. Each page keeps a revision of before.',
			'kind'        => 'change',
			'input'       => array(
				'links' => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 200,
					'items'    => array(
						'type'                 => 'object',
						'required'             => array( 'id' ),
						'additionalProperties' => false,
						'properties'           => array(
							'id' => array(
								'type'        => 'integer',
								'description' => 'ID from list-links.',
							),
							'to' => array(
								'type'        => 'string',
								'description' => 'Address of a page of this site, when leads_to was empty.',
							),
						),
					),
				),
			),
			'required'    => array( 'links' ),
			'returns'     => 'done (how many links), refused (id and why), left (not tried, for lack of time: repeat it for them), and undo.',
			'run'         => __NAMESPACE__ . '\\act_repair',
		),
		'list-other-plugins' => array(
			'label'       => __( 'Redirects of other plugins', 'openplug-forward' ),
			'description' => 'Says whether another plugin, used now or before, left redirects that can be brought here, and what would happen to each.',
			'returns'     => 'plugins: id, name, active, new (redirects to add), other (addresses that have another redirect here), same (already here), wrong (from and why, those that can not be brought in).',
			'run'         => static function () {
				$plugins = array();
				foreach ( others_here() as $id => $other ) {
					$look  = look_at( $id );
					$count = array_count_values( $look ? array_column( $look['rows'], 'state' ) : array() ) + array_fill_keys( array( 'new', 'other', 'same' ), 0 );
					$wrong = array();
					foreach ( $look ? wp_list_filter( $look['rows'], array( 'state' => 'wrong' ) ) : array() as $row ) {
						$wrong[] = array(
							'from' => $row['source'],
							'why'  => $row['wrong'],
						);
					}
					$plugins[] = array(
						'id'     => $id,
						'name'   => $other['name'],
						'active' => $other['active'],
						'new'    => $count['new'],
						'other'  => $count['other'],
						'same'   => $count['same'],
						'wrong'  => array_slice( $wrong, 0, 100 ),
					);
				}
				return array( 'plugins' => $plugins );
			},
		),
		'bring-redirects'  => array(
			'label'       => __( 'Bring in the redirects of another plugin', 'openplug-forward' ),
			'told'        => __( 'Redirects of another plugin copied', 'openplug-forward' ),
			'description' => 'Copies here the redirects of a plugin given by list-other-plugins. Those of the other plugin stay where they are.',
			'kind'        => 'change',
			'input'       => array(
				'plugin'  => array(
					'type' => 'string',
					'enum' => array_keys( others() ),
				),
				'replace' => array(
					'type'        => 'boolean',
					'description' => 'true: for the addresses that have a redirect here too, the one of the other plugin wins.',
				),
			),
			'required'    => array( 'plugin' ),
			'returns'     => 'added, replaced, turned_off (those that go in circles), not_saved, notes, and undo.',
			'run'         => static function ( $input ) {
				$look = look_at( $input['plugin'] );
				if ( ! $look ) {
					return new \WP_Error( 'openplug_not_found', 'This plugin left no redirects on this site. Nothing has changed.', array( 'status' => 404 ) );
				}
				list( $done, $ids, $circles, $fails ) = bring( $look['rows'], ! empty( $input['replace'] ) );
				settings()->update( array( '_brought' => array_values( array_unique( array_merge( (array) settings()->get( '_brought' ), array( $input['plugin'] ) ) ) ) ) );
				return array(
					'added'      => count( $done['added'] ),
					'replaced'   => count( $done['set'] ),
					'turned_off' => array_values( $circles ),
					'not_saved'  => $fails,
					'notes'      => $ids && others_here()[ $input['plugin'] ]['active'] ? array( 'The other plugin is still active and answers too. When all is well here, the person can turn it off.' ) : array(),
					'undo'       => $ids ? way_back( array( $done ) ) : null,
				);
			},
		),
		'put-back'         => array(
			'label'       => __( 'Put back what there was', 'openplug-forward' ),
			'description' => '',
			'kind'        => 'change',
			'inner'       => true,
			'run'         => static function ( $input ) {
				$again = forward_again( $input['done'] );
				$back  = take_all_back( $input['done'] );
				if ( $again ) {
					History::way( 'openplug-forward/put-back', array( 'done' => $again ) );
				}
				return array(
					'done' => true,
					'stay' => $back['stay'],
				);
			},
		),
		'undo-last'        => array(
			'label'       => __( 'Take back the last thing done', 'openplug-forward' ),
			'told'        => __( 'Last change of the redirects taken back', 'openplug-forward' ),
			'description' => 'Takes back what an action did, with the key it gave in "undo". Only the last thing done by the same person, within a day.',
			'kind'        => 'change',
			'input'       => array( 'key' => array( 'type' => 'string' ) ),
			'required'    => array( 'key' ),
			'returns'     => 'done, and stay (pages where links could not go back, because somebody changed them since).',
			'run'         => static function ( $input ) {
				$back = take_back_last( $input['key'] );
				return $back ? array(
					'done' => true,
					'stay' => $back['stay'],
				) : new \WP_Error( 'openplug_too_late', 'This was already undone, or something else was done after it. Nothing has changed: use list-redirects and change-redirects.', array( 'status' => 409 ) );
			},
		),
	);
}

/**
 * How to take back what was just done, for the answers.
 *
 * @param array $done What was done: see put_back().
 * @return array
 */
function way_back( array $done ) {
	return array(
		'action' => 'openplug-forward/undo-last',
		'input'  => array( 'key' => keep_undo( $done ) ),
	);
}

/**
 * An error of ours as it goes out.
 *
 * @param \WP_Error $error Error.
 * @return \WP_Error
 */
function as_refusal( $error ) {
	return new \WP_Error( 'openplug_refused', wp_strip_all_tags( $error->get_error_message() ) . ' Nothing has changed.', array( 'status' => 400 ) );
}

/**
 * A page, for the answers.
 *
 * @param array $page See page_of().
 * @return array
 */
function outward_page( array $page ) {
	return array(
		'address' => $page['path'],
		'name'    => $page['name'],
	);
}

/**
 * Action: redirects.
 *
 * @param array $input Input.
 * @return array
 */
function act_list_rules( array $input ) {
	global $wpdb;
	$size   = isset( $input['size'] ) ? $input['size'] : 50;
	$page   = isset( $input['page'] ) ? $input['page'] : 1;
	$broken = broken();
	$where  = '1=1';
	if ( isset( $input['search'] ) && '' !== trim( $input['search'] ) ) {
		$like  = '%' . $wpdb->esc_like( trim( $input['search'] ) ) . '%';
		$where = $wpdb->prepare( '(source LIKE %s OR target LIKE %s)', $like, $like );
	}
	if ( isset( $input['show'] ) && 'broken' === $input['show'] ) {
		$where .= ' AND id IN (' . implode( ',', array_merge( array( 0 ), array_map( 'intval', array_keys( $broken ) ) ) ) . ')';
	}
	// phpcs:disable WordPress.DB -- Prepared above.
	$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . table( 'rules' ) . " WHERE $where" );
	$rows  = $wpdb->get_results( 'SELECT * FROM ' . table( 'rules' ) . " WHERE $where ORDER BY id DESC " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $size, ( $page - 1 ) * $size ) );
	// phpcs:enable
	$list = array();
	foreach ( $rows as $row ) {
		$problem = '';
		if ( isset( $broken[ $row->id ] ) ) {
			$problem = empty( $broken[ $row->id ]->circle ) ? 'It leads where visitors find nothing.' : 'It goes in circles.';
		}
		$list[] = array(
			'id'             => (int) $row->id,
			'from'           => $row->source,
			'to'             => $row->target,
			'match'          => $row->kind,
			'code'           => (int) $row->code,
			'on'             => (bool) $row->enabled,
			'only_if_empty'  => (bool) $row->auto,
			'made_by_itself' => 1 === (int) $row->auto,
			'every_language' => (bool) $row->lang,
			'first_day'      => day_of( $row->starts ),
			'last_day'       => day_of( $row->ends, true ),
			'visits'         => (int) $row->hits,
			'last_visit'     => (string) $row->last_hit,
			'problem'        => $problem,
		);
	}
	return array(
		'total'     => $total,
		'page'      => $page,
		'more'      => $page * $size < $total,
		'redirects' => $list,
	);
}

/**
 * Action: what is at an address.
 *
 * @param array $input Input.
 * @return array
 */
function act_try( array $input ) {
	$address = path_of( with_base( trim( $input['address'] ) ) );
	$there   = is_here( $address ) && something_at( $address );
	$first   = is_here( $address ) ? next_stop( $address ) : null;
	$now     = $address;
	$finds   = $there ? 'page' : 'nothing';
	for ( $i = 0, $next = $first; $next && $i < 10; $i++ ) {
		if ( $next['rule']->code >= 400 ) {
			$finds = 'gone';
			break;
		}
		$finds = 'redirect';
		$now   = $next['target'];
		$next  = is_here( $now ) ? next_stop( $now ) : null;
	}
	return array(
		'address'   => $address,
		'finds'     => $finds,
		'redirect'  => $first ? array(
			'id'   => (int) $first['rule']->id,
			'code' => (int) $first['rule']->code,
		) : null,
		'ends_at'   => 'gone' === $finds ? '' : $now,
		'page_name' => 'gone' === $finds ? '' : name_at( $now ),
	);
}

/**
 * Action: saves redirects.
 *
 * @param array $input Input.
 * @return array
 */
function act_save( array $input ) {
	$done    = array();
	$saved   = array();
	$refused = array();
	foreach ( $input['redirects'] as $wanted ) {
		$result = save_wanted( $wanted, $done );
		if ( is_wp_error( $result ) ) {
			$refused[] = array(
				'from' => $wanted['from'],
				'why'  => wp_strip_all_tags( $result->get_error_message() ),
			);
		} else {
			$saved[] = $result;
		}
	}
	if ( $done ) {
		$done[0]['found'] = forget_solved();
	}
	return array(
		'done'    => count( $saved ),
		'saved'   => $saved,
		'refused' => $refused,
		'undo'    => $done ? way_back( $done ) : null,
	);
}

/**
 * Saves one redirect, as somebody would with the form.
 *
 * @param array $wanted Redirect.
 * @param array $done   What was done, for keep_undo().
 * @return array|\WP_Error id, from and to.
 */
function save_wanted( array $wanted, array &$done ) {
	$id  = isset( $wanted['id'] ) ? $wanted['id'] : 0;
	$old = $id ? rows_of( 'rules', array( $id ) ) : array();
	if ( $id && ! $old ) {
		return new \WP_Error( 'id', 'There is no redirect with this ID.' );
	}
	$old  = $old ? $old[0] : array();
	$kind = isset( $wanted['match'] ) ? $wanted['match'] : ( $old ? $old['kind'] : 'exact' );
	$code = isset( $wanted['code'] ) ? $wanted['code'] : (int) ( $old ? $old['code'] : settings()->get( 'code' ) );
	$from = 'regex' === $kind || ( $old && $old['source'] === $wanted['from'] ) ? $wanted['from'] : old_address( $wanted['from'] );
	$to   = $old ? $old['target'] : '';
	if ( isset( $wanted['to'] ) && $wanted['to'] !== $to ) {
		$to = address_of( $wanted['to'], '', '', 'regex' === $kind );
	}
	foreach ( array( $from, $to ) as $address ) {
		if ( is_wp_error( $address ) ) {
			return $address;
		}
	}
	if ( 'exact' === $kind && '' !== $to && '/' === $to[0] && in_array( $code, array( 301, 308 ), true ) ) {
		$to = last_stop( $to, $from ); // Straight there, without a stop in between.
	}
	$rule = array(
		'source'  => $from,
		'target'  => $code >= 400 ? '' : $to,
		'kind'    => $kind,
		'code'    => $code,
		'enabled' => isset( $wanted['on'] ) ? $wanted['on'] : ( ! $old || $old['enabled'] ),
		'auto'    => isset( $wanted['only_if_empty'] ) ? ( $wanted['only_if_empty'] ? 2 : 0 ) : ( $old ? (int) $old['auto'] : 0 ),
	);
	if ( isset( $wanted['every_language'] ) ) {
		$rule['lang'] = $wanted['every_language'];
	}
	if ( isset( $wanted['first_day'] ) || isset( $wanted['last_day'] ) ) {
		$rule['starts'] = $old ? $old['starts'] : null;
		$rule['ends']   = $old ? $old['ends'] : null;
		foreach ( array(
			'first_day' => 'starts',
			'last_day'  => 'ends',
		) as $name => $column ) {
			if ( isset( $wanted[ $name ] ) ) {
				$rule[ $column ] = moment_of( $wanted[ $name ], 'ends' === $column );
				if ( ! $rule[ $column ] && '' !== trim( $wanted[ $name ] ) ) {
					return new \WP_Error( 'ends', __( 'This is not a day of the calendar. Write it as year, month and day, such as 2027-12-24.', 'openplug-forward' ) );
				}
			}
		}
		if ( 'over' === days_of( $rule ) ) {
			return new \WP_Error( 'ends', __( 'The last day has passed already: the redirect would never work. Choose another one.', 'openplug-forward' ) );
		}
	}
	$saved  = 0;
	$before = null;
	$result = save_rule( $rule, $id, $saved, $before );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$done[] = array(
		'rule'   => $saved,
		'before' => $before,
	);
	$row    = rows_of( 'rules', array( $saved ) )[0];
	return array(
		'id'   => $saved,
		'from' => $row['source'],
		'to'   => $row['target'],
	);
}

/**
 * Action: addresses not found.
 *
 * @param array $input Input.
 * @return array
 */
function act_missing( array $input ) {
	global $wpdb;
	$show  = isset( $input['show'] ) ? $input['show'] : 'worth';
	$size  = isset( $input['size'] ) ? $input['size'] : 50;
	$page  = isset( $input['page'] ) ? $input['page'] : 1;
	$total = count_missing()[ $show ];
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . where( $show ) . ' ORDER BY people DESC, hits DESC, id LIMIT %d OFFSET %d', table( 'missing' ), $size, ( $page - 1 ) * $size ) ); // phpcs:ignore WordPress.DB
	$close = 'worth' === $show ? suggestions( array_column( $rows, 'url' ) ) : array();
	$list  = array();
	foreach ( $rows as $row ) {
		$found  = isset( $close[ $row->url ] ) ? $close[ $row->url ] : null;
		$list[] = array(
			'id'        => (int) $row->id,
			'address'   => $row->url,
			'people'    => (int) $row->people,
			'times'     => (int) $row->hits,
			'last'      => $row->last_hit,
			'from'      => $row->referrer,
			'suggested' => $found ? outward_page( $found['page'] ) : null,
			'sure'      => $found && $found['sure'],
		);
	}
	return array(
		'recording' => (bool) settings()->get( 'log_missing' ),
		'total'     => $total,
		'page'      => $page,
		'more'      => $page * $size < $total,
		'addresses' => $list,
	);
}

/**
 * Action: writes the new address in some links.
 *
 * @param array $input Input.
 * @return array
 */
function act_repair( array $input ) {
	global $wpdb;
	$wanted  = array_column( $input['links'], null, 'id' );
	$refused = array();
	$pages   = array();
	$rows    = array_column( rows_of( 'links', array_keys( $wanted ) ), null, 'id' );
	foreach ( $wanted as $id => $link ) {
		$row = isset( $rows[ $id ] ) ? $rows[ $id ] : null;
		$fix = $row ? fix_for( $row['address'] ) : null;
		$to  = isset( $link['to'] ) ? address_of( $link['to'] ) : ( $fix ? $fix['target'] : '' );
		$why = '';
		if ( ! $fix ) {
			$why = 'It is not in the list any more: read it again with list-links.';
		} elseif ( 'builder' === $row['place'] ) {
			$why = 'It is in a page builder: the person changes it there.';
		} elseif ( is_wp_error( $to ) || '' === $to ) {
			$why = is_wp_error( $to ) ? wp_strip_all_tags( $to->get_error_message() ) : 'Say where it leads, in "to".';
		} elseif ( ! is_seen_right( $row, $to ) ) {
			$why = 'moved' === $fix['state'] ? 'It must lead where the redirect does: ' . $fix['target'] : 'There is no page at the address in "to".';
		}
		if ( '' !== $why ) {
			$refused[] = array(
				'id'  => $id,
				'why' => $why,
			);
			continue;
		}
		$pages[ (int) $row['post_id'] ][ $id ] = array( $row['url'], $to );
	}
	$end  = microtime( true ) + 15;
	$done = array();
	$left = array();
	foreach ( $pages as $post => $links ) {
		if ( microtime( true ) > $end ) {
			$left = array_merge( $left, array_keys( $links ) );
			continue;
		}
		$result = repair_links( $post, array_column( $links, 1, 0 ) );
		if ( is_array( $result ) ) {
			$done[] = $result;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_map( 'intval', array_keys( $links ) ) ) . ')', table( 'links' ) ) ); // phpcs:ignore WordPress.DB
		} else {
			foreach ( array_keys( $links ) as $id ) {
				$refused[] = array(
					'id'  => $id,
					'why' => $result,
				);
			}
		}
	}
	return array(
		'done'    => (int) array_sum( array_column( $done, 'many' ) ),
		'refused' => $refused,
		'left'    => $left,
		'undo'    => $done ? way_back( array( array( 'links' => $done ) ) ) : null,
	);
}
