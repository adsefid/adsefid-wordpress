<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms\GravityForms;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Modules\Forms\FormConfig;
use Adsefid\WP\Modules\Forms\FormNotifier;
use Adsefid\WP\Modules\Forms\SenderChoices;

/**
 * Gravity Forms feed: one feed sends one message when an entry is submitted.
 * Loaded only when Gravity Forms is active.
 */
final class AdsefidFeed extends \GFFeedAddOn {

	/** @var string */
	protected $_version = ADSEFID_VERSION;
	/** @var string */
	protected $_min_gravityforms_version = '2.5';
	/** @var string */
	protected $_slug = 'adsefid';
	/** @var string */
	protected $_path = 'adsefid/adsefid.php';
	/** @var string */
	protected $_full_path = ADSEFID_FILE;
	/** @var string */
	protected $_title = 'Adsefid';
	/** @var string */
	protected $_short_title = 'Adsefid';

	private static ?FormNotifier $notifier   = null;
	private static ?AccountProvider $account = null;
	private static ?self $instance           = null;

	public static function configure( FormNotifier $notifier, AccountProvider $account ): void {
		self::$notifier = $notifier;
		self::$account  = $account;
	}

	/** @return self */
	public static function get_instance() {
		return self::$instance ??= new self();
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function feed_settings_fields() {
		$channel = array(
			array(
				'label' => __( 'SMS', 'adsefid' ),
				'value' => 'sms',
			),
			array(
				'label' => __( 'Messengers', 'adsefid' ),
				'value' => 'messenger',
			),
		);
		$sender = array();
		foreach ( array( 'sms' => __( 'SMS', 'adsefid' ), 'messenger' => __( 'Messengers', 'adsefid' ) ) as $type => $groupLabel ) {
			foreach ( null === self::$account ? array() : SenderChoices::for( self::$account, $type ) as $value => $label ) {
				$sender[] = array(
					'label' => $groupLabel . ' — ' . $label,
					'value' => $value,
				);
			}
		}

		return array(
			array(
				'title'  => __( 'Message', 'adsefid' ),
				'fields' => array(
					array(
						'name'     => 'feedName',
						'label'    => __( 'Name', 'adsefid' ),
						'type'     => 'text',
						'required' => true,
					),
					array(
						'name'    => 'recipient',
						'label'   => __( 'Mobile number', 'adsefid' ),
						'type'    => 'text',
						'tooltip' => __( 'Enter a mobile number or the merge tag for a form field.', 'adsefid' ),
					),
					array(
						'name'    => 'channel',
						'label'   => __( 'Channel', 'adsefid' ),
						'type'    => 'select',
						'choices' => $channel,
					),
					array(
						'name'    => 'sender',
						'label'   => __( 'Sender', 'adsefid' ),
						'type'    => 'select',
						'choices' => $sender,
					),
					array(
						'name'  => 'body',
						'label' => __( 'Message', 'adsefid' ),
						'type'  => 'textarea',
						'class' => 'merge-tag-support mt-position-right',
					),
					array(
						'name'  => 'template_id',
						'label' => __( 'Template ID (optional)', 'adsefid' ),
						'type'  => 'text',
					),
					array(
						'name'    => 'param_lines',
						'label'   => __( 'Template parameters', 'adsefid' ),
						'type'    => 'textarea',
						'class'   => 'merge-tag-support mt-position-right',
						'tooltip' => __( 'One parameter per line, for example code={Name:1}', 'adsefid' ),
					),
					array(
						'name'    => 'fallback_to_sms',
						'label'   => __( 'Fallback', 'adsefid' ),
						'type'    => 'checkbox',
						'choices' => array(
							array(
								'label' => __( 'Send by SMS if delivery via Messenger fails', 'adsefid' ),
								'name'  => 'fallback_to_sms',
							),
						),
					),
				),
			),
		);
	}

	/**
	 * @param array<string, mixed> $feed
	 * @param array<string, mixed> $entry
	 * @param array<string, mixed> $form
	 */
	public function process_feed( $feed, $entry, $form ) {
		if ( null === self::$notifier ) {
			return;
		}
		$meta    = (array) rgar( $feed, 'meta' );
		$resolve = static fn ( string $text ): string => \GFCommon::replace_variables( $text, $form, $entry, false, false, false, 'text' );

		$params = array();
		foreach ( FormConfig::parseParamLines( (string) ( $meta['param_lines'] ?? '' ) ) as $name => $value ) {
			$params[ $name ] = $resolve( $value );
		}
		$config = array(
			'enabled'         => true,
			'channel'         => $meta['channel'] ?? 'sms',
			'sender'          => $meta['sender'] ?? '',
			'body'            => $resolve( (string) ( $meta['body'] ?? '' ) ),
			'template_id'     => $meta['template_id'] ?? '',
			'param_map'       => $params,
			'fallback_to_sms' => ! empty( $meta['fallback_to_sms'] ),
		);

		self::$notifier->notify(
			FormConfig::fromArray(
				array(
					'submitter'   => $config,
					'phone_field' => 'recipient',
				)
			),
			array( 'recipient' => $resolve( (string) ( $meta['recipient'] ?? '' ) ) ),
			(int) $form['id'],
			true
		);
	}
}
