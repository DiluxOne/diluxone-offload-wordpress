<?php
namespace Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;

/**
 * The version of every tool a check uses lives in one file,
 * tool-versions.env, which the Makefile (and so `make pre-pr`) and the
 * shared workflows read (#154). A floating image tag changes what a check
 * finds without a pull request; a version typed in two places lets local
 * and CI disagree.
 */
class ToolVersionsTest extends TestCase {

	/** The image each variable of the Makefile runs, built from the file's version. */
	private const IMAGES = [
		'WP_CLI_IMAGE'   => [ 'WP_CLI_VERSION', 'wordpress:cli-%s' ],
		'COMPOSER_IMAGE' => [ 'COMPOSER_VERSION', 'composer:%s' ],
		'PHP_IMAGE'      => [ 'PHP_CLI_VERSION', 'php:%s-cli' ],
	];

	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * The `NAME=version` lines of tool-versions.env.
	 *
	 * @return array<string, string>
	 */
	private function versions(): array {
		$file = self::root() . '/tool-versions.env';
		$this->assertFileExists( $file, 'the versions file is at the repository root' );
		$versions = [];
		foreach ( (array) file( $file, FILE_IGNORE_NEW_LINES ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			$this->assertSame( 1, preg_match( '/^([A-Z][A-Z0-9_]*)=(\S+)$/', $line, $m ), "a NAME=version line: $line" );
			$versions[ $m[1] ] = $m[2];
		}
		return $versions;
	}

	/**
	 * The variables of the Makefile as `make -pn` reads them, expanded.
	 *
	 * @return array<string, string>
	 */
	private function make_variables(): array {
		$output = [];
		$status = 0;
		exec( 'make -pn -C ' . escapeshellarg( self::root() ) . ' help 2>/dev/null', $output, $status );
		$this->assertNotEmpty( $output, 'make -pn printed its database' );
		$raw = [];
		foreach ( $output as $line ) {
			if ( preg_match( '/^([A-Za-z_][A-Za-z0-9_]*)\s*(?::{1,3}=|\?=|=)\s?(.*)$/', $line, $m ) ) {
				$raw[ $m[1] ] = $m[2];
			}
		}
		$expanded = [];
		foreach ( $raw as $name => $value ) {
			$expanded[ $name ] = $this->expand( $value, $raw, 0 );
		}
		return $expanded;
	}

	/** @param array<string, string> $raw */
	private function expand( string $value, array $raw, int $depth ): string {
		if ( $depth > 10 ) {
			return $value;
		}
		return (string) preg_replace_callback(
			'/\$[({]([A-Za-z_][A-Za-z0-9_]*)[)}]/',
			function ( array $m ) use ( $raw, $depth ): string {
				return isset( $raw[ $m[1] ] ) ? $this->expand( $raw[ $m[1] ], $raw, $depth + 1 ) : '';
			},
			$value
		);
	}

	public function test_the_versions_file_pins_every_tool_to_an_explicit_version(): void {
		$versions = $this->versions();
		foreach ( self::IMAGES as [ $key ] ) {
			$this->assertArrayHasKey( $key, $versions, "tool-versions.env sets $key" );
			$this->assertMatchesRegularExpression( '/^\d+\.\d+(?:\.\d+)*$/', $versions[ $key ], "$key is an explicit version, not a floating one" );
		}
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $versions['COMPOSER_VERSION'], 'composer:2 or composer:2.x float: the version is a full x.y.z' );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $versions['WP_CLI_VERSION'], 'the WP-CLI version is a full x.y.z' );
	}

	public function test_make_runs_every_image_at_the_version_of_the_file(): void {
		$versions  = $this->versions();
		$variables = $this->make_variables();
		foreach ( self::IMAGES as $image => [ $key, $format ] ) {
			$this->assertArrayHasKey( $image, $variables, "the Makefile sets $image" );
			$this->assertArrayHasKey( $key, $versions );
			$this->assertSame( sprintf( $format, $versions[ $key ] ), $variables[ $image ], "$image comes from tool-versions.env's $key" );
		}
		$this->assertNotContains( $variables['WP_CLI_IMAGE'], [ 'wordpress:cli', 'wordpress:cli-php8.5' ], 'no floating WP-CLI tag' );
	}

	public function test_the_makefile_reads_the_versions_file_and_keeps_the_overrides(): void {
		$makefile = (string) file_get_contents( self::root() . '/Makefile' );
		$this->assertSame( 1, preg_match( '/^-?include\s+tool-versions\.env\s*$/m', $makefile ), 'the Makefile includes tool-versions.env' );
		foreach ( self::IMAGES as $image => [ $key ] ) {
			$this->assertSame( 1, preg_match( '/^' . $image . '\s*\?=.*\$\(' . $key . '\)/m', $makefile ), "$image ?= is built from \$($key), so an override still works" );
		}
	}

	/** What the scan for a typed version skips: dependencies, builds and the organisation's checkout. */
	private const NOT_SCANNED = [ '.git', 'vendor', 'node_modules', 'build', '.dx-central', '.dx-io', '.dx-review', 'languages', 'test-results', 'playwright-report', 'coverage', '.phpunit.cache' ];

	/**
	 * A bump changes tool-versions.env alone: no other file of the repository
	 * (the Makefile, the docs, the scripts, the workflows) types a version of
	 * a pinned tool, so nothing else can change it or go stale beside it.
	 */
	public function test_no_other_file_types_a_tool_version(): void {
		$versions = $this->versions();
		$patterns = [
			'/wordpress:cli-\d/',
			'/composer:\d/',
			'/wp-cli-\d/',
			'/php:' . preg_quote( $versions['PHP_CLI_VERSION'], '/' ) . '-cli/',
		];
		$self  = realpath( __FILE__ );
		$typed = [];
		$files = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( self::root(), \FilesystemIterator::SKIP_DOTS ),
				static function ( \SplFileInfo $file ): bool {
					return ! ( $file->isDir() && in_array( $file->getFilename(), self::NOT_SCANNED, true ) );
				}
			)
		);
		foreach ( $files as $file ) {
			/** @var \SplFileInfo $file */
			$path = $file->getPathname();
			if ( ! $file->isFile() || realpath( $path ) === $self || 'tool-versions.env' === $file->getFilename()
				|| 'package-lock.json' === $file->getFilename() || $file->getSize() > 1048576 ) {
				continue;
			}
			$lines = (array) file( $path, FILE_IGNORE_NEW_LINES );
			foreach ( $lines as $number => $line ) {
				foreach ( $patterns as $pattern ) {
					if ( preg_match( $pattern, (string) $line ) ) {
						$typed[] = substr( $path, strlen( self::root() ) + 1 ) . ':' . ( $number + 1 );
					}
				}
			}
		}
		$this->assertSame( [], $typed, 'a tool version typed outside tool-versions.env' );
	}

	public function test_the_versions_file_does_not_ship(): void {
		$distignore = (string) file_get_contents( self::root() . '/.distignore' );
		$this->assertSame( 1, preg_match( '/^tool-versions\.env\s*$/m', $distignore ), '.distignore lists tool-versions.env' );
	}
}
