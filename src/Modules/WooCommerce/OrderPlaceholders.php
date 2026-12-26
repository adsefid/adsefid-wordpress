<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\WooCommerce;

/**
 * Placeholder values for an order. The same keys are listed in the settings editor.
 */
final class OrderPlaceholders {

	public const KEYS = array( 'order_number', 'order_total', 'order_status', 'order_date', 'customer_name', 'first_name', 'payment_method', 'site_name' );

	/**
	 * @return array<string, string>
	 */
	public static function for( \WC_Order $order ): array {
		return array(
			'order_number'   => $order->get_order_number(),
			'order_total'    => wp_strip_all_tags( html_entity_decode( $order->get_formatted_order_total() ) ),
			'order_status'   => wc_get_order_status_name( $order->get_status() ),
			'order_date'     => (string) wc_format_datetime( $order->get_date_created() ),
			'customer_name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'first_name'     => $order->get_billing_first_name(),
			'payment_method' => $order->get_payment_method_title(),
			'site_name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}
}
