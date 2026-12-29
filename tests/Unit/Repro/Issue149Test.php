<?php
namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Issue #149: the development tooling resolved isomorphic-git 1.37.6 and
 * minimatch 9.0.9, both flagged by npm audit and by Dependabot (alerts 21,
 * 22, 24, 26, 27, 28 and 31). Both are transitive, so package.json forces
 * the patched versions with overrides. npm audit and Dependabot read the
 * versions package-lock.json resolves; every copy of each package must be
 * at or above the first patched release.
 *
 * Dependabot closes an alert as fixed once the default branch's lockfile no
 * longer resolves a vulnerable version: the condition this test asserts. The
 * alerts themselves can only be seen closed on GitHub after the merge.
 */
class Issue149Test extends TestCase {

	/** The first patched release of each package, as the advisories say. */
	private const PATCHED = array(
		'isomorphic-git' => '1.38.8',
		'minimatch'      => '11.0.8',
	);

	/**
	 * The lockfile's `packages` map.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function lock_packages(): array {
		$path = dirname( __DIR__, 3 ) . '/package-lock.json';
		self::assertFileExists( $path );
		$json = file_get_contents( $path );
		self::assertIsString( $json );
		$lock = json_decode( $json, true );
		self::assertIsArray( $lock );
		self::assertArrayHasKey( 'packages', $lock );
		self::assertIsArray( $lock['packages'] );
		return $lock['packages'];
	}

	/**
	 * Every version the lockfile resolves for $name, keyed by its path.
	 *
	 * @return array<string, string>
	 */
	private static function resolved( string $name ): array {
		$found  = array();
		$suffix = 'node_modules/' . $name;
		foreach ( self::lock_packages() as $path => $entry ) {
			$path = (string) $path;
			if ( substr( $path, -strlen( $suffix ) ) !== $suffix ) {
				continue;
			}
			$before = substr( $path, 0, -strlen( $suffix ) );
			if ( '' !== $before && '/' !== substr( $before, -1 ) ) {
				continue; // A package whose name only ends the same, e.g. "foo-minimatch".
			}
			self::assertIsArray( $entry );
			self::assertArrayHasKey( 'version', $entry, $path . ' has no version in package-lock.json' );
			$found[ $path ] = (string) $entry['version'];
		}
		return $found;
	}

	/** @return array<string, array{string}> */
	public static function packages(): array {
		return array(
			'isomorphic-git' => array( 'isomorphic-git' ),
			'minimatch'      => array( 'minimatch' ),
		);
	}

	/**
	 * @dataProvider packages
	 */
	#[DataProvider('packages')]
	public function test_every_copy_in_the_lockfile_is_patched( string $name ): void {
		$versions = self::resolved( $name );
		$this->assertNotEmpty( $versions, $name . ' is no longer in package-lock.json: the override is no longer needed.' );
		foreach ( $versions as $path => $version ) {
			$this->assertTrue(
				version_compare( $version, self::PATCHED[ $name ], '>=' ),
				sprintf( '%s resolves %s, below the patched %s.', $path, $version, self::PATCHED[ $name ] )
			);
		}
	}
}
