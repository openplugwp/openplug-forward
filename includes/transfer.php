<?php
/**
 * Redirects that arrive from another plugin or from a CSV file, seen before they are saved. And the way out, as CSV.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_forward_import', __NAMESPACE__ . '\\handle_import' );
add_action( 'admin_post_openplug_forward_bring', __NAMESPACE__ . '\\handle_bring' );
add_action( 'admin_post_openplug_forward_export', __NAMESPACE__ . '\\handle_export' );

/**
 * Prints what brings redirects in and takes them out.
 */
function render_transfer() {
	$here = others_here();
	settings()->open_panel( __( 'Import and export', 'openplug-forward' ), __( 'Bring in the redirects of another plugin or of a CSV file. You see them before anything is saved.', 'openplug-forward' ), true, 'openplug-forward-file' );
	echo '<div class="openplug-body">';
	if ( $here ) {
		echo '<h3>' . esc_html__( 'Found on this site', 'openplug-forward' ) . '</h3><ul class="openplug-forward-pairs">';
		foreach ( $here as $id => $other ) {
			/* translators: 1: name of a plugin, 2: number of redirects. */
			echo '<li class="openplug-forward-found"><span>' . esc_html( sprintf( _n( '%1$s: %2$s redirect', '%1$s: %2$s redirects', $other['many'], 'openplug-forward' ), $other['name'], number_format_i18n( $other['many'] ) ) ) . '</span> <a class="button" href="' . esc_url( settings()->url( 'rules', array( 'bring' => $id ) ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: name of a plugin. */ __( 'Look at the redirects of %s', 'openplug-forward' ), $other['name'] ) ) . '">' . esc_html__( 'Look at them', 'openplug-forward' ) . '</a></li>';
		}
		echo '</ul>';
	}
	echo '<h3>' . esc_html__( 'From a CSV file', 'openplug-forward' ) . '</h3><p>' . wp_kses_post( __( 'One redirect on each line: the old address, the new one and, if you like, the code. If the first line has the names of the columns, such as <code>source, target, code</code>, their order does not matter.', 'openplug-forward' ) ) . '</p>';
	settings()->open_form( 'openplug_forward_import' );
	echo '<p><label class="screen-reader-text" for="openplug-file">' . esc_html__( 'CSV file', 'openplug-forward' ) . '</label><input type="file" required id="openplug-file" name="file" accept=".csv,.txt,text/csv"> ';
	submit_button( __( 'Look at them', 'openplug-forward' ), 'secondary', 'submit', false );
	echo '</p></form><h3>' . esc_html__( 'Export', 'openplug-forward' ) . '</h3><p>' . esc_html__( 'Every redirect, in a file that can be imported on another site.', 'openplug-forward' ) . '</p>';
	settings()->open_form( 'openplug_forward_export' );
	submit_button( __( 'Download CSV', 'openplug-forward' ), 'secondary', 'submit', false );
	echo '</form></div>';
	settings()->close_panel( true );
}

/**
 * Where each column of a file is, by the names in its first line.
 *
 * @param string[] $line First line.
 * @return array|null Our name => place. Null when the line has no names.
 */
function columns_of( array $line ) {
	$names = array(
		'source'  => array( 'source', 'source url', 'source_url', 'old', 'old url', 'old address', 'from', 'url_from', 'redirect from', 'origin', 'request' ),
		'target'  => array( 'target', 'target url', 'target_url', 'new', 'new url', 'new address', 'to', 'url_to', 'redirect to', 'destination' ),
		'code'    => array( 'code', 'http code', 'status code', 'header_code', 'redirect type', 'type' ),
		'kind'    => array( 'kind', 'format', 'regex' ),
		'enabled' => array( 'enabled', 'status', 'active' ),
		'lang'    => array( 'lang' ),
		'starts'  => array( 'starts', 'start', 'start date', 'first day' ),
		'ends'    => array( 'ends', 'end', 'end date', 'last day' ),
	);
	$line  = array_map(
		static function ( $cell ) {
			return strtolower( trim( $cell ) );
		},
		$line
	);
	$found = array();
	foreach ( $names as $ours => $theirs ) {
		foreach ( $theirs as $name ) {
			$place = array_search( $name, $line, true );
			if ( false !== $place ) {
				$found[ $ours ] = $place;
				break;
			}
		}
	}
	return isset( $found['source'], $found['target'] ) ? $found : null;
}

