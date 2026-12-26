<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Insights;

use Adsefid\WP\Vendor\Adsefid\Sdk\Enums\WebServiceMessageStatus;
use Adsefid\WP\Vendor\Adsefid\Sdk\Enums\WebServiceResponseCode;

final class ErrorLabel {

	public static function for( int $code, string $fallback = 'Unknown' ): string {
		$case = WebServiceMessageStatus::tryFrom( $code ) ?? WebServiceResponseCode::tryFrom( $code );
		return sprintf( '%s (%d)', $case->name ?? $fallback, $code );
	}
}
