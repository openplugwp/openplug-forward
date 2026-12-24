<?php
/**
 * Reads the redirects that other plugins left in the database. It only reads: nothing of theirs changes.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

/** Redirects read from one place, at most: they are brought in all together, or not at all. */
const MOST_ROWS = 10000;

/**
 * The plugins whose redirects can be read.
 *
 * @return array[] By ID: name, its files (to know whether it is still active), and the functions that count and read.
 */
function others() {
	return array(
		'redirection' => array(
			'name'  => 'Redirection',
			'files' => array( 'redirection/redirection.php' ),
			'read'  => __NAMESPACE__ . '\\read_redirection',
			'count' => static function () {
				return count_table( 'redirection_items', array( 'url', 'action_data', 'match_type' ) );
			},
		),
		'rankmath'    => array(
			'name'  => 'Rank Math',
			'files' => array( 'seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php' ),
			'read'  => __NAMESPACE__ . '\\read_rankmath',
			'count' => static function () {
				return count_table( 'rank_math_redirections', array( 'sources', 'url_to', 'status' ), "status <> 'trashed'" );
			},
		),
		'yoast'       => array(
			'name'  => 'Yoast SEO Premium',
			'files' => array( 'wordpress-seo-premium/wp-seo-premium.php' ),
			'read'  => __NAMESPACE__ . '\\read_yoast',
			'count' => static function () {
				return count( array_filter( (array) get_option( 'wpseo-premium-redirects-base', array() ), 'is_array' ) );
			},
		),
		'aioseo'      => array(
			'name'  => 'All in One SEO',
			'files' => array( 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php', 'aioseo-redirects/aioseo-redirects.php' ),
			'read'  => __NAMESPACE__ . '\\read_aioseo',
			'count' => static function () {
				return count_table( 'aioseo_redirects', array( 'source_url', 'target_url', 'type' ) );
			},
		),
		'seopress'    => array(
			'name'  => 'SEOPress',
			'files' => array( 'wp-seopress-pro/seopress-pro.php' ),
			'read'  => __NAMESPACE__ . '\\read_seopress',
			'count' => static function () {
				return count_posts_with( 'seopress_404', '_seopress_redirections_type' );
			},
		),
		'srm'         => array(
			'name'  => 'Safe Redirect Manager',
			'files' => array( 'safe-redirect-manager/safe-redirect-manager.php' ),
			'read'  => __NAMESPACE__ . '\\read_srm',
			'count' => static function () {
				return count_posts_with( 'redirect_rule', '_redirect_rule_from' );
			},
		),
		'eps'         => array(
			'name'  => '301 Redirects',
			'files' => array( 'eps-301-redirects/eps-301-redirects.php' ),
			'read'  => __NAMESPACE__ . '\\read_eps',
			'count' => static function () {
				return count_table( 'redirects', array( 'url_from', 'url_to', 'status', 'type' ) );
			},
		),
		'simple'      => array(
			'name'  => 'Simple 301 Redirects',
			'files' => array( 'simple-301-redirects/wp-simple-301-redirects.php' ),
			'read'  => __NAMESPACE__ . '\\read_simple',
			'count' => static function () {
				return count( array_filter( (array) get_option( '301_redirects', array() ), 'is_string' ) );
			},
		),
		'quick'       => array(
			'name'  => 'Quick Page/Post Redirect',
			'files' => array( 'quick-pagepost-redirect-plugin/page_post_redirect_plugin.php' ),
			'read'  => __NAMESPACE__ . '\\read_quick',
			'count' => static function () {
				return count( array_filter( (array) get_option( 'quickppr_redirects', array() ), 'is_string' ) ) + count( pages_of_quick() );
			},
		),
	);
}

/**
 * Which of them left redirects on this site.
 *
 * @return array[] By ID: name, how many, and whether the plugin is still active.
 */
function others_here() {
	static $here = null;
	if ( null === $here ) {
		$here   = array();
		$active = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		foreach ( others() as $id => $other ) {
			$many = (int) call_user_func( $other['count'] );
			if ( $many ) {
				$here[ $id ] = array(
					'name'   => $other['name'],
					'many'   => $many,
					'active' => (bool) array_intersect( $other['files'], $active ),
				);
			}
		}
	}
	return $here;
}

/**
 * Rows of a table of another plugin. The names of the columns say that it is that one, and not another with the same name.
 *
 * @param string   $name    Table, without the prefix of the site.
 * @param string[] $columns Columns it must have.
 * @param string   $where   Condition, written here.
 * @return int
 */
function count_table( $name, array $columns, $where = '1=1' ) {
	global $wpdb;
	$table = $wpdb->prefix . $name;
	// phpcs:disable WordPress.DB
	if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) || array_diff( $columns, (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) ) ) ) {
		return 0;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $table ) );
	// phpcs:enable
}

