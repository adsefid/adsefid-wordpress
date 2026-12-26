<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Abilities;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Core\Gateway\GatewayException;
use Adsefid\WP\Core\Insights\StatsService;
use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\Message;
use Adsefid\WP\Core\Messaging\Origin;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;

/**
 * Exposes a few actions to AI agents through the WordPress Abilities API (and so the MCP Adapter).
 */
final class Abilities {

	public function __construct(
		private readonly Dispatcher $dispatcher,
		private readonly AccountProvider $account,
		private readonly StatsService $stats,
		private readonly Settings $settings,
	) {}

	public function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'registerCategory' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'registerAbilities' ) );
	}

	public function registerCategory(): void {
		wp_register_ability_category(
			'adsefid',
			array(
				'label'       => __( 'Adsefid messaging', 'adsefid' ),
				'description' => __( 'Send messages by SMS or Messenger and check delivery statistics.', 'adsefid' ),
			)
		);
	}

	public function registerAbilities(): void {
		$permission = static fn (): bool => current_user_can( 'manage_options' );
		$meta       = static fn ( bool $isReadOnly ): array => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
			'annotations'  => array( 'readonly' => $isReadOnly ),
		);

		wp_register_ability(
			'adsefid/send-message',
			array(
				'label'               => __( 'Send a message', 'adsefid' ),
				'description'         => __( 'Uses the default sender to send one message to an Iranian mobile number by SMS or Messenger.', 'adsefid' ),
				'category'            => 'adsefid',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'to'      => array(
							'type'        => 'string',
							'description' => __( 'Iranian mobile number, for example 09120000000.', 'adsefid' ),
						),
						'message' => array(
							'type'      => 'string',
							'maxLength' => 900,
						),
						'channel' => array(
							'type'    => 'string',
							'enum'    => array( 'sms', 'messenger' ),
							'default' => 'sms',
						),
					),
					'required'             => array( 'to', 'message' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'log_id' => array( 'type' => 'integer' ) ),
				),
				'execute_callback'    => array( $this, 'sendMessage' ),
				'permission_callback' => $permission,
				'meta'                => $meta( false ),
			)
		);
		wp_register_ability(
			'adsefid/get-credit',
			array(
				'label'               => __( 'Get remaining credit', 'adsefid' ),
				'description'         => __( 'Returns the remaining credit in your Adsefid account.', 'adsefid' ),
				'category'            => 'adsefid',
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'credit' => array( 'type' => 'number' ) ),
				),
				'execute_callback'    => fn (): array|\WP_Error => $this->credit(),
				'permission_callback' => $permission,
				'meta'                => $meta( true ),
			)
		);
		wp_register_ability(
			'adsefid/get-stats',
			array(
				'label'               => __( 'Get delivery statistics', 'adsefid' ),
				'description'         => __( 'Shows how many messages were sent, delivered or failed in the last N days.', 'adsefid' ),
				'category'            => 'adsefid',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'    => 'integer',
							'default' => 7,
							'minimum' => 1,
							'maximum' => 90,
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => fn ( $input = array() ): array => $this->stats->overview( (int) ( $input['days'] ?? 7 ) ),
				'permission_callback' => $permission,
				'meta'                => $meta( true ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, int>|\WP_Error
	 */
	public function sendMessage( array $input ): array|\WP_Error {
		$phone = Phone::normalize( (string) ( $input['to'] ?? '' ) );
		if ( null === $phone ) {
			return new \WP_Error( 'adsefid_invalid_number', __( 'Enter a valid Iranian mobile number.', 'adsefid' ) );
		}

		$channel = Channel::tryFrom( (string) ( $input['channel'] ?? 'sms' ) ) ?? Channel::Sms;
		$all     = $this->settings->all();
		$sender  = Channel::Sms === $channel ? (string) $all['default_sms_sender'] : (string) $all['default_messenger_profile'];
		if ( '' === $sender ) {
			return new \WP_Error( 'adsefid_no_sender', __( 'Choose a default sender in Adsefid settings.', 'adsefid' ) );
		}

		$id = $this->dispatcher->dispatch( Message::freeform( $channel, $phone, $sender, sanitize_textarea_field( (string) $input['message'] ) ), new Origin( 'ability' ) );
		return array( 'log_id' => $id );
	}

	/**
	 * @return array<string, float>|\WP_Error
	 */
	private function credit(): array|\WP_Error {
		try {
			return array( 'credit' => $this->account->get( true )->credit );
		} catch ( GatewayException $e ) {
			return new \WP_Error( 'adsefid_gateway', $e->getMessage() );
		}
	}
}
