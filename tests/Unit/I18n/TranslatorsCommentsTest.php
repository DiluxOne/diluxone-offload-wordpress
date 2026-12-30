<?php
namespace Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * WP-CLI 3.x's `make-pot` attaches a translators comment to a translation
 * call only when the comment ends on the call's line or the line before it.
 * A comment written right before a ternary's `?` or `:` is lost, and `make i18n-check` fails on the string that has placeholders
 * but no comment. The comments are written so that 2.x and 3.x both find
 * them. The extraction runs on the WP-CLI the organisation pins once, in
 * DiluxOne/.github's tools/versions.yml (installed by its scripts/tool.sh),
 * so it does not change under the checks without a pull request.
 */
class TranslatorsCommentsTest extends TestCase {

	/** The translation functions make-pot reads, and the arguments that hold a msgid. */
	private const FUNCTIONS = [
		'__'            => [ 0 ],
		'_e'            => [ 0 ],
		'_x'            => [ 0 ],
		'_ex'           => [ 0 ],
		'_n'            => [ 0, 1 ],
		'_nx'           => [ 0, 1 ],
		'_n_noop'       => [ 0, 1 ],
		'_nx_noop'      => [ 0, 1 ],
		'esc_html__'    => [ 0 ],
		'esc_html_e'    => [ 0 ],
		'esc_html_x'    => [ 0 ],
		'esc_attr__'    => [ 0 ],
		'esc_attr_e'    => [ 0 ],
		'esc_attr_x'    => [ 0 ],
	];

	/** What make-pot skips (the Makefile's --exclude). */
	private const EXCLUDED = [ 'tests', 'vendor', 'node_modules', '.wordpress-org', 'assets', 'docs', 'build', '.git', '.dx-central', '.dx-io' ];

	/** The same placeholder pattern make-pot uses, without `%%`. */
	private const PLACEHOLDER = '/%(?:\d+\$)?[+-]?(?:[ 0]|\'.)?-?\d*(?:\.\d+)?[bcdeEfFgGosuxX]/';

	private static function root(): string {
		return dirname( __DIR__, 3 );
	}

	/**
	 * The WP-CLI version is pinned once, in DiluxOne/.github's tools/versions.yml,
	 * which CI reads too (#154): the Makefile installs it with that repository's
	 * tool.sh and runs it in its own PHP image, and types no WP-CLI version or
	 * image of its own (a floating `wordpress:cli` changed the extraction).
	 */
	public function test_the_makefile_installs_the_organisations_pinned_wp_cli(): void {
		$makefile = (string) file_get_contents( self::root() . '/Makefile' );
		$this->assertMatchesRegularExpression( '#scripts/tool\.sh"? wp-cli "?\$\(WP_CLI_PHAR\)#', $makefile, 'the Makefile installs WP-CLI with the organisation\'s tool.sh' );
		$this->assertSame( 1, preg_match( '/^WP_CLI_PHAR\s*\?=\s*(\S+)\s*$/m', $makefile, $m ), 'the Makefile sets where the WP-CLI phar goes' );
		$this->assertStringStartsWith( 'build/', $m[1], 'the phar goes under build/, which never ships' );
		$this->assertDoesNotMatchRegularExpression( '/wordpress:cli|WP_CLI_IMAGE|wp-cli-\d|WP_CLI_VERSION/', $makefile, 'the Makefile names no WP-CLI image or version of its own' );
		$this->assertMatchesRegularExpression( '/^WP_CLI\s*:?=\s*\$\(DOCKER_RUN\).*\$\(PHP_IMAGE\) php .*\$\(WP_CLI_PHAR\)\s*$/m', $makefile, 'the phar runs in the repository\'s PHP image' );
	}

	public function test_every_string_with_placeholders_has_a_translators_comment_make_pot_reads(): void {
		$missing = [];
		$checked = 0;
		foreach ( $this->scanned_files() as $file ) {
			foreach ( $this->calls( $file ) as $call ) {
				if ( ! $call['placeholders'] ) {
					continue;
				}
				++$checked;
				$comment = $call['comment'];
				if ( null === $comment || 0 !== strpos( $comment, 'translators:' ) ) {
					$missing[] = sprintf( '%s:%d %s', substr( $file, strlen( self::root() ) + 1 ), $call['line'], $call['msgid'] );
				}
			}
		}
		$this->assertGreaterThan( 0, $checked, 'the scan found the plugin\'s strings' );
		$this->assertSame( [], $missing, 'make-pot finds no translators comment for these strings' );
	}

