<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Delivery;

use Adsefid\WP\Core\Gateway\InboundMessage;
use Adsefid\WP\Core\Gateway\StatusUpdate;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Vendor\Adsefid\Sdk\Exceptions\AdsefidException;
use Adsefid\WP\Vendor\Adsefid\Sdk\Webhooks\MessengerStatusWebhookEvent;
use Adsefid\WP\Vendor\Adsefid\Sdk\Webhooks\ReceiveWebhookEvent;
use Adsefid\WP\Vendor\Adsefid\Sdk\Webhooks\StatusWebhookEvent;
use Adsefid\WP\Vendor\Adsefid\Sdk\Webhooks\WebhookHeaders;
use Adsefid\WP\Vendor\Adsefid\Sdk\Webhooks\WebhookVerifier;

/**
 * Public endpoint the Adsefid panel calls. Authenticated only by signature.
 */
final class WebhookController {

	public const LAST_RECEIVED_OPTION = 'adsefid_webhook_last_received';

	public function __construct(
		private readonly Settings $settings,
		private readonly DeliveryTracker $tracker,
		private readonly InboxRepository $inbox,
	) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'registerRoute' ) );
	}

	public function registerRoute(): void {
		register_rest_route(
			'adsefid/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function url(): string {
		return rest_url( 'adsefid/v1/webhook' );
	}

	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$secret = $this->settings->webhookSecret();
		if ( '' === $secret ) {
			return new \WP_REST_Response( null, 401 );
		}

		try {
			$event = ( new WebhookVerifier( $secret ) )->verifyAndParse(
				rawBody: $request->get_body(),
				signatureHeader: (string) $request->get_header( WebhookHeaders::SIGNATURE ),
				timestampHeader: (string) $request->get_header( WebhookHeaders::TIMESTAMP ),
			);
		} catch ( AdsefidException ) {
			return new \WP_REST_Response( null, 401 );
		}

		$dedupe = 'adsefid_wh_' . md5( $event->id );
		if ( false !== get_transient( $dedupe ) ) {
			return new \WP_REST_Response( null, 200 );
		}

		if ( $event instanceof StatusWebhookEvent || $event instanceof MessengerStatusWebhookEvent ) {
			$this->tracker->apply(
				array_map(
					static fn ( $item ): StatusUpdate => new StatusUpdate( $item->id, $item->localId, $item->statusDeliveryCode, $item->deliveryTime ),
					$event->data
				)
			);
		} elseif ( $event instanceof ReceiveWebhookEvent ) {
			foreach ( $event->data as $item ) {
				$this->inbox->store( new InboundMessage( $item->sender, $item->lineNumber, $item->message, $item->receiveDate ) );
			}
		}

		set_transient( $dedupe, 1, 10 * MINUTE_IN_SECONDS );
		update_option( self::LAST_RECEIVED_OPTION, time(), false );

		return new \WP_REST_Response( null, 200 );
	}
}
