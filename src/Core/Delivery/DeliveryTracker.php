<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Delivery;

use Adsefid\WP\Core\Gateway\StatusUpdate;
use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\Message;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Messaging\StatusGroup;

/**
 * Applies delivery updates (from webhook or polling) to the log.
 */
final class DeliveryTracker {

	public function __construct(
		private readonly MessageRepository $messages,
		private readonly Dispatcher $dispatcher,
	) {}

	/**
	 * @param list<StatusUpdate> $updates
	 */
	public function apply( array $updates ): void {
		foreach ( $updates as $update ) {
			$row = null !== $update->localId
				? $this->messages->findByUuid( $update->localId )
				: $this->messages->findByRemoteId( $update->remoteId );
			if ( null === $row || (int) $row->status_code === $update->statusCode ) {
				continue;
			}
			$currentGroup = StatusGroup::tryFrom( $row->status_group );
			if ( null !== $currentGroup && $currentGroup->isFinal() ) {
				continue;
			}

			if ( ! $this->messages->applyStatusIfNotFinal( (int) $row->id, $update->statusCode ) ) {
				continue;
			}
			do_action( 'adsefid_message_status_changed', (int) $row->id, $update->statusCode );

			if ( StatusGroup::Failed === StatusGroup::fromCode( $update->statusCode ) && 'otp' !== $row->module ) {
				$this->dispatcher->fallBack( Message::fromArray( (array) json_decode( $row->payload, true ) ), $row );
			}
		}
	}
}
