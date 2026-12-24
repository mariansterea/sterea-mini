<?php
/**
 * Emails: confirmations, admin notifications, cancellations, reminders; client cancel link.
 *
 * @package Sterea_Mini
 */

defined( 'ABSPATH' ) || exit;

class STM_Emails {

	const CRON = 'stm_send_reminders';

	public static function init() {
		add_action( 'stm_booking_created', array( __CLASS__, 'on_created' ) );
		add_action( 'stm_booking_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( self::CRON, array( __CLASS__, 'reminders' ) );
		add_action( 'template_redirect', array( __CLASS__, 'cancel_page' ) );
		add_action( 'template_redirect', array( __CLASS__, 'ics' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON, array( 'STM_Bookings', 'finish_interrupted' ), 5 );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/* ---------- Content ---------- */

	public static function cancel_url( $b ) {
		return add_query_arg( 'stm_cancel', $b['token'], home_url( '/' ) );
	}

	/** Fișierul de calendar (.ics) al rezervării, pentru iPhone și Outlook. */
	public static function ics_url( $b ) {
		return add_query_arg( 'stm_ics', $b['token'], home_url( '/' ) );
	}

	/** Prima adresă de notificări: acolo ajunge răspunsul clientului la email. */
	public static function reply_to() {
		$admins = array_values( self::admin_emails() );
		return $admins ? $admins[0] : '';
	}

	public static function button( $url, $label ) {
		return '<a href="' . esc_url( $url ) . '" style="display:inline-block;background:#1f2328;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">' . esc_html( $label ) . '</a>';
	}

	/** Cât timp își poate muta singur clientul rezervarea: același termen ca la rezervările online. */
	public static function client_can_move( $b ) {
		if ( ! STM_Helpers::get( 'client_move' ) || 'cancelled' === $b['status'] || ! $b['start'] ) {
			return false;
		}
		$max = max( 0, (int) apply_filters( 'stm_client_moves', 2 ) );
		if ( (int) get_post_meta( $b['id'], '_stm_client_moves', true ) >= $max ) {
			return false;
		}
		$deadline = max( 0, (int) STM_Helpers::theme_meta( $b['theme'] )['deadline'] );
		return $b['start'] > STM_Helpers::now()->modify( '+' . $deadline . ' hours' )->format( 'Y-m-d H:i' );
	}

	/** Butoanele de calendar și linkul de schimbare / anulare, la fel în toate emailurile către client. */
	private static function client_links( $b, $calendar = true ) {
		$html = '';
		if ( $calendar ) {
			$html .= '<p>' . self::button( self::gcal_url( $b ), 'Adaugă în Google Calendar' ) . '</p>'
				. '<p style="font-size:13px"><a href="' . esc_url( self::ics_url( $b ) ) . '">Calendar iPhone / Outlook</a></p>';
		}
		$url = '<a href="' . esc_url( self::cancel_url( $b ) ) . '">';
		return $html . '<p style="font-size:13px;color:#667085">' . ( self::client_can_move( $b )
			? 'Ora nu ți se mai potrivește sau nu mai poți ajunge? ' . $url . 'Schimbă sau anulează rezervarea</a>.'
			: 'Nu mai poți ajunge? ' . $url . 'Anulează rezervarea</a>, ca să eliberezi locul pentru altcineva.' ) . '</p>';
	}

	private static function gcal_url( $b ) {
		$theme = STM_Helpers::theme_meta( $b['theme'] );
		$tz    = wp_timezone();
		$start = new DateTimeImmutable( $b['start'], $tz );
		$end   = $start->modify( '+' . (int) $theme['duration'] . ' minutes' );
		$utc   = new DateTimeZone( 'UTC' );
		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( 'Mini-ședință foto: ' . get_the_title( $b['theme'] ) ),
				'dates'    => $start->setTimezone( $utc )->format( 'Ymd\THis\Z' ) . '/' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
				'location' => rawurlencode( trim( $theme['location'] . ', ' . $theme['address'], ', ' ) ),
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Booking summary as HTML rows.
	 */
	private static function summary( $b ) {
		$theme = STM_Helpers::theme_meta( $b['theme'] );
		$rows  = array(
			'Eveniment' => get_the_title( $b['theme'] ),
			'Data'     => STM_Helpers::date_label( substr( $b['start'], 0, 10 ) ),
			'Ora'      => substr( $b['start'], 11, 5 ) . ' (' . (int) $theme['duration'] . ' min)',
			'Pachet'   => $b['package'] . ( STM_Helpers::is_protocol( $b ) ? '' : STM_Helpers::price_suffix( $b ) ),
			'Persoane' => (int) $b['people'],
			'Locație'  => trim( $theme['location'] . ( $theme['address'] ? ', ' . $theme['address'] : '' ) ),
		);
		if ( ! STM_Helpers::is_protocol( $b ) && ! empty( $b['coupon'] ) && '' !== (string) $b['discount'] && (float) $b['discount'] > 0 ) {
			$rows['Reducere'] = $b['coupon'] . ': −' . STM_Helpers::money( $b['discount'] );
			$rows['Total']    = STM_Helpers::money( $b['total'] );
		}
		$html = '<table cellpadding="6" style="border-collapse:collapse;font-size:15px">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><td style="color:#667085;padding-right:16px">' . esc_html( $label ) . '</td><td><strong>' . esc_html( $value ) . '</strong></td></tr>';
		}
		return $html . '</table>';
	}

	public static function wrap( $title, $body ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#1f2328;line-height:1.5">'
			. '<h2 style="margin:0 0 16px">' . esc_html( $title ) . '</h2>' . $body
			. '<p style="margin-top:28px;color:#667085;font-size:13px">' . esc_html( $site ) . '</p></div>';
	}

	public static function send( $to, $subject, $html, $reply_to = '' ) {
		return STM_Helpers::mail( $to, $subject, $html, $reply_to );
	}

	private static function admin_emails() {
		return array_filter( array_map( 'trim', explode( ',', (string) STM_Helpers::get( 'notify_email' ) ) ), 'is_email' );
	}

	/**
	 * Pentru fotograf: „Adaugă în Google Calendar” (cu toate datele clientului) și „Trimite confirmarea
	 * pe WhatsApp” (mesajul gata scris). Apar și în copia de pe Telegram, ca linkuri.
	 */
	private static function admin_buttons( $b ) {
		$btn  = 'display:inline-block;padding:11px 16px;border-radius:6px;text-decoration:none;font-weight:bold;font-size:14px;color:#ffffff';
		$cells = '<td style="padding:0 8px 8px 0"><a href="' . STM_Helpers::text_href( STM_Helpers::admin_gcal_url( $b ) ) . '" style="' . $btn . ';background:#1a56c4">Adaugă în Google Calendar</a></td>';
		$wa    = STM_Helpers::wa_url( $b );
		if ( $wa ) {
			$cells .= '<td style="padding:0 8px 8px 0"><a href="' . STM_Helpers::text_href( $wa ) . '" style="' . $btn . ';background:#0f7a52">Trimite confirmarea pe WhatsApp</a></td>';
		}
		return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:16px 0 4px"><tr>' . $cells . '</tr></table>'
			. '<p style="margin:0 0 14px;font-size:13px;color:#667085">Calendarul se deschide cu ședința completată, apeși Salvează. WhatsApp se deschide la client cu mesajul de confirmare gata scris, apeși Trimite.</p>';
	}

	/**
	 * Google Maps, cum să se pregătească (informațiile evenimentului) și contactul fotografului.
	 */
	private static function info_block( $b ) {
		return STM_Helpers::event_block( (int) $b['theme'], false ) . STM_Helpers::contact_block();
	}

	/* ---------- Events ---------- */

	public static function on_created( $id ) {
		$b = STM_Bookings::get( $id );
		if ( ! $b ) {
			return;
		}
		$theme_title = get_the_title( $b['theme'] );

		// Client.
		$pending = 'pending' === $b['status'];
		$intro   = $pending
			? '<p>Bună, ' . esc_html( $b['name'] ) . '! Am primit cererea ta de rezervare. Te vom contacta în curând pentru confirmare.</p>'
			: '<p>Bună, ' . esc_html( $b['name'] ) . '! Rezervarea ta este confirmată. Te așteptăm!</p>';
		$actions = self::client_links( $b );
		self::send(
			$b['email'],
			( $pending ? 'Cerere de rezervare: ' : 'Rezervare confirmată: ' ) . $theme_title,
			self::wrap( $pending ? 'Am primit cererea ta' : 'Rezervare confirmată', $intro . self::summary( $b ) . self::info_block( $b ) . $actions ),
			self::reply_to()
		);

		// Admin.
		$admin  = '<p>Rezervare nouă' . ( $pending ? ' (în așteptarea confirmării)' : '' ) . ':</p>' . self::summary( $b );
		$admin .= '<p><strong>' . esc_html( $b['name'] ) . '</strong><br>Telefon: <a href="tel:' . esc_attr( preg_replace( '/\s+/', '', $b['phone'] ) ) . '">' . esc_html( $b['phone'] ) . '</a><br>Email: ' . esc_html( $b['email'] ) . '</p>';
		if ( $b['notes'] ) {
			$admin .= '<p>Observații: ' . nl2br( esc_html( $b['notes'] ) ) . '</p>';
		}
		$admin .= self::admin_buttons( $b );
		$admin .= '<p>Sursa: ' . esc_html( $b['source'] ) . '</p>';
		$admin .= '<p><a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">Vezi rezervarea</a></p>';
		foreach ( self::admin_emails() as $to ) {
			self::send( $to, 'Rezervare nouă: ' . substr( $b['start'], 0, 16 ) . ' – ' . $b['name'], self::wrap( 'Rezervare nouă – ' . $theme_title, $admin ), $b['email'] );
		}
	}

	public static function on_status( $id, $status, $old ) {
		$b = STM_Bookings::get( $id );
		if ( ! $b ) {
			return;
		}
		// Și la reactivarea unei rezervări anulate: clientul primise deja emailul de anulare.
		if ( 'confirmed' === $status ) {
			if ( $b['start'] <= STM_Helpers::now()->format( 'Y-m-d H:i' ) ) {
				return; // Stare corectată după ședință: „Te așteptăm!” nu mai are sens.
			}
			self::send(
				$b['email'],
				'Rezervare confirmată: ' . get_the_title( $b['theme'] ),
				self::wrap(
					'Rezervare confirmată',
					'<p>Bună, ' . esc_html( $b['name'] ) . '! Rezervarea ta este confirmată. Te așteptăm!</p>' . self::summary( $b ) . self::info_block( $b )
					. self::client_links( $b )
				),
				self::reply_to()
			);
		} elseif ( 'cancelled' === $status && ! did_action( 'stm_client_cancelled' ) ) {
			self::send(
				$b['email'],
				'Rezervare anulată: ' . get_the_title( $b['theme'] ),
				self::wrap( 'Rezervare anulată', '<p>Bună, ' . esc_html( $b['name'] ) . '. Rezervarea de mai jos a fost anulată. Pentru o altă dată, ne poți scrie oricând.</p>' . self::summary( $b ) ),
				self::reply_to()
			);
		}
	}

	/**
	 * Rezervare mutată de fotograf pe altă dată / oră (din Dashboard): clientul primește noua dată.
	 *
	 * @param int    $id        Rezervarea (deja mutată).
	 * @param string $old_start Data și ora dinainte, 'Y-m-d H:i'.
	 */
	public static function moved( $id, $old_start, $by_client = false ) {
		$b = STM_Bookings::get( $id );
		if ( ! $b || ! $b['start'] ) {
			return false;
		}
		$was = $old_start ? '<p style="font-size:13px;color:#667085">Data inițială: ' . esc_html( STM_Helpers::date_label( substr( $old_start, 0, 10 ) ) . ', ora ' . substr( $old_start, 11, 5 ) ) . '.</p>' : '';
		return self::send(
			$b['email'],
			'Rezervare reprogramată: ' . get_the_title( $b['theme'] ),
			self::wrap(
				'Rezervarea ta a fost reprogramată',
				'<p>Bună, ' . esc_html( $b['name'] ) . '! ' . ( $by_client ? 'Rezervarea ta a fost mutată, așa cum ai cerut.' : 'Am mutat rezervarea ta.' ) . ' Noua dată și oră:</p>' . self::summary( $b ) . $was . self::info_block( $b )
				. self::client_links( $b )
			),
			self::reply_to()
		);
	}

	public static function reminders() {
		if ( ! STM_Helpers::get( 'reminders' ) ) {
			return;
		}
		$now  = STM_Helpers::now();
		$ids  = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'numberposts' => 100,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => '_stm_status',
						'value' => 'confirmed',
					),
					array(
						'key'     => '_stm_start',
						'value'   => array( $now->format( 'Y-m-d H:i' ), $now->modify( '+24 hours' )->format( 'Y-m-d H:i' ) ),
						'compare' => 'BETWEEN',
					),
					array(
						'key'   => '_stm_reminded',
						'value' => '0',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			$b = STM_Bookings::get( $id );
			update_post_meta( $id, '_stm_reminded', 1 ); // Marcată înainte de trimitere, ca două rulări simultane să nu trimită de două ori.
			if ( ! is_email( $b['email'] ) ) {
				continue;
			}
			$sent = self::send(
				$b['email'],
				'Reamintire: ședința ta foto, ' . STM_Helpers::date_label( substr( $b['start'], 0, 10 ) ) . ' la ' . substr( $b['start'], 11, 5 ),
				self::wrap(
					'Ne vedem curând!',
					'<p>Bună, ' . esc_html( $b['name'] ) . '! Îți reamintim de ședința foto:</p>' . self::summary( $b ) . self::info_block( $b )
					. self::client_links( $b, false )
				),
				self::reply_to()
			);
			// Serverul de email nu a primit mesajul: mai încearcă din oră în oră, până la ședință. Se vede și în Dashboard.
			if ( $sent ) {
				delete_post_meta( $id, '_stm_remind_tries' );
			} else {
				update_post_meta( $id, '_stm_remind_tries', (int) get_post_meta( $id, '_stm_remind_tries', true ) + 1 );
				update_post_meta( $id, '_stm_reminded', 0 );
			}
		}
	}

	/* ---------- Client cancel page ---------- */

	public static function cancel_page() {
		// phpcs:disable WordPress.Security.NonceVerification -- the secret token is the authorisation.
		if ( empty( $_GET['stm_cancel'] ) || ! is_string( $_GET['stm_cancel'] ) ) {
			return;
		}
		$b = STM_Bookings::find_by_token( sanitize_text_field( wp_unslash( $_GET['stm_cancel'] ) ) );
		if ( ! $b ) {
			self::page( 'Linkul nu este valid', '<p>Rezervarea nu a fost găsită. Pentru ajutor, contactează-ne direct.</p>', 404 );
		}
		if ( 'cancelled' === $b['status'] ) {
			self::page( 'Rezervare anulată', '<p>Această rezervare este deja anulată.</p>' );
		}
		if ( $b['start'] <= STM_Helpers::now()->format( 'Y-m-d H:i' ) ) {
			self::page( 'Rezervarea a trecut', '<p>Această ședință a avut deja loc.</p>' );
		}
		$notice = '';
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['stm_slot'] ) && is_string( $_POST['stm_slot'] ) ) {
			$old  = $b['start'];
			$slot = sanitize_text_field( wp_unslash( $_POST['stm_slot'] ) );
			if ( $slot === $old ) {
				self::page( 'Rezervarea a fost mutată', '<p>Data și ora:</p>' . self::summary( $b ) ); // Dublu click: mutarea și emailurile s-au făcut deja.
			}
			$res = self::client_move( $b['id'], $slot );
			if ( is_wp_error( $res ) && 'stm_same' === $res->get_error_code() ) {
				self::page( 'Rezervarea a fost mutată', '<p>Data și ora:</p>' . self::summary( STM_Bookings::get( $b['id'] ) ) );
			}
			if ( ! is_wp_error( $res ) ) {
				$b = STM_Bookings::get( $b['id'] );
				self::moved( $b['id'], $old, true );
				foreach ( self::admin_emails() as $to ) {
					self::send( $to, 'Rezervare mutată de client: ' . substr( $b['start'], 0, 16 ) . ' – ' . $b['name'], self::wrap( 'Clientul a mutat rezervarea', self::summary( $b ) . '<p>Înainte: ' . esc_html( STM_Helpers::date_label( substr( $old, 0, 10 ) ) . ', ora ' . substr( $old, 11, 5 ) ) . '</p><p>' . esc_html( $b['name'] ) . ', ' . esc_html( $b['phone'] ) . '</p><p>Ora veche a fost eliberată automat.</p>' ), $b['email'] );
				}
				self::page( 'Rezervarea a fost mutată', '<p>Noua dată și oră:</p>' . self::summary( $b ) . '<p>Ți-am trimis și un email cu noile detalii.</p>' );
			}
			$notice = '<p class="stm-n" role="alert">' . esc_html( $res->get_error_message() ) . '</p>';
			$b      = STM_Bookings::get( $b['id'] );
		}

		// Cancellation happens only on POST, so link previews / scanners cannot cancel.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && ! empty( $_POST['stm_confirm_cancel'] ) ) {
			do_action( 'stm_client_cancelled', $b['id'] );
			if ( ! STM_Bookings::set_status( $b['id'], 'cancelled' ) ) {
				wp_cache_delete( $b['id'], 'post_meta' );
				if ( 'cancelled' !== STM_Bookings::get( $b['id'] )['status'] ) {
					self::page( 'Încearcă din nou', '<p>Rezervarea nu a putut fi anulată acum. Încearcă din nou peste câteva secunde sau sună-ne.</p>', 503 );
				}
				self::page( 'Rezervare anulată', '<p>Această rezervare este deja anulată.</p>' ); // Dublu click: emailurile au plecat deja.
			}
			foreach ( self::admin_emails() as $to ) {
				self::send( $to, 'Rezervare anulată de client: ' . substr( $b['start'], 0, 16 ) . ' – ' . $b['name'], self::wrap( 'Clientul a anulat rezervarea', self::summary( $b ) . '<p>' . esc_html( $b['name'] ) . ', ' . esc_html( $b['phone'] ) . '</p><p>Ora a fost eliberată automat.</p>' ) );
			}
			self::send( $b['email'], 'Rezervare anulată: ' . get_the_title( $b['theme'] ), self::wrap( 'Rezervare anulată', '<p>Rezervarea ta a fost anulată. Mulțumim că ne-ai anunțat!</p>' . self::summary( $b ) ) );
			self::page( 'Rezervare anulată', '<p>Mulțumim că ne-ai anunțat! Ora a fost eliberată.</p>' );
		}
		// phpcs:enable

