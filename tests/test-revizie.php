<?php
/** Probleme găsite la revizia independentă a versiunii 1.10.0: carduri, lista de așteptare, stări schimbate în paralel. */

function gift( $t, $package = 0 ) {
	$g = STM_Giftcards::create( array( 'kind' => 'package', 'theme' => $t, 'package' => $package, 'occasion' => 'Cu drag', 'to' => 'Ana', 'from' => 'Dan', 'buyer_name' => 'Dan Pop', 'buyer_email' => 'dan.b@example.test', 'buyer_phone' => '0722333444', 'consent' => '1' ) );
	STM_Giftcards::mark_paid( $g );
	return $g;
}
function gift_state( $g ) {
	return STM_Giftcards::meta( $g )['status'] . ' ' . STM_Giftcards::balance( $g );
}
function gift_save( $g, $over = array() ) {
	$m     = STM_Giftcards::meta( $g );
	$_POST = array( 'stm_gift_nonce' => wp_create_nonce( 'stm_gift_save' ), 'stmg' => wp_slash( array_merge( $m, $over ) ) );
	STM_Giftcards::save( $g, get_post( $g ) );
	$_POST = array();
}

echo "\nCarduri cadou: anularea dă banii înapoi\n";
reset_all();
set_opt( array( 'gift_enabled' => 1 ) );
$t = theme();
$g = gift( $t );
$c = STM_Giftcards::code( $g );
$b = book( $t, '10:00', array( 'coupon' => $c ) );
ok( 'used 0' === gift_state( $g ) && is_wp_error( book( $t, '10:40', array( 'coupon' => $c ) ) ), 'card folosit integral: nu mai merge a doua oară' );
STM_Bookings::set_status( $b, 'cancelled' );
ok( 'paid 600' === gift_state( $g ), 'rezervare anulată: cardul e din nou valabil' );
$b2 = book( $t, '10:40', array( 'coupon' => $c ) );
ok( ! is_wp_error( $b2 ) && 'used 0' === gift_state( $g ), 'se poate rezerva din nou cu el' );
ok( ! STM_Bookings::set_status( $b, 'confirmed' ), 'prima rezervare nu se mai reactivează pe banii deja folosiți' );
wp_trash_post( $b2 );
ok( 'paid 600' === gift_state( $g ), 'și rezervarea mutată în coș eliberează cardul' );
gift_save( $g, array( 'status' => 'used', 'seen' => 'paid' ) );
$x = book( $t, '11:20' );
STM_Giftcards::resync( $g );
ok( 'used 600' === gift_state( $g ), 'marcat de mână „Folosit”: rămâne folosit' );
gift_save( $g, array( 'status' => 'paid', 'seen' => 'used' ) );
$b3 = book( $t, '12:00', array( 'coupon' => $c ) );
STM_Bookings::set_status( $b3, 'cancelled' );
gift_save( $g, array( 'status' => 'used', 'seen' => 'used' ) );
ok( 'paid 600' === gift_state( $g ), 'pagina cardului deschisă dinainte nu îl blochează la salvare' );

echo "\nCarduri blocate de versiunile vechi\n";
$old = STM_Giftcards::meta( $g );
unset( $old['manual'] );
$old['status'] = 'used';
update_post_meta( $g, STM_Giftcards::META, $old );
$g2 = gift( $t );
$m2 = array_diff_key( STM_Giftcards::meta( $g2 ), array( 'manual' => 1 ) );
$m2['status'] = 'used';
update_post_meta( $g2, STM_Giftcards::META, $m2 );
STM_Giftcards::resync_all();
ok( 'used 600' === gift_state( $g ) && array( $g ) === STM_Giftcards::to_review(), 'actualizarea nu reactivează nimic singură; arată doar cardul cu rezervare anulată' );
$g3 = gift( $t );
$b3 = book( theme( array( 'days' => array( array( 'date' => day( 11 ), 'from' => '10:00', 'to' => '12:00' ) ) ) ), '10:00', array( 'date' => day( 11 ) ) );
$m3 = array_diff_key( STM_Giftcards::meta( $g3 ), array( 'manual' => 1 ) );
$m3['status']  = 'used';
$m3['booking'] = $b3;
update_post_meta( $g3, STM_Giftcards::META, $m3 );
wp_delete_post( $b3, true );
STM_Giftcards::resync_all();
ok( in_array( $g3, STM_Giftcards::to_review(), true ), 'apare și cardul a cărui rezervare a fost ștearsă definitiv' );
STM_Giftcards::review( $g3, false );
STM_Giftcards::review( $g, true );
STM_Giftcards::resync_all();
ok( 'paid 600' === gift_state( $g ) && 'used 600' === gift_state( $g2 ) && ! STM_Giftcards::to_review(), '„Reactivează cardul” îl face din nou valabil' );

