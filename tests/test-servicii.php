<?php
/** Google Calendar și actualizările, cu răspunsuri simulate. */
echo "\nGoogle Calendar\n";
reset_all();
delete_option( STM_GCal::GONE );
$pem = (string) shell_exec( 'openssl genrsa 2048 2>/dev/null' ); // cheie de unică folosință
set_opt( array( 'gcal_enabled' => 1, 'gcal_calendar_id' => 'cal@test', 'gcal_json' => STM_Helpers::encrypt( wp_json_encode( array( 'client_email' => 'a@b.test', 'private_key' => $pem ) ) ) ) );
$GLOBALS['g'] = array( 'mode' => 'ok', 'calls' => array(), 'events' => array() );
$fake = function ( $pre, $args, $url ) {
	$g = &$GLOBALS['g'];
	$r = function ( $code, $body ) {
		return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	if ( false !== strpos( $url, 'oauth2' ) ) {
		$g['calls'][] = 'TOKEN';
		return $r( 200, array( 'access_token' => 'tok' . count( $g['calls'] ), 'expires_in' => 3600 ) );
	}
	if ( false === strpos( $url, 'googleapis.com/calendar' ) ) {
		return $pre;
	}
	$g['calls'][] = $args['method'];
	if ( 'down' === $g['mode'] ) {
		return new WP_Error( 'http_request_failed', 'timeout' );
	}
	if ( '401' === $g['mode'] ) {
		$g['mode'] = 'ok';
		return $r( 401, array( 'error' => array( 'message' => 'Invalid Credentials' ) ) );
	}
	if ( ! empty( $g['bad'] ) && isset( $args['body'] ) && false !== strpos( $args['body'], $g['bad'] ) ) {
		return $r( 400, array( 'error' => array( 'message' => 'Bad Request' ) ) );
	}
	$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : array();
	$path = rawurldecode( basename( wp_parse_url( $url, PHP_URL_PATH ) ) );
	if ( 'POST' === $args['method'] ) {
		$id = isset( $body['id'] ) ? $body['id'] : 'gen' . count( $g['events'] );
		// Google păstrează ID-ul și după ștergere: aceeași valoare nu mai poate fi adăugată, doar actualizată.
		if ( isset( $g['events'][ $id ] ) || isset( $g['deleted'][ $id ] ) ) {
			return $r( 409, array( 'error' => array( 'message' => 'duplicate' ) ) );
		}
		$g['events'][ $id ] = $body;
		if ( 'lost' === $g['mode'] ) {
			$g['mode'] = 'ok';
			return new WP_Error( 'http_request_failed', 'timeout' ); // salvat la Google, răspuns pierdut
		}
		return $r( 200, array( 'id' => $id ) );
	}
	if ( 'PUT' === $args['method'] && isset( $g['deleted'][ $path ] ) && empty( $g['noput'] ) ) {
		unset( $g['deleted'][ $path ] );
		$g['events'][ $path ] = $body;
		return $r( 200, array( 'id' => $path ) );
	}
	if ( ! isset( $g['events'][ $path ] ) ) {
		return $r( 404, array( 'error' => array( 'message' => 'Not Found' ) ) );
	}
	if ( 'DELETE' === $args['method'] ) {
		unset( $g['events'][ $path ] );
		$g['deleted'][ $path ] = 1;
		return $r( 204, null );
	}
	$g['events'][ $path ] = $body;
	return $r( 200, array( 'id' => $path ) );
};
add_filter( 'pre_http_request', $fake, 999, 3 );
$t  = theme();
$id = book( $t, '10:00' );
ok( 1 === count( $GLOBALS['g']['events'] ), 'rezervarea ajunge în calendar' );
ok( (bool) preg_match( '/^[a-v0-9]{5,1024}$/', (string) key( $GLOBALS['g']['events'] ) ), 'ID acceptat de Google' );
$GLOBALS['g']['mode'] = 'down';
$b = book( $t, '10:40' );
ok( ! is_wp_error( $b ) && 1 === STM_GCal::waiting(), 'Google căzut: rezervarea se salvează, calendarul așteaptă' );
STM_GCal::retry();
$GLOBALS['g']['mode'] = 'ok';
STM_GCal::retry();
ok( 2 === count( $GLOBALS['g']['events'] ) && 0 === STM_GCal::waiting(), 'reîncercarea o pune în calendar' );
$GLOBALS['g']['mode'] = 'lost';
$c = book( $t, '11:20' );
STM_GCal::retry();
ok( 3 === count( $GLOBALS['g']['events'] ) && 0 === STM_GCal::waiting(), 'răspuns pierdut: ședința nu apare de două ori' );
$GLOBALS['g']['mode'] = 'down';
STM_Bookings::set_status( $c, 'cancelled' );
wp_delete_post( $c, true );
$GLOBALS['g']['mode'] = 'ok';
STM_GCal::retry();
ok( 2 === count( $GLOBALS['g']['events'] ) && 0 === STM_GCal::waiting(), 'ștergere eșuată: se reia, chiar dacă rezervarea nu mai există' );
$GLOBALS['g']['mode'] = '401';
ok( STM_GCal::sync( $b ), 'token expirat: încearcă o dată cu unul nou' );
$n = count( $GLOBALS['g']['events'] );
STM_Bookings::set_status( $b, 'cancelled' );
STM_Bookings::set_status( $b, 'confirmed' );
ok( count( $GLOBALS['g']['events'] ) === $n && 0 === STM_GCal::waiting(), 'anulată, apoi reactivată: revine în calendar' );
$GLOBALS['g']['noput'] = true;
STM_Bookings::set_status( $b, 'cancelled' );
STM_Bookings::set_status( $b, 'confirmed' );
ok( count( $GLOBALS['g']['events'] ) === $n && 0 === STM_GCal::waiting(), 'ID-ul vechi refuzat de Google: se adaugă cu unul nou' );
$GLOBALS['g']['noput'] = false;
$GLOBALS['g']['bad']   = 'Nume Refuzat';
$x1 = book( $t, '11:20', array( 'name' => 'Nume Refuzat' ) );
$GLOBALS['g']['mode'] = 'down';
$x2 = book( $t, '12:00' );
$GLOBALS['g']['mode'] = 'ok';
STM_GCal::retry();
ok( 1 === STM_GCal::waiting() && '' !== get_post_meta( $x2, '_stm_gcal_id', true ), 'o rezervare refuzată nu le ține în loc pe celelalte' );
$GLOBALS['g']['bad'] = '';
STM_GCal::retry();
$t   = theme( array( 'days' => array( array( 'date' => day( 10 ), 'from' => '14:00', 'to' => '16:00' ) ) ), 'Alt eveniment' );
$old = book( $t, '14:00', array( 'email' => 'sters@example.test' ) );
update_post_meta( $old, '_stm_start', day( -3 ) . ' 12:40' );
$n = count( $GLOBALS['g']['events'] );
STM_Privacy::erase( 'sters@example.test' );
ok( count( $GLOBALS['g']['events'] ) === $n - 1, 'ștergerea GDPR scoate ședința și din calendar' );
set_opt( array( 'gcal_enabled' => 0, 'gcal_json' => '' ) );
remove_filter( 'pre_http_request', $fake, 999 );

echo "\nActualizări din GitHub\n";
$GLOBALS['gh'] = 'api';
$gh = function ( $pre, $args, $url ) {
	$r = function ( $code, $body = '', $h = array() ) {
		return array( 'headers' => $h, 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	if ( false === strpos( $url, 'github.com' ) ) {
		return $pre;
	}
	if ( 'none' === $GLOBALS['gh'] ) {
		return new WP_Error( 'x', 'fără internet' );
	}
	if ( false !== strpos( $url, 'api.github.com' ) ) {
		return 'api' === $GLOBALS['gh'] ? $r( 200, wp_json_encode( array( 'tag_name' => 'v9.1.0', 'zipball_url' => 'https://z', 'html_url' => 'https://h', 'assets' => array( array( 'name' => 'sterea-mini-9.1.0.zip', 'browser_download_url' => 'https://github.com/a.zip' ) ) ) ) ) : $r( 403 );
	}
	if ( preg_match( '#/releases/latest$#', $url ) ) {
		return $r( 302, '', array( 'location' => 'https://github.com/mariansterea/sterea-mini/releases/tag/v9.2.0' ) );
	}
	return $r( false !== strpos( $url, '/sterea-mini-9.2.0.zip' ) ? 302 : 404 );
};
add_filter( 'pre_http_request', $gh, 999, 3 );
delete_site_option( STM_Updater::LAST );
$r = STM_Updater::release( true );
ok( '9.1.0' === $r['version'] && 'https://github.com/a.zip' === $r['package'], 'prin API' );
$GLOBALS['gh'] = 'web';
$r = STM_Updater::release( true );
ok( '9.2.0' === $r['version'] && false !== strpos( $r['package'], '/download/v9.2.0/sterea-mini-9.2.0.zip' ), 'API blocat (limita hostingului): află versiunea de pe pagina de release-uri' );
$GLOBALS['gh'] = 'none';
$r = STM_Updater::release( true );
ok( '9.2.0' === $r['version'], 'GitHub căzut: rămâne ultimul rezultat bun' );
remove_filter( 'pre_http_request', $gh, 999 );
delete_site_option( STM_Updater::LAST );
delete_site_transient( STM_Updater::TRANSIENT );