	/** @return array<string, array{string, string, string}> */
	public static function the_four_strings(): array {
		return [
			'admin: the container' => [ 'includes/class-diluxone-offload-admin.php', 'the Azure Blob Storage container %s', 'translators: %s: the name of the storage container' ],
			'admin: nothing synced' => [ 'includes/class-diluxone-offload-admin.php', 'Configured for %s. Nothing synced yet.', 'translators: %s: where the files go' ],
			'offloading: local copies' => [ 'templates/admin-sync-offloading.php', 'All in the cloud · %s still has a copy here', 'translators: %s: number of files that still have a copy on this server' ],
			'sync: progress' => [ 'templates/admin-sync-sync.php', '%1$s of %2$s · %3$s%%', 'translators: 1: files in the cloud, 2: files in the library, 3: percentage' ],
		];
	}

	/** @dataProvider the_four_strings */
	#[DataProvider('the_four_strings')]
	public function test_the_string_carries_its_translators_comment( string $file, string $msgid, string $expected ): void {
		$found = array_values(
			array_filter(
				$this->calls( self::root() . '/' . $file ),
				static function ( array $call ) use ( $msgid ): bool {
					return $call['msgid'] === $msgid;
				}
			)
		);
		$this->assertCount( 1, $found, "the call that translates '$msgid'" );
		$this->assertSame( $expected, $found[0]['comment'], 'the comment make-pot attaches to the call' );
	}