/**
 * Reads the redirects of a CSV file.
 *
 * @param string $file Path.
 * @return array[] See other_rule(), each with the number of its line.
 */
function read_csv( $file ) {
	// phpcs:disable WordPress.WP.AlternativeFunctions -- Reads the temporary file line by line.
	$handle = fopen( $file, 'r' );
	if ( ! $handle ) {
		return array();
	}
	if ( "\xEF\xBB\xBF" !== fread( $handle, 3 ) ) {
		rewind( $handle );
	}
	$start = ftell( $handle );
	$first = (string) fgets( $handle );
	$marks = array();
	foreach ( array( ',', ';', "\t" ) as $mark ) { // Excel uses semicolons in many languages.
		$marks[ $mark ] = substr_count( $first, $mark );
	}
	arsort( $marks );
	fseek( $handle, $start );
	$columns = null;
	$list    = array();
	$number  = 0;
	while ( count( $list ) <= MOST_ROWS && false !== ( $line = fgetcsv( $handle, 0, (string) key( $marks ), '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		++$number;
		$line = array_map(
			static function ( $cell ) {
				$cell = (string) $cell;
				return wp_check_invalid_utf8( $cell ) === $cell || ! function_exists( 'mb_convert_encoding' ) ? trim( $cell ) : trim( mb_convert_encoding( $cell, 'UTF-8', 'Windows-1252' ) ); // As Excel saves it.
			},
			$line
		);
		if ( '' === implode( '', $line ) ) {
			continue;
		}
		if ( null === $columns ) {
			$columns = columns_of( $line );
			$names   = null !== $columns;
			$columns = $names ? $columns : array_flip( array( 'source', 'target', 'code', 'kind', 'enabled', 'lang' ) );
			if ( $names ) {
				continue;
			}
		}
		$get  = static function ( $name ) use ( $line, $columns ) {
			return isset( $columns[ $name ], $line[ $columns[ $name ] ] ) ? wp_check_invalid_utf8( $line[ $columns[ $name ] ] ) : '';
		};
		$kind = strtolower( $get( 'kind' ) );
		$kind = in_array( $kind, array( 'exact', 'prefix' ), true ) ? $kind : ( in_array( $kind, array( '1', 'true', 'yes', 'regex' ), true ) ? 'regex' : 'star' );
		$rule = other_rule( $get( 'source' ), $get( 'target' ), $get( 'code' ), $kind );
		if ( '' !== $get( 'enabled' ) ) {
			$rule['enabled'] = ! in_array( strtolower( $get( 'enabled' ) ), array( '0', 'no', 'false', 'off', 'disabled', 'inactive' ), true );
		} else {
			unset( $rule['enabled'] ); // One already in the list stays on or off, as it is.
		}
		if ( '' !== $get( 'lang' ) ) {
			$rule['lang'] = '0' !== $get( 'lang' );
		}
		foreach ( array( 'starts', 'ends' ) as $name ) {
			$day = $get( $name );
			if ( '' !== $day ) {
				$rule[ $name ] = moment_of( $day, 'ends' === $name );
				if ( ! $rule[ $name ] && '' === $rule['wrong'] ) {
					/* translators: %s: what was written. */
					$rule['wrong'] = esc_html( sprintf( __( '“%s” is not a day: write it as year, month and day, such as 2027-12-24.', 'openplug-forward' ), $day ) );
				}
			}
		}
		$rule['line'] = $number;
		$list[]       = $rule;
	}
	fclose( $handle );
	// phpcs:enable
	return $list;
}

/**
 * Name of the place where the rows of a file wait, for this person.
 *
 * @return string
 */
function waiting_file() {
	return 'openplug_forward_file_' . get_current_user_id();
}

/**
 * Reads an uploaded CSV file, to show what is in it.
 */
function handle_import() {
	settings()->verify( 'openplug_forward_import' );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Path given by PHP.
	$file = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : '';
	if ( ! $file || ! is_uploaded_file( $file ) ) {
		settings()->finish( 'rules', __( 'The file did not arrive: it may be larger than this site accepts. Nothing has changed.', 'openplug-forward' ), 'error' );
	}
	$rows = read_csv( $file );
	if ( ! $rows ) {
		settings()->finish( 'rules', __( 'No redirect was found in this file. It must have the old address and the new one on each line, with a comma between them. Nothing has changed.', 'openplug-forward' ), 'error' );
	}
	if ( count( $rows ) > MOST_ROWS ) {
		/* translators: %s: number of rows. */
		settings()->finish( 'rules', sprintf( __( 'This file has more than %s redirects. Divide it in smaller ones. Nothing has changed.', 'openplug-forward' ), number_format_i18n( MOST_ROWS ) ), 'error' );
	}
	if ( ! set_transient( waiting_file(), $rows, HOUR_IN_SECONDS ) ) {
		settings()->finish( 'rules', __( 'The file is too large for the database of this site. Divide it in smaller ones. Nothing has changed.', 'openplug-forward' ), 'error' );
	}
	settings()->finish( 'rules', '', 'success', array( 'bring' => 'csv' ) );
}

/**
 * What would happen to each redirect of a plugin or of the file.
 *
 * @param string $from ID of a plugin, or csv.
 * @return array|null name and rows: each as other_rule() gives it, with data (values to save), state (new, other for
 *                    an address that has another redirect here, same for one that is already like this, wrong), wrong
 *                    (why) and twin (the one that is here). Null when there is nothing to bring in.
 */
function look_at( $from ) {
	global $wpdb;
	if ( 'csv' === $from ) {
		$rows = get_transient( waiting_file() );
		$name = '';
	} else {
		$all  = others();
		$rows = isset( $all[ $from ] ) && isset( others_here()[ $from ] ) ? call_user_func( $all[ $from ]['read'] ) : null;
		$name = isset( $all[ $from ] ) ? $all[ $from ]['name'] : '';
	}
	if ( ! is_array( $rows ) || ! $rows ) {
		return null;
	}
	$key   = static function ( $rule ) {
		return $rule['kind'] . ' ' . ( isset( $rule['starts'] ) ? $rule['starts'] : '' ) . ' ' . ( isset( $rule['ends'] ) ? $rule['ends'] : '' ) . ' ' . ( 'regex' === $rule['kind'] ? $rule['source'] : lower( $rule['source'] ) );
	};
	$twins = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', table( 'rules' ) ), ARRAY_A ) as $rule ) { // phpcs:ignore WordPress.DB
		$twins[ $key( $rule ) ] = $rule;
	}
	$seen = array();
	foreach ( $rows as $place => $row ) {
		$row['state'] = 'wrong';
		$row['twin']  = null;
		$data         = '' === $row['wrong'] ? to_ours( $row ) : null;
		if ( is_wp_error( $data ) ) {
			$row['wrong'] = $data->get_error_message();
		} elseif ( $data ) {
			$name_of     = $key( $data );
			$row['data'] = $data;
			if ( isset( $seen[ $name_of ] ) ) {
				$row['wrong'] = __( 'This old address is there twice: only the first one counts.', 'openplug-forward' );
			} elseif ( isset( $twins[ $name_of ] ) ) {
				$row['twin']  = $twins[ $name_of ];
				$row['state'] = array_diff_assoc( array_map( 'strval', array_diff_key( $data, array( 'auto' => 0 ) ) ), array_map( 'strval', $row['twin'] ) ) ? 'other' : 'same';
			} else {
				$row['state'] = 'new';
			}
			$seen[ $name_of ] = true;
		}
		$rows[ $place ] = $row;
	}
	return array(
		'name' => $name,
		'rows' => $rows,
	);
}

/**
 * Values to save for a redirect that arrives from elsewhere.
 *
 * @param array $row See other_rule().
 * @return array|\WP_Error
 */
function to_ours( array $row ) {
	if ( 'regex' !== $row['kind'] ) {
		$source = '' === $row['source'] ? '' : old_address( $row['source'] );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$row['source'] = $source;
		$row['target'] = (string) preg_replace( array( '~^//~', '~^www\.~i' ), array( 'https://', 'https://www.' ), $row['target'] );
		$row['target'] = preg_match( '~^(?:https?:)?//|^www\.~i', $row['target'] ) ? path_of( $row['target'] ) : with_base( $row['target'] );
	} elseif ( '' !== $row['target'] && ! preg_match( '~^(?:https?://|/|\$)~i', $row['target'] ) ) {
		$row['target'] = '/' . $row['target'];
	}
	return clean_rule( array_intersect_key( $row, array_flip( array( 'source', 'target', 'code', 'kind', 'enabled', 'lang', 'starts', 'ends' ) ) ) );
}

/**
 * Shows what is about to be brought in, before anything is saved.
 *
 * @param string $from ID of a plugin, or csv.
 */
function render_bring( $from ) {
	$look = look_at( $from );
	echo '<p><a href="' . esc_url( settings()->url( 'rules' ) ) . '">' . esc_html__( 'Back to the redirects', 'openplug-forward' ) . '</a></p>';
	if ( ! $look ) {
		settings()->nothing( __( 'There is nothing to bring in', 'openplug-forward' ), 'csv' === $from ? __( 'The file was kept for one hour, or it was imported already. Choose it again under “Import and export”.', 'openplug-forward' ) : __( 'No redirects of this plugin were found on the site.', 'openplug-forward' ), settings()->url( 'rules' ) . '#openplug-forward-file', __( 'Choose what to import', 'openplug-forward' ) );
		return;
	}
	$group = array_fill_keys( array( 'new', 'other', 'same', 'wrong' ), array() );
	foreach ( $look['rows'] as $row ) {
		$group[ $row['state'] ][] = $row;
	}
	$new = count( $group['new'] );
	if ( $new ) {
		/* translators: %s: number of redirects. */
		$title = sprintf( _n( '%s redirect can be brought in', '%s redirects can be brought in', $new, 'openplug-forward' ), number_format_i18n( $new ) );
	} else {
		$title = $group['other'] ? __( 'These addresses are all here already', 'openplug-forward' ) : __( 'There is nothing new to bring in', 'openplug-forward' );
	}
	$parts = array( '' === $look['name'] ? __( 'From your file. Nothing has been saved yet.', 'openplug-forward' ) : sprintf( /* translators: %s: name of a plugin. */ __( 'From %s. Nothing has been saved yet, and what it has stays there.', 'openplug-forward' ), $look['name'] ) );
	settings()->open_panel( $title, implode( ' ', $parts ) );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_forward_bring' );
	echo '<input type="hidden" name="from" value="' . esc_attr( $from ) . '">';
	if ( $new ) {
		render_brought( $group['new'] );
	}
	if ( $group['other'] ) {
		$many = count( $group['other'] );
		$file = 'csv' === $from;
		/* translators: %s: number of addresses. */
		echo '<fieldset class="openplug-forward-already"><legend><strong>' . esc_html( sprintf( _n( '%s address has another redirect here', '%s addresses have another redirect here', $many, 'openplug-forward' ), number_format_i18n( $many ) ) ) . '</strong></legend>';
		echo '<p><label><input type="radio" name="already" value="keep"' . checked( $file, false, false ) . '> ' . esc_html__( 'Keep the one I have here', 'openplug-forward' ) . '</label><br><label><input type="radio" name="already" value="replace"' . checked( $file, true, false ) . '> ' . esc_html__( 'Use the one that arrives', 'openplug-forward' ) . '</label></p>';
		render_brought( $group['other'] );
		echo '</fieldset>';
	}
	if ( $group['same'] ) {
		/* translators: %s: number of redirects. */
		echo '<p>' . esc_html( sprintf( _n( '%s redirect is here already, the same: nothing to do.', '%s redirects are here already, the same: nothing to do.', count( $group['same'] ), 'openplug-forward' ), number_format_i18n( count( $group['same'] ) ) ) ) . '</p>';
	}
	if ( $group['wrong'] ) {
		/* translators: %s: number of redirects. */
		echo '<details class="openplug-forward-wrongs"' . ( $new ? '' : ' open' ) . '><summary><strong>' . esc_html( sprintf( _n( '%s redirect can\'t be brought in: see why', '%s redirects can\'t be brought in: see why', count( $group['wrong'] ), 'openplug-forward' ), number_format_i18n( count( $group['wrong'] ) ) ) ) . '</strong></summary><ul>';
		foreach ( array_slice( $group['wrong'], 0, 100 ) as $row ) {
			/* translators: %s: number of a line. */
			echo '<li>' . ( isset( $row['line'] ) ? esc_html( sprintf( __( 'Line %s', 'openplug-forward' ), number_format_i18n( $row['line'] ) ) ) . ' ' : '' ) . ( '' === $row['source'] ? '' : '<code>' . esc_html( $row['source'] ) . '</code>: ' ) . wp_kses_post( $row['wrong'] ) . '</li>';
		}
		/* translators: %s: number of redirects. */
		echo '</ul>' . ( count( $group['wrong'] ) > 100 ? '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-forward' ), number_format_i18n( count( $group['wrong'] ) - 100 ) ) ) . '</p>' : '' ) . '</details>';
	}
	echo '<p class="openplug-forward-go">';
	if ( $new || $group['other'] ) {
		echo '<button type="submit" class="button button-primary">' . esc_html( $new ? __( 'Bring them in', 'openplug-forward' ) : __( 'Go on', 'openplug-forward' ) ) . '</button> ';
	}
	echo '<a class="button" href="' . esc_url( settings()->url( 'rules' ) ) . '">' . esc_html__( 'Cancel', 'openplug-forward' ) . '</a>';
	if ( 'csv' !== $from && ! in_array( $from, (array) settings()->get( '_brought' ), true ) ) {
		echo ' <button type="submit" class="button-link" name="never" value="1">' . esc_html__( 'Don\'t offer them again', 'openplug-forward' ) . '</button>';
	}
	echo '</p></form></div>';
	settings()->close_panel();
}

