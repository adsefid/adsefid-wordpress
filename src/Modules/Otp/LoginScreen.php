<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Otp;

use Adsefid\WP\Core\Settings\Settings;

/**
 * Where the mobile login form appears: wp-login.php, WooCommerce My Account,
 * the [adsefid_login] shortcode and the "Mobile login" block.
 */
final class LoginScreen {

	public function __construct( private readonly Settings $settings ) {}

	public function register(): void {
		if ( empty( $this->settings->all()['otp']['login'] ) ) {
			return;
		}
		add_action( 'login_form_adsefid-otp', array( $this, 'loginPage' ) );
		add_action( 'login_footer', array( $this, 'loginLink' ) );
		// Hook after the password form because HTML forbids nested <form> elements.
		add_action( 'woocommerce_after_customer_login_form', array( $this, 'echoForm' ) );
		add_shortcode( 'adsefid_login', fn (): string => $this->form() );
		add_action( 'init', array( $this, 'registerBlock' ) );
	}

	public function registerBlock(): void {
		register_block_type(
			ADSEFID_DIR . '/blocks/mobile-login',
			array( 'render_callback' => fn (): string => is_user_logged_in() ? '' : $this->form() )
		);
	}

	public function loginLink(): void {
		global $action;
		if ( 'adsefid-otp' !== $action ) {
			printf( '<p style="text-align:center;margin-top:16px"><a href="%s">%s</a></p>', esc_url( add_query_arg( 'action', 'adsefid-otp', wp_login_url() ) ), esc_html__( 'Log in with your mobile number', 'adsefid' ) );
		}
	}

	public function loginPage(): void {
		login_header( __( 'Log in with a mobile number', 'adsefid' ) );
		echo $this->form( true ); // phpcs:ignore WordPress.Security.EscapeOutput -- built with escaping helpers.
		printf( '<p id="nav"><a href="%s">%s</a></p>', esc_url( wp_login_url() ), esc_html__( 'Log in with a password', 'adsefid' ) );
		login_footer();
		exit;
	}

	public function echoForm(): void {
		echo $this->form(); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function form( bool $bare = false ): string {
		return OtpForm::render( 'login', '', $bare );
	}
}
