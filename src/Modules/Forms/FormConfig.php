<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms;

use Adsefid\WP\Core\Messaging\MessageConfig;

/**
 * Per-form settings: one notification to the site admin and one to the submitter.
 */
final class FormConfig {

	public function __construct(
		public readonly MessageConfig $admin,
		public readonly string $adminPhones,
		public readonly MessageConfig $submitter,
		public readonly string $phoneField,
	) {}

	/**
	 * @param array<string, mixed> $raw
	 */
	public static function fromArray( array $raw ): self {
		return new self(
			MessageConfig::fromArray( (array) ( $raw['admin'] ?? array() ) ),
			sanitize_text_field( (string) ( $raw['admin_phones'] ?? '' ) ),
			MessageConfig::fromArray( (array) ( $raw['submitter'] ?? array() ) ),
			sanitize_text_field( (string) ( $raw['phone_field'] ?? '' ) )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'admin'        => $this->admin->toArray(),
			'admin_phones' => $this->adminPhones,
			'submitter'    => $this->submitter->toArray(),
			'phone_field'  => $this->phoneField,
		);
	}

	/**
	 * Turns "code={otp}" lines into a parameter map. Used by form plugins without a structured editor.
	 *
	 * @return array<string, string>
	 */
	public static function parseParamLines( string $lines ): array {
		$map = array();
		foreach ( preg_split( '/\R/', $lines ) ?: array() as $line ) {
			if ( str_contains( $line, '=' ) ) {
				list( $name, $value ) = array_map( 'trim', explode( '=', $line, 2 ) );
				$key                  = trim( sanitize_text_field( $name ) );
				if ( '' !== $key ) {
					$map[ $key ] = $value;
				}
			}
		}
		return $map;
	}

	/**
	 * @param array<string, string> $map
	 */
	public static function paramLines( array $map ): string {
		return implode( "\n", array_map( static fn ( string $k, string $v ): string => $k . '=' . $v, array_keys( $map ), $map ) );
	}
}
