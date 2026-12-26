<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Messaging;

/**
 * Which part of the plugin sent a message, for the log and dashboard.
 */
final class Origin {

	public function __construct(
		public readonly string $module,
		public readonly string $contextType = '',
		public readonly int $contextId = 0,
		public readonly bool $immediate = false,
	) {}
}
