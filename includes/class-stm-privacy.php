<?php
/**
 * Cereri GDPR prin uneltele WordPress (Unelte → Exportă / Șterge datele personale), după email.
 *
 * Ștergerea anonimizează rezervările trecute sau anulate (rămân data, pachetul și suma, pentru
 * statistici). Rezervările viitoare și cardurile cadou încă valabile rămân, cu explicație.
 *
 * @package Sterea_Mini
 */

defined( 'ABSPATH' ) || exit;

class STM_Privacy {

	const PER_PAGE = 50;
	const ANON     = 'Client șters';

	public static function init() {
		add_filter(
			'wp_privacy_personal_data_exporters',
			function ( $list ) {
				$list['sterea-mini'] = array(
					'exporter_friendly_name' => 'Mini-ședințe',
					'callback'               => array( __CLASS__, 'export' ),
				);
				return $list;
			}
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			function ( $list ) {
				$list['sterea-mini'] = array(
					'eraser_friendly_name' => 'Mini-ședințe',
					'callback'             => array( __CLASS__, 'erase' ),
				);
				return $list;
			}
		);
	}

	/** Toate rezervările cu acest email, inclusiv cele din coș. */
	private static function bookings( $email ) {
		return get_posts(
			array(
				'post_type'   => STM_Helpers::CPT_BOOKING,
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'meta_key'    => '_stm_email', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $email, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/** Cardurile cadou în care apare emailul, ca al cumpărătorului sau al destinatarului. */
	private static function cards( $email ) {
		$ids = get_posts(
			array(
				'post_type'   => STM_Giftcards::CPT,
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => STM_Giftcards::META,
						'value'   => $email,
						'compare' => 'LIKE',
					),
				),
			)
		);
		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $email ) {
					$m = STM_Giftcards::meta( $id );
					return self::same( $m['buyer_email'], $email ) || self::same( $m['recipient_email'], $email );
				}
			)
		);
	}

	private static function same( $a, $b ) {
		return '' !== (string) $a && strtolower( (string) $a ) === strtolower( (string) $b );
	}

	private static function rows( $pairs ) {
		$out = array();
		foreach ( $pairs as $name => $value ) {
			if ( '' !== trim( (string) $value ) ) {
				$out[] = array(
					'name'  => $name,
					'value' => (string) $value,
				);
			}
		}
		return $out;
	}

	public static function export( $email, $page = 1 ) {
		$email = trim( (string) $email );
		$items = array();
		foreach ( self::bookings( $email ) as $id ) {
			$b       = STM_Bookings::get( $id );
			$items[] = array(
				'group_id'    => 'stm-bookings',
				'group_label' => 'Rezervări mini-ședințe',
				'item_id'     => 'stm-booking-' . $id,
				'data'        => self::rows(
					array(
						'Eveniment'  => get_the_title( $b['theme'] ),
						'Data și ora' => $b['start'],
						'Pachet'     => $b['package'],
						'Stare'      => isset( STM_Helpers::STATUS_LABELS[ $b['status'] ] ) ? STM_Helpers::STATUS_LABELS[ $b['status'] ] : $b['status'],
						'Nume'       => $b['name'],
						'Telefon'    => $b['phone'],
						'Email'      => $b['email'],
						'Persoane'   => $b['people'],
						'Observații' => $b['notes'],
						'Cod folosit' => $b['coupon'],
						'Adresă IP'  => $b['ip'],
					)
				),
			);
		}
		foreach ( self::cards( $email ) as $id ) {
			$m     = STM_Giftcards::meta( $id );
			$buyer = self::same( $m['buyer_email'], $email );
			// Destinatarul nu primește telefonul și emailul cumpărătorului, nici invers.
			$items[] = array(
				'group_id'    => 'stm-gifts',
				'group_label' => 'Carduri cadou',
				'item_id'     => 'stm-gift-' . $id,
				'data'        => self::rows(
					$buyer ? array(
						'Cod'        => STM_Giftcards::code( $id ),
						'Cumpărător' => $m['buyer_name'],
						'Telefon'    => $m['buyer_phone'],
						'Email'      => $m['buyer_email'],
						'Pentru'     => $m['to'],
						'Din partea' => $m['from'],
						'Mesaj'      => $m['message'],
					) : array(
						'Pentru'     => $m['to'],
						'Din partea' => $m['from'],
						'Mesaj'      => $m['message'],
						'Email'      => $m['recipient_email'],
					)
				),
			);
		}
		foreach ( STM_Waitlist::ids( 0, array(), strtolower( $email ) ) as $id ) {
			$items[] = array(
				'group_id'    => 'stm-wait',
				'group_label' => 'Listă de așteptare',
				'item_id'     => 'stm-wait-' . $id,
				'data'        => self::rows(
					array(
						'Eveniment' => get_the_title( (int) get_post_meta( $id, '_stm_theme', true ) ),
						'Nume'      => get_the_title( $id ),
						'Email'     => get_post_meta( $id, '_stm_email', true ),
					)
				),
			);
		}
		$page = max( 1, (int) $page );
		return array(
			'data' => array_slice( $items, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ),
			'done' => count( $items ) <= $page * self::PER_PAGE,
		);
	}

	public static function erase( $email, $page = 1 ) {
		unset( $page ); // Totul dintr-o dată: un client are câteva rezervări, nu mii.
		$email    = trim( (string) $email );
		$removed  = false;
		$retained = false;
		$messages = array();
		$names    = array();
		$now      = STM_Helpers::now()->format( 'Y-m-d H:i' );

		foreach ( self::bookings( $email ) as $id ) {
			$b = STM_Bookings::get( $id );
			if ( 'cancelled' !== $b['status'] && 'trash' !== get_post_status( $id ) && $b['start'] >= $now ) {
				$retained   = true;
				$messages[] = 'Rezervarea din ' . $b['start'] . ' nu a avut loc încă, așa că a fost păstrată. Anuleaz-o, apoi repetă ștergerea.';
				continue;
			}
			STM_GCal::remove( $id );
			foreach ( array( 'phone', 'email', 'notes', 'ip', 'ip_via', 'req' ) as $k ) {
				update_post_meta( $id, '_stm_' . $k, '' );
			}
			update_post_meta( $id, '_stm_name', self::ANON );
			update_post_meta( $id, '_stm_token', wp_generate_password( 32, false, false ) );
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => self::ANON . ' – ' . $b['start'],
					'post_name'  => 'rezervare-' . $id, // Adresa internă era făcută din nume.
				)
			);
			delete_post_meta( $id, '_wp_old_slug' );
			delete_post_meta( $id, '_stm_req_hash' );
			$names[] = $b['name'];
			$removed = true;
		}

		foreach ( self::cards( $email ) as $id ) {
			$m = STM_Giftcards::meta( $id );
			if ( in_array( $m['status'], array( 'pending', 'paid' ), true ) ) {
				$retained   = true;
				$messages[] = 'Cardul cadou ' . STM_Giftcards::code( $id ) . ' este încă valabil sau neplătit, așa că a fost păstrat.';
				continue;
			}
			if ( self::same( $m['recipient_email'], $email ) ) {
				$m['recipient_email'] = '';
				$m['to']              = self::ANON;
				$m['message']         = '';
			}
			if ( self::same( $m['buyer_email'], $email ) ) {
				$names[]          = $m['buyer_name'];
				$m['buyer_email'] = '';
				$m['buyer_phone'] = '';
				$m['buyer_name']  = self::ANON;
				$m['from']        = self::ANON;
				$m['message']     = '';
			}
			update_post_meta( $id, STM_Giftcards::META, $m );
			foreach ( array( 'jpg', 'pdf' ) as $ext ) {
				$file = STM_Giftcards::file( $id, $ext );
				if ( $file && is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
			$removed = true;
		}

		foreach ( STM_Waitlist::ids( 0, array(), strtolower( $email ) ) as $id ) {
			wp_delete_post( $id, true );
			$removed = true;
		}

		foreach ( get_posts( array( 'post_type' => STM_Coupons::CPT, 'post_status' => 'any', 'numberposts' => -1 ) ) as $coupon ) {
			$m = get_post_meta( $coupon->ID, '_stm_coupon', true );
			if ( ! empty( $m['emails'] ) && in_array( strtolower( $email ), array_map( 'strtolower', (array) $m['emails'] ), true ) ) {
				// Nu îl scoatem singuri: fără nicio adresă, cuponul ar deveni valabil pentru oricine.
				$retained   = true;
				$messages[] = 'Adresa apare la cuponul ' . $coupon->post_title . ' („doar pentru anumiți clienți”). Scoate-o de acolo sau șterge cuponul.';
			}
		}

		$log  = STM_Helpers::mail_log();
		$keep = array_values(
			array_filter(
				$log,
				function ( $row ) use ( $email, $names ) {
					// Numele clientului apare în subiectul emailurilor primite de fotograf.
					foreach ( $names as $name ) {
						if ( '' !== trim( (string) $name ) && false !== mb_stripos( isset( $row['subject'] ) ? (string) $row['subject'] : '', trim( $name ) ) ) {
							return false;
						}
					}
					return ! self::same( isset( $row['to'] ) ? $row['to'] : '', $email );
				}
			)
		);
		if ( count( $keep ) !== count( $log ) ) {
			update_option( STM_Helpers::MAIL_LOG, $keep, false );
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => array_values( array_unique( $messages ) ),
			'done'           => true,
		);
	}
}
