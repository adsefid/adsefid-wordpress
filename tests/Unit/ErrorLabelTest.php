<?php
declare(strict_types=1);

namespace Adsefid\WP\Tests\Unit;

use Adsefid\WP\Core\Insights\ErrorLabel;
use Adsefid\WP\Vendor\Adsefid\Sdk\Enums\WebServiceMessageStatus;
use Adsefid\WP\Vendor\Adsefid\Sdk\Enums\WebServiceResponseCode;
use PHPUnit\Framework\TestCase;

final class ErrorLabelTest extends TestCase {

	public function test_labels_use_exact_sdk_names_and_codes(): void {
		foreach ( array_merge( WebServiceMessageStatus::cases(), WebServiceResponseCode::cases() ) as $case ) {
			$this->assertSame( "{$case->name} ({$case->value})", ErrorLabel::for( $case->value ) );
		}
	}

	public function test_unknown_codes_keep_the_api_name_when_available(): void {
		$this->assertSame( 'UNKNOWN_ERROR (-1)', ErrorLabel::for( -1, 'UNKNOWN_ERROR' ) );
		$this->assertSame( 'Unknown (9999)', ErrorLabel::for( 9999 ) );
	}
}
