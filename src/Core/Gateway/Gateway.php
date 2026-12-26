<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Message;

/**
 * The single seam between the plugin and the Adsefid web service.
 */
interface Gateway {

	/**
	 * @throws GatewayException
	 */
	public function send( Message $message, string $localId ): SendResult;

	/**
	 * @param list<string> $remoteIds Up to 2000 message ids.
	 * @return list<StatusUpdate>
	 * @throws GatewayException
	 */
	public function statuses( Channel $channel, array $remoteIds ): array;

	/**
	 * @return list<InboundMessage>
	 * @throws GatewayException
	 */
	public function received( string $lineNumber, ?\DateTimeImmutable $since ): array;

	/**
	 * @throws GatewayException
	 */
	public function account(): Account;
}
