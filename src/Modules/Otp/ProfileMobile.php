<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Support\Phone;

/**
 * Mobile number field on the user profile, with inline verification.
 */
final class ProfileMobile {

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'show_user_profile', array( $this, 'field' ) );
		add_action( 'edit_user_profile', array( $this, 'field' ) );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	public function assets( string $hook ): void {
		if ( in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
			wp_enqueue_style( 'adsefid-otp', plugins_url( 'assets/otp.css', ADSEFID_FILE ), array(), ADSEFID_VERSION );
		}
	}

	public function field( \WP_User $user ): void {
		$phone    = UserMobile::get( $user->ID );
		$verified = UserMobile::isVerified( $user->ID );
		?>
		<h2><?php esc_html_e( 'Mobile number', 'adsefid' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="adsefid_mobile"><?php esc_html_e( 'Mobile', 'adsefid' ); ?></label></th>
				<td>
					<?php wp_nonce_field( 'adsefid_profile_' . $user->ID, 'adsefid_profile_nonce' ); ?>
					<input type="tel" dir="ltr" name="adsefid_mobile" id="adsefid_mobile" class="regular-text" value="<?php echo esc_attr( null === $phone ? '' : Phone::display( $phone ) ); ?>" placeholder="09120000000">
					<?php if ( null !== $phone ) : ?>
						<span class="description"><?php echo $verified ? esc_html__( 'Verified', 'adsefid' ) : esc_html__( 'Not verified', 'adsefid' ); ?></span>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'You can only log in with a verified number. Save your changes, then verify the number in your profile.', 'adsefid' ); ?></p>
					<?php if ( get_current_user_id() === $user->ID && null !== $phone && ! $verified ) : ?>
						<div style="margin-top:8px"><?php echo OtpForm::render( 'verify', Phone::display( $phone ), true, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	public function save( int $userId ): void {
		if ( ! current_user_can( 'edit_user', $userId ) || ! isset( $_POST['adsefid_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adsefid_profile_nonce'] ) ), 'adsefid_profile_' . $userId ) ) {
			return;
		}
		$raw   = isset( $_POST['adsefid_mobile'] ) ? sanitize_text_field( wp_unslash( $_POST['adsefid_mobile'] ) ) : '';
		$phone = Phone::normalize( $raw );
		if ( null === $phone ) {
			delete_user_meta( $userId, UserMobile::META );
			delete_user_meta( $userId, UserMobile::META_VERIFIED );
			return;
		}
		UserMobile::set( $userId, $phone );
	}
}
