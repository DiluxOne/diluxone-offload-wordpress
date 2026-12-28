<?php
namespace Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;

/**
 * Psalm 7 reports MissingFile where the plugin includes WordPress core's
 * wp-admin files and InvalidGlobal in the plugin's main file (#200). Those
 * two are suppressed only in the files that need them, so the same mistake
 * in any other file is still reported.
 */
class PsalmConfigTest extends TestCase {

	public function test_missing_file_and_invalid_global_are_suppressed_only_in_named_files(): void {
		$config = simplexml_load_file( dirname( __DIR__, 3 ) . '/psalm.xml' );
		$this->assertNotFalse( $config, 'psalm.xml parses' );
		$handlers = $config->issueHandlers;
		foreach ( [ 'MissingFile', 'InvalidGlobal' ] as $issue ) {
			$handler = $handlers->{$issue};
			$this->assertCount( 1, $handler, $issue . ' has one handler' );
			$this->assertNull( $handler->attributes()->errorLevel, $issue . ' is not suppressed project-wide' );
			$levels = $handler->errorLevel;
			$this->assertCount( 1, $levels, $issue . ' has one errorLevel' );
			$this->assertSame( 'suppress', (string) $levels->attributes()->type );
			$this->assertCount( 0, $levels->directory, $issue . ' names no directory' );
			$this->assertGreaterThan( 0, count( $levels->file ), $issue . ' names its files' );
			foreach ( $levels->file as $file ) {
				$name = (string) $file->attributes()->name;
				$this->assertFileExists( dirname( __DIR__, 3 ) . '/' . $name, $issue . ' names a file that exists' );
			}
		}
	}
}