/**
 * Prints redirects that arrive, the first ones when they are many.
 *
 * @param array[] $rows See look_at().
 */
function render_brought( array $rows ) {
	echo '<table class="widefat striped openplug-forward-preview"><thead><tr><th scope="col">' . esc_html__( 'Old address', 'openplug-forward' ) . '</th><th scope="col">' . esc_html__( 'Leads to', 'openplug-forward' ) . '</th><th scope="col">' . esc_html__( 'Type', 'openplug-forward' ) . '</th></tr></thead><tbody>';
	foreach ( array_slice( $rows, 0, 50 ) as $row ) {
		$data = $row['data'];
		$name = 'exact' === $data['kind'] && '' !== $data['target'] ? name_at( $data['target'] ) : '';
		$tags = array_filter(
			array(
				'exact' === $data['kind'] ? '' : ( 'regex' === $data['kind'] ? kinds()['regex'] : __( 'Whole folder', 'openplug-forward' ) ),
				days_text( $data ),
				! isset( $data['enabled'] ) || $data['enabled'] ? '' : __( 'Off', 'openplug-forward' ),
			)
		);
		echo '<tr><td><code>' . esc_html( $data['source'] ) . '</code>' . ( $tags ? ' <span class="openplug-tag">' . implode( '</span> <span class="openplug-tag">', array_map( 'esc_html', $tags ) ) . '</span>' : '' ) . '</td><td>';
		echo '' === $data['target'] ? '&mdash;' : ( '' === $name ? '' : '<strong>' . esc_html( $name ) . '</strong><br>' ) . '<span class="openplug-forward-path">' . esc_html( $data['target'] ) . '</span>';
		if ( $row['twin'] ) {
			/* translators: %s: an address. */
			echo '<br><span class="openplug-forward-path">' . esc_html( '' === $row['twin']['target'] ? __( 'Here now: gone for good', 'openplug-forward' ) : sprintf( __( 'Here now: %s', 'openplug-forward' ), $row['twin']['target'] ) ) . '</span>';
		}
		echo '</td><td>' . esc_html( codes()[ $data['code'] ] ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( count( $rows ) > 50 ) {
		/* translators: %s: number of redirects. */
		echo '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-forward' ), number_format_i18n( count( $rows ) - 50 ) ) ) . '</p>';
	}
}

