<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules;

interface Module {

	/** Matches a key in Settings::MODULES. */
	public function id(): string;

	/** False when the plugin it integrates with is not active. */
	public function isAvailable(): bool;

	public function register(): void;
}
