<?php
/**
 * The form of a redirect, and the field where a page is chosen by its name.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_forward_save', __NAMESPACE__ . '\\handle_save' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );

/**
 * Loads the script and the style of our pages.
 *
 * @param string $hook Current page.
 */
function enqueue( $hook ) {
	if ( ! settings()->is_here() && ! ( 'edit.php' === $hook && ( just_deleted() || get_transient( 'openplug_forward_told_' . get_current_user_id() ) ) ) ) {
		return;
	}
	wp_enqueue_style( 'openplug-forward', plugins_url( 'assets/forward.css', __DIR__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-forward', plugins_url( 'assets/forward.js', __DIR__ ), array(), VERSION, true );
	$words = array(
		'none'      => __( 'No published page with this name. You can also write an address: it starts with /.', 'openplug-forward' ),
		'nothing'   => __( 'Type the name of a page.', 'openplug-forward' ),
		'suggested' => __( 'Pages with a similar name', 'openplug-forward' ),
		/* translators: %s: number of pages. */
		'found'     => __( 'Pages found: %s', 'openplug-forward' ),
		'failed'    => __( 'The list of pages did not arrive. Try again, or write the address of the page.', 'openplug-forward' ),
		/* translators: 1: an address, 2: name of a page. */
		'arrives'   => __( 'Who opens %1$s arrives at %2$s.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'gone'      => __( 'Who opens %s reads that the page is gone.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'missing'   => __( 'There is no page at %s now: visitors would read “not found”.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'hides'     => __( 'There is a page at %s now. With this redirect, nobody sees it any more.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'hidesdays' => __( 'There is a page at %s now. In those days nobody sees it, then it is back.', 'openplug-forward' ),
		'old'       => __( 'the old address', 'openplug-forward' ),
		'trying'    => __( 'Trying it…', 'openplug-forward' ),
		'works'     => __( 'Tried now: it works.', 'openplug-forward' ),
		/* translators: %s: an address. */
		'elsewhere' => __( 'Tried now: visitors end at %s.', 'openplug-forward' ),
		'notyet'    => __( 'Tried now: visitors do not arrive there yet. If the site has a page cache, empty it. Then', 'openplug-forward' ),
		'lost'      => __( 'Tried now: the redirect works, but nothing is there where it leads. Change where it goes.', 'openplug-forward' ),
		'again'     => __( 'try again', 'openplug-forward' ),
		/* translators: 1: an address, 2: folder of the site, such as /shop/. */
		'outside'   => sprintf( __( '%1$s is outside this site, which starts at %2$s: who opens it never gets here.', 'openplug-forward' ), '%s', base() . '/' ),
	);
	wp_localize_script(
		'openplug-forward',
		'openplugForward',
		array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'openplug_forward_pages' ),
			'home'  => absolute( '/' ),
			'base'  => base(),
			'words' => $words,
		)
	);
}

/**
 * Prints the field where a page is chosen. Without JavaScript it takes a name or an address. With it, an address
 * is shown as the name of its page, and goes back as it was if nobody touches it.
 *
 * @param string $id   ID of the field.
 * @param array  $args name (of the field: the page chosen and the address it had are the same with _page and _was at
 *                     the end), value (address it starts with), mark (page already chosen), address (old address, to
 *                     suggest pages, or # and the ID of the field that has it), label (for screen readers, when there
 *                     is no other), help (ID of what describes the field), names (whether to show names), wrong
 *                     (whether what is in it must be corrected).
 */
function render_picker( $id, array $args = array() ) {
	$args += array(
		'name'    => 'target',
		'value'   => '',
		'mark'    => '',
		'address' => '',
		'label'   => '',
		'help'    => '',
		'names'   => true,
		'wrong'   => false,
	);
	$also  = static function ( $end ) use ( $args ) {
		return preg_match( '/^(.+)\[\w+\]$/', $args['name'], $parts ) ? $parts[1] . '[' . $end . ']' : $args['name'] . '_' . $end;
	};
	$page  = '' !== $args['mark'] ? page_of( $args['mark'] ) : null;
	$name  = $page ? $page['name'] : ( $args['names'] ? name_of_exactly( $args['value'] ) : '' );
	printf(
		'<span class="openplug-forward-picker" data-openplug-forward-picker data-address="%s" data-name="%s"><input type="text" class="regular-text" id="%s" name="%s" value="%s" placeholder="%s" autocomplete="off" spellcheck="false"%s%s%s><input type="hidden" name="%s" value="%s"><input type="hidden" name="%s" value="" autocomplete="off"></span>',
		esc_attr( $args['address'] ),
		esc_attr( $name ),
		esc_attr( $id ),
		esc_attr( $args['name'] ),
		esc_attr( $page ? $page['path'] : $args['value'] ),
		esc_attr__( 'Name of the page, or an address', 'openplug-forward' ),
		'' === $args['label'] ? '' : ' aria-label="' . esc_attr( $args['label'] ) . '"',
		'' === $args['help'] ? '' : ' aria-describedby="' . esc_attr( $args['help'] ) . '"',
		$args['wrong'] ? ' aria-invalid="true"' : '',
		esc_attr( $also( 'page' ) ),
		esc_attr( $page ? $args['mark'] : '' ),
		esc_attr( $also( 'was' ) )
	);
}

/**
 * Kinds of rule.
 *
 * @return array
 */
function kinds() {
	return array(
		'exact'  => __( 'This address', 'openplug-forward' ),
		'prefix' => __( 'Every address that starts with it', 'openplug-forward' ),
		'regex'  => __( 'Regular expression', 'openplug-forward' ),
	);
}

/**
 * Prints the form of a rule, on its own page.
 *
 * @param object $rule Rule to change, or what to start from.
 * @param int    $id   Its ID, 0 for a new one.
 * @param string $from missing when it comes from the list of addresses not found.
 */
function render_form( $rule, $id, $from = '' ) {
	echo '<p><a href="' . esc_url( settings()->url( 'missing' === $from ? 'missing' : 'rules' ) ) . '">' . ( 'missing' === $from ? esc_html__( 'Back to the addresses not found', 'openplug-forward' ) : esc_html__( 'Back to the redirects', 'openplug-forward' ) ) . '</a></p>';
	settings()->open_form( 'openplug_forward_save' );
	settings()->open_panel( $id ? __( 'Edit redirect', 'openplug-forward' ) : __( 'Add a redirect', 'openplug-forward' ), __( 'Who opens the old address goes to the page you choose.', 'openplug-forward' ) );
	echo '<input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="enabled" value="' . (int) $rule->enabled . '"><input type="hidden" name="from" value="' . esc_attr( $from ) . '"><table class="form-table" role="presentation">';
	if ( ! empty( $rule->auto ) || 'missing' === $from ) {
		$help = __( 'Nothing is there now. If you publish a page at this address one day, visitors will see it.', 'openplug-forward' );
	} else {
		$help = __( 'You can paste it whole. A page that exists at this address is no longer seen.', 'openplug-forward' );
	}
	printf( '<tr><th scope="row"><label for="openplug-source">%s</label></th><td><input type="text" required class="regular-text code" id="openplug-source" name="source" value="%s" placeholder="%s" spellcheck="false" aria-describedby="openplug-source-help"><p class="description" id="openplug-source-help">%s</p></td></tr>', esc_html__( 'Old address', 'openplug-forward' ), esc_attr( $rule->source ), esc_attr( base() . '/old-page' ), esc_html( $help ) );
	echo '<tr data-openplug-forward-target><th scope="row"><label for="openplug-target">' . esc_html__( 'New page', 'openplug-forward' ) . '</label></th><td>';
	render_picker(
		'openplug-target',
		array(
			'value'   => $rule->target,
			'mark'    => isset( $rule->target_page ) ? $rule->target_page : '',
			'address' => '#openplug-source',
			'help'    => 'openplug-target-help',
			'names'   => 'regex' !== $rule->kind,
		)
	);
	echo '<p class="description" id="openplug-target-help">' . esc_html__( 'Type its name and choose it from the list. An address works too, also of another site.', 'openplug-forward' ) . '</p></td></tr>';
	if ( tongues() ) {
		printf( '<tr><th scope="row">%s</th><td><label><input type="checkbox" name="lang" value="1"%s> %s</label><input type="hidden" name="lang_asked" value="1"><p class="description">%s</p></td></tr>', esc_html__( 'In every language', 'openplug-forward' ), checked( ! empty( $rule->lang ), true, false ), esc_html__( 'Follow the old address also after a language', 'openplug-forward' ), esc_html( sprintf( /* translators: %s: an address such as /de/old-page. */ __( 'Who opens %s goes to the page in that language, or to this one if there is no translation. Only where nothing is there now.', 'openplug-forward' ), base() . '/' . array_keys( tongues() )[1] . '/old-page' ) ) );
	}
	echo '</table><div class="openplug-forward-says openplug-body" data-openplug-forward-says role="status">' . ( '' !== $rule->source && ( '' !== $rule->target || $rule->code >= 400 ) ? '<p>' . wp_kses_post( sentence( $rule->source, $rule->target, (int) $rule->code, $rule->kind ) ) . '</p>' : '' ) . '</div>';
	settings()->close_panel();

	$starts = day_of( isset( $rule->starts ) ? $rule->starts : '' );
	$ends   = day_of( isset( $rule->ends ) ? $rule->ends : '', true );
	settings()->open_panel( __( 'Only in some days', 'openplug-forward' ), __( 'For an offer or a season: it starts and ends by itself, then everything is as before.', 'openplug-forward' ), true );
	printf( '<table class="form-table" role="presentation"%s><tr><th scope="row"><label for="openplug-starts">%s</label></th><td><input type="date" id="openplug-starts" name="starts" value="%s"></td></tr><tr><th scope="row"><label for="openplug-ends">%s</label></th><td><input type="date" id="openplug-ends" name="ends" value="%s" aria-describedby="openplug-ends-help"><p class="description" id="openplug-ends-help">%s</p></td></tr></table>', '' !== $starts . $ends ? ' data-openplug-forward-open' : '', esc_html__( 'First day', 'openplug-forward' ), esc_attr( $starts ), esc_html__( 'Last day', 'openplug-forward' ), esc_attr( $ends ), esc_html__( 'It counts until midnight. After it, who opens the address finds again the page that is there, or the redirect it had. Empty means always.', 'openplug-forward' ) );
	settings()->close_panel( true );

	$open = ! in_array( (int) $rule->code, '' !== $starts . $ends ? array( 301, 302 ) : array( 301 ), true ) || 'exact' !== $rule->kind;
	settings()->open_panel( __( 'Advanced', 'openplug-forward' ), __( 'Pages gone for good, moves that last a while, whole folders, regular expressions.', 'openplug-forward' ), true );
	printf( '<table class="form-table" role="presentation"%s><tr><th scope="row"><label for="openplug-code">%s</label></th><td><select id="openplug-code" name="code" aria-describedby="openplug-code-help">', $open ? ' data-openplug-forward-open' : '', esc_html__( 'What happened to the page', 'openplug-forward' ) );
	foreach ( codes() as $code => $label ) {
		printf( '<option value="%d"%s>%s</option>', (int) $code, selected( $code, (int) $rule->code, false ), esc_html( $label ) );
	}
	printf( '</select><p class="description" id="openplug-code-help">%s</p></td></tr><tr><th scope="row"><label for="openplug-kind">%s</label></th><td><select id="openplug-kind" name="kind" aria-describedby="openplug-kind-help">', esc_html__( '“Moved for good” is right for most: search engines pass to the new page. For an offer or a season, “Moved for now”.', 'openplug-forward' ), esc_html__( 'Applies to', 'openplug-forward' ) );
	foreach ( kinds() as $kind => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $kind ), selected( $kind, $rule->kind, false ), esc_html( $label ) );
	}
	echo '</select><p class="description" id="openplug-kind-help">' . wp_kses_post( __( 'For a whole folder, <code>*</code> at the end of the new address stands for the rest of the old one. With a regular expression, <code>$1</code> is the first group.', 'openplug-forward' ) ) . ( '' !== base() ? ' ' . esc_html( sprintf( /* translators: %s: folder of the site, such as /shop. */ __( 'Every address of this site starts with %s: in a regular expression you have to write it.', 'openplug-forward' ), base() ) ) : '' ) . '</p></td></tr></table>';
	settings()->close_panel( true );
	submit_button( $id ? __( 'Save redirect', 'openplug-forward' ) : __( 'Add redirect', 'openplug-forward' ) );
	echo '</form>';
}

