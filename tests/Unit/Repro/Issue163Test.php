<?php
namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;

/**
 * Issue #163: the plugin requires PHP 8.3 (DiluxOne/.github#1108), as the
 * 3.0.0 major that 2.2.0 announced. Every place this repository names its
 * PHP minimum says 8.3: the headers WordPress reads, the local analysis and
 * test tools, and Dependabot.
 */
class Issue163Test extends TestCase {

	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	private static function read( string $relative ): string {
		$path = self::root() . '/' . $relative;
		self::assertFileExists( $path );
		$text = file_get_contents( $path );
		self::assertIsString( $text );
		return $text;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function composer(): array {
		$json = json_decode( self::read( 'composer.json' ), true );
		self::assertIsArray( $json );
		return $json;
	}

	public function test_phpstan_analyses_for_php_8_3(): void {
		$this->assertMatchesRegularExpression( '/^\s*phpVersion:\s*80300\s*$/m', self::read( 'phpstan.neon' ) );
	}

	public function test_phpcompatibility_tests_from_php_8_3(): void {
		$this->assertMatchesRegularExpression( '/<config name="testVersion" value="8\.3-"\s*\/>/', self::read( 'phpcs.xml.dist' ) );
	}

	public function test_composer_requires_and_resolves_for_php_8_3(): void {
		$composer = self::composer();
		$this->assertSame( '>=8.3', $composer['require']['php'] ?? null );
		$this->assertSame( '8.3.0', $composer['config']['platform']['php'] ?? null );
	}

	public function test_the_makefile_minimum_php_is_8_3(): void {
		$this->assertMatchesRegularExpression( '/^UNIT_MIN_PHP\s*:=\s*8\.3\s*$/m', self::read( 'Makefile' ) );
	}
}
