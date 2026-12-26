<?php
declare(strict_types=1);

namespace Adsefid\WP\Tests\Unit;

use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Message;
use PHPUnit\Framework\TestCase;

final class MessageTest extends TestCase {

	public function test_freeform_round_trip_with_fallback(): void {
		$fallback = Message::freeform( Channel::Sms, '989123456789', '983000:2', 'hi' );
		$message  = Message::freeform( Channel::Messenger, '989123456789', 'profile-1', 'hi', $fallback );

		$copy = Message::fromArray( json_decode( (string) json_encode( $message->toArray() ), true ) );

		$this->assertEquals( $message, $copy );
		$this->assertFalse( $copy->isTemplate() );
		$this->assertSame( Channel::Sms, $copy->fallback?->channel );
	}

	public function test_template_round_trip(): void {
		$message = Message::template( Channel::Sms, '989123456789', '983000:2', 'otp', array( 'code' => '123456' ) );
		$copy    = Message::fromArray( $message->toArray() );

		$this->assertTrue( $copy->isTemplate() );
		$this->assertSame( array( 'code' => '123456' ), $copy->params );
	}

	public function test_redacted_for_log_strips_secrets_and_fallback(): void {
		$fallback = Message::freeform( Channel::Sms, '989123456789', '983000:2', 'Code 123456' );
		$message  = Message::template( Channel::Messenger, '989123456789', 'profile-1', 'otp', array( 'code' => '123456' ), $fallback );

		$redacted = $message->redactedForLog();
		$this->assertSame( array( 'code' => '[redacted]' ), $redacted->params );
		$this->assertSame( '[redacted]', $redacted->fallback?->body );
		$this->assertSame( '123456', $message->params['code'] );
	}
}