/**
 * Saves the rule form.
 */
function handle_save() {
	global $wpdb;
	settings()->verify( 'openplug_forward_save' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(), cleaned by save_rule().
	$post = array_filter( wp_unslash( $_POST ), 'is_string' );
	// phpcs:enable
	$post  += array_fill_keys( array( 'source', 'target', 'target_page', 'target_was', 'from', 'starts', 'ends' ), '' );
	$post  += array(
		'kind' => 'exact',
		'code' => '301',
	);
	$id     = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
	$old    = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table( 'rules' ), $id ) ) : null; // phpcs:ignore WordPress.DB
	$from   = 'missing' === $post['from'] ? 'missing' : '';
	$gone   = (int) $post['code'] >= 400;
	$source = 'regex' === $post['kind'] || ( $old && $old->source === $post['source'] ) ? $post['source'] : old_address( $post['source'] );
	if ( $gone ) {
		$target = '';
	} elseif ( $old && '' === $post['target_page'] && '' !== $old->target && $old->target === $post['target'] && $old->kind === $post['kind'] ) {
		$target = $old->target; // Nobody touched it: it stays as it is, whatever it means.
	} else {
		$target = address_of( $post['target'], $post['target_page'], $post['target_was'], 'regex' === $post['kind'] );
	}
	$chosen = $target;
	$result = is_wp_error( $source ) ? $source : $target;
	$jump   = '';
	$dates  = array(
		'starts' => moment_of( $post['starts'] ),
		'ends'   => moment_of( $post['ends'], true ),
	);
	if ( ! is_wp_error( $result ) ) {
		if ( ( '' !== trim( $post['starts'] ) && ! $dates['starts'] ) || ( '' !== trim( $post['ends'] ) && ! $dates['ends'] ) ) {
			$result = new \WP_Error( 'ends', __( 'This is not a day of the calendar. Write it as year, month and day, such as 2027-12-24.', 'openplug-forward' ) );
		} elseif ( 'over' === days_of( $dates ) && ( ! $old || $old->ends !== $dates['ends'] ) ) {
			$result = new \WP_Error( 'ends', __( 'The last day has passed already: the redirect would never work. Choose another one.', 'openplug-forward' ) );
		}
	}
	if ( ! is_wp_error( $result ) ) {
		$auto = 0;
		if ( $old && $old->auto && $old->source === $post['source'] && $old->kind === $post['kind'] ) {
			$auto = 1 === (int) $old->auto && $old->target === $target && (int) $old->code === (int) $post['code'] ? 1 : 2; // As before, it acts only where there is nothing.
		} elseif ( $from ) {
			$auto = 2;
		}
		if ( 'exact' === $post['kind'] && '' !== $target && '/' === $target[0] && in_array( (int) $post['code'], array( 301, 308 ), true ) ) {
			$next = find( $target );
			if ( $next && in_array( (int) $next['rule']->code, array( 301, 308 ), true ) && ( ! $id || (int) $next['rule']->id !== $id ) && normalize( absolute( $next['target'] ) ) !== normalize( $source ) ) {
				$target = last_stop( $target, $source ); // Straight there, without a stop in between.
				$jump   = $target === $chosen ? '' : $chosen;
			}
		}
		$rule = array(
			'source'  => $source,
			'target'  => $target,
			'kind'    => $post['kind'],
			'code'    => $post['code'],
			'enabled' => ! empty( $post['enabled'] ),
			'auto'    => $auto,
		) + $dates;
		if ( isset( $post['lang_asked'] ) ) {
			$rule['lang'] = ! empty( $post['lang'] );
		}
		$saved  = 0;
		$before = null;
		$result = save_rule( $rule, $id, $saved, $before );
	}
	if ( is_wp_error( $result ) ) {
		// What was typed comes back, to be corrected. What was understood comes back as it was understood.
		$typed = array();
		if ( ! is_wp_error( $source ) ) {
			$post['source'] = $source;
		}
		if ( ! is_wp_error( $chosen ) && ! $gone ) {
			$post['target'] = $chosen;
		}
		foreach ( array( 'source', 'target', 'target_page', 'kind', 'code', 'from', 'starts', 'ends' ) as $key ) {
			$typed[ $key ] = rawurlencode( substr( $post[ $key ], 0, 500 ) );
		}
		if ( isset( $post['lang_asked'] ) ) {
			$typed['lang'] = empty( $post['lang'] ) ? '0' : '1';
		}
		settings()->finish( 'rules', $result->get_error_message(), 'error', ( $id ? array( 'edit' => $id ) : array( 'add' => 1 ) ) + $typed );
	}
	$rule = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table( 'rules' ), $saved ) ); // phpcs:ignore WordPress.DB
	$says = sentence( $rule->source, $rule->target, (int) $rule->code, $rule->kind );
	$html = '<p><strong>' . esc_html__( 'Redirect saved.', 'openplug-forward' ) . '</strong> ' . ( $rule->enabled ? $says : esc_html__( 'It is off: turn it on from the list when you want it to work.', 'openplug-forward' ) );
	$days = days_of( $rule );
	if ( 'always' !== $days && $rule->enabled ) {
		$html .= ' <strong>' . esc_html( days_text( $rule ) ) . '.</strong> ';
		if ( 'over' === $days ) {
			$html .= esc_html__( 'These days have passed: it does nothing now.', 'openplug-forward' );
		} elseif ( $rule->ends ) {
			$html .= esc_html( 'before' === $days ? __( 'Until then nothing changes, and after it everything is as before.', 'openplug-forward' ) : __( 'After it everything is as before.', 'openplug-forward' ) );
		} elseif ( 'before' === $days ) {
			$html .= esc_html__( 'Until then nothing changes.', 'openplug-forward' );
		}
	}
	if ( $jump ) {
		/* translators: %s: an address. */
		$html .= ' ' . sprintf( esc_html__( 'It goes straight there, because %s has a redirect too.', 'openplug-forward' ), '<code>' . esc_html( $jump ) . '</code>' );
	}
	if ( ! $id && $before ) {
		$html .= ' ' . esc_html__( 'It takes the place of the redirect this address had before.', 'openplug-forward' );
	}
	$never = 'regex' !== $rule->kind && outside( $rule->source );
	if ( $never ) {
		/* translators: 1: an address, 2: folder of the site, such as /shop. */
		$html .= '</p><p>' . sprintf( esc_html__( 'But %1$s is outside this site: who opens it never gets here. Write it with %2$s in front.', 'openplug-forward' ), '<code>' . esc_html( $rule->source ) . '</code>', '<code>' . esc_html( base() ) . '</code>' ) . ' <a class="button button-small" href="' . esc_url( settings()->url( 'rules', array( 'edit' => $saved ) ) ) . '">' . esc_html__( 'Correct it', 'openplug-forward' ) . '</a>';
	}
	$done = array(
		'rule'   => $saved,
		'before' => $before,
		'found'  => $rule->enabled ? forget_solved() : array(),
	);
	tell( $html . ( $rule->enabled && 'exact' === $rule->kind && ! $never && in_array( $days, array( 'always', 'now' ), true ) ? trial( $rule->source, $rule->target, (int) $rule->code ) : '' ) . '</p>', $never ? 'warning' : 'success', array( $done ), $from ? 'missing' : 'rules' );
	settings()->finish( $from ? 'missing' : 'rules' );
}