/**
 * Posts of a type, registered or not, that have a field.
 *
 * @param string $type Type of post.
 * @param string $key  Field.
 * @return int
 */
function count_posts_with( $type, $key ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status IN ('publish', 'draft')", $key, $type ) );
}

/**
 * Every row of a table of another plugin.
 *
 * @param string $name  Table, without the prefix of the site.
 * @param string $where Condition, written here.
 * @return object[]
 */
function rows_from( $name, $where = '1=1' ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $where ORDER BY id LIMIT %d", $wpdb->prefix . $name, MOST_ROWS ) );
}

/**
 * Posts of a type with some of their fields.
 *
 * @param string   $type Type of post.
 * @param string[] $keys Fields.
 * @return array[] title, status, and the fields by name.
 */
function posts_with( $type, array $keys ) {
	global $wpdb;
	$list = array();
	// phpcs:disable WordPress.DB, WordPress.DB.PreparedSQLPlaceholders
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_status, m.meta_key, m.meta_value FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id = p.ID WHERE p.post_type = %s AND p.post_status IN ('publish', 'draft') AND m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') ORDER BY p.ID LIMIT %d', array_merge( array( $type ), $keys, array( MOST_ROWS * count( $keys ) ) ) ) ) as $row ) {
		if ( ! isset( $list[ $row->ID ] ) ) {
			$list[ $row->ID ] = array(
				'title'  => $row->post_title,
				'status' => $row->post_status,
			) + array_fill_keys( $keys, '' );
		}
		$list[ $row->ID ][ $row->meta_key ] = (string) $row->meta_value;
	}
	// phpcs:enable
	return array_values( $list );
}

/**
 * A redirect as it is brought in, or one that can't be.
 *
 * @param string $source  Old address.
 * @param string $target  New address.
 * @param mixed  $code    Status code.
 * @param string $kind    exact, regex, or star when * stands for anything.
 * @param bool   $enabled Whether it is on.
 * @param string $wrong   Why it can't be brought in, if it is known already.
 * @return array
 */
function other_rule( $source, $target, $code = 301, $kind = 'exact', $enabled = true, $wrong = '' ) {
	$code = (int) $code;
	$rule = array(
		'source'  => trim( (string) $source ),
		'target'  => trim( (string) $target ),
		'code'    => 303 === $code || 304 === $code ? 302 : $code,
		'kind'    => $kind,
		'enabled' => (bool) $enabled,
		'wrong'   => $wrong,
	);
	if ( '' === $wrong && $code && ! isset( codes()[ $rule['code'] ] ) ) {
		/* translators: %s: a number, such as 404. */
		$rule['wrong'] = sprintf( __( 'It answers %s, which is not a redirect.', 'openplug-forward' ), $code );
	}
	$rule['code'] = $code ? $rule['code'] : 301;
	if ( 'star' === $kind ) {
		$rule = with_star( $rule );
	} elseif ( 'regex' === $kind ) {
		$rule['source'] = (string) preg_replace( '~\\\\?/\$$~', '/?$', $rule['source'] ); // Here an address never ends with a slash.
	}
	return $rule;
}

/**
 * Turns an address with * into one of our kinds: a whole folder when it is at the end, or an expression.
 *
 * @param array $rule Redirect.
 * @return array
 */
