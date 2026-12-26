<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

final class StatusUpdate {

	public function __construct(
		public readonly string $remoteId,
		public readonly ?string $localId,
		public readonly int $statusCode,
		public readonly ?\DateTimeImmutable $deliveredAt = null,
	) {}
}
