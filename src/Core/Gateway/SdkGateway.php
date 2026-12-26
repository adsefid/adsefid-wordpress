<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Message;
use Adsefid\WP\Vendor\Adsefid\Sdk\AdsefidClient;
use Adsefid\WP\Vendor\Adsefid\Sdk\ClientConfig;
use Adsefid\WP\Vendor\Adsefid\Sdk\Enums\LineSelector;
use Adsefid\WP\Vendor\Adsefid\Sdk\Exceptions\AdsefidApiException;
use Adsefid\WP\Vendor\Adsefid\Sdk\Exceptions\AdsefidException;
use Adsefid\WP\Vendor\Adsefid\Sdk\Exceptions\AdsefidRateLimitException;
use Adsefid\WP\Vendor\Adsefid\Sdk\Exceptions\AdsefidTransportException;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Messenger\GetMessengerStatusRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Messenger\SendSingleMessengerRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Messenger\SendTemplateMessengerRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Sms\GetReceivedSmsRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Sms\GetSmsStatusRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Sms\SendSingleSmsRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\Sms\SendTemplateSmsRequest;
use Adsefid\WP\Vendor\Adsefid\Sdk\Models\User\GetUserTemplatesRequest;
use Adsefid\WP\Vendor\Nyholm\Psr7\Factory\Psr17Factory;

/**
 * Talks to the real service through the Adsefid PHP SDK.
 */
final class SdkGateway implements Gateway {

	private readonly AdsefidClient $client;

	public function __construct( #[\SensitiveParameter] string $apiKey, string $baseUrl ) {
		$factory      = new Psr17Factory();
		$config       = new ClientConfig( apiKey: $apiKey, baseUrl: $baseUrl, userAgent: 'adsefid-wordpress/' . ADSEFID_VERSION );
		$this->client = new AdsefidClient( $config, new WpHttpClient(), $factory, $factory );
	}

	public function send( Message $message, string $localId ): SendResult {
		try {
			return Channel::Sms === $message->channel
				? $this->sendSms( $message, $localId )
				: $this->sendMessenger( $message, $localId );
		} catch ( AdsefidException $e ) {
			self::rethrow( $e );
		}
	}

	public function statuses( Channel $channel, array $remoteIds ): array {
		if ( array() === $remoteIds ) {
			return array();
		}
		try {
			$receptors = Channel::Sms === $channel
				? $this->client->sms->getStatus( new GetSmsStatusRequest( messageIds: $remoteIds ) )->receptors
				: $this->client->messenger->getStatus( new GetMessengerStatusRequest( messageIds: $remoteIds ) )->receptors;
		} catch ( AdsefidException $e ) {
			self::rethrow( $e );
		}

		$updates = array();
		foreach ( $receptors as $item ) {
			$updates[] = new StatusUpdate( $item->messageId, $item->localId, $item->statusCode, $item->deliveryTime );
		}
		return $updates;
	}

	public function received( string $lineNumber, ?\DateTimeImmutable $since ): array {
		try {
			$response = $this->client->sms->getReceived( new GetReceivedSmsRequest( $lineNumber, 499, $since ) );
		} catch ( AdsefidException $e ) {
			self::rethrow( $e );
		}

		$messages = array();
		foreach ( $response->messages as $item ) {
			$messages[] = new InboundMessage( $item->sender, $item->lineNumber, $item->message, $item->receiveDate );
		}
		return $messages;
	}

	public function account(): Account {
		try {
			$info      = $this->client->user->getInfo();
			$lines     = array();
			$profiles  = array();
			$templates = array();

			foreach ( $this->client->user->getLines() as $line ) {
				$selector = $line->lineSelector instanceof LineSelector ? $line->lineSelector->value : $line->lineSelector;
				$lines[]  = array(
					'number'   => $line->lineNumber,
					'selector' => $selector,
					'name'     => $line->lineName,
					'enabled'  => $line->enabled,
				);
			}
			foreach ( $this->client->user->getProfiles() as $profile ) {
				$profiles[] = array(
					'id'        => $profile->id,
					'name'      => $profile->name,
					'messenger' => $profile->messenger,
				);
			}
			$skip = 0;
			$take = 100;
			for ( $page = 0; $page < 20; $page++ ) {
				$batch = $this->client->user->getTemplates( new GetUserTemplatesRequest( skip: $skip, take: $take ) );
				foreach ( $batch->items as $template ) {
					$params = array();
					foreach ( $template->parameters as $name => $type ) {
						$params[ $name ] = is_string( $type ) ? $type : $type->value;
					}
					$templates[] = array(
						'id'      => $template->templateId,
						'content' => $template->content,
						'params'  => $params,
						'state'   => is_string( $template->state ) ? $template->state : $template->state->value,
					);
				}
				$skip += count( $batch->items );
				if ( array() === $batch->items || $skip >= $batch->total ) {
					break;
				}
			}
		} catch ( AdsefidException $e ) {
			self::rethrow( $e );
		}

		return new Account( $info->name, $info->creditLeft, $lines, $profiles, $templates );
	}

	private function sendSms( Message $message, string $localId ): SendResult {
		[ $line, $selector ] = array_pad( explode( ':', $message->sender, 2 ), 2, '' );
		$lineSelector        = '' === $selector ? null : LineSelector::tryFrom( (int) $selector );

		if ( $message->isTemplate() ) {
			$response = $this->client->sms->sendTemplate(
				new SendTemplateSmsRequest(
					templateId: (string) $message->templateId,
					parameters: $message->params,
					receptor: $message->recipient,
					lineNumber: $line,
					localId: $localId,
					lineSelector: $lineSelector,
				)
			);
		} else {
			$response = $this->client->sms->sendSingle(
				new SendSingleSmsRequest(
					receptor: $message->recipient,
					lineNumber: $line,
					message: (string) $message->body,
					lineSelector: $lineSelector,
					localId: $localId,
				)
			);
		}

		return new SendResult( $response->messageId, $response->statusCode, $response->cost );
	}

	private function sendMessenger( Message $message, string $localId ): SendResult {
		$response = $message->isTemplate()
			? $this->client->messenger->sendTemplate(
				new SendTemplateMessengerRequest(
					templateId: (string) $message->templateId,
					parameters: $message->params,
					receptor: $message->recipient,
					profile: $message->sender,
					localId: $localId,
				)
			)
			: $this->client->messenger->sendSingle(
				new SendSingleMessengerRequest(
					message: (string) $message->body,
					receptor: $message->recipient,
					profile: $message->sender,
					localId: $localId,
				)
			);

		return new SendResult( $response->messageId, $response->statusCode, $response->cost );
	}

	private static function rethrow( AdsefidException $e ): never {
		if ( $e instanceof AdsefidApiException ) {
			$retryable = $e instanceof AdsefidRateLimitException || $e->httpStatusCode >= 500;
			$exception = new GatewayException( $e->name, $e->rawCode, $retryable, $e );
		} else {
			$exception = new GatewayException( $e->getMessage(), 0, $e instanceof AdsefidTransportException, $e );
		}
		throw $exception;
	}
}
