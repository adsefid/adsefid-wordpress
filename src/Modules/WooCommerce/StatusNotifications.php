<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\WooCommerce;

use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\MessageConfig;
use Adsefid\WP\Core\Messaging\Origin;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;
use Adsefid\WP\Modules\Otp\UserMobile;

final class StatusNotifications {

	/** @var array<string, true> */
	private array $handled = array();

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
	) {}

	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( $this, 'onStatusChanged' ), 10, 4 );
		add_action( 'woocommerce_new_order', array( $this, 'onNewOrder' ), 10, 2 );
	}

	public function onNewOrder( int $orderId, ?\WC_Order $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $orderId );
		if ( $order instanceof \WC_Order ) {
			$this->onStatusChanged( $orderId, '', $order->get_status(), $order );
		}
	}

	public function onStatusChanged( int $orderId, string $from, string $to, \WC_Order $order ): void {
		$key = $orderId . ':' . $to;
		if ( isset( $this->handled[ $key ] ) ) {
			return;
		}

		$all    = $this->settings->all();
		$values = OrderPlaceholders::for( $order );
		$origin = new Origin( 'woocommerce', 'order', $orderId );
		$sms    = $this->settings->defaultSmsSender();
		$queued = 0;

		$customer = self::customerPhone( $order );
		$config   = MessageConfig::fromArray( (array) ( $all['woocommerce']['customer'][ $to ] ?? array() ) );
		if ( $config->enabled && $config->isComplete() && null !== $customer ) {
			if ( $this->dispatcher->dispatch( $config->build( $customer, $values, $sms ), $origin ) > 0 ) {
				++$queued;
			}
		}

		$config = MessageConfig::fromArray( (array) ( $all['woocommerce']['admin'][ $to ] ?? array() ) );
		if ( $config->enabled && $config->isComplete() ) {
			foreach ( Phone::extractAll( (string) $all['woocommerce']['admin_phones'] ) as $phone ) {
				if ( $this->dispatcher->dispatch( $config->build( $phone, $values, $sms ), $origin ) > 0 ) {
					++$queued;
				}
			}
		}

		if ( $queued > 0 ) {
			$this->handled[ $key ] = true;
			/* translators: %d: number of messages */
			$order->add_order_note( sprintf( _n( 'Adsefid: %d message queued.', 'Adsefid: %d messages queued.', $queued, 'adsefid' ), $queued ) );
		}
	}

	public static function customerPhone( \WC_Order $order ): ?string {
		$billing = Phone::normalize( $order->get_billing_phone() );
		if ( null !== $billing ) {
			return $billing;
		}
		$shipping = Phone::normalize( $order->get_shipping_phone() );
		if ( null !== $shipping ) {
			return $shipping;
		}
		$userId = $order->get_user_id();
		return $userId > 0 && UserMobile::isVerified( $userId ) ? UserMobile::get( $userId ) : null;
	}
}
