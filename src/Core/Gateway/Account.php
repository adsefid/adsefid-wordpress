<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

/**
 * Snapshot of the remote account used by settings, pickers and the dashboard.
 *
 * @phpstan-type Line array{number: string, selector: int, name: string, enabled: bool}
 * @phpstan-type Profile array{id: string, name: string, messenger: string}
 * @phpstan-type Template array{id: string, content: string, params: array<string, string>, state: string}
 */
final class Account {

	/**
	 * @param list<Line>     $lines
	 * @param list<Profile>  $profiles
	 * @param list<Template> $templates
	 */
	public function __construct(
		public readonly string $name,
		public readonly float $credit,
		public readonly array $lines,
		public readonly array $profiles,
		public readonly array $templates,
	) {}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'name'      => $this->name,
			'credit'    => $this->credit,
			'lines'     => $this->lines,
			'profiles'  => $this->profiles,
			'templates' => $this->templates,
		);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function fromArray( array $data ): self {
		return new self(
			(string) ( $data['name'] ?? '' ),
			(float) ( $data['credit'] ?? 0 ),
			$data['lines'] ?? array(),
			$data['profiles'] ?? array(),
			$data['templates'] ?? array()
		);
	}
}
