<?php
namespace Tests\Unit\Tooling;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The suites run on two PHPUnits (#200): 9.6 on PHP 7.4, the plugin's
 * minimum, and 13 everywhere else. PHPUnit 9 reads only the docblock
 * annotations, PHPUnit 12 and later only the attributes, so every
 * annotation carries its attribute too (on a line of its own, which PHP 7.4
 * reads as a comment). PHPUnit 10 and later also need every data provider
 * to be public and static, and refuse the configuration attributes 9 had.
 */
class PhpUnitCompatibilityTest extends TestCase {

	/**
	 * Each docblock annotation and the attribute PHPUnit 10+ reads instead.
	 * The pattern's first group, when it has one, is the attribute's
	 * argument.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function annotations(): array {
		return [
			'dataProvider'                => [ '/@dataProvider\s+(\w+)/', "DataProvider('%s')" ],
			'group'                       => [ '/@group\s+([\w-]+)/', "Group('%s')" ],
			'preserveGlobalState'         => [ '/@preserveGlobalState\s+disabled\b/', 'PreserveGlobalState(false)' ],
			'runInSeparateProcess'        => [ '/@runInSeparateProcess\b/', 'RunInSeparateProcess' ],
			'runTestsInSeparateProcesses' => [ '/@runTestsInSeparateProcesses\b/', 'RunTestsInSeparateProcesses' ],
			'beforeClass'                 => [ '/@beforeClass\b/', 'BeforeClass' ],
			'afterClass'                  => [ '/@afterClass\b/', 'AfterClass' ],
			'before'                      => [ '/@before\b/', 'Before' ],
			'after'                       => [ '/@after\b/', 'After' ],
		];
	}

	public function test_every_annotation_has_its_attribute(): void {
		$missing = [];
		foreach ( self::test_files() as $file ) {
			$source = (string) file_get_contents( $file );
			foreach ( self::documented( $source ) as $item ) {
				foreach ( self::annotations() as $annotation ) {
					if ( ! preg_match_all( $annotation[0], $item['doc'], $found, PREG_SET_ORDER ) ) {
						continue;
					}
					foreach ( $found as $match ) {
						$attribute = sprintf( $annotation[1], $match[1] ?? '' );
						$short     = (string) strtok( $attribute, '(' );
						if ( false === strpos( $item['attributes'], '#[' . $attribute . ']' ) ) {
							$missing[] = self::relative( $file ) . ': ' . $item['name'] . ' lacks #[' . $attribute . ']';
						} elseif ( ! preg_match( '/^use\s+PHPUnit\\\\Framework\\\\Attributes\\\\' . $short . '\s*;/m', $source ) ) {
							$missing[] = self::relative( $file ) . ': ' . $item['name'] . ' uses #[' . $short . '] without importing it';
						}
					}
				}
			}
		}
		$this->assertSame( [], $missing, 'PHPUnit 12 and later read only the attributes' );
	}

	public function test_every_data_provider_is_public_and_static(): void {
		$wrong = [];
		foreach ( self::test_files() as $file ) {
			$source = (string) file_get_contents( $file );
			preg_match_all( "/@dataProvider\\s+(\\w+)|#\\[DataProvider\\('(\\w+)'\\)\\]/", $source, $found, PREG_SET_ORDER );
			$names = array_unique(
				array_map(
					static function ( array $match ): string {
						return '' !== $match[1] ? $match[1] : $match[2];
					},
					$found
				)
			);
			foreach ( $names as $name ) {
				if ( ! preg_match( '/^\s*public\s+static\s+function\s+' . $name . '\s*\(/m', $source ) ) {
					$wrong[] = self::relative( $file ) . ': ' . $name;
				}
			}
		}
		$this->assertSame( [], $wrong, 'PHPUnit 10 and later need every data provider to be public static' );
	}

	public function test_every_test_class_is_named_after_its_file(): void {
		$wrong = [];
		foreach ( self::test_files() as $file ) {
			$name = basename( $file, '.php' );
			if ( 'Test' === substr( $name, -4 ) && ! preg_match( '/^(?:(?:final|abstract)\s+)*class\s+' . $name . '\b/m', (string) file_get_contents( $file ) ) ) {
				$wrong[] = self::relative( $file );
			}
		}
		$this->assertSame( [], $wrong, 'PHPUnit 10 and later cannot find a test class whose name is not its file\'s' );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function configurations(): array {
		return [
			'unit'        => [ 'phpunit.xml.dist' ],
			'integration' => [ 'phpunit-integration.xml' ],
		];
	}

	/**
	 * @dataProvider configurations
	 */
	#[DataProvider('configurations')]
	public function test_the_configuration_uses_nothing_phpunit_10_removed( string $name ): void {
		$xml = (string) file_get_contents( self::root() . '/' . $name );
		foreach ( [ 'convertErrorsToExceptions', 'convertNoticesToExceptions', 'convertWarningsToExceptions', 'convertDeprecationsToExceptions', 'cacheResultFile', 'processUncoveredFiles' ] as $removed ) {
			$this->assertStringNotContainsString( $removed . '=', $xml, "$name still sets $removed" );
		}
		$this->assertDoesNotMatchRegularExpression( '#<coverage\b[^>]*>\s*<include>#', $xml, "$name keeps its include list in <coverage>, which PHPUnit 10 moved to <source>" );
		$this->assertMatchesRegularExpression( '#<source\b[^>]*>\s*<include>\s*<directory suffix="\.php">includes</directory>\s*<directory suffix="\.php">templates</directory>\s*</include>#', $xml, "$name has the same coverage include, in <source>" );
		$this->assertStringContainsString( 'cacheDirectory=', $xml );
	}

	public function test_composer_allows_a_phpunit_for_php_7_4_and_the_newest(): void {
		$composer = json_decode( (string) file_get_contents( self::root() . '/composer.json' ), true );
		$this->assertIsArray( $composer );
		$constraint   = (string) ( $composer['require-dev']['phpunit/phpunit'] ?? '' );
		$alternatives = array_map( 'trim', explode( '||', $constraint ) );
		$this->assertMatchesRegularExpression( '/^\^9\.6(\.\d+)?$/', $alternatives[0], 'PHPUnit 9.6 is the last that runs on PHP 7.4' );
		$this->assertContains( '^13.5.2', $alternatives, 'the version Dependabot #187 brings' );
		$this->assertNotEmpty(
			preg_grep( '/^\^11\.5(\.\d+)?$/', $alternatives ),
			'PHPUnit 11.5 is what resolves on PHP 8.2 and 8.3 beside Psalm 7, whose psalm/plugin-phpunit conflicts with PHPUnit below 11, and PHPUnit 13 needs 8.4.1'
		);
	}

	/**
	 * Psalm 7 needs PHP 8.2, and requires psalm/plugin-phpunit, which
	 * conflicts with PHPUnit below 11: a job that installs every dev tool
	 * (the real-storage suites) resolves composer.json only on PHP 8.2 or
	 * later, where it gets PHPUnit 11.5 (8.2, 8.3) or 13 (8.4.1 and later).
	 */
	public function test_every_workflow_that_installs_the_dev_tools_sets_up_php_8_2_or_later(): void {
		$wrong = [];
		foreach ( (array) glob( self::root() . '/.github/workflows/*.yml' ) as $file ) {
			$yaml = (string) file_get_contents( (string) $file );
			if ( ! preg_match( '/composer install(?![^\n]*--no-dev)/', $yaml ) ) {
				continue;
			}
			preg_match_all( "/php-version:\\s*'?([\\d.]+)'?/", $yaml, $found );
			if ( [] === $found[1] ) {
				$wrong[] = self::relative( (string) $file ) . ': no php-version';
			}
			foreach ( $found[1] as $version ) {
				if ( version_compare( $version, '8.2', '<' ) ) {
					$wrong[] = self::relative( (string) $file ) . ': PHP ' . $version;
				}
			}
		}
		$this->assertSame( [], $wrong, 'composer.json resolves only on PHP 8.2 or later when every dev tool is installed' );
	}

	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	private static function relative( string $file ): string {
		return substr( $file, strlen( self::root() ) + 1 );
	}

	/**
	 * Every PHP file of the unit and integration suites.
	 *
	 * @return list<string>
	 */
	private static function test_files(): array {
		$files = [];
		foreach ( [ 'tests/Unit', 'tests/Integration' ] as $dir ) {
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * Each class or function with its docblock and the attribute lines
	 * between the docblock and its declaration.
	 *
	 * @return list<array{doc: string, attributes: string, name: string}>
	 */
	private static function documented( string $source ): array {
		preg_match_all(
			'#(/\*\*(?:(?!\*/).)*\*/)\s*((?:\#\[[^\n]*\]\s*)*)(?:(?:public|protected|private|static|final|abstract)\s+)*(?:function|class)\s+(\w+)#s',
			$source,
			$found,
			PREG_SET_ORDER
		);
		return array_map(
			static function ( array $match ): array {
				return [
					'doc'        => $match[1],
					'attributes' => $match[2],
					'name'       => $match[3],
				];
			},
			$found
		);
	}
}
