<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

/**
 * Coarse lifecycle of a message, derived from the API's raw status code.
 */
enum StatusGroup: string {
	case Queued    = 'queued';
	case Sent      = 'sent';
	case Delivered = 'delivered';
	case Failed    = 'failed';

	public static function fromCode( int $code ): self {
		return match ( true ) {
			1002 === $code                          => self::Delivered,
			in_array( $code, array( 1000, 1008 ), true ) => self::Queued,
			in_array( $code, array( 1001, 1005, 1999 ), true ) => self::Sent,
			default                                 => self::Failed,
		};
	}

	public function isFinal(): bool {
		return self::Delivered === $this || self::Failed === $this;
	}

	public function label(): string {
		return match ( $this ) {
			self::Queued    => __( 'Queued', 'adsefid' ),
			self::Sent      => __( 'Sent', 'adsefid' ),
			self::Delivered => __( 'Delivered', 'adsefid' ),
			self::Failed    => __( 'Failed', 'adsefid' ),
		};
	}
}
