<?php
namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;
use DiluxOneOffload\CloudStreamWrapper;
use DiluxOneOffload\Enums\PluginState;

/**
 * Issue #146: on the Updates and install screens the admin hooks removed the
 * whole upload_dir filter, so every media URL on the page (the admin bar's
 * site icon) pointed at the local disk instead of the bucket.
 */
class Issue146Test extends TestCase {

	private const LOCAL_URL = 'http://localhost/wp-content/uploads';

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['_test_wp_options']    = array(
			'diluxone_offload_plugin_state' => PluginState::SYNCED,
			'diluxone_offload_config'       => array(
				'cloud_provider'  => 'azure',
				'provider_config' => array(
					'storage_account' => 'issue146acct',
					'container_name'  => 'media',
					'access_key'      => base64_encode( random_bytes( 32 ) ),
				),
			),
		);
		$GLOBALS['_test_wp_transients'] = array();
		$GLOBALS['_test_wp_hooks']      = array();
		$this->resetClient();
	}

	protected function tearDown(): void {
		CloudStreamWrapper::deactivate_offloading();
		$this->resetClient();
		unset( $GLOBALS['_test_wp_options'], $GLOBALS['_test_wp_transients'], $GLOBALS['_test_wp_hooks'] );
		parent::tearDown();
	}

	/** The wrapper memoises its client per request; start from a clean one. */
	private function resetClient(): void {
		$p = new \ReflectionProperty( CloudStreamWrapper::class, 'cloud_client' );
		if ( PHP_VERSION_ID < 80100 ) { // Required before 8.1, deprecated from 8.5.
			$p->setAccessible( true );
		}
		$p->setValue( null, null );
	}

	/** @return array<string, array{0: string}> */
	public function screens(): array {
		return array(
			'update.php'         => array( 'load-update.php' ),
			'update-core.php'    => array( 'load-update-core.php' ),
			'plugin-install.php' => array( 'load-plugin-install.php' ),
			'theme-install.php'  => array( 'load-theme-install.php' ),
		);
	}

	/** @dataProvider screens */
	public function test_media_urls_keep_pointing_to_the_bucket_on_the_update_and_install_screens( string $screen_hook ): void {
		CloudStreamWrapper::activate_offloading();

		// WordPress fires the screen's load-* action, then builds the upload dir
		// through whatever upload_dir filters are still registered.
		foreach ( $GLOBALS['_test_wp_hooks']['action'][ $screen_hook ] ?? array() as $hook ) {
			call_user_func( $hook['callback'] );
		}

		$upload_dir = array(
			'path'    => '/var/www/html/wp-content/uploads/2020/11',
			'url'     => self::LOCAL_URL . '/2020/11',
			'subdir'  => '/2020/11',
			'basedir' => '/var/www/html/wp-content/uploads',
			'baseurl' => self::LOCAL_URL,
			'error'   => false,
		);
		foreach ( $GLOBALS['_test_wp_hooks']['filter']['upload_dir'] ?? array() as $filter ) {
			$upload_dir = call_user_func( $filter['callback'], $upload_dir );
		}

		$this->assertStringContainsString( 'issue146acct', $upload_dir['baseurl'], 'baseurl on ' . $screen_hook . ' is the bucket, not the local disk' );
		$this->assertStringContainsString( 'issue146acct', $upload_dir['url'], 'url on ' . $screen_hook . ' is the bucket, not the local disk' );
	}
}
