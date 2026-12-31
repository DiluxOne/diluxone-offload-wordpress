<?php
namespace Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;

/**
 * The step "Open an issue and notify the pull request when main is broken"
 * of the real-storage workflows (#216): it is read from the two workflow
 * files as text and its script is run with bash against a stub `gh`, so
 * nothing here touches the network. The PHP each suite's job sets up is
 * checked here too (#163).
 */
class RealStorageNotificationTest extends TestCase {

	private const STEP_NAME = 'Open an issue and notify the pull request when main is broken';

	private const SHA = 'abcdef1234567890abcdef1234567890abcdef12';

	private const RUN_URL = 'https://github.com/DiluxOne/diluxone-offload-wordpress/actions/runs/42';

	private const CODE_OWNER = 'fake-owner';

	/**
	 * The suites, in the order their steps appear in each file.
	 *
	 * @var array<string, list<string>>
	 */
	private const SUITES = [
		'.github/workflows/tests-real-azure.yml' => [ 'Azure' ],
		'.github/workflows/tests-real-s3.yml'    => [ 'S3', 'R2', 'B2', 'Google' ],
	];

	/** @var list<string> */
	private $dirs = [];

	protected function tearDown(): void {
		foreach ( $this->dirs as $dir ) {
			exec( 'rm -rf ' . escapeshellarg( $dir ) );
		}
		$this->dirs = [];
	}

	// C1 -----------------------------------------------------------------

	public function test_each_suite_opens_an_issue_of_its_own_naming_the_code_owner(): void {
		foreach ( [ 'push', 'schedule' ] as $event ) {
			foreach ( $this->steps() as $step ) {
				$where = $step['file'] . ':' . $step['line'] . " ($event)";
				$run   = $this->run_step( $step, $event, [] );
				$this->assertSame( 0, $run['status'], "$where exits 0 when GitHub accepts everything:\n" . $run['output'] );

				$creates = $this->calls( $run, [ 'issue', 'create' ] );
				$this->assertCount( 1, $creates, "$where opens exactly one issue" );
				$args = $creates[0];
				$this->assertSame( $this->title( $step['suite'] ), $this->option( $args, '--title' ), "$where titles the issue with its suite and the commit" );
				$body = (string) $this->option( $args, '--body' );
				$this->assertStringContainsString( self::RUN_URL, $body, "$where links the run" );
				$this->assertStringContainsString( '@' . self::CODE_OWNER, $body, "$where mentions the code owner" );
				$this->assertStringNotContainsString( '@DiluxOne', $body, "$where does not mention the organisation" );
				foreach ( $args as $arg ) {
					$this->assertDoesNotMatchRegularExpression( '/^--(label|assignee)(=|$)|^-[la]$/', $arg, "$where opens its issue with no label and no assignee" );
				}
			}
		}
	}

	public function test_the_pull_requests_author_is_mentioned_when_another_person(): void {
		foreach ( $this->steps() as $step ) {
			$where = $step['file'] . ':' . $step['line'];

			$run  = $this->run_step( $step, 'push', [ 'STUB_PR_NUMBER' => '7', 'STUB_PR_AUTHOR' => 'someone-else' ] );
			$body = (string) $this->option( $this->calls( $run, [ 'issue', 'create' ] )[0] ?? [], '--body' );
			$this->assertStringContainsString( '@' . self::CODE_OWNER, $body, "$where mentions the code owner" );
			$this->assertStringContainsString( '@someone-else', $body, "$where mentions the pull request's author" );
			$this->assertStringContainsString( '#7', $body, "$where names the pull request" );

			$run  = $this->run_step( $step, 'push', [ 'STUB_PR_NUMBER' => '7', 'STUB_PR_AUTHOR' => 'Fake-Owner' ] );
			$body = (string) $this->option( $this->calls( $run, [ 'issue', 'create' ] )[0] ?? [], '--body' );
			$this->assertSame( 1, substr_count( strtolower( $body ), '@' . self::CODE_OWNER ), "$where mentions the code owner once when they wrote the pull request" );
		}
	}

