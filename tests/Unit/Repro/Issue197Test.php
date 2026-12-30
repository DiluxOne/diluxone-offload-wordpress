<?php
namespace Tests\Unit\Repro;

use PHPUnit\Framework\TestCase;
use DiluxOneOffload\CloudStreamWrapper;
use DiluxOneOffload\Enums\PluginState;

/**
 * Issue #197: on a network where site 1 offloads and site 2 does not, a request
 * on site 1 that runs switch_to_blog( 2 ) and then wp_upload_dir() gets site 2's
 * upload directory rewritten to diluxoneoffload://uploads/sites/2 and site 1's
 * cloud URL. Switching to a blog that does not offload must leave its upload
 * directory as WordPress gave it.
 */
class Issue197Test extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_test_wp_options']    = array();
		$GLOBALS['_test_wp_transients'] = array();
		$GLOBALS['_test_wp_hooks']      = array();
		unset( $GLOBALS['_test_wp_http'] );

		// Site 1, the main site of a network, is configured and synced.
		$GLOBALS['_test_multisite']                                   = array( 'enabled' => true, 'main' => true, 'blog_id' => 1 );
		$GLOBALS['_test_wp_options']['diluxone_offload_config']       = array(
			'cloud_provider'  => 'azure',
			'provider_config' => array(
				'storage_account' => 'wrapacct',
				'container_name'  => 'media',
				'access_key'      => base64_encode( random_bytes( 32 ) ),
			),
		);
		$GLOBALS['_test_wp_options']['diluxone_offload_plugin_state'] = PluginState::SYNCED;

		CloudStreamWrapper::clear_stat_cache();
		CloudStreamWrapper::clear_file_cache();
	}

	protected function tearDown(): void {
		CloudStreamWrapper::deactivate_offloading();
		CloudStreamWrapper::unregister();
		CloudStreamWrapper::clear_stat_cache();
		CloudStreamWrapper::clear_file_cache();
		unset( $GLOBALS['_test_multisite'], $GLOBALS['_test_wp_options'], $GLOBALS['_test_wp_transients'], $GLOBALS['_test_wp_hooks'] );
		parent::tearDown();
	}

	/** Runs the callbacks registered on a filter hook, in priority order, as apply_filters() would. */
	private static function run_filters( string $hook, array $value ): array {
		$registered = $GLOBALS['_test_wp_hooks']['filter'][ $hook ] ?? array();
		usort( $registered, static fn( $a, $b ) => $a['priority'] <=> $b['priority'] );
		foreach ( $registered as $filter ) {
			$value = call_user_func( $filter['callback'], $value );
		}
		return $value;
	}

	/** Runs the callbacks registered on an action hook, as do_action() would. */
	private static function run_actions( string $hook, ...$args ): void {
		foreach ( $GLOBALS['_test_wp_hooks']['action'][ $hook ] ?? array() as $action ) {
			call_user_func_array( $action['callback'], $args );
		}
	}

	public function test_switching_to_a_blog_that_does_not_offload_leaves_its_upload_dir_alone(): void {
		// A request on site 1, which offloads.
		$GLOBALS['_test_wp_options']['diluxone_offload_plugin_state'] = PluginState::OFFLOADING_ACTIVE;
		$this->assertTrue( CloudStreamWrapper::activate_offloading() );

		// switch_to_blog( 2 ): site 2 is another site of the network and has not
		// offloaded (its own options say so), then WordPress fires switch_blog.
		$GLOBALS['_test_multisite']                                   = array( 'enabled' => true, 'main' => false, 'blog_id' => 2 );
		$GLOBALS['_test_wp_options']['diluxone_offload_plugin_state'] = PluginState::NOT_CONFIGURED;
		unset( $GLOBALS['_test_wp_options']['diluxone_offload_config'] );
		self::run_actions( 'switch_blog', 2, 1, 'switch' );

		// wp_upload_dir() on site 2, as WordPress computes it before the filters.
		$native = array(
			'path'    => '/var/www/wp-content/uploads/sites/2/2026/01',
			'url'     => 'http://site2.test/wp-content/uploads/sites/2/2026/01',
			'subdir'  => '/2026/01',
			'basedir' => '/var/www/wp-content/uploads/sites/2',
			'baseurl' => 'http://site2.test/wp-content/uploads/sites/2',
			'error'   => false,
		);

		$this->assertSame(
			$native,
			self::run_filters( 'upload_dir', $native ),
			'Site 2 does not offload: its upload dir must stay local, not point at site 1\'s container.'
		);
	}
}
