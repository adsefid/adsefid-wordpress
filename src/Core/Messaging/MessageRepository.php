<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

use Adsefid\WP\Core\Database\Schema;
use Adsefid\WP\Core\Support\Phone;

/**
 * All SQL for the message log lives here.
 *
 * @phpstan-type Row object{id: string, uuid: string, channel: string, module: string, context_type: string, context_id: string, recipient: string, payload: string, preview: string, remote_id: ?string, status_code: string, status_group: string, error_code: string, cost: string, attempts: string, fallback_of: ?string, created_at: string, sent_at: ?string, final_at: ?string}
 */
final class MessageRepository {

	private function table(): string {
		return Schema::table( 'messages' );
	}

	public function insert( Message $message, Origin $origin, int $fallbackOf = 0 ): int {
		global $wpdb;
		$isOtp      = 'otp' === $origin->module;
		$logMessage = $isOtp ? $message->redactedForLog() : $message;
		if ( $isOtp ) {
			$preview = $message->isTemplate() ? '[' . $message->templateId . ']' : '[OTP code]';
		} elseif ( $message->isTemplate() ) {
			$preview = '[' . $message->templateId . ']';
		} else {
			$preview = mb_substr( (string) $message->body, 0, 200 );
		}

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'uuid'         => wp_generate_uuid4(),
				'channel'      => $message->channel->value,
				'module'       => $origin->module,
				'context_type' => $origin->contextType,
				'context_id'   => $origin->contextId,
				'recipient'    => $message->recipient,
				'payload'      => (string) wp_json_encode( $logMessage->toArray() ),
				'preview'      => $preview,
				'fallback_of'  => $fallbackOf > 0 ? $fallbackOf : null,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		return false === $ok ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * @return Row|null
	 */
	public function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		return $row ?: null;
	}

	/**
	 * @return Row|null
	 */
	public function findByUuid( string $uuid ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE uuid = %s", $uuid ) ); // phpcs:ignore WordPress.DB
		return $row ?: null;
	}

	/**
	 * @return Row|null
	 */
	public function findByRemoteId( string $remoteId ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE remote_id = %s", $remoteId ) ); // phpcs:ignore WordPress.DB
		return $row ?: null;
	}

