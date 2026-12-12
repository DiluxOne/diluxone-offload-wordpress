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

	public function test_the_roadmap_gives_3_0_0_to_php_8_3_and_moves_the_majors_up(): void {
		$roadmap = self::read( 'docs/roadmap.md' );

		$this->assertMatchesRegularExpression( '/^### 3\.0\.0: PHP 8\.3 minimum$/m', $roadmap );
		$section = substr( $roadmap, (int) strpos( $roadmap, '### 3.0.0: PHP 8.3 minimum' ) );
		$section = substr( $section, 0, (int) strpos( $section, "\n### ", 1 ) );
		$this->assertStringContainsString( 'https://github.com/DiluxOne/.github/issues/1108', $section, '3.0.0 links the decision.' );
		$this->assertMatchesRegularExpression( '/\b\d{1,2} [A-Z][a-z]+ 20\d\d\b/', $section, '3.0.0 gives the date of the decision.' );

		$this->assertMatchesRegularExpression( '/^### 4\.0\.0: migrating between providers$/m', $roadmap );
		$this->assertMatchesRegularExpression( '/^### 5\.0\.0: Google Cloud Storage, native$/m', $roadmap );
		$this->assertMatchesRegularExpression( '/^### 6\.0\.0: DiluxOne Storage$/m', $roadmap );
		$this->assertMatchesRegularExpression( '/^### 7\.0\.0: Filenames$/m', $roadmap );
		$this->assertStringNotContainsString( '3.0.0: migrating', $roadmap );
		$this->assertStringContainsString( 'until 6.0.0 connects it', $roadmap );

		$this->assertStringNotContainsString( 'Requirements stay as they are', $roadmap );
		$this->assertMatchesRegularExpression( '/^Requirements:.*PHP 8\.3 minimum from 3\.0\.0/m', $roadmap );
	}

	/**
	 * The docs outside the historical plans, and the README.
	 *
	 * @return array<string, string> Relative path => contents.
	 */
	private static function current_docs(): array {
		$docs = array( 'README.md' => self::read( 'README.md' ) );
		$list = glob( self::root() . '/docs/*.md' );
		self::assertIsArray( $list );
		foreach ( $list as $path ) {
			$docs[ 'docs/' . basename( $path ) ] = (string) file_get_contents( $path );
		}
		return $docs;
	}

	public function test_every_roadmap_anchor_resolves(): void {
		$anchors = array();
		preg_match_all( '/^#{1,6} (.+)$/m', self::read( 'docs/roadmap.md' ), $headings );
		foreach ( $headings[1] as $heading ) {
			$slug             = preg_replace( '/[^a-z0-9 _-]/', '', strtolower( trim( $heading ) ) );
			$anchors[ str_replace( ' ', '-', (string) $slug ) ] = true;
		}
		$links = 0;
		foreach ( self::current_docs() as $name => $text ) {
			preg_match_all( '/roadmap\.md#([A-Za-z0-9_-]+)/', $text, $found );
			foreach ( $found[1] as $anchor ) {
				++$links;
				$this->assertArrayHasKey( $anchor, $anchors, $name . ' links docs/roadmap.md#' . $anchor . ', which no heading has.' );
			}
		}
		$this->assertGreaterThan( 0, $links );
	}

	public function test_no_current_doc_gives_a_planned_major_its_old_number(): void {
		$old = array(
			'/\[5\.0\.0\]\([^)]*diluxone-storage\)/'           => 'DiluxOne Storage is 6.0.0',
			'/migrat\w* between providers is 3\.0\.0/'           => 'migrating between providers is 4.0.0',
			'/3\.0\.0: migrating/'                               => 'migrating between providers is 4.0.0',
			'/4\.0\.0: Google/'                                  => 'Google native is 5.0.0',
			'/5\.0\.0: DiluxOne Storage/'                        => 'DiluxOne Storage is 6.0.0',
			'/6\.0\.0: Filenames/'                               => 'Filenames is 7.0.0',
			'/until 5\.0\.0 connects/'                           => 'DiluxOne Storage is 6.0.0',
		);
		foreach ( self::current_docs() as $name => $text ) {
			foreach ( $old as $pattern => $why ) {
				$this->assertDoesNotMatchRegularExpression( $pattern, $text, $name . ': ' . $why . '.' );
			}
		}
		$this->assertStringNotContainsString(
			'Filenames is 4.0.0',
			self::read( 'tests/Integration/CloudStorage/AdminRenderTest.php' ),
			'Filenames is 7.0.0.'
		);
	}
}
