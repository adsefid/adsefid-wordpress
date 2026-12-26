<?php
declare(strict_types=1);

namespace Adsefid\WP\Tests\Unit;

use Adsefid\WP\Core\Messaging\Placeholders;
use PHPUnit\Framework\TestCase;

final class PlaceholdersTest extends TestCase {

	public function test_replaces_known_tokens(): void {
		$this->assertSame( 'Hi Sara, order 42', Placeholders::render( 'Hi {first_name}, order {order_number}', array( 'first_name' => 'Sara', 'order_number' => 42 ) ) );
	}

	public function test_unknown_tokens_become_empty(): void {
		$this->assertSame( 'Hi ', Placeholders::render( 'Hi {missing}', array() ) );
	}

	public function test_supports_form_field_names(): void {
		$this->assertSame( 'a@b.c', Placeholders::render( '{your-email}', array( 'your-email' => 'a@b.c' ) ) );
	}

	public function test_values_are_not_re_expanded(): void {
		$this->assertSame( '{b}', Placeholders::render( '{a}', array( 'a' => '{b}', 'b' => 'x' ) ) );
	}
}
