<?php
declare(strict_types=1);

namespace Adsefid\WP\Tests\Unit;

use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\MessageConfig;
use PHPUnit\Framework\TestCase;

final class MessageConfigTest extends TestCase {

	public function test_is_complete_checks_sender_and_content(): void {
		$this->assertFalse( ( new MessageConfig( enabled: true ) )->isComplete() );
		$this->assertFalse( ( new MessageConfig( enabled: true, sender: '983000:2', body: '   ' ) )->isComplete() );
		$this->assertTrue( ( new MessageConfig( enabled: true, sender: '983000:2', body: 'Hi' ) )->isComplete() );
		$this->assertTrue( ( new MessageConfig( enabled: true, sender: '983000:2', templateId: 'otp' ) )->isComplete() );
	}

	public function test_empty_fallback_body_is_not_attached(): void {
		$config = new MessageConfig(
			enabled: true,
			channel: Channel::Messenger,
			sender: 'profile-1',
			templateId: 'otp',
			paramMap: array( 'orderId' => '{order_number}' ),
			body: '   ',
			fallbackToSms: true,
		);
		$msg = $config->build( '989123456789', array( 'order_number' => '42' ), '983000:2' );
		$this->assertNull( $msg->fallback );
		$this->assertSame( array( 'orderId' => '42' ), $msg->params );
	}

	public function test_build_pre_resolved_preserves_braces(): void {
		$config = new MessageConfig(
			enabled: true,
			channel: Channel::Sms,
			sender: '983000:2',
			body: 'User typed {hello}',
		);
		$msg = $config->buildPreResolved( '989123456789' );
		$this->assertSame( 'User typed {hello}', $msg->body );
	}
}
