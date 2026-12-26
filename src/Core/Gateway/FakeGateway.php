<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Message;

/**
 * Offline gateway for local development (`define( 'ADSEFID_FAKE_GATEWAY', true )`).
 * Every send "succeeds"; the next status lookup reports it delivered.
 */
final class FakeGateway implements Gateway {

	public function send( Message $message, string $localId ): SendResult {
		return new SendResult( 'fake-' . $localId, 1001, 0.0 );
	}

	public function statuses( Channel $channel, array $remoteIds ): array {
		$now = new \DateTimeImmutable();
		return array_map( static fn ( string $id ): StatusUpdate => new StatusUpdate( $id, null, 1002, $now ), $remoteIds );
	}

	public function received( string $lineNumber, ?\DateTimeImmutable $since ): array {
		return array();
	}

	public function account(): Account {
		return new Account(
			__( 'Test account', 'adsefid' ),
			1000.0,
			array(
				array(
					'number'   => '983000',
					'selector' => 2,
					'name'     => __( 'Test line', 'adsefid' ),
					'enabled'  => true,
				),
			),
			array(
				array(
					'id'        => 'fake-profile',
					'name'      => __( 'Test profile', 'adsefid' ),
					'messenger' => __( 'Messengers', 'adsefid' ),
				),
			),
			array(
				array(
					'id'      => 'otp',
					/* translators: %s: verification code placeholder */
					'content' => sprintf( __( 'Your verification code is %s.', 'adsefid' ), '%code%' ),
					'params'  => array( 'code' => 'string' ),
					'state'   => 'approved',
				),
				array(
					'id'      => 'order',
					/* translators: 1: order number placeholder, 2: order status placeholder */
					'content' => sprintf( __( 'Order %1$s status: %2$s', 'adsefid' ), '%order%', '%status%' ),
					'params'  => array(
						'order'  => 'string',
						'status' => 'string',
					),
					'state'   => 'approved',
				),
			)
		);
	}
}