	public function test_without_a_code_owner_the_issue_is_still_opened_and_the_log_says_so(): void {
		foreach ( $this->steps() as $step ) {
			$where = $step['file'] . ':' . $step['line'];
			$run   = $this->run_step( $step, 'push', [], "/docs/ @someone\n" );
			$this->assertSame( 0, $run['status'], "$where exits 0:\n" . $run['output'] );
			$creates = $this->calls( $run, [ 'issue', 'create' ] );
			$this->assertCount( 1, $creates, "$where still opens its issue" );
			$this->assertStringNotContainsString( '@', (string) $this->option( $creates[0], '--body' ), "$where mentions nobody" );
			$this->assertStringContainsString( '::warning::.github/CODEOWNERS', $run['output'], "$where says there is no code owner" );
		}
	}

	/**
	 * #163: the jobs install composer.json's dev tools on the runner, and
	 * composer.json requires PHP 8.3, the plugin's minimum.
	 */
	public function test_every_suites_job_sets_up_php_8_3_or_newer(): void {
		foreach ( self::SUITES as $file => $suites ) {
			$text = (string) file_get_contents( dirname( __DIR__, 3 ) . '/' . $file );
			preg_match_all( "/^\\s*php-version:\\s*'?([\\d.]+)'?\\s*$/m", $text, $found );
			$this->assertCount( count( $suites ), $found[1], "$file sets up PHP once in each suite's job" );
			foreach ( $found[1] as $version ) {
				$this->assertTrue( version_compare( $version, '8.3', '>=' ), "$file sets up PHP $version, older than the plugin's minimum, 8.3" );
			}
		}
	}

	// C2 -----------------------------------------------------------------

	public function test_an_open_issue_of_the_same_suite_and_commit_gets_a_comment(): void {
		foreach ( $this->steps() as $step ) {
			$where = $step['file'] . ':' . $step['line'];
			$open  = (string) json_encode(
				[
					[
						'number' => 31,
						'title'  => $this->title( $step['suite'] ),
					],
				]
			);
			$run   = $this->run_step( $step, 'push', [ 'STUB_OPEN_ISSUES' => $open ] );
			$this->assertSame( 0, $run['status'], "$where exits 0:\n" . $run['output'] );
			$this->assertCount( 0, $this->calls( $run, [ 'issue', 'create' ] ), "$where opens no second issue" );
			$comments = $this->calls( $run, [ 'issue', 'comment', '31' ] );
			$this->assertCount( 1, $comments, "$where comments on the open issue" );
			$this->assertStringContainsString( self::RUN_URL, (string) $this->option( $comments[0], '--body' ), "$where links the run in its comment" );
		}
	}

	public function test_another_suites_open_issue_on_the_same_commit_is_not_reused(): void {
		$steps = $this->steps();
		foreach ( $steps as $step ) {
			$where  = $step['file'] . ':' . $step['line'];
			$others = [];
			foreach ( $steps as $other ) {
				if ( $other['suite'] !== $step['suite'] ) {
					$others[] = [
						'number' => count( $others ) + 50,
						'title'  => $this->title( $other['suite'] ),
					];
				}
			}
			$run = $this->run_step( $step, 'push', [ 'STUB_OPEN_ISSUES' => (string) json_encode( $others ) ] );
			$this->assertSame( 0, $run['status'], "$where exits 0:\n" . $run['output'] );
			$this->assertCount( 0, $this->calls( $run, [ 'issue', 'comment' ] ), "$where does not comment on another suite's issue" );
			$creates = $this->calls( $run, [ 'issue', 'create' ] );
			$this->assertCount( 1, $creates, "$where opens an issue of its own" );
			$this->assertSame( $this->title( $step['suite'] ), $this->option( $creates[0], '--title' ), "$where titles it with its own suite" );
		}
	}

	// C3 -----------------------------------------------------------------

	public function test_the_pull_request_gets_its_comment_even_when_the_issue_is_refused(): void {
		foreach ( [ '', '1' ] as $refused ) {
			foreach ( $this->steps() as $step ) {
				$where = $step['file'] . ':' . $step['line'] . ( $refused ? ' (issue refused)' : '' );
				$run   = $this->run_step(
					$step,
					'push',
					[
						'STUB_PR_NUMBER'    => '7',
						'STUB_PR_AUTHOR'    => 'someone-else',
						'STUB_CREATE_FAILS' => $refused,
					]
				);
				$comments = $this->calls( $run, [ 'pr', 'comment', '7' ] );
				$this->assertCount( 1, $comments, "$where comments on the pull request:\n" . $run['output'] );
				$this->assertStringContainsString( self::RUN_URL, (string) $this->option( $comments[0], '--body' ), "$where links the run on the pull request" );
				$this->assertStringContainsString( '(' . $step['suite'] . ')', (string) $this->option( $comments[0], '--body' ), "$where names its suite on the pull request" );
			}
		}
	}

