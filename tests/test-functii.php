<?php
/** Aceeași cerere trimisă de două ori, limite, mutarea de către client, lista de așteptare, .ics, GDPR. */

function api_post( $path, $body, $ip = '10.0.0.1' ) {
	$_SERVER['REMOTE_ADDR'] = $ip;
	$r = new WP_REST_Request( 'POST', '/stm/v1' . $path );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	$res = rest_do_request( $r );
	return array( $res->get_status(), $res->get_data() );
}
function form( $t, $time, $over = array() ) {
	return array_merge( array( 'theme' => $t, 'date' => day( 10 ), 'time' => $time, 'package' => 0, 'package_name' => 'Standard', 'name' => 'Ana Pop', 'phone' => '0722000111', 'email' => 'ana@example.test', 'people' => '2', 'consent' => '1' ), $over );
}
function n_bookings() {
	return count( get_posts( array( 'post_type' => 'stm_booking', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) );
}

echo "\nCereri repetate și limite\n";
reset_all();
$t   = theme();
$req = str_repeat( 'a1', 16 );
list( $c1, $d1 ) = api_post( '/book', form( $t, '10:00', array( 'req' => $req ) ) );
$before = count( $GLOBALS['t_mail'] );
list( $c2, $d2 ) = api_post( '/book', form( $t, '10:00', array( 'req' => $req ) ) );
ok( 200 === $c1 && 200 === $c2 && 1 === n_bookings(), 'aceeași cerere de două ori: o singură rezervare, ambele răspunsuri OK' );
ok( count( $GLOBALS['t_mail'] ) === $before, 'cererea repetată nu mai trimite emailuri' );
list( $c, $d ) = api_post( '/book', form( $t, '10:00', array( 'req' => str_repeat( 'b2', 16 ), 'email' => 'alt@example.test', 'phone' => '0733000222' ) ) );
ok( 409 === $c && 'stm_taken' === $d['code'], 'altcineva la aceeași oră primește „ocupat”' );
list( $c, $d ) = api_post( '/book', form( $t, '10:40', array( 'req' => $req, 'email' => 'alt@example.test' ) ) );
ok( 409 === $c && 1 === n_bookings() && false === strpos( wp_json_encode( $d, JSON_UNESCAPED_UNICODE ), '10:00' ), 'același cod de cerere cu alt email: nu arată datele rezervării' );
list( $c, $d ) = api_post( '/book', form( $t, '11:20', array( 'package_name' => 'Pachet vechi', 'email' => 'x@example.test', 'phone' => '0744000333' ) ) );
ok( 409 === $c && 'stm_package' === $d['code'], 'pachet redenumit între timp: clientul alege din nou' );
list( $c ) = api_post( '/book', array_diff_key( form( $t, '11:20', array( 'email' => 'y@example.test', 'phone' => '0744000334' ) ), array( 'package_name' => 1 ) ) );
ok( 200 === $c, 'formularul vechi (fără câmpurile noi) merge în continuare' );
for ( $i = 0; $i < 12; $i++ ) { api_post( '/book', form( $t, '12:00', array( 'phone' => '1' ) ), '10.0.0.9' ); }
list( $c ) = api_post( '/book', form( $t, '12:00', array( 'email' => 'z@example.test', 'phone' => '0755000333' ) ), '10.0.0.9' );
ok( 200 === $c, '12 greșeli de completare nu blochează rezervarea' );

$t = theme( array( 'days' => array( array( 'date' => day( 10 ), 'from' => '14:00', 'to' => '16:00' ) ) ), 'Alt eveniment' );
list( $c, $d ) = api_post( '/book', array_merge( form( $t, '14:00', array( 'email' => 'w@example.test', 'phone' => '0755000999' ) ), array( 'package' => null, 'package_name' => '' ) ), '10.0.0.8' );
ok( 'stm_package' === ( isset( $d['code'] ) ? $d['code'] : '' ), 'fără pachet ales: nu se rezervă primul pachet' );
$g = STM_Giftcards::create( array( 'kind' => 'package', 'theme' => $t, 'package' => '', 'to' => 'Ana', 'from' => 'Dan', 'buyer_name' => 'Dan Pop', 'buyer_email' => 'd@example.test', 'buyer_phone' => '0722333444', 'consent' => '1' ) );
ok( is_wp_error( $g ) && 'stm_gift_package' === $g->get_error_code(), 'fără pachet ales: nu se comandă card pentru primul pachet' );

echo "\nCoduri ghicite\n";
reset_all();
$t    = theme();
$last = '';
$bad  = 0;
for ( $i = 0; $i < 20; $i++ ) {
	list( , $d ) = api_post( '/book', form( $t, '10:00', array( 'coupon' => 'MS-2612-AAA' . $i ) ), '10.0.0.7' );
	$bad += 'stm_coupon' === $d['code'] ? 1 : 0;
}
ok( 8 === $bad, 'cel mult 8 coduri încercate prin rezervare, apoi stop' );
list( $c ) = api_post( '/coupon', array( 'code' => 'X1', 'theme' => $t, 'package' => 0 ), '10.0.0.7' );
ok( 429 === $c, 'aceeași limită și la butonul „Aplică”' );
list( $c ) = api_post( '/book', form( $t, '10:00' ), '10.0.0.7' );
ok( 200 === $c, 'fără cod, tot poate rezerva' );

echo "\nDată schimbată din pagina rezervării\n";
reset_all();
$t  = theme();
$id = book( $t, '10:00', array( 'email' => 'mut@example.test' ) );
$GLOBALS['t_mail'] = array();
admin_save( $id, array( 'time' => '11:20' ) );
ok( 0 === count( mails( 'mut@example.test' ) ), 'fără bifă: clientul nu primește email' );
admin_save( $id, array( 'time' => '12:00', 'notify_move' => '1' ) );
ok( 1 === count( mails( 'mut@example.test' ) ), 'cu bifă: un singur email' );

echo "\nMutarea de către client\n";
reset_all();
set_opt( array( 'client_move' => 0 ) );
$t = theme();
$id = book( $t, '10:00' );
ok( is_wp_error( STM_Emails::client_move( $id, day( 10 ) . ' 11:20' ) ), 'oprită implicit' );
ok( false !== strpos( mails( '', 'Rezervare confirmată' )[0]['message'], 'Nu mai poți ajunge?' ), 'emailul rămâne cu linkul de anulare' );
set_opt( array( 'client_move' => 1 ) );
$other = book( $t, '10:40' );
ok( is_wp_error( STM_Emails::client_move( $id, day( 10 ) . ' 10:40' ) ), 'nu se poate muta pe o oră ocupată' );
ok( is_wp_error( STM_Emails::client_move( $id, day( 10 ) . ' 10:55' ) ), 'nu se poate muta pe o oră din afara programului' );
ok( true === STM_Emails::client_move( $id, day( 10 ) . ' 11:20' ) && 'free' === state( $t, '10:00' ) && 'taken' === state( $t, '11:20' ), 'mutarea eliberează ora veche și o ocupă pe cea nouă' );
ok( true === STM_Emails::client_move( $id, day( 10 ) . ' 12:00' ) && is_wp_error( STM_Emails::client_move( $id, day( 10 ) . ' 10:00' ) ), 'cel mult două mutări' );
$late = theme( array( 'deadline' => 24, 'days' => array( array( 'date' => day( 0 ), 'from' => '00:10', 'to' => '23:50' ), array( 'date' => day( 1 ), 'from' => '00:10', 'to' => '23:50' ), array( 'date' => day( 5 ), 'from' => '10:00', 'to' => '12:00' ) ) ), 'Termen' );
$x = book( $late, '10:00', array( 'date' => day( 5 ) ) );
update_post_meta( $x, '_stm_start', STM_Helpers::now()->modify( '+3 hours' )->format( 'Y-m-d H:i' ) );
ok( is_wp_error( STM_Emails::client_move( $x, day( 5 ) . ' 10:40' ) ), 'nu se poate muta după termenul evenimentului' );
// Alt eveniment în aceeași zi, suprapus.
$t2 = theme( array(), 'Al doilea' );
$b2 = book( $t2, '10:00' );
ok( ! is_wp_error( $b2 ) && is_wp_error( STM_Emails::client_move( $b2, day( 10 ) . ' 12:00' ) ), 'nu se poate muta peste o rezervare de la alt eveniment' );
set_opt( array( 'client_move' => 0 ) );

echo "\nLista de așteptare\n";
reset_all();
set_opt( array( 'wait_enabled' => 0 ) );
$t = theme( array( 'days' => array( array( 'date' => day( 10 ), 'from' => '10:00', 'to' => '10:30' ) ) ), 'Un singur loc' );
$w = array( 'theme' => $t, 'name' => 'Ion', 'email' => 'Ion@example.test', 'consent' => '1' );
list( $c ) = api_post( '/waitlist', $w );
ok( 404 === $c, 'oprită implicit' );
$features = rest_do_request( new WP_REST_Request( 'GET', '/stm/v1/themes' ) )->get_data()['features'];
ok( false === $features['wait'] && true === $features['retry'], 'formularul află că lista e oprită' );
set_opt( array( 'wait_enabled' => 1 ) );
list( $c, $d ) = api_post( '/waitlist', $w );
ok( 409 === $c && 'stm_wait_free' === $d['code'], 'nu te poți înscrie cât sunt locuri libere' );
$id = book( $t, '10:00' );
list( $c ) = api_post( '/waitlist', $w );
api_post( '/waitlist', $w );
api_post( '/waitlist', array_merge( $w, array( 'email' => 'dan@example.test', 'name' => 'Dan' ) ) );
ok( 200 === $c && 2 === count( STM_Waitlist::ids( $t ) ), 'înscriere; același email nu apare de două ori' );
STM_Waitlist::notify();
ok( ! mails( 'ion@example.test' ), 'fără loc liber nu pleacă niciun email' );
wp_clear_scheduled_hook( STM_Waitlist::CRON );
STM_Bookings::set_status( $id, 'cancelled' );
ok( (bool) wp_next_scheduled( STM_Waitlist::CRON ), 'anularea programează anunțul' );
$GLOBALS['t_mail_fail'] = true;
STM_Waitlist::notify();
$GLOBALS['t_mail_fail'] = false;
$GLOBALS['t_mail']      = array();
STM_Waitlist::notify();
STM_Waitlist::notify();
ok( 1 === count( mails( 'ion@example.test', 'S-a eliberat un loc' ) ) && 1 === count( mails( 'dan@example.test', 'S-a eliberat un loc' ) ), 'fiecare e anunțat o dată, și după un email eșuat' );
$id = book( $t, '10:00', array( 'email' => 'dan@example.test' ) );
STM_Waitlist::notify();
STM_Bookings::set_status( $id, 'cancelled' );
STM_Waitlist::notify();
ok( 2 === count( mails( 'ion@example.test', 'S-a eliberat un loc' ) ) && 1 === count( mails( 'dan@example.test', 'S-a eliberat un loc' ) ), 'locul luat și eliberat din nou: anunțăm iar, dar nu pe cine a rezervat' );
$m = STM_Helpers::theme_meta( $t );
$m['days'][0]['date'] = day( -40 );
update_post_meta( $t, '_stm', $m );
STM_Waitlist::notify();
ok( ! STM_Waitlist::ids(), 'înscrierile se șterg la 30 de zile după eveniment' );
set_opt( array( 'wait_enabled' => 0 ) );

echo "\nCalendar .ics\n";
reset_all();
$t   = theme( array( 'location' => 'Ferma; Lac, sud', 'client_info' => "Rând unu\r\nRând doi cu multe diacritice: șțăîâ șțăîâ șțăîâ șțăîâ șțăîâ șțăîâ șțăîâ" ), 'Crăciun & vis' );
$b   = STM_Bookings::get( book( $t, '10:00' ) );
$ics = STM_Emails::ics_body( $b );
$utc = ( new DateTimeImmutable( $b['start'], wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
ok( false !== strpos( $ics, "DTSTART:$utc\r\n" ), 'ora corectă, în UTC' );
ok( false !== strpos( $ics, 'LOCATION:Ferma\; Lac\, sud' ) && false !== strpos( $ics, 'Crăciun & vis' ), 'textul e escapat corect' );
ok( 75 >= max( array_map( 'strlen', explode( "\r\n", $ics ) ) ) && mb_check_encoding( $ics, 'UTF-8' ), 'rânduri de cel mult 75 de octeți, diacritice întregi' );
ok( false !== strpos( str_replace( "\r\n ", '', $ics ), 'Rând unu\nRând doi cu multe diacritice: șțăîâ' ), 'rândurile rupte se refac la citire' );

echo "\nDate personale (GDPR)\n";
reset_all();
$t = theme();
$a = book( $t, '10:00', array( 'email' => 'gdpr@example.test', 'notes' => 'secret' ) );
$f = book( $t, '10:40', array( 'email' => 'gdpr@example.test' ) );
$z = book( $t, '11:20' );
update_post_meta( $a, '_stm_start', day( -5 ) . ' 10:00' );
$e = STM_Privacy::export( 'gdpr@example.test' );
ok( 2 === count( $e['data'] ) && $e['done'] && false !== strpos( wp_json_encode( $e ), 'secret' ), 'exportul conține rezervările clientului' );
$r  = STM_Privacy::erase( 'gdpr@example.test' );
$ba = STM_Bookings::get( $a );
ok( $r['items_removed'] && $r['items_retained'] && '' === $ba['phone'] . $ba['email'] . $ba['notes'] && 'Client șters' === $ba['name'], 'rezervarea trecută e anonimizată' );
ok( '600' === (string) $ba['price'] && false === strpos( get_the_title( $a ), 'Test' ), 'suma rămâne, numele dispare și din titlu' );
ok( 'gdpr@example.test' === STM_Bookings::get( $f )['email'] && '' !== STM_Bookings::get( $z )['email'], 'rezervarea viitoare și ceilalți clienți rămân' );
