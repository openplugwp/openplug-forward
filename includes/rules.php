<?php
/**
 * Finds and runs the redirects.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\redirect', 1 );
add_action( 'template_redirect', __NAMESPACE__ . '\\redirect_missing', 1 );
add_action( 'pre_post_update', __NAMESPACE__ . '\\remember_address' );
add_action( 'post_updated', __NAMESPACE__ . '\\follow_slug', 10, 3 );

/**
 * Status codes a rule can use.
 *
 * @return array
 */
function codes() {
	return array(
		301 => __( 'Moved for good (301)', 'openplug-forward' ),
		302 => __( 'Moved for now (302)', 'openplug-forward' ),
		307 => __( 'Moved for now, forms too (307)', 'openplug-forward' ),
		308 => __( 'Moved for good, forms too (308)', 'openplug-forward' ),
		410 => __( 'Gone for good, no new page (410)', 'openplug-forward' ),
		451 => __( 'Removed for legal reasons (451)', 'openplug-forward' ),
	);
}

/**
 * Turns an address into the form stored in the rules: path and query, without the site.
 *
 * @param string $url Full address or path.
 * @return string
 */
function normalize( $url ) {
	$url  = trim( $url );
	$home = wp_parse_url( home_url() );
	$part = wp_parse_url( $url );
	if ( is_array( $part ) && isset( $part['host'], $home['host'] ) && strtolower( $part['host'] ) === strtolower( $home['host'] ) ) {
		$url = ( isset( $part['path'] ) ? $part['path'] : '/' ) . ( isset( $part['query'] ) ? '?' . $part['query'] : '' );
	}
	$url                 = strtok( $url, '#' );
	list( $path, $rest ) = array_pad( explode( '?', (string) $url, 2 ), 2, null );
	$plain               = rawurldecode( $path );
	$path                = '/' . trim( wp_check_invalid_utf8( $plain ) === $plain ? $plain : $path, '/' );
	return $path . ( null !== $rest && '' !== $rest ? '?' . $rest : '' );
}

/**
 * Whether two addresses are the same. Capitals don't count, accents do: the database ignores both.
 *
 * @param string $a Address.
 * @param string $b Address.
 * @return bool
 */
function same( $a, $b ) {
	return lower( $a ) === lower( $b );
}

/**
 * Small letters, also those with accents.
 *
 * @param string $text Text.
 * @return string
 */
function lower( $text ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
}

/**
 * Removes from a query what newsletters, social networks and ads add to links.
 *
 * @param string $query Query, without the question mark.
 * @return string
 */
function without_tracking( $query ) {
	$keep = array();
	foreach ( explode( '&', (string) $query ) as $part ) {
		if ( '' !== $part && ! preg_match( '~^(utm_|mc_|mtm_|pk_|hsa_|_hs|fbclid|gclid|gbraid|wbraid|dclid|msclkid|ttclid|twclid|yclid|igshid|srsltid|_ga|_gl)~i', $part ) ) {
			$keep[] = $part;
		}
	}
	return implode( '&', $keep );
}

/**
 * Finds the rule for an address and where it leads.
 *
 * Exact rules win, then the longest folder, then regular expressions in the order they were added.
 *
 * @param string      $request Path and query, as requested.
 * @param int         $auto    0 for the rules that win over the pages of the site, 1 for those that act only where there is nothing.
 * @param object|null $draft   Rule to try, in place of the saved one with the same ID.
 * @return array{rule:object,target:string}|null
 */
function find( $request, $auto = 0, $draft = null ) {
	global $wpdb;
	$table = table( 'rules' );
	$full  = normalize( $request );
	$path  = strtok( $full, '?' );
	$query = (string) substr( $full, strlen( $path ) + 1 );
	$clean = without_tracking( $query );
	$rules = array();
	$all   = rules_at_hand();

	if ( null !== $all ) {
		$rules['exact'] = array();
		foreach ( array_unique( array_map( __NAMESPACE__ . '\\lower', array( $full, $path . '?' . $clean, $path ) ) ) as $form ) {
			$rules['exact'] = array_merge( $rules['exact'], isset( $all['exact'][ $form ] ) ? $all['exact'][ $form ] : array() );
		}
		$rules['other'] = $all['other'];
	} else {
		// phpcs:disable WordPress.DB
		// Those that work only in some days win over the one that is always there.
		$days           = in_its_days();
		$rules['exact'] = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind = 'exact' AND enabled = 1 AND source IN (%s, %s, %s) AND $days ORDER BY starts IS NULL AND ends IS NULL, id", $table, $full, $path . '?' . $clean, $path ) );
		$rules['other'] = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind <> 'exact' AND enabled = 1 AND $days ORDER BY kind, LENGTH(source) DESC, starts IS NULL AND ends IS NULL, id", $table ) );
		// phpcs:enable
	}
	foreach ( $rules as $group => $list ) {
		$rules[ $group ] = array_filter(
			$list,
			static function ( $rule ) use ( $auto, $draft ) {
				return (int) ! empty( $rule->auto ) === $auto && ( ! $draft || (int) $draft->id !== (int) $rule->id );
			}
		);
	}
	if ( $draft && (int) ! empty( $draft->auto ) === $auto ) {
		array_unshift( $rules[ 'exact' === $draft->kind ? 'exact' : 'other' ], $draft );
	}

	foreach ( array_unique( array( $full, '' === $clean ? $path : $path . '?' . $clean, $path ) ) as $wanted ) {
		foreach ( $rules['exact'] as $rule ) {
			if ( ! same( $rule->source, $wanted ) || ( '/' === $rule->source && '' !== $clean ) ) {
				continue; // The home page with a query is something else: a search, a preview, a shop at work.
			}
			// A rule without a query passes the visitor's query on.
			$keeps = false === strpos( $rule->source, '?' ) && '' !== $query;
			return array(
				'rule'   => $rule,
				'target' => $keeps ? append_query( $rule->target, $query ) : $rule->target,
			);
		}
	}
	foreach ( $rules['other'] as $rule ) {
		$target = 'prefix' === $rule->kind ? match_folder( $rule, $path, '/' === substr( (string) strtok( $request, '?' ), -1 ) ) : match_expression( $rule, $full );
		$passes = 'prefix' === $rule->kind;
		if ( null === $target && 'prefix' !== $rule->kind && '' !== $query ) {
			$target = match_expression( $rule, $path ); // "Ends with" must not fail because a link was shared with something after it.
			$passes = true;
		}
		if ( null !== $target ) {
			return array(
				'rule'   => $rule,
				'target' => $passes && '' !== $query ? append_query( $target, $query ) : $target,
			);
		}
	}
	return null;
}

