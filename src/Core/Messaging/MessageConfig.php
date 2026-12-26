<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

/**
 * The saved shape of one notification (WooCommerce status, form, OTP...).
 * Edited by one shared React editor and turned into a Message by `build()`.
 */
final class MessageConfig {

	/**
	 * @param array<string, string> $paramMap Template parameter name => placeholder text, e.g. "{order_number}".
	 */
	public function __construct(
		public readonly bool $enabled = false,
		public readonly Channel $channel = Channel::Sms,
		public readonly string $sender = '',
		public readonly string $templateId = '',
		public readonly array $paramMap = array(),
		public readonly string $body = '',
		public readonly bool $fallbackToSms = false,
	) {}

	public function isTemplate(): bool {
		return '' !== $this->templateId;
	}

	public function isComplete(): bool {
		return '' !== $this->sender && ( $this->isTemplate() || '' !== trim( $this->body ) );
	}

	/**
	 * @param array<string, mixed> $raw
	 */
	public static function fromArray( array $raw ): self {
		$map = array();
		foreach ( is_array( $raw['param_map'] ?? null ) ? $raw['param_map'] : array() as $name => $value ) {
			$key = trim( sanitize_text_field( (string) $name ) );
			if ( '' !== $key ) {
				$map[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		return new self(
			! empty( $raw['enabled'] ),
			Channel::tryFrom( (string) ( $raw['channel'] ?? '' ) ) ?? Channel::Sms,
			sanitize_text_field( (string) ( $raw['sender'] ?? '' ) ),
			sanitize_text_field( (string) ( $raw['template_id'] ?? '' ) ),
			$map,
			sanitize_textarea_field( (string) ( $raw['body'] ?? '' ) ),
			! empty( $raw['fallback_to_sms'] )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'enabled'         => $this->enabled,
			'channel'         => $this->channel->value,
			'sender'          => $this->sender,
			'template_id'     => $this->templateId,
			'param_map'       => $this->paramMap,
			'body'            => $this->body,
			'fallback_to_sms' => $this->fallbackToSms,
		);
	}

	/**
	 * @param array<string, scalar|null> $values        Placeholder values.
	 * @param string                     $smsSender     Sender used if the SMS fallback fires.
	 */
	public function build( string $recipient, array $values, string $smsSender = '' ): Message {
		$fallbackBody = Placeholders::render( $this->body, $values );
		$fallback     = null;
		if ( $this->fallbackToSms && Channel::Messenger === $this->channel && '' !== $smsSender && '' !== trim( $fallbackBody ) ) {
			$fallback = Message::freeform( Channel::Sms, $recipient, $smsSender, $fallbackBody );
		}

		if ( $this->isTemplate() ) {
			$params = array();
			foreach ( $this->paramMap as $name => $source ) {
				$params[ $name ] = Placeholders::render( $source, $values );
			}
			return Message::template( $this->channel, $recipient, $this->sender, $this->templateId, $params, $fallback );
		}

		return Message::freeform( $this->channel, $recipient, $this->sender, $fallbackBody, $fallback );
	}

	/**
	 * Builds a message from already-resolved text/params without re-running placeholder substitution.
	 */
	public function buildPreResolved( string $recipient, string $smsSender = '' ): Message {
		$fallback = null;
		if ( $this->fallbackToSms && Channel::Messenger === $this->channel && '' !== $smsSender && '' !== trim( $this->body ) ) {
			$fallback = Message::freeform( Channel::Sms, $recipient, $smsSender, $this->body );
		}

		if ( $this->isTemplate() ) {
			return Message::template( $this->channel, $recipient, $this->sender, $this->templateId, $this->paramMap, $fallback );
		}

		return Message::freeform( $this->channel, $recipient, $this->sender, $this->body, $fallback );
	}
}