echo "\nPagina rezervării deschisă dinainte\n";
reset_all();
$t  = theme();
$id = book( $t, '10:00', array( 'email' => 'norm@example.test' ) );
$GLOBALS['t_mail'] = array();
delete_transient( 'stm_notice_1' );
$r = admin_save( $id, array( 'time' => '11:20', 'seen' => $t . '|' . day( 10 ) . ' 10:00|confirmed', 'notify_move' => '1' ) );
ok( day( 10 ) . ' 11:20' === $r['start'] && 1 === count( mails( 'norm@example.test' ) ) && ! get_transient( 'stm_notice_1' ), 'editare obișnuită: se mută, un email, fără avertisment' );
reset_all();
$t    = theme();
$id   = book( $t, '10:00', array( 'email' => 'vechi@example.test' ) );
$seen = $t . '|' . day( 10 ) . ' 10:00|confirmed';
STM_Bookings::move( $id, day( 10 ) . ' 12:00' );
$GLOBALS['t_mail'] = array();
$r = admin_save( $id, array( 'time' => '10:00', 'status' => 'confirmed', 'seen' => $seen, 'notify_move' => '1', 'notes' => 'aduce câinele' ) );
ok( day( 10 ) . ' 12:00' === $r['start'] && 'aduce câinele' === $r['notes'] && ! mails( 'vechi@example.test' ), 'mutarea clientului rămâne, nota se salvează, niciun email' );
ok( false !== strpos( (string) get_transient( 'stm_notice_1' ), 'rezervarea a fost schimbată' ), 'fotograful află că s-a schimbat' );
STM_Bookings::set_status( $id, 'cancelled' );
$GLOBALS['t_mail'] = array();
$r = admin_save( $id, array( 'status' => 'confirmed', 'seen' => $t . '|' . day( 10 ) . ' 12:00|confirmed' ) );
ok( 'cancelled' === $r['status'] && ! mails( 'vechi@example.test' ), 'rezervarea anulată de client nu e reînviată' );
ob_start();
STM_Bookings::box( get_post( $id ) );
ok( false !== strpos( ob_get_clean(), 'name="stmb[seen]" value="' . $t . '|' . day( 10 ) . ' 12:00|cancelled"' ), 'pagina ține minte ce a fost afișat' );

echo "\nReactivare peste altă ședință\n";
reset_all();
$t  = theme();
$t2 = theme( array( 'days' => array( array( 'date' => day( 10 ), 'from' => '10:10', 'to' => '13:00' ) ) ), 'Al doilea' );
$a  = book( $t, '10:00', array( 'email' => 'a@example.test' ) );
STM_Bookings::set_status( $a, 'cancelled' );
book( $t2, '10:10' );
$GLOBALS['t_mail'] = array();
ok( ! STM_Bookings::set_status( $a, 'confirmed' ) && ! mails( 'a@example.test' ), 'butonul refuză, clientul nu primește „Te așteptăm”' );
ok( 'cancelled' === admin_save( $a, array( 'status' => 'confirmed' ) )['status'] && ! mails( 'a@example.test' ), 'refuză și din pagina rezervării' );
ok( 'confirmed' === admin_save( $a, array( 'status' => 'confirmed', 'time' => '12:00' ) )['status'], 'merge la o oră liberă' );
$z = book( $t, '10:00', array( 'email' => 'z@example.test' ) );
ok( is_wp_error( $z ), 'orele care se suprapun nu se pot rezerva' );
STM_Bookings::set_status( $a, 'cancelled' );
$a = book( $t, '12:00' );
wp_trash_post( $a );
$y = STM_Bookings::create( array( 'theme' => $t2, 'date' => day( 10 ), 'time' => '12:10', 'package' => 0, 'name' => 'Alt Client', 'phone' => '0799000111', 'email' => 'y@example.test', 'consent' => '1' ) );
wp_untrash_post( $a );
ok( ! is_wp_error( $y ) && 'cancelled' === STM_Bookings::get( $a )['status'], 'scoasă din coș peste altă ședință: revine ca anulată' );
$p = book( $t2, '10:50', array( 'email' => 'trecut@example.test' ) );
STM_Bookings::set_status( $p, 'cancelled' );
update_post_meta( $p, '_stm_start', day( -5 ) . ' 10:00' );
$GLOBALS['t_mail'] = array();
STM_Bookings::set_status( $p, 'confirmed' );
ok( ! mails( 'trecut@example.test' ), 'o ședință trecută nu primește „Te așteptăm”' );