/**
 * Every rule that is on, read once for who looks at many addresses together.
 *
 * @param bool|null $keep True to read them, false to forget them.
 * @return array[]|null exact (by address in small letters) and other, or null when they are read one address at a time.
 */
function rules_at_hand( $keep = null ) {
	global $wpdb;
	static $all = null;
	if ( null !== $keep ) {
		$all = null;
	}
	if ( $keep ) {
		$all = array(
			'exact' => array(),
			'other' => array(),
		);
		// phpcs:ignore WordPress.DB
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE enabled = 1 AND ' . in_its_days() . ' ORDER BY kind, LENGTH(source) DESC, starts IS NULL AND ends IS NULL, id', table( 'rules' ) ) ) as $rule ) {
			if ( 'exact' === $rule->kind ) {
				$all['exact'][ lower( $rule->source ) ][] = $rule;
			} else {
				$all['other'][] = $rule;
			}
		}
	}
	return $all;
}

/**
 * Where a rule for a whole folder leads, or null when the address is not in it.
 *
 * @param object $rule  Rule.
 * @param string $path  Path asked for, normalized.
 * @param bool   $slash Whether it was asked for with a slash at the end.
 * @return string|null
 */
function match_folder( $rule, $path, $slash ) {
	$folder = explode( '/', trim( $rule->source, '/' ) );
	$parts  = explode( '/', trim( $path, '/' ) );
	if ( ! same( implode( '/', $folder ), implode( '/', array_slice( $parts, 0, count( $folder ) ) ) ) ) {
		return null;
	}
	$rest = encode( implode( '/', array_slice( $parts, count( $folder ) ) ) );
	if ( '' !== $rest && $slash ) {
		$rest .= '/'; // As in the request: WordPress would redirect once more to add it.
	}
	$target = str_replace( '*', $rest, $rule->target );
	return stays( $rule->target, $target ) ? $target : null;
}

/**
 * Where a rule with a regular expression leads, or null when the address doesn't match.
 *
 * @param object $rule    Rule.
 * @param string $address Address asked for, normalized.
 * @return string|null
 */
