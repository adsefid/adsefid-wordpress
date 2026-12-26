<?php
declare(strict_types=1);

namespace Adsefid\WP\Tests\Unit;

use Adsefid\WP\Core\Messaging\StatusGroup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StatusGroupTest extends TestCase {

	/** @return iterable<string, array{int, StatusGroup}> */
	public static function codes(): iterable {
		yield 'scheduled'       => array( 1000, StatusGroup::Queued );
		yield 'pending approval' => array( 1008, StatusGroup::Queued );
		yield 'sending'         => array( 1001, StatusGroup::Sent );
		yield 'operator'        => array( 1005, StatusGroup::Sent );
		yield 'delivered'       => array( 1002, StatusGroup::Delivered );
		yield 'undelivered'     => array( 1003, StatusGroup::Failed );
		yield 'blacklisted'     => array( 1006, StatusGroup::Failed );
		yield 'api error'       => array( 2022, StatusGroup::Failed );
	}

	#[DataProvider( 'codes' )]
	public function test_group_from_code( int $code, StatusGroup $expected ): void {
		$this->assertSame( $expected, StatusGroup::fromCode( $code ) );
	}

	public function test_final_states(): void {
		$this->assertTrue( StatusGroup::Delivered->isFinal() );
		$this->assertTrue( StatusGroup::Failed->isFinal() );
		$this->assertFalse( StatusGroup::Sent->isFinal() );
	}
}
