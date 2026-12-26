<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

/**
 * Provider for the "Two Factor" plugin. Loaded only when that plugin is active.
 */
final class TwoFactorProvider extends \Two_Factor_Provider {

	private const TOKEN_META = 'adsefid_2fa_token';

	public function get_label() {
		return _x( 'Mobile verification code (Adsefid)', 'Two Factor provider label', 'adsefid' );
	}

	public function is_available_for_user( $user ) {
		return UserMobile::isVerified( $user->ID );
	}

	public function pre_process_authentication( $user ) {
		if ( isset( $_POST['adsefid_2fa_resend'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified by Two Factor core.
			$this->ensureToken( $user, true );
			return true;
		}
		return false;
	}

	public function authentication_page( $user ) {
		require_once ABSPATH . '/wp-admin/includes/template.php';
		$this->ensureToken( $user, false );
		?>
		<p><?php esc_html_e( 'We sent a verification code to your mobile number.', 'adsefid' ); ?></p>
		<p>
			<label for="authcode"><?php esc_html_e( 'Verification code', 'adsefid' ); ?></label>
			<input type="text" name="authcode" id="authcode" class="input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" autofocus>
		</p>
		<?php
		submit_button( __( 'Log in', 'adsefid' ) );
		?>
		<p>
			<button type="submit" name="adsefid_2fa_resend" value="1" class="button"><?php esc_html_e( 'Resend code', 'adsefid' ); ?></button>
		</p>
		<?php
	}

	public function validate_authentication( $user ) {
		$token = (string) get_user_meta( $user->ID, self::TOKEN_META, true );
		$code  = isset( $_POST['authcode'] ) ? sanitize_text_field( wp_unslash( $_POST['authcode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified by Two Factor core.
		if ( '' === $token || null === TwoFactor::$otp ) {
			return false;
		}
		$result = TwoFactor::$otp->verify( $token, $code, '2fa', $user->ID );
		if ( is_string( $result ) && UserMobile::get( $user->ID ) === $result ) {
			delete_user_meta( $user->ID, self::TOKEN_META );
			return true;
		}
		if ( ! TwoFactor::$otp->isTokenActive( $token ) ) {
			delete_user_meta( $user->ID, self::TOKEN_META );
		}
		return false;
	}

	private function ensureToken( \WP_User $user, bool $forceResend ): void {
		$phone = UserMobile::get( $user->ID );
		if ( null === $phone || null === TwoFactor::$otp ) {
			return;
		}
		$existing = (string) get_user_meta( $user->ID, self::TOKEN_META, true );
		if ( ! $forceResend && '' !== $existing && TwoFactor::$otp->isTokenActive( $existing ) ) {
			return;
		}
		$token = TwoFactor::$otp->issue( $phone, '2fa', OtpService::clientIp(), $user->ID );
		if ( is_string( $token ) ) {
			update_user_meta( $user->ID, self::TOKEN_META, $token );
		} elseif ( OtpError::Cooldown !== $token ) {
			delete_user_meta( $user->ID, self::TOKEN_META );
		}
	}
}
