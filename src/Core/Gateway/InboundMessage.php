<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

final class InboundMessage {

	public function __construct(
		public readonly string $sender,
		public readonly string $line,
		public readonly string $body,
		public readonly \DateTimeImmutable $receivedAt,
	) {}

	/** Stable id so polling and webhooks never store the same message twice. */
	public function fingerprint(): string {
		return hash( 'sha256', implode( '|', array( $this->line, $this->sender, $this->receivedAt->format( 'U.u' ), $this->body ) ) );
	}
}
