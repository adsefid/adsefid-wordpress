<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;

/**
 * Public REST endpoints behind the mobile login form and profile verification.
 * Responses never reveal whether a mobile number belongs to an account.
 */
final class OtpRoutes {

	public function __construct(
		private readonly Settings $settings,
		private readonly OtpService $otp,
	) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			'adsefid/v1',
			'/otp/request',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'request' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'phone'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'purpose' => array(
						'type'    => 'string',
						'enum'    => array( 'login', 'verify' ),
						'default' => 'login',
					),
				),
			)
		);
		register_rest_route(
			'adsefid/v1',
			'/otp/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'verify' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'token'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'code'        => array(
						'type'     => 'string',
						'required' => true,
					),
					'purpose'     => array(
						'type'    => 'string',
						'enum'    => array( 'login', 'verify' ),
						'default' => 'login',
					),
					'remember'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'redirect_to' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	public function request( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$purpose = (string) $request->get_param( 'purpose' );
		if ( ! in_array( $purpose, array( 'login', 'verify' ), true ) ) {
			return new \WP_Error( 'adsefid_invalid_purpose', __( 'Invalid purpose for this code request.', 'adsefid' ), array( 'status' => 400 ) );
		}

		$otpSettings = $this->settings->all()['otp'];
		if ( 'login' === $purpose && empty( $otpSettings['login'] ) ) {
			return new \WP_Error( 'adsefid_login_disabled', __( 'Mobile login is disabled on this site.', 'adsefid' ), array( 'status' => 403 ) );
		}

		$userId = 0;
		$phone  = (string) $request->get_param( 'phone' );
		$send   = true;

		if ( 'verify' === $purpose ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'adsefid_auth', __( 'Log in first.', 'adsefid' ), array( 'status' => 401 ) );
			}
			$userId     = get_current_user_id();
			$normalized = Phone::normalize( $phone );
			if ( null !== $normalized && UserMobile::isOwnedByAnother( $normalized, $userId ) ) {
				return new \WP_Error( 'adsefid_phone_in_use', __( 'Another account already uses this verified mobile number.', 'adsefid' ), array( 'status' => 409 ) );
			}
		} else {
			$normalized = Phone::normalize( $phone );
			if ( null !== $normalized ) {
				$existing = UserMobile::find( $normalized );
				// Avoid paying for SMS when login is requested for an unknown number and registration is closed.
				if ( null === $existing && ! $this->canRegister() ) {
					$send = false;
				}
			}
		}

		$token = $this->otp->issue( $phone, $purpose, OtpService::clientIp(), $userId, $send );
		if ( $token instanceof OtpError ) {
			return new \WP_Error( 'adsefid_' . $token->value, $token->message(), array( 'status' => OtpError::RateLimited === $token || OtpError::Cooldown === $token ? 429 : 400 ) );
		}

		return new \WP_REST_Response(
			array(
				'token'     => $token,
				'ttl'       => OtpService::TTL,
				'resend_in' => OtpService::COOLDOWN,
			)
		);
	}

	public function verify( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$purpose = (string) $request->get_param( 'purpose' );
		if ( ! in_array( $purpose, array( 'login', 'verify' ), true ) ) {
			return new \WP_Error( 'adsefid_invalid_purpose', __( 'Invalid purpose for this code request.', 'adsefid' ), array( 'status' => 400 ) );
		}

		$otpSettings = $this->settings->all()['otp'];
		if ( 'login' === $purpose && empty( $otpSettings['login'] ) ) {
			return new \WP_Error( 'adsefid_login_disabled', __( 'Mobile login is disabled on this site.', 'adsefid' ), array( 'status' => 403 ) );
		}

		$userId = 0;
		if ( 'verify' === $purpose ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'adsefid_auth', __( 'Log in first.', 'adsefid' ), array( 'status' => 401 ) );
			}
			$userId = get_current_user_id();
		}

		$phone = $this->otp->verify( (string) $request->get_param( 'token' ), (string) $request->get_param( 'code' ), $purpose, $userId );
		if ( $phone instanceof OtpError ) {
			return new \WP_Error( 'adsefid_wrong_code', $phone->message(), array( 'status' => 400 ) );
		}

		if ( 'verify' === $purpose ) {
			if ( ! UserMobile::setVerified( $userId, $phone ) ) {
				return new \WP_Error( 'adsefid_phone_in_use', __( 'Another account already uses this verified mobile number.', 'adsefid' ), array( 'status' => 409 ) );
			}
			return new \WP_REST_Response( array( 'verified' => true ) );
		}

		$user = $this->userForLogin( $phone );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( null === $user ) {
			return new \WP_Error( 'adsefid_wrong_code', OtpError::WrongCode->message(), array( 'status' => 400 ) );
		}

		// Do not allow passwordless SMS login to bypass password + 2FA for privileged administrators.
		if ( ! empty( $otpSettings['two_factor'] ) && user_can( $user, 'manage_options' ) ) {
			return new \WP_Error(
				'adsefid_password_required',
				__( 'When two-factor authentication is on, administrators must log in with a password.', 'adsefid' ),
				array( 'status' => 403 )
			);
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, (bool) $request->get_param( 'remember' ) );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		$fallback = user_can( $user, 'edit_posts' ) ? admin_url() : home_url( '/' );
		$target   = (string) $request->get_param( 'redirect_to' );
		return new \WP_REST_Response( array( 'redirect' => '' === $target ? $fallback : wp_validate_redirect( $target, $fallback ) ) );
	}

	private function canRegister(): bool {
		if ( empty( $this->settings->all()['otp']['register'] ) ) {
			return false;
		}
		$wooOpen = class_exists( 'WooCommerce' ) && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
		return (bool) get_option( 'users_can_register' ) || $wooOpen;
	}

	private function userForLogin( string $phone ): \WP_User|\WP_Error|null {
		$user = UserMobile::find( $phone );
		if ( null !== $user || ! $this->canRegister() ) {
			return $user;
		}

		$isWoo    = class_exists( 'WooCommerce' ) && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
		$username = 'm' . $phone;
		$password = wp_generate_password( 24 );
		$id       = wp_insert_user(
			array(
				'user_login' => $username,
				'user_pass'  => $password,
				'role'       => $isWoo ? 'customer' : (string) get_option( 'default_role' ),
			)
		);

		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'adsefid_registration_failed', __( 'We couldn’t create an account for this mobile number.', 'adsefid' ), array( 'status' => 500 ) );
		}
		if ( $isWoo ) {
			do_action( 'woocommerce_created_customer', (int) $id, array( 'user_login' => $username ), true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
		}
		if ( ! UserMobile::setVerified( (int) $id, $phone ) ) {
			return new \WP_Error( 'adsefid_phone_in_use', __( 'Another account already uses this verified mobile number.', 'adsefid' ), array( 'status' => 409 ) );
		}
		return get_user_by( 'id', (int) $id ) ?: null;
	}
}
