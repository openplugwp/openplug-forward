<?php
/**
 * The page of the plugin, and how things are.
 *
 * @package OpenPlug\Forward
 */

namespace OpenPlug\Forward;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the page.
 *
 * @return array
 */
function settings_page() {
	$log = array( 'log_missing' => array( 1 ) );
	return array(
		'name'     => 'OPForward',
		'title'    => __( 'Redirects', 'openplug-forward' ),
		'menu'     => __( 'Redirects', 'openplug-forward' ),
		'intro'    => esc_html__( 'Takes visitors from old addresses to the right page, and shows you which addresses they look for in vain.', 'openplug-forward' ),
		'load'     => __NAMESPACE__ . '\\handle_list',
		'overview' => __NAMESPACE__ . '\\overview',
		'setup'    => setup_steps(),
		'tabs'     => array(
			'rules'    => array(
				'title'  => __( 'Redirects', 'openplug-forward' ),
				'before' => __NAMESPACE__ . '\\show_told',
				'render' => __NAMESPACE__ . '\\render_rules',
			),
			'missing'  => array(
				'title'  => __( 'Not found', 'openplug-forward' ),
				'count'  => tab_count(),
				'before' => __NAMESPACE__ . '\\show_told',
				'render' => __NAMESPACE__ . '\\render_missing',
			),
			'settings' => array(
				'title'    => __( 'Settings', 'openplug-forward' ),
				'sections' => array(
					array(
						'title'  => __( 'When something changes or breaks', 'openplug-forward' ),
						'text'   => __( 'Links to your pages keep working by themselves. These redirects never hide a page: if you publish something new at the old address, that is what visitors see.', 'openplug-forward' ),
						'fields' => array(
							'follow_slugs' => array(
								'type'  => 'checkbox',
								'label' => __( 'Changed addresses', 'openplug-forward' ),
								'text'  => __( 'Take visitors to the new address when a page, a category or a tag changes its own, or when you change the permalinks', 'openplug-forward' ),
							),
							'ask_deleted'  => array(
								'type'  => 'checkbox',
								'label' => __( 'Deleted pages', 'openplug-forward' ),
								'text'  => __( 'Ask where visitors should go when somebody deletes a published page', 'openplug-forward' ),
							),
							'alert'        => array(
								'type'  => 'checkbox',
								'label' => __( 'Email when something breaks', 'openplug-forward' ),
								'text'  => __( 'Write to me when a redirect or a link leads to nothing, or many people look for a page that is not there', 'openplug-forward' ),
								'help'  => sprintf(
									/* translators: 1: an email address, 2: opening of a link, 3: closing of a link. */
									esc_html__( 'One short email a day at most, to %1$s, and none when there is nothing new. The address is that of the %2$sweekly summary%3$s, in Home.', 'openplug-forward' ),
									'<strong>' . esc_html( Suite::address() ) . '</strong>',
									'<a href="' . esc_url( admin_url( 'admin.php?page=' . Suite::PAGE ) ) . '">',
									'</a>'
								),
							),
						),
					),
					array(
						'title'  => __( 'Addresses not found', 'openplug-forward' ),
						'text'   => __( 'The list in the Not found tab. It keeps the address, the page with the link and how many times it was asked for: nothing about the visitor. Never more than about 5,000.', 'openplug-forward' ),
						'fields' => array(
							'log_missing' => array(
								'type'  => 'checkbox',
								'label' => __( 'Keep the list', 'openplug-forward' ),
								'text'  => __( 'Write down the addresses that don\'t exist', 'openplug-forward' ),
							),
							'skip_files'  => array(
								'type'  => 'checkbox',
								'label' => __( 'Only pages', 'openplug-forward' ),
								'text'  => __( 'Leave out images, scripts and other files', 'openplug-forward' ),
								'when'  => $log,
							),
							'days'        => array(
								'type'  => 'number',
								'label' => __( 'Forget an address after', 'openplug-forward' ),
								'after' => __( 'days without visits', 'openplug-forward' ),
								'min'   => 0,
								'max'   => 3650,
								'help'  => __( '0: never. Those you ignore are always remembered, or they would come back.', 'openplug-forward' ),
								'when'  => $log,
							),
						),
					),
					array(
						'title'  => __( 'Advanced', 'openplug-forward' ),
						'text'   => languages() ? __( 'What search engines are told about the redirects that the plugin adds.', 'openplug-forward' ) : __( 'What search engines are told about the redirects that the plugin adds, and languages made by the theme.', 'openplug-forward' ),
						'closed' => true,
						'fields' => array_filter( array(
							'code'      => array(
								'type'        => 'radio',
								'label'       => __( 'Type of these redirects', 'openplug-forward' ),
								'options'     => array_slice( codes(), 0, 4, true ),
								'recommended' => 301,
								'help'        => __( 'For changed addresses, deleted pages and suggested pages. “Moved for good” makes search engines pass to the new address.', 'openplug-forward' ),
							),
							// A plugin that manages the languages says them by itself.
							'languages' => languages() ? null : array(
								'type'        => 'text',
								'label'       => __( 'Languages made by the theme', 'openplug-forward' ),
								'placeholder' => 'de, it',
								'help'        => sprintf(
									/* translators: 1: an address such as /de/page, 2: an address such as /de/old, 3: an address such as /de/new. */
									__( 'Only if this site has addresses such as %1$s without a plugin for languages: write the codes, with commas. A redirect then works after each: %2$s leads to %3$s. Empty means one language.', 'openplug-forward' ),
									'<code>' . esc_html( base() ) . '/de/page</code>',
									'<code>' . esc_html( base() ) . '/de/old</code>',
									'<code>' . esc_html( base() ) . '/de/new</code>'
								),
								'sanitize'    => static function ( $value ) {
									return implode( ', ', language_codes( is_string( $value ) ? $value : '' ) );
								},
							),
						) ),
					),
				),
			),
		),
	);
}