function with_star( array $rule ) {
	$rule['kind'] = 'exact';
	if ( false === strpos( $rule['source'], '*' ) ) {
		return $rule;
	}
	if ( preg_match( '~^[^*]*/\*$~', $rule['source'] ) && '/*' !== $rule['source'] && substr_count( $rule['target'], '*' ) < 2 ) {
		$rule['kind']   = 'prefix';
		$rule['source'] = substr( $rule['source'], 0, -1 );
		return $rule;
	}
	$path  = old_address( $rule['source'] );
	$path  = is_wp_error( $path ) ? $rule['source'] : $path;
	$parts = array_map(
		static function ( $part ) {
			return preg_quote( $part, "\x01" );
		},
		explode( '*', $path )
	);
	$rule['kind']   = 'regex';
	$rule['source'] = '^' . rtrim( implode( '(.*)', $parts ), '/' ) . '$';
	$place          = 0;
	$rule['target'] = (string) preg_replace_callback(
		'~\*~',
		static function () use ( &$place ) {
			return '$' . ++$place;
		},
		$rule['target']
	);
	return $rule;
}

/**
 * Redirects of Redirection.
 *
 * @return array[] See other_rule().
 */
function read_redirection() {
	$list = array();
	foreach ( rows_from( 'redirection_items' ) as $row ) {
		$wrong = '';
		if ( 'url' !== $row->match_type ) {
			$wrong = __( 'It depends on who visits, such as the browser or whether they are logged in.', 'openplug-forward' );
		} elseif ( ! in_array( $row->action_type, array( 'url', 'error' ), true ) || is_serialized( $row->action_data ) ) {
			$wrong = __( 'It does something other than going to an address.', 'openplug-forward' );
		}
		$list[] = other_rule( $row->url, 'url' === $row->action_type ? $row->action_data : '', $row->action_code, $row->regex ? 'regex' : 'exact', 'enabled' === $row->status, $wrong );
	}
	return $list;
}

/**
 * Redirects of Rank Math. One can have many old addresses, each compared in its way.
 *
 * @return array[] See other_rule().
 */
function read_rankmath() {
	$list = array();
	foreach ( rows_from( 'rank_math_redirections', "status <> 'trashed'" ) as $row ) {
		$sources = is_serialized( $row->sources ) ? @unserialize( $row->sources, array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore WordPress.PHP -- Data of the site, without objects.
		foreach ( is_array( $sources ) ? $sources : array() as $source ) {
			if ( ! isset( $source['pattern'] ) || ! is_string( $source['pattern'] ) ) {
				continue;
			}
			$how   = isset( $source['comparison'] ) ? $source['comparison'] : 'exact';
			$from  = $source['pattern'];
			if ( ! preg_match( '~(?<!\\\\)(?:\\\\\\\\)*\\\\(?!\\\\)~', $from ) ) {
				$from = stripslashes( $from ); // Many were saved with each of these signs twice.
			}
			$plain = preg_quote( trim( $from, '/' ), "\x01" );
			$start = preg_quote( base() . '/', "\x01" );
			$forms = array(
				'contains' => '^.*' . preg_quote( $from, "\x01" ) . '.*$',
				'start'    => '^' . $start . $plain . '.*$',
				'end'      => '^.*' . $plain . '$',
				'regex'    => (string) preg_replace( '~^\^(?!/)~', '^' . $start, $from ), // Theirs starts after the first slash.
			);
			$list[] = other_rule( isset( $forms[ $how ] ) ? $forms[ $how ] : $from, $row->url_to, $row->header_code, isset( $forms[ $how ] ) ? 'regex' : 'exact', 'active' === $row->status );
		}
	}
	return $list;
}

/**
 * Redirects of Yoast SEO Premium.
 *
 * @return array[] See other_rule().
 */
function read_yoast() {
	$list = array();
	foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $row ) {
		if ( is_array( $row ) && isset( $row['origin'] ) ) {
			$target = isset( $row['url'] ) ? (string) $row['url'] : '';
			$code   = isset( $row['type'] ) ? (int) $row['type'] : 301;
			$list[] = other_rule( $row['origin'], '' === $target && $code < 400 ? '/' : $target, $code, isset( $row['format'] ) && 'regex' === $row['format'] ? 'regex' : 'exact' );
		}
	}
	return $list;
}

/**
 * Redirects of All in One SEO.
 *
 * @return array[] See other_rule().
 */
function read_aioseo() {
	$list = array();
	foreach ( rows_from( 'aioseo_redirects' ) as $row ) {
		$wrong  = ! empty( $row->custom_rules ) && ! in_array( $row->custom_rules, array( '[]', 'null' ), true ) ? __( 'It depends on who visits, such as the browser or whether they are logged in.', 'openplug-forward' ) : '';
		$list[] = other_rule( $row->source_url, $row->target_url, $row->type, empty( $row->regex ) ? 'exact' : 'regex', ! isset( $row->enabled ) || $row->enabled, $wrong );
	}
	return $list;
}

