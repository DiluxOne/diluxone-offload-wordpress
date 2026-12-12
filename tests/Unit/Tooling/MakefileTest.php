<?php
namespace Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;

/**
 * The unit targets build the translation catalogues before PHPUnit starts,
 * as CI does: languages/*.mo is git-ignored, and TranslationsTest reads it,
 * so a fresh clone's `make test-unit` would fail without them (#147).
 */
class MakefileTest extends TestCase {

	public function test_test_unit_compiles_the_catalogues_first(): void {
		$this->assertContains( 'i18n-compile', $this->prerequisites( 'test-unit' ) );
	}

	public function test_test_unit_min_compiles_the_catalogues_first(): void {
		$this->assertContains( 'i18n-compile', $this->prerequisites( 'test-unit-min' ) );
	}

	/**
	 * The prerequisites of a target of the Makefile: the names after the
	 * colon of its rule line, up to its `##` help text.
	 *
	 * @return list<string>
	 */
	private function prerequisites( string $target ): array {
		$makefile = (string) file_get_contents( dirname( __DIR__, 3 ) . '/Makefile' );
		$this->assertSame(
			1,
			preg_match( '/^' . preg_quote( $target, '/' ) . ':(?!=)([^#\n]*)/m', $makefile, $match ),
			"the Makefile has a rule for $target"
		);
		return array_values( array_filter( preg_split( '/\s+/', trim( $match[1] ) ) ?: [] ) );
	}
}
