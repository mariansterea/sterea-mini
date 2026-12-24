<?php
/**
 * La dezinstalare: se opresc mereu sarcinile programate și cache-urile. Datele (rezervări,
 * evenimente, carduri cadou, cupoane, setări, tabela de ore) se șterg DOAR dacă în Setări e bifat
 * „La ștergerea pluginului, șterge și toate datele”. Implicit rămân, ca la reinstalare să revină.
 *
 * @package Sterea_Mini
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

wp_clear_scheduled_hook( 'stm_send_reminders' );
wp_clear_scheduled_hook( 'stm_gift_deliveries' );
wp_clear_scheduled_hook( 'stm_wait_notify' );
delete_transient( 'stm_gcal_token' );
delete_site_transient( 'stm_github_release' );
delete_site_option( 'stm_github_last' );

$stm_settings = get_option( 'stm_settings', array() );
if ( ! is_array( $stm_settings ) || empty( $stm_settings['delete_on_uninstall'] ) ) {
	return;
}

delete_option( 'stm_settings' );
delete_option( 'stm_db_version' );
delete_option( 'stm_version' );
delete_option( 'stm_gcal_status' );
delete_option( 'stm_gcal_gone' );
delete_option( 'stm_mail_log' );
delete_option( 'stm_blocked_ips' );

foreach ( array( 'stm_theme', 'stm_booking', 'stm_coupon', 'stm_giftcard', 'stm_wait' ) as $stm_type ) {
	$stm_ids = get_posts(
		array(
			'post_type'   => $stm_type,
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' ),
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	foreach ( $stm_ids as $stm_id ) {
		wp_delete_post( $stm_id, true );
	}
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}stm_locks" );
