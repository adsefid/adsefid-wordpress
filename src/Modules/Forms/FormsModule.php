<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Modules\Forms\ContactForm7\ContactForm7Integration;
use Adsefid\WP\Modules\Forms\Elementor\ElementorIntegration;
use Adsefid\WP\Modules\Forms\GravityForms\GravityFormsIntegration;
use Adsefid\WP\Modules\Module;

/**
 * Form submission alerts for Contact Form 7, Gravity Forms and Elementor Pro Forms.
 */
final class FormsModule implements Module {

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
		private readonly AccountProvider $account,
	) {}

	public function id(): string {
		return 'forms';
	}

	public function isAvailable(): bool {
		return true;
	}

	public function register(): void {
		$notifier = new FormNotifier( $this->settings, $this->dispatcher );

		( new ContactForm7Integration( $notifier, $this->account ) )->register();
		( new GravityFormsIntegration( $notifier, $this->account ) )->register();
		( new ElementorIntegration( $notifier, $this->account ) )->register();
	}
}
