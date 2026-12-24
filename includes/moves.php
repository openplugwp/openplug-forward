<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects written in other plugins.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	$moves   = array();
	$brought = (array) settings()->get( '_brought' );
	foreach ( others_here() as $id => $other ) {
		$moves[ $id ] = array(
			'name'  => $other['name'],
			'files' => others()[ $id ]['files'],
			/* translators: %s: number of redirects. */
			'what'  => sprintf( _n( '%s redirect', '%s redirects', $other['many'], 'openplug-forward' ), number_format_i18n( $other['many'] ) ),
			'left'  => in_array( $id, $brought, true ) ? 0 : 1,
			'said'  => __( 'An address that has a redirect here already keeps it.', 'openplug-forward' ),
			'url'   => settings()->url( 'rules' ),
			'copy'  => static function () use ( $id ) {
				$look = look_at( $id );
				list( $done, $ids, , $fails ) = $look ? bring( $look['rows'], false ) : array( array(), array(), array(), 0 );
				// Only now: if the server stopped before the end, nothing was brought in and it can be done again.
				settings()->update( array( '_brought' => array_values( array_unique( array_merge( (array) settings()->get( '_brought' ), array( $id ) ) ) ) ) );
				if ( $ids ) {
					History::way( 'openplug-forward/put-back', array( 'done' => array( $done ) ) );
				}
				/* translators: %s: number of redirects. */
				return $fails ? new \WP_Error( 'openplug_not_saved', sprintf( _n( '%s redirect was not accepted by the database.', '%s redirects were not accepted by the database.', $fails, 'openplug-forward' ), number_format_i18n( $fails ) ), array( 'status' => 500 ) ) : true;
			},
		);
		if ( ! $moves[ $id ]['left'] ) {
			$look = look_at( $id );
			$lost = array();
			foreach ( $look ? wp_list_filter( $look['rows'], array( 'state' => 'wrong' ) ) : array() as $row ) {
				$lost[] = $row['source'] . ': ' . $row['wrong'];
			}
			$moves[ $id ]['lost'] = array_slice( $lost, 0, 50 );
		}
	}
	return $moves;
}