/**
 * How many addresses are worth a look, for the tab. Only on our page: nobody else sees it.
 *
 * @return string
 */
function tab_count() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared.
	if ( ! isset( $_GET['page'] ) || 'openplug-forward' !== $_GET['page'] || ! get_option( 'openplug_forward_db' ) ) {
		return '';
	}
	$worth = count_missing()['worth'];
	return $worth ? number_format_i18n( $worth ) : '';
}

/**
 * How things are, for the top of the page and for Home.
 *
 * @return array state, title, text, number, label, todo and button (address and text, for what the title says).
 */
function overview() {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	$rules  = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, SUM(enabled = 1 AND ' . in_its_days() . ') AS active, SUM(hits) AS hits FROM %i', table( 'rules' ) ) );
	$total  = $rules ? (int) $rules->total : 0;
	$active = $rules ? (int) $rules->active : 0;
	$lost   = count_missing();
	$keeps  = (bool) settings()->get( 'log_missing' );
	$ask    = count( deleted() );
	$todo   = array();

	$broken = broken();
	if ( $broken ) {
		$one    = reset( $broken );
		$todo[] = array(
			'state'  => 'bad',
			/* translators: %s: number of redirects. */
			'title'  => sprintf( _n( '%s redirect leads to a page that is not there', '%s redirects lead to pages that are not there', count( $broken ), 'openplug-forward' ), number_format_i18n( count( $broken ) ) ),
			/* translators: 1: old address, 2: new address. */
			'text'   => sprintf( empty( $one->circle ) ? __( 'Who opens %1$s is sent to %2$s, and finds nothing.', 'openplug-forward' ) : __( '%1$s leads to %2$s, which leads back to it: nobody arrives.', 'openplug-forward' ), $one->source, $one->target ),
			'url'    => settings()->url( 'rules', array( 'edit' => $one->id ) ),
			'button' => __( 'Choose another page', 'openplug-forward' ),
		);
	}
	if ( $ask ) {
		$todo[] = array(
			'state'  => 'warning',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( '%s deleted page: where should its visitors go?', '%s deleted pages: where should their visitors go?', $ask, 'openplug-forward' ), number_format_i18n( $ask ) ),
			'text'   => __( 'Until you say, who opens the old address reads “not found”.', 'openplug-forward' ),
			'url'    => settings()->url( 'rules' ) . '#openplug-forward-deleted',
			'button' => __( 'Choose', 'openplug-forward' ),
		);
	}
	if ( $keeps && $lost['often'] ) {
		$todo[] = array(
			'state'  => 'warning',
			/* translators: %s: number of addresses. */
			'title'  => sprintf( _n( 'People look for %s address that is not there', 'People look for %s addresses that are not there', $lost['often'], 'openplug-forward' ), number_format_i18n( $lost['often'] ) ),
			'text'   => __( 'Each was opened three times or more. Choose the page they were looking for, or ignore them.', 'openplug-forward' ),
			'url'    => settings()->url( 'missing' ),
			'button' => __( 'See them', 'openplug-forward' ),
		);
	}
	$links = count_links();
	if ( $links['lost'] ) {
		$todo[] = array(
			'state'  => 'warning',
			/* translators: %s: number of links. */
			'title'  => sprintf( _n( '%s link in your pages leads to nothing', '%s links in your pages lead to nothing', $links['lost'], 'openplug-forward' ), number_format_i18n( $links['lost'] ) ),
			'text'   => __( 'Who clicks it reads “not found”. See where it is, and choose the right page.', 'openplug-forward' ),
			'url'    => settings()->url( 'rules', array( 'links' => 1 ) ),
			'button' => __( 'Repair the links', 'openplug-forward' ),
		);
	} elseif ( $links['moved'] ) {
		$todo[] = array(
			'state'  => 'off',
			/* translators: %s: number of links. */
			'title'  => sprintf( _n( '%s link in your pages has an old address', '%s links in your pages have an old address', $links['moved'], 'openplug-forward' ), number_format_i18n( $links['moved'] ) ),
			'text'   => __( 'They work, thanks to the redirects. With the new address visitors arrive sooner.', 'openplug-forward' ),
			'url'    => settings()->url( 'rules', array( 'links' => 1 ) ),
			'button' => __( 'Update the links', 'openplug-forward' ),
		);
	}
	$offer = array_diff_key( others_here(), array_flip( array_filter( (array) settings()->get( '_brought' ), 'is_string' ) ) );
	if ( $offer ) {
		$many   = array_sum( array_column( $offer, 'many' ) );
		$todo[] = array(
			'state'  => 'off',
			/* translators: %s: number of redirects. */
			'title'  => sprintf( _n( '%s redirect of another plugin is on this site', '%s redirects of other plugins are on this site', $many, 'openplug-forward' ), number_format_i18n( $many ) ),
			'text'   => __( 'You can bring them here, so that they are all in one place. You see them first, and you can take it back.', 'openplug-forward' ),
			'url'    => settings()->url( 'rules', array( 'bring' => array_key_first( $offer ) ) ),
			'button' => __( 'Look at them', 'openplug-forward' ),
		);
	}
	if ( ! $keeps ) {
		$todo[] = array(
			'state'  => 'off',
			'title'  => __( 'Addresses not found are not written down', 'openplug-forward' ),
			'text'   => __( 'So nobody can tell which pages your visitors look for in vain.', 'openplug-forward' ),
			'url'    => settings()->url( 'settings' ) . '#openplug-log-missing',
			'button' => __( 'Settings', 'openplug-forward' ),
		);
	}

	$now = array(
		'number' => number_format_i18n( $rules ? (int) $rules->hits : 0 ),
		'label'  => __( 'visits redirected', 'openplug-forward' ),
		'todo'   => $todo,
		'rules'  => $rules,
		'lost'   => $lost,
	);
	if ( $todo && 'off' !== $todo[0]['state'] ) {
		return $now + array(
			'state' => $todo[0]['state'],
			'title' => $todo[0]['title'],
			'text'  => $todo[0]['text'],
		);
	}
	if ( $active ) {
		/* translators: %s: number of redirects. */
		$title = sprintf( _n( '%s redirect at work', '%s redirects at work', $active, 'openplug-forward' ), number_format_i18n( $active ) );
	} else {
		$title = $total ? __( 'No redirect is at work now', 'openplug-forward' ) : __( 'Nothing to redirect yet', 'openplug-forward' );
	}
	$text = settings()->get( 'follow_slugs' ) ? __( 'When you change the address of a page, a category or a tag, its redirect is added by itself.', 'openplug-forward' ) : '';
	if ( $keeps && $lost['worth'] ) {
		/* translators: %s: number of addresses. */
		$text .= ' ' . sprintf( _n( '%s address was not found once or twice: no hurry.', '%s addresses were not found once or twice: no hurry.', $lost['worth'], 'openplug-forward' ), number_format_i18n( $lost['worth'] ) );
	} elseif ( $keeps && $active ) {
		$text .= ' ' . __( 'No person was seen looking for a page in vain.', 'openplug-forward' );
	}
	return $now + array(
		'state' => $active && $keeps ? 'good' : 'off', // Without the list nobody knows whether all is well.
		'title' => $title,
		'text'  => trim( $text ),
	);
}