	// C4 -----------------------------------------------------------------

	public function test_a_refused_issue_fails_the_step_and_says_why(): void {
		foreach ( $this->steps() as $step ) {
			$where = $step['file'] . ':' . $step['line'];
			$run   = $this->run_step( $step, 'schedule', [ 'STUB_CREATE_FAILS' => '1' ] );
			$this->assertNotSame( 0, $run['status'], "$where fails when GitHub refuses the issue:\n" . $run['output'] );
			$this->assertStringContainsString( 'Resource not accessible by integration', $run['output'], "$where keeps GitHub's reason in the log" );
			$this->assertMatchesRegularExpression(
				'/^::error::.*' . preg_quote( $this->title( $step['suite'] ), '/' ) . '/m',
				$run['output'],
				"$where says in an error annotation which issue it could not open"
			);
		}
	}

	public function test_a_refused_lookup_still_opens_the_issue(): void {
		foreach ( $this->steps() as $step ) {
			$where = $step['file'] . ':' . $step['line'];

			$run = $this->run_step( $step, 'push', [ 'STUB_API_FAILS' => '1' ] );
			$this->assertNotSame( 0, $run['status'], "$where fails when it cannot tell which pull request to notify" );
			$this->assertStringContainsString( '::error::could not read the pull request', $run['output'], "$where says so" );
			$creates = $this->calls( $run, [ 'issue', 'create' ] );
			$this->assertCount( 1, $creates, "$where still opens its issue" );
			$this->assertStringNotContainsString( 'message', (string) $this->option( $creates[0], '--body' ), "$where does not take GitHub's error for a pull request" );
			$this->assertCount( 0, $this->calls( $run, [ 'pr', 'comment' ] ), "$where comments on no pull request" );

			$run = $this->run_step( $step, 'push', [ 'STUB_LIST_FAILS' => '1' ] );
			$this->assertCount( 1, $this->calls( $run, [ 'issue', 'create' ] ), "$where opens an issue when it cannot look for one" );
			$this->assertStringContainsString( '::warning::could not look for an open issue', $run['output'], "$where says so" );
		}
	}

	// C5 -----------------------------------------------------------------

	public function test_no_step_passes_a_label_an_assignee_or_another_suites_title(): void {
		$this->assertSame( [], $this->problems( $this->steps() ) );
	}

	public function test_a_label_an_assignee_or_a_shared_title_is_named_with_its_file_and_line(): void {
		$steps = $this->steps();

		$label = $this->mutate( $steps, 2, 'gh issue create --title "$title"', 'gh issue create --title "$title" --label bug' );
		$this->assertContains( $label['where'] . ': passes --label to gh issue', $this->problems( $label['steps'] ) );

		$assignee = $this->mutate( $steps, 0, 'gh issue create --title "$title"', 'gh issue create --assignee someone --title "$title"' );
		$this->assertContains( $assignee['where'] . ': passes --assignee to gh issue', $this->problems( $assignee['steps'] ) );

		$shared = $this->mutate( $steps, 3, 'Real-storage suite (B2)', 'Real-storage suite (R2)' );
		$this->assertContains( $shared['where'] . ': the title does not name its suite (B2)', $this->problems( $shared['steps'] ) );
		$this->assertContains( $shared['where'] . ': the title is also the one of ' . $steps[2]['file'] . ':' . $this->title_line( $steps[2] ), $this->problems( $shared['steps'] ) );

		$owner = $this->mutate( $steps, 1, 'owner="$(', 'org="${{ github.repository_owner }}"; owner="$(' );
		$this->assertContains( $owner['where'] . ': mentions github.repository_owner, an organisation nobody is notified through', $this->problems( $owner['steps'] ) );
	}

