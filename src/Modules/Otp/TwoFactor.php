<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Settings\Settings;

/**
 * Second factor by mobile code. Uses the "Two Factor" plugin when it is active,
 * otherwise a small built-in step after the password check.
 */
final class TwoFactor {

	private const PENDING = 'adsefid_2fa_';
	private const COOKIE  = 'adsefid_2fa_key';

	public static ?OtpService $otp = null;

	public function __construct(
		private readonly Settings $settings,
		private readonly OtpService $service,
	) {}

	public function register(): void {
		if ( empty( $this->settings->all()['otp']['two_factor'] ) ) {
			return;
		}
		self::$otp = $this->service;

		if ( class_exists( 'Two_Factor_Core' ) ) {
			add_filter(
				'two_factor_providers',
				static function ( array $providers ): array {
					$providers[ TwoFactorProvider::class ] = ADSEFID_DIR . '/src/Modules/Otp/TwoFactorProvider.php';
					return $providers;
				}
			);
			return;
		}

		add_filter( 'authenticate', array( $this, 'interrupt' ), 99 );
		add_action( 'login_form_adsefid-2fa', array( $this, 'page' ) );
	}

	/**
	 * After a correct password, hold the login until the mobile code is entered.
	 *
	 * @param mixed $user
	 * @return mixed
	 */
	public function interrupt( $user ) {
		if ( ! $user instanceof \WP_User || ! UserMobile::isVerified( $user->ID ) ) {
			return $user;
		}
		// Skip non-interactive authentication contexts (CLI, REST, XML-RPC, Application Passwords).
		if (
			( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| ( function_exists( 'wp_is_application_passwords_request' ) && wp_is_application_passwords_request() )
		) {
			return $user;
		}

		$phone = (string) UserMobile::get( $user->ID );
		$token = $this->service->issue( $phone, '2fa', OtpService::clientIp(), $user->ID );
		if ( OtpError::Cooldown === $token ) {
			$active = $this->service->activeToken( $phone, '2fa', $user->ID );
			$token  = null !== $active ? $active : '';
		} elseif ( $token instanceof OtpError ) {
			return new \WP_Error( 'adsefid_2fa', $token->message() );
		}

		$key = wp_generate_password( 32, false );
		set_transient(
			self::PENDING . $key,
			array(
				'user'     => $user->ID,
				'token'    => $token,
				'remember' => ! empty( $_POST['rememberme'] ), // phpcs:ignore WordPress.Security.NonceVerification
				'redirect' => isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			),
			10 * MINUTE_IN_SECONDS
		);
		self::setChallengeCookie( $key );
		wp_safe_redirect( add_query_arg( 'action', 'adsefid-2fa', wp_login_url() ) );
		exit;
	}

	public function page(): void {
		$key = '';
		if ( isset( $_POST['adsefid_2fa_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$key = sanitize_text_field( wp_unslash( $_POST['adsefid_2fa_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			$key = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}

		$pending = '' === $key ? false : get_transient( self::PENDING . $key );
		if ( ! is_array( $pending ) ) {
			self::clearChallengeCookie();
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$error  = '';
		$notice = '';
		$userId = (int) $pending['user'];
		$phone  = (string) UserMobile::get( $userId );

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- the secret key is the credential.
			if ( isset( $_POST['adsefid_2fa_resend'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$newToken = $this->service->issue( $phone, '2fa', OtpService::clientIp(), $userId );
				if ( is_string( $newToken ) ) {
					$pending['token'] = $newToken;
					set_transient( self::PENDING . $key, $pending, 10 * MINUTE_IN_SECONDS );
					$notice = __( 'A new verification code was sent.', 'adsefid' );
				} else {
					$error = $newToken->message();
				}
			} else {
				$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$result = $this->service->verify( (string) $pending['token'], $code, '2fa', $userId );
				if ( is_string( $result ) && $phone === $result ) {
					delete_transient( self::PENDING . $key );
					self::clearChallengeCookie();
					wp_set_auth_cookie( $userId, (bool) $pending['remember'] );
					$user = get_user_by( 'id', $userId );
					if ( $user ) {
						do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
					}
					wp_safe_redirect( '' === (string) $pending['redirect'] ? admin_url() : wp_validate_redirect( (string) $pending['redirect'], admin_url() ) );
					exit;
				}
				$error = OtpError::WrongCode->message();
			}
		}

		$banner = '';
		if ( '' !== $error ) {
			$banner = '<div id="login_error">' . esc_html( $error ) . '</div>';
		} elseif ( '' !== $notice ) {
			$banner = '<p class="message">' . esc_html( $notice ) . '</p>';
		}
		login_header( __( 'Verification code', 'adsefid' ), $banner );
		?>
		<form method="post" action="<?php echo esc_url( add_query_arg( 'action', 'adsefid-2fa', wp_login_url() ) ); ?>">
			<input type="hidden" name="adsefid_2fa_key" value="<?php echo esc_attr( $key ); ?>">
			<p><?php esc_html_e( 'We sent a verification code to your mobile number.', 'adsefid' ); ?></p>
			<p>
				<label for="code"><?php esc_html_e( 'Verification code', 'adsefid' ); ?></label>
				<input type="text" name="code" id="code" class="input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" autofocus>
			</p>
			<p class="submit">
				<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Log in', 'adsefid' ); ?></button>
				<button type="submit" name="adsefid_2fa_resend" value="1" class="button button-large"><?php esc_html_e( 'Resend code', 'adsefid' ); ?></button>
			</p>
		</form>
		<?php
		login_footer();
		exit;
	}

	private static function setChallengeCookie( string $key ): void {
		setcookie(
			self::COOKIE,
			$key,
			array(
				'expires'  => time() + 10 * MINUTE_IN_SECONDS,
				'path'     => SITECOOKIEPATH,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	private static function clearChallengeCookie(): void {
		setcookie(
			self::COOKIE,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => SITECOOKIEPATH,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
