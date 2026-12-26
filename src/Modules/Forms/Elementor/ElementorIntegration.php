<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms\Elementor;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Modules\Forms\FormNotifier;

/**
 * Registers the "Adsefid" Action After Submit for Elementor Pro forms.
 */
final class ElementorIntegration {

	public function __construct(
		private readonly FormNotifier $notifier,
		private readonly AccountProvider $account,
	) {}

	public function register(): void {
		if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			return;
		}
		add_action(
			'elementor_pro/forms/actions/register',
			function ( $registrar ): void {
				require_once __DIR__ . '/AdsefidAction.php';
				$registrar->register( new AdsefidAction( $this->notifier, $this->account ) );
			}
		);
	}
}
