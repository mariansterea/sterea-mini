<?php
/**
 * Plugin Name:       Sterea Mini-Ședințe
 * Description:       Rezervări pentru mini-ședințe foto, pe evenimente cu date fixe: calendar de disponibilitate, sloturi, pachete, cupoane, carduri cadou, dashboard, confirmări pe email, sincronizare cu Google Calendar, anulare de către client, reamintiri și programul zilei. Poate afișa și rezerva sloturile de pe alt site (ex. lipovenesc.ro → site-ul fotografului).
 * Version:           1.10.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Daniela & Marian Sterea
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://github.com/mariansterea/sterea-mini
 * Text Domain:       sterea-mini
 */

defined( 'ABSPATH' ) || exit;

define( 'STM_VERSION', '1.10.0' );
define( 'STM_FILE', __FILE__ );
define( 'STM_DIR', plugin_dir_path( __FILE__ ) );
define( 'STM_URL', plugin_dir_url( __FILE__ ) );

require_once STM_DIR . 'includes/class-stm-helpers.php';
require_once STM_DIR . 'includes/class-stm-themes.php';
require_once STM_DIR . 'includes/class-stm-bookings.php';
require_once STM_DIR . 'includes/class-stm-emails.php';
require_once STM_DIR . 'includes/class-stm-rest.php';
require_once STM_DIR . 'includes/class-stm-frontend.php';
require_once STM_DIR . 'includes/class-stm-settings.php';
require_once STM_DIR . 'includes/class-stm-schedule.php';
require_once STM_DIR . 'includes/class-stm-updater.php';
require_once STM_DIR . 'includes/class-stm-coupons.php';
require_once STM_DIR . 'includes/class-stm-dashboard.php';
require_once STM_DIR . 'includes/class-stm-gcal.php';
require_once STM_DIR . 'includes/class-stm-giftcard-image.php';
require_once STM_DIR . 'includes/class-stm-giftcards.php';
require_once STM_DIR . 'includes/class-stm-waitlist.php';
require_once STM_DIR . 'includes/class-stm-privacy.php';

register_activation_hook( __FILE__, array( 'STM_Bookings', 'install' ) );
register_deactivation_hook( __FILE__, array( 'STM_Emails', 'unschedule' ) );
register_deactivation_hook( __FILE__, array( 'STM_Giftcards', 'unschedule' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( STM_Waitlist::CRON );
	}
);

add_action(
	'plugins_loaded',
	function () {
		STM_Helpers::init();
		STM_Themes::init();
		STM_Bookings::init();
		STM_Emails::init();
		STM_Rest::init();
		STM_Frontend::init();
		STM_Settings::init();
		STM_Schedule::init();
		STM_Updater::init();
		STM_Coupons::init();
		STM_Dashboard::init();
		STM_GCal::init();
		STM_Giftcards::init();
		STM_Waitlist::init();
		STM_Privacy::init();

		// La prima rulare a unei versiuni noi: culoarea implicită veche (verde) devine auriul site-ului.
		if ( get_option( 'stm_version' ) !== STM_VERSION ) {
			$settings = get_option( STM_Helpers::OPTION, array() );
			if ( is_array( $settings ) && isset( $settings['accent'] ) && '#2f5d50' === strtolower( $settings['accent'] ) ) {
				$settings['accent'] = '#be9656';
				update_option( STM_Helpers::OPTION, $settings );
			}
			update_option( 'stm_version', STM_VERSION, false );
			// Soldurile cardurilor cadou recalculate din rezervări; cheia Google criptată.
			add_action( 'init', 'stm_upgrade_data', 99 );
			// CSS/JS noi: golește cache-ul de pagini și fișierele minificate (WP Rocket, LiteSpeed),
			// altfel formularul poate rămâne cu stilurile vechi până la golirea manuală.
			// Abia după ce s-au încărcat toate modulele (wp_loaded): WP Rocket are nevoie de ele.
			add_action( 'wp_loaded', 'stm_purge_caches', 99 );
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . STM_Helpers::CPT_THEME . '&page=stm-settings' ) ) . '">Setări</a>' );
		return $links;
	}
);

/**
 * Pluginul nu se actualizează niciodată automat: fiecare versiune nouă se instalează doar
 * când apeși tu „Actualizează” (un cont GitHub compromis nu ar putea împinge cod singur).
 */
add_filter(
	'auto_update_plugin',
	function ( $update, $item ) {
		if ( isset( $item->plugin ) && plugin_basename( STM_FILE ) === $item->plugin ) {
			return false;
		}
		return $update;
	},
	99,
	2
);

/**
 * Corecturi de date la prima rulare a unei versiuni noi.
 */
function stm_upgrade_data() {
	try {
		STM_Giftcards::resync_all();
		$settings = get_option( STM_Helpers::OPTION, array() );
		if ( is_array( $settings ) && ! empty( $settings['gcal_json'] ) && ! STM_Helpers::is_encrypted( $settings['gcal_json'] ) ) {
			$enc = STM_Helpers::encrypt( $settings['gcal_json'] );
			if ( STM_Helpers::is_encrypted( $enc ) && STM_Helpers::decrypt( $enc ) === $settings['gcal_json'] ) {
				$settings['gcal_json'] = $enc;
				update_option( STM_Helpers::OPTION, $settings );
			}
		}
	} catch ( Throwable $e ) {
		unset( $e );
	}
}

/**
 * Golește cache-ul de pagini și fișierele CSS/JS minificate după o versiune nouă a pluginului.
 * Orice eroare a unui plugin de cache e ignorată: nu trebuie să blocheze site-ul.
 */
function stm_purge_caches() {
	try {
		if ( function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- hook LiteSpeed Cache.
	} catch ( Throwable $e ) {
		unset( $e );
	}
}
