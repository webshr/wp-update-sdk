<?php
/**
 * Registers this copy of the SDK so the newest copy on the site is the one that gets loaded.
 *
 * Several plugins can bundle the SDK. Every copy includes its own register.php, and the
 * loader of whichever copy registered first serves all of them. The shape of
 * $GLOBALS['wp_update_sdk_registry'] is therefore shared between versions and must stay
 * backward compatible:
 *
 *   copies   array<string, string>  Version of each registered copy, keyed by its src directory.
 *   source   string                 The src directory every SDK class is served from, set by the
 *                                   first SDK class request. Empty when a copy that never
 *                                   registered had already loaded a class.
 *   autoload callable               The shared class loader.
 *   prepend  callable               Moves the shared class loader to the front of the queue.
 *
 * No SDK class may be referenced here: loading one would lock in this copy.
 */

declare(strict_types=1);

( static function ( string $version, string $source ): void {
    $registry                      = &$GLOBALS['wp_update_sdk_registry'];
    $registry['copies'][ $source ] = $version;

    if ( ! isset( $registry['prepend'] ) ) {
        $registry['autoload'] = static function ( string $class_name ): void {
            $prefix = 'Webshr\\WpUpdateSdk\\';
            if ( ! str_starts_with( $class_name, $prefix ) ) {
                return;
            }

            $registry = &$GLOBALS['wp_update_sdk_registry'];
            if ( ! isset( $registry['source'] ) ) {
                $registry['source'] = '';

                foreach ( get_declared_classes() as $declared_class ) {
                    if ( str_starts_with( $declared_class, $prefix ) ) {
                        return;
                    }
                }

                $newest = '';
                foreach ( $registry['copies'] as $copy_source => $copy_version ) {
                    if ( '' === $newest || version_compare( $copy_version, $newest, '>' ) ) {
                        $newest             = $copy_version;
                        $registry['source'] = $copy_source;
                    }
                }
            }

            if ( '' === $registry['source'] ) {
                return;
            }

            $file = $registry['source'] . '/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
            if ( is_file( $file ) ) {
                require $file;
            }
        };

        $registry['prepend'] = static function (): void {
            $autoload = $GLOBALS['wp_update_sdk_registry']['autoload'];

            spl_autoload_unregister( $autoload );
            spl_autoload_register( $autoload, true, true );
        };

        // A plugin that loads later prepends its own Composer loader; this puts the shared loader back in front.
        if ( function_exists( 'add_action' ) ) {
            add_action( 'plugins_loaded', $registry['prepend'], PHP_INT_MIN );
        }
    }

    ( $registry['prepend'] )();
} )( '0.3.0', __DIR__ . '/src' );
