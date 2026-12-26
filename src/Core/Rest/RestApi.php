<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Rest;

use Adsefid\WP\Core\Delivery\InboxRepository;
use Adsefid\WP\Core\Delivery\Poller;
use Adsefid\WP\Core\Delivery\WebhookController;
use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Core\Gateway\GatewayException;
use Adsefid\WP\Core\Insights\ErrorLabel;
use Adsefid\WP\Core\Insights\StatsService;
use Adsefid\WP\Core\Messaging\BulkSender;
use Adsefid\WP\Core\Messaging\MessageConfig;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;

/**
 * REST API used by the admin app. Every route requires `manage_options`.
 */
final class RestApi {

	private const NS = 'adsefid/v1';

	public function __construct(
		private readonly Settings $settings,
		private readonly AccountProvider $account,
		private readonly MessageRepository $messages,
		private readonly InboxRepository $inbox,
		private readonly StatsService $stats,
		private readonly BulkSender $sender,
	) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		$routes = array(
			'/settings'   => array(
				array( 'GET', 'getSettings', array() ),
				array( 'POST', 'saveSettings', array() ),
			),
			'/account'    => array(
				array(
					'GET',
					'getAccount',
					array(
						'refresh' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			),
			'/status'     => array( array( 'GET', 'getStatus', array() ) ),
			'/stats'      => array(
				array(
					'GET',
					'getStats',
					array(
						'days' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 365,
							'default' => 30,
						),
					),
				),
			),
			'/messages'   => array(
				array(
					'GET',
					'getMessages',
					array(
						'channel'  => array(
							'type' => 'string',
							'enum' => array( '', 'sms', 'messenger' ),
						),
						'status'   => array(
							'type' => 'string',
							'enum' => array( '', 'queued', 'sending', 'sent', 'delivered', 'failed' ),
						),
						'module'   => array(
							'type' => 'string',
						),
						'search'   => array(
							'type' => 'string',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
				),
			),
			'/send'       => array(
				array(
					'POST',
					'send',
					array(
						'numbers' => array( 'type' => 'string' ),
						'role'    => array( 'type' => 'string' ),
						'config'  => array( 'type' => 'object' ),
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			),
			'/inbox'      => array(
				array(
					'GET',
					'getInbox',
					array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
				),
			),
			'/inbox/read' => array( array( 'POST', 'markInboxRead', array() ) ),
		);

		foreach ( $routes as $path => $methods ) {
			foreach ( $methods as list( $method, $handler, $args ) ) {
				register_rest_route(
					self::NS,
					$path,
					array(
						'methods'             => $method,
						'callback'            => array( $this, $handler ),
						'permission_callback' => static fn (): bool => current_user_can( 'manage_options' ),
						'args'                => $args,
					)
				);
			}
		}
	}

	public function getSettings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->settings->forClient() );
	}

	public function saveSettings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$patch   = $request->get_json_params();
		$patch   = is_array( $patch ) ? $patch : array();
		$current = $this->settings->all();

		if ( isset( $patch['api_base_url'] ) ) {
			$validatedUrl = Settings::validateApiBaseUrl( (string) $patch['api_base_url'] );
			if ( null === $validatedUrl ) {
				return new \WP_Error(
					'adsefid_invalid_url',
					__( 'Enter a valid https:// address without a query string (?) or fragment (#).', 'adsefid' ),
					array( 'status' => 400 )
				);
			}

			$newHost     = $validatedUrl !== (string) $current['api_base_url'];
			$hasSavedKey = '' !== (string) $current['api_key'];
			$newKey      = isset( $patch['api_key'] ) && '' !== trim( (string) $patch['api_key'] );
			$clearingKey = ! empty( $patch['clear_api_key'] );
			if ( $newHost && $hasSavedKey && ! $newKey && ! $clearingKey ) {
				return new \WP_Error(
					'adsefid_api_key_required',
					__( 'To change the API address, enter your API key again or clear the saved key first.', 'adsefid' ),
					array( 'status' => 400 )
				);
			}
		}

		$nextMode = isset( $patch['delivery_mode'] ) ? (string) $patch['delivery_mode'] : (string) $current['delivery_mode'];
		if ( 'webhook' === $nextMode ) {
			$hasSecret = ( empty( $patch['clear_webhook_secret'] ) && '' !== (string) $current['webhook_secret'] )
				|| ( isset( $patch['webhook_secret'] ) && '' !== trim( (string) $patch['webhook_secret'] ) );
			if ( ! $hasSecret ) {
				return new \WP_Error(
					'adsefid_webhook_secret_required',
					__( 'Enter the signing secret before enabling webhooks.', 'adsefid' ),
					array( 'status' => 400 )
				);
			}
		}

		$this->settings->update( $patch );
		$this->account->forget();
		return new \WP_REST_Response( $this->settings->forClient() );
	}

	public function getAccount( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			return new \WP_REST_Response( $this->account->get( (bool) $request->get_param( 'refresh' ) )->toArray() );
		} catch ( GatewayException $e ) {
			$message = 0 !== $e->apiCode ? ErrorLabel::for( $e->apiCode, $e->getMessage() ) : $e->getMessage();
			return new \WP_Error( 'adsefid_gateway', $message, array( 'status' => 502 ) );
		}
	}

