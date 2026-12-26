<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Modules\Module;

/**
 * Mobile login (passwordless), 2FA and profile mobile verification.
 */
final class OtpModule implements Module {

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
	) {}

	public function id(): string {
		return 'otp';
	}

	public function isAvailable(): bool {
		return true;
	}

	public function register(): void {
		$otp = new OtpService( $this->settings, $this->dispatcher, new MessageRepository() );

		( new OtpRoutes( $this->settings, $otp ) )->register();
		( new LoginScreen( $this->settings ) )->register();
		( new ProfileMobile() )->register();
		( new TwoFactor( $this->settings, $otp ) )->register();
	}
}
