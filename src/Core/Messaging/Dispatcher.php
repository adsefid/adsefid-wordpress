<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

use Adsefid\WP\Core\Gateway\Gateway;
use Adsefid\WP\Core\Gateway\GatewayException;

/**
 * The one entry point every feature uses to send. Logs the message, sends it
 * now or through the queue, retries transient failures and falls back from
 * Messenger to SMS when the notification asks for it.
 */
final class Dispatcher {

	public const SEND_HOOK  = 'adsefid_send_message';
	private const MAX_TRIES = 3;

	public function __construct(
		private readonly Gateway $gateway,
		private readonly MessageRepository $messages,
	) {}

	public function register(): void {
		add_action( self::SEND_HOOK, array( $this, 'process' ) );
	}

	/**
	 * Origins marked `immediate` (OTP codes) are sent in this request instead of queued.
	 *
	 * @return int Log row id.
	 */
	public function dispatch( Message $message, Origin $origin ): int {
		return $this->enqueue( $message, $origin, 0 );
	}

	/** Runs the send for one logged row. Called by Action Scheduler or directly. */
	public function process( int $id, ?Message $inMemory = null ): void {
		if ( ! $this->messages->claimForSending( $id ) ) {
			return;
		}
		$row = $this->messages->find( $id );
		if ( null === $row ) {
			return;
		}

		$message  = $inMemory ?? Message::fromArray( (array) json_decode( $row->payload, true ) );
		$attempts = (int) $row->attempts + 1;

		try {
			$result = $this->gateway->send( $message, $row->uuid );
			$this->messages->markSent( $id, $result->remoteId, $result->statusCode, $result->cost, $attempts );
			if ( StatusGroup::Failed === StatusGroup::fromCode( $result->statusCode ) ) {
				$this->fallBack( $message, $row );
			}
		} catch ( GatewayException $e ) {
			if ( 'otp' !== $row->module && $e->retryable && $attempts < self::MAX_TRIES && function_exists( 'as_schedule_single_action' ) ) {
				$this->messages->markRetrying( $id, $attempts );
				$scheduled = as_schedule_single_action( time() + 60 * $attempts ** 2, self::SEND_HOOK, array( $id ), 'adsefid' );
				if ( 0 !== $scheduled ) {
					return;
				}
			}
			$this->messages->markFailed( $id, $e->apiCode, $attempts );
			$this->fallBack( $message, $row );
		}
	}

	/** Called when a delivery status turns a message into a failure. */
	public function fallBack( Message $message, object $row ): void {
		$parentId = (int) $row->id;
		if ( null === $message->fallback || (int) ( $row->fallback_of ?? 0 ) > 0 || $this->messages->hasFallback( $parentId ) ) {
			return;
		}
		$this->enqueue( $message->fallback, new Origin( $row->module, $row->context_type, (int) $row->context_id, 'otp' === $row->module ), $parentId );
	}

	private function enqueue( Message $message, Origin $origin, int $fallbackOf ): int {
		$id = $this->messages->insert( $message, $origin, $fallbackOf );
		if ( 0 === $id ) {
			return 0;
		}

		if ( $origin->immediate || ! function_exists( 'as_enqueue_async_action' ) ) {
			$this->process( $id, $message );
		} else {
			$scheduled = as_enqueue_async_action( self::SEND_HOOK, array( $id ), 'adsefid' );
			if ( 0 === $scheduled ) {
				$this->process( $id, $message );
			}
		}
		return $id;
	}
}
