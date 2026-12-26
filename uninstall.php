<?php
/**
 * Removes plugin data when the user opted in to "Delete data on uninstall".
 *
 * @package Adsefid
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$adsefid_cleanup_site = static function (): bool {
	$settings = get_option( 'adsefid_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return false;
	}

	global $wpdb;
	foreach ( array( 'messages', 'inbox', 'otp' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'adsefid_' . $table ) ); // phpcs:ignore WordPress.DB
	}
	foreach ( array( 'adsefid_settings', 'adsefid_db_version', 'adsefid_db_error', 'adsefid_webhook_last_received', 'adsefid_poll_last_run' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'adsefid_account' );
	delete_transient( 'adsefid_poll_cursor' );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_adsefid_wh_%' OR option_name LIKE '_transient_timeout_adsefid_wh_%' OR option_name LIKE '_transient_adsefid_2fa_%' OR option_name LIKE '_transient_timeout_adsefid_2fa_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_adsefid'" ); // phpcs:ignore WordPress.DB
	wp_clear_scheduled_hook( 'adsefid_cleanup' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'adsefid_poll', array(), 'adsefid' );
		as_unschedule_all_actions( 'adsefid_send_message', null, 'adsefid' );
		as_unschedule_all_actions( 'adsefid_send_bulk_chunk', null, 'adsefid' );
	}
	return true;
};

global $wpdb;
if ( is_multisite() ) {
	$adsefid_all_opted_in = true;
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $adsefid_blog_id ) {
		switch_to_blog( (int) $adsefid_blog_id );
		if ( ! $adsefid_cleanup_site() ) {
			$adsefid_all_opted_in = false;
		}
		restore_current_blog();
	}
	// Shared usermeta is removed only when every site in the network opted in to deletion.
	if ( $adsefid_all_opted_in ) {
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('adsefid_mobile','adsefid_mobile_verified_at','adsefid_2fa_token')" ); // phpcs:ignore WordPress.DB
	}
} elseif ( $adsefid_cleanup_site() ) {
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('adsefid_mobile','adsefid_mobile_verified_at','adsefid_2fa_token')" ); // phpcs:ignore WordPress.DB
}