/**
 * Saves redirects that come from elsewhere.
 *
 * @param array[] $rows    Rows of look_at().
 * @param bool    $replace Whether they take the place of those that are here.
 * @return array What was done, for keep_undo(); values by ID; those turned off because they go in circles; how many failed.
 */
function bring( array $rows, $replace ) {
	global $wpdb;
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions -- Some hosts forbid it.
	}
	$table = table( 'rules' );
	$done  = array(
		'added' => array(),
		'set'   => array(),
	);
	$ids   = array();
	$fails = 0;
	// phpcs:disable WordPress.DB
	$wpdb->query( 'START TRANSACTION' ); // All or nothing, and much faster.
	foreach ( $rows as $row ) {
		if ( 'new' === $row['state'] ) {
			$data = $row['data'] + array( 'lang' => (int) ( 'regex' !== $row['data']['kind'] ) );
			if ( $wpdb->insert( $table, $data ) ) {
				$id              = (int) $wpdb->insert_id;
				$done['added'][] = $id;
				$ids[ $id ]      = $row['data'];
			} else {
				++$fails;
			}
		} elseif ( 'other' === $row['state'] && $replace ) {
			$id = (int) $row['twin']['id'];
			if ( false !== $wpdb->update( $table, $row['data'], array( 'id' => $id ) ) ) {
				$done['set'][ $id ] = array_intersect_key( $row['twin'], $row['data'] + array( 'enabled' => 1 ) );
				$ids[ $id ]         = $row['data'];
			} else {
				++$fails;
			}
		}
	}
	$wpdb->query( 'COMMIT' );

	// Those that go in circles would never be followed. Seen only now, with all of them in place.
	$circles = array();
	foreach ( rules_at_hand( true )['exact'] as $list ) {
		foreach ( $list as $rule ) {
			if ( isset( $ids[ (int) $rule->id ] ) && in_circles( $rule ) ) {
				$circles[ (int) $rule->id ] = $rule->source;
			}
		}
	}
	rules_at_hand( false );
	foreach ( array_keys( $circles ) as $id ) {
		$wpdb->update( $table, array( 'enabled' => 0 ), array( 'id' => $id ) );
	}
	// phpcs:enable
	delete_transient( waiting_file() );
	if ( $ids ) {
		plan_scan();
		changed();
		$done['found'] = forget_solved();
	}
	return array( $done, $ids, $circles, $fails );
}

