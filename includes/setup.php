<?php
/**
 * The first steps: the old addresses somebody remembers, where they go, and the proof that they arrive.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the first steps. See Settings::render_setup().
 *
 * @return array
 */
function setup_steps() {
	return array(
		'old'   => array(
			'short'  => __( 'Old addresses', 'openplug-forward' ),
			'title'  => __( 'Did this site have other addresses before?', 'openplug-forward' ),
			'text'   => esc_html__( 'If it was made again, or if you moved some pages, write the old addresses you remember: from Google, an old email, a leaflet. From now on, when you change the address of a page we take care of it.', 'openplug-forward' ),
			'render' => __NAMESPACE__ . '\\render_step_old',
			'save'   => __NAMESPACE__ . '\\save_step_old',
			'button' => __( 'Next', 'openplug-forward' ),
		),
		'where' => array(
			'short'  => __( 'Where they go', 'openplug-forward' ),
			'title'  => __( 'Where should they go?', 'openplug-forward' ),
			'text'   => esc_html__( 'We looked for a page with a similar name. Correct what is wrong, and leave empty what you don\'t know: nothing is added for those.', 'openplug-forward' ),
			'render' => __NAMESPACE__ . '\\render_step_where',
			'save'   => __NAMESPACE__ . '\\save_step_where',
		),
		'try'   => array(
			'short'  => __( 'A test', 'openplug-forward' ),
			'title'  => __( 'Let\'s open the old addresses', 'openplug-forward' ),
			'text'   => esc_html__( 'Your browser opens each one, as a visitor would, and says where it arrives.', 'openplug-forward' ),
			'render' => __NAMESPACE__ . '\\render_step_try',
			'save'   => static function () {
				return array( '_old' => array() );
			},
			'done'   => __( 'All set. Here you see your redirects, and under “Not found” the addresses that visitors look for in vain.', 'openplug-forward' ),
		),
	);
}

/**
 * The addresses written in the first step, each with the ID of its redirect once there is one.
 *
 * @return array Address => ID or 0.
 */
function step_addresses() {
	$old = settings()->get( '_old' );
	return is_array( $old ) ? $old : array();
}

/**
 * First step: a field for the old addresses.
 */
function render_step_old() {
	$typed = get_transient( 'openplug_forward_old_' . get_current_user_id() ); // Something was wrong: nothing of it is lost.
	$text  = is_string( $typed ) ? $typed : implode( "\n", array_keys( step_addresses() ) );
	echo '<p><label for="openplug-forward-old"><strong>' . esc_html__( 'Old addresses, one on each line', 'openplug-forward' ) . '</strong></label><br><textarea id="openplug-forward-old" name="old" rows="6" class="large-text code" spellcheck="false" placeholder="' . esc_attr( base() ) . '/old-menu&#10;https://www.example.com' . esc_attr( base() ) . '/contacts.html" aria-describedby="openplug-forward-old-help">' . esc_textarea( $text ) . '</textarea></p>';
	echo '<p class="description" id="openplug-forward-old-help">' . esc_html__( 'None? Leave it empty and go on: you are done.', 'openplug-forward' ) . ' <a href="' . esc_url( settings()->url( 'rules' ) . '#openplug-forward-file' ) . '">' . esc_html__( 'I have them in a file', 'openplug-forward' ) . '</a></p>';
	$here = others_here();
	if ( $here ) {
		$many = array_sum( array_column( $here, 'many' ) );
		/* translators: %s: number of redirects. */
		echo '<p>' . esc_html( sprintf( _n( 'We also found %s redirect of another plugin on this site.', 'We also found %s redirects of other plugins on this site.', $many, 'openplug-forward' ), number_format_i18n( $many ) ) ) . ' <a href="' . esc_url( settings()->url( 'rules', array( 'bring' => array_key_first( $here ) ) ) ) . '">' . esc_html__( 'Look at them', 'openplug-forward' ) . '</a></p>';
	}
}

/**
 * Saves the first step.
 *
 * @return array|\WP_Error
 */
