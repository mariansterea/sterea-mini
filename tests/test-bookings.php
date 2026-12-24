<?php
defined( 'ABSPATH' ) || exit;

echo "\nRezervări și program\n";
reset_all();
$t = theme();
$a = book( $t, '10:00' );
ok( is_int( $a ) && 'taken' === state( $t, '10:00' ), 'rezervarea ocupă ora' );
ok( is_wp_error( book( $t, '10:00' ) ), 'aceeași oră nu se poate rezerva de două ori' );
ok( 'free' === state( $t, '10:40' ), 'ora următoare rămâne liberă' );

STM_Bookings::move( $a, day( 10 ) . ' 10:55' );
ok( 'free' === state( $t, '10:00' ), 'mutare: ora veche se eliberează' );
ok( 'taken' === state( $t, '10:40' ) && 'taken' === state( $t, '11:20' ), 'rezervare mutată la 10:55: orele suprapuse 10:40 și 11:20 devin ocupate' );
ok( is_wp_error( book( $t, '11:20' ) ), 'ora suprapusă nu se poate rezerva online' );

reset_all();
$t = theme();
$a = book( $t, '10:00' );
STM_Bookings::set_status( $a, 'cancelled' );
$b = book( $t, '10:00' );
$r = admin_save( $a, array( 'status' => 'confirmed' ) );
ok( 'cancelled' === $r['status'], 'reactivare din pagina rezervării, ora ocupată între timp: rămâne anulată' );
ok( 'confirmed' === STM_Bookings::get( $b )['status'], 'cealaltă rezervare rămâne neatinsă' );

reset_all();
$t  = theme();
$a  = book( $t, '10:00' );
$b2 = book( $t, '10:40' );
STM_Bookings::move( $a, day( 10 ) . ' 18:15' );
STM_Bookings::move( $b2, day( 12 ) . ' 09:00' );
$_GET = array( 'day' => $t . '|' . day( 10 ) );
$html = rendered( array( 'STM_Schedule', 'render' ) );
ok( false !== strpos( $html, STM_Bookings::get( $a )['name'] ), 'Programul zilei arată rezervarea de la o oră din afara programului' );
ok( false !== strpos( $html, $t . '|' . day( 12 ) ), 'Programul zilei oferă și ziua din afara programului care are rezervări' );
$_GET = array( 'day' => $t . '|' . day( 12 ) );
$html = rendered( array( 'STM_Schedule', 'render' ) );
ok( false !== strpos( $html, STM_Bookings::get( $b2 )['name'] ), 'ziua din afara programului își arată clientul' );
$_GET = array();

echo "\nZile libere\n";
set_opt( array( 'days_off' => array( array( 'name' => 'Sărbători', 'from' => '2026-12-24', 'to' => '2027-01-02', 'yearly' => 1 ) ) ) );
ok( STM_Helpers::is_day_off( '2027-12-30' ) && STM_Helpers::is_day_off( '2028-01-01' ), 'interval anual peste Anul Nou (24 dec – 2 ian)' );
ok( ! STM_Helpers::is_day_off( '2027-06-10' ) && ! STM_Helpers::is_day_off( '2028-01-03' ), 'în afara intervalului nu e zi liberă' );
set_opt( array( 'days_off' => array() ) );

echo "\nSalvarea evenimentului\n";
$t     = theme();
$_POST = array( 'stm_theme_nonce' => wp_create_nonce( 'stm_theme_save' ), 'stm' => array( 'location' => 'X', 'duration' => 30, 'open' => 1, 'packages' => array( array( 'name' => 'Standard', 'price' => '600' ) ) ) );
STM_Themes::save( $t );
$_POST = array();
ok( 1 === count( STM_Helpers::theme_meta( $t )['days'] ), 'dacă JavaScript-ul calendarului nu a rulat, zilele nu se pierd' );

echo "\nEmailuri către client\n";
reset_all();
$t = theme();
$a = book( $t, '10:00' );
$e = STM_Bookings::get( $a )['email'];
STM_Bookings::set_status( $a, 'cancelled' );
$GLOBALS['t_mail'] = array();
STM_Bookings::set_status( $a, 'confirmed' );
ok( 1 === count( mails( $e, 'confirmată' ) ), 'reactivarea unei rezervări anulate anunță clientul' );

set_opt( array( 'reminders' => 1 ) );
$soon = STM_Helpers::now()->modify( '+5 hours' )->format( 'Y-m-d H:i' );
STM_Bookings::move( $a, $soon );
$GLOBALS['t_mail_fail'] = true;
STM_Emails::reminders();
$GLOBALS['t_mail_fail'] = false;
$GLOBALS['t_mail']      = array();
STM_Emails::reminders();
ok( 1 === count( mails( $e, 'Reamintire' ) ), 'reamintirea eșuată se retrimite la următoarea rulare' );
STM_Emails::reminders();
ok( 1 === count( mails( $e, 'Reamintire' ) ), 'reamintirea reușită nu se trimite de două ori' );

echo "\nDrepturi\n";
$u = username_exists( 'autor' ) ? username_exists( 'autor' ) : wp_create_user( 'autor', wp_generate_password(), 'autor@example.test' );
( new WP_User( $u ) )->set_role( 'author' );
ok( ! user_can( $u, get_post_type_object( 'stm_coupon' )->cap->create_posts ) && ! user_can( $u, get_post_type_object( 'stm_coupon' )->cap->publish_posts ), 'un Autor nu poate crea / publica cupoane' );
ok( ! user_can( $u, get_post_type_object( 'stm_theme' )->cap->publish_posts ), 'un Autor nu poate publica evenimente' );
