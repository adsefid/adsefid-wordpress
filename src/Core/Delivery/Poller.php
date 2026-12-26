<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Delivery;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Core\Gateway\Gateway;
use Adsefid\WP\Core\Gateway\GatewayException;
use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Settings\Settings;

/**
 * Polling alternative to webhooks: refreshes unfinished statuses and pulls inbound SMS every 5 minutes.
 */
final class Poller {

	public const HOOK            = 'adsefid_poll';
	public const LAST_RUN_OPTION = 'adsefid_poll_last_run';
	private const CURSOR_KEY     = 'adsefid_poll_cursor';
	private const BATCH_SIZE     = 2000;

	public function __construct(
		private readonly Settings $settings,
		private readonly Gateway $gateway,
		private readonly AccountProvider $account,
		private readonly MessageRepository $messages,
		private readonly DeliveryTracker $tracker,
		private readonly InboxRepository $inbox,
	) {}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	public function shouldPoll(): bool {
		$hasGateway = '' !== $this->settings->apiKey() || ( defined( 'ADSEFID_FAKE_GATEWAY' ) && true === ADSEFID_FAKE_GATEWAY );
		return $hasGateway && ! $this->settings->usesWebhook();
	}

	public function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		$scheduled = as_has_scheduled_action( self::HOOK, null, 'adsefid' );
		if ( $this->shouldPoll() && ! $scheduled ) {
			as_schedule_recurring_action( time() + 60, 5 * MINUTE_IN_SECONDS, self::HOOK, array(), 'adsefid' );
		} elseif ( ! $this->shouldPoll() && $scheduled ) {
			as_unschedule_all_actions( self::HOOK, array(), 'adsefid' );
		}
	}

	public function run(): void {
		$this->pollStatuses();
		$this->pollInbox();
		update_option( self::LAST_RUN_OPTION, time(), false );
	}

	private function pollStatuses(): void {
		$cursor = (int) get_transient( self::CURSOR_KEY );
		$rows   = $this->messages->pending( self::BATCH_SIZE, $cursor );
		if ( array() === $rows && $cursor > 0 ) {
			$cursor = 0;
			$rows   = $this->messages->pending( self::BATCH_SIZE, 0 );
		}

		$lastId    = 0;
		$byChannel = array();
		foreach ( $rows as $row ) {
			$lastId                       = (int) $row->id;
			$byChannel[ $row->channel ][] = $row->remote_id;
		}
		set_transient( self::CURSOR_KEY, count( $rows ) >= self::BATCH_SIZE ? $lastId : 0, HOUR_IN_SECONDS );

		foreach ( $byChannel as $channel => $ids ) {
			foreach ( array_chunk( $ids, 2000 ) as $chunk ) {
				try {
					$this->tracker->apply( $this->gateway->statuses( Channel::from( $channel ), $chunk ) );
				} catch ( GatewayException ) {
					// Isolate per channel/chunk so one error does not block the rest.
					continue;
				}
			}
		}
	}

	private function pollInbox(): void {
		try {
			$lines = $this->account->get()->lines;
		} catch ( GatewayException ) {
			return;
		}

		foreach ( $lines as $line ) {
			if ( ! $line['enabled'] ) {
				continue;
			}
			$latest = $this->inbox->latestReceivedAtForLine( $line['number'] );
			$since  = $latest?->modify( '-5 minutes' );
			try {
				foreach ( $this->gateway->received( $line['number'], $since ) as $message ) {
					$this->inbox->store( $message );
				}
			} catch ( GatewayException ) {
				continue;
			}
		}
	}
}
