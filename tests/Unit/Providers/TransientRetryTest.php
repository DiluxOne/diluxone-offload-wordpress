<?php
namespace Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use DiluxOneOffload\Interfaces\CloudStorageClientInterface;
use DiluxOneOffload\Providers\AzureProvider;
use DiluxOneOffload\Providers\S3CompatibleProvider;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A transient answer (500, 502, 503, 504, a dropped connection) is asked
 * again, up to three times in all, on both providers; a client error and a
 * timeout are not. Backblaze B2 answers 500 "internal incident" to about one
 * upload in a hundred: without this, that upload (a thumbnail, say) is lost.
 */
class TransientRetryTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['_test_wp_options']    = array();
		$GLOBALS['_test_wp_transients'] = array();
		$GLOBALS['_test_wp_http_log']   = array();
		unset( $GLOBALS['_test_wp_http'] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['_test_wp_http'], $GLOBALS['_test_wp_http_log'], $GLOBALS['_test_wp_transients'], $GLOBALS['_test_wp_options'] );
		parent::tearDown();
	}

	/** @return array<string, array{\Closure(): CloudStorageClientInterface, int, int}> What each answers to a PUT and to a DELETE that worked. */
	public static function providers(): array {
		return array(
			'azure' => array(
				fn() => new AzureProvider( array( 'storage_account' => 'racct', 'container_name' => 'media', 'access_key' => base64_encode( random_bytes( 32 ) ) ) ),
				201,
				202,
			),
			's3'    => array(
				fn() => new S3CompatibleProvider(
					array(
						'preset'            => 'custom',
						'endpoint'          => 'https://s3.example.com',
						'region'            => 'us-east-1',
						'bucket'            => 'media',
						'access_key_id'     => 'AKIDUNIT',
						'secret_access_key' => 'unit-secret',
						'public_url'        => 'https://cdn.example.com',
						'path_style'        => true,
					)
				),
				200,
				204,
			),
		);
	}

	private static function reply( int $code, string $body = '' ): array {
		return array( 'response' => array( 'code' => $code, 'message' => '' ), 'body' => $body, 'headers' => array() );
	}

	/** Answers in turn, the last one for every request after. */
	private function answers( array $answers ): void {
		$GLOBALS['_test_wp_http'] = function () use ( &$answers ) {
			return count( $answers ) > 1 ? array_shift( $answers ) : $answers[0];
		};
	}

	private function tmp(): string {
		$f = (string) tempnam( sys_get_temp_dir(), 'tr' );
		file_put_contents( $f, str_repeat( 'x', 2048 ) );
		return $f;
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_an_upload_that_meets_a_transient_error_goes_through_on_a_retry( \Closure $make, int $created, int $deleted ): void {
		foreach ( array( 500, 502, 503, 504, 429 ) as $status ) {
			$GLOBALS['_test_wp_http_log'] = array();
			$this->answers( array( self::reply( $status, 'internal incident' ), self::reply( $created ) ) );
			$result = $make()->upload_file( $this->tmp(), 'uploads/2026/09/thumb-150x150.png' );
			$this->assertTrue( $result['success'], "after a $status: " . ( $result['error'] ?? '' ) );
			$this->assertCount( 2, $GLOBALS['_test_wp_http_log'], "one retry after a $status" );
		}
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_dropped_connection_is_retried_too( \Closure $make, int $created, int $deleted ): void {
		$this->answers( array( new \WP_Error( 'http_request_failed', 'cURL error 56: Connection reset by peer' ), self::reply( $created ) ) );
		$this->assertTrue( $make()->upload_file( $this->tmp(), 'uploads/a.png' )['success'] );
		$this->assertCount( 2, $GLOBALS['_test_wp_http_log'] );
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_three_transient_errors_in_a_row_fail_with_the_last_answer( \Closure $make, int $created, int $deleted ): void {
		$this->answers( array( self::reply( 503, 'slow down' ) ) );
		$result = $make()->upload_file( $this->tmp(), 'uploads/a.png' );
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( '503', $result['error'] );
		$this->assertCount( 3, $GLOBALS['_test_wp_http_log'], 'three attempts, no more' );
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_client_error_is_not_retried( \Closure $make, int $created, int $deleted ): void {
		foreach ( array( 400, 403, 404, 409 ) as $status ) {
			$GLOBALS['_test_wp_http_log'] = array();
			$this->answers( array( self::reply( $status ) ) );
			$this->assertFalse( $make()->upload_file( $this->tmp(), 'uploads/a.png' )['success'] );
			$this->assertCount( 1, $GLOBALS['_test_wp_http_log'], "a $status is the request's fault or the key's" );
		}
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_timeout_is_not_retried( \Closure $make, int $created, int $deleted ): void {
		$this->answers( array( new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds' ) ) );
		$this->assertFalse( $make()->upload_file( $this->tmp(), 'uploads/a.png' )['success'] );
		$this->assertCount( 1, $GLOBALS['_test_wp_http_log'], 'the time is already spent' );
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_deletes_and_checks_are_retried_as_well( \Closure $make, int $created, int $deleted ): void {
		$this->answers( array( self::reply( 500 ), self::reply( $deleted ) ) );
		$this->assertTrue( $make()->delete_file( 'uploads/a.png' )['success'] );
		$this->assertCount( 2, $GLOBALS['_test_wp_http_log'] );

		$GLOBALS['_test_wp_http_log'] = array();
		$this->answers( array( self::reply( 503 ), self::reply( 200 ) ) );
		$this->assertTrue( $make()->file_exists( 'uploads/a.png' ) );
		$this->assertCount( 2, $GLOBALS['_test_wp_http_log'] );
	}

	/**
	 * Google allows one change a second to the same object: a delete right
	 * after WordPress wrote the file (an edit, a thumbnail) gets a 429, and
	 * without a retry the object stays stored and billed after its attachment
	 * is gone.
	 *
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_throttled_delete_waits_and_goes_through( \Closure $make, int $created, int $deleted ): void {
		$provider = $make();
		$throttle = new \ReflectionProperty( get_class( $provider ), 'throttle_pause' );
		if ( PHP_VERSION_ID < 80100 ) { // Required before 8.1, deprecated from 8.5.
			$throttle->setAccessible( true );
		}
		$throttle->setValue( null, 200000 );
		try {
			$this->answers( array( self::reply( 429, '<Error><Code>SlowDown</Code></Error>' ), self::reply( $deleted ) ) );
			$started = hrtime( true );
			$this->assertTrue( $provider->delete_file( 'uploads/2026/10/photo-e1791012026924.png' )['success'] );
			$this->assertGreaterThanOrEqual( 0.2, ( hrtime( true ) - $started ) / 1e9, 'the retry waited the throttle pause' );
			$this->assertCount( 2, $GLOBALS['_test_wp_http_log'] );
		} finally {
			$throttle->setValue( null, 0 );
		}
	}

	/**
	 * A 429 that says how long to wait is waited that long, up to the cap.
	 *
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_throttled_answer_s_retry_after_is_honoured_up_to_the_cap( \Closure $make, int $created, int $deleted ): void {
		$provider = $make();
		$cap      = new \ReflectionProperty( get_class( $provider ), 'max_retry_after' );
		if ( PHP_VERSION_ID < 80100 ) { // Required before 8.1, deprecated from 8.5.
			$cap->setAccessible( true );
		}
		$cap->setValue( null, 1 );
		try {
			$throttled            = self::reply( 429 );
			$throttled['headers'] = array( 'retry-after' => '30' );
			$this->answers( array( $throttled, self::reply( $deleted ) ) );
			$started = hrtime( true );
			$this->assertTrue( $provider->delete_file( 'uploads/a.png' )['success'] );
			$waited = ( hrtime( true ) - $started ) / 1e9;
			$this->assertGreaterThanOrEqual( 1.0, $waited, 'Retry-After was honoured' );
			$this->assertLessThan( 3.0, $waited, 'but only up to the cap, not 30 s' );
		} finally {
			$cap->setValue( null, 5 );
		}
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_post_is_sent_once( \Closure $make, int $created, int $deleted ): void {
		// S3's start and commit of a multipart upload: a start that worked but
		// answered 500 would leave a billed upload behind if sent again.
		$this->answers( array( self::reply( 500 ) ) );
		$send = new \ReflectionMethod( $make(), 'send_with_retry' );
		if ( PHP_VERSION_ID < 80100 ) { // Required before 8.1, deprecated from 8.5.
			$send->setAccessible( true );
		}
		$send->invoke( $make(), 'https://s3.example.com/media/a.bin?uploads=', array( 'method' => 'POST' ) );
		$this->assertCount( 1, $GLOBALS['_test_wp_http_log'] );
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_slow_transient_answer_is_not_asked_again( \Closure $make, int $created, int $deleted ): void {
		$provider = $make();
		$slow     = new \ReflectionProperty( get_class( $provider ), 'slow_answer' );
		if ( PHP_VERSION_ID < 80100 ) { // Required before 8.1, deprecated from 8.5.
			$slow->setAccessible( true );
		}
		$slow->setValue( null, 0.0 ); // Every answer counts as slow.
		try {
			$this->answers( array( self::reply( 503 ), self::reply( $created ) ) );
			$this->assertFalse( $provider->upload_file( $this->tmp(), 'uploads/a.png' )['success'] );
			$this->assertCount( 1, $GLOBALS['_test_wp_http_log'], 'waiting again would cost several times the timeout' );
		} finally {
			$slow->setValue( null, 10.0 );
		}
	}

	/**
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_listing_that_meets_a_5xx_is_asked_three_times_not_nine( \Closure $make, int $created, int $deleted ): void {
		$this->answers( array( self::reply( 503 ) ) );
		try {
			$make()->list_files( 'uploads/' );
			$this->fail( 'expected an exception' );
		} catch ( \Exception $e ) {
			$this->assertStringContainsString( '503', $e->getMessage() );
		}
		$this->assertCount( 3, $GLOBALS['_test_wp_http_log'], 'the listing does not retry what the request already retried' );
	}

	/**
	 * WordPress' Requests library hands a body to curl only when !empty($data),
	 * and empty('0') is true: a one-byte body "0" went out with no body and no
	 * Content-Length (a 411 from Google, issue #71). That body is given to the
	 * handle through http_api_curl, for that request only.
	 *
	 * @dataProvider providers
	 * @param \Closure(): CloudStorageClientInterface $make
	 */
	#[DataProvider('providers')]
	public function test_a_body_php_calls_empty_is_still_sent( \Closure $make, int $created, int $deleted ): void {
		if ( ! function_exists( 'curl_init' ) ) {
			$this->markTestSkipped( 'ext-curl' );
		}
		$GLOBALS['_test_wp_hooks'] = array();
		$zero                      = (string) tempnam( sys_get_temp_dir(), 'tr' );
		file_put_contents( $zero, '0' );

		$seen                     = array();
		$GLOBALS['_test_wp_http'] = function ( string $method, string $url, array $args ) use ( &$seen, $created ) {
			$seen[] = $GLOBALS['_test_wp_hooks']['action']['http_api_curl'] ?? array();
			return self::reply( $created );
		};

		$provider = $make();
		$this->assertTrue( $provider->upload_file( $zero, 'uploads/2026/09/zero.txt' )['success'] );
		$this->assertCount( 1, $seen );
		$this->assertCount( 1, $seen[0], 'one callback on http_api_curl while the request is sent' );
		$this->assertSame( array(), $GLOBALS['_test_wp_hooks']['action']['http_api_curl'], 'and none once it is answered' );

		// The callback gives the handle the byte: the request states Content-Length: 1
		// and carries it. Read back from a socket of this process, once curl gave up waiting.
		$server = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );
		$this->assertNotFalse( $server, (string) $errstr );
		$handle = curl_init( 'http://' . stream_socket_get_name( $server, false ) . '/' );
		curl_setopt( $handle, CURLOPT_CUSTOMREQUEST, 'PUT' );
		curl_setopt( $handle, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $handle, CURLOPT_TIMEOUT_MS, 500 );
		curl_setopt( $handle, CURLOPT_HTTPHEADER, array( 'Expect:' ) );
		( $seen[0][0]['callback'] )( $handle );
		curl_exec( $handle );
		$client = stream_socket_accept( $server, 1 );
		$this->assertNotFalse( $client );
		stream_set_timeout( $client, 1 );
		$request = (string) stream_get_contents( $client );
		fclose( $client );
		fclose( $server );
		$this->assertStringContainsStringIgnoringCase( "\r\nContent-Length: 1\r\n", $request );
		$this->assertStringEndsWith( "\r\n\r\n0", $request );

		// Any other body goes the usual way, with no hook.
		$one = (string) tempnam( sys_get_temp_dir(), 'tr' );
		file_put_contents( $one, '1' );
		$seen = array();
		$this->assertTrue( $provider->upload_file( $one, 'uploads/2026/09/one.txt' )['success'] );
		$this->assertSame( array(), $seen[0] );
		unlink( $zero );
		unlink( $one );
	}
}
