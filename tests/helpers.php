<?php
/**
 * Ajutoare pentru teste. Se rulează DOAR pe un WordPress de test (șterge rezervările și evenimentele!):
 *   wp eval-file tests/run.php
 */
defined( 'ABSPATH' ) || exit;

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost' ), true ) ) {
	echo "Testele rulează doar pe un site local (127.0.0.1 / localhost).\n";
	exit( 1 );
}

$GLOBALS['t_ok']   = 0;
$GLOBALS['t_bad']  = array();
$GLOBALS['t_mail'] = array();
add_filter(
	'pre_wp_mail',
	function ( $r, $a ) {
		$GLOBALS['t_mail'][] = $a;
		return empty( $GLOBALS['t_mail_fail'] );
	},
	99,
	2
);

function ok( $cond, $name ) {
	if ( $cond ) {
		++$GLOBALS['t_ok'];
		echo "  ok    $name\n";
	} else {
		$GLOBALS['t_bad'][] = $name;
		echo "  PICAT $name\n";
	}
}

function mails( $to = '', $subject = '' ) {
	return array_values(
		array_filter(
			$GLOBALS['t_mail'],
			function ( $m ) use ( $to, $subject ) {
				return ( ! $to || $m['to'] === $to ) && ( ! $subject || false !== strpos( $m['subject'], $subject ) );
			}
		)
	);
}

function day( $n ) {
	return STM_Helpers::now()->modify( ( $n >= 0 ? '+' : '' ) . $n . ' days' )->format( 'Y-m-d' );
}

function reset_all() {
	global $wpdb;
	foreach ( array( 'stm_theme', 'stm_booking', 'stm_coupon', 'stm_giftcard', 'stm_wait' ) as $type ) {
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'trash', 'auto-draft', 'pending' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( $id, true );
		}
	}
	$wpdb->query( "DELETE FROM {$wpdb->prefix}stm_locks" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%stm_%'" );
	wp_cache_flush();
	$GLOBALS['t_mail'] = array();
	$GLOBALS['t_mail_fail'] = false;
	$_POST = array();
}

function set_opt( $values ) {
	remove_all_filters( 'sanitize_option_stm_settings' );
	update_option( 'stm_settings', array_merge( (array) get_option( 'stm_settings', array() ), $values ) );
}

function theme( $args = array(), $title = 'Eveniment test' ) {
	$id = wp_insert_post( array( 'post_type' => 'stm_theme', 'post_status' => 'publish', 'post_title' => $title ) );
	update_post_meta(
		$id,
		'_stm',
		array_merge(
			array(
				'location' => 'Ferma',
				'duration' => 30,
				'buffer'   => 10,
				'deadline' => 24,
				'open'     => 1,
				'max_people' => 6,
				'days'     => array( array( 'date' => day( 10 ), 'from' => '10:00', 'to' => '13:00' ) ),
				'packages' => array( array( 'name' => 'Standard', 'price' => '600', 'desc' => '' ), array( 'name' => 'Album', 'price' => '900', 'desc' => '' ) ),
				'blocked'  => array(),
			),
			$args
		)
	);
	return $id;
}

function book( $theme, $time = '10:00', $args = array() ) {
	static $n = 0;
	++$n;
	return STM_Bookings::create(
		array_merge(
			array( 'theme' => $theme, 'date' => day( 10 ), 'time' => $time, 'package' => 0, 'name' => 'Client Test ' . $n, 'phone' => '07' . sprintf( '%08d', $n ), 'email' => "client$n@example.test", 'people' => 2, 'consent' => '1' ),
			$args
		)
	);
}

function state( $theme, $time, $date = '' ) {
	$date = $date ? $date : day( 10 );
	$t    = STM_Helpers::theme_public( $theme );
	foreach ( $t['days'] as $d ) {
		foreach ( $d['slots'] as $s ) {
			if ( $d['date'] === $date && $s['time'] === $time ) {
				return $s['state'];
			}
		}
	}
	return null;
}

/** Salvarea din pagina de editare a rezervării, ca în admin. */
function admin_save( $id, $over = array() ) {
	$b = STM_Bookings::get( $id );
	$_POST = array(
		'stm_booking_nonce' => wp_create_nonce( 'stm_booking_save' ),
		'stmb'              => wp_slash(
			array_merge(
				array( 'theme' => $b['theme'], 'date' => substr( (string) $b['start'], 0, 10 ), 'time' => substr( (string) $b['start'], 11, 5 ), 'package' => $b['package'], 'price' => $b['price'], 'name' => $b['name'], 'phone' => $b['phone'], 'email' => $b['email'], 'people' => $b['people'], 'notes' => $b['notes'], 'coupon' => $b['coupon'], 'discount' => $b['discount'], 'status' => $b['status'] ),
				$over
			)
		),
	);
	STM_Bookings::save_admin( $id, get_post( $id ) );
	$_POST = array();
	return STM_Bookings::get( $id );
}

function rendered( $cb ) {
	ob_start();
	call_user_func( $cb );
	return ob_get_clean();
}
