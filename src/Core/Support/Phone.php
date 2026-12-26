<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Support;

/**
 * Iranian mobile number normalisation. Canonical form: 989XXXXXXXXX.
 */
final class Phone {

	private const PERSIAN = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
	private const ARABIC  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );

	/** Converts Persian and Arabic-Indic numerals to ASCII digits. */
	public static function toAsciiDigits( string $input ): string {
		return str_replace( array_merge( self::PERSIAN, self::ARABIC ), str_split( '01234567890123456789' ), $input );
	}

	/**
	 * @return string|null Canonical number, or null when it is not an Iranian mobile.
	 */
	public static function normalize( string $input ): ?string {
		$digits = (string) preg_replace( '/\D+/', '', self::toAsciiDigits( $input ) );

		if ( str_starts_with( $digits, '0098' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( str_starts_with( $digits, '09' ) ) {
			$digits = '98' . substr( $digits, 1 );
		} elseif ( str_starts_with( $digits, '9' ) && 10 === strlen( $digits ) ) {
			$digits = '98' . $digits;
		}

		return 1 === preg_match( '/^989\d{9}$/', $digits ) ? $digits : null;
	}

	/**
	 * Extracts deduplicated canonical mobile numbers from freeform text.
	 * Preserves spaced numbers (e.g. "+98 912 345 6789") while also supporting space-separated lists.
	 *
	 * @return list<string>
	 */
	public static function extractAll( string $input ): array {
		$clean    = array();
		$segments = preg_split( '/[\r\n,;،]+/u', $input ) ?: array();
		foreach ( $segments as $segment ) {
			$segment = trim( $segment );
			if ( '' === $segment ) {
				continue;
			}
			$phone = self::normalize( $segment );
			if ( null !== $phone ) {
				$clean[ $phone ] = $phone;
				continue;
			}
			foreach ( preg_split( '/\s+/u', $segment ) ?: array() as $token ) {
				$tokenPhone = self::normalize( $token );
				if ( null !== $tokenPhone ) {
					$clean[ $tokenPhone ] = $tokenPhone;
				}
			}
		}
		return array_values( $clean );
	}

	/** Local display form: 09XXXXXXXXX. */
	public static function display( string $canonical ): string {
		return str_starts_with( $canonical, '98' ) ? '0' . substr( $canonical, 2 ) : $canonical;
	}

	/** Masked for UI and logs: 0912***4567. */
	public static function mask( string $canonical ): string {
		$local = self::display( $canonical );
		return strlen( $local ) < 8 ? $local : substr( $local, 0, 4 ) . '***' . substr( $local, -4 );
	}
}