	/** @return list<string> */
	private function scanned_files(): array {
		$files    = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( self::root(), \FilesystemIterator::SKIP_DOTS ),
				static function ( \SplFileInfo $entry ): bool {
					return ! ( $entry->isDir() && in_array( $entry->getFilename(), self::EXCLUDED, true ) );
				}
			)
		);
		foreach ( $iterator as $entry ) {
			if ( $entry instanceof \SplFileInfo && $entry->isFile() && 'php' === $entry->getExtension() ) {
				$files[] = $entry->getPathname();
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * The translation calls of a file, each with the comment make-pot attaches to it.
	 *
	 * @return list<array{line: int, msgid: string, placeholders: bool, comment: ?string}>
	 */
	private function calls( string $file ): array {
		$tokens = token_get_all( (string) file_get_contents( $file ) );
		$count  = count( $tokens );
		$calls  = [];
		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( ! is_array( $token ) || ! in_array( $token[0], self::name_tokens(), true ) ) {
				continue;
			}
			$name = ltrim( $token[1], '\\' );
			if ( ! isset( self::FUNCTIONS[ $name ] ) ) {
				continue;
			}
			$open = $this->next_significant( $tokens, $i + 1 );
			if ( null === $open || '(' !== $tokens[ $open ] ) {
				continue;
			}
			$previous = $this->previous_significant( $tokens, $i - 1 );
			if ( null !== $previous && is_array( $tokens[ $previous ] ) && in_array( $tokens[ $previous ][0], [ T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON ], true ) ) {
				continue;
			}
			$args = $this->literal_arguments( $tokens, $open );
			$msgs = [];
			foreach ( self::FUNCTIONS[ $name ] as $index ) {
				if ( isset( $args[ $index ] ) ) {
					$msgs[] = $args[ $index ];
				}
			}
			if ( [] === $msgs ) {
				continue;
			}
			$placeholders = false;
			foreach ( $msgs as $msg ) {
				$placeholders = $placeholders || 1 === preg_match( self::PLACEHOLDER, str_replace( '%%', '', $msg ) );
			}
			$calls[] = [
				'line'         => (int) $token[2],
				'msgid'        => $msgs[0],
				'placeholders' => $placeholders,
				'comment'      => $this->attached_comment( $tokens, $i, (int) $token[2] ),
			];
		}
		return $calls;
	}

	/** @return list<int> */
	private static function name_tokens(): array {
		$names = [ T_STRING ];
		if ( defined( 'T_NAME_FULLY_QUALIFIED' ) ) {
			$names[] = constant( 'T_NAME_FULLY_QUALIFIED' );
		}
		return $names;
	}

	/**
	 * The comment make-pot 3.x attaches to the call: the nearest comment
	 * before it, ending on the call's line or the line before, unless the
	 * comment sits right before a ternary's `?` or `:`, where the parser
	 * attaches it to nothing (make-pot 2.x still found it there).
	 *
	 * @param array<int, mixed> $tokens
	 */
	private function attached_comment( array $tokens, int $call, int $line ): ?string {
		for ( $j = $call - 1; $j >= 0; $j-- ) {
			$token = $tokens[ $j ];
			if ( ! is_array( $token ) || ( T_COMMENT !== $token[0] && T_DOC_COMMENT !== $token[0] ) ) {
				continue;
			}
			$text = rtrim( $token[1] );
			$end  = (int) $token[2] + substr_count( $text, "\n" );
			if ( $end !== $line && $end !== $line - 1 ) {
				return null;
			}
			$next = $this->next_significant( $tokens, $j + 1 );
			if ( null !== $next && ( '?' === $tokens[ $next ] || ':' === $tokens[ $next ] ) ) {
				return null;
			}
			return $this->comment_text( $text );
		}
		return null;
	}

	private function comment_text( string $comment ): string {
		if ( 0 === strpos( $comment, '//' ) || 0 === strpos( $comment, '#' ) ) {
			return trim( ltrim( $comment, '/#' ) );
		}
		$body  = (string) preg_replace( '#^/\*+|\*+/$#', '', $comment );
		$lines = array_map(
			static function ( string $l ): string {
				return trim( ltrim( trim( $l ), '*' ) );
			},
			explode( "\n", $body )
		);
		return trim( implode( ' ', array_filter( $lines, 'strlen' ) ) );
	}

	/**
	 * The arguments of a call that are a single string literal, by position.
	 *
	 * @param array<int, mixed> $tokens
	 * @return array<int, string>
	 */
	private function literal_arguments( array $tokens, int $open ): array {
		$args  = [];
		$depth = 0;
		$index = 0;
		$parts = [];
		$count = count( $tokens );
		for ( $j = $open + 1; $j < $count; $j++ ) {
			$token = $tokens[ $j ];
			if ( '(' === $token || '[' === $token || '{' === $token ) {
				++$depth;
			} elseif ( ')' === $token || ']' === $token || '}' === $token ) {
				if ( 0 === $depth ) {
					break;
				}
				--$depth;
			} elseif ( ',' === $token && 0 === $depth ) {
				$this->store_literal( $args, $index, $parts );
				++$index;
				$parts = [];
				continue;
			}
			if ( is_array( $token ) && in_array( $token[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				continue;
			}
			$parts[] = $token;
		}
		$this->store_literal( $args, $index, $parts );
		return $args;
	}

	/**
	 * @param array<int, string> $args
	 * @param list<mixed>        $parts
	 */
	private function store_literal( array &$args, int $index, array $parts ): void {
		if ( 1 !== count( $parts ) || ! is_array( $parts[0] ) || T_CONSTANT_ENCAPSED_STRING !== $parts[0][0] ) {
			return;
		}
		$args[ $index ] = $this->unquote( $parts[0][1] );
	}

	private function unquote( string $literal ): string {
		$quote = $literal[0];
		$body  = substr( $literal, 1, -1 );
		if ( "'" === $quote ) {
			return str_replace( [ "\\\\", "\\'" ], [ '\\', "'" ], $body );
		}
		return stripcslashes( $body );
	}

	/** @param array<int, mixed> $tokens */
	private function next_significant( array $tokens, int $from ): ?int {
		$count = count( $tokens );
		for ( $j = $from; $j < $count; $j++ ) {
			if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				return $j;
			}
		}
		return null;
	}

	/** @param array<int, mixed> $tokens */
	private function previous_significant( array $tokens, int $from ): ?int {
		for ( $j = $from; $j >= 0; $j-- ) {
			if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				return $j;
			}
		}
		return null;
	}
}
