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
		$this->assertSame( '8.3.16', $composer['config']['platform']['php'] ?? null );
	}

	public function test_the_makefile_minimum_php_is_8_3(): void {
		$this->assertMatchesRegularExpression( '/^UNIT_MIN_PHP\s*:=\s*8\.3\s*$/m', self::read( 'Makefile' ) );
	}

	public function test_readme_and_the_main_file_require_php_8_3(): void {
		$readme = self::read( 'readme.txt' );
		$this->assertMatchesRegularExpression( '/^Requires PHP:\s*8\.3\s*$/m', $readme );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Requires PHP:\s*8\.3\s*$/m', self::read( 'diluxone-offload.php' ) );
		$this->assertStringContainsString( '* PHP 8.3 or higher.', $readme, 'The Installation requirements name PHP 8.3.' );
	}

	public function test_the_changelog_fragment_announces_the_breaking_change(): void {
		$fragment = trim( self::read( 'changelog.d/163.md' ) );
		$lines    = preg_split( '/\R/', $fragment );
		$this->assertIsArray( $lines );
		$this->assertCount( 1, $lines, 'changelog.d/163.md is a single bullet.' );
		$this->assertStringStartsWith( '* Breaking changes:', $fragment );
		$this->assertStringContainsString( 'PHP 8.3', $fragment );
		$this->assertStringContainsString( 'upgrade PHP before updating', $fragment );
		$this->assertStringNotContainsString( '3.0.0', $fragment, 'Issue162Test would take it for the 2.2.0 announcement.' );
	}

	public function test_package_json_still_overrides_the_alerted_transitive_packages(): void {
		$package = json_decode( self::read( 'package.json' ), true );
		$this->assertIsArray( $package );
		$this->assertIsArray( $package['overrides'] ?? null );
		foreach ( array( 'glob', 'http-cache-semantics', 'isomorphic-git', 'minimatch', 'qs' ) as $name ) {
			$this->assertArrayHasKey( $name, $package['overrides'], 'package.json overrides ' . $name . ', which had a Dependabot alert.' );
			$this->assertMatchesRegularExpression( '/^\^\d+\.\d+\.\d+$/', (string) $package['overrides'][ $name ] );
		}
	}

	public function test_dependabot_does_not_propose_phpunit_13(): void {
		$config = self::read( '.github/dependabot.yml' );
		$this->assertSame( 1, preg_match( '/package-ecosystem:\s*"?composer"?/', $config, $match, PREG_OFFSET_CAPTURE ), 'dependabot.yml has a composer entry.' );
		$composer = substr( $config, (int) $match[0][1] );
		$next     = strpos( $composer, 'package-ecosystem:', 1 );
		if ( false !== $next ) {
			$composer = substr( $composer, 0, $next );
		}
		$this->assertMatchesRegularExpression(
			'/^\s*ignore:\s*\n\s*-\s*dependency-name:\s*"phpunit\/phpunit"\s*\n\s*versions:\s*\[\s*">=\s*13"\s*\]/m',
			$composer,
			'PHPUnit 13 needs PHP 8.4; the plugin\'s minimum is 8.3.'
		);
	}

	public function test_the_minimum_php_unit_target_runs_on_php_8_3(): void {
		$makefile = self::read( 'Makefile' );
		$this->assertMatchesRegularExpression( '/^UNIT_MIN_PHP\s*:=\s*8\.3\s*$/m', $makefile );
		$this->assertMatchesRegularExpression( '/^test-unit-min:.*\n(?:\t.*\n)*\t.*php:\$\(UNIT_MIN_PHP\)-cli .*phpunit/m', $makefile );
		$this->assertMatchesRegularExpression( '/^test-unit-min:.*supports \(8\.3\)/m', $makefile );
	}

	public function test_the_real_storage_workflows_set_up_php_8_3_or_newer(): void {
		foreach ( array( 'tests-real-azure.yml', 'tests-real-s3.yml' ) as $workflow ) {
			$text = self::read( '.github/workflows/' . $workflow );
			$this->assertGreaterThan( 0, (int) preg_match_all( '/php-version:\s*\'?(\d+)\.(\d+)/', $text, $versions, PREG_SET_ORDER ), $workflow . ' sets up no PHP' );
			foreach ( $versions as $version ) {
				$this->assertGreaterThanOrEqual( 803, (int) $version[1] * 100 + (int) $version[2], $workflow . ' sets up PHP ' . $version[1] . '.' . $version[2] );
			}
		}
	}

	public function test_2_2_0_announced_php_8_3_and_is_released(): void {
		$readme = self::read( 'readme.txt' );
		$this->assertSame( 1, preg_match( '/^==\s*Changelog\s*==[ \t]*$/mi', $readme, $heading, PREG_OFFSET_CAPTURE ) );
		$changelog = substr( $readme, $heading[0][1] + strlen( $heading[0][0] ) );

		$this->assertSame( 1, preg_match( '/^= 2\.2\.0 =[ \t]*$/m', $changelog, $entry, PREG_OFFSET_CAPTURE ), 'readme.txt has a 2.2.0 entry.' );
		$section = substr( $changelog, $entry[0][1] + strlen( $entry[0][0] ) );
		if ( preg_match( '/^=\s.*\s=[ \t]*$/m', $section, $next, PREG_OFFSET_CAPTURE ) ) {
			$section = substr( $section, 0, $next[0][1] );
		}

		$this->assertDoesNotMatchRegularExpression( '/^Unreleased\.\s*$/m', $section, '2.2.0 has been released.' );
		$this->assertMatchesRegularExpression( '/^\* .*3\.0\.0.*PHP 8\.3/m', $section, '2.2.0 announces that 3.0.0 requires PHP 8.3.' );
	}

	public function test_the_plugin_code_no_longer_speaks_of_php_before_8_3(): void {
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$text = self::read( 'includes/' . substr( $file->getPathname(), strlen( self::root() . '/includes/' ) ) );
			$this->assertDoesNotMatchRegularExpression( '/before PHP 8\b|PHP 7\.4 stubs|on PHP 8\)/', $text, $file->getPathname() . ' still describes a PHP older than the 8.3 minimum.' );
		}
	}
}
