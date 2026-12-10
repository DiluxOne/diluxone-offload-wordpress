<?php
namespace Tests\Unit\Plugin;

use PHPUnit\Framework\TestCase;

/**
 * The headers of readme.txt that wordpress.org and Plugin Check read.
 *
 * Plugin Check, in strict mode, fails with outdated_tested_upto_header
 * when "Tested up to:" is older than the current WordPress release.
 */
class ReadmeHeadersTest extends TestCase {

	/** The WordPress release the plugin's suites last passed on. */
	private const TESTED_UP_TO = '7.2';

	private function header( string $name ): ?string {
		$readme = file_get_contents( dirname( __DIR__, 3 ) . '/readme.txt' );
		$this->assertIsString( $readme );
		if ( ! preg_match( '/^' . preg_quote( $name, '/' ) . ':[ \t]*(.+?)[ \t]*$/m', $readme, $match ) ) {
			return null;
		}
		return $match[1];
	}

	public function test_tested_up_to_is_the_current_wordpress_release(): void {
		$this->assertSame( self::TESTED_UP_TO, $this->header( 'Tested up to' ) );
	}
}