/**
 * Says how things are, with the button for what matters most.
 */
function render_status() {
	$now   = overview();
	$first = $now['todo'] && 'off' !== $now['todo'][0]['state'] ? array_shift( $now['todo'] ) : null;
	$rules = $now['rules'];
	settings()->status(
		$now['state'],
		$now['title'],
		esc_html( $now['text'] ),
		array(
			__( 'Redirects at work', 'openplug-forward' )   => number_format_i18n( $rules ? (int) $rules->active : 0 ),
			__( 'Visits redirected', 'openplug-forward' )   => $now['number'],
			__( 'Addresses not found', 'openplug-forward' ) => settings()->get( 'log_missing' ) ? number_format_i18n( $now['lost']['worth'] ) : __( 'Not recorded', 'openplug-forward' ),
		),
		static function () use ( $first ) {
			if ( $first ) {
				echo '<a class="button button-primary" href="' . esc_url( $first['url'] ) . '">' . esc_html( $first['button'] ) . '</a> ';
			}
			echo '<a class="button' . ( $first ? '' : ' button-primary' ) . '" href="' . esc_url( settings()->url( 'rules', array( 'add' => 1 ) ) ) . '">' . esc_html__( 'Add a redirect', 'openplug-forward' ) . '</a>';
		}
	);
	// The questions about deleted pages are on this page, right below.
	settings()->todo(
		array_filter(
			$now['todo'],
			static function ( $item ) {
				return false === strpos( $item['url'], '#openplug-forward-deleted' );
			}
		)
	);
}
