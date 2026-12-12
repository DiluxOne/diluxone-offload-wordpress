<?php
namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;

/**
 * Issue #162: the next major, 3.0.0, will require PHP 8.3 (decided in
 * DiluxOne/.github#1108). 2.2.0 announces it in its changelog, and the
 * roadmap gives 3.0.0 to that minimum and moves the planned majors one
 * number up.
 */
class Issue162Test extends TestCase {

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

	public function test_a_changelog_fragment_announces_php_8_3_for_3_0_0(): void {
		$fragments = glob( self::root() . '/changelog.d/*.md' );
		self::assertIsArray( $fragments );
		$found = array();
		foreach ( $fragments as $path ) {
			$text = trim( (string) file_get_contents( $path ) );
			if ( false === strpos( $text, '3.0.0' ) || false === strpos( $text, 'PHP 8.3' ) ) {
				continue;
			}
			$found[] = basename( $path );
			$lines   = preg_split( '/\R/', $text );
			self::assertIsArray( $lines );
			$this->assertCount( 1, $lines, basename( $path ) . ' must be a single bullet' );
			$this->assertStringStartsWith( '* ', $text, basename( $path ) . ' must be a "* " bullet' );
		}
		$this->assertNotEmpty( $found, 'No fragment under changelog.d/ says that 3.0.0 will require PHP 8.3.' );
	}
}