	/** Atomically transitions a queued unsent row to sending so concurrent runners do not double-send. */
	public function claimForSending( int $id ): bool {
		global $wpdb;
		$affected = $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"UPDATE {$this->table()} SET status_group = 'sending' WHERE id = %d AND status_group = 'queued' AND remote_id IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL
				$id
			)
		);
		return 1 === $affected;
	}

	public function hasFallback( int $parentId ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE fallback_of = %d LIMIT 1", $parentId ) ); // phpcs:ignore WordPress.DB
	}

	public function markSent( int $id, string $remoteId, int $statusCode, float $cost, int $attempts ): void {
		$group = StatusGroup::fromCode( $statusCode );
		$this->update(
			$id,
			array(
				'remote_id'    => $remoteId,
				'status_code'  => $statusCode,
				'status_group' => $group->value,
				'cost'         => $cost,
				'attempts'     => $attempts,
				'sent_at'      => current_time( 'mysql', true ),
				'final_at'     => $group->isFinal() ? current_time( 'mysql', true ) : null,
			)
		);
	}

	public function markFailed( int $id, int $errorCode, int $attempts ): void {
		$this->update(
			$id,
			array(
				'status_group' => StatusGroup::Failed->value,
				'error_code'   => $errorCode,
				'attempts'     => $attempts,
				'final_at'     => current_time( 'mysql', true ),
			)
		);
	}

	public function markRetrying( int $id, int $attempts ): void {
		$this->update(
			$id,
			array(
				'status_group' => StatusGroup::Queued->value,
				'attempts'     => $attempts,
			)
		);
	}

	/** Atomically applies a status update only when the row is not yet in a final state. */
	public function applyStatusIfNotFinal( int $id, int $statusCode ): bool {
		global $wpdb;
		$group   = StatusGroup::fromCode( $statusCode );
		$finalAt = $group->isFinal() ? current_time( 'mysql', true ) : null;
		if ( null === $finalAt ) {
			$affected = $wpdb->query( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"UPDATE {$this->table()} SET status_code = %d, status_group = %s WHERE id = %d AND status_group NOT IN ('delivered', 'failed') AND status_code <> %d", // phpcs:ignore WordPress.DB.PreparedSQL
					$statusCode,
					$group->value,
					$id,
					$statusCode
				)
			);
		} else {
			$affected = $wpdb->query( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"UPDATE {$this->table()} SET status_code = %d, status_group = %s, final_at = %s WHERE id = %d AND status_group NOT IN ('delivered', 'failed') AND status_code <> %d", // phpcs:ignore WordPress.DB.PreparedSQL
					$statusCode,
					$group->value,
					$finalAt,
					$id,
					$statusCode
				)
			);
		}
		return 1 === $affected;
	}

	public function failStuckSending( int $olderThanSeconds = 900 ): void {
		global $wpdb;
		$now    = current_time( 'mysql', true );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $olderThanSeconds );
		$wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"UPDATE {$this->table()} SET status_group = 'failed', final_at = %s WHERE status_group = 'sending' AND created_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$now,
				$cutoff
			)
		);
	}

	/**
	 * Messages sent but not yet final, newest 48h only, with optional cursor rotation.
	 *
	 * @return list<object{id: string, channel: string, remote_id: string}>
	 */
	public function pending( int $limit = 2000, int $afterId = 0 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT id, channel, remote_id FROM {$this->table()} WHERE status_group IN ('sent','queued') AND remote_id IS NOT NULL AND created_at > %s AND id > %d ORDER BY id LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
				$afterId,
				$limit
			)
		);
		return $rows ?: array();
	}

	/**
	 * @param array{channel?: string, status?: string, module?: string, search?: string, page?: int, per_page?: int} $args
	 * @return array{items: list<Row>, total: int}
	 */
	public function search( array $args ): array {
		global $wpdb;
		// Only fixed SQL fragments go into $where. Bind all identifiers and filter values.
		$where  = array( '1=1' );
		$params = array( $this->table() );
		foreach ( array( 'channel', 'module' ) as $key ) {
			if ( ! empty( $args[ $key ] ) ) {
				$where[]  = '%i = %s';
				$params[] = $key;
				$params[] = $args[ $key ];
			}
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status_group = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$rawSearch   = Phone::toAsciiDigits( $args['search'] );
			$like        = '%' . $wpdb->esc_like( $rawSearch ) . '%';
			$phoneDigits = (string) preg_replace( '/\D+/', '', $rawSearch );
			if ( '' !== $phoneDigits ) {
				if ( str_starts_with( $phoneDigits, '0098' ) ) {
					$phoneDigits = substr( $phoneDigits, 2 );
				} elseif ( str_starts_with( $phoneDigits, '09' ) ) {
					$phoneDigits = '98' . substr( $phoneDigits, 1 );
				}
				$where[]  = '(recipient LIKE %s OR recipient LIKE %s OR preview LIKE %s)';
				$params[] = $like;
				$params[] = '%' . $wpdb->esc_like( $phoneDigits ) . '%';
				$params[] = $like;
			} else {
				$where[]  = '(recipient LIKE %s OR preview LIKE %s)';
				$params[] = $like;
				$params[] = $like;
			}
		}
		$clause   = implode( ' AND ', $where );
		$per_page = max( 1, min( 100, $args['per_page'] ?? 20 ) );
		$offset   = max( 0, ( ( $args['page'] ?? 1 ) - 1 ) * $per_page );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$clause}", $params ) ); // phpcs:ignore WordPress.DB
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$clause} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB

		return array(
			'items' => $items ?: array(),
			'total' => $total,
		);
	}

	/**
	 * 10-minute UTC buckets per status group within [startUtc, endUtc) so StatsService can group by site timezone.
	 *
	 * @return list<object{bucket: string, status_group: string, channel: string, module: string, total: string, cost: string}>
	 */
	public function dailyStats( string $startUtc, string $endUtc ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT SUBSTR(created_at, 1, 15) AS bucket, status_group, channel, module, COUNT(*) AS total, SUM(cost) AS cost FROM {$this->table()} WHERE created_at >= %s AND created_at < %s GROUP BY bucket, status_group, channel, module ORDER BY bucket", // phpcs:ignore WordPress.DB.PreparedSQL
				$startUtc,
				$endUtc
			)
		);
		return $rows ?: array();
	}

	/**
	 * @return list<object{error_code: string, total: string}>
	 */
	public function topErrors( string $startUtc, string $endUtc, int $limit = 5 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT IF(error_code > 0, error_code, status_code) AS error_code, COUNT(*) AS total FROM {$this->table()} WHERE status_group = 'failed' AND created_at >= %s AND created_at < %s GROUP BY 1 ORDER BY total DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$startUtc,
				$endUtc,
				$limit
			)
		);
		return $rows ?: array();
	}

	/**
	 * @return list<Row>
	 */
	public function forContext( string $type, int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE context_type = %s AND context_id = %d ORDER BY id DESC", $type, $id ) ); // phpcs:ignore WordPress.DB
		return $rows ?: array();
	}

	public function deleteOlderThan( int $days ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( $this->table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