	/**
	 * What is wrong with the notification steps, one line each, starting
	 * with the file and the line.
	 *
	 * @param list<array{file: string, line: int, suite: string, lines: array<int, string>, script: string}> $steps
	 * @return list<string>
	 */
	private function problems( array $steps ): array {
		$problems = [];
		$titles   = [];
		foreach ( $steps as $step ) {
			$has_title = false;
			foreach ( $step['lines'] as $number => $text ) {
				$where = $step['file'] . ':' . $number;
				if ( preg_match( '/\bgh\s+issue\b/', $text ) ) {
					foreach ( [ 'label', 'assignee' ] as $flag ) {
						if ( preg_match( '/\s--(add-)?' . $flag . '\b|\s-' . $flag[0] . '\s/', $text ) ) {
							$problems[] = "$where: passes --$flag to gh issue";
						}
					}
				}
				if ( false !== strpos( $text, 'repository_owner' ) ) {
					$problems[] = "$where: mentions github.repository_owner, an organisation nobody is notified through";
				}
				if ( preg_match( '/^\s*title="([^"]*)"/', $text, $m ) ) {
					$has_title = true;
					if ( false === strpos( $m[1], '(' . $step['suite'] . ')' ) ) {
						$problems[] = "$where: the title does not name its suite ({$step['suite']})";
					}
					if ( isset( $titles[ $m[1] ] ) ) {
						$problems[] = "$where: the title is also the one of " . $titles[ $m[1] ];
					}
					$titles[ $m[1] ] = $where;
				}
			}
			if ( ! $has_title ) {
				$problems[] = $step['file'] . ':' . $step['line'] . ': the step sets no title="…"';
			}
		}
		return $problems;
	}

	/**
	 * A copy of the steps with one replacement made in the first line of a
	 * step that holds the text, and that line's location.
	 *
	 * @param list<array{file: string, line: int, suite: string, lines: array<int, string>, script: string}> $steps
	 * @return array{steps: list<array{file: string, line: int, suite: string, lines: array<int, string>, script: string}>, where: string}
	 */
	private function mutate( array $steps, int $index, string $search, string $replace ): array {
		foreach ( $steps[ $index ]['lines'] as $number => $text ) {
			if ( false !== strpos( $text, $search ) ) {
				$steps[ $index ]['lines'][ $number ] = str_replace( $search, $replace, $text );
				return [
					'steps' => $steps,
					'where' => $steps[ $index ]['file'] . ':' . $number,
				];
			}
		}
		$this->fail( $steps[ $index ]['file'] . ':' . $steps[ $index ]['line'] . " has no line with $search" );
	}

	/**
	 * The line number of a step's title="…".
	 *
	 * @param array{file: string, line: int, suite: string, lines: array<int, string>, script: string} $step
	 */
	private function title_line( array $step ): int {
		foreach ( $step['lines'] as $number => $text ) {
			if ( preg_match( '/^\s*title="/', $text ) ) {
				return $number;
			}
		}
		return 0;
	}

	// Helpers ------------------------------------------------------------

	private function title( string $suite ): string {
		return 'Real-storage suite (' . $suite . ') failed on main (' . substr( self::SHA, 0, 7 ) . ')';
	}

	/**
	 * The five notification steps: their file, the line of their name, the
	 * suite they belong to, their lines and their `run:` script.
	 *
	 * @return list<array{file: string, line: int, suite: string, lines: array<int, string>, script: string}>
	 */
	private function steps(): array {
		$root  = dirname( __DIR__, 3 );
		$steps = [];
		foreach ( self::SUITES as $file => $suites ) {
			$lines = explode( "\n", (string) file_get_contents( $root . '/' . $file ) );
			$found = [];
			foreach ( $lines as $i => $text ) {
				if ( trim( $text ) === '- name: ' . self::STEP_NAME ) {
					$found[] = $i;
				}
			}
			$this->assertCount( count( $suites ), $found, "$file has one notification step per suite" );
			foreach ( $found as $n => $start ) {
				$indent = strlen( $lines[ $start ] ) - strlen( ltrim( $lines[ $start ] ) );
				$own    = [];
				for ( $i = $start; $i < count( $lines ); $i++ ) {
					$text  = $lines[ $i ];
					$depth = strlen( $text ) - strlen( ltrim( $text ) );
					if ( $i > $start && '' !== trim( $text ) && $depth <= $indent ) {
						break;
					}
					$own[ $i + 1 ] = $text;
				}
				$steps[] = [
					'file'   => $file,
					'line'   => $start + 1,
					'suite'  => $suites[ $n ],
					'lines'  => $own,
					'script' => $this->script( $own, $file . ':' . ( $start + 1 ) ),
				];
			}
		}
		return $steps;
	}

