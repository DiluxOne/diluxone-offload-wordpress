<?php
namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;

/**
 * Issue #158: the development tooling resolved glob 10.5.0, flagged by npm
 * audit and by Dependabot (alert 36, glob <= 14.0.5). glob is transitive
 * (@wordpress/env → rimraf → glob), so package.json forces the patched
 * version with an override. npm audit and Dependabot read the versions
 * package-lock.json resolves; every copy of glob must be at or above the
 * first patched release.
 *
 * Dependabot closes an alert as fixed once the default branch's lockfile no
 * longer resolves a vulnerable version: the condition this test asserts. The
 * alert itself can only be seen closed on GitHub after the merge.
 */
class Issue158Test extends TestCase {

	/** The first patched release of glob, as the advisory says. */
	private const PATCHED = '14.0.6';

	/**
	 * Every version the lockfile resolves for glob, keyed by its path.
	 *
	 * @return array<string, string>
	 */
	private static function resolved_glob(): array {
		$path = dirname( __DIR__, 3 ) . '/package-lock.json';
		self::assertFileExists( $path );
		$json = file_get_contents( $path );
		self::assertIsString( $json );
		$lock = json_decode( $json, true );
		self::assertIsArray( $lock );
		self::assertArrayHasKey( 'packages', $lock );
		self::assertIsArray( $lock['packages'] );

		$found  = array();
		$suffix = 'node_modules/glob';
		foreach ( $lock['packages'] as $key => $entry ) {
			$key = (string) $key;
			if ( substr( $key, -strlen( $suffix ) ) !== $suffix ) {
				continue;
			}
			$before = substr( $key, 0, -strlen( $suffix ) );
			if ( '' !== $before && '/' !== substr( $before, -1 ) ) {
				continue; // A package whose name only ends the same, e.g. "fast-glob".
			}
			self::assertIsArray( $entry );
			self::assertArrayHasKey( 'version', $entry, $key . ' has no version in package-lock.json' );
			$found[ $key ] = (string) $entry['version'];
		}
		return $found;
	}

	public function test_every_copy_of_glob_in_the_lockfile_is_patched(): void {
		$versions = self::resolved_glob();
		$this->assertNotEmpty( $versions, 'glob is no longer in package-lock.json: the override is no longer needed.' );
		foreach ( $versions as $path => $version ) {
			$this->assertTrue(
				version_compare( $version, self::PATCHED, '>=' ),
				sprintf( '%s resolves %s, below the patched %s.', $path, $version, self::PATCHED )
			);
		}
	}

	/**
	 * The lockfile stays patched (and the alert stays closed) only while
	 * package.json forces it: a lockfile regenerated without the override
	 * would fall back to the range rimraf asks for, glob ^10.
	 */
	public function test_package_json_overrides_glob_to_a_patched_floor(): void {
		$path = dirname( __DIR__, 3 ) . '/package.json';
		$json = file_get_contents( $path );
		$this->assertIsString( $json );
		$package = json_decode( $json, true );
		$this->assertIsArray( $package );
		$this->assertArrayHasKey( 'overrides', $package );
		$this->assertIsArray( $package['overrides'] );
		$this->assertArrayHasKey( 'glob', $package['overrides'], 'package.json no longer overrides glob.' );
		$range = (string) $package['overrides']['glob'];
		$this->assertMatchesRegularExpression( '/^[\^~]?(>=\s*)?\d+\.\d+\.\d+$/', $range, 'The glob override is not a simple range with a floor: ' . $range );
		$floor = (string) preg_replace( '/^[\^~]?(>=\s*)?/', '', $range );
		$this->assertTrue(
			version_compare( $floor, self::PATCHED, '>=' ),
			sprintf( 'The glob override %s allows versions below the patched %s.', $range, self::PATCHED )
		);
	}
}