		$cancel = '<form method="post"><input type="hidden" name="stm_confirm_cancel" value="1"><p><button type="submit" class="stm-b stm-b-red">Da, anulează rezervarea</button></p></form>';
		$move   = self::client_can_move( $b ) ? self::client_move_form( $b ) : '';
		if ( ! $move ) {
			self::page( 'Anulezi rezervarea?', $notice . self::summary( $b ) . $cancel );
		}
		self::page( 'Rezervarea ta', $notice . self::summary( $b ) . $move . '<h3>Nu mai poți ajunge?</h3>' . $cancel );
	}

	/** Orele la care se poate muta clientul: aceleași ca în formular, plus cele acoperite doar de rezervarea lui. */
	private static function client_slots( $b ) {
		$theme = STM_Helpers::theme_public( $b['theme'], $b['id'] );
		$out   = array();
		foreach ( $theme ? $theme['days'] : array() as $day ) {
			foreach ( $day['slots'] as $slot ) {
				if ( 'free' === $slot['state'] && $day['date'] . ' ' . $slot['time'] !== $b['start'] ) {
					$out[ $day['label'] ][ $day['date'] . ' ' . $slot['time'] ] = $slot['time'];
				}
			}
		}
		return $out;
	}

	private static function client_move_form( $b ) {
		$slots = self::client_slots( $b );
		if ( ! $slots ) {
			return '<p>Nu mai sunt alte ore libere la acest eveniment.</p>';
		}
		$html = '<h3>Schimbă ora</h3><form method="post"><p><label for="stm-slot">Orele libere acum:</label><br><select id="stm-slot" name="stm_slot" required><option value="">Alege data și ora…</option>';
		foreach ( $slots as $label => $times ) {
			$html .= '<optgroup label="' . esc_attr( $label ) . '">';
			foreach ( $times as $key => $time ) {
				$html .= '<option value="' . esc_attr( $key ) . '">' . esc_html( preg_replace( '/^[^,]+,\s*/', '', $label ) . ', ora ' . $time ) . '</option>';
			}
			$html .= '</optgroup>';
		}
		return $html . '</select></p><p><button type="submit" class="stm-b">Mută rezervarea</button></p></form>';
	}

	/**
	 * Mutarea cerută de client. Se verifică din nou totul sub blocarea de rezervare: între timp ora
	 * putea fi luată, rezervarea anulată sau termenul depășit.
	 *
	 * @return true|WP_Error
	 */
	public static function client_move( $id, $slot ) {
		return STM_Bookings::exclusive(
			function () use ( $id, $slot ) {
				wp_cache_delete( $id, 'post_meta' );
				$b = STM_Bookings::get( $id );
				if ( $b && 'cancelled' !== $b['status'] && $slot === $b['start'] ) {
					return new WP_Error( 'stm_same', 'Rezervarea este deja la această oră.' ); // Dublu click: s-a mutat deja.
				}
				if ( ! $b || ! self::client_can_move( $b ) ) {
					return new WP_Error( 'stm_move', 'Rezervarea nu mai poate fi mutată online. Scrie-ne sau sună-ne și găsim împreună o soluție.' );
				}
				$free = false;
				foreach ( self::client_slots( $b ) as $times ) {
					$free = $free || isset( $times[ $slot ] );
				}
				if ( ! $free ) {
					return new WP_Error( 'stm_move', 'Ora aleasă nu mai este liberă. Alege alta; rezervarea ta a rămas neschimbată.' );
				}
				$res = STM_Bookings::move( $id, $slot );
				if ( ! is_wp_error( $res ) ) {
					update_post_meta( $id, '_stm_client_moves', (int) get_post_meta( $id, '_stm_client_moves', true ) + 1 );
				}
				return $res;
			}
		);
	}

	/**
	 * ?stm_ics=<token>: evenimentul de calendar al rezervării, în standardul iCalendar.
	 */
	public static function ics() {
		// phpcs:ignore WordPress.Security.NonceVerification -- tokenul secret ține loc de autorizare.
		$token = isset( $_GET['stm_ics'] ) && is_string( $_GET['stm_ics'] ) ? sanitize_text_field( wp_unslash( $_GET['stm_ics'] ) ) : '';
		if ( '' === $token ) {
			return;
		}
		$b = STM_Bookings::find_by_token( $token );
		if ( ! $b || 'cancelled' === $b['status'] || ! $b['start'] ) {
			self::page( 'Linkul nu este valid', '<p>Rezervarea nu a fost găsită sau a fost anulată.</p>', 404 );
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sedinta-foto.ics"' );
		header( 'X-Robots-Tag: noindex' );
		echo self::ics_body( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/calendar, valorile sunt escapate pentru iCalendar.
		exit;
	}

	public static function ics_body( $b ) {
		$theme = STM_Helpers::theme_meta( $b['theme'] );
		$utc   = new DateTimeZone( 'UTC' );
		$start = new DateTimeImmutable( $b['start'], wp_timezone() );
		$end   = $start->modify( '+' . (int) $theme['duration'] . ' minutes' );
		$esc   = function ( $text ) {
			$text = wp_specialchars_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES );
			return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '' ), $text );
		};
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Sterea//Mini-sedinte//RO',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:stm-' . (int) $b['id'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . $start->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
			'DTEND:' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . $esc( 'Mini-ședință foto: ' . get_the_title( $b['theme'] ) ),
			'LOCATION:' . $esc( trim( $theme['location'] . ', ' . $theme['address'], ', ' ) ),
			'DESCRIPTION:' . $esc( trim( $b['package'] . "\n" . ( $theme['client_info'] ? $theme['client_info'] : STM_Helpers::get( 'info_text' ) ) . "\n" . $theme['map_url'] ) ),
			'BEGIN:VALARM',
			'ACTION:DISPLAY',
			'DESCRIPTION:' . $esc( 'Ședință foto mâine' ),
			'TRIGGER:-P1D',
			'END:VALARM',
			'END:VEVENT',
			'END:VCALENDAR',
		);
		$out = '';
		foreach ( $lines as $line ) {
			// Rândurile au cel mult 75 de octeți; continuarea începe cu un spațiu. Nu se taie în mijlocul unei litere.
			while ( strlen( $line ) > 73 ) {
				$part = mb_strcut( $line, 0, 73, 'UTF-8' );
				$out .= $part . "\r\n";
				$line = ' ' . substr( $line, strlen( $part ) );
			}
			$out .= $line . "\r\n";
		}
		return $out;
	}

	/**
	 * Minimal standalone page. $html is built only from escaped values.
	 */
	public static function page( $title, $html, $code = 200 ) {
		nocache_headers();
		wp_die(
			'<style>.stm-pg{font-family:Arial,Helvetica,sans-serif;max-width:520px;line-height:1.5}.stm-pg h3{margin:28px 0 8px}.stm-pg select{font-size:16px;padding:10px;max-width:100%;min-height:44px}.stm-b{background:#1f2328;color:#fff;border:0;padding:12px 18px;border-radius:6px;font-size:16px;cursor:pointer}.stm-b-red{background:#b32d2e}.stm-n{background:#fdf2f0;border:1px solid #f3c9c2;color:#a3281a;padding:10px 14px;border-radius:6px}</style><div class="stm-pg"><h2>' . esc_html( $title ) . '</h2>' . $html . '</div>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $title ),
			array( 'response' => (int) $code )
		);
	}
}
