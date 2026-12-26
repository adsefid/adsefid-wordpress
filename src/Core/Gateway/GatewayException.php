<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

final class GatewayException extends \RuntimeException {

	public function __construct( string $message, public readonly int $apiCode = 0, public readonly bool $retryable = false, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}
}
