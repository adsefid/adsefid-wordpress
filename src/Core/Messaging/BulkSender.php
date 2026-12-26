<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

use Adsefid\WP\Core\Support\Phone;

/**
 * Compose screen backend: resolves recipients and queues one message each.
 */
final class BulkSender {

	public const MAX_RECIPIENTS = 5000;
	public const CHUNK_HOOK     = 'adsefid_send_bulk_chunk';
	private const CHUNK_SIZE    = 100;

	public function __construct( private readonly Dispatcher $dispatcher ) {}

	public function register(): void {
		add_action( self::CHUNK_HOOK, array( $this, 'processChunk' ), 10, 4 );
	}

	/**
	 * @return list<string> Canonical numbers, de-duplicated.
	 */
	public function resolveRecipients( string $numbers, string $role = '' ): array {
		return $this->resolveWithMeta( $numbers, $role )['recipients'];
	}

	/**
	 * @return array{recipients: list<string>, total_found: int, truncated: bool}
	 */
	public function resolveWithMeta( string $numbers, string $role = '' ): array {
		$clean = array();
		foreach ( Phone::extractAll( $numbers ) as $phone ) {
			$clean[ $phone ] = $phone;
		}

		if ( '' !== $role ) {
			$userIds = get_users(
				array(
					'role'       => $role,
					'fields'     => 'ID',
					'meta_query' => array(
						array(
							'key'     => 'adsefid_mobile',
							'value'   => '',
							'compare' => '!=',
						),
					),
				)
			);
			foreach ( $userIds as $userId ) {
				$phone = Phone::normalize( (string) get_user_meta( (int) $userId, 'adsefid_mobile', true ) );
				if ( null !== $phone ) {
					$clean[ $phone ] = $phone;
				}
			}
		}

		$all = array_values( $clean );
		return array(
			'recipients'  => array_slice( $all, 0, self::MAX_RECIPIENTS ),
			'total_found' => count( $all ),
			'truncated'   => count( $all ) > self::MAX_RECIPIENTS,
		);
	}

	/**
	 * @param list<string>                $recipients
	 * @param array<string, scalar|null>  $values Shared placeholder values.
	 * @return int Messages queued.
	 */
	public function send( array $recipients, MessageConfig $config, array $values = array(), string $smsSender = '' ): int {
		if ( count( $recipients ) > self::CHUNK_SIZE && function_exists( 'as_enqueue_async_action' ) ) {
			$queued = 0;
			foreach ( array_chunk( $recipients, self::CHUNK_SIZE ) as $chunk ) {
				$actionId = as_enqueue_async_action( self::CHUNK_HOOK, array( $chunk, $config->toArray(), $values, $smsSender ), 'adsefid' );
				if ( 0 !== $actionId ) {
					$queued += count( $chunk );
				} else {
					$queued += $this->dispatchBatch( $chunk, $config, $values, $smsSender );
				}
			}
			return $queued;
		}

		return $this->dispatchBatch( $recipients, $config, $values, $smsSender );
	}

	/**
	 * @param list<string>               $recipients
	 * @param array<string, mixed>       $configData
	 * @param array<string, scalar|null> $values
	 */
	public function processChunk( array $recipients, array $configData, array $values, string $smsSender ): void {
		$this->dispatchBatch( $recipients, MessageConfig::fromArray( $configData ), $values, $smsSender );
	}

	/**
	 * @param list<string>               $recipients
	 * @param array<string, scalar|null> $values
	 */
	private function dispatchBatch( array $recipients, MessageConfig $config, array $values, string $smsSender ): int {
		$queued = 0;
		foreach ( $recipients as $recipient ) {
			if ( $this->dispatcher->dispatch( $config->build( $recipient, $values, $smsSender ), new Origin( 'compose' ) ) > 0 ) {
				++$queued;
			}
		}
		return $queued;
	}
}
