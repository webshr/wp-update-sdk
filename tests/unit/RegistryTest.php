<?php

// phpcs:disable WordPress.WP.AlternativeFunctions -- Fixture copies are written to the system temp directory, outside WordPress.

declare(strict_types=1);

namespace Webshr\WpUpdateSdk\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegistryTest extends TestCase {

    private const PACKAGE_ROOT = __DIR__ . '/../..';

    private const OLDER = 'copy-0.3.0';

    private const NEWER = 'copy-0.4.0';

    private const NEWER_TWIN = 'twin-0.4.0';

    private const LEGACY = 'legacy-0.2.0';

    private static ?string $package_version = null;

    private string $copies_directory;

    protected function setUp(): void {
        parent::setUp();

        $this->copies_directory = sys_get_temp_dir() . '/wp-update-sdk-' . bin2hex( random_bytes( 6 ) );

        $this->create_copy( self::OLDER, '0.3.0' );
        $this->create_copy( self::NEWER, '0.4.0' );
        $this->create_copy( self::NEWER_TWIN, '0.4.0' );
        $this->create_copy( self::LEGACY, null );
    }

    protected function tearDown(): void {
        foreach ( [ self::OLDER, self::NEWER, self::NEWER_TWIN, self::LEGACY ] as $name ) {
            $copy = $this->copies_directory . '/' . $name;

            array_map( 'unlink', array_merge( glob( $copy . '/src/*.php' ), glob( $copy . '/*.php' ) ) );
            rmdir( $copy . '/src' );
            rmdir( $copy );
        }

        rmdir( $this->copies_directory );

        parent::tearDown();
    }

    #[DataProvider( 'registering_copies_in_either_order' )]
    public function test_higher_registered_version_is_loaded_in_either_load_order( array $steps ): void {
        $this->assertSame( [ self::NEWER ], $this->run_steps( [ ...$steps, 'load=Updater' ] ) );
    }

    public static function registering_copies_in_either_order(): array {
        return [
            'older copy registers first' => [ [ 'register=' . self::OLDER, 'register=' . self::NEWER ] ],
            'newer copy registers first' => [ [ 'register=' . self::NEWER, 'register=' . self::OLDER ] ],
        ];
    }

    #[DataProvider( 'legacy_copy_positions' )]
    public function test_registering_copy_wins_over_plain_psr4_copy_at_any_position( array $steps, string $expected ): void {
        $this->assertSame( [ $expected ], $this->run_steps( [ ...$steps, 'load=Updater' ] ) );
    }

    public static function legacy_copy_positions(): array {
        return [
            'legacy copy loads first'      => [ [ 'composer=' . self::LEGACY, 'register=' . self::OLDER ], self::OLDER ],
            'legacy copy loads last'       => [ [ 'register=' . self::OLDER, 'composer=' . self::LEGACY, 'plugins_loaded' ], self::OLDER ],
            'legacy copy loads in between' => [ [ 'register=' . self::OLDER, 'composer=' . self::LEGACY, 'register=' . self::NEWER ], self::NEWER ],
        ];
    }

    public function test_same_version_registered_from_two_paths_serves_every_class_from_one_copy(): void {
        $loaded = $this->run_steps( [ 'register=' . self::NEWER, 'register=' . self::NEWER_TWIN, 'load=Updater', 'load=License' ] );

        $this->assertSame( [ self::NEWER, self::NEWER ], $loaded );
    }

    public function test_higher_version_registered_after_first_class_load_does_not_swap_copies(): void {
        $loaded = $this->run_steps( [ 'register=' . self::OLDER, 'load=Updater', 'register=' . self::NEWER, 'load=License' ] );

        $this->assertSame( [ self::OLDER, self::OLDER ], $loaded );
    }

    public function test_classes_stay_with_the_plain_psr4_copy_that_loaded_one_before_any_registration(): void {
        $loaded = $this->run_steps( [ 'composer=' . self::LEGACY, 'load=Updater', 'register=' . self::NEWER, 'load=License' ] );

        $this->assertSame( [ self::LEGACY, self::LEGACY ], $loaded );
    }

    public function test_registered_version_matches_newest_changelog_heading(): void {
        preg_match( '/^## (\d+\.\d+\.\d+)/m', (string) file_get_contents( self::PACKAGE_ROOT . '/CHANGELOG.md' ), $heading );

        $this->assertSame( $heading[1] ?? 'no version heading in CHANGELOG.md', $this->package_version() );
    }

    private function package_version(): string {
        self::$package_version ??= $this->run_php( [ 'register=' . self::PACKAGE_ROOT, 'versions' ] )[0];

        return self::$package_version;
    }

    /**
     * Write a copy of the package that holds two stub classes.
     *
     * @param string      $name    Directory name of the copy.
     * @param string|null $version Version its register.php announces. Null writes no register.php,
     *                             which is what a copy older than 0.3.0 looks like.
     */
    private function create_copy( string $name, ?string $version ): void {
        $copy = $this->copies_directory . '/' . $name;
        mkdir( $copy . '/src', 0777, true );

        foreach ( [ 'Updater', 'License' ] as $class_name ) {
            file_put_contents( $copy . '/src/' . $class_name . '.php', "<?php\nnamespace Webshr\\WpUpdateSdk;\nfinal class {$class_name} {}\n" );
        }

        if ( null === $version ) {
            return;
        }

        $register = str_replace(
            "'" . $this->package_version() . "'",
            "'" . $version . "'",
            (string) file_get_contents( self::PACKAGE_ROOT . '/register.php' ),
            $replacements,
        );
        $this->assertSame( 1, $replacements, 'register.php must hold its version literal exactly once.' );

        file_put_contents( $copy . '/register.php', $register );
    }

    /**
     * Run runner steps against the fixture copies.
     *
     * @param string[] $steps Runner steps. A copy name after "=" is resolved to its directory.
     * @return string[] One entry per `load` step: the name of the copy the class came from.
     */
    private function run_steps( array $steps ): array {
        return $this->run_php(
            array_map(
                fn ( string $step ): string => preg_replace( '/^(register|composer)=/', '$1=' . $this->copies_directory . '/', $step ),
                $steps,
            ),
        );
    }

    private function run_php( array $steps ): array {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A fresh process is the only way to load a class twice.
        $process = proc_open(
            [ PHP_BINARY, __DIR__ . '/../fixtures/registry-runner.php', ...$steps ],
            [
                1 => [ 'pipe', 'w' ],
                2 => [ 'pipe', 'w' ],
            ],
            $pipes,
        );
        $output  = stream_get_contents( $pipes[1] );
        $errors  = stream_get_contents( $pipes[2] );

        $this->assertSame( 0, proc_close( $process ), $output . $errors );

        return preg_split( '/\R/', trim( $output ) );
    }
}
