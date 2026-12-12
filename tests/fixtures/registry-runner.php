<?php
/**
 * Runs load-order scenarios in a process that has no SDK class loaded yet.
 *
 * Each argument is one step, executed in order:
 *
 *   register=<dir>   Include <dir>/register.php.
 *   composer=<dir>   Prepend a Composer PSR-4 loader for <dir>/src, as vendor/autoload.php does.
 *   plugins_loaded   Fire the plugins_loaded action.
 *   load=<class>     Load the SDK class and print the directory name of the copy it came from.
 *   versions         Print the registered versions, comma separated.
 */

declare(strict_types=1);

// A local PHP setup can prepend a script that already ships Composer's loader class.
if ( ! class_exists( \Composer\Autoload\ClassLoader::class ) ) {
    require dirname( __DIR__, 2 ) . '/vendor/composer/ClassLoader.php';
}

$GLOBALS['wpus_actions'] = [];

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Stands in for WordPress.
function add_action( string $hook_name, callable $callback ): bool {
    $GLOBALS['wpus_actions'][ $hook_name ][] = $callback;

    return true;
}

$wpus_steps = [
    'register'       => static function ( string $directory ): void {
        require $directory . '/register.php';
    },
    'composer'       => static function ( string $directory ): void {
        $loader = new \Composer\Autoload\ClassLoader();
        $loader->addPsr4( 'Webshr\\WpUpdateSdk\\', $directory . '/src' );
        $loader->register( true );
    },
    'plugins_loaded' => static function (): void {
        foreach ( $GLOBALS['wpus_actions']['plugins_loaded'] ?? [] as $callback ) {
            $callback();
        }
    },
    'load'           => static function ( string $class_name ): void {
        $class = new \ReflectionClass( 'Webshr\\WpUpdateSdk\\' . $class_name );

        echo basename( dirname( (string) $class->getFileName(), 2 ) ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    },
    'versions'       => static function (): void {
        echo implode( ',', $GLOBALS['wp_update_sdk_registry']['copies'] ?? [] ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    },
];

foreach ( array_slice( $argv, 1 ) as $wpus_argument ) {
    $wpus_parts = explode( '=', $wpus_argument, 2 );

    $wpus_steps[ $wpus_parts[0] ]( $wpus_parts[1] ?? '' );
}