function save_step_old() {
	$text  = isset( $_POST['old'] ) && is_string( $_POST['old'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['old'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by handle_setup(); each line goes through normalize().
	$old   = array();
	$lines = array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' );
	$typed = 'openplug_forward_old_' . get_current_user_id();
	set_transient( $typed, $text, HOUR_IN_SECONDS );
	if ( count( $lines ) > 50 ) {
		return new \WP_Error( 'old', __( 'That is a long list: 50 addresses at a time, or all together from a file. You find “Import and export” under the list of redirects.', 'openplug-forward' ) );
	}
	foreach ( $lines as $line ) {
		$path = old_address( $line );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$path = normalize( $path );
		if ( normalize( base() . '/' ) !== $path && strlen( $path ) <= 2000 ) {
			$old[ $path ] = 0;
		}
	}
	delete_transient( $typed );
	delete_transient( 'openplug_forward_where_' . get_current_user_id() );
	if ( ! $old ) {
		settings()->update(
			array(
				'_setup' => 'done',
				'_old'   => array(),
			)
		);
		settings()->finish( '', $lines ? __( 'Those were addresses of the home page, which works already: nothing to add. When a page changes its address, we take care of it.', 'openplug-forward' ) : __( 'All set. When a page changes its address, we take care of it.', 'openplug-forward' ) );
	}
	return array( '_old' => $old );
}

/**
 * Second step: a page for each address.
 */
function render_step_where() {
	$old   = array_keys( step_addresses() );
	$found = suggestions( $old );
	$sent  = get_transient( 'openplug_forward_where_' . get_current_user_id() ); // What was sent, when something was wrong.
	$sent  = is_array( $sent ) ? $sent : array();
	echo '<ul class="openplug-forward-pairs">';
	foreach ( $old as $place => $address ) {
		$id   = 'openplug-forward-where-' . $place;
		$rule = existing( $address, 'exact' );
		$now  = $rule ? '' : name_at( $address );
		echo '<li><label for="' . esc_attr( $id ) . '"><code>' . esc_html( $address ) . '</code></label>';
		if ( '' !== $now ) {
			/* translators: %s: name of a page. */
			echo '<p>' . esc_html( sprintf( __( 'It works already: it is the address of “%s”. Nothing to do.', 'openplug-forward' ), $now ) ) . '</p></li>';
			continue;
		}
		$guess = isset( $found[ $address ] ) ? $found[ $address ] : null;
		$typed = isset( $sent[ $address ] ) ? $sent[ $address ] : null;
		$wrong = $typed ? $typed['wrong'] : '';
		$sure  = ! $rule && ! $typed && $guess && $guess['sure'];
		echo '<input type="hidden" name="to[' . (int) $place . '][old]" value="' . esc_attr( $address ) . '"><div>';
		render_picker(
			$id,
			array(
				'name'    => 'to[' . $place . '][target]',
				'value'   => $typed ? $typed['target'] : ( $rule ? $rule->target : '' ),
				'mark'    => $sure ? $guess['page']['mark'] : '',
				'address' => $address,
				'help'    => '' === $wrong ? '' : $id . '-wrong',
				'wrong'   => '' !== $wrong,
			)
		);
		if ( '' !== $wrong ) {
			echo '<p class="openplug-forward-wrong" id="' . esc_attr( $id ) . '-wrong">' . wp_kses_post( $wrong ) . '</p>';
		} elseif ( ! $rule && ! $typed && $guess && ! $guess['sure'] ) {
			/* translators: %s: name of a page. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Perhaps “%s”? Click in the field to see it.', 'openplug-forward' ), $guess['page']['name'] ) ) . '</p>';
		}
		echo '</div></li>';
	}
	echo '</ul>';
}

/**
 * Saves the second step.
 *
 * @return array|\WP_Error
 */
function save_step_where() {
	global $wpdb;
	$sent  = isset( $_POST['to'] ) && is_array( $_POST['to'] ) ? wp_unslash( $_POST['to'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by handle_setup(); cleaned by save_rule().
	$old   = step_addresses();
	$typed = array();
	$added = 0;
	$wrong = 0;
	foreach ( $sent as $pair ) {
		$pair = array_filter( (array) $pair, 'is_string' ) + array_fill_keys( array( 'old', 'target', 'page', 'was' ), '' );
		$from = $pair['old'];
		if ( ! isset( $old[ $from ] ) ) {
			continue;
		}
		$target = address_of( $pair['target'], $pair['page'], $pair['was'] );
		if ( '' === $target ) {
			$typed[ $from ] = array(
				'target' => '',
				'wrong'  => '',
			);
			$rule = existing( $from, 'exact' );
			if ( $rule && $old[ $from ] && (int) $rule->id === (int) $old[ $from ] ) {
				$wpdb->delete( table( 'rules' ), array( 'id' => $rule->id ) ); // phpcs:ignore WordPress.DB -- It was added in this step, and now it is empty.
				$old[ $from ] = 0;
			}
			continue;
		}
		$saved  = 0;
		$result = is_wp_error( $target ) ? $target : save_rule(
			array(
				'source'  => $from,
				'target'  => last_stop( $target, $from ),
				'code'    => (int) settings()->get( 'code' ),
				'enabled' => 1,
				'auto'    => 2,
			),
			0,
			$saved
		);
		if ( is_wp_error( $result ) ) {
			++$wrong;
			$typed[ $from ] = array(
				'target' => is_wp_error( $target ) ? $pair['target'] : $target,
				'wrong'  => $result->get_error_message(),
			);
		} else {
			++$added;
			$old[ $from ] = $saved;
		}
	}
	forget_solved();
	settings()->update( array( '_old' => $old ) );
	$name = 'openplug_forward_where_' . get_current_user_id();
	if ( $wrong ) {
		set_transient( $name, $typed, HOUR_IN_SECONDS );
		/* translators: %s: number of addresses. */
		$text = sprintf( _n( '%s address is not right yet: you read why beside it.', '%s addresses are not right yet: you read why beside each.', $wrong, 'openplug-forward' ), number_format_i18n( $wrong ) );
		return new \WP_Error( 'where', $text . ( $added ? ' ' . __( 'The others are saved.', 'openplug-forward' ) : '' ) );
	}
	delete_transient( $name );
	return array( '_old' => $old );
}

/**
 * Third step: each address, tried by the browser.
 */
function render_step_try() {
	global $wpdb;
	$ids = array_filter( step_addresses() );
	if ( ! $ids ) {
		echo '<p>' . esc_html__( 'You left them all empty, so there is nothing to try. If somebody looks for one of them, you will find it under “Not found”.', 'openplug-forward' ) . '</p>';
		return;
	}
	echo '<ul class="openplug-forward-pairs">';
	foreach ( $ids as $id ) {
		$rule = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table( 'rules' ), $id ) ); // phpcs:ignore WordPress.DB
		if ( $rule ) {
			echo '<li><p>' . wp_kses_post( sentence( $rule->source, $rule->target, (int) $rule->code ) . trial( $rule->source, $rule->target, (int) $rule->code ) ) . '</p></li>';
		}
	}
	echo '</ul>';
}