/**
 * Saves the redirects that were shown.
 */
function handle_bring() {
	settings()->verify( 'openplug_forward_bring' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by verify().
	$from    = isset( $_POST['from'] ) ? sanitize_key( $_POST['from'] ) : '';
	$replace = isset( $_POST['already'] ) && 'replace' === $_POST['already'];
	$never   = ! empty( $_POST['never'] );
	// phpcs:enable
	if ( isset( others()[ $from ] ) ) {
		settings()->update( array( '_brought' => array_values( array_unique( array_merge( (array) settings()->get( '_brought' ), array( $from ) ) ) ) ) );
	}
	if ( $never ) {
		settings()->finish( 'rules', __( 'They will not be offered again. If you change your mind, they are under “Import and export”.', 'openplug-forward' ), 'info' );
	}
	$look = look_at( $from );
	if ( ! $look ) {
		settings()->finish( 'rules', __( 'There was nothing left to bring in. Nothing has changed.', 'openplug-forward' ), 'info' );
	}
	list( $done, $ids, $circles, $fails ) = bring( $look['rows'], $replace );
	$lines                                = array();
	if ( $done['added'] ) {
		/* translators: %s: number of redirects. */
		$lines[] = '<strong>' . esc_html( sprintf( _n( '%s redirect was added.', '%s redirects were added.', count( $done['added'] ), 'openplug-forward' ), number_format_i18n( count( $done['added'] ) ) ) ) . '</strong>';
	}
	if ( $done['set'] ) {
		/* translators: %s: number of redirects. */
		$lines[] = esc_html( sprintf( _n( '%s redirect that was here has the new values.', '%s redirects that were here have the new values.', count( $done['set'] ), 'openplug-forward' ), number_format_i18n( count( $done['set'] ) ) ) );
	}
	if ( ! $lines ) {
		$lines[] = $fails ? esc_html__( 'The database did not accept them. Nothing has changed: try again, or ask your hosting.', 'openplug-forward' ) : esc_html__( 'Nothing was added: the redirects you have here stay as they are.', 'openplug-forward' );
	} elseif ( $fails ) {
		/* translators: %s: number of redirects. */
		$lines[] = esc_html( sprintf( _n( '%s was not accepted by the database: import them again to see which one.', '%s were not accepted by the database: import them again to see which ones.', $fails, 'openplug-forward' ), number_format_i18n( $fails ) ) );
	}
	$html = '<p>' . implode( ' ', $lines ) . '</p>';
	if ( $circles ) {
		$html .= '<p>' . sprintf(
			/* translators: %s: addresses. */
			esc_html__( 'These are off, because they lead back to where they start: %s. Edit them, and turn them on.', 'openplug-forward' ),
			'<code>' . implode( '</code>, <code>', array_map( 'esc_html', array_slice( $circles, 0, 10 ) ) ) . '</code>' . ( count( $circles ) > 10 ? '…' : '' )
		) . '</p>';
	}
	$tries = '';
	foreach ( $ids as $id => $data ) {
		if ( 'exact' === $data['kind'] && in_array( days_of( $data ), array( 'always', 'now' ), true ) && ! isset( $circles[ $id ] ) && ( ! isset( $data['enabled'] ) || $data['enabled'] ) && substr_count( $tries, '<li>' ) < 3 ) {
			$tries .= '<li>' . sentence( $data['source'], $data['target'], $data['code'] ) . trial( $data['source'], $data['target'], $data['code'] ) . '</li>';
		}
	}
	$html .= '' === $tries ? '' : '<ul>' . $tries . '</ul>';
	if ( $ids && 'csv' !== $from && others_here()[ $from ]['active'] && current_user_can( 'activate_plugins' ) ) {
		/* translators: %s: name of a plugin. */
		$html .= '<p>' . esc_html( sprintf( __( '%s is still active and answers too. When you have seen that all is well here, turn it off: one is enough.', 'openplug-forward' ), $look['name'] ) ) . ' <a class="button button-small" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to the plugins', 'openplug-forward' ) . '</a></p>';
	}
	tell( $html, $ids ? ( $circles || $fails ? 'warning' : 'success' ) : ( $fails ? 'error' : 'info' ), $ids ? array( $done ) : array() );
	settings()->finish( 'rules' );
}

/**
 * Sends every rule as CSV.
 */
function handle_export() {
	global $wpdb;
	settings()->verify( 'openplug_forward_export' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=redirects-' . gmdate( 'Y-m-d' ) . '.csv' );
	// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB
	$out = fopen( 'php://output', 'w' );
	$names = array_merge( array( 'source', 'target', 'code', 'kind', 'enabled' ), tongues() ? array( 'lang' ) : array() ); // The last one means nothing on a site with one language.
	if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE starts IS NOT NULL OR ends IS NOT NULL LIMIT 1', table( 'rules' ) ) ) ) {
		array_push( $names, 'starts', 'ends' );
	}
	fputcsv( $out, $names, ',', '"', '' );
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT ' . implode( ', ', $names ) . ' FROM %i ORDER BY id', table( 'rules' ) ), ARRAY_A ) as $row ) {
		if ( isset( $row['starts'] ) ) {
			$row['starts'] = day_of( $row['starts'] );
		}
		if ( isset( $row['ends'] ) ) {
			$row['ends'] = day_of( $row['ends'], true );
		}
		fputcsv( $out, $row, ',', '"', '' );
	}
	fclose( $out );
	// phpcs:enable
	exit;
}