echo "\nCerere repetată cu alte date\n";
reset_all();
$t   = theme();
$req = str_repeat( 'c3', 16 );
api_post( '/book', form( $t, '10:00', array( 'req' => $req ) ), '10.0.1.1' );
foreach ( array( 'alt pachet' => array( 'package' => 1, 'package_name' => 'Album' ), 'alt telefon' => array( 'phone' => '0722999888' ), 'altă oră' => array( 'time' => '11:20' ) ) as $what => $over ) {
	list( $c, $d ) = api_post( '/book', form( $t, '10:00', array_merge( array( 'req' => $req ), $over ) ), '10.0.1.1' );
	ok( 409 === $c && 'stm_exists' === $d['code'] && false !== strpos( $d['message'], '600 lei' ) && 1 === n_bookings(), $what . ': spune ce s-a rezervat, fără a doua rezervare' );
}
list( $c, $d ) = api_post( '/book', form( $t, '11:20', array( 'package_price' => '500', 'email' => 'pret@example.test', 'phone' => '0711222333' ) ), '10.0.1.2' );
ok( 409 === $c && 'stm_package' === $d['code'], 'preț schimbat cu pagina deschisă: clientul îl vede întâi' );
list( $c ) = api_post( '/book', form( $t, '11:20', array( 'package_price' => '600', 'email' => 'pret@example.test', 'phone' => '0711222333' ) ), '10.0.1.2' );
ok( 200 === $c, 'același preț: rezervarea merge' );

echo "\nCerere întreruptă înainte de emailuri\n";
reset_all();
$t    = theme();
$stop = function () {
	throw new RuntimeException( 'oprit' );
};
add_action( 'stm_booking_created', $stop, 1 );
try {
	book( $t, '10:00', array( 'email' => 'cazut@example.test' ) );
} catch ( RuntimeException $e ) {
	unset( $e );
}
remove_action( 'stm_booking_created', $stop, 1 );
$id = get_posts( array( 'post_type' => 'stm_booking', 'numberposts' => 1, 'fields' => 'ids' ) )[0];
STM_Bookings::finish_interrupted();
ok( ! mails( 'cazut@example.test' ), 'nu se bagă peste o cerere încă în lucru' );
update_post_meta( $id, STM_Bookings::UNSENT, time() - 3600 );
STM_Bookings::finish_interrupted();
STM_Bookings::finish_interrupted();
ok( 1 === count( mails( 'cazut@example.test' ) ) && 1 === count( mails( '', 'Rezervare nouă' ) ), 'emailurile pleacă la rularea următoare, o singură dată' );
$ok = book( $t, '10:40' );
ok( '' === get_post_meta( $ok, STM_Bookings::UNSENT, true ), 'o rezervare normală nu rămâne marcată' );

echo "\nReamintiri\n";
reset_all();
set_opt( array( 'reminders' => 1 ) );
$t  = theme();
$id = book( $t, '10:00', array( 'email' => 'rem@example.test', 'name' => 'Rem Client' ) );
STM_Bookings::move( $id, STM_Helpers::now()->modify( '+20 hours' )->format( 'Y-m-d H:i' ) );
$GLOBALS['t_mail_fail'] = true;
for ( $i = 0; $i < 8; $i++ ) { STM_Emails::reminders(); }
ok( false !== strpos( rendered( array( 'STM_Dashboard', 'render' ) ), 'Reamintiri netrimise' ), 'Dashboard-ul arată reamintirea netrimisă' );
$GLOBALS['t_mail_fail'] = false;
$GLOBALS['t_mail']      = array();
STM_Emails::reminders();
STM_Emails::reminders();
ok( 1 === count( mails( 'rem@example.test', 'Reamintire' ) ), 'după 8 ore de pană reamintirea tot pleacă, o dată' );

