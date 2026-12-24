<?php
/**
 * Bookings: post type, slot locks, creation, admin list and edit screen.
 *
 * @package Sterea_Mini
 */

defined( 'ABSPATH' ) || exit;

class STM_Bookings {

	const DB_VERSION = '1';

	const FIELDS = array( 'theme', 'start', 'status', 'package', 'price', 'name', 'phone', 'email', 'people', 'notes', 'token', 'source', 'reminded', 'coupon', 'discount', 'total', 'protocol', 'ip', 'ip_via' );

	public static function locks_table() {
		global $wpdb;
		return $wpdb->prefix . 'stm_locks';
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'save_admin' ), 10, 2 );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_trash' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_trash' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'on_untrash' ) );
		add_filter( 'manage_' . STM_Helpers::CPT_BOOKING . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . STM_Helpers::CPT_BOOKING . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . STM_Helpers::CPT_BOOKING . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filters' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'list_query' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_stm_status', array( __CLASS__, 'handle_status' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'bulk_actions-edit-' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'wp_untrash_post_status', array( __CLASS__, 'untrash_status' ), 10, 3 );
		add_filter( 'views_edit-' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'views' ) );
		add_action( 'admin_post_stm_move', array( __CLASS__, 'handle_move' ) );
		add_action( 'admin_post_stm_protocol', array( __CLASS__, 'handle_protocol' ) );
		add_action( 'admin_post_stm_block_ip', array( __CLASS__, 'handle_block_ip' ) );
		add_filter( 'post_class', array( __CLASS__, 'row_class' ), 10, 3 );
	}

	/**
	 * Rândurile rezervărilor anulate sunt colorate în lista din admin.
	 */
	public static function row_class( $classes, $css_class, $post_id ) {
		if ( is_admin() && get_post_type( $post_id ) === STM_Helpers::CPT_BOOKING && 'cancelled' === get_post_meta( $post_id, '_stm_status', true ) ) {
			$classes[] = 'stm-row-cancelled';
		}
		return $classes;
	}

	/* ---------- Setup ---------- */

	public static function register() {
		register_post_type(
			STM_Helpers::CPT_BOOKING,
			array(
				'labels'          => array(
					'name'          => 'Rezervări',
					'singular_name' => 'Rezervare',
					'all_items'     => 'Rezervări',
					'add_new'       => 'Adaugă rezervare',
					'add_new_item'  => 'Adaugă rezervare (telefonică)',
					'edit_item'     => 'Editează rezervarea',
					'not_found'     => 'Nicio rezervare.',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=' . STM_Helpers::CPT_THEME,
				'supports'        => array( 'custom-fields' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'capabilities'    => STM_Helpers::caps(),
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
		remove_post_type_support( STM_Helpers::CPT_BOOKING, 'custom-fields' );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::locks_table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				theme_id bigint(20) unsigned NOT NULL,
				slot_start datetime NOT NULL,
				booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (theme_id,slot_start),
				KEY booking_id (booking_id)
			) {$charset};"
		);
		update_option( 'stm_db_version', self::DB_VERSION, false );
		STM_Emails::schedule();
	}

	public static function maybe_install() {
		if ( get_option( 'stm_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/* ---------- Data ---------- */

	public static function get( $id ) {
		$post = get_post( $id );
		if ( ! $post || STM_Helpers::CPT_BOOKING !== $post->post_type ) {
			return null;
		}
		$b = array( 'id' => (int) $id );
		foreach ( self::FIELDS as $f ) {
			$b[ $f ] = get_post_meta( $id, '_stm_' . $f, true );
		}
		$b['theme']  = (int) $b['theme'];
		$b['people'] = (int) $b['people'];
		return $b;
	}

	private static function lock( $theme_id, $start, $booking_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::locks_table() . ' (theme_id, slot_start, booking_id) VALUES (%d, %s, %d)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$theme_id,
				$start . ':00',
				$booking_id
			)
		);
		return 1 === (int) $ok;
	}

	private static function unlock( $booking_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::locks_table(), array( 'booking_id' => (int) $booking_id ), array( '%d' ) );
	}

	/** Eliberează orele rezervării, în afară de cea nouă (deja blocată). */
	private static function unlock_except( $booking_id, $theme_id, $start ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . self::locks_table() . ' WHERE booking_id = %d AND NOT (theme_id = %d AND slot_start = %s)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				(int) $booking_id,
				(int) $theme_id,
				$start . ':00'
			)
		);
	}

	private static function lock_owner( $theme_id, $start ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT booking_id FROM ' . self::locks_table() . ' WHERE theme_id = %d AND slot_start = %s', $theme_id, $start . ':00' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function title( $b ) {
		$time = substr( $b['start'], 11, 5 );
		return trim( $b['name'] ) . ' – ' . wp_date( 'j M Y', strtotime( substr( $b['start'], 0, 10 ) . ' 12:00' ) ) . ' ' . $time;
	}

	/**
	 * Public booking. $in: theme, date, time, package, name, phone, email, people, notes, source,
	 * ip, ip_via (puse de server, nu de formular).
	 *
	 * @return int|WP_Error Booking ID.
	 */
	public static function create( $in ) {
		$fresh = true;
		$id    = self::exclusive(
			function () use ( $in, &$fresh ) {
				// Aceeași cerere trimisă din nou (conexiune întreruptă după salvare): se întoarce rezervarea
				// deja făcută, nu „ora tocmai a fost rezervată”.
				$again = self::find_by_request( $in );
				if ( $again ) {
					$fresh = false;
					return $again;
				}
				return self::create_locked( $in );
			}
		);
		if ( $fresh && ! is_wp_error( $id ) ) {
			do_action( 'stm_booking_created', $id );
			delete_post_meta( $id, self::UNSENT );
		}
		return $id;
	}

	/** Rezervare salvată, dar cu emailurile încă netrimise (se șterge după trimitere). */
	const UNSENT = '_stm_unsent';

	/**
	 * Cererea s-a întrerupt după salvare, înainte de emailuri (server oprit, limită de timp): le trimitem
	 * la următoarea rulare orară. O singură dată, ca o eroare repetată să nu trimită la nesfârșit.
	 */
	public static function finish_interrupted() {
		$ids = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'numberposts' => 20,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => self::UNSENT,
						'value'   => time() - 600,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			$b = self::get( $id );
			if ( delete_post_meta( $id, self::UNSENT ) && 'cancelled' !== $b['status'] && $b['start'] > STM_Helpers::now()->format( 'Y-m-d H:i' ) ) {
				do_action( 'stm_booking_created', $id );
			}
		}
	}

	/** @var bool Cererea curentă ține deja blocarea de rezervare. */
	private static $holding = false;

	/** @var callable[] Ce se face după eliberarea blocării: emailuri, Google Calendar (pot dura secunde). */
	private static $after = array();

	private static function later( $work ) {
		if ( self::$holding ) {
			self::$after[] = $work;
		} else {
			$work();
		}
	}

	/**
	 * O singură rezervare / mutare odată, pe tot site-ul: verificarea orei, a suprapunerilor, a cardului
	 * cadou / cuponului și salvarea se fac fără să se intercaleze două cereri.
	 *
	 * @return mixed Ce întoarce $work, sau WP_Error dacă site-ul e prea ocupat.
	 */
	public static function exclusive( $work ) {
		if ( self::$holding ) {
			return $work();
		}
		global $wpdb;
		$mutex = $wpdb->prefix . 'stm_book';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 15)', $mutex ) );
		if ( '0' === (string) $got ) {
			return new WP_Error( 'stm_busy', 'Sunt multe rezervări în același timp. Încearcă din nou peste câteva secunde.', array( 'status' => 503 ) );
		}
		// NULL = baza de date nu suportă blocarea: rezervarea merge mai departe, ca înainte.
		self::$holding = '1' === (string) $got;
		try {
			if ( self::$holding ) {
				// Ore rămase blocate de o cerere întreruptă la mijloc (fără rezervare). Cât timp ținem
				// blocarea, nicio altă cerere nu poate avea un astfel de rând în lucru.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->delete( self::locks_table(), array( 'booking_id' => 0 ), array( '%d' ) );
			}
			$out = $work();
		} finally {
			$after       = self::$after;
			self::$after = array();
			if ( self::$holding ) {
				self::$holding = false;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $mutex ) );
			}
		}
		foreach ( $after as $todo ) {
			$todo();
		}
		return $out;
	}

	/**
	 * Codul unic al cererii, generat de formular (vezi front.js): litere și cifre.
	 */
	private static function request_id( $in ) {
		$req = isset( $in['req'] ) ? (string) $in['req'] : '';
		return preg_match( '/^[A-Za-z0-9]{16,64}$/', $req ) ? $req : '';
	}

	/** Amprenta datelor trimise: aceeași cerere repetată are aceleași date. */
	private static function request_hash( $in ) {
		$data = array();
		foreach ( array( 'theme', 'date', 'time', 'package', 'package_name', 'name', 'phone', 'email', 'people', 'notes', 'coupon' ) as $k ) {
			$data[] = isset( $in[ $k ] ) ? trim( (string) $in[ $k ] ) : '';
		}
		return md5( wp_json_encode( $data ) );
	}

	/**
	 * @return int|WP_Error Rezervarea făcută deja de aceeași cerere; 0 = cerere nouă; eroare = clientul a
	 *                      schimbat ceva între timp, iar prima trimitere ajunsese deja la noi.
	 */
	private static function find_by_request( $in ) {
		$req = self::request_id( $in );
		if ( '' === $req ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_stm_req', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $req, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$b = $ids ? self::get( $ids[0] ) : null;
		if ( ! $b || 'cancelled' === $b['status'] ) {
			return 0;
		}
		if ( get_post_meta( $b['id'], '_stm_req_hash', true ) === self::request_hash( $in ) ) {
			return (int) $b['id'];
		}
		// Nu confirmăm altceva decât s-a salvat și nici nu facem pe ascuns a doua rezervare.
		$tel  = trim( (string) STM_Helpers::get( 'contact_phone' ) );
		$same = strtolower( $b['email'] ) === strtolower( sanitize_email( isset( $in['email'] ) ? $in['email'] : '' ) );
		return new WP_Error(
			'stm_exists',
			'Rezervarea ta a fost deja înregistrată la prima trimitere'
			. ( $same ? ': ' . STM_Helpers::date_label( substr( $b['start'], 0, 10 ) ) . ', ora ' . substr( $b['start'], 11, 5 ) . ', ' . $b['package'] . ', de plată ' . STM_Helpers::money( STM_Helpers::amount( $b ) ) : ', cu altă adresă de email' )
			. '. Ce ai schimbat după aceea nu s-a salvat. Pentru modificări, ' . ( $tel ? 'sună-ne la ' . $tel : 'scrie-ne' ) . ( $same ? ' sau răspunde la emailul de confirmare.' : '.' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Câte rezervări viitoare active poate avea un client (același email sau telefon) din formularul public.
	 */
	public static function max_active_per_client() {
		return max( 1, (int) apply_filters( 'stm_max_active_per_client', 3 ) );
	}

	/**
	 * Rezervări viitoare neanulate cu acest email sau telefon. Telefonul se compară normalizat:
	 * „0722 123 456”, „+40722123456” și „0040 722 123 456” sunt același client.
	 */
	private static function active_for_client( $email, $phone ) {
		global $wpdb;
		$email = strtolower( trim( (string) $email ) );
		$phone = STM_Helpers::wa_number( $phone );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, e.meta_value AS email, t.meta_value AS phone FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_stm_start' AND s.meta_value >= %s
				INNER JOIN {$wpdb->postmeta} st ON st.post_id = p.ID AND st.meta_key = '_stm_status' AND st.meta_value <> 'cancelled'
				LEFT JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_stm_email'
				LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_stm_phone'
				WHERE p.post_type = %s AND p.post_status = 'publish'",
				STM_Helpers::now()->format( 'Y-m-d H:i' ),
				STM_Helpers::CPT_BOOKING
			)
		);
		$found = array();
		foreach ( (array) $rows as $row ) {
			if ( ( '' !== $email && strtolower( (string) $row->email ) === $email ) || ( '' !== $phone && STM_Helpers::wa_number( $row->phone ) === $phone ) ) {
				$found[ (int) $row->ID ] = true;
			}
		}
		return count( $found );
	}

	/**
	 * Încarcă dintr-o dată datele mai multor rezervări (altfel fiecare face interogările ei).
	 */
	public static function prime( $ids ) {
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_map( 'intval', (array) $ids ), false, true );
		}
		return $ids;
	}

	private static function create_locked( $in ) {
		$theme_id = absint( isset( $in['theme'] ) ? $in['theme'] : 0 );
		$theme    = STM_Helpers::theme_public( $theme_id );
		if ( ! $theme ) {
			return new WP_Error( 'stm_theme', 'Evenimentul nu mai este disponibil.', array( 'status' => 404 ) );
		}

		$date = sanitize_text_field( isset( $in['date'] ) ? $in['date'] : '' );
		$time = sanitize_text_field( isset( $in['time'] ) ? $in['time'] : '' );
		$slot = null;
		foreach ( $theme['days'] as $day ) {
			if ( $day['date'] === $date ) {
				foreach ( $day['slots'] as $s ) {
					if ( $s['time'] === $time ) {
						$slot = $s;
					}
				}
			}
		}
		if ( ! $slot ) {
			return new WP_Error( 'stm_slot', 'Ora aleasă nu există.', array( 'status' => 400 ) );
		}
		if ( 'taken' === $slot['state'] ) {
			return new WP_Error( 'stm_taken', 'Ne pare rău, ora aceasta tocmai a fost rezervată. Te rugăm să alegi alta.', array( 'status' => 409 ) );
		}
		if ( 'free' !== $slot['state'] ) {
			return new WP_Error( 'stm_closed', 'Rezervările pentru această oră s-au închis.', array( 'status' => 400 ) );
		}

		$package = null;
		$pid     = isset( $in['package'] ) && is_numeric( $in['package'] ) ? (int) $in['package'] : -1; // „” nu e pachetul 0.
		foreach ( $theme['packages'] as $p ) {
			if ( $p['id'] === $pid ) {
				$package = $p;
			}
		}
		if ( ! $package ) {
			return new WP_Error( 'stm_package', 'Alege un pachet.', array( 'status' => 400 ) );
		}
		// Pachetele au fost modificate după ce clientul a deschis pagina: nu rezervăm altceva decât a văzut.
		if ( ! empty( $in['package_name'] ) && sanitize_text_field( $in['package_name'] ) !== $package['name'] ) {
			return new WP_Error( 'stm_package', 'Pachetele s-au schimbat între timp. Alege din nou pachetul.', array( 'status' => 409 ) );
		}
		if ( isset( $in['package_price'] ) && '' !== (string) $in['package_price'] && STM_Helpers::to_number( $in['package_price'] ) !== STM_Helpers::to_number( $package['price'] ) ) {
			return new WP_Error( 'stm_package', 'Prețul pachetului s-a schimbat între timp. Verifică prețul și alege din nou pachetul.', array( 'status' => 409 ) );
		}

		$name   = sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' );
		$phone  = preg_replace( '/[^\d+ ]/', '', (string) ( isset( $in['phone'] ) ? $in['phone'] : '' ) );
		$email  = sanitize_email( isset( $in['email'] ) ? $in['email'] : '' );
		$people = max( 1, min( (int) $theme['max_people'], absint( isset( $in['people'] ) ? $in['people'] : 1 ) ) );
		$notes  = sanitize_textarea_field( isset( $in['notes'] ) ? $in['notes'] : '' );

		if ( mb_strlen( $name ) < 3 ) {
			return new WP_Error( 'stm_name', 'Scrie numele complet.', array( 'status' => 400 ) );
		}
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 9 ) {
			return new WP_Error( 'stm_phone', 'Numărul de telefon nu pare corect.', array( 'status' => 400 ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'stm_email', 'Adresa de email nu pare corectă.', array( 'status' => 400 ) );
		}
		if ( empty( $in['consent'] ) ) {
			return new WP_Error( 'stm_consent', 'Bifează acordul pentru prelucrarea datelor.', array( 'status' => 400 ) );
		}
		if ( self::active_for_client( $email, trim( $phone ) ) >= self::max_active_per_client() ) {
			$tel = trim( (string) STM_Helpers::get( 'contact_phone' ) );
			return new WP_Error( 'stm_many', 'Ai deja ' . self::max_active_per_client() . ' rezervări active. Pentru încă una, ' . ( $tel ? 'sună-ne la ' . $tel . '.' : 'scrie-ne sau sună-ne.' ), array( 'status' => 400 ) );
		}

		// Cupon de reducere (opțional): se validează pe server, reducerea se salvează în rezervare.
		$coupon   = '';
		$discount = '';
		$total    = '';
		$code     = isset( $in['coupon'] ) ? STM_Coupons::normalize( $in['coupon'] ) : '';
		if ( '' !== $code ) {
			$c = STM_Coupons::validate( $code, $theme_id, $package['name'], $package['price'], $email );
			if ( empty( $c['ok'] ) ) {
				return new WP_Error( 'stm_coupon', 'Cod de reducere: ' . $c['message'], array( 'status' => 400 ) );
			}
			$coupon   = $c['code'];
			$discount = $c['discount'];
			$total    = $c['total'];
		}

		$start = $date . ' ' . $time;
		if ( ! self::lock( $theme_id, $start, 0 ) ) {
			return new WP_Error( 'stm_taken', 'Ne pare rău, ora aceasta tocmai a fost rezervată. Te rugăm să alegi alta.', array( 'status' => 409 ) );
		}

		$b = array(
			'theme'    => $theme_id,
			'start'    => $start,
			'status'   => STM_Helpers::get( 'auto_confirm' ) ? 'confirmed' : 'pending',
			'package'  => $package['name'],
			'price'    => $package['price'],
			'name'     => $name,
			'phone'    => trim( $phone ),
			'email'    => $email,
			'people'   => $people,
			'notes'    => $notes,
			'token'    => wp_generate_password( 32, false, false ),
			'source'   => sanitize_text_field( isset( $in['source'] ) ? $in['source'] : wp_parse_url( home_url(), PHP_URL_HOST ) ),
			'reminded' => 0,
			'coupon'   => $coupon,
			'discount' => $discount,
			'total'    => $total,
			'protocol' => '',
			'ip'       => isset( $in['ip'] ) && filter_var( $in['ip'], FILTER_VALIDATE_IP ) ? (string) $in['ip'] : '',
			'ip_via'   => isset( $in['ip_via'] ) && filter_var( $in['ip_via'], FILTER_VALIDATE_IP ) ? (string) $in['ip_via'] : '',
		);

		$id = wp_insert_post(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'post_title'  => self::title( $b ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete(
				self::locks_table(),
				array(
					'theme_id'   => $theme_id,
					'slot_start' => $start . ':00',
					'booking_id' => 0,
				)
			);
			return new WP_Error( 'stm_save', 'Rezervarea nu a putut fi salvată. Încearcă din nou.', array( 'status' => 500 ) );
		}

		foreach ( $b as $k => $v ) {
			update_post_meta( $id, '_stm_' . $k, $v );
		}
		if ( self::request_id( $in ) ) {
			update_post_meta( $id, '_stm_req', self::request_id( $in ) );
			update_post_meta( $id, '_stm_req_hash', self::request_hash( $in ) );
		}
		update_post_meta( $id, self::UNSENT, time() );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::locks_table(),
			array( 'booking_id' => $id ),
			array(
				'theme_id'   => $theme_id,
				'slot_start' => $start . ':00',
			)
		);

		return $id;
	}

	/**
	 * Poate o rezervare anulată sau din coș să-și reia ora? Blochează ora dacă da.
	 * O singură regulă pentru toate locurile din care se reactivează o rezervare.
	 *
	 * @return string '' = da; 'gift' = cardul cadou nu mai are bani; 'slot' = ora e ocupată sau se suprapune.
	 */
	private static function take_back( $b ) {
		if ( ! STM_Giftcards::can_reactivate( $b ) ) {
			return 'gift';
		}
		if ( STM_Helpers::clashes_other( $b['id'], $b['theme'], $b['start'] ) ) {
			return 'slot';
		}
		return self::lock( $b['theme'], $b['start'], $b['id'] ) || self::lock_owner( $b['theme'], $b['start'] ) === (int) $b['id'] ? '' : 'slot';
	}

	/** @return bool false = nu s-a schimbat nimic (aceeași stare, ora ocupată, card fără bani). */
	public static function set_status( $id, $status ) {
		return true === self::exclusive(
			function () use ( $id, $status ) {
				return self::set_status_locked( (int) $id, $status );
			}
		);
	}

	private static function set_status_locked( $id, $status ) {
		wp_cache_delete( $id, 'post_meta' ); // O altă cerere a putut schimba rezervarea cât am așteptat.
		$b = self::get( $id );
		if ( ! $b || ! isset( STM_Helpers::STATUS_LABELS[ $status ] ) || $b['status'] === $status ) {
			return false;
		}
		if ( 'cancelled' === $status ) {
			self::unlock( $id );
		} elseif ( 'cancelled' === $b['status'] && '' !== self::take_back( $b ) ) {
			return false;
		}
		update_post_meta( $id, '_stm_status', $status );
		self::later(
			function () use ( $id, $status, $b ) {
				do_action( 'stm_booking_status', $id, $status, $b['status'] );
			}
		);
		return true;
	}

	public static function find_by_token( $token ) {
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', (string) $token ) ) {
			return null;
		}
		$ids = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_stm_token', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $token, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $ids ? self::get( $ids[0] ) : null;
	}

	public static function on_trash( $post_id ) {
		if ( get_post_type( $post_id ) === STM_Helpers::CPT_BOOKING ) {
			self::unlock( $post_id );
		}
	}

	public static function on_untrash( $post_id ) {
		$b = self::get( $post_id );
		// Ciornele (rezervări manuale fără oră validă) nu au avut niciodată o oră blocată.
		if ( ! $b || ! $b['start'] || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		$why = 'cancelled' === $b['status'] ? '' : self::exclusive(
			function () use ( $b ) {
				return self::take_back( $b );
			}
		);
		if ( '' !== $why ) {
			update_post_meta( $post_id, '_stm_status', 'cancelled' );
			set_transient( 'stm_notice_' . get_current_user_id(), 'gift' === $why ? 'Rezervarea a fost restaurată ca „Anulată”: cardul cadou ' . $b['coupon'] . ' nu mai are destui bani (a fost folosit între timp).' : 'Rezervarea a fost restaurată ca „Anulată”, pentru că ora ei a fost ocupată între timp sau se suprapune cu altă rezervare.', 60 );
		}
		STM_Giftcards::resync_code( $b['coupon'] );
		// Rezervarea restaurată revine și în Google Calendar (a fost scoasă la mutarea în coș).
		if ( class_exists( 'STM_GCal' ) ) {
			STM_GCal::sync( $post_id );
		}
	}

	/**
	 * O rezervare scoasă din coș revine cu starea dinainte (publicată), nu ca ciornă,
	 * altfel nu ar mai apărea în Dashboard, în program și în exporturi.
	 */
	public static function untrash_status( $new_status, $post_id, $previous_status ) {
		if ( get_post_type( $post_id ) === STM_Helpers::CPT_BOOKING && $previous_status ) {
			return $previous_status;
		}
		return $new_status;
	}

	/* ---------- Mutarea unei rezervări pe altă dată / oră ---------- */

	/**
	 * Orele libere viitoare ale unui eveniment: [ 'Y-m-d' => [ 'H:i', ... ] ].
	 */
	public static function free_slots( $theme_id ) {
		static $cache = array();
		$theme_id = (int) $theme_id;
		if ( isset( $cache[ $theme_id ] ) ) {
			return $cache[ $theme_id ];
		}
		$meta    = STM_Helpers::theme_meta( $theme_id );
		$taken   = STM_Helpers::taken( $theme_id );
		$blocked = is_array( $meta['blocked'] ) ? $meta['blocked'] : array();
		$busy    = STM_Helpers::busy();
		$now     = STM_Helpers::now()->format( 'Y-m-d H:i' );
		$out     = array();
		foreach ( (array) $meta['days'] as $day ) {
			if ( empty( $day['date'] ) || STM_Helpers::is_day_off( $day['date'] ) ) {
				continue;
			}
			foreach ( STM_Helpers::day_slots( $meta, $day ) as $time ) {
				$key = $day['date'] . ' ' . $time;
				if ( $key > $now && ! isset( $taken[ $key ] ) && ! in_array( $key, $blocked, true ) && ! STM_Helpers::clashes( $busy, $key, $meta['duration'] ) ) {
					$out[ $day['date'] ][] = $time;
				}
			}
		}
		ksort( $out );
		$cache[ $theme_id ] = $out;
		return $out;
	}

	/**
	 * Mută rezervarea pe altă oră a aceluiași eveniment. Noua oră se blochează întâi (atomic),
	 * abia apoi se eliberează cea veche: dacă noua oră e ocupată, rezervarea rămâne neschimbată.
	 *
	 * @param int    $id    Rezervarea.
	 * @param string $start Noua dată și oră, 'Y-m-d H:i'.
	 * @return true|WP_Error
	 */
	public static function move( $id, $start ) {
		return self::exclusive(
			function () use ( $id, $start ) {
				return self::move_locked( (int) $id, $start );
			}
		);
	}

	private static function move_locked( $id, $start ) {
		wp_cache_delete( $id, 'post_meta' );
		$b = self::get( $id );
		if ( ! $b || ! $b['theme'] || 'publish' !== get_post_status( $id ) || 'cancelled' === $b['status'] ) {
			return new WP_Error( 'stm_move', 'Rezervarea nu poate fi mutată (este anulată, ștearsă sau incompletă).' );
		}
		$start = trim( (string) $start );
		$dt    = DateTime::createFromFormat( '!Y-m-d H:i', $start );
		if ( ! $dt || $dt->format( 'Y-m-d H:i' ) !== $start ) {
			return new WP_Error( 'stm_move', 'Data sau ora nu sunt valide; rezervarea nu a fost mutată.' );
		}
		if ( $start === $b['start'] ) {
			return new WP_Error( 'stm_move', 'Rezervarea este deja la această dată și oră.' );
		}
		if ( ! self::lock( $b['theme'], $start, $id ) ) {
			return new WP_Error( 'stm_move', 'Ora aleasă este deja ocupată de altă rezervare. Rezervarea nu a fost mutată.' );
		}
		if ( $b['start'] ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete(
				self::locks_table(),
				array(
					'theme_id'   => $b['theme'],
					'slot_start' => $b['start'] . ':00',
					'booking_id' => $id,
				)
			);
		}
		$old        = $b['start'];
		$b['start'] = $start;
		update_post_meta( $id, '_stm_start', $start );
		update_post_meta( $id, '_stm_reminded', 0 );
		delete_post_meta( $id, '_stm_remind_tries' );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => self::title( $b ),
			)
		);
		if ( is_admin() && STM_Helpers::clashes_other( $id, $b['theme'], $start ) ) {
			set_transient( 'stm_notice_' . get_current_user_id(), 'Atenție: noua oră se suprapune cu altă rezervare.', 60 );
		}
		self::later(
			function () use ( $id, $old ) {
				do_action( 'stm_booking_moved', $id, $old );
			}
		);
		return true;
	}

	/**
	 * „Schimbă data” din Dashboard: listă cu orele libere ale evenimentului. HTML escapat.
	 * Nu se folosește în lista de rezervări (acolo tabelul este deja într-un formular).
	 */
	public static function move_form( $b, $open = false ) {
		if ( empty( $b['start'] ) || empty( $b['theme'] ) || 'cancelled' === $b['status'] || ! current_user_can( 'edit_post', $b['id'] ) ) {
			return '';
		}
		$edit = '<a href="' . esc_url( admin_url( 'post.php?post=' . (int) $b['id'] . '&action=edit' ) ) . '">pagina rezervării</a>';
		$html = '<details class="stm-move"' . ( $open ? ' open' : '' ) . '><summary>Schimbă data</summary>';
		$free = self::free_slots( $b['theme'] );
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="stm_move"><input type="hidden" name="id" value="' . (int) $b['id'] . '">'
			. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'stm_move_' . $b['id'] ) ) . '">' . wp_referer_field( false );
		if ( $free ) {
			$html .= '<select name="slot"><option value="">Alege o oră liberă a evenimentului…</option>';
			foreach ( $free as $date => $times ) {
				$ts    = strtotime( $date . ' 12:00' );
				$html .= '<optgroup label="' . esc_attr( STM_Helpers::date_label( $date ) ) . '">';
				foreach ( $times as $time ) {
					$html .= '<option value="' . esc_attr( $date . ' ' . $time ) . '">' . esc_html( wp_date( 'D j M', $ts ) . ' · ' . $time ) . '</option>';
				}
				$html .= '</optgroup>';
			}
			$html .= '</select>';
		} else {
			$html .= '<p class="stm-muted">Evenimentul nu mai are ore libere în program; scrie data și ora mai jos.</p>';
		}
		// Orice dată și oră, scrise de mână (și în afara programului): are prioritate față de lista de mai sus.
		$html .= '<span class="stm-move-manual">' . ( $free ? 'sau altă dată: ' : '' )
			. '<input type="date" name="date" aria-label="Data nouă"> <input type="time" name="time" aria-label="Ora nouă"></span>'
			. '<label><input type="checkbox" name="notify" value="1" checked> Trimite clientului email cu noua dată</label>'
			. '<button type="submit" class="button button-primary button-small">Mută rezervarea</button>'
			. '<p class="stm-muted">Data scrisă de mână poate fi oricare, și în afara programului. Alt eveniment: ' . $edit . '.</p>'
			. '</form></details>';
		return $html;
	}

	public static function handle_move() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'stm_move_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Nu ai drepturi pentru această acțiune.' );
		}
		$old  = self::get( $id );
		$slot = isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( $_POST['slot'] ) ) : '';
		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$time = isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : '';
		if ( '' !== $date || '' !== $time ) {
			// Data scrisă de mână are prioritate; dacă lipsește ora sau data, move() o respinge ca nevalidă.
			$slot = trim( $date . ' ' . substr( $time, 0, 5 ) );
		}
		$res  = self::move( $id, $slot );
		$back = remove_query_arg( array( 'stm_done', 'stm_moved', 'stm_move' ),wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_THEME . '&page=stm-dashboard' ) );
		if ( is_wp_error( $res ) ) {
			set_transient( 'stm_notice_' . get_current_user_id(), $res->get_error_message(), 60 );
		} else {
			if ( ! empty( $_POST['notify'] ) ) {
				STM_Emails::moved( $id, $old['start'] );
			}
			$back = add_query_arg( 'stm_moved', 1, $back );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/* ---------- Admin edit screen (manual / phone bookings) ---------- */

	public static function meta_boxes() {
		add_meta_box( 'stm_booking', 'Detalii rezervare', array( __CLASS__, 'box' ), STM_Helpers::CPT_BOOKING, 'normal', 'high' );
		add_meta_box( 'stm_booking_acts', 'Calendar și WhatsApp', array( __CLASS__, 'box_actions' ), STM_Helpers::CPT_BOOKING, 'side', 'high' );
	}

	/**
	 * Butoanele mari „Adaugă în Google Calendar” / „Trimite confirmarea pe WhatsApp”, cu mesajul care pleacă.
	 */
	public static function box_actions( $post ) {
		$b = self::get( $post->ID );
		if ( empty( $b['start'] ) || in_array( $post->post_status, array( 'auto-draft', 'draft' ), true ) ) {
			echo '<p class="description">Butoanele apar după ce salvezi rezervarea.</p>';
			return;
		}
		if ( 'cancelled' === $b['status'] ) {
			$by = (string) get_post_meta( $post->ID, '_stm_cancelled_by', true );
			$at = (int) get_post_meta( $post->ID, '_stm_cancelled_at', true );
			echo '<p><span class="stm-badge stm-badge--cancelled">Anulată</span> ' . esc_html( ( 'client' === $by ? 'de client' : ( 'admin' === $by ? 'din admin' : '' ) ) . ( $at ? ', ' . wp_date( 'j M Y, H:i', $at ) : '' ) ) . '</p>';
			delete_post_meta( $post->ID, '_stm_cancel_new' ); // Anularea a fost văzută.
			if ( STM_Helpers::wa_cancel_url( $b ) ) {
				echo STM_Helpers::booking_actions( $b, 'big' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție.
				echo '<p class="stm-wa-label">Mesajul pe WhatsApp:</p><div class="stm-wa-preview">' . esc_html( STM_Helpers::wa_cancel_message( $b ) ) . '</div>';
			}
			return;
		}
		echo STM_Helpers::booking_actions( $b, 'big' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție.
		if ( STM_Helpers::wa_url( $b ) ) {
			echo '<p class="stm-wa-label">Mesajul pe WhatsApp:</p><div class="stm-wa-preview">' . esc_html( STM_Helpers::wa_message( $b ) ) . '</div>';
			echo '<p class="description">Textul se schimbă din Setări, la „Mesaj de confirmare pe WhatsApp”.</p>';
		} else {
			echo '<p class="description">Fără număr de telefon valid nu se poate deschide WhatsApp.</p>';
		}
	}

	public static function box( $post ) {
		$b = self::get( $post->ID );
		delete_post_meta( $post->ID, '_stm_new' ); // Rezervarea a fost deschisă: nu mai e „nouă”.
		if ( ! $b['status'] ) {
			$b['status'] = 'confirmed';
			$b['people'] = 1;
			// Venit din „Programul zilei” (+ Rezervare manuală): evenimentul, ziua și ora sunt deja alese.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( ! empty( $_GET['stm_theme'] ) ) {
				$b['theme'] = absint( $_GET['stm_theme'] );
			}
			if ( ! empty( $_GET['stm_date'] ) && ! empty( $_GET['stm_time'] ) ) {
				$b['start'] = sanitize_text_field( wp_unslash( $_GET['stm_date'] ) ) . ' ' . sanitize_text_field( wp_unslash( $_GET['stm_time'] ) );
			}
			// phpcs:enable
		}
		$themes = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_THEME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
			)
		);
		wp_nonce_field( 'stm_booking_save', 'stm_booking_nonce' );
		// Cum era rezervarea la deschiderea paginii: dacă între timp clientul o mută sau o anulează, salvarea nu îi dă schimbarea înapoi.
		echo '<input type="hidden" name="stmb[seen]" value="' . esc_attr( self::seen( self::get( $post->ID ) ) ) . '">';
		$date = $b['start'] ? substr( $b['start'], 0, 10 ) : '';
		$time = $b['start'] ? substr( $b['start'], 11, 5 ) : '';
		?>
		<table class="form-table">
			<tr>
				<th><label for="stm-b-theme">Eveniment</label></th>
				<td><select id="stm-b-theme" name="stmb[theme]">
					<?php foreach ( $themes as $t ) : ?>
						<option value="<?php echo (int) $t->ID; ?>" <?php selected( $b['theme'], $t->ID ); ?>><?php echo esc_html( get_the_title( $t ) ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th>Data și ora</th>
				<td><input type="date" name="stmb[date]" value="<?php echo esc_attr( $date ); ?>" required> <input type="time" name="stmb[time]" value="<?php echo esc_attr( $time ); ?>" required>
				<p class="description">De obicei una dintre orele de început ale evenimentului (ex. 12:00, 13:00…); poate fi și în afara programului.</p>
				<?php if ( 'publish' === $post->post_status && $b['start'] && $b['email'] && 'cancelled' !== $b['status'] ) : ?>
					<p><label><input type="checkbox" name="stmb[notify_move]" value="1" checked> Dacă schimb data sau ora, trimite clientului email cu noua dată</label></p>
				<?php endif; ?></td>
			</tr>
			<tr>
				<th><label for="stm-b-package">Pachet</label></th>
				<td><input type="text" id="stm-b-package" class="regular-text" name="stmb[package]" value="<?php echo esc_attr( $b['package'] ); ?>"> Preț <input type="text" class="small-text" name="stmb[price]" value="<?php echo esc_attr( $b['price'] ); ?>"> lei</td>
			</tr>
			<tr>
				<th><label for="stm-b-coupon">Reducere</label></th>
				<td>cod <input type="text" id="stm-b-coupon" class="small-text" name="stmb[coupon]" value="<?php echo esc_attr( $b['coupon'] ); ?>" placeholder="opțional">
					reducere <input type="text" class="small-text" name="stmb[discount]" value="<?php echo esc_attr( $b['discount'] ); ?>"> lei
					<?php if ( '' !== (string) $b['total'] ) : ?><span class="description">Total de plată: <strong><?php echo esc_html( STM_Helpers::money( $b['total'] ) ); ?></strong></span><?php endif; ?>
					<p class="description">Scrie codul și suma redusă (ex. 60) dacă vrei să aplici manual un cupon; totalul se calculează la salvare.</p></td>
			</tr>
			<tr>
				<th>Protocol</th>
				<td><label><input type="checkbox" name="stmb[protocol]" value="1" <?php checked( STM_Helpers::is_protocol( $b ) ); ?>> Ședință protocol (prieteni, parteneri)</label>
					<p class="description">Ora apare ocupată în calendar, dar ședința nu se adună la încasări (Dashboard, Programul zilei, export). Clientul nu vede prețul în emailuri.</p></td>
			</tr>
			<tr>
				<th><label for="stm-b-name">Nume</label></th>
				<td><input type="text" id="stm-b-name" class="regular-text" name="stmb[name]" value="<?php echo esc_attr( $b['name'] ); ?>" required></td>
			</tr>
			<tr>
				<th><label for="stm-b-phone">Telefon</label></th>
				<td><input type="tel" id="stm-b-phone" class="regular-text" name="stmb[phone]" value="<?php echo esc_attr( $b['phone'] ); ?>"></td>
			</tr>
			<tr>
				<th><label for="stm-b-email">Email</label></th>
				<td><input type="email" id="stm-b-email" class="regular-text" name="stmb[email]" value="<?php echo esc_attr( $b['email'] ); ?>"></td>
			</tr>
			<tr>
				<th><label for="stm-b-people">Persoane</label></th>
				<td><input type="number" id="stm-b-people" min="1" class="small-text" name="stmb[people]" value="<?php echo (int) $b['people']; ?>"></td>
			</tr>
			<tr>
				<th><label for="stm-b-notes">Observații</label></th>
				<td><textarea id="stm-b-notes" rows="3" class="large-text" name="stmb[notes]"><?php echo esc_textarea( $b['notes'] ); ?></textarea></td>
			</tr>
			<tr>
				<th><label for="stm-b-status">Status</label></th>
				<td><select id="stm-b-status" name="stmb[status]">
					<?php foreach ( STM_Helpers::STATUS_LABELS as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $b['status'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( in_array( $post->post_status, array( 'auto-draft', 'draft' ), true ) ) : ?>
					<p><label><input type="checkbox" name="stmb[send_email]" value="1"> Trimite clientului emailul de confirmare</label></p>
				<?php endif; ?>
				</td>
			</tr>
			<?php if ( $b['source'] ) : ?>
			<tr><th>Rezervat de pe</th><td><?php echo esc_html( $b['source'] ); ?></td></tr>
			<?php endif; ?>
			<?php if ( $b['ip'] ) : ?>
				<?php
				$blocked = STM_Helpers::ip_blocked( $b['ip'] );
				$same    = self::count_by_ip( $b['ip'] ) - 1;
				?>
			<tr>
				<th>Adresă IP</th>
				<td><code><?php echo esc_html( $b['ip'] ); ?></code>
					<?php if ( $b['ip_via'] ) : ?><span class="description">prin serverul <?php echo esc_html( $b['ip_via'] ); ?></span><?php endif; ?>
					<?php if ( $blocked ) : ?><strong style="color:#b32d2e">blocat</strong><?php endif; ?>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<?php if ( $blocked ) : ?>
							<a class="button button-small" href="<?php echo esc_url( STM_Helpers::block_ip_url( $b['ip'], false ) ); ?>">Deblochează</a>
						<?php else : ?>
							<a class="button button-small" href="<?php echo esc_url( STM_Helpers::block_ip_url( $b['ip'], true ) ); ?>" onclick="return confirm('De la acest IP nu se vor mai putea face rezervări online. Continui?')">Blochează acest IP</a>
						<?php endif; ?>
					<?php endif; ?>
					<p class="description">
						<?php if ( $same > 0 ) : ?>
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING . '&stm_ip=' . rawurlencode( $b['ip'] ) . '&stm_when=all' ) ); ?>">Încă <?php echo (int) $same; ?> <?php echo 1 === $same ? 'rezervare' : 'rezervări'; ?> de la același IP</a>.
						<?php else : ?>
							Nicio altă rezervare de la acest IP.
						<?php endif; ?>
						Pe internet mobil, același IP poate fi folosit de mai mulți oameni și se schimbă des.
					</p>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	private static function seen( $b ) {
		return $b['theme'] . '|' . $b['start'] . '|' . $b['status'];
	}

	public static function save_admin( $post_id, $post ) {
		if ( ! isset( $_POST['stm_booking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['stm_booking_nonce'] ) ), 'stm_booking_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		$in  = isset( $_POST['stmb'] ) && is_array( $_POST['stmb'] ) ? wp_unslash( $_POST['stmb'] ) : array();
		$old = self::get( $post_id );
		$new = $old;
		$is_new = empty( $old['token'] );

		$new['theme']   = absint( isset( $in['theme'] ) ? $in['theme'] : 0 );
		$date           = sanitize_text_field( isset( $in['date'] ) ? $in['date'] : '' );
		$time           = sanitize_text_field( isset( $in['time'] ) ? $in['time'] : '' );
		$new['package'] = sanitize_text_field( isset( $in['package'] ) ? $in['package'] : '' );
		$new['price']   = sanitize_text_field( isset( $in['price'] ) ? $in['price'] : '' );
		$new['name']    = sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' );
		$new['phone']   = preg_replace( '/[^\d+ ]/', '', (string) ( isset( $in['phone'] ) ? $in['phone'] : '' ) );
		$new['email']   = sanitize_email( isset( $in['email'] ) ? $in['email'] : '' );
		$new['people']  = max( 1, absint( isset( $in['people'] ) ? $in['people'] : 1 ) );
		$new['notes']   = sanitize_textarea_field( isset( $in['notes'] ) ? $in['notes'] : '' );
		$new['coupon']  = STM_Coupons::normalize( isset( $in['coupon'] ) ? $in['coupon'] : '' );
		$disc           = trim( (string) ( isset( $in['discount'] ) ? $in['discount'] : '' ) );
		$new['discount'] = '' === $disc ? '' : max( 0, STM_Helpers::to_number( $disc ) );
		$new['total']   = '' === $disc ? '' : max( 0, round( STM_Helpers::to_number( $new['price'] ) - $new['discount'], 2 ) );
		$new['protocol'] = empty( $in['protocol'] ) ? '' : 1;
		$status         = isset( $in['status'] ) && isset( STM_Helpers::STATUS_LABELS[ $in['status'] ] ) ? $in['status'] : 'confirmed';

		$stale = ! $is_new && isset( $in['seen'] ) && $in['seen'] !== self::seen( $old );
		if ( $stale ) {
			$new['theme'] = $old['theme'];
			$date         = substr( (string) $old['start'], 0, 10 );
			$time         = substr( (string) $old['start'], 11, 5 );
			$status       = $old['status'];
		}

		if ( $is_new ) {
			$new['token']    = wp_generate_password( 32, false, false );
			$new['source']   = 'admin';
			$new['reminded'] = 0;
		}

		// Reactivare cu card cadou care între timp nu mai are destui bani: rămâne anulată.
		$gift_notice = '';
		if ( 'cancelled' === $old['status'] && 'cancelled' !== $status && ! $is_new && ! STM_Giftcards::can_reactivate( $new ) ) {
			$status      = 'cancelled';
			$gift_notice = 'Rezervarea a rămas „Anulată”: cardul cadou ' . $new['coupon'] . ' nu mai are destui bani (a fost folosit între timp).';
		}

		// A booking that already had a valid slot keeps it on error; a new one is kept as a draft
		// (nothing typed is lost, no slot is blocked) until a free time is chosen.
		$notice   = '';
		$draft    = false;
		$had_slot = (bool) $old['start'] && 'publish' === $post->post_status;
		$valid    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && null !== STM_Helpers::to_min( $time ) && $new['theme'];
		if ( $valid ) {
			$new['start'] = $date . ' ' . $time;
		} elseif ( $had_slot ) {
			$notice = 'Data sau ora nu sunt valide; rezervarea nu a fost mutată.';
		} else {
			$notice = 'Data sau ora nu sunt valide. Rezervarea a fost salvată ca ciornă: completează data și ora, apoi salvează din nou.';
			$draft  = true;
		}

		// Keep the slot lock in sync with the booking.
		if ( $valid && 'cancelled' !== $status ) {
			// Noua oră se blochează întâi, abia apoi se eliberează cea veche.
			// La reactivare, nici peste o ședință care doar se suprapune (alt eveniment, altă oră de început).
			$free = ! ( $had_slot && 'cancelled' === $old['status'] && STM_Helpers::clashes_other( $post_id, $new['theme'], $new['start'] ) )
				&& ( self::lock( $new['theme'], $new['start'], $post_id ) || self::lock_owner( $new['theme'], $new['start'] ) === (int) $post_id );
			if ( $free ) {
				self::unlock_except( $post_id, $new['theme'], $new['start'] );
			} else {
				if ( $had_slot && 'cancelled' === $old['status'] ) {
					// Ora a fost dată altui client cât timp rezervarea era anulată.
					$notice       = 'Rezervarea a rămas „Anulată”: ora aleasă este ocupată de altă rezervare. Alege altă oră și salvează din nou.';
					$status       = 'cancelled';
					$new['start'] = $old['start'];
					$new['theme'] = $old['theme'];
				} elseif ( $had_slot ) {
					$notice       = 'Ora aleasă este deja ocupată de altă rezervare. Rezervarea nu a fost mutată.';
					$new['start'] = $old['start'];
					$new['theme'] = $old['theme'];
				} else {
					$notice = 'Ora aleasă este deja ocupată. Rezervarea a fost salvată ca ciornă: alege altă oră și salvează din nou.';
					$draft  = true;
					self::unlock( $post_id );
				}
			}
		} elseif ( 'cancelled' === $status || $draft ) {
			self::unlock( $post_id );
		}
		if ( $draft ) {
			$status = 'pending';
		}

		if ( $new['start'] !== $old['start'] ) {
			delete_post_meta( $post_id, '_stm_remind_tries' );
			$new['reminded'] = 0;
		}

		$prev_status   = $old['status'];
		$new['status'] = $status;
		foreach ( self::FIELDS as $f ) {
			update_post_meta( $post_id, '_stm_' . $f, $new[ $f ] );
		}

		remove_action( 'save_post_' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'save_admin' ), 10 );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_title'  => self::title( $new ),
				'post_status' => $draft ? 'draft' : 'publish',
			)
		);
		add_action( 'save_post_' . STM_Helpers::CPT_BOOKING, array( __CLASS__, 'save_admin' ), 10, 2 );

		if ( $stale ) {
			$notice = 'Cât timp ai avut pagina deschisă, rezervarea a fost schimbată (de client sau din altă fereastră). Am păstrat starea ei de acum: ' . ( isset( STM_Helpers::STATUS_LABELS[ $status ] ) ? STM_Helpers::STATUS_LABELS[ $status ] : $status ) . ', ' . $new['start'] . '. Restul modificărilor tale s-au salvat.';
		}
		if ( ! $notice && $gift_notice ) {
			$notice = $gift_notice;
		}
		if ( ! $notice && ! $draft && 'cancelled' !== $status && $new['start'] && STM_Helpers::clashes_other( $post_id, $new['theme'], $new['start'] ) ) {
			$notice = 'Atenție: ora se suprapune cu altă rezervare. Rezervarea a fost salvată.';
		}
		if ( $notice ) {
			set_transient( 'stm_notice_' . get_current_user_id(), $notice, 60 );
		}
		// Soldul cardurilor cadou (codul vechi și cel nou) se recalculează din rezervări.
		STM_Giftcards::resync_code( $old['coupon'] );
		STM_Giftcards::resync_code( $new['coupon'] );
		if ( $draft ) {
			return;
		}
		// The confirmation email is sent once, the first time a manual booking gets a real slot.
		if ( ( $is_new || ! $had_slot ) && ! empty( $in['send_email'] ) ) {
			do_action( 'stm_booking_created', $post_id );
		} elseif ( $had_slot && $prev_status !== $status ) {
			do_action( 'stm_booking_status', $post_id, $status, $prev_status );
		} elseif ( $had_slot && 'cancelled' !== $status && ( $new['start'] !== $old['start'] || $new['theme'] !== $old['theme'] ) ) {
			do_action( 'stm_booking_rescheduled', $post_id, $old['start'] );
			if ( ! empty( $in['notify_move'] ) && $new['start'] > STM_Helpers::now()->format( 'Y-m-d H:i' ) ) {
				STM_Emails::moved( $post_id, $old['start'] );
			}
		}
	}

	public static function notices() {
		$key    = 'stm_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['stm_done'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Statusul rezervării a fost actualizat.</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['stm_protocol'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . ( 'on' === $_GET['stm_protocol'] ? 'Ședința este acum protocol: ora rămâne ocupată, dar nu se mai adună la încasări.' : 'Ședința nu mai este protocol: se adună din nou la încasări.' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['stm_moved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Rezervarea a fost mutată pe noua dată. Ora veche este din nou liberă.</p></div>';
		}
	}

	/* ---------- Admin list ---------- */

	public static function columns( $columns ) {
		return array(
			'cb'          => $columns['cb'],
			'stm_start'   => 'Data și ora',
			'title'       => 'Client',
			'stm_contact' => 'Contact',
			'stm_theme'   => 'Eveniment',
			'stm_package' => 'Pachet',
			'stm_people'  => 'Pers.',
			'stm_status'  => 'Status',
			'stm_source'  => 'Sursă',
		);
	}

	public static function column( $column, $post_id ) {
		$b = self::get( $post_id );
		switch ( $column ) {
			case 'stm_start':
				if ( $b['start'] ) {
					echo '<strong>' . esc_html( wp_date( 'D, j M Y', strtotime( substr( $b['start'], 0, 10 ) . ' 12:00' ) ) ) . '</strong><br>' . esc_html( substr( $b['start'], 11, 5 ) );
				}
				if ( get_post_meta( $post_id, '_stm_new', true ) && 'publish' === get_post_status( $post_id ) ) {
					echo ' <span class="stm-badge stm-badge--new">Nouă</span>';
					delete_post_meta( $post_id, '_stm_new' ); // Văzută în listă: iese din numărul de pe meniu.
				}
				if ( get_post_meta( $post_id, '_stm_cancel_new', true ) && 'publish' === get_post_status( $post_id ) ) {
					echo ' <span class="stm-badge stm-badge--cancelled">Anulare nouă</span>';
					delete_post_meta( $post_id, '_stm_cancel_new' );
				}
				break;
			case 'stm_contact':
				if ( $b['phone'] ) {
					echo '<a href="tel:' . esc_attr( preg_replace( '/\s+/', '', $b['phone'] ) ) . '">' . esc_html( $b['phone'] ) . '</a><br>';
				}
				if ( $b['email'] ) {
					echo '<a href="mailto:' . esc_attr( $b['email'] ) . '">' . esc_html( $b['email'] ) . '</a>';
				}
				echo STM_Helpers::booking_actions( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție.
				break;
			case 'stm_theme':
				echo esc_html( $b['theme'] ? get_the_title( $b['theme'] ) : '–' );
				break;
			case 'stm_package':
				echo esc_html( $b['package'] );
				if ( STM_Helpers::is_protocol( $b ) ) {
					echo '<br><span class="stm-badge stm-badge--protocol" title="Nu se adună la încasări">Protocol</span>';
				} elseif ( $b['price'] ) {
					echo '<br><span class="stm-muted">' . esc_html( STM_Helpers::price_label( $b['price'] ) ) . '</span>';
				}
				if ( ! STM_Helpers::is_protocol( $b ) && '' !== (string) $b['discount'] && (float) $b['discount'] > 0 ) {
					echo '<br><span class="stm-muted">cupon ' . esc_html( $b['coupon'] ) . ' −' . esc_html( STM_Helpers::money( $b['discount'] ) ) . ' → <strong>' . esc_html( STM_Helpers::money( $b['total'] ) ) . '</strong></span>';
				}
				if ( $b['notes'] ) {
					echo '<br><span class="stm-muted" title="' . esc_attr( $b['notes'] ) . '">📝 ' . esc_html( wp_trim_words( $b['notes'], 8 ) ) . '</span>';
				}
				break;
			case 'stm_people':
				echo (int) $b['people'];
				break;
			case 'stm_status':
				echo self::status_cell( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție.
				if ( 'cancelled' === $b['status'] ) {
					$by = (string) get_post_meta( $post_id, '_stm_cancelled_by', true );
					$at = (int) get_post_meta( $post_id, '_stm_cancelled_at', true );
					if ( $by || $at ) {
						echo '<span class="stm-muted">' . esc_html( trim( ( 'client' === $by ? 'de client' : ( 'admin' === $by ? 'din admin' : '' ) ) . ( $at ? ' · ' . wp_date( 'j M, H:i', $at ) : '' ), ' ·' ) ) . '</span>';
					}
				}
				break;
			case 'stm_source':
				echo esc_html( 'admin' === $b['source'] ? 'Adăugată manual' : $b['source'] );
				break;
		}
	}

	/**
	 * Badge de status + butoane rapide (Confirmă / Anulează). HTML deja escapat.
	 */
	public static function status_cell( $b ) {
		$label = isset( STM_Helpers::STATUS_LABELS[ $b['status'] ] ) ? STM_Helpers::STATUS_LABELS[ $b['status'] ] : $b['status'];
		$html  = '<span class="stm-badge stm-badge--' . esc_attr( $b['status'] ) . '">' . esc_html( $label ) . '</span>';
		if ( ! current_user_can( 'edit_post', $b['id'] ) || 'trash' === get_post_status( $b['id'] ) ) {
			return $html;
		}
		$url = function ( $to ) use ( $b ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=stm_status&id=' . $b['id'] . '&to=' . $to ), 'stm_status_' . $b['id'] );
		};
		$btn = array();
		if ( 'pending' === $b['status'] ) {
			$btn[] = '<a class="button stm-ok" href="' . esc_url( $url( 'confirmed' ) ) . '">✓ Confirmă</a>';
		}
		if ( 'cancelled' === $b['status'] ) {
			$btn[] = '<a class="button" href="' . esc_url( $url( 'confirmed' ) ) . '" title="Reactivează, dacă ora e încă liberă">Reactivează</a>';
		} else {
			$btn[] = '<a class="button stm-no" href="' . esc_url( $url( 'cancelled' ) ) . '" onclick="return confirm(\'Anulezi rezervarea? Clientul primește un email.\')">✕ Anulează</a>';
		}
		return $html . '<div class="stm-quick">' . implode( '', $btn ) . '</div>';
	}

	public static function bulk_actions( $actions ) {
		unset( $actions['edit'] );
		$actions['stm_confirm'] = 'Confirmă';
		$actions['stm_cancel']  = 'Anulează (clientul primește email)';
		return $actions;
	}

	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( 'stm_confirm' !== $action && 'stm_cancel' !== $action ) {
			return $redirect;
		}
		$to     = 'stm_confirm' === $action ? 'confirmed' : 'cancelled';
		$done   = 0;
		$failed = array();
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) || get_post_meta( $id, '_stm_status', true ) === $to ) {
				continue;
			}
			if ( self::set_status( (int) $id, $to ) ) {
				++$done;
			} else {
				$failed[] = get_the_title( $id );
			}
		}
		if ( $failed ) {
			set_transient( 'stm_notice_' . get_current_user_id(), 'Nu au putut fi schimbate (ora e ocupată de altă rezervare sau cardul cadou nu mai are destui bani): ' . wp_specialchars_decode( implode( '; ', $failed ), ENT_QUOTES ) . '.', 60 );
		}
		return $done ? add_query_arg( 'stm_done', $done, $redirect ) : remove_query_arg( 'stm_done', $redirect );
	}

	public static function sortable( $columns ) {
		$columns['stm_start'] = 'stm_start';
		return $columns;
	}

	public static function filters( $post_type ) {
		if ( STM_Helpers::CPT_BOOKING !== $post_type ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$theme  = isset( $_GET['stm_theme'] ) ? absint( $_GET['stm_theme'] ) : 0;
		$status = isset( $_GET['stm_status'] ) ? sanitize_key( $_GET['stm_status'] ) : '';
		$when   = isset( $_GET['stm_when'] ) ? sanitize_key( $_GET['stm_when'] ) : self::default_when();
		// phpcs:enable
		$themes = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_THEME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
			)
		);
		echo '<select name="stm_theme"><option value="">Toate evenimentele</option>';
		foreach ( $themes as $t ) {
			printf( '<option value="%d" %s>%s</option>', (int) $t->ID, selected( $theme, $t->ID, false ), esc_html( get_the_title( $t ) ) );
		}
		echo '</select><select name="stm_status"><option value="">Toate statusurile</option>';
		foreach ( STM_Helpers::STATUS_LABELS as $k => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $status, $k, false ), esc_html( $label ) );
		}
		echo '</select><select name="stm_when">';
		printf( '<option value="upcoming" %s>Viitoare</option>', selected( $when, 'upcoming', false ) );
		printf( '<option value="past" %s>Trecute</option>', selected( $when, 'past', false ) );
		printf( '<option value="all" %s>Toate datele</option>', selected( $when, 'all', false ) );
		echo '</select>';
	}

	/**
	 * În coș se văd implicit toate rezervările șterse (și cele trecute), în rest cele viitoare.
	 */
	private static function default_when() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		return isset( $_GET['post_status'] ) && 'trash' === $_GET['post_status'] ? 'all' : 'upcoming';
	}

	/**
	 * Tabul „Coș” apare mereu deasupra listei, chiar și când e gol.
	 */
	public static function views( $views ) {
		$count = wp_count_posts( STM_Helpers::CPT_BOOKING );
		$n     = isset( $count->trash ) ? (int) $count->trash : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$current = isset( $_GET['post_status'] ) && 'trash' === $_GET['post_status'];
		$views['trash'] = '<a href="' . esc_url( admin_url( 'edit.php?post_status=trash&post_type=' . STM_Helpers::CPT_BOOKING ) ) . '"' . ( $current ? ' class="current" aria-current="page"' : '' ) . '>Coș (rezervări șterse) <span class="count">(' . $n . ')</span></a>';
		return $views;
	}

	public static function list_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || STM_Helpers::CPT_BOOKING !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$meta = array();
		if ( ! empty( $_GET['stm_theme'] ) ) {
			$meta[] = array(
				'key'   => '_stm_theme',
				'value' => absint( $_GET['stm_theme'] ),
			);
		}
		if ( ! empty( $_GET['stm_status'] ) ) {
			$meta[] = array(
				'key'   => '_stm_status',
				'value' => sanitize_key( $_GET['stm_status'] ),
			);
		}
		if ( ! empty( $_GET['stm_ip'] ) ) {
			$meta[] = array(
				'key'   => '_stm_ip',
				'value' => sanitize_text_field( wp_unslash( $_GET['stm_ip'] ) ),
			);
		}
		$when = isset( $_GET['stm_when'] ) ? sanitize_key( $_GET['stm_when'] ) : self::default_when();
		$past = 'past' === $when;
		// phpcs:enable
		if ( 'all' !== $when ) {
			$meta[] = array(
				'key'     => '_stm_start',
				'value'   => STM_Helpers::now()->format( 'Y-m-d 00:00' ),
				'compare' => $past ? '<' : '>=',
			);
		}
		$meta['stm_start_clause'] = array(
			'key'     => '_stm_start',
			'compare' => 'EXISTS',
		);
		$query->set( 'meta_query', $meta );
		$orderby = $query->get( 'orderby' );
		if ( ! $orderby || 'stm_start' === $orderby ) {
			$query->set( 'orderby', 'stm_start_clause' );
			$query->set( 'order', $query->get( 'order' ) ? $query->get( 'order' ) : ( $past ? 'DESC' : 'ASC' ) );
		}
	}

	public static function row_actions( $actions, $post ) {
		if ( STM_Helpers::CPT_BOOKING !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );
		if ( 'trash' === $post->post_status ) {
			return $actions; // În coș rămân doar „Restaurează” și „Șterge definitiv”.
		}
		$status = get_post_meta( $post->ID, '_stm_status', true );
		$url    = function ( $to ) use ( $post ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=stm_status&id=' . $post->ID . '&to=' . $to ), 'stm_status_' . $post->ID );
		};
		if ( 'pending' === $status ) {
			$actions['stm_confirm'] = '<a href="' . esc_url( $url( 'confirmed' ) ) . '">Confirmă</a>';
		}
		if ( 'cancelled' !== $status && 'publish' === $post->post_status ) {
			$move                = admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_THEME . '&page=stm-dashboard&stm_move=' . $post->ID );
			$actions['stm_move'] = '<a href="' . esc_url( $move ) . '">Schimbă data</a>';
		}
		if ( 'publish' === $post->post_status ) {
			$on                      = (bool) get_post_meta( $post->ID, '_stm_protocol', true );
			$actions['stm_protocol'] = '<a href="' . esc_url( self::protocol_url( $post->ID, ! $on ) ) . '">' . ( $on ? 'Scoate din protocol' : 'Protocol' ) . '</a>';
		}
		if ( 'cancelled' !== $status ) {
			$actions['stm_cancel'] = '<a href="' . esc_url( $url( 'cancelled' ) ) . '" onclick="return confirm(\'Anulezi rezervarea? Clientul primește un email.\')">Anulează</a>';
		}
		return $actions;
	}

	/* ---------- Protocol (ședințe care nu se încasează) ---------- */

	public static function protocol_url( $id, $on ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=stm_protocol&id=' . (int) $id . '&on=' . ( $on ? 1 : 0 ) ), 'stm_protocol_' . (int) $id );
	}

	public static function handle_protocol() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'stm_protocol_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) || ! self::get( $id ) ) {
			wp_die( 'Nu ai drepturi pentru această acțiune.' );
		}
		$on = ! empty( $_GET['on'] );
		update_post_meta( $id, '_stm_protocol', $on ? 1 : '' );
		// Descrierea din Google Calendar arată „protocol” în loc de preț.
		if ( class_exists( 'STM_GCal' ) && 'publish' === get_post_status( $id ) ) {
			STM_GCal::sync( $id );
		}
		$back = remove_query_arg( array( 'stm_done', 'stm_moved', 'stm_move', 'stm_protocol' ), wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING ) );
		wp_safe_redirect( add_query_arg( 'stm_protocol', $on ? 'on' : 'off', $back ) );
		exit;
	}

	/** Câte rezervări (inclusiv anulate și din coș) au venit de la un IP. */
	public static function count_by_ip( $ip ) {
		$q = new WP_Query(
			array(
				'post_type'      => STM_Helpers::CPT_BOOKING,
				'post_status'    => array( 'publish', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_stm_ip', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => (string) $ip, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return (int) $q->found_posts;
	}

	public static function handle_block_ip() {
		$ip = isset( $_GET['ip'] ) ? sanitize_text_field( wp_unslash( $_GET['ip'] ) ) : '';
		check_admin_referer( 'stm_block_ip_' . $ip );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Nu ai drepturi pentru această acțiune.' );
		}
		$on = ! empty( $_GET['on'] );
		if ( STM_Helpers::block_ip( $ip, $on ) ) {
			set_transient( 'stm_notice_' . get_current_user_id(), $on ? 'IP-ul ' . $ip . ' a fost blocat: de la el nu se mai pot face rezervări online. Îl poți debloca din Setări.' : 'IP-ul ' . $ip . ' a fost deblocat.', 60 );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING ) );
		exit;
	}

	public static function handle_status() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'stm_status_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Nu ai drepturi pentru această acțiune.' );
		}
		$to = isset( $_GET['to'] ) ? sanitize_key( $_GET['to'] ) : '';
		$back = remove_query_arg( array( 'stm_done', 'stm_moved', 'stm_protocol' ), wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING ) );
		if ( get_post_meta( $id, '_stm_status', true ) === $to || self::set_status( $id, $to ) ) {
			$back = add_query_arg( 'stm_done', 1, $back );
		} else {
			set_transient( 'stm_notice_' . get_current_user_id(), 'Statusul nu a putut fi schimbat: ora poate fi ocupată de altă rezervare, sau cardul cadou folosit nu mai are destui bani.', 60 );
		}
		wp_safe_redirect( $back );
		exit;
	}
}
