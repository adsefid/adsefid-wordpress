<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Support\Phone;

/**
 * A user's mobile number and whether it is verified. Only verified numbers can log in.
 */
final class UserMobile {

	public const META          = 'adsefid_mobile';
	public const META_VERIFIED = 'adsefid_mobile_verified_at';

	public static function find( string $phone ): ?\WP_User {
		$users = get_users(
			array(
				'meta_query' => array(
					array(
						'key'   => self::META,
						'value' => $phone,
					),
					array(
						'key'     => self::META_VERIFIED,
						'compare' => 'EXISTS',
					),
				),
				'number'     => 2,
			)
		);
		// Fail closed if more than one user somehow owns the same verified number.
		return 1 === count( $users ) ? $users[0] : null;
	}

	public static function isOwnedByAnother( string $phone, int $excludeUserId ): bool {
		$users = get_users(
			array(
				'exclude'    => array( $excludeUserId ),
				'fields'     => 'ID',
				'number'     => 1,
				'meta_query' => array(
					array(
						'key'   => self::META,
						'value' => $phone,
					),
					array(
						'key'     => self::META_VERIFIED,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		return array() !== $users;
	}

	public static function get( int $userId ): ?string {
		return Phone::normalize( (string) get_user_meta( $userId, self::META, true ) );
	}

	public static function isVerified( int $userId ): bool {
		return null !== self::get( $userId ) && '' !== (string) get_user_meta( $userId, self::META_VERIFIED, true );
	}

	public static function setVerified( int $userId, string $phone ): bool {
		if ( self::isOwnedByAnother( $phone, $userId ) ) {
			return false;
		}
		update_user_meta( $userId, self::META, $phone );
		update_user_meta( $userId, self::META_VERIFIED, time() );
		return true;
	}

	public static function set( int $userId, string $phone ): void {
		if ( self::get( $userId ) !== $phone ) {
			delete_user_meta( $userId, self::META_VERIFIED );
		}
		update_user_meta( $userId, self::META, $phone );
	}
}
