<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

enum OtpError: string {
	case InvalidPhone  = 'invalid_phone';
	case Cooldown      = 'cooldown';
	case RateLimited   = 'rate_limited';
	case NotConfigured = 'not_configured';
	case SendFailed    = 'send_failed';
	case WrongCode     = 'wrong_code';

	public function message(): string {
		return match ( $this ) {
			self::InvalidPhone  => __( 'Enter a valid mobile number, such as 09120000000.', 'adsefid' ),
			self::Cooldown      => __( 'Wait one minute before requesting another code.', 'adsefid' ),
			self::RateLimited   => __( 'Too many attempts. Try again later.', 'adsefid' ),
			self::NotConfigured => __( 'Mobile login is not set up on this site.', 'adsefid' ),
			self::SendFailed    => __( 'We couldn’t send the code. Try again in a moment.', 'adsefid' ),
			self::WrongCode     => __( 'The code is incorrect or has expired.', 'adsefid' ),
		};
	}
}
