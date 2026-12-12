<?php
/**
 * Plugin Name: Example Plugin (WP Update SDK)
 * Version: 1.0.0
 * Update URI: https://updates.example.com/metadata/example-plugin
 */

use Webshr\WpUpdateSdk\Updater;

require_once __DIR__ . '/../vendor/autoload.php';
// In a real plugin: require_once __DIR__ . '/vendor/webshr/wp-update-sdk/register.php'.
require_once __DIR__ . '/../register.php';

define( 'WPUS_EXAMPLE_PLUGIN_LICENSE_KEY', 'your-license-key-here' );

// The SDK is used on plugins_loaded, so every plugin has announced its SDK copy before one is picked.
add_action(
    'plugins_loaded',
    static function (): void {
        $updater = new Updater(
            'example-plugin',
            'https://updates.example.com',
            [
                'file' => __FILE__,
                'type' => 'plugin',
            ],
        );

        // Example: inject a license key from a constant. Activation can happen through the settings page.
        $updater->license()->set_key( WPUS_EXAMPLE_PLUGIN_LICENSE_KEY );

        // Add settings page under Settings > Example Plugin Updates.
        $updater->settings()->add_page(
            [
                'type'        => 'submenu',
                'parent_slug' => 'options-general.php',
                'page_title'  => 'Example Plugin Updates',
                'menu_title'  => 'Example Plugin Updates',
                'menu_slug'   => 'example-plugin-updates',
            ],
        );

        $updater->run();

        // Example: expose a shortcode that shows optional license status.
        add_shortcode(
            'example_license_status',
            static function () use ( $updater ): string {
                if ( $updater->license()->is_active() ) {
                    return '<p>License active - expires: ' . esc_html( (string) ( $updater->state()['expires_at'] ?? 'unknown' ) ) . '</p>';
                }

                return '<p>No active license.</p>';
            },
        );
    },
);