	public function getStatus(): \WP_REST_Response {
		$last     = (int) get_option( WebhookController::LAST_RECEIVED_OPTION, 0 );
		$pollLast = (int) get_option( Poller::LAST_RUN_OPTION, 0 );
		$fake     = defined( 'ADSEFID_FAKE_GATEWAY' ) && true === ADSEFID_FAKE_GATEWAY;
		$polling  = ! $this->settings->usesWebhook() && ( '' !== $this->settings->apiKey() || $fake );

		return new \WP_REST_Response(
			array(
				'webhook_url'           => WebhookController::url(),
				'webhook_last_received' => $last > 0 ? gmdate( 'c', $last ) : null,
				'poll_last_run'         => $pollLast > 0 ? gmdate( 'c', $pollLast ) : null,
				'polling_active'        => $polling,
				'fake_gateway'          => $fake,
				'api_base_url'          => array(
					'default' => Settings::defaultApiBaseUrl(),
					'locked'  => Settings::isApiBaseUrlLocked(),
					'current' => $this->settings->apiBaseUrl(),
				),
				'inbox_unread'          => $this->inbox->unread(),
				'integrations'          => array(
					'woocommerce' => class_exists( 'WooCommerce' ),
					'two_factor'  => class_exists( 'Two_Factor_Core' ),
					'cf7'         => defined( 'WPCF7_VERSION' ),
					'gravity'     => class_exists( 'GFForms' ),
					'elementor'   => defined( 'ELEMENTOR_PRO_VERSION' ),
				),
				'order_statuses'        => class_exists( 'WooCommerce' ) ? \Adsefid\WP\Modules\WooCommerce\WooCommerceModule::statuses() : array(),
				'roles'                 => array_map(
					static fn ( string $slug, array $role ): array => array(
						'slug' => $slug,
						'name' => translate_user_role( $role['name'] ),
					),
					array_keys( wp_roles()->roles ),
					array_values( wp_roles()->roles )
				),
			)
		);
	}

	public function getStats( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( $this->stats->overview( (int) ( $request->get_param( 'days' ) ?? 30 ) ) );
	}

	public function getMessages( \WP_REST_Request $request ): \WP_REST_Response {
		$result = $this->messages->search(
			array(
				'channel'  => sanitize_key( (string) $request->get_param( 'channel' ) ),
				'status'   => sanitize_key( (string) $request->get_param( 'status' ) ),
				'module'   => sanitize_key( (string) $request->get_param( 'module' ) ),
				'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
				'page'     => (int) ( $request->get_param( 'page' ) ?? 1 ),
				'per_page' => (int) ( $request->get_param( 'per_page' ) ?? 20 ),
			)
		);

		return new \WP_REST_Response(
			array(
				'total' => $result['total'],
				'items' => array_map(
					static fn ( object $row ): array => array(
						'id'           => (int) $row->id,
						'channel'      => $row->channel,
						'module'       => $row->module,
						'recipient'    => Phone::display( $row->recipient ),
						'preview'      => $row->preview,
						'status_group' => $row->status_group,
						'status_code'  => (int) $row->status_code,
						'error'        => 'failed' === $row->status_group ? ErrorLabel::for( (int) ( $row->error_code ?: $row->status_code ) ) : null,
						'cost'         => (float) $row->cost,
						'is_fallback'  => (int) ( $row->fallback_of ?? 0 ) > 0,
						'created_at'   => gmdate( 'c', (int) strtotime( $row->created_at . ' UTC' ) ),
					),
					$result['items']
				),
			)
		);
	}

	public function send( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body     = is_array( $request->get_json_params() ) ? $request->get_json_params() : array();
		$resolved = $this->sender->resolveWithMeta( (string) ( $body['numbers'] ?? '' ), sanitize_key( (string) ( $body['role'] ?? '' ) ) );

		if ( ! empty( $body['dry_run'] ) ) {
			return new \WP_REST_Response(
				array(
					'count'       => count( $resolved['recipients'] ),
					'total_found' => $resolved['total_found'],
					'truncated'   => $resolved['truncated'],
				)
			);
		}

		$config = MessageConfig::fromArray( is_array( $body['config'] ?? null ) ? $body['config'] : array() );
		if ( array() === $resolved['recipients'] ) {
			return new \WP_Error( 'adsefid_no_recipients', __( 'No valid mobile numbers found.', 'adsefid' ), array( 'status' => 400 ) );
		}
		if ( ! $config->isComplete() ) {
			return new \WP_Error( 'adsefid_incomplete', __( 'Choose a sender, then write a message or select a template.', 'adsefid' ), array( 'status' => 400 ) );
		}

		return new \WP_REST_Response(
			array(
				'queued'    => $this->sender->send( $resolved['recipients'], $config, array(), $this->settings->defaultSmsSender() ),
				'truncated' => $resolved['truncated'],
			)
		);
	}

	public function getInbox( \WP_REST_Request $request ): \WP_REST_Response {
		$perPage = (int) ( $request->get_param( 'per_page' ) ?? 20 );
		$result  = $this->inbox->search( (int) ( $request->get_param( 'page' ) ?? 1 ), $perPage );
		return new \WP_REST_Response(
			array(
				'total'  => $result['total'],
				'unread' => $result['unread'],
				'items'  => array_map(
					static fn ( object $row ): array => array(
						'id'          => (int) $row->id,
						'sender'      => $row->sender,
						'line'        => $row->line,
						'body'        => $row->body,
						'unread'      => null === $row->read_at,
						'received_at' => gmdate( 'c', (int) strtotime( $row->received_at . ' UTC' ) ),
					),
					$result['items']
				),
			)
		);
	}

	public function markInboxRead(): \WP_REST_Response {
		$this->inbox->markAllRead();
		return new \WP_REST_Response( array( 'ok' => true ) );
	}
}
