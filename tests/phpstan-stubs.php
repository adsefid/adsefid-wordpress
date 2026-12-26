<?php
/**
 * Minimal stubs for optional third-party integrations analyzed by PHPStan.
 *
 * @package Adsefid
 */

// phpcs:ignoreFile

namespace {
	class WPCF7_ContactForm {
		public function id(): int {
			return 0;
		}
		public function title(): string {
			return '';
		}
	}

	class WPCF7_Submission {
		public static function get_instance(): ?self {
			return null;
		}
		/** @return array<string, mixed> */
		public function get_posted_data(): array {
			return array();
		}
	}

	class GFForms {
		public static function include_feed_addon_framework(): void {}
	}

	class GFAddOn {
		public static function register( string $class ): void {}
	}

	class GFFeedAddOn extends GFAddOn {
		protected $_version                  = '';
		protected $_min_gravityforms_version = '';
		protected $_slug                     = '';
		protected $_path                     = '';
		protected $_full_path                = '';
		protected $_title                    = '';
		protected $_short_title              = '';
		/** @return list<array<string, mixed>> */
		public function feed_settings_fields() {
			return array();
		}
		/**
		 * @param array<string, mixed> $feed
		 * @param array<string, mixed> $entry
		 * @param array<string, mixed> $form
		 * @return mixed
		 */
		public function process_feed( $feed, $entry, $form ) {
			return null;
		}
	}

	class GFCommon {
		/**
		 * @param string               $text
		 * @param array<string, mixed> $form
		 * @param array<string, mixed> $entry
		 */
		public static function replace_variables( $text, $form, $entry = array(), $url_encode = false, $esc_html = true, $nl2br = true, $format = 'html' ): string {
			return '';
		}
	}

	/**
	 * @param array<string, mixed>|object $array
	 * @param string                      $prop
	 * @param mixed                       $default
	 * @return mixed
	 */
	function rgar( $array, $prop, $default = null ) {
		return $default;
	}

	class Two_Factor_Provider {
		/** @return string */
		public function get_label() {
			return '';
		}
		/**
		 * @param \WP_User $user
		 * @return bool
		 */
		public function is_available_for_user( $user ) {
			return false;
		}
		/**
		 * @param \WP_User $user
		 * @return bool
		 */
		public function pre_process_authentication( $user ) {
			return false;
		}
		/**
		 * @param \WP_User $user
		 * @return void
		 */
		public function authentication_page( $user ) {}
		/**
		 * @param \WP_User $user
		 * @return bool
		 */
		public function validate_authentication( $user ) {
			return false;
		}
	}

	class Two_Factor_Core {
		/**
		 * @param \WP_User $user
		 * @param string   $error_msg
		 * @param string   $provider
		 */
		public static function login_html( $user, $error_msg = '', $provider = '' ): void {}
	}
}

namespace Elementor {
	class Controls_Manager {
		public const SELECT   = 'select';
		public const TEXT     = 'text';
		public const TEXTAREA = 'textarea';
		public const SWITCHER = 'switcher';
	}
}

namespace ElementorPro\Modules\Forms\Classes {
	abstract class Action_Base {
		/** @return string */
		abstract public function get_name();
		/** @return string */
		abstract public function get_label();
		/**
		 * @param mixed $widget
		 * @return void
		 */
		abstract public function register_settings_section( $widget );
		/**
		 * @param mixed $element
		 * @return mixed
		 */
		abstract public function on_export( $element );
		/**
		 * @param mixed $record
		 * @param mixed $ajax_handler
		 * @return void
		 */
		abstract public function run( $record, $ajax_handler );
	}
}