function match_expression( $rule, $address ) {
	if ( 1 !== preg_match( pattern( $rule->source ), $address, $found, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$target = preg_replace_callback(
		'~\\\\(\d{1,2})|\$(\d{1,2})|\$\{(\d{1,2})\}~',
		static function ( $group ) use ( $found ) {
			$number = (int) end( $group );
			return isset( $found[ $number ] ) ? encode( $found[ $number ][0] ) : '';
		},
		$rule->target
	);
	if ( ! stays( $rule->target, $target ) ) {
		return null;
	}
	if ( preg_match( '~^https?://~i', $rule->target ) ) {
		return $target;
	}
	// What the expression didn't cover stays where it was.
	$target = encode( substr( $address, 0, $found[0][1] ) ) . $target . encode( substr( $address, $found[0][1] + strlen( $found[0][0] ) ) );
	return '/' . ltrim( $target, '/' ); // Always a path: what the visitor asked for may start with https:// too.
}

/**
 * Whether the address made by a rule is on the site that the rule names.
 *
 * With a target such as https://example.com$1, who asks for .evil.test or @evil.test would
 * otherwise send people anywhere, with a link that starts with our address.
 *
 * @param string $rule   Target as written in the rule.
 * @param string $target Target with the parts of the request in place.
 * @return bool
 */
function stays( $rule, $target ) {
	$site = '~^https?://([^/?#\\\\]*)~i';
	if ( ! preg_match( $site, $rule, $written ) ) {
		return true; // A path on this site.
	}
	$parts = preg_split( '~\\\\\d{1,2}|\$\d{1,2}|\$\{\d{1,2}\}|\*~', $written[1] );
	if ( count( $parts ) > 1 && '' === end( $parts ) ) {
		array_pop( $parts ); // At the end it is the path.
	}
	$parts = array_map(
		static function ( $part ) {
			return preg_quote( $part, '~' );
		},
		$parts
	);
	return preg_match( $site, $target, $made ) && preg_match( '~^' . implode( '[a-z0-9.-]*', $parts ) . '$~i', $made[1] );
}

/**
 * Makes part of a request safe inside an address: spaces and the like were decoded by normalize().
 *
 * @param string $text Part of an address.
 * @return string
 */
function encode( $text ) {
	return preg_replace_callback(
		'~[\x00-\x20"#<>\\\\^`{|}\x7f]|%(?![0-9a-f]{2})~i',
		static function ( $found ) {
			return rawurlencode( $found[0] );
		},
		$text
	);
}

/**
 * Regular expression of a rule, with delimiters that nobody can type.
 *
 * @param string $source Expression written by the user.
 * @return string
 */
function pattern( $source ) {
	return "\x01" . $source . "\x01iu";
}

/**
 * Whether following the rules from an address never ends.
 *
 * @param string      $request Address asked for.
 * @param string      $target  Where the first rule leads.
 * @param object|null $draft   Rule to try before saving it.
 * @param bool        $all     Whether to follow also the rules that act only where there is nothing. A circle with
 *                             one of them is always stopped there: only then it is known that nothing is there.
 * @return bool
 */
function endless( $request, $target, $draft = null, $all = true ) {
	$seen = array( normalize( $request ) );
	for ( $i = 0; $i < 10; $i++ ) {
		if ( ! is_here( $target ) ) {
			return false;
		}
		$here = normalize( absolute( $target ) );
		if ( in_array( $here, $seen, true ) ) {
			return true;
		}
		$seen[] = $here;
		$next   = next_stop( $target, $draft, $all );
		if ( ! $next || $next['rule']->code >= 400 ) {
			return false;
		}
		$target = $next['target'];
	}
	return true;
}

/**
 * The rule that a visitor meets at an address of this site, as run() would choose it.
 *
 * @param string      $target Path or full address.
 * @param object|null $draft  Rule to try before saving it.
 * @param bool        $all    Whether to look also among the rules that act only where there is nothing.
 * @return array{rule:object,target:string}|null Null when the visitor stops there.
 */
function next_stop( $target, $draft = null, $all = true ) {
	$path = path_of( absolute( $target ) );
	$next = find( $path, 0, $draft );
	if ( ! $next && $all ) {
		$next = find( $path, 1, $draft );
		$next = $next ? $next : find_in_language( $path, $draft );
		$next = $next ? $next : find_in_structures( $path );
		$next = $next && something_at( $target ) ? null : $next; // Asked last: it is the slowest, and there is seldom a rule.
	}
	return $next && $next['rule']->code < 400 && normalize( absolute( $next['target'] ) ) === normalize( absolute( $target ) ) ? null : $next;
}

/**
 * Whether a rule leads back to where it starts.
 *
 * @param object $rule  Rule.
 * @param bool   $draft Whether it is not at work yet, or not like this.
 * @return bool
 */
function in_circles( $rule, $draft = false ) {
	if ( 'regex' === $rule->kind || $rule->code >= 400 ) {
		return false; // An expression has no address to start from: run() stops it.
	}
	$folder = 'prefix' === $rule->kind;
	return endless( $folder ? rtrim( $rule->source, '/' ) . '/x' : $rule->source, $folder ? str_replace( '*', 'x', $rule->target ) : $rule->target, $draft ? $rule : null );
}

/**
 * Adds a query to an address that may already have one, before any anchor.
 *
 * @param string $url   Address.
 * @param string $query Query, without the question mark.
 * @return string
 */
function append_query( $url, $query ) {
	list( $base, $anchor ) = array_pad( explode( '#', $url, 2 ), 2, null );
	return $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . $query . ( null === $anchor ? '' : '#' . $anchor );
}

/**
 * Full address of a target written as a path.
 *
 * @param string $target Path or address.
 * @return string
 */
function absolute( $target ) {
	if ( preg_match( '~^https?://~i', $target ) ) {
		return $target;
	}
	$home = wp_parse_url( home_url() );
	return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( $target, '/' );
}

/**
 * Follows the rules somebody wrote. They win over the pages of the site.
 */
function redirect() {
	run( 0 );
}

/**
 * Follows the rules that act only if nothing is there now, such as those added when an address
 * changed: a new page with the old address must be seen. Then those that work in every language, and
 * last the permalinks of before.
 */
function redirect_missing() {
	if ( is_404() && ! run( 1 ) && ! run( 1, 'language' ) ) {
		run( 1, 'form' );
	}
}

/**
 * Finds the rule for an address that starts with one of the languages of the site, such as /de/old:
 * the rule was written for /old, and says that it works in every language.
 *
 * @param string      $request Path and query, as requested.
 * @param object|null $draft   Rule to try, in place of the saved one with the same ID.
 * @return array{rule:object,target:string}|null
 */
function find_in_language( $request, $draft = null ) {
	list( $language, $rest ) = split_language( $request );
	if ( '' === $language || '/' === normalize( $rest ) ) {
		return null;
	}
	$base = base();
	$main = (string) array_key_first( tongues() );
	foreach ( array_unique( array( $base . $rest, $base . '/' . $main . $rest ) ) as $other ) {
		foreach ( array( 0, 1 ) as $auto ) {
			$found = find( $other, $auto, $draft );
			if ( $found && ! empty( $found['rule']->lang ) && 'regex' !== $found['rule']->kind ) {
				$found['target'] = (int) $found['rule']->code < 400 ? in_language( $found['target'], $language ) : '';
				return $found;
			}
		}
	}
	return null;
}

/**
 * Folder of the site on its domain, such as /shop, or empty. Not from home_url(): with several
 * languages it can hold one.
 *
 * @return string
 */
function base() {
	return rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
}

/**
 * An address as somebody wrote it, with the folder of the site in front when it is missing: on example.com/shop,
 * who writes /old-page means /shop/old-page. One with its domain is what it says.
 *
 * @param string $typed Path or full address.
 * @return string
 */
function with_base( $typed ) {
	$base = base();
	if ( '' === $base || '' === $typed || preg_match( '~^(?:https?:)?//|^www\.|^\$~i', $typed ) ) {
		return $typed;
	}
	$path = '/' . ltrim( $typed, '/' );
	return outside( $path ) ? $base . $path : $path;
}

/**
 * Whether an old address can never arrive here: on a site in a folder, WordPress sees only what is in it.
 *
 * @param string $source Old address, as in the rules.
 * @return bool
 */
function outside( $source ) {
	$base = base();
	return '' !== $base && ! preg_match( '~^(?:' . preg_quote( $base, '~' ) . '|' . preg_quote( rawurldecode( $base ), '~' ) . ')(?:[/?#*]|$)~i', $source );
}

/**
 * The old address that somebody wrote or pasted, as it goes in a rule. Any domain is fine, the site may have had
 * another one: what counts is the part after it.
 *
 * @param string $typed Path or full address.
 * @return string|\WP_Error
 */
function old_address( $typed ) {
	$typed  = trim( $typed );
	$domain = '~^(?:(?:https?:)?//|(?![^/]+\.(?:html?|php\d?|aspx?|jsp|cgi)/)(?=[^/\s]+\.[a-z]{2,}/))([^/?#]*)~i';
	if ( ! preg_match( $domain, $typed, $found ) ) {
		return with_base( $typed );
	}
	$path = (string) substr( $typed, strlen( $found[0] ) );
	$path = '' === $path || '/' !== $path[0] ? '/' . $path : $path;
	$own  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( outside( $path ) && 0 === strcasecmp( (string) preg_replace( '~^www\.|:\d+$~i', '', $found[1] ), (string) preg_replace( '~^www\.~i', '', $own ) ) ) {
		return new \WP_Error(
			'source',
			sprintf(
				/* translators: 1: an address, 2: folder of the site, such as /shop/. */
				__( '%1$s is outside this site, which starts at %2$s: who opens it never gets here, so it cannot be redirected from here.', 'openplug-forward' ),
				esc_html( $typed ),
				esc_html( base() . '/' )
			)
		);
	}
	return with_base( $path );
}

/**
 * Languages that an address can start with: those of the site or, when the theme makes addresses such as /de/page
 * by itself and nobody else knows, those written in the settings.
 *
 * @return array Code => name, the main one first. Empty on a site with one language.
 */
function tongues() {
	$all = languages();
	if ( $all ) {
		return $all;
	}
	$codes = language_codes( (string) settings()->get( 'languages' ) );
	if ( ! $codes ) {
		return array();
	}
	$main = strtolower( substr( (string) get_option( 'WPLANG' ), 0, 2 ) );
	$main = '' === $main ? 'en' : $main;
	return array( $main => $main ) + array_combine( $codes, $codes );
}

/**
 * Codes of languages in a text such as "de, it" or "/de/".
 *
 * @param string $text Text.
 * @return string[]
 */
function language_codes( $text ) {
	$codes = preg_split( '~[\s,;/]+~', strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_unique( preg_grep( '~^[a-z]{2,3}(?:[-_][a-z0-9]{2,8})*$~', $codes ) ) );
}

/**
 * Language of the page being asked for, when the theme takes it off the address before WordPress reads it: then only
 * the address of the home page still says it.
 *
 * @return string Code, or empty.
 */
function hidden_language() {
	if ( languages() || ! tongues() ) {
		return '';
	}
	return split_language( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) )[0];
}

/**
 * An address of this site with a language in front, where the theme does the same with every page.
 *
 * @param string $target   Path or full address.
 * @param string $language Code of the language.
 * @return string
 */
function with_language( $target, $language ) {
	$path = path_of( absolute( $target ) );
	$base = base();
	if ( '' === $language || (string) array_key_first( tongues() ) === $language || ! is_here( $target ) || ( '' !== $base && 0 !== strpos( $path, $base . '/' ) ) ) {
		return $target;
	}
	if ( '' !== split_language( $path )[0] || preg_match( '~/wp-(?:content|includes|admin)/|\.\w{2,5}(?:[?#]|$)~', $path ) ) {
		return $target; // It has one, or it is a file.
	}
	return $base . '/' . $language . substr( $path, strlen( $base ) );
}

/**
 * Takes the language off the start of an address.
 *
 * @param string $request Path and query.
 * @return array{0:string,1:string} Code of the language, or empty, and what follows it.
 */
function split_language( $request ) {
	$languages = tongues();
	$base      = base();
	if ( ! $languages || ( '' !== $base && 0 !== strpos( $request, $base . '/' ) ) ) {
		return array( '', $request );
	}
	$rest = substr( $request, strlen( $base ) );
	if ( preg_match( '~^/([a-z]{2,3}(?:[-_][a-z0-9]{2,8})*)(?=[/?]|$)(.*)$~is', $rest, $parts ) ) {
		foreach ( array_keys( $languages ) as $language ) {
			if ( 0 === strcasecmp( (string) $language, $parts[1] ) ) {
				return array( (string) $language, '' === $parts[2] || '/' !== $parts[2][0] ? '/' . $parts[2] : $parts[2] );
			}
		}
	}
	return array( '', $request );
}

/**
 * The same page in another language, when it is there. Otherwise the page as it is, which exists.
 *
 * @param string $target   Where a rule leads.
 * @param string $language Code of the language.
 * @return string
 */
function in_language( $target, $language ) {
	if ( ! languages() ) {
		return with_language( $target, $language );
	}
	$id = post_at( $target );
	if ( ! $id ) {
		return $target;
	}
	$others = translations_of( $id );
	if ( empty( $others[ $language ] ) || $others[ $language ] === $id || 'publish' !== get_post_status( $others[ $language ] ) ) {
		return $target;
	}
	$page = path_of( (string) get_permalink( $others[ $language ] ) );
	$more = (string) substr( $target, strcspn( $target, '?#' ) );
	if ( false !== strpos( $page, '?' ) && '' !== $more && '?' === $more[0] ) {
		$more = '&' . substr( $more, 1 );
	}
	return $page . $more;
}

/**
 * The published post or page at an address of this site.
 *
 * @param string $target Path or full address.
 * @return int Its ID, 0 when there is none or we can't tell.
 */
function post_at( $target ) {
	$address = absolute( $target );
	if ( '' === $target || false !== strpos( $target, '*' ) || ! is_here( $address ) ) {
		return 0;
	}
	if ( normalize( strtok( $target, '?#' ) ) !== normalize( base() . '/' ) ) {
		$address = strtok( $address, '?#' ); // What follows the path belongs to the visitor, not to the page.
	}
	$id = url_to_postid( $address );
	return $id && 'publish' === get_post_status( $id ) ? $id : 0;
}

/**
 * Whether visitors find something at an address of this site: a page, a category, a list. Asks WordPress as
 * a visit would, without making one.
 *
 * @param string $target Path or full address.
 * @return bool False also when we can't tell, as for the addresses that other plugins answer by themselves.
 */
function something_at( $target ) {
	global $wp, $wp_rewrite;
	if ( ! is_here( $target ) || false !== strpos( $target, '*' ) ) {
		return false;
	}
	$address = path_of( absolute( (string) strtok( $target, '#' ) ) );
	$query   = array();
	wp_parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $query );
	$known = array_flip( array_diff( $wp->public_query_vars, array( 'lang' ) ) );
	$query = array_intersect_key( $query, $known );
	$path  = (string) strtok( $address, '?' );
	$home  = '/' === normalize( split_language( $path )[1] ) || normalize( $path ) === normalize( base() . '/' );
	if ( post_at( $target ) || ( $home && ( ! $query || isset( $query['s'] ) ) ) ) {
		return true;
	}
	if ( ! $home ) {
		$query = array_intersect_key( query_at( $path ), $known );
	}
	unset( $query['feed'] ); // The feed of something is there with it.
	if ( ! $query ) {
		return false;
	}
	$look = new \WP_Query(
		$query + array(
			'post_status'         => 'publish',
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		)
	);
	if ( $look->is_home() ) {
		return ! empty( $look->posts ) && ! array_diff_key( $query, array( 'paged' => 1 ) ); // Nothing else was understood.
	}
	// An empty category is a page too, unless its second page is asked for.
	return $look->posts || ( ! $look->is_paged() && ( $look->is_category() || $look->is_tag() || $look->is_tax() || $look->is_post_type_archive() || $look->is_author() ) && $look->get_queried_object() );
}

