<?php

declare(strict_types=1);

namespace Webshr\WpUpdateSdk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Webshr\WpUpdateSdk\Updater;

final class UpdaterSetupTest extends TestCase {

    private const PLUGIN_FILE = __DIR__ . '/../fixtures/renamed-folder/my-plugin.php';

    private const METADATA_RESPONSE = [
        'update_available' => true,
        'version'          => '9.0.0',
        'download_url'     => 'https://downloads.example.com/my-plugin.zip',
    ];

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_update_sdk_options']         = [];
        $GLOBALS['wp_update_sdk_http_queue']      = [];
        $GLOBALS['wp_update_sdk_site_transients'] = [];
        $GLOBALS['wp_update_sdk_transients']      = [];
        $GLOBALS['wp_update_sdk_last_request']    = null;
        $GLOBALS['wp_update_sdk_hooks']           = [
            'filters' => [],
            'actions' => [],
        ];
    }

    public function test_project_is_derived_from_file_when_project_is_not_given(): void {
        $updater = new Updater( 'my-plugin', 'https://updates.example.com', [ 'file' => self::PLUGIN_FILE ] );

        $transient = $this->check_plugin_update( $updater );

        $this->assertArrayHasKey( 'renamed-folder/my-plugin.php', $transient->response );
    }

    public function test_explicit_project_wins_over_file(): void {
        $updater = new Updater(
            'my-plugin',
            'https://updates.example.com',
            [
                'file'    => self::PLUGIN_FILE,
                'project' => 'explicit/explicit.php',
            ],
        );

        $transient = $this->check_plugin_update( $updater );

        $this->assertSame( [ 'explicit/explicit.php' ], array_keys( $transient->response ) );
    }

    public function test_theme_project_is_the_folder_of_the_given_stylesheet(): void {
        $updater = new Updater(
            'my-theme',
            'https://updates.example.com',
            [
                'file' => self::PLUGIN_FILE,
                'type' => 'theme',
            ],
        );
        $this->queue_metadata_response();

        $transient = $updater->check_theme_update( new \stdClass() );

        $this->assertSame( [ 'renamed-folder' ], array_keys( $transient->response ) );
    }

    public function test_version_is_read_from_file_header_when_version_is_not_given(): void {
        $updater = new Updater( 'my-plugin', 'https://updates.example.com', [ 'file' => self::PLUGIN_FILE ] );

        $this->assertSame( '3.4.5', $updater->version() );
    }

    public function test_explicit_version_wins_over_file_header(): void {
        $updater = new Updater(
            'my-plugin',
            'https://updates.example.com',
            [
                'file'    => self::PLUGIN_FILE,
                'version' => '1.0.0',
            ],
        );

        $this->assertSame( '1.0.0', $updater->version() );
    }

    public function test_version_falls_back_to_zero_when_file_has_no_version_header(): void {
        $updater = new Updater( 'my-plugin', 'https://updates.example.com', [ 'file' => __FILE__ ] );

        $this->assertSame( '0.0.0', $updater->version() );
    }

    public function test_delete_data_removes_option_notice_and_cached_metadata(): void {
        $updater = new Updater( 'my-plugin', 'https://updates.example.com', [ 'option_prefix' => 'my_prefix' ] );
        $this->store_sdk_data( $updater );

        $updater->delete_data();

        $this->assert_no_sdk_data_is_stored();
    }

    public function test_uninstall_removes_option_notice_and_cached_metadata_for_slug_and_prefix(): void {
        $this->store_sdk_data( new Updater( 'my-plugin', 'https://updates.example.com', [ 'option_prefix' => 'my_prefix' ] ) );

        Updater::uninstall( 'my-plugin', 'my_prefix' );

        $this->assert_no_sdk_data_is_stored();
    }

    public function test_uninstall_leaves_data_of_other_projects(): void {
        $this->store_sdk_data( new Updater( 'other-plugin', 'https://updates.example.com', [ 'option_prefix' => 'my_prefix' ] ) );

        Updater::uninstall( 'my-plugin', 'my_prefix' );

        $this->assertNotSame( [], $GLOBALS['wp_update_sdk_options'] );
        $this->assertNotSame( [], $GLOBALS['wp_update_sdk_transients'] );
        $this->assertNotSame( [], $GLOBALS['wp_update_sdk_site_transients'] );
    }

    public function test_cached_metadata_is_not_reused_after_the_channel_changes(): void {
        $updater = new Updater( 'my-plugin', 'https://updates.example.com', [ 'version' => '1.0.0' ] );
        $this->check_plugin_update( $updater );

        $updater->set_channel( 'beta' );
        $GLOBALS['wp_update_sdk_last_request'] = null;
        $this->check_plugin_update( $updater );

        $this->assertStringContainsString( 'channel=beta', (string) ( $GLOBALS['wp_update_sdk_last_request']['url'] ?? '' ) );
    }

    public function test_run_called_twice_registers_each_hook_once(): void {
        $updater = new Updater( 'my-plugin', 'https://updates.example.com' );

        $updater->run();
        $updater->run();

        $registrations = array_merge( $GLOBALS['wp_update_sdk_hooks']['filters'], $GLOBALS['wp_update_sdk_hooks']['actions'] );
        $this->assertCount( 4, $registrations );
        foreach ( $registrations as $hook_name => $callbacks ) {
            $this->assertCount( 1, $callbacks, $hook_name );
        }
    }

    private function queue_metadata_response(): void {
        $GLOBALS['wp_update_sdk_http_queue'][] = [
            'response' => [ 'code' => 200 ],
            'body'     => wp_json_encode( self::METADATA_RESPONSE ),
        ];
    }

    private function check_plugin_update( Updater $updater ): object {
        $this->queue_metadata_response();

        return $updater->check_plugin_update( new \stdClass() );
    }

    private function store_sdk_data( Updater $updater ): void {
        $updater->set_channel( 'beta' );
        set_transient( $updater->option_name() . '_notice', [ 'type' => 'success' ], 60 );
        $this->check_plugin_update( $updater );

        $this->assertNotSame( [], $GLOBALS['wp_update_sdk_options'] );
        $this->assertNotSame( [], $GLOBALS['wp_update_sdk_site_transients'] );
    }

    private function assert_no_sdk_data_is_stored(): void {
        $this->assertSame( [], $GLOBALS['wp_update_sdk_options'] );
        $this->assertSame( [], $GLOBALS['wp_update_sdk_transients'] );
        $this->assertSame( [], $GLOBALS['wp_update_sdk_site_transients'] );
    }
}
