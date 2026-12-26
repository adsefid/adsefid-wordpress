<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Message;

/**
 * Stands in until an API key is saved, so every call fails with a clear message instead of a fatal error.
 */
final class UnconfiguredGateway implements Gateway {

	public function send( Message $message, string $localId ): SendResult {
		throw $this->error();
	}

	public function statuses( Channel $channel, array $remoteIds ): array {
		throw $this->error();
	}

	public function received( string $lineNumber, ?\DateTimeImmutable $since ): array {
		throw $this->error();
	}

	public function account(): Account {
		throw $this->error();
	}

	private function error(): GatewayException {
		return new GatewayException( __( 'Add your Adsefid API key in Settings first.', 'adsefid' ) );
	}
}
