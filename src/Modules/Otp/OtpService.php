<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Database\Schema;
use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\MessageConfig;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Messaging\Origin;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;

/**
 * Issues and checks one-time codes. Codes are stored hashed, expire, allow
 * limited attempts and are rate limited per phone and per IP.
 */
final class OtpService {

	public const TTL             = 120;
	public const COOLDOWN        = 60;
	private const MAX_ATTEMPTS   = 5;
	private const PHONE_PER_HOUR = 5;
	private const IP_PER_HOUR    = 20;

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
		private readonly MessageRepository $messages,
	) {}

	/** Returns the client IP, filterable for reverse-proxy setups. */
	public static function clientIp(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) apply_filters( 'adsefid_client_ip', $ip );
	}

	/**
	 * @return string|OtpError Challenge token on success.
	 */
	public function issue( string $rawPhone, string $purpose, string $ip, int $userId = 0, bool $send = true ): string|OtpError {
		global $wpdb;
		$phone = Phone::normalize( $rawPhone );
		if ( null === $phone ) {
			return OtpError::InvalidPhone;
		}
		$config = MessageConfig::fromArray( (array) $this->settings->all()['otp']['config'] );
		if ( ! $config->enabled || '' === $config->sender ) {
			return OtpError::NotConfigured;
		}

		$table  = Schema::table( 'otp' );
		$ipHash = hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
		$hour   = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );

		$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created_at) FROM %i WHERE phone = %s', $table, $phone ) ); // phpcs:ignore WordPress.DB
		if ( $last && strtotime( $last . ' UTC' ) > time() - self::COOLDOWN ) {
			return OtpError::Cooldown;
		}
		$byPhone = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE phone = %s AND created_at > %s', $table, $phone, $hour ) ); // phpcs:ignore WordPress.DB
		$byIp    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_at > %s', $table, $ipHash, $hour ) ); // phpcs:ignore WordPress.DB
		if ( $byPhone >= self::PHONE_PER_HOUR || $byIp >= self::IP_PER_HOUR ) {
			return OtpError::RateLimited;
		}

		$code   = str_pad( (string) random_int( 0, 999_999 ), 6, '0', STR_PAD_LEFT );
		$token  = bin2hex( random_bytes( 16 ) );
		$now    = current_time( 'mysql', true );
		$insert = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'token'       => $token,
				'phone'       => $phone,
				'purpose'     => $purpose,
				'user_id'     => $userId,
				'code_hash'   => self::hash( $code, $phone ),
				'ip_hash'     => $ipHash,
				'expires_at'  => gmdate( 'Y-m-d H:i:s', time() + self::TTL ),
				'consumed_at' => $send ? null : $now,
				'created_at'  => $now,
			)
		);
		if ( false === $insert ) {
			return OtpError::SendFailed;
		}

		if ( ! $send ) {
			return $token;
		}

		if ( defined( 'ADSEFID_FAKE_GATEWAY' ) && true === ADSEFID_FAKE_GATEWAY ) {
			do_action( 'adsefid_otp_issued', $phone, $code, $purpose );
		}

		$message = $config->build(
			$phone,
			array(
				'code'      => $code,
				'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			$this->settings->defaultSmsSender()
		);
		$logId   = $this->dispatcher->dispatch( $message, new Origin( 'otp', $purpose, 0, true ) );
		if ( 0 === $logId ) {
			$wpdb->update( $table, array( 'consumed_at' => $now ), array( 'token' => $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return OtpError::SendFailed;
		}
		$row = $this->messages->find( $logId );

		if ( null !== $row && 'failed' === $row->status_group && null === $this->fallbackSucceeded( $logId ) ) {
			// Retain the row for hourly rate limiting, but mark it consumed so it cannot verify.
			$wpdb->update( $table, array( 'consumed_at' => $now ), array( 'token' => $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return OtpError::SendFailed;
		}
		return $token;
	}

	/**
	 * @return string|OtpError The verified canonical phone number on success.
	 */
	public function verify( #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $code, string $purpose, int $userId = 0 ): string|OtpError {
		global $wpdb;
		if ( '' === $token ) {
			return OtpError::WrongCode;
		}
		$table = Schema::table( 'otp' );
		$now   = current_time( 'mysql', true );

		// Atomically consume an attempt slot before checking the hash so concurrent requests cannot exceed MAX_ATTEMPTS.
		$claimed = $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'UPDATE %i SET attempts = attempts + 1 WHERE token = %s AND purpose = %s AND user_id = %d AND consumed_at IS NULL AND expires_at >= %s AND attempts < %d',
				$table,
				$token,
				$purpose,
				$userId,
				$now,
				self::MAX_ATTEMPTS
			)
		);
		if ( 1 !== $claimed ) {
			return OtpError::WrongCode;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, phone, code_hash FROM %i WHERE token = %s AND purpose = %s AND user_id = %d AND consumed_at IS NULL', $table, $token, $purpose, $userId ) ); // phpcs:ignore WordPress.DB
		if ( null === $row ) {
			return OtpError::WrongCode;
		}

		$normalizedCode = Phone::toAsciiDigits( trim( $code ) );
		if ( ! hash_equals( $row->code_hash, self::hash( $normalizedCode, $row->phone ) ) ) {
			return OtpError::WrongCode;
		}

		$consumed = $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'UPDATE %i SET consumed_at = %s WHERE id = %d AND consumed_at IS NULL',
				$table,
				$now,
				(int) $row->id
			)
		);
		return 1 === $consumed ? $row->phone : OtpError::WrongCode;
	}

	public function activeToken( string $phone, string $purpose, int $userId = 0 ): ?string {
		global $wpdb;
		$table = Schema::table( 'otp' );
		$now   = current_time( 'mysql', true );
		$token = $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'SELECT token FROM %i WHERE phone = %s AND purpose = %s AND user_id = %d AND consumed_at IS NULL AND expires_at >= %s AND attempts < %d ORDER BY id DESC LIMIT 1',
				$table,
				$phone,
				$purpose,
				$userId,
				$now,
				self::MAX_ATTEMPTS
			)
		);
		return is_string( $token ) && '' !== $token ? $token : null;
	}

	public function isTokenActive( #[\SensitiveParameter] string $token ): bool {
		global $wpdb;
		if ( '' === $token ) {
			return false;
		}
		$table = Schema::table( 'otp' );
		$now   = current_time( 'mysql', true );
		return null !== $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'SELECT id FROM %i WHERE token = %s AND consumed_at IS NULL AND expires_at >= %s AND attempts < %d LIMIT 1',
				$table,
				$token,
				$now,
				self::MAX_ATTEMPTS
			)
		);
	}

	public static function purgeExpired(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at < %s', Schema::table( 'otp' ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	private function fallbackSucceeded( int $logId ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM %i WHERE fallback_of = %d AND status_group <> 'failed'", Schema::table( 'messages' ), $logId ) ); // phpcs:ignore WordPress.DB
		return $row ?: null;
	}

	private static function hash( #[\SensitiveParameter] string $code, string $phone ): string {
		return hash_hmac( 'sha256', $code . '|' . $phone, wp_salt( 'auth' ) );
	}
}
