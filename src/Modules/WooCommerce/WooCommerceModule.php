<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\WooCommerce;

use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Modules\Module;

/**
 * Order status messages to customers and shop admins, plus manual sends from the order screen.
 */
final class WooCommerceModule implements Module {

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
		private readonly MessageRepository $messages,
	) {}

	public function id(): string {
		return 'woocommerce';
	}

	public function isAvailable(): bool {
		return class_exists( 'WooCommerce' );
	}

	public function register(): void {
		( new StatusNotifications( $this->settings, $this->dispatcher ) )->register();
		( new OrderMetaBox( $this->settings, $this->dispatcher, $this->messages ) )->register();
	}

	/**
	 * Statuses offered in settings: every registered order status.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		$out = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$out[ str_replace( 'wc-', '', $key ) ] = $label;
		}
		return $out;
	}
}
