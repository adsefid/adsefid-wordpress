<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms\Elementor;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Modules\Forms\FormConfig;
use Adsefid\WP\Modules\Forms\FormNotifier;
use Adsefid\WP\Modules\Forms\SenderChoices;
use Elementor\Controls_Manager;
use ElementorPro\Modules\Forms\Classes\Action_Base;

/**
 * Elementor Pro form action. Loaded only when Elementor Pro is active.
 */
final class AdsefidAction extends Action_Base {

	public function __construct(
		private readonly FormNotifier $notifier,
		private readonly AccountProvider $account,
	) {}

	public function get_name() {
		return 'adsefid';
	}

	public function get_label() {
		return esc_html__( 'Adsefid', 'adsefid' );
	}

	public function register_settings_section( $widget ) {
		$senders = array();
		foreach ( array( 'sms' => __( 'SMS', 'adsefid' ), 'messenger' => __( 'Messengers', 'adsefid' ) ) as $channel => $groupLabel ) {
			foreach ( SenderChoices::for( $this->account, $channel ) as $value => $label ) {
				$senders[ $value ] = $groupLabel . ' — ' . $label;
			}
		}

		$widget->start_controls_section(
			'section_adsefid',
			array(
				'label'     => esc_html__( 'Adsefid', 'adsefid' ),
				'condition' => array( 'submit_actions' => $this->get_name() ),
			)
		);
		$widget->add_control(
			'adsefid_channel',
			array(
				'label'   => esc_html__( 'Channel', 'adsefid' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'sms',
				'options' => array(
					'sms'       => esc_html__( 'SMS', 'adsefid' ),
					'messenger' => esc_html__( 'Messengers', 'adsefid' ),
				),
			)
		);
		$widget->add_control(
			'adsefid_sender',
			array(
				'label'   => esc_html__( 'Sender', 'adsefid' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $senders,
			)
		);
		$widget->add_control(
			'adsefid_phone_field',
			array(
				'label' => esc_html__( 'Mobile number field ID', 'adsefid' ),
				'type'  => Controls_Manager::TEXT,
			)
		);
		$widget->add_control(
			'adsefid_body',
			array(
				'label'       => esc_html__( 'Message to the submitter', 'adsefid' ),
				'type'        => Controls_Manager::TEXTAREA,
				'description' => esc_html__( 'Put field IDs in braces, as in {name}.', 'adsefid' ),
			)
		);
		$widget->add_control(
			'adsefid_template_id',
			array(
				'label'   => esc_html__( 'Template (optional)', 'adsefid' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array( '' => esc_html__( 'None', 'adsefid' ) ) + SenderChoices::templates( $this->account ),
			)
		);
		$widget->add_control(
			'adsefid_params',
			array(
				'label'       => esc_html__( 'Template parameters', 'adsefid' ),
				'type'        => Controls_Manager::TEXTAREA,
				'description' => esc_html__( 'One parameter per line, for example code={name}', 'adsefid' ),
			)
		);
		$widget->add_control(
			'adsefid_admin_phones',
			array(
				'label'       => esc_html__( 'Also notify the site admin', 'adsefid' ),
				'type'        => Controls_Manager::TEXT,
				'description' => esc_html__( 'Separate admin numbers with commas. Each number gets the same message.', 'adsefid' ),
			)
		);
		$widget->add_control(
			'adsefid_fallback_to_sms',
			array(
				'label'        => esc_html__( 'Send by SMS if delivery via Messenger fails', 'adsefid' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$widget->end_controls_section();
	}

	public function on_export( $element ) {
		return $element;
	}

	public function run( $record, $ajax_handler ) {
		$s      = (array) $record->get( 'form_settings' );
		$values = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$values[ $id ] = (string) ( $field['value'] ?? '' );
		}

		$message = array(
			'enabled'         => true,
			'channel'         => $s['adsefid_channel'] ?? 'sms',
			'sender'          => $s['adsefid_sender'] ?? '',
			'body'            => $s['adsefid_body'] ?? '',
			'template_id'     => $s['adsefid_template_id'] ?? '',
			'param_map'       => FormConfig::parseParamLines( (string) ( $s['adsefid_params'] ?? '' ) ),
			'fallback_to_sms' => 'yes' === ( $s['adsefid_fallback_to_sms'] ?? '' ),
		);

		$rawId  = (string) ( $s['id'] ?? '' );
		$formId = ctype_digit( $rawId ) ? (int) $rawId : 0;

		$this->notifier->notify(
			FormConfig::fromArray(
				array(
					'admin'        => $message,
					'admin_phones' => $s['adsefid_admin_phones'] ?? '',
					'submitter'    => $message,
					'phone_field'  => $s['adsefid_phone_field'] ?? '',
				)
			),
			$values,
			$formId
		);
	}
}
