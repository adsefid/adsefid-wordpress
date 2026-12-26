<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

/**
 * Markup and assets of the two-step "mobile number, then code" form.
 */
final class OtpForm {

	public static function render( string $purpose, string $phone = '', bool $bare = false, bool $embedded = false ): string {
		$assetFile = ADSEFID_DIR . '/build/otp.asset.php';
		$asset     = is_readable( $assetFile ) ? require $assetFile : array(
			'dependencies' => array(),
			'version'      => ADSEFID_VERSION,
		);
		wp_enqueue_script( 'adsefid-otp', plugins_url( 'build/otp.js', ADSEFID_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'adsefid-otp', plugins_url( 'assets/otp.css', ADSEFID_FILE ), array(), ADSEFID_VERSION );
		wp_localize_script(
			'adsefid-otp',
			'adsefidOtp',
			array(
				'root'  => esc_url_raw( rest_url( 'adsefid/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'sending'  => __( 'Sending…', 'adsefid' ),
					'checking' => __( 'Checking…', 'adsefid' ),
					'resend'   => __( 'Resend code', 'adsefid' ),
					/* translators: %d: seconds until the code can be requested again */
					'wait'     => __( 'Resend code in %d s', 'adsefid' ),
					'error'    => __( 'Something went wrong. Try again.', 'adsefid' ),
				),
			)
		);

		$redirect = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$phoneId  = wp_unique_id( 'adsefid-phone-' );
		$codeId   = wp_unique_id( 'adsefid-code-' );

		ob_start();
		?>
		<<?php echo $embedded ? 'div' : 'form'; ?> class="adsefid-otp<?php echo $bare || $embedded ? ' adsefid-otp--bare' : ''; ?>" data-adsefid-otp data-purpose="<?php echo esc_attr( $purpose ); ?>" data-verify-label="<?php echo esc_attr( 'verify' === $purpose ? __( 'Verify', 'adsefid' ) : __( 'Log in', 'adsefid' ) ); ?>" data-redirect="<?php echo esc_attr( $redirect ); ?>"<?php echo $embedded ? '' : ' novalidate'; ?>>
			<?php if ( $embedded ) : ?>
			<input name="phone" type="hidden" value="<?php echo esc_attr( $phone ); ?>">
			<span data-step="phone" hidden></span>
			<?php else : ?>
			<p class="adsefid-otp__step" data-step="phone">
				<label for="<?php echo esc_attr( $phoneId ); ?>"><?php esc_html_e( 'Mobile number', 'adsefid' ); ?></label>
				<input id="<?php echo esc_attr( $phoneId ); ?>" name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" placeholder="09120000000" class="input" value="<?php echo esc_attr( $phone ); ?>">
			</p>
			<?php endif; ?>
			<p class="adsefid-otp__step" data-step="code" hidden>
				<label for="<?php echo esc_attr( $codeId ); ?>"><?php esc_html_e( 'Verification code', 'adsefid' ); ?></label>
				<input id="<?php echo esc_attr( $codeId ); ?>" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" class="input">
			</p>
			<p class="adsefid-otp__error" role="alert" aria-live="polite" data-error></p>
			<p class="adsefid-otp__actions">
				<button type="<?php echo $embedded ? 'button' : 'submit'; ?>" class="button button-primary<?php echo $embedded ? '' : ' button-large'; ?>" data-submit><?php esc_html_e( 'Send code', 'adsefid' ); ?></button>
				<button type="button" class="button<?php echo $embedded ? '' : ' button-large'; ?>" data-resend hidden></button>
				<?php if ( ! $embedded ) : ?>
				<button type="button" class="button-link" data-change-phone hidden><?php esc_html_e( 'Change number', 'adsefid' ); ?></button>
				<?php endif; ?>
			</p>
		</<?php echo $embedded ? 'div' : 'form'; ?>>
		<?php
		return (string) ob_get_clean();
	}
}
