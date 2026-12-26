<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms;

use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\Origin;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;

/**
 * Shared "a form was submitted" logic for every form plugin integration.
 */
final class FormNotifier {

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
	) {}

	/**
	 * @param array<string, scalar|null> $values      Submitted values keyed by field name, used as placeholders.
	 * @param bool                       $preResolved When true, skips {placeholder} substitution (e.g. Gravity Forms merge tags already resolved).
	 */
	public function notify( FormConfig $config, array $values, int $formId, bool $preResolved = false ): void {
		$values += array( 'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$origin  = new Origin( 'forms', 'form', $formId );
		$sms     = $this->settings->defaultSmsSender();

		if ( $config->admin->enabled && $config->admin->isComplete() ) {
			foreach ( Phone::extractAll( $config->adminPhones ) as $phone ) {
				$message = $preResolved
					? $config->admin->buildPreResolved( $phone, $sms )
					: $config->admin->build( $phone, $values, $sms );
				$this->dispatcher->dispatch( $message, $origin );
			}
		}

		if ( $config->submitter->enabled && $config->submitter->isComplete() && '' !== $config->phoneField ) {
			$phone = Phone::normalize( (string) ( $values[ $config->phoneField ] ?? '' ) );
			if ( null !== $phone ) {
				$message = $preResolved
					? $config->submitter->buildPreResolved( $phone, $sms )
					: $config->submitter->build( $phone, $values, $sms );
				$this->dispatcher->dispatch( $message, $origin );
			}
		}
	}
}