/**
 * What WordPress reads in a path, such as category_name for /category/wines/.
 *
 * @param string $path Path, with the folder of the site.
 * @return array Query variables, empty when no rule of WordPress matches.
 */
function query_at( $path ) {
	global $wp_rewrite;
	$path = rawurldecode( $path );
	$base = base();
	$path = trim( '' !== $base && 0 === stripos( $path, $base . '/' ) ? substr( $path, strlen( $base ) ) : $path, '/' );
	$path = 0 === strpos( $path, $wp_rewrite->index . '/' ) ? substr( $path, strlen( $wp_rewrite->index ) + 1 ) : $path;
	foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $match => $asks ) {
		if ( ! preg_match( "#^$match#", $path, $parts ) ) {
			continue;
		}
		if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[(\d+)\]/', $asks, $place ) && ! get_page_by_path( $parts[ $place[1] ] ) ) {
			continue; // As WordPress does: it is not a page, the next rule may know it.
		}
		$found = array();
		wp_parse_str( \WP_MatchesMapRegex::apply( (string) preg_replace( '~^.+\?~', '', $asks ), $parts ), $found );
		return array_filter( $found, 'strlen' );
	}
	return array();
}

/**
 * Whether an address is on this site.
 *
 * @param string $target Path or full address.
 * @return bool
 */
