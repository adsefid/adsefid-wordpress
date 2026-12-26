<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

/**
 * One outgoing message: a channel, a recipient and either free text or a template.
 *
 * `$sender` is "<line>:<selector>" for SMS and a profile id for Messenger.
 */
final class Message {

	/**
	 * @param array<string, string|int|float> $params Template parameters.
	 */
	private function __construct(
		public readonly Channel $channel,
		public readonly string $recipient,
		public readonly string $sender,
		public readonly ?string $body,
		public readonly ?string $templateId,
		public readonly array $params,
		public readonly ?Message $fallback = null,
	) {}

	public static function freeform( Channel $channel, string $recipient, string $sender, string $body, ?Message $fallback = null ): self {
		return new self( $channel, $recipient, $sender, $body, null, array(), $fallback );
	}

	/**
	 * @param array<string, string|int|float> $params
	 */
	public static function template( Channel $channel, string $recipient, string $sender, string $templateId, array $params, ?Message $fallback = null ): self {
		return new self( $channel, $recipient, $sender, null, $templateId, $params, $fallback );
	}

	public function isTemplate(): bool {
		return null !== $this->templateId;
	}

	/** Returns a copy safe for storing in the message log when sending OTP codes. */
	public function redactedForLog(): self {
		$params = array();
		foreach ( array_keys( $this->params ) as $name ) {
			$params[ $name ] = '[redacted]';
		}
		return new self(
			$this->channel,
			$this->recipient,
			$this->sender,
			null === $this->body ? null : '[redacted]',
			$this->templateId,
			$params,
			$this->fallback?->redactedForLog(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'channel'     => $this->channel->value,
			'recipient'   => $this->recipient,
			'sender'      => $this->sender,
			'body'        => $this->body,
			'template_id' => $this->templateId,
			'params'      => $this->params,
			'fallback'    => $this->fallback?->toArray(),
		);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function fromArray( array $data ): self {
		$fallback = isset( $data['fallback'] ) && is_array( $data['fallback'] ) ? self::fromArray( $data['fallback'] ) : null;
		$params   = isset( $data['params'] ) && is_array( $data['params'] ) ? $data['params'] : array();

		return new self(
			Channel::from( (string) $data['channel'] ),
			(string) $data['recipient'],
			(string) $data['sender'],
			isset( $data['body'] ) ? (string) $data['body'] : null,
			isset( $data['template_id'] ) ? (string) $data['template_id'] : null,
			$params,
			$fallback
		);
	}
}
