<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

final class SendResult {

	public function __construct(
		public readonly string $remoteId,
		public readonly int $statusCode,
		public readonly float $cost,
	) {}
}
