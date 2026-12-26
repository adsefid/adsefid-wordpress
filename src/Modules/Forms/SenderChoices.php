<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\Forms;

use Adsefid\WP\Core\Gateway\AccountProvider;
use Adsefid\WP\Core\Gateway\GatewayException;

/**
 * Sender options ("983000:2" lines, profile ids) for form plugin settings screens.
 */
final class SenderChoices {

	/**
	 * @return array<string, string> value => label
	 */
	public static function for( AccountProvider $account, string $channel ): array {
		try {
			$data = $account->get();
		} catch ( GatewayException ) {
			return array();
		}

		$out = array();
		if ( 'messenger' === $channel ) {
			foreach ( $data->profiles as $profile ) {
				$out[ $profile['id'] ] = $profile['name'] . ' (' . $profile['messenger'] . ')';
			}
			return $out;
		}
		foreach ( $data->lines as $line ) {
			if ( $line['enabled'] ) {
				$out[ $line['number'] . ':' . $line['selector'] ] = $line['number'] . ' ' . $line['name'];
			}
		}
		return $out;
	}

	/**
	 * @return array<string, string> template id => label
	 */
	public static function templates( AccountProvider $account ): array {
		try {
			$templates = $account->get()->templates;
		} catch ( GatewayException ) {
			return array();
		}
		$out = array();
		foreach ( $templates as $template ) {
			if ( 'approved' !== strtolower( $template['state'] ) ) {
				continue;
			}
			$out[ $template['id'] ] = $template['id'] . ': ' . mb_substr( $template['content'], 0, 40 );
		}
		return $out;
	}
}
