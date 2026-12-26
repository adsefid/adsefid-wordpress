<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms\GravityForms;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Modules\Forms\FormNotifier;

/**
 * Registers the Adsefid feed add-on once Gravity Forms has loaded.
 */
final class GravityFormsIntegration {

	public function __construct(
		private readonly FormNotifier $notifier,
		private readonly AccountProvider $account,
	) {}

	public function register(): void {
		add_action(
			'gform_loaded',
			function (): void {
				if ( ! method_exists( 'GFForms', 'include_feed_addon_framework' ) ) { // @phpstan-ignore function.alreadyNarrowedType
					return;
				}
				\GFForms::include_feed_addon_framework();
				if ( ! class_exists( 'GFFeedAddOn' ) ) {
					return;
				}
				require_once __DIR__ . '/AdsefidFeed.php';
				AdsefidFeed::configure( $this->notifier, $this->account );
				\GFAddOn::register( AdsefidFeed::class );
			},
			5
		);
	}
}