function is_here( $target ) {
	return strtolower( (string) wp_parse_url( absolute( $target ), PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/**
 * Path of a full address of this site, as it is written in a rule. An address elsewhere stays whole.
 *
 * @param string $url Full address.
 * @return string
 */
function path_of( $url ) {
	return is_here( $url ) ? '/' . ltrim( (string) preg_replace( '~^https?://[^/?#]*~i', '', $url ), '/' ) : $url;
}

/**
 * Whether an address must work whatever the rules say, so that a wrong one never locks people out.
 *
 * @param string $request Path and query.
 * @return bool
 */
function is_protected( $request ) {
	$path = (string) strtok( $request, '?' );
	return preg_match( '~/(wp-login\.php|xmlrpc\.php|wp-cron\.php|' . preg_quote( rest_get_url_prefix(), '~' ) . ')(/|$)~', $path )
		|| false !== strpos( $request, 'rest_route=' )
		|| strtok( normalize( $request ), '?' ) === strtok( normalize( wp_login_url() ), '?' );
}

/**
 * Redirects the current request, when a rule asks for it.
 *
 * @param int    $auto Which rules, see find().
 * @param string $way  language to look for the address without the language it starts with, form for the permalinks of before.
 * @return bool Whether a rule was followed. After a redirect it does not come back.
 */
function run( $auto, $way = '' ) {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || empty( $_SERVER['REQUEST_URI'] ) || ! get_option( 'openplug_forward_db' ) ) {
		return false;
	}
	$request = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	if ( is_protected( $request ) ) {
		return false;
	}
	$found = 'language' === $way ? find_in_language( $request ) : ( 'form' === $way ? find_in_structures( $request ) : find( $request, $auto ) );
	if ( ! $found ) {
		return false;
	}

	global $wpdb;
	$rule   = $found['rule'];
	$code   = (int) $rule->code;
	if ( '' === $way && $code < 400 && ! empty( $rule->lang ) ) {
		$hidden          = hidden_language();
		$found['target'] = '' === $hidden ? $found['target'] : with_language( $found['target'], $hidden );
	}
	$target = $code < 400 ? absolute( $found['target'] ) : '';

	/**
	 * Filters where a request goes. Return an empty value to ignore the rule.
	 *
	 * @param string $target Full address.
	 * @param object $rule   Rule.
	 */
	$target = apply_filters( 'openplug_forward_target', $target, $rule );
	if ( $code < 400 && ( ! $target || normalize( $target ) === normalize( $request ) ) ) {
		return false; // The rule leads to the page being asked for.
	}
	if ( $code < 400 && endless( $request, $target, null, 1 === $auto ) ) {
		return false; // Better the page, or a "not found", than an error of the browser.
	}

	if ( $rule->id && ! is_trial() ) {
		// phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', table( 'rules' ), current_time( 'mysql', true ), $rule->id ) );
	}

	if ( $code >= 400 && is_404() ) {
		// Nothing is there: the theme shows its own page, with menu and search, and the right answer goes with it.
		status_header( $code );
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		remove_action( 'template_redirect', 'redirect_canonical' ); // It would guess another page.
		remove_action( 'template_redirect', __NAMESPACE__ . '\\log_missing', 99 );
		return true;
	}
	if ( $code >= 400 ) {
		wp_die(
			410 === $code ? esc_html__( 'This page has been removed.', 'openplug-forward' ) : esc_html__( 'This page is not available for legal reasons.', 'openplug-forward' ),
			'',
			array(
				'response'  => (int) $code,
				'link_url'  => esc_url( home_url( '/' ) ),
				'link_text' => esc_html__( 'Go to the home page', 'openplug-forward' ),
			)
		);
	}
	if ( in_array( $code, array( 302, 307 ), true ) ) {
		nocache_headers();
	} else {
		header( 'Cache-Control: max-age=3600' ); // Without it browsers remember for good, mistakes too.
	}
	wp_redirect( $target, $code, 'OPForward' ); // phpcs:ignore WordPress.Security.SafeRedirect -- Administrators may point to other sites.
	exit;
}

/**
 * Whether the dashboard is trying a redirect: it is not a visit.
 *
 * @return bool
 */
function is_trial() {
	return isset( $_SERVER['HTTP_X_OPENPLUG_TRIAL'] );
}

/**
 * Checks a rule and puts it in the form it has in the database.
 *
 * "auto" says when it acts: 0 always, also over a page of the site; 1 and 2 only where there is nothing.
 * Those with 1 were added when an address changed, those with 2 were chosen by somebody.
 *
 * @param array $rule source, target, code, kind, enabled, auto, lang, starts, ends (see dates.php). Without enabled,
 *                    lang or the days, they are not in the answer.
 * @return array|\WP_Error Values by column.
 */
function clean_rule( array $rule ) {
	$rule   = array_merge( array( 'auto' => 0 ), $rule );
	$kind   = isset( $rule['kind'] ) && in_array( $rule['kind'], array( 'exact', 'prefix', 'regex' ), true ) ? $rule['kind'] : 'exact';
	$code   = isset( $rule['code'], codes()[ (int) $rule['code'] ] ) ? (int) $rule['code'] : 301;
	$source = trim( (string) $rule['source'] );
	$target = trim( (string) $rule['target'] );

	if ( '' === $source ) {
		return new \WP_Error( 'source', __( 'Write the old address.', 'openplug-forward' ) );
	}
	if ( 'regex' === $kind ) {
		if ( false === @preg_match( pattern( $source ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- That is how an expression is checked.
			return new \WP_Error( 'source', __( 'This regular expression has a mistake.', 'openplug-forward' ) );
		}
	} else {
		$source = preg_replace( '~^(https?:)?//[^/?#]*~i', '', rtrim( $source, '*' ) ); // Only the part after the domain counts.
		$source = normalize( 'prefix' === $kind ? (string) strtok( $source, '?' ) : $source );
		if ( 'prefix' === $kind && '/' === $source ) {
			return new \WP_Error( 'source', __( 'This rule would redirect the whole site.', 'openplug-forward' ) );
		}
	}
	if ( $code >= 400 ) {
		$target = '';
	} elseif ( '' === $target ) {
		return new \WP_Error( 'target', __( 'Write the new address.', 'openplug-forward' ) );
	} elseif ( 0 === strpos( $target, '//' ) ) {
		$target = 'https:' . $target;
	} elseif ( 0 === stripos( $target, 'www.' ) ) {
		$target = 'https://' . $target;
	} elseif ( ! preg_match( '~^(https?://|/|\$)~i', $target ) ) {
		$target = '/' . $target;
	}
	if ( 'regex' !== $kind && $code < 400 && normalize( $target ) === $source ) {
		return new \WP_Error( 'target', __( 'Old and new address are the same.', 'openplug-forward' ) );
	}

	$data = array(
		'source' => $source,
		'kind'   => $kind,
		'target' => 'regex' === $kind ? preg_replace( '~[\x00-\x20\x7f"<>]~', '', $target ) : esc_url_raw( $target ),
		'code'   => $code,
		'auto'   => min( 2, max( 0, (int) $rule['auto'] ) ),
	);
	if ( isset( $rule['enabled'] ) ) {
		$data['enabled'] = (int) (bool) $rule['enabled'];
	}
	if ( isset( $rule['lang'] ) ) {
		$data['lang'] = (int) ( $rule['lang'] && 'regex' !== $kind );
	}
	if ( array_key_exists( 'starts', $rule ) || array_key_exists( 'ends', $rule ) ) {
		$data['starts'] = empty( $rule['starts'] ) ? null : (string) $rule['starts'];
		$data['ends']   = empty( $rule['ends'] ) ? null : (string) $rule['ends'];
		if ( $data['starts'] && $data['ends'] && $data['ends'] <= $data['starts'] ) {
			return new \WP_Error( 'ends', __( 'The last day comes before the first one.', 'openplug-forward' ) );
		}
		if ( is_timed( $data ) ) {
			$data['auto'] = 0; // Those days it comes before the page that is there.
			$data['code'] = 301 === $code ? 302 : ( 308 === $code ? 307 : $code ); // "Moved for good" would not be true.
		}
	}
	if ( strlen( $source ) > 2000 || strlen( $data['target'] ) > 2000 ) {
		return new \WP_Error( 'source', __( 'This address is too long.', 'openplug-forward' ) );
	}
	return $data;
}

/**
 * Saves a rule. A new one replaces the one with the same source, unless it works only in some days: then the other
 * stays under it, and is back when they are over.
 *
 * @param array $rule   See clean_rule(). Without enabled, lang or the days, they stay as they are.
 * @param int   $id     Rule to change, 0 for a new one.
 * @param int   $done   Gets the ID of the rule.
 * @param array $before Gets what the rule was, or the one it takes the place of. Null for a new one.
 * @return true|\WP_Error
 */
function save_rule( array $rule, $id = 0, &$done = 0, &$before = null ) {
	global $wpdb;
	$data = clean_rule( $rule );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$source = $data['source'];
	$kind   = $data['kind'];
	$code   = $data['code'];
	$old    = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table( 'rules' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB
	$dates  = array_key_exists( 'starts', $data ) ? $data : ( $old ? $old : array( 'starts' => null, 'ends' => null ) );
	$twin   = in_the_way( $source, $kind, $dates, $id );
	if ( $twin && (int) $twin->id !== $id && is_timed( $dates ) ) {
		/* translators: %s: days, such as From 1 December to 24 December. */
		return new \WP_Error( 'source', sprintf( __( 'This old address already has a redirect in some of these days (%s). Change that one, or choose other days.', 'openplug-forward' ), esc_html( days_text( $twin ) ) ) );
	}
	if ( ! $id && ! $twin && ! isset( $data['lang'] ) ) {
		$data['lang'] = (int) ( 'regex' !== $kind );
	}
	if ( $id && $twin && (int) $twin->id !== $id ) {
		return new \WP_Error( 'source', __( 'This old address already has another redirect. Change that one, or delete it.', 'openplug-forward' ) );
	}
	if ( ! $id && $twin ) {
		$id  = (int) $twin->id;
		$old = (array) $twin;
	}
	if ( 'regex' !== $kind && $code < 400 && 1 !== $data['auto'] ) {
		if ( in_circles( (object) array_merge( array( 'lang' => $old ? $old['lang'] : 0 ), $data, array( 'id' => $id ) ), true ) ) {
			return new \WP_Error( 'target', __( 'This redirect would go in circles: the new address leads back to the old one. Nothing was saved.', 'openplug-forward' ) );
		}
	}
	// phpcs:disable WordPress.DB
	$saved = $id ? $wpdb->update( table( 'rules' ), $data, array( 'id' => $id ) ) : $wpdb->insert( table( 'rules' ), $data );
	$done  = $id ? $id : (int) $wpdb->insert_id;
	// phpcs:enable
	if ( false === $saved ) {
		return new \WP_Error( 'db', __( 'The redirect could not be saved.', 'openplug-forward' ) );
	}
	$before = $old;
	plan_scan(); // The pages may have links to this old address.
	if ( ! $data['auto'] || ( $old && ! $old['auto'] ) ) { // The others act only where there is no page.
		changed();
	}
	return true;
}

/**
 * Where visitors really end when they are sent to an address: past the rules that act over the pages.
 *
 * @param string $target Path or address.
 * @param string $source Old address they come from. If they would end there, the address stays as it is: save_rule() says why.
 * @return string
 */
function last_stop( $target, $source = '' ) {
	$first = $target;
	for ( $i = 0; $i < 10 && is_here( $target ); $i++ ) {
		$next = find( path_of( absolute( $target ) ) );
		if ( ! $next || $next['rule']->code >= 400 || is_timed( $next['rule'] ) || normalize( absolute( $next['target'] ) ) === normalize( absolute( $target ) ) ) {
			break;
		}
		$target = $next['target'];
	}
	return '' !== $source && normalize( absolute( $target ) ) === normalize( $source ) ? $first : $target;
}

/**
 * Tells that the redirects somebody wrote are not those of before.
 */
function changed() {
	/** Fires after a redirect is added, changed, turned on or off, or deleted: page caches must forget their copies. */
	do_action( 'openplug_forward_changed' );
}

/**
 * The rule with this old address, if there is one. Those that work only in some days are others.
 *
 * @param string $source Old address, normalized, or regular expression.
 * @param string $kind   Kind of rule.
 * @return object|null
 */
function existing( $source, $kind ) {
	foreach ( all_with( $source, $kind ) as $rule ) {
		if ( ! is_timed( $rule ) ) {
			return $rule;
		}
	}
	return null;
}

/**
 * Every rule with an old address.
 *
 * @param string $source Old address, normalized, or regular expression.
 * @param string $kind   Kind of rule.
 * @return object[]
 */
function all_with( $source, $kind ) {
	global $wpdb;
	return array_filter(
		$wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source = %s AND kind = %s ORDER BY id', table( 'rules' ), $source, $kind ) ), // phpcs:ignore WordPress.DB
		static function ( $rule ) use ( $source, $kind ) {
			return 'regex' === $kind ? $rule->source === $source : same( $rule->source, $source );
		}
	);
}

/**
 * Notes the address of a published item before it changes.
 *
 * @param int  $id    Post ID.
 * @param bool $write Whether to store the current address.
 * @return string Address noted earlier.
 */
function remember_address( $id, $write = true ) {
	static $addresses = array();
	if ( false !== $write && 'publish' === get_post_status( $id ) ) {
		$addresses[ $id ] = get_permalink( $id );
	}
	return isset( $addresses[ $id ] ) ? $addresses[ $id ] : '';
}

/**
 * Adds a redirect when a published item gets a new address. What is under a page follows it.
 *
 * @param int      $id     Post ID.
 * @param \WP_Post $after  Post after the change.
 * @param \WP_Post $before Post before the change.
 */
function follow_slug( $id, $after, $before ) {
	if ( ! settings()->get( 'follow_slugs' ) || 'publish' !== $after->post_status || 'publish' !== $before->post_status || ! is_post_type_viewable( $after->post_type ) || ! get_option( 'openplug_forward_db' ) ) {
		return;
	}
	$old = remember_address( $id, false );
	$new = get_permalink( $id );
	if ( ! $old || $old === $new || normalize( $old ) === normalize( $new ) || false !== strpos( normalize( $old ), '?' ) ) {
		return;
	}
	$under = is_post_type_hierarchical( $after->post_type ) && get_children( array( 'post_parent' => $id, 'post_type' => $after->post_type, 'numberposts' => 1, 'fields' => 'ids' ) );
	address_moved( $old, $new, $under ? array( 'exact', 'prefix' ) : array( 'exact' ) );
}

/**
 * Something of the site has a new address: the redirects that led there follow, and who opens the old one arrives.
 *
 * @param string   $old   Old address.
 * @param string   $new   New address.
 * @param string[] $kinds exact for the address itself, prefix for it and everything under it.
 */
function address_moved( $old, $new, array $kinds ) {
	global $wpdb;
	$from = normalize( $old );
	$to   = (string) wp_parse_url( $new, PHP_URL_PATH );

	// phpcs:disable WordPress.DB
	foreach ( array( 'exact', 'prefix' ) as $kind ) {
		$rule = existing( normalize( $new ), $kind );
		if ( $rule && ( $rule->auto || normalize( rtrim( $rule->target, '*' ) ) === $from ) ) {
			$wpdb->delete( table( 'rules' ), array( 'id' => $rule->id ) ); // The page lives there now.
		}
	}
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET target = %s WHERE BINARY target IN (%s, %s, %s)', table( 'rules' ), $to, $from, trailingslashit( $from ), $old ) ); // No chains.
	$wpdb->update( table( 'rules' ), array( 'target' => trailingslashit( $to ) . '*' ), array( 'target' => trailingslashit( $from ) . '*', 'kind' => 'prefix' ) );
	// phpcs:enable
	foreach ( $kinds as $kind ) {
		$target   = 'prefix' === $kind ? trailingslashit( $to ) . '*' : $to;
		$old_rule = existing( $from, $kind );
		if ( ! $old_rule || $old_rule->auto ) { // What somebody wrote is not ours to change.
			save_rule(
				array(
					'source' => $from,
					'target' => $target,
					'kind'   => $kind,
					'code'   => (int) settings()->get( 'code' ),
					'auto'   => 1,
					'lang'   => 1,
				)
			);
		}
	}
}
