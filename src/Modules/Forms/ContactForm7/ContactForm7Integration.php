<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms\ContactForm7;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Modules\Forms\FormConfig;
use Adsefid\WP\Modules\Forms\FormNotifier;
use Adsefid\WP\Modules\Forms\SenderChoices;

/**
 * Adds an "Adsefid" tab to each Contact Form 7 form.
 */
final class ContactForm7Integration {

	private const META = '_adsefid';

	public function __construct(
		private readonly FormNotifier $notifier,
		private readonly AccountProvider $account,
	) {}

	public function register(): void {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			return;
		}
		add_filter( 'wpcf7_editor_panels', array( $this, 'panel' ) );
		add_action( 'wpcf7_save_contact_form', array( $this, 'save' ) );
		add_action( 'wpcf7_mail_sent', array( $this, 'send' ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $panels
	 * @return array<string, array<string, mixed>>
	 */
	public function panel( array $panels ): array {
		$panels['adsefid'] = array(
			'title'    => __( 'Adsefid', 'adsefid' ),
			'callback' => array( $this, 'renderPanel' ),
		);
		return $panels;
	}

	public function renderPanel( \WPCF7_ContactForm $form ): void {
		$config = FormConfig::fromArray( (array) get_post_meta( $form->id(), self::META, true ) );
		wp_nonce_field( 'adsefid_cf7_save', 'adsefid_cf7_nonce' );
		echo '<input type="hidden" name="adsefid_present" value="1">';
		echo '<h2>' . esc_html__( 'Adsefid alerts', 'adsefid' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Put form field names in braces, as in {your-name}. For templates, enter one parameter per line, such as code={your-name}.', 'adsefid' ) . '</p>';

		$this->block( 'admin', __( 'Notify the site admin', 'adsefid' ), $config->admin, array( 'admin_phones' => array( __( 'Admin mobile numbers (separate with commas)', 'adsefid' ), $config->adminPhones ) ) );
		$this->block( 'submitter', __( 'Notify the person who submitted the form', 'adsefid' ), $config->submitter, array( 'phone_field' => array( __( 'Mobile number field', 'adsefid' ), $config->phoneField ) ) );
	}

	/**
	 * @param array<string, array{0: string, 1: string}> $extra
	 */
	private function block( string $key, string $title, \Adsefid\WP\Core\Messaging\MessageConfig $c, array $extra ): void {
		$name = static fn ( string $field ): string => 'adsefid[' . $key . '][' . $field . ']';
		?>
		<fieldset style="margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff">
			<legend><strong><?php echo esc_html( $title ); ?></strong></legend>
			<p><label><input type="checkbox" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="1" <?php checked( $c->enabled ); ?>> <?php esc_html_e( 'Enabled', 'adsefid' ); ?></label></p>
			<?php foreach ( $extra as $field => $def ) : ?>
				<p><label><?php echo esc_html( $def[0] ); ?><br><input type="text" class="large-text" dir="ltr" name="adsefid[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $def[1] ); ?>"></label></p>
			<?php endforeach; ?>
			<p><label><?php esc_html_e( 'Channel', 'adsefid' ); ?>
				<select name="<?php echo esc_attr( $name( 'channel' ) ); ?>">
					<option value="sms" <?php selected( 'sms', $c->channel->value ); ?>><?php esc_html_e( 'SMS', 'adsefid' ); ?></option>
					<option value="messenger" <?php selected( 'messenger', $c->channel->value ); ?>><?php esc_html_e( 'Messengers', 'adsefid' ); ?></option>
				</select></label>
			</p>
			<p><label><?php esc_html_e( 'Sender', 'adsefid' ); ?>
				<select name="<?php echo esc_attr( $name( 'sender' ) ); ?>">
					<optgroup label="<?php esc_attr_e( 'SMS', 'adsefid' ); ?>">
						<?php foreach ( SenderChoices::for( $this->account, 'sms' ) as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $c->sender ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</optgroup>
					<optgroup label="<?php esc_attr_e( 'Messengers', 'adsefid' ); ?>">
						<?php foreach ( SenderChoices::for( $this->account, 'messenger' ) as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $c->sender ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				</select></label>
			</p>
			<p><label><?php esc_html_e( 'Message', 'adsefid' ); ?><br><textarea class="large-text" rows="3" name="<?php echo esc_attr( $name( 'body' ) ); ?>"><?php echo esc_textarea( $c->body ); ?></textarea></label></p>
			<p><label><?php esc_html_e( 'Template (optional, overrides the message text)', 'adsefid' ); ?>
				<select name="<?php echo esc_attr( $name( 'template_id' ) ); ?>">
					<option value=""><?php esc_html_e( 'None', 'adsefid' ); ?></option>
					<?php foreach ( SenderChoices::templates( $this->account ) as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $c->templateId ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label>
			</p>
			<p><label><?php esc_html_e( 'Template parameters', 'adsefid' ); ?><br><textarea class="large-text code" dir="ltr" rows="2" name="<?php echo esc_attr( $name( 'param_lines' ) ); ?>"><?php echo esc_textarea( FormConfig::paramLines( $c->paramMap ) ); ?></textarea></label></p>
			<p><label><input type="checkbox" name="<?php echo esc_attr( $name( 'fallback_to_sms' ) ); ?>" value="1" <?php checked( $c->fallbackToSms ); ?>> <?php esc_html_e( 'Send by SMS if delivery via Messenger fails', 'adsefid' ); ?></label></p>
		</fieldset>
		<?php
	}

	public function save( \WPCF7_ContactForm $form ): void {
		if ( ! isset( $_POST['adsefid_present'], $_POST['adsefid_cf7_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adsefid_cf7_nonce'] ) ), 'adsefid_cf7_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'wpcf7_edit_contact_form', $form->id() ) ) {
			return;
		}
		$raw = isset( $_POST['adsefid'] ) ? wp_unslash( (array) $_POST['adsefid'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by FormConfig::fromArray().
		foreach ( array( 'admin', 'submitter' ) as $key ) {
			if ( isset( $raw[ $key ]['param_lines'] ) ) {
				$raw[ $key ]['param_map'] = FormConfig::parseParamLines( (string) $raw[ $key ]['param_lines'] );
			}
		}
		update_post_meta( $form->id(), self::META, FormConfig::fromArray( $raw )->toArray() );
	}

	public function send( \WPCF7_ContactForm $form ): void {
		$submission = \WPCF7_Submission::get_instance();
		if ( null === $submission ) {
			return;
		}
		$values = array( 'form_title' => $form->title() );
		foreach ( $submission->get_posted_data() as $name => $value ) {
			$values[ $name ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		$this->notifier->notify( FormConfig::fromArray( (array) get_post_meta( $form->id(), self::META, true ) ), $values, $form->id() );
	}
}
