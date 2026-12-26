<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Settings;

use Adsefid\WP\Core\Messaging\MessageConfig;
use Adsefid\WP\Vendor\Adsefid\Sdk\ClientConfig;

/**
 * Typed access to the plugin's single option. All writes pass through sanitize().
 */
final class Settings {

	public const OPTION = 'adsefid_settings';

	public const MODULES = array( 'woocommerce', 'otp', 'forms' );

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'api_key'                   => '',
			'webhook_secret'            => '',
			'api_base_url'              => '',
			'delivery_mode'             => 'polling',
			'default_sms_sender'        => '',
			'default_messenger_profile' => '',
			'retention_days'            => 90,
			'delete_on_uninstall'       => false,
			'modules'                   => array(
				'woocommerce' => true,
				'otp'         => false,
				'forms'       => true,
			),
			'woocommerce'               => array(
				'admin_phones' => '',
				'customer'     => array(),
				'admin'        => array(),
			),
			'otp'                       => array(
				'config'     => ( new MessageConfig() )->toArray(),
				'login'      => true,
				'register'   => false,
				'two_factor' => false,
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_replace_recursive( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @param array<string, mixed> $patch
	 * @return array<string, mixed> The saved settings.
	 */
	public function update( array $patch ): array {
		$current   = $this->all();
		$sanitized = self::sanitize( $patch );

		// Replace leaf MessageConfig arrays wholesale so removed param_map keys do not stick around.
		$merged = array_replace_recursive( $current, $sanitized );
		if ( isset( $sanitized['otp']['config'] ) ) {
			$merged['otp']['config'] = $sanitized['otp']['config'];
		}
		foreach ( array( 'customer', 'admin' ) as $audience ) {
			if ( isset( $sanitized['woocommerce'][ $audience ] ) && is_array( $sanitized['woocommerce'][ $audience ] ) ) {
				foreach ( $sanitized['woocommerce'][ $audience ] as $status => $config ) {
					$merged['woocommerce'][ $audience ][ $status ] = $config;
				}
			}
		}

		update_option( self::OPTION, $merged, false );
		return $merged;
	}

	public function apiKey(): string {
		return (string) $this->all()['api_key'];
	}

	public function webhookSecret(): string {
		return (string) $this->all()['webhook_secret'];
	}

	public static function defaultApiBaseUrl(): string {
		return ClientConfig::DEFAULT_BASE_URL;
	}

	/** True when wp-config.php pins the URL, which then wins over the saved setting. */
	public static function isApiBaseUrlLocked(): bool {
		return defined( 'ADSEFID_API_BASE_URL' );
	}

	/**
	 * Validates an API base URL. Returns '' for empty or default URL, the normalized URL when valid, or null when invalid.
	 */
	public static function validateApiBaseUrl( string $raw ): ?string {
		$trimmed = untrailingslashit( trim( $raw ) );
		if ( '' === $trimmed ) {
			return '';
		}
		if ( str_contains( $trimmed, '?' ) || str_contains( $trimmed, '#' ) ) {
			return null;
		}
		$parts = wp_parse_url( $trimmed );
		if ( ! is_array( $parts ) ) {
			return null;
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = (string) ( $parts['host'] ?? '' );
		if ( 'https' !== $scheme || '' === $host ) {
			return null;
		}
		$url = untrailingslashit( esc_url_raw( $trimmed, array( 'https' ) ) );
		if ( '' === $url ) {
			return null;
		}
		return self::defaultApiBaseUrl() === $url ? '' : $url;
	}

	/** Effective API base URL: wp-config constant, then the saved setting, then the SDK default. */
	public function apiBaseUrl(): string {
		if ( self::isApiBaseUrlLocked() ) {
			return untrailingslashit( (string) constant( 'ADSEFID_API_BASE_URL' ) );
		}
		$saved = (string) $this->all()['api_base_url'];
		return '' === $saved ? self::defaultApiBaseUrl() : $saved;
	}

	public function usesWebhook(): bool {
		return 'webhook' === $this->all()['delivery_mode'] && '' !== $this->webhookSecret();
	}

	public function isModuleEnabled( string $module ): bool {
		return ! empty( $this->all()['modules'][ $module ] );
	}

	public function defaultSmsSender(): string {
		return (string) $this->all()['default_sms_sender'];
	}

	/**
	 * Settings safe to send to the browser: secrets are replaced with a "is set" flag.
	 *
	 * @return array<string, mixed>
	 */
	public function forClient(): array {
		$all                       = $this->all();
		$all['has_api_key']        = '' !== $all['api_key'];
		$all['has_webhook_secret'] = '' !== $all['webhook_secret'];
		unset( $all['api_key'], $all['webhook_secret'] );
		return $all;
	}

	/**
	 * Keeps only known keys, coerces types. Empty secrets in a patch mean "unchanged".
	 *
	 * @param array<string, mixed> $in
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $in ): array {
		$out = array();

		foreach ( array( 'api_key', 'webhook_secret' ) as $secret ) {
			if ( ! empty( $in[ 'clear_' . $secret ] ) ) {
				$out[ $secret ] = '';
			} elseif ( isset( $in[ $secret ] ) && '' !== trim( (string) $in[ $secret ] ) ) {
				$out[ $secret ] = trim( sanitize_text_field( (string) $in[ $secret ] ) );
			}
		}
		if ( isset( $in['api_base_url'] ) ) {
			$validated = self::validateApiBaseUrl( (string) $in['api_base_url'] );
			if ( null !== $validated ) {
				$out['api_base_url'] = $validated;
			}
		}
		foreach ( array( 'default_sms_sender', 'default_messenger_profile' ) as $text ) {
			if ( isset( $in[ $text ] ) ) {
				$out[ $text ] = sanitize_text_field( (string) $in[ $text ] );
			}
		}
		if ( isset( $in['delivery_mode'] ) ) {
			$out['delivery_mode'] = 'webhook' === $in['delivery_mode'] ? 'webhook' : 'polling';
		}
		if ( isset( $in['retention_days'] ) ) {
			$out['retention_days'] = max( 7, min( 730, (int) $in['retention_days'] ) );
		}
		if ( isset( $in['delete_on_uninstall'] ) ) {
			$out['delete_on_uninstall'] = (bool) $in['delete_on_uninstall'];
		}
		if ( isset( $in['modules'] ) && is_array( $in['modules'] ) ) {
			foreach ( self::MODULES as $module ) {
				if ( isset( $in['modules'][ $module ] ) ) {
					$out['modules'][ $module ] = (bool) $in['modules'][ $module ];
				}
			}
		}
		if ( isset( $in['woocommerce'] ) && is_array( $in['woocommerce'] ) ) {
			$wc = $in['woocommerce'];
			if ( isset( $wc['admin_phones'] ) ) {
				$out['woocommerce']['admin_phones'] = sanitize_text_field( (string) $wc['admin_phones'] );
			}
			foreach ( array( 'customer', 'admin' ) as $audience ) {
				foreach ( is_array( $wc[ $audience ] ?? null ) ? $wc[ $audience ] : array() as $status => $config ) {
					$out['woocommerce'][ $audience ][ sanitize_key( (string) $status ) ] = MessageConfig::fromArray( (array) $config )->toArray();
				}
			}
		}
		if ( isset( $in['otp'] ) && is_array( $in['otp'] ) ) {
			if ( isset( $in['otp']['config'] ) ) {
				$out['otp']['config'] = MessageConfig::fromArray( (array) $in['otp']['config'] )->toArray();
			}
			foreach ( array( 'login', 'register', 'two_factor' ) as $flag ) {
				if ( isset( $in['otp'][ $flag ] ) ) {
					$out['otp'][ $flag ] = (bool) $in['otp'][ $flag ];
				}
			}
		}

		return $out;
	}
}