	/**
	 * The `run: |` block of a step, dedented.
	 *
	 * @param array<int, string> $lines The step's lines, by line number.
	 */
	private function script( array $lines, string $where ): string {
		$script = [];
		$key    = null;
		$body   = null;
		foreach ( $lines as $text ) {
			if ( null === $key ) {
				if ( preg_match( '/^(\s*)run:\s*\|\s*$/', $text, $m ) ) {
					$key = strlen( $m[1] );
				}
				continue;
			}
			$depth = strlen( $text ) - strlen( ltrim( $text ) );
			if ( '' !== trim( $text ) && $depth <= $key ) {
				break;
			}
			if ( null === $body && '' !== trim( $text ) ) {
				$body = $depth;
			}
			$script[] = (string) substr( $text, (int) $body );
		}
		$this->assertNotNull( $key, "$where has a run: | script" );
		return implode( "\n", $script ) . "\n";
	}

	/**
	 * Runs a step's script with bash, in a directory of its own holding a
	 * fake CODEOWNERS, with the stub `gh` as a shell function that bash
	 * reads from BASH_ENV: an executable file would not run where the
	 * temporary directory is mounted noexec, as in the sandbox of the
	 * pull request's Test first check.
	 *
	 * @param array{file: string, line: int, suite: string, lines: array<int, string>, script: string} $step
	 * @param array<string, string>                                                                    $stub What the stub answers.
	 * @return array{status: int, output: string, calls: list<list<string>>}
	 */
	private function run_step( array $step, string $event, array $stub, string $codeowners = "* @fake-owner\n" ): array {
		if ( '' === trim( (string) shell_exec( 'command -v bash' ) ) ) {
			$this->markTestSkipped( 'bash is not installed' );
		}
		$dir          = sys_get_temp_dir() . '/dx-notify-' . bin2hex( random_bytes( 6 ) );
		$this->dirs[] = $dir;
		mkdir( $dir . '/.github', 0777, true );
		file_put_contents( $dir . '/.github/CODEOWNERS', $codeowners );
		file_put_contents( $dir . '/gh.php', $this->stub_source() );
		file_put_contents( $dir . '/gh.sh', 'gh() { ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $dir . '/gh.php' ) . " \"\$@\"; }\n" );

		$script = strtr(
			$step['script'],
			[
				'${{ github.repository }}' => 'DiluxOne/diluxone-offload-wordpress',
				'${{ github.event_name }}' => $event,
			]
		);
		$this->assertStringNotContainsString( '${{', $script, $step['file'] . ':' . $step['line'] . ' uses only the expressions this test knows' );
		file_put_contents( $dir . '/step.sh', $script );

		$env = array_merge(
			[
				'PATH'     => (string) getenv( 'PATH' ),
				'BASH_ENV' => $dir . '/gh.sh',
				'HOME'     => $dir,
				'GH_TOKEN' => 'fake',
				'RUN_URL'  => self::RUN_URL,
				'SHA'      => self::SHA,
				'STUB_LOG' => $dir . '/calls.log',
			],
			$stub
		);
		$proc = proc_open(
			[ 'bash', '-e', $dir . '/step.sh' ],
			[ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'redirect', 1 ] ],
			$pipes,
			$dir,
			$env
		);
		$this->assertIsResource( $proc );
		fclose( $pipes[0] );
		$output = (string) stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		$status = proc_close( $proc );

		$calls = [];
		if ( is_file( $dir . '/calls.log' ) ) {
			foreach ( file( $dir . '/calls.log', FILE_IGNORE_NEW_LINES ) ?: [] as $line ) {
				$decoded = json_decode( $line, true );
				if ( is_array( $decoded ) ) {
					$calls[] = array_map( 'strval', $decoded );
				}
			}
		}
		return [ 'status' => $status, 'output' => $output, 'calls' => $calls ];
	}