/**
 * Redirects of SEOPress.
 *
 * @return array[] See other_rule().
 */
function read_seopress() {
	$list = array();
	foreach ( posts_with( 'seopress_404', array( '_seopress_redirections_type', '_seopress_redirections_value', '_seopress_redirections_enabled', '_seopress_redirections_enabled_regex' ) ) as $row ) {
		$code = (int) $row['_seopress_redirections_type'];
		if ( '' !== $row['_seopress_redirections_value'] || $code >= 400 ) { // The others are only addresses not found.
			$list[] = other_rule( $row['title'], $row['_seopress_redirections_value'], $code, 'yes' === $row['_seopress_redirections_enabled_regex'] ? 'regex' : 'exact', 'publish' === $row['status'] && 'yes' === $row['_seopress_redirections_enabled'] );
		}
	}
	return $list;
}

/**
 * Redirects of Safe Redirect Manager.
 *
 * @return array[] See other_rule().
 */
function read_srm() {
	$list = array();
	foreach ( posts_with( 'redirect_rule', array( '_redirect_rule_from', '_redirect_rule_to', '_redirect_rule_status_code', '_redirect_rule_from_regex' ) ) as $row ) {
		$list[] = other_rule( $row['_redirect_rule_from'], $row['_redirect_rule_to'], '' === $row['_redirect_rule_status_code'] ? 302 : $row['_redirect_rule_status_code'], $row['_redirect_rule_from_regex'] ? 'regex' : 'star', 'publish' === $row['status'] );
	}
	return $list;
}

/**
 * Redirects of 301 Redirects. The new address can be the ID of a post.
 *
 * @return array[] See other_rule().
 */
function read_eps() {
	$list = array();
	foreach ( rows_from( 'redirects', "status <> '404'" ) as $row ) {
		$target = $row->url_to;
		if ( ctype_digit( (string) $target ) ) {
			$target = (string) get_permalink( (int) $target );
		}
		$list[] = other_rule( $row->url_from, $target, (int) $row->status, 'star', 'inactive' !== $row->status, '' === (string) $target ? __( 'The page it leads to is not there any more.', 'openplug-forward' ) : '' );
	}
	return $list;
}

/**
 * Redirects of Simple 301 Redirects.
 *
 * @return array[] See other_rule().
 */
function read_simple() {
	$list = array();
	$star = 'true' === (string) get_option( '301_redirects_wildcard' ) ? 'star' : 'exact';
	foreach ( array_filter( (array) get_option( '301_redirects', array() ), 'is_string' ) as $source => $target ) {
		$list[] = other_rule( $source, $target, 301, $star );
	}
	return $list;
}

/**
 * Pages that Quick Page/Post Redirect sends elsewhere: it is written in their custom fields.
 *
 * @return object[] Each with ID, url and type (a code, or meta for a page that waits some seconds).
 */
function pages_of_quick() {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, MAX( u.meta_value ) AS url, MAX( t.meta_value ) AS type FROM $wpdb->posts p JOIN $wpdb->postmeta a ON a.post_id = p.ID AND a.meta_key = '_pprredirect_active' AND a.meta_value = '1' JOIN $wpdb->postmeta u ON u.post_id = p.ID AND u.meta_key = '_pprredirect_url' AND u.meta_value <> '' LEFT JOIN $wpdb->postmeta t ON t.post_id = p.ID AND t.meta_key = '_pprredirect_type' WHERE p.post_status = 'publish' GROUP BY p.ID ORDER BY p.ID LIMIT %d", MOST_ROWS ) );
}

/**
 * Redirects of Quick Page/Post Redirect: those of its list, and those written in a page.
 *
 * @return array[] See other_rule().
 */
function read_quick() {
	$list = array();
	foreach ( pages_of_quick() as $page ) {
		$list[] = other_rule( path_of( (string) get_permalink( (int) $page->ID ) ), $page->url, (int) $page->type ? $page->type : 302 );
	}
	foreach ( array_filter( (array) get_option( 'quickppr_redirects', array() ), 'is_string' ) as $source => $target ) {
		$list[] = other_rule( $source, $target );
	}
	return $list;
}
