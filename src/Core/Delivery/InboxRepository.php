<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Delivery;

use Adsefid\WP\Core\Database\Schema;
use Adsefid\WP\Core\Gateway\InboundMessage;

final class InboxRepository {

	private function table(): string {
		return Schema::table( 'inbox' );
	}

	public function store( InboundMessage $message ): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"INSERT IGNORE INTO {$this->table()} (fingerprint, sender, line, body, received_at) VALUES (%s, %s, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL
				$message->fingerprint(),
				$message->sender,
				$message->line,
				$message->body,
				$message->receivedAt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * @return array{items: list<object>, total: int, unread: int}
	 */
	public function search( int $page, int $perPage ): array {
		global $wpdb;
		$perPage = max( 1, min( 100, $perPage ) );
		$items   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} ORDER BY received_at DESC LIMIT %d OFFSET %d", $perPage, max( 0, ( $page - 1 ) * $perPage ) ) ); // phpcs:ignore WordPress.DB
		return array(
			'items'  => $items ?: array(),
			'total'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()}" ), // phpcs:ignore WordPress.DB
			'unread' => $this->unread(),
		);
	}

	public function unread(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()} WHERE read_at IS NULL" ); // phpcs:ignore WordPress.DB
	}

	public function markAllRead(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$this->table()} SET read_at = %s WHERE read_at IS NULL", current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB
	}

	public function latestReceivedAt(): ?\DateTimeImmutable {
		global $wpdb;
		$value = $wpdb->get_var( "SELECT MAX(received_at) FROM {$this->table()}" ); // phpcs:ignore WordPress.DB
		return $value ? new \DateTimeImmutable( (string) $value, new \DateTimeZone( 'UTC' ) ) : null;
	}

	public function latestReceivedAtForLine( string $line ): ?\DateTimeImmutable {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(received_at) FROM {$this->table()} WHERE line = %s", $line ) ); // phpcs:ignore WordPress.DB
		return $value ? new \DateTimeImmutable( (string) $value, new \DateTimeZone( 'UTC' ) ) : null;
	}

	public function deleteOlderThan( int $days ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE received_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}
}