echo "\nLista de așteptare, situații reale\n";
reset_all();
set_opt( array( 'wait_enabled' => 1, 'gift_book_url' => '' ) );
$t  = theme( array( 'days' => array( array( 'date' => day( 10 ), 'from' => '10:00', 'to' => '11:50' ) ) ), 'Trei locuri' );
$b1 = book( $t, '10:00' );
$b2 = book( $t, '10:40' );
$b3 = book( $t, '11:20' );
$w  = array( 'theme' => $t, 'name' => 'Ion', 'email' => 'ion@example.test', 'consent' => '1' );
STM_Waitlist::join( $w );
$told = function () {
	return count( mails( 'ion@example.test', 'S-a eliberat un loc' ) );
};
STM_Bookings::set_status( $b1, 'cancelled' );
STM_Waitlist::notify();
ok( 1 === $told(), 'loc eliberat: un email' );
$b1 = book( $t, '10:00' );
STM_Bookings::set_status( $b1, 'cancelled' );
STM_Waitlist::notify();
ok( 2 === $told(), 'luat și eliberat din nou între două rulări: anunță iar' );
STM_Bookings::set_status( $b2, 'cancelled' );
STM_Waitlist::notify();
STM_Waitlist::notify();
ok( 3 === $told(), 'încă o oră eliberată cât prima e liberă: un singur email în plus' );
admin_save( $b2, array( 'status' => 'confirmed' ) );
STM_Bookings::set_status( $b2, 'cancelled' );
STM_Waitlist::notify();
STM_Bookings::set_status( $b3, 'cancelled' );
STM_Waitlist::notify();
$last = mails( 'ion@example.test', 'S-a eliberat un loc' );
ok( 5 === count( $last ) && false !== strpos( $last[4]['message'], 'ultimul anunț' ) && false === strpos( $last[3]['message'], 'ultimul anunț' ), 'al cincilea email spune că e ultimul' );
ok( false !== strpos( $last[0]['message'], 'pagename=rezervari' ) || false !== strpos( $last[0]['message'], 'page_id=' ) || false !== strpos( $last[0]['message'], '/rezervari' ), 'butonul duce la pagina cu formularul, nu la prima pagină' );
$late = theme( array( 'deadline' => 400, 'days' => array( array( 'date' => day( 12 ), 'from' => '10:00', 'to' => '11:00' ) ) ), 'Închis de termen' );
$r    = STM_Waitlist::join( array_merge( $w, array( 'theme' => $late ) ) );
ok( is_wp_error( $r ) && 'stm_wait_closed' === $r->get_error_code() && ! STM_Helpers::theme_public( $late )['full'], 'eveniment închis de termen: nu promitem anunțuri' );
set_opt( array( 'wait_enabled' => 0 ) );

echo "\nBlocarea nu ține cât răspunde Google\n";
reset_all();
$t    = theme();
$id   = book( $t, '10:00' );
$free = null;
$look = function () use ( &$free ) {
	global $wpdb;
	$free = $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $wpdb->prefix . 'stm_book' ) );
};
set_opt( array( 'client_move' => 1 ) );
add_action( 'stm_booking_moved', $look, 1 );
$r = STM_Emails::client_move( $id, day( 10 ) . ' 11:20' );
ok( true === $r && '1' === (string) $free, 'mutare: ceilalți clienți pot rezerva între timp' );
$free = null;
add_action( 'stm_booking_status', $look, 1 );
STM_Bookings::set_status( $id, 'cancelled' );
ok( '1' === (string) $free, 'anulare: la fel' );
STM_Bookings::set_status( $id, 'confirmed' );
$r = STM_Emails::client_move( $id, day( 10 ) . ' 11:20' );
ok( is_wp_error( $r ) && 'stm_same' === $r->get_error_code(), 'dublu click pe „Mută”: recunoscut ca deja mutată' );
remove_action( 'stm_booking_moved', $look, 1 );
remove_action( 'stm_booking_status', $look, 1 );
set_opt( array( 'client_move' => 0 ) );

echo "\nGDPR: urme rămase\n";
reset_all();
delete_option( STM_Helpers::MAIL_LOG );
$t  = theme();
$a  = book( $t, '10:00', array( 'name' => 'Zoltan Unicescu', 'email' => 'zu@example.test' ) );
$cp = wp_insert_post( array( 'post_type' => 'stm_coupon', 'post_status' => 'publish', 'post_title' => 'VIPZU' ) );
update_post_meta( $cp, '_stm_coupon', array( 'emails' => array( 'zu@example.test' ), 'type' => 'percent', 'value' => 10 ) );
STM_Bookings::set_status( $a, 'cancelled' );
$r = STM_Privacy::erase( 'zu@example.test' );
global $wpdb;
$left  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE CONCAT(post_title,' ',post_name) LIKE '%unicescu%'" );
$left += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE '%unicescu%'" );
$left += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%unicescu%'" );
ok( 0 === $left, 'numele nu mai apare nicăieri (titlu, adresă internă, jurnalul de emailuri)' );
ok( false !== strpos( implode( ' ', $r['messages'] ), 'VIPZU' ), 'spune la ce cupon mai apare adresa' );
