<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

/**
 * Replaces {name} tokens. Unknown tokens become empty so no raw braces reach a customer.
 */
final class Placeholders {

	/**
	 * @param array<string, scalar|null> $values
	 */
	public static function render( string $template, array $values ): string {
		return (string) preg_replace_callback(
			'/\{([a-z0-9_:.\-]+)\}/i',
			static fn ( array $m ): string => isset( $values[ $m[1] ] ) ? (string) $values[ $m[1] ] : '',
			$template
		);
	}
}
