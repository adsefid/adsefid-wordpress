<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Privacy;

use Adsefid\WP\Core\Delivery\InboxRepository;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Modules\Otp\OtpService;

/**
 * Daily retention cleanup for message logs, inbound messages and expired OTP rows.
 */
final class Privacy {

	public const CLEANUP_HOOK = 'adsefid_cleanup';

	public function __construct(
		private readonly MessageRepository $messages,
		private readonly InboxRepository $inbox,
		private readonly Settings $settings,
	) {}

	public function register(): void {
		add_action( self::CLEANUP_HOOK, array( $this, 'cleanup' ) );
		add_action(
			'init',
			static function (): void {
				if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
				}
			}
		);
	}

	public function cleanup(): void {
		$days = (int) $this->settings->all()['retention_days'];
		$this->messages->deleteOlderThan( $days );
		$this->messages->failStuckSending();
		$this->inbox->deleteOlderThan( $days );
		OtpService::purgeExpired();
	}
}
