<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Database;

/**
 * Custom tables. Versioned so upgrades re-run dbDelta safely.
 */
final class Schema {

	private const VERSION      = '1';
	private const VERSION_KEY  = 'adsefid_db_version';
	private const ERROR_OPTION = 'adsefid_db_error';

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'adsefid_' . $name;
	}

	public static function maybeUpgrade(): void {
		if ( self::VERSION !== get_option( self::VERSION_KEY ) ) {
			self::install();
		}
		if ( get_option( self::ERROR_OPTION ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html__( 'Adsefid couldn’t create its database tables. Check database permissions and reload the page.', 'adsefid' )
					);
				}
			);
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$messages = self::table( 'messages' );
		$inbox    = self::table( 'inbox' );
		$otp      = self::table( 'otp' );

		dbDelta(
			"CREATE TABLE {$messages} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				uuid char(36) NOT NULL,
				channel varchar(10) NOT NULL,
				module varchar(20) NOT NULL DEFAULT '',
				context_type varchar(30) NOT NULL DEFAULT '',
				context_id bigint(20) unsigned NOT NULL DEFAULT 0,
				recipient varchar(20) NOT NULL,
				payload longtext NOT NULL,
				preview text NOT NULL,
				remote_id varchar(64) DEFAULT NULL,
				status_code smallint(5) unsigned NOT NULL DEFAULT 0,
				status_group varchar(10) NOT NULL DEFAULT 'queued',
				error_code smallint(5) unsigned NOT NULL DEFAULT 0,
				cost decimal(12,4) NOT NULL DEFAULT 0,
				attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
				fallback_of bigint(20) unsigned DEFAULT NULL,
				created_at datetime NOT NULL,
				sent_at datetime DEFAULT NULL,
				final_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY uuid (uuid),
				UNIQUE KEY fallback_of (fallback_of),
				KEY created_at (created_at),
				KEY status_group (status_group,created_at),
				KEY context (context_type,context_id),
				KEY remote_id (remote_id)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$inbox} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fingerprint char(64) NOT NULL,
				sender varchar(30) NOT NULL,
				line varchar(30) NOT NULL,
				body text NOT NULL,
				received_at datetime NOT NULL,
				read_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY fingerprint (fingerprint),
				KEY received_at (received_at)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$otp} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token char(32) NOT NULL,
				phone varchar(20) NOT NULL,
				purpose varchar(20) NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				code_hash char(64) NOT NULL,
				attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
				ip_hash char(64) NOT NULL,
				expires_at datetime NOT NULL,
				consumed_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY phone (phone,created_at),
				KEY ip_hash (ip_hash,created_at)
			) {$charset};"
		);

		$allOk = self::tableExists( $messages ) && self::tableExists( $inbox ) && self::tableExists( $otp );
		if ( $allOk ) {
			update_option( self::VERSION_KEY, self::VERSION );
			delete_option( self::ERROR_OPTION );
		} else {
			update_option( self::ERROR_OPTION, '1', false );
		}
	}

	private static function tableExists( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function drop(): void {
		global $wpdb;
		foreach ( array( 'messages', 'inbox', 'otp' ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		delete_option( self::VERSION_KEY );
		delete_option( self::ERROR_OPTION );
	}
}
