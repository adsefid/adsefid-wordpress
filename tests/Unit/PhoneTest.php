<?php
declare(strict_types=1);

namespace Adsefid\WP\Tests\Unit;

use Adsefid\WP\Core\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhoneTest extends TestCase {

	/** @return iterable<string, array{string, ?string}> */
	public static function numbers(): iterable {
		yield 'local'            => array( '09123456789', '989123456789' );
		yield 'international'    => array( '+98 912 345 6789', '989123456789' );
		yield 'double zero'      => array( '00989123456789', '989123456789' );
		yield 'no prefix'        => array( '9123456789', '989123456789' );
		yield 'persian digits'   => array( '۰۹۱۲۳۴۵۶۷۸۹', '989123456789' );
		yield 'arabic digits'    => array( '٠٩١٢٣٤٥٦٧٨٩', '989123456789' );
		yield 'landline'         => array( '02112345678', null );
		yield 'too short'        => array( '0912345', null );
		yield 'garbage'          => array( 'hello', null );
	}

	#[DataProvider( 'numbers' )]
	public function test_normalize( string $input, ?string $expected ): void {
		$this->assertSame( $expected, Phone::normalize( $input ) );
	}

	public function test_display_and_mask(): void {
		$this->assertSame( '09123456789', Phone::display( '989123456789' ) );
		$this->assertSame( '0912***6789', Phone::mask( '989123456789' ) );
	}

	public function test_to_ascii_digits(): void {
		$this->assertSame( '123456', Phone::toAsciiDigits( '۱۲۳۴۵۶' ) );
		$this->assertSame( '789012', Phone::toAsciiDigits( '٧٨٩٠١٢' ) );
	}

	public function test_extract_all_handles_persian_commas_spaces_and_deduplicates(): void {
		$extracted = Phone::extractAll( "+98 912 345 6789، 09123456789\n۰۹۱۲۰۰۰۰۰۰۱ 09120000002 nonsense" );
		$this->assertSame( array( '989123456789', '989120000001', '989120000002' ), $extracted );
	}
}
