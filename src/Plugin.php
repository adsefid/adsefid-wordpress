<?php
declare(strict_types=1);

namespace Adsefid\WP;

use Adsefid\WP\Core\Abilities\Abilities;
use Adsefid\WP\Core\Admin\Admin;
use Adsefid\WP\Core\Database\Schema;
use Adsefid\WP\Core\Delivery\DeliveryTracker;
use Adsefid\WP\Core\Delivery\InboxRepository;
use Adsefid\WP\Core\Delivery\Poller;
use Adsefid\WP\Core\Delivery\WebhookController;
use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Core\Gateway\FakeGateway;
use Adsefid\WP\Core\Gateway\Gateway;
use Adsefid\WP\Core\Gateway\SdkGateway;
use Adsefid\WP\Core\Gateway\UnconfiguredGateway;
use Adsefid\WP\Core\Insights\StatsService;
use Adsefid\WP\Core\Messaging\BulkSender;
use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Privacy\Privacy;
use Adsefid\WP\Core\Rest\RestApi;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Modules\Forms\FormsModule;
use Adsefid\WP\Modules\Module;
use Adsefid\WP\Modules\Otp\OtpModule;
use Adsefid\WP\Modules\WooCommerce\WooCommerceModule;
use Adsefid\WP\Vendor\Adsefid\Sdk\Exceptions\AdsefidValidationException;

/**
 * Composition root: builds the shared services once and registers enabled modules.
 */
final class Plugin {

	public static function boot(): void {
		( new self() )->run();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( Privacy::CLEANUP_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Poller::HOOK, array(), 'adsefid' );
		}
	}

	private function run(): void {
		Schema::maybeUpgrade();

		$settings   = new Settings();
		$gateway    = self::makeGateway( $settings );
		$account    = new AccountProvider( $gateway );
		$messages   = new MessageRepository();
		$inbox      = new InboxRepository();
		$dispatcher = new Dispatcher( $gateway, $messages );
		$tracker    = new DeliveryTracker( $messages, $dispatcher );
		$bulkSender = new BulkSender( $dispatcher );

		$dispatcher->register();
		$bulkSender->register();
		( new Poller( $settings, $gateway, $account, $messages, $tracker, $inbox ) )->register();
		( new WebhookController( $settings, $tracker, $inbox ) )->register();
		( new RestApi( $settings, $account, $messages, $inbox, new StatsService( $messages ), $bulkSender ) )->register();
		( new Admin() )->register();
		( new Abilities( $dispatcher, $account, new StatsService( $messages ), $settings ) )->register();
		( new Privacy( $messages, $inbox, $settings ) )->register();

		/** @var list<Module> $modules */
		$modules = array(
			new WooCommerceModule( $settings, $dispatcher, $messages ),
			new OtpModule( $settings, $dispatcher ),
			new FormsModule( $settings, $dispatcher, $account ),
		);
		foreach ( $modules as $module ) {
			if ( $settings->isModuleEnabled( $module->id() ) && $module->isAvailable() ) {
				$module->register();
			}
		}

		add_action(
			'before_woocommerce_init',
			static function (): void {
				if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ADSEFID_FILE, true );
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ADSEFID_FILE, true );
				}
			}
		);
	}

	private static function makeGateway( Settings $settings ): Gateway {
		if ( defined( 'ADSEFID_FAKE_GATEWAY' ) && true === ADSEFID_FAKE_GATEWAY ) {
			return new FakeGateway();
		}
		if ( '' === $settings->apiKey() ) {
			return new UnconfiguredGateway();
		}
		try {
			return new SdkGateway( $settings->apiKey(), $settings->apiBaseUrl() );
		} catch ( AdsefidValidationException $e ) {
			add_action(
				'admin_notices',
				static function () use ( $e ): void {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %s: error message */
								__( 'Sending is paused. Check your Adsefid gateway settings: %s', 'adsefid' ),
								$e->getMessage()
							)
						)
					);
				}
			);
			return new UnconfiguredGateway();
		}
	}
}
