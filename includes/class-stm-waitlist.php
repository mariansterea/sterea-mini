<?php
/**
 * Lista de așteptare: când un eveniment e complet, clientul își lasă emailul și e anunțat când se
 * eliberează o oră (anulare, mutare, ore adăugate în program). Cine rezervă primul primește locul.
 *
 * @package Sterea_Mini
 */

defined( 'ABSPATH' ) || exit;

class STM_Waitlist {

	const CPT      = 'stm_wait';
	const CRON     = 'stm_wait_notify';
	const MAX_SENT = 5;  // de câte ori anunțăm același om pentru același eveniment (ultimul email îi spune că e ultimul)
	const BATCH    = 30; // emailuri într-o rulare; restul pleacă la următoarea
	const STATUSES = array(
		'waiting'  => 'Așteaptă',
		'notified' => 'Anunțat',
		'booked'   => 'A rezervat',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'leave_page' ) );
		// Se poate elibera o oră: verificare peste 2 minute, iar ca rezervă din oră în oră.
		add_action( 'stm_booking_status', array( __CLASS__, 'on_status' ), 30, 2 );
		add_action( 'stm_booking_moved', array( __CLASS__, 'soon' ), 30, 0 );
		add_action( 'stm_booking_rescheduled', array( __CLASS__, 'soon' ), 30, 0 );
		add_action( 'trashed_post', array( __CLASS__, 'on_trash' ) );
		add_action( 'save_post_' . STM_Helpers::CPT_THEME, array( __CLASS__, 'soon' ), 30, 0 );
		// Se poate ocupa o oră: rezervare nouă, mutare, reactivare, rezervare salvată din admin.
		foreach ( array( 'stm_booking_created', 'stm_booking_status', 'stm_booking_moved', 'stm_booking_rescheduled' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget_taken' ), 40, 0 );
		}
		add_action( 'save_post_' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'on_admin_save' ), 40 );
		add_action( self::CRON, array( __CLASS__, 'notify' ) );
		add_action( STM_Emails::CRON, array( __CLASS__, 'notify' ), 30 );
		add_action( 'stm_booking_created', array( __CLASS__, 'on_booked' ), 30 );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . self::CPT, array( __CLASS__, 'bulk_actions' ) );
	}

	public static function register() {
		$caps                 = STM_Helpers::caps();
		$caps['create_posts'] = 'do_not_allow'; // Înscrierile vin doar din formular.
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => 'Listă de așteptare',
					'singular_name' => 'Înscriere',
					'all_items'     => 'Listă de așteptare',
					'not_found'     => 'Nimeni pe lista de așteptare.',
				),
				'public'          => false,
				'show_ui'         => self::enabled(),
				'show_in_menu'    => 'edit.php?post_type=' . STM_Helpers::CPT_THEME,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'capabilities'    => $caps,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	public static function enabled() {
		return ! STM_Helpers::is_remote() && (bool) STM_Helpers::get( 'wait_enabled' );
	}

	/* ---------- Înscrierea ---------- */

	public static function routes() {
		register_rest_route(
			STM_Rest::NS,
			'/waitlist',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_join' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function rest_join( WP_REST_Request $request ) {
		$in = $request->get_json_params();
		if ( ! is_array( $in ) ) {
			$in = $request->get_body_params();
		}
		if ( ! empty( $in['website'] ) ) {
			return new WP_Error( 'stm_spam', 'Cererea nu a putut fi trimisă.', array( 'status' => 400 ) );
		}
		if ( STM_Rest::rate_limited( 'wait', 10 ) ) {
			return new WP_Error( 'stm_limit', 'Prea multe încercări. Încearcă din nou mai târziu sau sună-ne.', array( 'status' => 429 ) );
		}
		$clean = array();
		foreach ( array( 'theme', 'name', 'email', 'consent', 'source' ) as $f ) {
			$clean[ $f ] = isset( $in[ $f ] ) && is_scalar( $in[ $f ] ) ? sanitize_text_field( (string) $in[ $f ] ) : '';
		}
		if ( STM_Helpers::is_remote() ) {
			$clean['source'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$result          = STM_Rest::remote(
				'/waitlist',
				array(
					'timeout' => 15,
					'headers' => array(
						'Content-Type'    => 'application/json',
						'X-STM-Client-IP' => STM_Helpers::client_ip(),
					),
					'body'    => wp_json_encode( $clean ),
				)
			);
			delete_transient( 'stm_remote_0' );
			delete_transient( 'stm_remote_' . absint( $clean['theme'] ) );
			return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
		}
		$who = STM_Helpers::visitor_ip();
		if ( STM_Helpers::ip_blocked( $who['ip'] ) || STM_Helpers::ip_blocked( STM_Helpers::client_ip() ) ) {
			return new WP_Error( 'stm_blocked', 'Înscrierea nu este disponibilă acum de pe această conexiune. Scrie-ne sau sună-ne.', array( 'status' => 403 ) );
		}
		$id = self::join( $clean );
		return is_wp_error( $id ) ? $id : rest_ensure_response(
			array(
				'ok'      => true,
				'message' => 'Te-am trecut pe listă. Când se eliberează un loc primești un email; cine rezervă primul îl primește.',
			)
		);
	}

	/**
	 * @return int|WP_Error Înscrierea (cea existentă, dacă omul e deja pe listă).
	 */
	public static function join( $in ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'stm_wait_off', 'Lista de așteptare nu este activă.', array( 'status' => 404 ) );
		}
		$theme = STM_Helpers::theme_public( absint( $in['theme'] ) );
		if ( ! $theme || ! $theme['open'] || ! $theme['days'] ) {
			return new WP_Error( 'stm_theme', 'Evenimentul nu mai este disponibil.', array( 'status' => 404 ) );
		}
		$name  = sanitize_text_field( $in['name'] );
		$email = strtolower( sanitize_email( $in['email'] ) );
		if ( mb_strlen( $name ) < 2 ) {
			return new WP_Error( 'stm_name', 'Scrie numele.', array( 'status' => 400 ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'stm_email', 'Adresa de email nu pare corectă.', array( 'status' => 400 ) );
		}
		if ( empty( $in['consent'] ) ) {
			return new WP_Error( 'stm_consent', 'Bifează acordul pentru prelucrarea datelor.', array( 'status' => 400 ) );
		}
		if ( self::free_keys( $theme ) ) {
			return new WP_Error( 'stm_wait_free', 'Tocmai s-a eliberat un loc. Îl poți rezerva acum.', array( 'status' => 409 ) );
		}
		if ( ! $theme['full'] ) {
			// Nu e nimic de eliberat: orele au fost închise de termen sau de fotograf, nu rezervate.
			return new WP_Error( 'stm_wait_closed', 'Rezervările online pentru acest eveniment s-au închis. Scrie-ne sau sună-ne.', array( 'status' => 409 ) );
		}
		$old = self::ids( $theme['id'], array( 'waiting', 'notified', 'booked' ), $email, 1 );
		if ( $old ) {
			update_post_meta( $old[0], '_stm_status', 'waiting' );
			update_post_meta( $old[0], '_stm_sent', 0 );
			delete_post_meta( $old[0], '_stm_told' );
			return (int) $old[0];
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'post_title'  => wp_slash( $name ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return new WP_Error( 'stm_save', 'Înscrierea nu a putut fi salvată. Încearcă din nou.', array( 'status' => 500 ) );
		}
		$meta = array(
			'theme'  => $theme['id'],
			'email'  => $email,
			'status' => 'waiting',
			'sent'   => 0,
			'token'  => wp_generate_password( 32, false, false ),
			'source' => isset( $in['source'] ) ? sanitize_text_field( $in['source'] ) : '',
		);
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_stm_' . $k, $v );
		}
		return (int) $id;
	}

	/** Înscrierile, în ordinea venirii. */
	public static function ids( $theme_id = 0, $statuses = array(), $email = '', $limit = -1 ) {
		$query = array();
		if ( $theme_id ) {
			$query[] = array(
				'key'   => '_stm_theme',
				'value' => (int) $theme_id,
			);
		}
		if ( $statuses ) {
			$query[] = array(
				'key'     => '_stm_status',
				'value'   => $statuses,
				'compare' => 'IN',
			);
		}
		if ( '' !== $email ) {
			$query[] = array(
				'key'   => '_stm_email',
				'value' => $email,
			);
		}
		return get_posts(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'numberposts' => $limit,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'meta_query'  => $query, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/* ---------- Anunțarea ---------- */

	public static function on_status( $id, $status ) {
		if ( 'cancelled' === $status ) {
			self::soon();
		}
	}

	public static function on_trash( $post_id ) {
		if ( STM_Helpers::CPT_BOOKING === get_post_type( $post_id ) ) {
			self::soon();
		}
	}

	public static function soon() {
		if ( self::enabled() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 120, self::CRON );
		}
	}

	/** Rezervare adăugată sau schimbată de fotograf (telefonic): poate fără email, deci fără „stm_booking_created”. */
	public static function on_admin_save( $booking_id ) {
		if ( ! self::enabled() || ! isset( $_POST['stm_booking_nonce'] ) || 'publish' !== get_post_status( $booking_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verificat în save_admin.
			return;
		}
		self::on_booked( $booking_id );
		self::forget_taken();
	}

	public static function on_booked( $booking_id ) {
		$b = STM_Bookings::get( $booking_id );
		if ( ! $b || ! $b['email'] || 'cancelled' === $b['status'] || $b['start'] <= STM_Helpers::now()->format( 'Y-m-d H:i' ) ) {
			return;
		}
		foreach ( self::ids( $b['theme'], array( 'waiting', 'notified' ), strtolower( $b['email'] ) ) as $id ) {
			update_post_meta( $id, '_stm_status', 'booked' );
		}
	}

	/** Orele libere acum: „Y-m-d H:i”. */
	private static function free_keys( $theme ) {
		$out = array();
		foreach ( $theme && $theme['open'] ? $theme['days'] : array() as $day ) {
			foreach ( $day['slots'] as $slot ) {
				if ( 'free' === $slot['state'] ) {
					$out[] = $day['date'] . ' ' . $slot['time'];
				}
			}
		}
		return $out;
	}

	private static function by_theme() {
		$out = array();
		foreach ( self::ids( 0, array( 'waiting', 'notified' ) ) as $id ) {
			$out[ (int) get_post_meta( $id, '_stm_theme', true ) ][] = $id;
		}
		return $out;
	}

	/** Orele despre care omul a fost deja anunțat și care sunt încă libere. */
	private static function known( $id, $free ) {
		$told = get_post_meta( $id, '_stm_told', true );
		$told = is_array( $told ) ? $told : array();
		$keep = array_values( array_intersect( $told, $free ) );
		if ( count( $keep ) !== count( $told ) ) {
			update_post_meta( $id, '_stm_told', $keep );
		}
		if ( ! $keep && 'notified' === get_post_meta( $id, '_stm_status', true ) ) {
			update_post_meta( $id, '_stm_status', 'waiting' ); // Locul a fost luat de altcineva: așteaptă din nou.
		}
		return $keep;
	}

	/**
	 * O oră tocmai a fost ocupată: o scoatem dintre cele anunțate. Dacă se eliberează din nou, chiar și
	 * peste câteva minute, e iar o noutate.
	 */
	public static function forget_taken() {
		if ( ! self::enabled() ) {
			return;
		}
		foreach ( self::by_theme() as $theme_id => $ids ) {
			$free = self::free_keys( STM_Helpers::theme_public( $theme_id ) );
			foreach ( $ids as $id ) {
				self::known( $id, $free );
			}
		}
	}

	/** Anunță fiecare om despre orele libere de care nu știe încă. */
	public static function notify() {
		self::clean();
		if ( ! self::enabled() ) {
			return;
		}
		global $wpdb;
		$mutex = $wpdb->prefix . 'stm_wait';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $mutex ) ) ) {
			return; // Altă rulare trimite chiar acum.
		}
		$left = self::BATCH;
		foreach ( self::by_theme() as $theme_id => $ids ) {
			$theme = STM_Helpers::theme_public( $theme_id );
			$free  = self::free_keys( $theme );
			foreach ( $ids as $id ) {
				wp_cache_delete( $id, 'post_meta' );
				$known = self::known( $id, $free );
				$sent  = (int) get_post_meta( $id, '_stm_sent', true );
				if ( ! array_diff( $free, $known ) || $sent >= self::MAX_SENT ) {
					continue;
				}
				if ( $left <= 0 ) {
					self::soon();
					break 2;
				}
				--$left;
				if ( self::send( $id, $theme, count( $free ), $sent + 1 >= self::MAX_SENT ) ) {
					update_post_meta( $id, '_stm_told', $free );
					update_post_meta( $id, '_stm_status', 'notified' );
					update_post_meta( $id, '_stm_sent', $sent + 1 );
					update_post_meta( $id, '_stm_sent_at', STM_Helpers::now()->format( 'Y-m-d H:i' ) );
				}
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $mutex ) );
	}

	private static function send( $id, $theme, $free, $last ) {
		$book  = STM_Helpers::book_url( $theme['id'] );
		$leave = add_query_arg( 'stm_wait', get_post_meta( $id, '_stm_token', true ), home_url( '/' ) );
		$dates = array();
		foreach ( $theme['days'] as $day ) {
			$times = array();
			foreach ( $day['slots'] as $slot ) {
				if ( 'free' === $slot['state'] ) {
					$times[] = $slot['time'];
				}
			}
			if ( $times && count( $dates ) < 5 ) {
				$dates[] = '<li>' . esc_html( $day['label'] . ': ' . implode( ', ', $times ) ) . '</li>';
			}
		}
		$body = '<p>Bună, ' . esc_html( get_the_title( $id ) ) . '! ' . ( 1 === $free ? 'S-a eliberat un loc' : 'S-au eliberat locuri' ) . ' la <strong>' . esc_html( $theme['title'] ) . '</strong>. Libere acum:</p>'
			. '<ul>' . implode( '', $dates ) . '</ul>'
			. '<p>Am anunțat pe toată lumea de pe listă, așa că locul îl primește cine rezervă primul.</p>'
			. ( $book ? '<p>' . STM_Emails::button( $book, 'Rezervă acum' ) . '</p>' : '<p>Rezervă de pe pagina pe care te-ai înscris.</p>' )
			. ( $last ? '<p>Acesta este ultimul anunț automat pentru acest eveniment. Dacă nu prinzi locul, te poți înscrie din nou pe listă.</p>' : '' )
			. '<p style="font-size:13px;color:#667085">Nu mai vrei să fii anunțat? <a href="' . esc_url( $leave ) . '">Scoate-mă de pe listă</a>.</p>';
		return STM_Emails::send( get_post_meta( $id, '_stm_email', true ), 'S-a eliberat un loc: ' . $theme['title'], STM_Emails::wrap( 'S-a eliberat un loc', $body ), STM_Emails::reply_to() );
	}

	/** Datele nu se păstrează după eveniment: înscrierile se șterg la 30 de zile după ultima lui zi. */
	private static function clean() {
		$limit = STM_Helpers::now()->modify( '-30 days' )->format( 'Y-m-d' );
		$last  = array();
		foreach ( self::ids() as $id ) {
			$theme_id = (int) get_post_meta( $id, '_stm_theme', true );
			if ( ! isset( $last[ $theme_id ] ) ) {
				$dates             = STM_Helpers::CPT_THEME === get_post_type( $theme_id ) ? array_filter( wp_list_pluck( (array) STM_Helpers::theme_meta( $theme_id )['days'], 'date' ) ) : array();
				$last[ $theme_id ] = $dates ? max( $dates ) : substr( (string) get_post_field( 'post_date', $id ), 0, 10 );
			}
			if ( $last[ $theme_id ] < $limit ) {
				wp_delete_post( $id, true );
			}
		}
	}

	/** Linkul „Scoate-mă de pe listă”. Se șterge doar la apăsarea butonului, nu la deschiderea linkului. */
	public static function leave_page() {
		// phpcs:disable WordPress.Security.NonceVerification -- tokenul secret ține loc de autorizare.
		$token = isset( $_GET['stm_wait'] ) && is_string( $_GET['stm_wait'] ) ? sanitize_text_field( wp_unslash( $_GET['stm_wait'] ) ) : '';
		if ( '' === $token ) {
			return;
		}
		$ids = preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ? get_posts(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_stm_token', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $token, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		) : array();
		if ( ! $ids ) {
			STM_Emails::page( 'Nu ești pe listă', '<p>Adresa ta nu mai este pe lista de așteptare.</p>' );
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && ! empty( $_POST['stm_leave'] ) ) {
			wp_delete_post( $ids[0], true );
			STM_Emails::page( 'Te-am scos de pe listă', '<p>Nu mai primești emailuri despre locurile eliberate.</p>' );
		}
		// phpcs:enable
		STM_Emails::page( 'Ieși de pe lista de așteptare?', '<p>Eveniment: ' . esc_html( get_the_title( (int) get_post_meta( $ids[0], '_stm_theme', true ) ) ) . '</p><form method="post"><input type="hidden" name="stm_leave" value="1"><button type="submit" class="stm-b">Da, scoate-mă de pe listă</button></form>' );
	}

	/* ---------- Admin ---------- */

	public static function columns( $columns ) {
		return array(
			'cb'         => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'      => 'Nume',
			'stm_email'  => 'Email',
			'stm_event'  => 'Eveniment',
			'stm_status' => 'Stare',
			'stm_source' => 'Înscris de pe',
			'date'       => 'Data',
		);
	}

	public static function column( $column, $id ) {
		if ( 'stm_email' === $column ) {
			$email = (string) get_post_meta( $id, '_stm_email', true );
			echo '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
		} elseif ( 'stm_event' === $column ) {
			echo esc_html( get_the_title( (int) get_post_meta( $id, '_stm_theme', true ) ) );
		} elseif ( 'stm_source' === $column ) {
			echo esc_html( (string) get_post_meta( $id, '_stm_source', true ) );
		} elseif ( 'stm_status' === $column ) {
			$s  = (string) get_post_meta( $id, '_stm_status', true );
			$at = (string) get_post_meta( $id, '_stm_sent_at', true );
			$n  = (int) get_post_meta( $id, '_stm_sent', true );
			echo esc_html( ( isset( self::STATUSES[ $s ] ) ? self::STATUSES[ $s ] : $s ) . ( $at ? ' (email pe ' . $at . ')' : '' ) );
			if ( $n >= self::MAX_SENT && 'booked' !== $s ) {
				echo '<br><span class="stm-muted">' . esc_html( 'A primit ' . $n . ' anunțuri; nu mai primește altele.' ) . '</span>';
			}
		}
	}

	public static function row_actions( $actions, $post ) {
		return self::CPT === $post->post_type ? array_intersect_key( $actions, array_flip( array( 'trash', 'untrash', 'delete' ) ) ) : $actions;
	}

	public static function bulk_actions( $actions ) {
		unset( $actions['edit'] );
		return $actions;
	}
}