	/**
	 * The stub `gh`. It records its arguments, one JSON line per call, and
	 * answers from the environment:
	 * - `api repos/…/commits/<sha>/pulls --jq …`: "<number> <author>" from
	 *   STUB_PR_NUMBER and STUB_PR_AUTHOR, nothing when there is no number
	 *   (what the step's jq filter prints from GitHub's answer);
	 * - `issue list --jq …`: the open issues of STUB_OPEN_ISSUES (a JSON
	 *   list of {number, title}) that GitHub's search would return; when the
	 *   filter selects an exact title, only the issue with that title, else
	 *   the first one found, as an unfiltered `.[0].number` would;
	 * - `issue create`: fails with GitHub's message when STUB_CREATE_FAILS
	 *   is set;
	 * - `api` and `issue list` fail too, with STUB_API_FAILS (GitHub's
	 *   answer on stdout, as the real gh prints it) and STUB_LIST_FAILS;
	 * - anything else succeeds silently.
	 */
	private function stub_source(): string {
		return <<<'PHP'
<?php
$args = array_slice( $argv, 1 );
file_put_contents( (string) getenv( 'STUB_LOG' ), json_encode( $args ) . "\n", FILE_APPEND );
$option = function ( $name ) use ( $args ) {
	$i = array_search( $name, $args, true );
	return false === $i ? null : ( $args[ $i + 1 ] ?? null );
};
$command = implode( ' ', array_slice( $args, 0, 2 ) );
if ( 'api' === ( $args[0] ?? '' ) ) {
	if ( '' !== (string) getenv( 'STUB_API_FAILS' ) ) {
		echo '{"message":"Server Error","status":"500"}';
		fwrite( STDERR, "gh: Server Error (HTTP 500)\n" );
		exit( 1 );
	}
	if ( preg_match( '#^repos/[^/]+/[^/]+/commits/[0-9a-f]+/pulls$#', (string) ( $args[1] ?? '' ) ) && '' !== (string) getenv( 'STUB_PR_NUMBER' ) ) {
		echo getenv( 'STUB_PR_NUMBER' ) . ' ' . getenv( 'STUB_PR_AUTHOR' ) . "\n";
	}
	exit( 0 );
}
if ( 'issue list' === $command ) {
	if ( '' !== (string) getenv( 'STUB_LIST_FAILS' ) ) {
		fwrite( STDERR, "HTTP 500: Server Error\n" );
		exit( 1 );
	}
	$open = json_decode( (string) getenv( 'STUB_OPEN_ISSUES' ), true ) ?: [];
	$jq   = (string) $option( '--jq' );
	if ( preg_match( '/select\(\.title == "([^"]*)"\)/', $jq, $m ) ) {
		foreach ( $open as $issue ) {
			if ( $issue['title'] === $m[1] ) {
				echo $issue['number'] . "\n";
				break;
			}
		}
	} elseif ( $open ) {
		echo $open[0]['number'] . "\n";
	}
	exit( 0 );
}
if ( 'issue create' === $command ) {
	if ( '' !== (string) getenv( 'STUB_CREATE_FAILS' ) ) {
		fwrite( STDERR, "GraphQL: Resource not accessible by integration (createIssue)\n" );
		exit( 1 );
	}
	echo "https://github.com/DiluxOne/diluxone-offload-wordpress/issues/999\n";
	exit( 0 );
}
exit( 0 );
PHP;
	}

	/**
	 * The calls of the stub that start with the given words.
	 *
	 * @param array{status: int, output: string, calls: list<list<string>>} $run
	 * @param list<string>                                                  $words
	 * @return list<list<string>>
	 */
	private function calls( array $run, array $words ): array {
		return array_values(
			array_filter(
				$run['calls'],
				function ( array $call ) use ( $words ): bool {
					return array_slice( $call, 0, count( $words ) ) === $words;
				}
			)
		);
	}

	/**
	 * The value after an option in a call's arguments.
	 *
	 * @param list<string> $args
	 */
	private function option( array $args, string $name ): ?string {
		$i = array_search( $name, $args, true );
		return false === $i ? null : ( $args[ $i + 1 ] ?? null );
	}
}
