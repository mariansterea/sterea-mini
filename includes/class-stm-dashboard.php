<?php
/**
 * Dashboard: cifre cheie, ocuparea pe zile, următoarele rezervări.
 *
 * @package Sterea_Mini
 */

defined( 'ABSPATH' ) || exit;

class STM_Dashboard {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'canonical' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'reorder' ), 100 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu_badge' ), 101 );
		add_action( 'stm_booking_created', array( __CLASS__, 'mark_new' ), 5 );
		add_action( 'stm_booking_status', array( __CLASS__, 'on_status' ), 5, 2 );
	}

	/* ---------- Rezervări noi (bulina cu număr de pe meniu) ---------- */

	/**
	 * Rezervările venite de pe site sunt „noi” până când le vezi în Dashboard, în listă sau le deschizi.
	 * Cele adăugate manual din admin nu se numără.
	 */
	public static function mark_new( $id ) {
		if ( 'admin' !== get_post_meta( $id, '_stm_source', true ) ) {
			update_post_meta( $id, '_stm_new', 1 );
		}
	}

	/**
	 * La anulare se reține când și de cine (clientul, din linkul din email, sau fotograful, din admin).
	 * Anulările făcute de client sunt „nevăzute” până când apar în Dashboard sau în lista de rezervări.
	 */
	public static function on_status( $id, $status ) {
		if ( 'cancelled' === $status ) {
			$by_client = (bool) did_action( 'stm_client_cancelled' );
			delete_post_meta( $id, '_stm_new' );
			update_post_meta( $id, '_stm_cancelled_at', time() );
			update_post_meta( $id, '_stm_cancelled_by', $by_client ? 'client' : 'admin' );
			if ( $by_client ) {
				update_post_meta( $id, '_stm_cancel_new', 1 );
			}
		} else {
			delete_post_meta( $id, '_stm_cancelled_at' );
			delete_post_meta( $id, '_stm_cancelled_by' );
			delete_post_meta( $id, '_stm_cancel_new' );
		}
	}

	/**
	 * ID-urile rezervărilor noi, nevăzute încă (fără cele din coș).
	 * Cu '_stm_cancel_new': anulările făcute de clienți, nevăzute încă.
	 */
	public static function new_ids( $key = '_stm_new' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish' ORDER BY p.ID ASC",
				$key,
				STM_Helpers::CPT_BOOKING
			)
		);
		return array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
	}

	/** Ce are nevoie de atenția fotografului: carduri de verificat, reamintiri care nu pleacă. */
	private static function alerts() {
		$cards = STM_Giftcards::to_review();
		if ( $cards ) {
			echo '<div class="stm-panel stm-new"><h2>Carduri cadou de verificat</h2><p>Aceste carduri sunt „Folosit”, dar rezervarea lor a fost anulată sau ștearsă și banii au rămas pe card. Dacă le-ai marcat tu „Folosit”, lasă-le așa; dacă nu, reactivează-le, ca destinatarul să poată rezerva.</p><ul>';
			foreach ( $cards as $id ) {
				$m = STM_Giftcards::meta( $id );
				echo '<li><a href="' . esc_url( get_edit_post_link( $id ) ) . '"><strong>' . esc_html( STM_Giftcards::code( $id ) ) . '</strong></a> · ' . esc_html( STM_Helpers::money( STM_Giftcards::balance( $id ) ) . ' · pentru ' . $m['to'] . ', de la ' . $m['buyer_name'] )
					. ' <a class="button button-small" href="' . esc_url( STM_Giftcards::action_url( 'review_on', $id ) ) . '">Reactivează cardul</a>'
					. ' <a class="button button-small" href="' . esc_url( STM_Giftcards::action_url( 'review_off', $id ) ) . '">Rămâne folosit</a></li>';
			}
			echo '</ul></div>';
		}
		$late = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'numberposts' => 20,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_stm_remind_tries',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_stm_start',
						'value'   => STM_Helpers::now()->format( 'Y-m-d H:i' ),
						'compare' => '>',
					),
					array(
						'key'   => '_stm_status',
						'value' => 'confirmed',
					),
				),
			)
		);
		if ( $late ) {
			echo '<div class="stm-panel stm-new"><h2>Reamintiri netrimise</h2><p>Emailul de reamintire nu a putut fi trimis. Se reîncearcă din oră în oră până la ședință; ca să fii sigur, sună clientul. Verifică și Setări → „Trimite un email de test”.</p><ul>';
			foreach ( $late as $id ) {
				$b = STM_Bookings::get( $id );
				echo '<li><strong>' . esc_html( STM_Helpers::date_label( substr( $b['start'], 0, 10 ) ) . ', ' . substr( $b['start'], 11, 5 ) ) . '</strong> · <a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $b['name'] ) . '</a> · ' . esc_html( $b['phone'] ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	public static function menu_badge() {
		global $menu, $submenu;
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$fresh = count( self::new_ids() );
		$gone  = count( self::new_ids( '_stm_cancel_new' ) );
		$n     = $fresh + $gone;
		if ( ! $n ) {
			return;
		}
		$parent = 'edit.php?post_type=' . STM_Helpers::CPT_THEME;
		$parts  = array();
		if ( $fresh ) {
			$parts[] = 1 === $fresh ? '1 rezervare nouă' : $fresh . ' rezervări noi';
		}
		if ( $gone ) {
			$parts[] = 1 === $gone ? '1 anulare nouă' : $gone . ' anulări noi';
		}
		$label = implode( ', ', $parts );
		$badge  = ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count" aria-hidden="true">' . $n . '</span><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
		foreach ( (array) $menu as $i => $item ) {
			if ( isset( $item[2] ) && $parent === $item[2] ) {
				$menu[ $i ][0] .= $badge; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				break;
			}
		}
		if ( ! empty( $submenu[ $parent ] ) ) {
			foreach ( $submenu[ $parent ] as $i => $item ) {
				if ( isset( $item[2] ) && 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING === $item[2] ) {
					$submenu[ $parent ][ $i ][0] .= $badge; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					break;
				}
			}
		}
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . STM_Helpers::CPT_THEME, 'Mini-ședințe – Dashboard', 'Dashboard', 'edit_others_posts', 'stm-dashboard', array( __CLASS__, 'render' ) );
	}

	/**
	 * Meniul principal trimite la admin.php?page=stm-dashboard. Acolo alte pluginuri (ex. LiteSpeed Cache,
	 * la „Purge All”) își construiesc linkurile cu post_type=post, iar WordPress răspunde „Cannot load stm-dashboard”.
	 * Paginile pluginului se deschid mereu la adresa lor corectă: edit.php?post_type=stm_theme&page=…
	 */
	public static function canonical() {
		global $pagenow;
		if ( 'admin.php' !== $pagenow || empty( $_GET['page'] ) || wp_doing_ajax() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $page, array( 'stm-dashboard', 'stm-schedule', 'stm-settings' ), true ) ) {
			return;
		}
		$args = array(
			'post_type' => STM_Helpers::CPT_THEME,
			'page'      => $page,
		);
		foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( is_string( $key ) && 0 === strpos( $key, 'stm_' ) && is_scalar( $value ) ) {
				$args[ sanitize_key( $key ) ] = rawurlencode( sanitize_text_field( wp_unslash( (string) $value ) ) );
			}
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Dashboard primul, apoi Evenimente, Rezervări, Programul zilei, Cupoane, Setări.
	 */
	public static function reorder() {
		global $submenu;
		$parent = 'edit.php?post_type=' . STM_Helpers::CPT_THEME;
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}
		$order = array( 'stm-dashboard', $parent, 'post-new.php?post_type=' . STM_Helpers::CPT_THEME, 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING, 'post-new.php?post_type=' . STM_Helpers::CPT_BOOKING, 'stm-schedule', 'edit.php?post_type=' . STM_Coupons::CPT, 'stm-settings' );
		usort(
			$submenu[ $parent ],
			function ( $a, $b ) use ( $order ) {
				$ia = array_search( $a[2], $order, true );
				$ib = array_search( $b[2], $order, true );
				$ia = false === $ia ? 99 : $ia;
				$ib = false === $ib ? 99 : $ib;
				return $ia - $ib;
			}
		);
	}

	public static function assets( $hook ) {
		if ( false !== strpos( $hook, 'stm-dashboard' ) || false !== strpos( $hook, 'stm-schedule' ) || false !== strpos( $hook, 'stm-settings' ) ) {
			wp_enqueue_style( 'stm-admin', STM_URL . 'assets/css/admin.css', array(), STM_VERSION );
		}
	}

	/**
	 * Datele pentru o listă de evenimente: sloturi, rezervări, sume.
	 */
	public static function stats( $theme_ids, $from, $to ) {
		$out = array(
			'slots'     => 0,
			'free'      => 0,
			'blocked'   => 0,
			'confirmed' => 0,
			'pending'   => 0,
			'cancelled' => 0,
			'gone'      => array(), // rezervările anulate din perioadă (cele mai recent anulate primele)
			'people'    => 0,
			'revenue'   => 0,
			'due'       => 0, // din 'revenue': ședințe care încă nu au avut loc (plata se face la ședință)
			'protocol'  => 0, // ședințe protocol (neanulate): ocupă ora, nu intră în încasări
			'days'      => array(), // theme|date => [theme, date, slots, booked]
			'upcoming'  => array(),
			'past'      => array(), // rezervări neanulate a căror oră a trecut (cele mai recente primele)
			'clients'   => array(),
		);
		$now = STM_Helpers::now()->format( 'Y-m-d H:i' );
		foreach ( $theme_ids as $tid ) {
			$meta  = STM_Helpers::theme_meta( $tid );
			$taken = STM_Helpers::taken( $tid );
			$busy  = isset( $busy ) ? $busy : STM_Helpers::busy();
			foreach ( $meta['days'] as $d ) {
				if ( $d['date'] < $from || $d['date'] > $to ) {
					continue;
				}
				$slots = STM_Helpers::day_slots( $meta, $d );
				$k     = $tid . '|' . $d['date'];
				$row   = array(
					'theme'  => $tid,
					'date'   => $d['date'],
					'slots'  => count( $slots ),
					'booked' => 0,
					'off'    => STM_Helpers::is_day_off( $d['date'] ),
				);
				foreach ( $slots as $t ) {
					$key = $d['date'] . ' ' . $t;
					if ( isset( $taken[ $key ] ) ) {
						++$row['booked'];
					} elseif ( in_array( $key, (array) $meta['blocked'], true ) ) {
						++$out['blocked'];
					} elseif ( $key > $now && ! $row['off'] && ! STM_Helpers::clashes( $busy, $key, $meta['duration'] ) ) {
						++$out['free'];
					}
				}
				$out['slots']     += $row['slots'];
				$out['days'][ $k ] = $row;
			}
		}
		if ( ! $theme_ids ) {
			return $out;
		}
		$ids = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_stm_theme',
						'value'   => array_map( 'intval', $theme_ids ),
						'compare' => 'IN',
					),
					array(
						'key'     => '_stm_start',
						'value'   => array( $from . ' 00:00', $to . ' 23:59' ),
						'compare' => 'BETWEEN',
					),
				),
			)
		);
		STM_Bookings::prime( $ids );
		foreach ( $ids as $id ) {
			$b = STM_Bookings::get( $id );
			// O rezervare cu datele incomplete nu trebuie să strice tot Dashboard-ul.
			if ( ! isset( STM_Helpers::STATUS_LABELS[ $b['status'] ] ) ) {
				continue;
			}
			if ( 'cancelled' === $b['status'] ) {
				++$out['cancelled'];
				$b['cancelled_at'] = (int) get_post_meta( $id, '_stm_cancelled_at', true );
				$b['cancelled_by'] = (string) get_post_meta( $id, '_stm_cancelled_by', true );
				$out['gone'][ sprintf( '%011d|%s|%d', $b['cancelled_at'], $b['start'], $id ) ] = $b;
				continue;
			}
			++$out[ $b['status'] ];
			// Rezervare mutată într-o zi din afara programului: ziua apare și ea la „Ocuparea pe zile”.
			$k = $b['theme'] . '|' . substr( $b['start'], 0, 10 );
			if ( ! isset( $out['days'][ $k ] ) ) {
				$out['days'][ $k ] = array(
					'theme'  => $b['theme'],
					'date'   => substr( $b['start'], 0, 10 ),
					'slots'  => 0,
					'booked' => 0,
					'off'    => false,
				);
			}
			if ( ! $out['days'][ $k ]['slots'] ) {
				++$out['days'][ $k ]['booked'];
			}
			$out['people']  += (int) $b['people'];
			$out['revenue'] += STM_Helpers::amount( $b );
			if ( $b['start'] >= $now ) {
				$out['due'] += STM_Helpers::amount( $b );
			}
			if ( STM_Helpers::is_protocol( $b ) ) {
				++$out['protocol'];
			}
			$out['clients'][ strtolower( $b['email'] ) ] = true;
			if ( $b['start'] >= $now ) {
				$out['upcoming'][ $b['start'] . '|' . $id ] = $b;
			} else {
				$out['past'][ $b['start'] . '|' . $id ] = $b;
			}
		}
		ksort( $out['upcoming'] );
		krsort( $out['past'] );
		krsort( $out['gone'] );
		ksort( $out['days'] );
		return $out;
	}

	/**
	 * Un rând din tabelele de rezervări ale Dashboard-ului (viitoare / trecute / cea de mutat).
	 */
	private static function row( $b, $is_new = false, $open = false ) {
		$made = (int) get_post_time( 'U', true, $b['id'] );
		?>
		<tr>
			<td><strong><?php echo esc_html( wp_date( 'D j M', strtotime( substr( $b['start'], 0, 10 ) . ' 12:00' ) ) ); ?></strong> <?php echo esc_html( substr( $b['start'], 11, 5 ) ); ?><?php echo $is_new ? ' <span class="stm-badge stm-badge--new">Nouă</span>' : ''; ?><?php echo STM_Bookings::move_form( $b, $open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție. ?></td>
			<td><a href="<?php echo esc_url( get_edit_post_link( $b['id'] ) ); ?>"><?php echo esc_html( $b['name'] ); ?></a><br><span class="stm-muted"><?php echo esc_html( $b['phone'] ); ?></span><?php echo STM_Helpers::booking_actions( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție. ?></td>
			<td><?php echo esc_html( $b['package'] ); ?><br><?php if ( STM_Helpers::is_protocol( $b ) ) : ?><span class="stm-badge stm-badge--protocol" title="Nu se adună la încasări">Protocol</span><?php else : ?><span class="stm-muted"><?php echo esc_html( STM_Helpers::money( STM_Helpers::amount( $b ) ) ); ?><?php echo ! empty( $b['coupon'] ) ? ' · ' . esc_html( $b['coupon'] ) : ''; ?></span><?php endif; ?><?php if ( current_user_can( 'edit_post', $b['id'] ) ) : ?> <a class="stm-proto-link" href="<?php echo esc_url( STM_Bookings::protocol_url( $b['id'], ! STM_Helpers::is_protocol( $b ) ) ); ?>"><?php echo STM_Helpers::is_protocol( $b ) ? 'scoate' : 'protocol'; ?></a><?php endif; ?></td>
			<td class="stm-made"><?php if ( $made ) : ?><?php echo esc_html( wp_date( 'j M Y', $made ) ); ?><br><span class="stm-muted"><?php echo esc_html( wp_date( 'H:i', $made ) ); ?></span><?php else : ?>—<?php endif; ?></td>
			<td><?php echo STM_Bookings::status_cell( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție. ?></td>
		</tr>
		<?php
	}

	/**
	 * Panoul „Anulări”: rezervările anulate din perioada aleasă, cu cine a anulat și când.
	 *
	 * @param array $gone   Rezervările anulate (din stats()).
	 * @param array $unseen ID-urile anulărilor făcute de clienți și nevăzute încă, ca chei.
	 */
	private static function cancelled_panel( $gone, $unseen ) {
		if ( ! $gone ) {
			return;
		}
		$all = admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING . '&stm_status=cancelled&stm_when=all' );
		?>
		<details class="stm-panel stm-gone"<?php echo $unseen ? ' open' : ''; ?>>
			<summary><?php echo 1 === count( $gone ) ? '1 rezervare anulată' : count( $gone ) . ' rezervări anulate'; ?><?php echo $unseen ? ' <span class="stm-badge stm-badge--cancelled">' . ( 1 === count( $unseen ) ? '1 nouă' : count( $unseen ) . ' noi' ) . '</span>' : ''; ?></summary>
			<p class="description">Orele lor sunt libere din nou pe site. Butonul WhatsApp deschide un mesaj gata scris către client. „Șterge” mută rezervarea în coș (bună pentru teste).</p>
			<table class="widefat stm-dash-table">
				<thead><tr><th>Era programată</th><th>Client</th><th>Pachet</th><th>Anulată</th><th>Status</th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( $gone, 0, 15 ) as $b ) : ?>
					<tr class="stm-row-cancelled">
						<td><strong><?php echo esc_html( wp_date( 'D j M', strtotime( substr( $b['start'], 0, 10 ) . ' 12:00' ) ) ); ?></strong> <?php echo esc_html( substr( $b['start'], 11, 5 ) ); ?><?php echo isset( $unseen[ $b['id'] ] ) ? ' <span class="stm-badge stm-badge--cancelled">Anulare nouă</span>' : ''; ?></td>
						<td><a href="<?php echo esc_url( get_edit_post_link( $b['id'] ) ); ?>"><?php echo esc_html( $b['name'] ); ?></a><br><span class="stm-muted"><?php echo esc_html( $b['phone'] ); ?></span><?php echo STM_Helpers::booking_actions( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție. ?></td>
						<td><?php echo esc_html( $b['package'] ); ?><br><?php if ( STM_Helpers::is_protocol( $b ) ) : ?><span class="stm-badge stm-badge--protocol">Protocol</span><?php else : ?><span class="stm-muted"><?php echo esc_html( STM_Helpers::money( STM_Helpers::amount( $b ) ) ); ?></span><?php endif; ?></td>
						<td class="stm-made"><?php echo esc_html( 'client' === $b['cancelled_by'] ? 'de client' : ( 'admin' === $b['cancelled_by'] ? 'de tine' : '—' ) ); ?><?php if ( $b['cancelled_at'] ) : ?><br><span class="stm-muted"><?php echo esc_html( wp_date( 'j M Y, H:i', $b['cancelled_at'] ) ); ?></span><?php endif; ?></td>
						<td><?php echo STM_Bookings::status_cell( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped în funcție. ?><?php if ( current_user_can( 'delete_post', $b['id'] ) ) : ?><a class="stm-trash-link" href="<?php echo esc_url( get_delete_post_link( $b['id'] ) ); ?>" onclick="return confirm('Muți rezervarea în coș? O poți restaura de acolo.')">Șterge</a><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><a href="<?php echo esc_url( $all ); ?>">Toate anulările →</a></p>
		</details>
		<?php
	}

	public static function render() {
		$themes = get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_THEME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtre read-only.
		$theme  = isset( $_GET['stm_theme'] ) ? absint( $_GET['stm_theme'] ) : 0;
		$period = isset( $_GET['stm_period'] ) ? sanitize_key( $_GET['stm_period'] ) : 'upcoming';
		// phpcs:enable
		$today = STM_Helpers::now()->format( 'Y-m-d' );
		$range = array(
			'upcoming' => array( $today, '9999-12-31', 'Toate zilele viitoare' ),
			'30'       => array( $today, STM_Helpers::now()->modify( '+30 days' )->format( 'Y-m-d' ), 'Următoarele 30 de zile' ),
			'month'    => array( STM_Helpers::now()->format( 'Y-m-01' ), STM_Helpers::now()->format( 'Y-m-t' ), 'Luna aceasta' ),
			'past'     => array( '2000-01-01', STM_Helpers::now()->modify( '-1 day' )->format( 'Y-m-d' ), 'Trecut' ),
			'all'      => array( '2000-01-01', '9999-12-31', 'Tot' ),
		);
		if ( ! isset( $range[ $period ] ) ) {
			$period = 'upcoming';
		}
		$ids = $theme ? array( $theme ) : wp_list_pluck( $themes, 'ID' );
		$s   = self::stats( $ids, $range[ $period ][0], $range[ $period ][1] );
		$occ = $s['slots'] ? min( 100, round( 100 * ( $s['confirmed'] + $s['pending'] ) / $s['slots'] ) ) : 0;
		// Cardurile „Rezervări” și „Total încasări” acoperă toate zilele evenimentelor alese, indiferent de perioadă.
		$m = 'all' === $period ? $s : self::stats( $ids, $range['all'][0], $range['all'][1] );
		$base = admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_THEME );
		// Rezervările noi: se arată aici o dată, apoi ies din numărul de pe meniu.
		$new = array();
		foreach ( self::new_ids() as $nid ) {
			$nb = STM_Bookings::get( $nid );
			if ( $nb ) {
				$new[ $nid ] = $nb;
			}
			delete_post_meta( $nid, '_stm_new' );
		}
		// Anulările făcute de clienți: marcate aici o dată, apoi ies din numărul de pe meniu.
		// Doar cele afișate acum (în evenimentul și perioada alese); restul rămân în numărul de pe meniu.
		$unseen = array();
		$fresh  = array_flip( self::new_ids( '_stm_cancel_new' ) );
		foreach ( array_slice( $s['gone'], 0, 15 ) as $gb ) {
			if ( isset( $fresh[ $gb['id'] ] ) ) {
				$unseen[ $gb['id'] ] = true;
				delete_post_meta( $gb['id'], '_stm_cancel_new' );
			}
		}
		$trash_count = wp_count_posts( STM_Helpers::CPT_BOOKING );
		$trash       = isset( $trash_count->trash ) ? (int) $trash_count->trash : 0;
		?>
		<div class="wrap stm-dash">
			<h1>Mini-ședințe</h1>
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="stm-dash-filters">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( STM_Helpers::CPT_THEME ); ?>">
				<input type="hidden" name="page" value="stm-dashboard">
				<select name="stm_theme" onchange="this.form.submit()">
					<option value="">Toate evenimentele</option>
					<?php foreach ( $themes as $t ) : ?>
						<option value="<?php echo (int) $t->ID; ?>" <?php selected( $theme, $t->ID ); ?>><?php echo esc_html( get_the_title( $t ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="stm_period" onchange="this.form.submit()">
					<?php foreach ( $range as $k => $r ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $period, $k ); ?>><?php echo esc_html( $r[2] ); ?></option>
					<?php endforeach; ?>
				</select>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . STM_Helpers::CPT_THEME ) ); ?>">+ Eveniment</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . STM_Helpers::CPT_BOOKING ) ); ?>">+ Rezervare manuală</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . STM_Coupons::CPT ) ); ?>">+ Cupon</a>
			</form>

			<?php if ( ! $themes ) : ?>
				<div class="stm-panel"><p>Niciun eveniment încă. <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . STM_Helpers::CPT_THEME ) ); ?>">Adaugă primul eveniment</a>, pune zilele în calendar și pachetele, apoi shortcode-ul în pagină.</p></div>
				</div>
				<?php
				return;
			endif;
			?>

			<?php
			// „Schimbă data” din lista de rezervări: rezervarea aleasă, cu formularul deschis.
			$move = isset( $_GET['stm_move'] ) ? STM_Bookings::get( absint( $_GET['stm_move'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $move && ! empty( $move['start'] ) && 'cancelled' !== $move['status'] && 'publish' === get_post_status( $move['id'] ) ) :
				?>
				<div class="stm-panel">
					<h2>Schimbă data rezervării</h2>
					<table class="widefat striped stm-dash-table">
						<thead><tr><th>Când</th><th>Client</th><th>Pachet</th><th>Rezervat la</th><th>Status</th></tr></thead>
						<tbody><?php self::row( $move, false, true ); ?></tbody>
					</table>
				</div>
			<?php endif; ?>

			<?php self::alerts(); ?>

			<?php if ( $new ) : ?>
				<div class="stm-panel stm-new">
					<h2><?php echo 1 === count( $new ) ? '1 rezervare nouă' : count( $new ) . ' rezervări noi'; ?></h2>
					<ul>
					<?php foreach ( $new as $nb ) : ?>
						<li><strong><?php echo esc_html( wp_date( 'D j M', strtotime( substr( $nb['start'], 0, 10 ) . ' 12:00' ) ) . ' ' . substr( $nb['start'], 11, 5 ) ); ?></strong> · <a href="<?php echo esc_url( get_edit_post_link( $nb['id'] ) ); ?>"><?php echo esc_html( $nb['name'] ); ?></a> · <?php echo esc_html( $nb['package'] ); ?><?php echo $nb['theme'] ? ' · <span class="stm-muted">' . esc_html( get_the_title( $nb['theme'] ) ) . '</span>' : ''; ?></li>
					<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<div class="stm-kpis">
				<div class="stm-kpi stm-kpi--ok"><b><?php echo (int) ( count( $m['upcoming'] ) + count( $m['past'] ) ); ?></b><span>Rezervări</span>
					<div class="stm-kpi-rows">
						<div><em>Viitoare</em><strong><?php echo count( $m['upcoming'] ); ?></strong></div>
						<div><em>Trecute</em><strong><?php echo count( $m['past'] ); ?></strong></div>
					</div>
					<small>toate zilele, <?php echo (int) $m['people']; ?> persoane</small></div>
				<div class="stm-kpi stm-kpi--warn"><b><?php echo (int) $s['pending']; ?></b><span>În așteptare</span><small><?php echo $s['pending'] ? '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING . '&stm_status=pending&stm_when=all' ) ) . '">de confirmat</a>' : 'nimic de confirmat'; ?></small></div>
				<div class="stm-kpi"><b><?php echo (int) $s['free']; ?></b><span>Ore libere</span><small><?php echo (int) $s['slots']; ?> în total<?php echo $s['blocked'] ? ', ' . (int) $s['blocked'] . ' blocate' : ''; ?></small></div>
				<div class="stm-kpi"><b><?php echo (int) $occ; ?>%</b><span>Grad de ocupare</span><small><?php echo (int) ( $s['confirmed'] + $s['pending'] ); ?> din <?php echo (int) $s['slots']; ?> ore</small></div>
				<div class="stm-kpi"><b><?php echo esc_html( STM_Helpers::money( $m['revenue'] ) ); ?></b><span>Total încasări</span>
					<div class="stm-kpi-rows">
						<div><em>De încasat</em><strong><?php echo esc_html( STM_Helpers::money( $m['due'] ) ); ?></strong></div>
						<div><em>Încasat</em><strong><?php echo esc_html( STM_Helpers::money( $m['revenue'] - $m['due'] ) ); ?></strong></div>
					</div>
					<small>toate zilele, cu reduceri<?php echo $m['protocol'] ? ', fără ' . (int) $m['protocol'] . ' protocol' : ''; ?></small></div>
				<div class="stm-kpi"><b><?php echo count( $s['clients'] ); ?></b><span>Clienți</span><small><?php echo (int) $s['cancelled']; ?> anulări</small></div>
			</div>

			<div class="stm-dash-two">
				<div class="stm-dash-col">
				<div class="stm-panel">
					<h2>Ocuparea pe zile</h2>
					<?php if ( ! $s['days'] ) : ?>
						<p class="stm-dash-empty">Nicio zi în program pentru perioada aleasă.</p>
					<?php else : ?>
						<div class="stm-heat">
							<?php foreach ( $s['days'] as $k => $d ) : ?>
								<?php
								$pct   = $d['slots'] ? $d['booked'] / $d['slots'] : 1;
								$cls   = $d['off'] ? 'h0' : ( $pct >= 1 ? 'h4' : ( $pct >= .66 ? 'h3' : ( $pct >= .33 ? 'h2' : ( $pct > 0 ? 'h1' : 'h0' ) ) ) );
								$url   = add_query_arg( array( 'page' => 'stm-schedule', 'day' => $k ), $base );
								$title = get_the_title( $d['theme'] );
								?>
								<a class="<?php echo esc_attr( $cls ); ?>" href="<?php echo esc_url( $url ); ?>" title="<?php echo esc_attr( $title ); ?>">
									<span class="d"><?php echo esc_html( wp_date( 'D j M', strtotime( $d['date'] . ' 12:00' ) ) ); ?></span>
									<span class="n"><?php echo $d['off'] ? 'zi liberă' : ( $d['slots'] ? (int) $d['booked'] . ' / ' . (int) $d['slots'] : (int) $d['booked'] . ' rez., în afara programului' ); ?></span>
									<?php if ( ! $theme ) : ?><span class="t"><?php echo esc_html( $title ); ?></span><?php endif; ?>
								</a>
							<?php endforeach; ?>
						</div>
						<p class="description">Click pe o zi deschide „Programul zilei” (rezervări, ore libere, blocare ore).</p>
					<?php endif; ?>
				</div>
				<?php
				// Anulările stau sub calendar, închise; se deschid singure doar când sunt anulări noi de la clienți.
				self::cancelled_panel( $s['gone'], $unseen );
				?>
				</div>

				<div class="stm-panel">
					<h2>Următoarele rezervări</h2>
					<?php if ( ! $s['upcoming'] ) : ?>
						<p class="stm-dash-empty">Nicio rezervare viitoare în perioada aleasă.</p>
					<?php else : ?>
						<table class="widefat striped stm-dash-table">
							<thead><tr><th>Când</th><th>Client</th><th>Pachet</th><th>Rezervat la</th><th>Status</th></tr></thead>
							<tbody>
							<?php
							foreach ( array_slice( $s['upcoming'], 0, 30 ) as $b ) {
								self::row( $b, isset( $new[ $b['id'] ] ) );
							}
							?>
							</tbody>
						</table>
						<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_BOOKING ) ); ?>">Toate rezervările →</a></p>
					<?php endif; ?>
					<?php if ( $s['past'] ) : ?>
						<h2>Rezervări trecute</h2>
						<p class="description">Ședința nu s-a ținut? „Schimbă data” o mută pe altă zi (și în Google Calendar).</p>
						<table class="widefat striped stm-dash-table">
							<thead><tr><th>Când</th><th>Client</th><th>Pachet</th><th>Rezervat la</th><th>Status</th></tr></thead>
							<tbody>
							<?php
							foreach ( array_slice( $s['past'], 0, 30 ) as $b ) {
								self::row( $b );
							}
							?>
							</tbody>
						</table>
					<?php elseif ( 'past' !== $period ) : ?>
						<p><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'stm-dashboard', 'stm_period' => 'past', 'stm_theme' => $theme ? $theme : false ), $base ) ); ?>">Rezervări trecute (reprogramare) →</a></p>
					<?php endif; ?>
					<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_status=trash&post_type=' . STM_Helpers::CPT_BOOKING ) ); ?>">Coș: rezervări șterse (<?php echo (int) $trash; ?>) →</a></p>
				</div>
			</div>
		</div>
		<?php
	}
}
